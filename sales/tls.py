#!/usr/bin/python3
import base64, json, os, re, subprocess, sys, tempfile, fcntl, shutil, grp
from pathlib import Path
C=Path('/etc/overal')
T=C/'tls'
status=C/'tls-status.json'
request=Path('/var/lib/overal/t1/tls-request')
def run(*a,data=None):
    return subprocess.run(a,input=data,stdout=subprocess.PIPE,check=True,timeout=20).stdout

def validate(folder,domain,chain,key):
    if not 0<len(chain)<=65536 or not 0<len(key)<=65536:
        raise ValueError('PEM size')
    certs=re.findall(rb'-----BEGIN CERTIFICATE-----.*?-----END CERTIFICATE-----',chain,re.S)
    if not certs: raise ValueError('Missing certificate')
    leaf=folder/'leaf'
    leaf.write_bytes(certs[0]+b'\n')
    bundle=folder/'cert.pem'
    bundle.write_bytes(b'\n'.join(certs)+b'\n')
    private=folder/'key.pem'
    private.write_bytes(run('openssl','pkey','-passin','pass:',data=key))
    if run('openssl','x509','-in',leaf,'-pubkey','-noout')!=run('openssl','pkey','-in',private,'-pubout'):
        raise ValueError('Key mismatch')
    run('openssl','verify','-purpose','sslserver','-verify_hostname',domain,'-untrusted',bundle,leaf)
    run('openssl','x509','-in',leaf,'-noout','-checkend','300')

def link(dest):
    tmp=T/'next'
    tmp.unlink(missing_ok=True)
    tmp.symlink_to(dest)
    tmp.replace(T/'active')

def sources(conf):
    import sqlite3,hashlib
    from contextlib import closing
    pairs=[(Path(conf['cert']),Path(conf['key']))]
    db=Path('/opt/vpn-ui/vpn-ui.db')
    if db.is_file():
        try:
            with closing(sqlite3.connect(db.as_uri()+'?mode=ro',uri=True,timeout=2)) as c:
                vals=dict(c.execute("SELECT key,value FROM settings WHERE key IN ('webCertFile','webKeyFile','subCertFile','subKeyFile')"))
                for p in ('web','sub'):
                    if vals.get(p+'CertFile') and vals.get(p+'KeyFile'):pairs.append((Path(vals[p+'CertFile']),Path(vals[p+'KeyFile'])))
        except sqlite3.Error:pass
    for parent in ('/etc/letsencrypt/live','/opt/vpn-ui/cert','/root/cert'):
        for chain in Path(parent).glob('*/fullchain.pem'):
            for name in ('privkey.pem','privkey.key','private.key'):pairs.append((chain,chain.with_name(name)))
    result={}
    for chain,key in dict.fromkeys(pairs):
        try:
            if not all(p.is_absolute() and p.is_file() and p.stat().st_uid==0 and not p.stat().st_mode&0o022 and p.stat().st_size<=65536 for p in (chain,key)):continue
            with tempfile.TemporaryDirectory(dir=T) as tmp:
                validate(Path(tmp),conf['host'],chain.read_bytes(),key.read_bytes())
            code=hashlib.sha256((str(chain)+'|'+str(key)).encode()).hexdigest()
            result[code]=(chain,key)
        except (OSError,ValueError,subprocess.SubprocessError):continue
    return result

def update():
    os.umask(0o077)
    lock=open('/run/smile-tls.lock','a')
    fcntl.flock(lock,fcntl.LOCK_EX)
    conf=json.loads((C/'shop.json').read_text())
    T.mkdir(exist_ok=True)
    active=T/'active'
    old=active.resolve() if active.is_symlink() else None
    manual=(T/'manual').exists()
    pending=run('runuser','-u','www-data','--','python3','-I','-c',"""import os,sys,stat
p=sys.argv[1]
try:fd=os.open(p,os.O_RDONLY|os.O_NOFOLLOW|os.O_NONBLOCK)
except FileNotFoundError:sys.exit(0)
if stat.S_ISREG(os.fstat(fd).st_mode):sys.stdout.buffer.write(os.read(fd,200000))
os.unlink(p)
""",request)
    options=sources(conf)
    requested=json.loads(pending) if pending else None
    remote=isinstance(requested,dict)
    selected=T/'server-source'
    activeSource=selected.read_text() if selected.exists() else ''
    def report(ok):
        if not active.is_symlink():return
        expiry=run('openssl','x509','-in',active/'cert.pem','-noout','-enddate').decode().strip().split('=',1)[1]
        tmp=C/'status.tmp'
        tmp.write_text(json.dumps(dict(expiry=expiry,manual=manual,ok=ok,choices={k:str(pair[0]) for k,pair in options.items()},source=activeSource)))
        os.chown(tmp,0,grp.getgrnam('www-data').gr_gid)
        tmp.chmod(0o640)
        tmp.replace(status)
    if manual and not pending:
        report(True)
        return
    folder=Path(tempfile.mkdtemp(dir=T))
    ok=False
    try:
        if remote or (not pending and activeSource):
            chosen=requested.get('source') if remote else activeSource
            if chosen not in options:raise ValueError('Certificate unavailable')
            chain,key=[p.read_bytes() for p in options[chosen]]
        elif pending:
            chain,key=[base64.b64decode(v,validate=True) for v in requested]
        else:
            chain,key=[Path(conf[k]).read_bytes() for k in ('cert','key')]
        validate(folder,conf['host'],chain,key)
        changed=not old or not all((old/n).read_bytes()==(folder/n).read_bytes() for n in ('cert.pem','key.pem'))
        if changed:
            link(folder)
            try:
                if old and subprocess.call(['systemctl','is-active','--quiet','smile-shop.service'])==0:
                    run('/usr/sbin/apache2','-f','/etc/overal/apache.conf','-t')
                    run('systemctl','reload','smile-shop.service')
            except Exception:
                link(old)
                raise
        if remote:
            tmp=T/'source.tmp'
            tmp.write_text(chosen)
            tmp.replace(selected)
            activeSource=chosen
            (T/'manual').unlink(missing_ok=True)
            manual=False
        elif pending:
            selected.unlink(missing_ok=True)
            activeSource=''
            (T/'manual').touch()
            manual=True
        ok=True
        if changed and old:shutil.rmtree(old)
    finally:
        if active.resolve()!=folder:shutil.rmtree(folder)
        report(ok)
if __name__=='__main__':update()
