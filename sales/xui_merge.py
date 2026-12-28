"""Selective, additive SQLite import. Never execute SQL from the uploaded file."""
import json,sqlite3,os,tempfile,shutil,time,zipfile,secrets,uuid,re,subprocess
from contextlib import closing
from pathlib import Path

def need(ok,message):
    if not ok:raise ValueError(message)

def read_source(path,work):
    path=Path(path).resolve(strict=True)
    target=work/'source.db'
    limit=1024**3
    need(path.is_file() and path.stat().st_size<=limit,'Expected a standalone .db or .zip up to 1 GiB')
    if zipfile.is_zipfile(path):
        with zipfile.ZipFile(path) as z:
            files=[p for p in z.infolist() if p.filename.lower().endswith(('.db','.sqlite','.sqlite3'))]
            need(len(files)==1 and files[0].file_size<=limit,'Expected one SQLite DB in ZIP')
            with z.open(files[0]) as src,target.open('xb') as out:shutil.copyfileobj(src,out)
    else:shutil.copyfile(path,target)
    with closing(sqlite3.connect(target.as_uri()+'?immutable=1',uri=True)) as db:
        db.execute('PRAGMA trusted_schema=OFF')
        db.execute('PRAGMA query_only=ON')
        db.row_factory=sqlite3.Row
        tables={r[0] for r in db.execute("SELECT name FROM sqlite_master WHERE type='table' AND sql LIKE 'CREATE TABLE %'")}
        need('inbounds' in tables and db.execute('PRAGMA quick_check').fetchone()[0]=='ok','Invalid backup')
        incoming=[dict(r) for r in db.execute('SELECT * FROM inbounds ORDER BY id')]
        traffic=[dict(r) for r in db.execute('SELECT * FROM client_traffics')] if 'client_traffics' in tables else []
        return incoming,traffic

def insert(db,table,data):
    # All identifiers here come from fixed allowlists.
    sql='INSERT INTO '+table+' ('+','.join(data)+') VALUES ('+','.join('?'*len(data))+')'
    return db.execute(sql,tuple(data.values())).lastrowid

def merge(db,source,selected):
    db.execute('PRAGMA foreign_keys=ON')
    admin=db.execute('SELECT id FROM users WHERE is_super_admin=1 ORDER BY id LIMIT 1').fetchone()
    need(admin,'No destination super admin')
    ports=set();tags=set();emails=set();subs=set();credentials=set()
    def remember(c):
        emails.add(c['email'].strip().casefold())
        if c.get('subId'):subs.add(c['subId'])
        if c.get('id'):credentials.add(c['id'].lower())
    for port,tag,cfg in db.execute('SELECT port,tag,settings FROM inbounds'):
        ports.add(port);tags.add(tag)
        for c in json.loads(cfg or '{}').get('clients') or []:
            if c.get('email'):remember(c)
    for email,sub,key in db.execute('SELECT email,sub_id,uuid FROM accounts'):
        remember(dict(email=email,subId=sub,id=key))
    emails.update(e.strip().casefold() for e, in db.execute('SELECT email FROM client_traffics'))
    inbounds,traffic=source
    incoming=[b for b in inbounds if not selected or b['id'] in selected]
    need(incoming and (not selected or {b['id'] for b in incoming}==selected),'Missing inbound IDs')
    ids={b['id'] for b in incoming}
    stats={}
    for t in traffic:
        if t.get('inbound_id') not in ids:continue
        name=t['email'].strip().casefold()
        need(name not in stats,'Duplicate source traffic identity')
        stats[name]=t
    count=0
    for b in incoming:
        proto=b['protocol'];port=int(b['port']);tag=b.get('tag') or 'inbound-'+str(port)
        label='Inbound '+str(int(b['id']))+': '
        need(proto in ('vless','vmess','trojan','shadowsocks'),label+'unsupported protocol, select compatible IDs')
        need(0<port<=65535 and port not in ports and tag not in tags,label+'port or tag conflict')
        ports.add(port);tags.add(tag)
        cfg=json.loads(b['settings'])
        clients=cfg.get('clients')
        need(isinstance(clients,list) and clients,label+'expected settings.clients with clients')
        data={k:b[k] for k in ('up','down','total','all_time','remark','expiry_time','traffic_reset','last_traffic_reset_time','listen','protocol','stream_settings','sniffing') if b.get(k) is not None}
        for field in ('stream_settings','sniffing'):
            data[field]=data.get(field) or '{}'
            need(isinstance(json.loads(data[field]),dict),label+'invalid '+field)
        inbound=insert(db,'inbounds',dict(data,user_id=admin[0],enable=0,port=port,tag=tag,settings='{}'))
        for c in clients:
            email=c['email'].strip()
            key=email.casefold()
            need(email and key not in emails,label+'empty or duplicate client email')
            st=stats.pop(key,{})
            need(not st or st['inbound_id']==b['id'],label+'inconsistent traffic mapping')
            sub=c.get('subId') or secrets.token_hex(16)
            need(re.fullmatch(r'[A-Za-z0-9._~-]{1,128}',sub) and sub not in subs,label+'invalid or duplicate subscription')
            client_id=''
            if proto in ('vmess','vless'):
                client_id=str(uuid.UUID(c['id']))
                need(client_id not in credentials,label+'duplicate UUID')
                c['id']=client_id
            else:need(isinstance(c.get('password'),str) and c['password'],label+'missing password')
            enabled=c.get('enable',True) in (1,True) and st.get('enable',1) in (1,True)
            total=int(c.get('totalGB') or st.get('total') or 0)
            expires=int(c.get('expiryTime') or st.get('expiry_time') or 0)
            need(total>=0,label+'invalid traffic limit')
            c.update(email=email,subId=sub,enable=enabled,tgId=int(c.get('tgId') or 0),totalGB=total,expiryTime=expires,limitIp=int(c.get('limitIp') or 0),reset=int(c.get('reset') or 0))
            remember(c)
            account=insert(db,'accounts',dict(email=email,sub_id=sub,uuid=client_id,password=c.get('password',''),security=c.get('security',''),total_gb=total,expiry_time=expires,enable=enabled,reset=c['reset'],limit_ip=c['limitIp'],tg_id=c['tgId'],comment=c.get('comment','')))
            usage={k:int(st.get(k) or 0) for k in ('up','down','all_time')}
            insert(db,'account_inbounds',dict(usage,account_id=account,inbound_id=inbound,flow=c.get('flow',''),enable=True,extra=json.dumps(c)))
            insert(db,'client_traffics',dict(usage,email=email,inbound_id=inbound,enable=enabled,total=total,expiry_time=expires,reset=c['reset'],last_online=int(st.get('last_online') or 0)))
            count+=1
        db.execute('UPDATE inbounds SET settings=? WHERE id=?',(json.dumps(cfg,ensure_ascii=False),inbound))
    need(not stats,'Unmapped client traffic found')
    need(not db.execute('PRAGMA foreign_key_check').fetchone(),'Foreign key error')
    return len(incoming),count

def transfer(lib,path,selected,apply):
    os.umask(0o077)
    unit,exe,db,ports=lib['discover']()
    with tempfile.TemporaryDirectory(dir=db.parent) as tmp:
        work=Path(tmp)
        need(not Path(path).samefile(db),'Please select a separate backup')
        source=read_source(path,work)
        for b in source[0]:print('ID',int(b['id']),str(b['protocol']).encode('unicode_escape').decode(),int(b['port']))
        def snapshot(target):
            with closing(sqlite3.connect(db.as_uri()+'?mode=ro',uri=True)) as live,closing(sqlite3.connect(target)) as copy:
                live.backup(copy)
        preview=work/'preview.db'
        need(not any(int(b['port']) in ports for b in source[0] if not selected or b['id'] in selected),'Conflict with a live panel port')
        snapshot(preview)
        with closing(sqlite3.connect(preview)) as dest:
            result=merge(dest,source,selected)
        print('New disabled inbounds: %d, clients: %d'%result,flush=True)
        if not apply:
            print('Preview only. Repeat with --apply to import and restart the panel.')
            return
        need(lib['discover']()[:3]==(unit,exe,db),'Panel changed')
        folder=Path(tempfile.mkdtemp(prefix='.before-xui-',dir=db.parent))
        backup=folder/'vpn-ui.db'
        subprocess.run(['systemctl','stop',unit],check=True)
        committed=False
        try:
            snapshot(backup)
            print('Private backup:',backup,flush=True)
            with closing(sqlite3.connect(db)) as dest:
                dest.execute('PRAGMA foreign_keys=ON')
                dest.execute('BEGIN IMMEDIATE')
                need(merge(dest,source,selected)==result,'Preview changed')
                dest.commit()
                committed=True
            subprocess.run(['systemctl','start',unit],check=True)
            for _ in range(35):
                time.sleep(1)
                if lib['ready'](unit,exe,db,ports):
                    print('Verified:',lib['snapshot'](db))
                    print('Inspect domain, port, certificates and routing before enabling new inbounds.')
                    return
            raise RuntimeError('Panel failed health check')
        except BaseException:
            if committed:
                subprocess.run(['systemctl','stop',unit],check=True)
                with closing(sqlite3.connect(backup)) as old,closing(sqlite3.connect(db)) as dest:old.backup(dest)
            subprocess.run(['systemctl','start',unit],check=True)
            raise
