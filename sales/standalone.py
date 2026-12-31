#!/usr/bin/env python3
"""Standalone store for Smile 1.9.4 on Ubuntu 24.04 amd64."""
import os,sys,hashlib,subprocess,runpy,tempfile,shutil,json,re,socket,sqlite3,tarfile,fcntl
from pathlib import Path
from contextlib import closing
BASE='https://github.com/smilec0der/Smile_panel/releases/download/v1.9.4-smile.4/'
ARCHIVE='Smile-Store-4.tar.gz'
SHA='7ab8b172d5159e8ef0b8e3b15346ce92694d19fa1ca923330cf8c028de848b69'
PIN='954a398addaf34dfceb056bcedc8b8d03f7135fc67136c1aa1678014cbb3d311'
AUTO=BASE+'smile-auto.py'
ROOT=Path('/opt/smile-shop')
def check(ok,msg):
    if not ok: raise RuntimeError(msg)
def cmd(*args,**kwargs):
    subprocess.run(args,check=True,**kwargs)
def fetch(url,sha,path):
    cmd('curl','-q','-fsSL','--retry','3','--proto','=https','--proto-redir','=https','--max-time','600','-o',path,url)
    check(hashlib.sha256(path.read_bytes()).hexdigest()==sha,'Download checksum mismatch')
def free(port):
    try:
        with socket.socket() as sock:sock.bind(('',port))
        if socket.has_ipv6:
            with socket.socket(socket.AF_INET6) as sock:
                sock.setsockopt(socket.IPPROTO_IPV6,socket.IPV6_V6ONLY,1)
                sock.bind(('::',port))
    except OSError as e:
        if e.errno not in (97,99):return False
    return True
def matches(host,cert,key):
    if not shutil.which('openssl'):return False
    if not (cert and key and Path(cert).is_file() and Path(key).is_file()):return False
    return subprocess.run(['openssl','verify','-verify_hostname',host,'-purpose','sslserver','-untrusted',cert,cert],stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL).returncode==0
def configuration(db):
    host=input('Shop domain (DNS name only): ').strip().lower()
    check(len(host)<254 and re.fullmatch(r'(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}',host),'Invalid domain')
    if not globals().get('offline_dir'):socket.getaddrinfo(host,443)
    ports=[n for n in (443,8443,88) if free(n)]
    check(ports,'No available Telegram HTTPS port (443, 8443, 88). Existing listeners left intact.')
    port=int(input('Available HTTPS ports '+str(ports)+' [default '+str(ports[0])+']: ') or ports[0])
    check(port in ports,'Port unavailable')
    live=Path('/etc/letsencrypt/live')/host
    pairs=[(str(live/'fullchain.pem'),str(live/'privkey.pem'))]
    with closing(sqlite3.connect(db.as_uri()+'?mode=ro',uri=True)) as c:
        paths=dict(c.execute("SELECT key,value FROM settings WHERE key IN ('webCertFile','webKeyFile','subCertFile','subKeyFile')"))
        for prefix in ('web','sub'):
            cert,key=paths.get(prefix+'CertFile'),paths.get(prefix+'KeyFile')
            if cert and key and os.path.isabs(cert) and os.path.isabs(key):pairs.append((cert,key))
    cert,key=next(((c,k) for c,k in pairs if matches(host,c,k)),('',''))
    if cert:print('Matching TLS certificate:',cert)
    custom=input('Fullchain PEM path [Enter: '+('use matching certificate' if cert else ('existing certificate required offline' if globals().get('offline_dir') else 'issue via Let’s Encrypt on port 80'))+']: ').strip()
    if custom:
        cert=custom
        key=input('Private key PEM path: ').strip()
        check(os.path.isabs(cert) and os.path.isabs(key) and matches(host,cert,key),'Invalid certificate, domain or chain')
    if not cert:
        check(not globals().get('offline_dir'),'Offline installation requires a valid fullchain and private key for the shop domain.')
        check(free(80),'Port 80 busy. Provide existing fullchain and key paths. No service stopped.')
        print('Certbot will request a certificate for',host,'using HTTP-01. DNS must point directly to this host.')
    return dict(host=host,port=port,cert=cert,key=key)

C=Path('/etc/smile-shop')
D=Path('/var/lib/smile-shop')
LINK=Path('/etc/overal/shop.json')
VERSION='isolated-'+SHA
def prepare(folder):
    for name in ('db.sh','setup.sh','apache.template','smile-shop.service','tls.py','overal/core/master.php','overal/core/cron.php','overal/panel/certificate.php','overal/core/overal-ctl.sh'):
        p=folder/name
        s=p.read_text().replace('/etc/overal',str(C)).replace('/var/lib/overal',str(D)).replace('www-data','smilebot')
        s=s.replace('smile_', 'smile4_').replace(r'smile\_',r'smile4\_') if name=='db.sh' else s
        s=s.replace("getenv('OVERAL_CONFIG') ?: ","").replace('/overal-cron.lock','/smile4-cron.lock')
        if name=='apache.template':
            s=s.replace(' php_admin_flag display_errors',' php_admin_value session.save_path /var/lib/smile-shop/sessions\n php_admin_flag display_errors')
        if name=='db.sh':
            s=s.replace('pass=$(openssl','install -d -m700 -o smilebot -g smilebot /var/lib/smile-shop/sessions\npass=$(openssl')
        p.write_text(s)
    (folder/'version').write_text(VERSION)
def run_setup(host,port):
    script=ROOT/'setup.sh'
    check(script.is_file() and safe(script),'Unsafe setup.sh')
    source=script.read_text()
    start='systemctl enable --now smile-shop.service'
    check(source.count(start)==1 and 'master_schema.sql' in source,'Unrecognized store setup')
    # Resume at the service check if the previous install reached systemd.
    unit=Path('/etc/systemd/system/smile-shop.service')
    if all(p.is_file() and safe(p) for p in (C/'smile-db-ready',C/'apache.conf',C/'shop.json',unit,ROOT/'www/overal-bot/panel/login.php')):
        check(unit.read_bytes()==(ROOT/'smile-shop.service').read_bytes(),'Custom service detected. Preserved.')
        print('Resuming HTTPS check. Keeping database and service configuration.',flush=True)
        source=source.split('if [[ ! -f',1)[0]+start+source.split(start,1)[1]
    wait=r"""
systemctl reset-failed smile-shop.service 2>/dev/null || true
systemctl enable --now smile-shop.service
for attempt in {1..30}; do
    if curl -q --noproxy '*' -s --connect-timeout 2 --max-time 4 --resolve "$host:$port:127.0.0.1" -o /dev/null "$url/overal-bot/panel/login.php"; then
        break
    fi
    if systemctl is-failed --quiet smile-shop.service; then exit 1; fi
    sleep 1
done
"""
    source=source.replace('curl -sS ', "curl -q --noproxy '*' --max-time 15 -sS ").replace('curl -fsS ', "curl -q --noproxy '*' --max-time 15 -fsS ").replace(start,wait)
    try:
        subprocess.run(['bash','-c',source,str(script),host,str(port)],check=True)
        cmd('systemctl','is-active','--quiet','smile-shop')
    except subprocess.CalledProcessError:
        print('Shop HTTPS verification failed. Local service diagnostics:',flush=True)
        for args in (['systemctl','show','smile-shop','-p','ActiveState,SubState,Result,ExecMainStatus'],
                     ['journalctl','--no-pager','-u','smile-shop','-n','12'],
                     ['/usr/sbin/apache2','-f',str(C/'apache.conf'),'-t'],
                     ['ss','-ltnp','sport = :'+str(port)]):
            if shutil.which(args[0]):subprocess.run(args)
        raise RuntimeError('HTTPS check failed. Database preserved. Review diagnostics before sharing.') from None

def deploy(conf):
    host,port=conf['host'],conf['port']
    os.chdir(ROOT)
    if not (C/'smile-db-ready').exists():
        if not globals().get('offline_dir'):cmd('bash','packages.sh')
        else:cmd('systemctl','enable','--now','mariadb','cron')
        import pwd
        try:account=pwd.getpwnam('smilebot')
        except KeyError:
            cmd('useradd','--system','--user-group','--no-create-home','--home-dir',D,'--shell','/usr/sbin/nologin','smilebot')
            account=pwd.getpwnam('smilebot')
        check(account.pw_dir==str(D) and account.pw_uid!=0 and account.pw_shell=='/usr/sbin/nologin','Unexpected smilebot account')
    if not conf['cert']:
        check(not globals().get('offline_dir'),'Missing TLS certificate for offline store')
        cmd('certbot','certonly','--standalone','--preferred-challenges','http','--cert-name',host,'-d',host,'--keep-until-expiring')
        live=Path('/etc/letsencrypt/live')/host
        conf.update(cert=str(live/'fullchain.pem'),key=str(live/'privkey.pem'))
        (ROOT/'shop.json').write_text(json.dumps(conf))
    check((C/'tls/manual').exists() or matches(host,conf['cert'],conf['key']),'Invalid certificate or key path')
    run_setup(host,port)
    try:
        LINK.parent.mkdir(exist_ok=True,mode=0o755)
        check(safe(LINK.parent),'Unsafe legacy directory')
        if not os.path.lexists(LINK):
            with LINK.open('x') as out:json.dump(dict(host=host,port=port),out)
        else:
            check(safe(LINK) and json.loads(LINK.read_text())==dict(host=host,port=port),'Existing panel link preserved')
    except Exception:
        print('Sidebar link unavailable. Use the HTTPS URL above. Existing metadata preserved.')
def safe(p):
    return not p.is_symlink() and p.stat().st_uid==0 and not p.stat().st_mode & 0o022
def main(install_patch=None):
    check(os.geteuid()==0 and os.uname().machine=='x86_64' and 'VERSION_CODENAME=noble' in Path('/etc/os-release').read_text(),'Requires Ubuntu 24.04 amd64 root')
    os.umask(0o022)
    lock=open('/run/smile-deploy.lock','a')
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    os.environ.pop('OVERAL_CONFIG',None)
    if not sys.stdin.isatty() and not globals().get('offline_dir'):
        tty=os.open('/dev/tty',os.O_RDWR)
        os.dup2(tty,0)
        os.close(tty)
        sys.stdin=open(0,'r',closefd=False)
    if os.path.lexists(ROOT):
        check(safe(ROOT) and all(f.is_file() and safe(f) for f in (ROOT/'version',ROOT/'shop.json')) and (ROOT/'version').read_text().strip()==VERSION,'Different store found. Nothing overwritten.')
        conf=json.loads((ROOT/'shop.json').read_text())
        if (ROOT/'.activated').exists():
            cmd('systemctl','is-active','--quiet','smile-shop')
            print('Store already activated:',conf['host'],conf['port'])
            return
    else:
        for path in (C,D,LINK,'/etc/cron.d/smile-sales','/etc/systemd/system/smile-shop.service','/etc/apache2/apache2.conf','/var/lib/mysql/mysql.ibd','/etc/overal/smile-db-ready'):
            check(not os.path.lexists(path),'Existing service or installation: '+str(path))
        for kind in ('passwd','group'):
            check(subprocess.run(['getent',kind,'smilebot'],stdout=subprocess.DEVNULL).returncode==2,'Account collision: smilebot')
        check(shutil.disk_usage('/opt').free>2000000000,'Insufficient disk space')
        with tempfile.TemporaryDirectory() as work:
            auto=Path(work)/'panel.py'
            if 'discover_panel' in globals():unit,exe,db,listeners=discover_panel()
            else:
                fetch(AUTO,PIN,auto)
                unit,exe,db,listeners=runpy.run_path(str(auto))['discover']()
            print('Existing panel left running:',unit,flush=True)
            if not shutil.which('openssl'):
                cmd('apt-get','update','-qq')
                cmd('apt-get','install','-y','openssl','ca-certificates')
            conf=configuration(db)
            bundle=Path(work)/ARCHIVE
            if globals().get('offline_dir'):
                bundle=offline_dir/ARCHIVE
                check(hashlib.sha256(bundle.read_bytes()).hexdigest()==SHA,'Invalid store package')
            else:fetch(BASE+ARCHIVE,SHA,bundle)
            with tempfile.TemporaryDirectory(dir='/opt') as stage:
                with tarfile.open(bundle) as archive:
                    check(all(m.name.split('/')[0]=='sales' and (m.isfile() or m.isdir()) for m in archive),'Invalid store bundle')
                    archive.extractall(stage,filter='data')
                folder=Path(stage)/'sales'
                prepare(folder)
                folder.chmod(0o755)
                (folder/'shop.json').write_text(json.dumps(conf))
                (folder/'shop.json').chmod(0o600)
                folder.rename(ROOT)
    deploy(conf)
    if install_patch:
        install_patch(initial=True)
        if globals().get('offline_dir'):
            print('Store installed offline. Run SmileFull.pyz --activate when Telegram is reachable.')
            return
        cmd('php',ROOT/'manage.php','first')
        if input('Configure outbound Telegram proxy now? [y/N] ').strip().lower()=='y':
            import getpass
            proxy=getpass.getpass('Proxy URL e.g. socks5h://host:port (empty for direct): ')
            cmd('php',ROOT/'manage.php','proxy',input=proxy.encode())
    print('Use a NEW Telegram bot. Keep its credentials private.',flush=True)
    cmd('php','activate.php')
    (ROOT/'.activated').touch()
    print('Store and Mini App activated.')
if __name__=='__main__':
    try:main()
    except Exception as e:sys.exit('Store setup stopped: '+str(e))
