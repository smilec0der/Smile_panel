#!/usr/bin/env python3
"""Bootstrap for a live Smile 1.9.4 on Ubuntu 24.04 amd64."""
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
    socket.getaddrinfo(host,443)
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
    custom=input('Fullchain PEM path [Enter: '+('use matching certificate' if cert else 'issue via Let’s Encrypt on port 80')+']: ').strip()
    if custom:
        cert=custom
        key=input('Private key PEM path: ').strip()
        check(os.path.isabs(cert) and os.path.isabs(key) and matches(host,cert,key),'Invalid certificate, domain or chain')
    if not cert:
        check(free(80),'Port 80 busy. Provide existing fullchain and key paths. No service stopped.')
        print('Certbot will request a certificate for',host,'using HTTP-01. DNS must point directly to this host.')
    return dict(host=host,port=port,cert=cert,key=key)
PREVIOUS='7421d0866c6da92b10aaf1125fea5f1cdad7311ea59508fc2bdf5d0742872470'
def restore_defaults(host,port):
    template=ROOT/'apache.template'
    apache=Path('/etc/overal/apache.conf')
    dbconf=Path('/etc/mysql/mariadb.conf.d/85-smile.cnf')
    old='ServerRoot "/etc/overal"\nServerName DOMAIN:PORTNUM\nListen PORTNUM\nPidFile /run/smile-shop/httpd.pid\nDefaultRuntimeDir /run/smile-shop\nLoadModule mpm_prefork_module /usr/lib/apache2/modules/mod_mpm_prefork.so\nLoadModule authz_core_module /usr/lib/apache2/modules/mod_authz_core.so\nLoadModule dir_module /usr/lib/apache2/modules/mod_dir.so\nLoadModule mime_module /usr/lib/apache2/modules/mod_mime.so\nLoadModule rewrite_module /usr/lib/apache2/modules/mod_rewrite.so\nLoadModule ssl_module /usr/lib/apache2/modules/mod_ssl.so\nLoadModule php_module /usr/lib/apache2/modules/libphp8.3.so\nUser www-data\nGroup www-data\nTypesConfig /etc/mime.types\nDirectoryIndex index.php index.html\nServerTokens Prod\nServerSignature Off\nTraceEnable Off\nStartServers 1\nMinSpareServers 1\nMaxSpareServers 2\nMaxRequestWorkers 4\nMaxConnectionsPerChild 250\nKeepAliveTimeout 2\nTimeout 90\nErrorLog /var/log/smile-shop/error.log\nSSLEngine on\nSSLProtocol -all +TLSv1.2 +TLSv1.3\nSSLCertificateFile /etc/overal/tls/active/cert.pem\nSSLCertificateKeyFile /etc/overal/tls/active/key.pem\nDocumentRoot /opt/smile-shop/www\n<Directory />\n Require all denied\n AllowOverride None\n</Directory>\n<Directory /opt/smile-shop/www/overal-bot>\n Options FollowSymLinks\n AllowOverride All\n Require all granted\n php_admin_flag display_errors Off\n php_admin_flag session.cookie_secure On\n php_admin_flag session.cookie_httponly On\n php_admin_value memory_limit 96M\n <FilesMatch "\\.php$">\n  SetHandler application/x-httpd-php\n </FilesMatch>\n</Directory>\n'
    new='ServerRoot "/etc/overal"\nServerName DOMAIN:PORTNUM\nListen PORTNUM\nPidFile /run/smile-shop/httpd.pid\nDefaultRuntimeDir /run/smile-shop\nLoadModule mpm_prefork_module /usr/lib/apache2/modules/mod_mpm_prefork.so\nLoadModule authz_core_module /usr/lib/apache2/modules/mod_authz_core.so\nLoadModule dir_module /usr/lib/apache2/modules/mod_dir.so\nLoadModule mime_module /usr/lib/apache2/modules/mod_mime.so\nLoadModule rewrite_module /usr/lib/apache2/modules/mod_rewrite.so\nLoadModule ssl_module /usr/lib/apache2/modules/mod_ssl.so\nLoadModule php_module /usr/lib/apache2/modules/libphp8.3.so\nUser www-data\nGroup www-data\nTypesConfig /etc/mime.types\nDirectoryIndex index.php index.html\nServerTokens Prod\nServerSignature Off\nTraceEnable Off\nKeepAliveTimeout 2\nTimeout 90\nErrorLog /var/log/smile-shop/error.log\nSSLEngine on\nSSLProtocol -all +TLSv1.2 +TLSv1.3\nSSLCertificateFile /etc/overal/tls/active/cert.pem\nSSLCertificateKeyFile /etc/overal/tls/active/key.pem\nDocumentRoot /opt/smile-shop/www\n<Directory />\n Require all denied\n AllowOverride None\n</Directory>\n<Directory /opt/smile-shop/www/overal-bot>\n Options FollowSymLinks\n AllowOverride All\n Require all granted\n php_admin_flag display_errors Off\n php_admin_flag session.cookie_secure On\n php_admin_flag session.cookie_httponly On\n <FilesMatch "\\.php$">\n  SetHandler application/x-httpd-php\n </FilesMatch>\n</Directory>\n'
    limits='[mysqld]\ninnodb_buffer_pool_size=64M\nmax_connections=24\nkey_buffer_size=8M\nbind-address=127.0.0.1\n'
    backup=None
    def render(text):
        return text.replace('DOMAIN',host).replace('PORTNUM',str(port))
    def write(path,data):
        with tempfile.NamedTemporaryFile(dir=path.parent,delete=False) as tmp:
            tmp.write(data.encode())
            os.fchmod(tmp.fileno(),path.stat().st_mode & 0o777)
        os.replace(tmp.name,path)
    for path,before,after in [(template,old,new),(apache,render(old),render(new)),(dbconf,limits,'[mysqld]\nbind-address=127.0.0.1\n')]:
        if not path.exists():continue
        if path.is_symlink() or path.stat().st_uid!=0 or path.read_bytes()!=before.encode():
            if path.is_symlink() or path.read_bytes()!=after.encode():print('Keeping custom settings:',path)
            continue
        if backup is None:
            backup=Path(tempfile.mkdtemp(dir=ROOT,prefix='.previous-defaults-'))
            print('Store config backup:',backup,flush=True)
        shutil.copy2(path,backup/path.name)
        write(path,after)
        if path==apache:
            try:
                cmd('/usr/sbin/apache2','-f',path,'-t')
                cmd('systemctl','reload','smile-shop')
            except BaseException:
                write(path,before)
                raise
        if path==dbconf:print('MariaDB defaults apply on next service restart. No shared database restart performed.')
def trusted_root():
    def owned(p):
        return not p.is_symlink() and p.stat().st_uid==0 and not p.stat().st_mode & 0o022
    return (ROOT.is_dir() and owned(ROOT) and
            all(p.is_file() and owned(p) for p in (ROOT/'shop.json',ROOT/'version')) and
            (ROOT/'version').read_text().strip() in (SHA,PREVIOUS))

def store_conflicts():
    result=[]
    for name in ('/etc/overal','/var/lib/overal','/etc/cron.d/smile-sales','/etc/systemd/system/smile-shop.service','/etc/apache2/apache2.conf','/var/lib/mysql/mysql.ibd'):
        path=Path(name)
        if not os.path.lexists(path):continue
        if (name in ('/etc/overal','/var/lib/overal') and not path.is_symlink() and path.is_dir()
                and not path.is_mount() and path.stat().st_uid==0 and not path.stat().st_mode & 0o022
                and not any(path.iterdir())):
            continue
        result.append(name)
    return result

def main():
    check(os.geteuid()==0 and os.uname().machine=='x86_64','Root and Linux amd64 required')
    check('VERSION_CODENAME=noble' in Path('/etc/os-release').read_text(),'This combined installer targets Ubuntu 24.04')
    os.umask(0o022)
    lock=open('/run/smile-deploy.lock','a')
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    with tempfile.TemporaryDirectory() as work:
        work=Path(work)
        auto=work/'panel.py'
        fetch(AUTO,PIN,auto)
        panel=runpy.run_path(str(auto))
        unit,exe,db,listeners=panel['discover']()
        print('Active panel:',unit,exe,db,panel['snapshot'](db),flush=True)
        check(shutil.disk_usage(exe.parent).free>2*exe.stat().st_size+3*db.stat().st_size+2200000000,'Insufficient disk space for packages and backup')
        marker=ROOT/'shop.json'
        existing=os.path.lexists(ROOT)
        conflicts=[] if existing and trusted_root() else ([str(ROOT)] if existing else store_conflicts())
        if conflicts:
            print('Store setup blocked. Existing paths:',', '.join(conflicts),flush=True)
            print('Store markers present:',', '.join(x for x in ('config.php','shop.json','smile-db-ready','apache.conf','tls') if not Path('/etc/overal').is_symlink() and os.path.lexists('/etc/overal/'+x)) or 'none',flush=True)
            if '--check' in sys.argv:return
            check('--panel-on-conflict' in sys.argv,'Store left untouched. Use --panel-on-conflict to upgrade only the panel when blocked.')
            cmd('/usr/bin/python3',auto)
            print('PANEL ONLY. Store and Mini App setup skipped. No existing store files changed.')
            return
        if '--check' in sys.argv:
            print('Store:', 'recognized' if existing else 'no conflicting paths')
            return
        if not sys.stdin.isatty():
            tty=os.open('/dev/tty',os.O_RDWR)
            os.dup2(tty,0)
            os.close(tty)
            sys.stdin=open(0,'r',closefd=False)
        if existing:
            conf=json.loads(marker.read_text())
        else:
            if not shutil.which('openssl'):
                cmd('apt-get','update','-qq')
                cmd('apt-get','install','-y','openssl','ca-certificates')
            conf=configuration(db)
            bundle=work/'sales.tar.gz'
            fetch(BASE+ARCHIVE,SHA,bundle)
            Path('/opt').mkdir(exist_ok=True)
            with tempfile.TemporaryDirectory(dir='/opt') as stage:
                with tarfile.open(bundle) as archive:
                    check(all(m.name.split('/')[0]=='sales' and (m.isfile() or m.isdir()) for m in archive),'Invalid store bundle')
                    archive.extractall(stage,filter='data')
                folder=Path(stage)/'sales'
                folder.chmod(0o755)
                (folder/'version').write_text(SHA)
                (folder/'shop.json').write_text(json.dumps(conf))
                (folder/'shop.json').chmod(0o600)
                check(not store_conflicts() and not os.path.lexists(ROOT),'Store paths changed during setup.')
                folder.rename(ROOT)
        host,port=conf['host'],conf['port']
        os.chdir(ROOT)
        ready=Path('/etc/overal/smile-db-ready').exists()
        if ready and Path('/etc/systemd/system/smile-shop.service').exists() and Path('/etc/overal/shop.json').exists():
            cmd('/usr/bin/python3',auto)
            restore_defaults(host,port)
            print('Existing store kept. If activation was incomplete, run sudo php /opt/smile-shop/activate.php')
            return
        if not ready:
            import time
            pre=Path(tempfile.mkdtemp(dir=exe.parent,prefix=".smile-preflight-"))
            print("Private pre-install database backup:",pre,flush=True)
            deadline=time.monotonic()+180
            def limit(*args):
                check(time.monotonic()<deadline,'Database backup timed out; installation stopped.')
            with closing(sqlite3.connect(db.as_uri()+'?mode=ro',uri=True)) as src, closing(sqlite3.connect(pre/db.name)) as dst:
                src.backup(dst,pages=256,progress=limit)
            panel['snapshot'](pre/db.name)
            cmd('bash','packages.sh')
        if not Path('/etc/overal/tls/manual').exists() and conf['cert'] and not matches(host,conf['cert'],conf['key']):
            conf['cert']=input('Correct fullchain PEM path: ').strip()
            conf['key']=input('Correct key PEM path: ').strip()
            marker.write_text(json.dumps(conf))
        if not conf['cert']:
            cmd('certbot','certonly','--standalone','--preferred-challenges','http','--cert-name',host,'-d',host,'--keep-until-expiring')
            live=Path('/etc/letsencrypt/live')/host
            conf.update(cert=str(live/'fullchain.pem'),key=str(live/'privkey.pem'))
            marker.write_text(json.dumps(conf))
        check(matches(host,conf['cert'],conf['key']) or Path('/etc/overal/tls/manual').exists(),'Missing or invalid certificate')
        cmd('bash','setup.sh',host,str(port))
        restore_defaults(host,port)
        check(panel['ready'](unit,exe,db,listeners),'Original panel listeners have changed. Check services.')
        cmd('/usr/bin/python3',auto)
        print('Panel verified. Activating Telegram store. Token stays out of command history.',flush=True)
        cmd('php','activate.php')
        print('Done. Configure the panel server, payment settings and shared plans in the shop admin.')
if __name__=='__main__':
    try:main()
    except Exception as e:sys.exit('Smile setup stopped: '+str(e))
