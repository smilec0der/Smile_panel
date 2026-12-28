#!/usr/bin/env python3
"""Root-only administration of the separate SmileXray store."""
import json,re,os,sys,subprocess,tempfile,shutil,getpass,socket,grp,fcntl,importlib.util
from pathlib import Path
C=Path('/etc/smile-shop')
R=Path('/opt/smile-shop')
L=Path('/etc/overal/shop.json')
G=grp.getgrnam('smilebot').gr_gid
def run(*a,data=None):
    subprocess.run(a,input=data,check=True)
def php(action,*args,data=None):
    run('php',R/'manage.php',action,*args,data=data)
def atomic(p,data,group=0,mode=0o600):
    with tempfile.NamedTemporaryFile(dir=p.parent,delete=False) as t:
        t.write(data if isinstance(data,bytes) else data.encode())
        os.fchown(t.fileno(),0,group)
        os.fchmod(t.fileno(),mode)
    os.replace(t.name,p)
def public(p,data):
    atomic(p,data,G,0o640)
def credentials():
    user=input('New login: ').strip()
    password=getpass.getpass('New password: ')
    if not password:raise ValueError('Enter a non-empty password')
    if password!=getpass.getpass('Repeat: '):raise ValueError('Passwords differ')
    php('credentials',data=json.dumps([user,password]).encode())
    print('Login updated. Sign in with the new password.')
def channel():
    name=input('Public channel e.g. @SmileXray or off: ').strip()
    if name!='off':
        if not re.fullmatch(r'@[a-zA-Z0-9_]{5,32}',name):raise ValueError('Invalid channel')
        try:php('check',name)
        except subprocess.CalledProcessError:raise ValueError('Make this bot a channel administrator first.')
    public(C/'channel',name)
    Path('/var/lib/smile-shop/restored-channel').unlink(missing_ok=True)
    print('Channel updated. Additional channel locks in the shop still apply.')
def network(rotate=False):
    old=json.loads((C/'shop.json').read_text())
    def ask(key,current):return current if rotate else input(f'{key} [{current}]: ').strip() or current
    host=ask('DNS name',old['host']).lower()
    if not re.fullmatch(r'(?:[a-z0-9][a-z0-9-]{0,62}\.)+[a-z]{2,63}',host) or len(host)>253:raise ValueError('Invalid DNS name')
    socket.getaddrinfo(host,443)
    port=int(ask('Telegram HTTPS port',old['port']))
    if port not in (443,8443,88):raise ValueError('Choose 443, 8443 or 88')
    if port!=old['port']:
        with socket.socket() as sock:sock.bind(('',port))
    pathfile=C/'basepath'
    current=pathfile.read_text().strip() if pathfile.exists() else 'overal-bot'
    path='random' if rotate else ask('Base path (type random to generate)',current).strip('/')
    if path=='random':
        import secrets
        path='x-'+secrets.token_hex(8)
    if path.lower()=='s':raise ValueError('Reserved subscription path')
    if not re.fullmatch('[a-zA-Z0-9_-]{1,64}',path):raise ValueError('Enter one path segment')
    base='https://'+host+('' if port==443 else ':'+str(port))+'/'+path+'/'
    cert=ask('Fullchain PEM',old['cert'] if host==old['host'] else '/etc/letsencrypt/live/'+host+'/fullchain.pem')
    key=ask('Key PEM',old['key'] if host==old['host'] else '/etc/letsencrypt/live/'+host+'/privkey.pem')
    if not all(Path(x).is_absolute() for x in (cert,key)):raise ValueError('Use absolute paths')
    if not rotate and input('Apply and resync Telegram for '+base+'? [y/N] ').lower()!='y':return
    spec=importlib.util.spec_from_file_location('tls',R/'tls.py')
    tls=importlib.util.module_from_spec(spec);spec.loader.exec_module(tls)
    lock=open('/run/smile-tls.lock','a');fcntl.flock(lock,fcntl.LOCK_EX)
    previous=tls.T.joinpath('active').resolve(strict=True)
    if not rotate:
        folder=Path(tempfile.mkdtemp(dir=tls.T))
        tls.validate(folder,host,Path(cert).read_bytes(),Path(key).read_bytes())
    config=C/'config.php'
    value,count=re.subn(r"('base_url'\s*=>\s*)'[^']+'",lambda m:m[1]+"'"+base+"'",config.read_text())
    if count!=1:raise ValueError('Unknown config format')
    template=(R/'apache.template').read_text().replace('DOMAIN',host).replace('PORTNUM',str(port))
    # Preserve old hosted links without aliasing old admin pages.
    for rule in (C/'apache.conf').read_text().splitlines():
        if rule.startswith('RewriteRule ^/') and '/t/([0-9]+)/s/' in rule:
            template+=rule+'\n'
    if current not in (path,'overal-bot') and re.fullmatch('[a-zA-Z0-9_-]{1,64}',current):
        rule='RewriteRule ^/'+current+'/t/([0-9]+)/s/[a-f0-9]{32}(/configs/[A-Za-z0-9_-]{1,128})?$ /overal-bot/settings/smileSub.php?_t=$1 [QSA,END]\n'
        if rule not in template:template+=rule
    if path!='overal-bot':
        template+='\nLoadModule alias_module /usr/lib/apache2/modules/mod_alias.so\nAlias /'+path+'/ /opt/smile-shop/www/overal-bot/\nRedirectMatch 302 "^/overal-bot/panel/$" "'+base+'panel/"\n'
    conf=json.dumps(dict(host=host,port=port,cert=cert,key=key))
    files={C/'apache.conf':template,config:value,pathfile:path,R/'shop.json':conf,C/'shop.json':conf}
    if L.is_file() and not L.is_symlink() and L.parent.stat().st_uid==0 and not L.parent.stat().st_mode&0o022 and json.loads(L.read_text())==dict(host=old['host'],port=old['port']):
        files[L]=json.dumps(dict(host=host,port=port))
    backup=Path(tempfile.mkdtemp(dir=R,prefix='.network-'))
    print('Private backup:',backup)
    manual=tls.T/'manual'
    saved={}
    source=tls.T/'server-source'
    for p in [*files,manual,source]:
        if p.is_symlink():raise ValueError('Unexpected symlink')
        if p.exists():
            dest=backup/str(p).lstrip('/')
            dest.parent.mkdir(parents=True,exist_ok=True)
            shutil.copy2(p,dest)
            saved[p]=(dest,p.stat().st_gid,p.stat().st_mode&0o777)
    (backup/'previous-tls').write_text(str(previous))
    sync=False
    try:
        for p,v in files.items():
            (public if p in (config,pathfile) else atomic)(p,v)
        if not rotate:
            source.unlink(missing_ok=True)
            manual.unlink(missing_ok=True)
            tls.link(folder)
        run('/usr/sbin/apache2','-f',C/'apache.conf','-t')
        run('systemctl','restart','smile-shop')
        run('curl','-q','--noproxy','*','-fsS','--retry','8','--retry-connrefused','--retry-delay','1','--max-time','10','--resolve',f'{host}:{port}:127.0.0.1','-o','/dev/null',base+'panel/login.php')
        sync=True
        php('sync')
    except BaseException:
        for p in [*files,manual,source]:
            if p in saved:
                dest,g,m=saved[p];atomic(p,dest.read_bytes(),g,m)
            else:p.unlink(missing_ok=True)
        tls.link(previous)
        run('systemctl','restart','smile-shop')
        if sync:php('sync')
        raise
    print('Updated:',base+'panel/')
if __name__=='__main__':
    os.umask(0o077)
    os.environ.pop('OVERAL_CONFIG',None)
    lock=open('/run/smile-deploy.lock','a');fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    if sys.argv[1:]==['--random-path']:
        network(True)
        sys.exit(0)
    while True:
        print('\nSmileXray · Telegram\n1  Status and URLs\n2  Domain, port, path and TLS certificate\n3  Refresh webhook and Mini App menu\n4  Change shop login and password\n5  Required channel\n6  Restart shop\n0  Back')
        a=input('> ').strip()
        if a=='0':break
        try:
            {'1':lambda:php('status'),'2':network,'3':lambda:php('sync'),'4':credentials,'5':channel,'6':lambda:run('systemctl','restart','smile-shop')}[a]()
        except (ValueError,OSError,KeyError,subprocess.CalledProcessError) as e:print('Not completed:',e)
