"""Bootstrap for the Ubuntu 24.04 amd64 archive. Build via sales/make_full.py."""
import hashlib,json,os,shutil,subprocess,sys,tempfile,zipfile
from pathlib import Path

def install_local_packages(root,full):
    packages=(root/'packages').read_text().split() if full else []
    packages+=['curl','ca-certificates','openssl','iproute2','iptables','unzip','tar','cron','nftables']
    (root/'local.list').write_text(f'deb [trusted=yes] file:{root} ./\n')
    for directory in ('lists','archives'):(root/directory/'partial').mkdir(parents=True)
    apt=['apt-get','-o','Dir::Etc::sourcelist='+str(root/'local.list'),'-o','Dir::Etc::sourceparts=-',
         '-o','Dir::State::lists='+str(root/'lists'),'-o','Dir::Cache::archives='+str(root/'archives'),
         '-o','Dir::Cache::pkgcache=','-o','Dir::Cache::srcpkgcache=','-o','Acquire::Languages=none']
    env=dict(os.environ,DEBIAN_FRONTEND='noninteractive',NEEDRESTART_MODE='l')
    subprocess.run(apt+['update','-qq'],env=env,check=True)
    install=apt+['install','--no-remove','--no-install-recommends','--no-upgrade','-y']+packages
    subprocess.run(install+['--simulate'],check=True,env=env,stdout=subprocess.DEVNULL)
    if full and not Path('/var/lib/mysql').exists():
        cfg=Path('/etc/mysql/mariadb.conf.d/85-smile.cnf')
        cfg.parent.mkdir(exist_ok=True,parents=True)
        if not cfg.exists():cfg.write_text('[mysqld]\nbind-address=127.0.0.1\n')
    subprocess.run(install,env=env,check=True)

with tempfile.TemporaryDirectory(dir='/var/tmp') as folder,zipfile.ZipFile(sys.argv[0]) as archive:
    local_bundle=Path(folder)
    if '--upgrade-panel' not in sys.argv and '--activate' not in sys.argv and '--shop-only' not in sys.argv:
        for name,sha in json.loads(archive.read('hashes.json')).items():
            if Path(name).name!=name:sys.exit('Invalid filename')
            dst=local_bundle/name
            with archive.open(name) as src,dst.open('xb') as out:shutil.copyfileobj(src,out)
            with dst.open('rb') as f:
                if hashlib.file_digest(f,'sha256').hexdigest()!=sha:sys.exit('Damaged file: '+name)
    exec(compile(archive.read('Smile.py'),'Smile.py','exec'),globals())
