#!/usr/bin/env python3
import argparse,base64,os,sys,runpy,tempfile,time,zlib,subprocess,fcntl
from pathlib import Path
SHOP_SOURCE=''
PATCH_SOURCE=''
MERGE_SOURCE=''
def unpack(source):
    ns={'__name__':'embedded'}
    exec(compile(zlib.decompress(base64.b64decode(source)),'<Smile>','exec'),ns)
    return ns

def panel(shop):
    check,cmd=shop['check'],shop['cmd']
    root=Path('/opt/vpn-ui')
    lock=open('/run/smile-deploy.lock','a')
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    with tempfile.TemporaryDirectory() as work:
        helper=Path(work)/'auto.py'
        shop['fetch'](shop['AUTO'],shop['PIN'],helper)
        lib=runpy.run_path(str(helper))
        if os.path.lexists(root):
            unit,exe,db,_=lib['discover']()
            check(exe.parent==root,'Different panel found')
            print('Existing panel preserved:',unit,lib['snapshot'](db))
            return False
        for path in ['/usr/bin/vpn-ui','/usr/local/bin/vpn-ui','/etc/vpn-ui','/etc/x-ui','/usr/local/x-ui','/etc/systemd/system/vpn-ui.service']:
            check(not os.path.lexists(path),'Existing installation: '+path)
        units=subprocess.check_output(['systemctl','list-unit-files','--no-legend','--no-pager','--type=service'],text=True)
        check(not {'vpn-ui.service','x-ui.service','smile-panel.service'}.intersection(units.split()),'Existing panel service found')
        with tempfile.TemporaryDirectory(dir='/opt') as stage:
            exe=lib['download'](Path(stage))
            root.mkdir(mode=0o700)
            exe=exe.rename(root/exe.name)
        os.umask(0o077)
        for args in [('install-menu',),('cert','-selfsign'),('--random','--systemd')]:
            print('Initializing',args[0],file=sys.stderr,flush=True)
            cmd(exe,*args,cwd=root,timeout=120)
        cmd('systemctl','daemon-reload')
        cmd('systemctl','enable','--now','vpn-ui.service')
        for i in range(40):
            try:
                unit,actual,db,_=lib['discover']()
                check(actual==exe,'Unexpected panel path')
                print('Panel ready:',unit,lib['snapshot'](db))
                return True
            except Exception:
                if i==39:raise
                time.sleep(1)

def main():
    parser=argparse.ArgumentParser()
    group=parser.add_mutually_exclusive_group()
    group.add_argument('--panel-only',action='store_true')
    group.add_argument('--shop-only',action='store_true',help='Update an existing isolated shop')
    group.add_argument('--import-xui',metavar='DB_OR_ZIP')
    parser.add_argument('--ids',help='Comma separated source inbound IDs')
    parser.add_argument('--apply',action='store_true')
    args=parser.parse_args()
    if not args.import_xui and (args.apply or args.ids is not None):parser.error('Use --import-xui')
    shop,patch=unpack(SHOP_SOURCE),unpack(PATCH_SOURCE)
    check,cmd=shop['check'],shop['cmd']
    check(os.geteuid()==0 and os.uname().machine=='x86_64' and 'VERSION_CODENAME=noble' in Path('/etc/os-release').read_text() and Path('/run/systemd/system').is_dir(),'Requires Ubuntu 24.04 amd64 with systemd and sudo')
    if args.import_xui:
        selected={int(v) for v in args.ids.split(',')} if args.ids!=None else set()
        with open('/run/smile-deploy.lock','a') as lock,tempfile.TemporaryDirectory() as work:
            fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
            helper=Path(work)/'auto.py'
            shop['fetch'](shop['AUTO'],shop['PIN'],helper)
            return unpack(MERGE_SOURCE)['transfer'](runpy.run_path(str(helper)),args.import_xui,selected,args.apply)
    if args.shop_only:
        return patch['upgrade']()
    if not args.panel_only and not sys.stdin.isatty():
        fd=os.open('/dev/tty',os.O_RDWR)
        os.dup2(fd,0)
        os.close(fd)
        sys.stdin=open(0,'r',closefd=False)
    include=False
    if not args.panel_only:
        answer=input('Install or update Telegram sales bot and Mini App? [y/N] ').strip().lower()
        check(answer in ('','y','n','yes','no'),'Answer y or n')
        include=answer in ('y','yes')
    if not Path('/opt/vpn-ui').exists():
        cmd('apt-get','update','-qq')
        cmd('apt-get','install','-y','--no-install-recommends','curl','ca-certificates','openssl','iproute2','iptables','unzip','tar','cron',env={**os.environ,'DEBIAN_FRONTEND':'noninteractive','NEEDRESTART_MODE':'l'})
    fresh=panel(shop)
    if include:
        if not (shop['ROOT']/'.activated').exists():
            shop['main'](patch['upgrade'])
        patch['upgrade']()
        if fresh:
            print('Before linking the shop, configure trusted TLS and the panel subscription URL. Use vpn-ui > 17 for TLS.')
if __name__=='__main__':
    try:main()
    except Exception as e:sys.exit('Smile setup stopped: '+str(e))
