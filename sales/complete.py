#!/usr/bin/env python3
import argparse,base64,os,sys,runpy,tempfile,time,zlib,subprocess,fcntl
from pathlib import Path
PANEL_SOURCE=''
SHOP_SOURCE=''
PATCH_SOURCE=''
MERGE_SOURCE=''
def unpack(source):
    ns={'__name__':'embedded'}
    exec(compile(zlib.decompress(base64.b64decode(source)),'<Smile>','exec'),ns)
    return ns

def panel(shop,offline=None):
    check,cmd=shop['check'],shop['cmd']
    root=Path('/opt/vpn-ui')
    lock=open('/run/smile-deploy.lock','a')
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    with tempfile.TemporaryDirectory() as work:
        lib=unpack(PANEL_SOURCE)
        if os.path.lexists(root):
            unit,exe,db,_=lib['discover']()
            check(exe.parent==root,'Different panel found')
            print('Existing panel preserved:',unit,lib['snapshot'](db))
            return False
        for path in ['/usr/bin/vpn-ui','/usr/local/bin/vpn-ui','/etc/vpn-ui','/usr/local/bin/smile-panel','/etc/systemd/system/vpn-ui.service.d','/etc/systemd/system/vpn-ui.service']:
            check(not os.path.lexists(path),'Existing installation: '+path)
        units=subprocess.check_output(['systemctl','list-unit-files','--no-legend','--no-pager','--type=service'],text=True)
        check(not {'vpn-ui.service','smile-panel.service'}.intersection(units.split()),'Existing panel service found')
        state=subprocess.check_output(['systemctl','show','-p','LoadState','--value','vpn-ui.service'],text=True).strip()
        check(state=='not-found','Existing vpn-ui service or alias found')
        xui='x-ui.service' in units.split()
        if xui or os.path.lexists('/etc/x-ui') or os.path.lexists('/usr/local/x-ui'):
            print('Separate installation in /opt/vpn-ui. Leaving x-ui unchanged.',flush=True)
        with tempfile.TemporaryDirectory(dir='/opt') as stage:
            exe=lib['download'](Path(stage),offline) if offline else lib['download'](Path(stage))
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
                check(unit=='vpn-ui.service' and actual==exe and db==root/'vpn-ui.db','Unexpected panel path')
                print('Panel ready:',unit,lib['snapshot'](db))
                return True
            except Exception:
                if i==39:raise
                time.sleep(1)

def main():
    parser=argparse.ArgumentParser()
    group=parser.add_mutually_exclusive_group()
    group.add_argument('--upgrade',action='store_true',help='Upgrade existing Smile panel and its installed shop')
    group.add_argument('--upgrade-panel',action='store_true',help='Upgrade only the Smile panel and embedded Xray')
    group.add_argument('--panel-only',action='store_true')
    group.add_argument('--shop-only',action='store_true',help='Update an existing isolated shop')
    group.add_argument('--import-xui',metavar='DB_OR_ZIP')
    parser.add_argument('--ids',help='Comma separated source inbound IDs')
    parser.add_argument('--apply',action='store_true')
    parser.add_argument('--random-path',action='store_true',help='Rotate the existing shop path and sync Telegram')
    parser.add_argument('--offline',type=Path,help='Read the panel archive from SmileOffline.pyz without running its installer')
    group.add_argument('--full-offline',action='store_true',help='Install panel and store locally from SmileFull.pyz')
    group.add_argument('--activate',action='store_true',help='Finish Telegram setup after offline installation')
    args=parser.parse_args()
    packed=globals().get('local_bundle')
    if args.upgrade_panel and packed:args.offline=Path(sys.argv[0]).resolve()
    if packed and not any((args.upgrade_panel,args.activate,args.shop_only,args.panel_only,args.import_xui)):
        if args.upgrade:parser.error('Use the online updater for upgrades')
        args.full_offline=True
    if args.full_offline and not packed:parser.error('Run SmileFull.pyz for full offline setup')
    if args.offline and not (args.panel_only or args.upgrade_panel):parser.error('Use --panel-only with --offline')
    for key in list(os.environ):
        if key.startswith(('VPNUI_', 'XUI_', 'XRAY_')):os.environ.pop(key)
    if args.random_path and not (args.upgrade or args.shop_only):parser.error('Use --upgrade or --shop-only with --random-path')
    if not args.import_xui and (args.apply or args.ids is not None):parser.error('Use --import-xui')
    shop,patch=unpack(SHOP_SOURCE),unpack(PATCH_SOURCE)
    check,cmd=shop['check'],shop['cmd']
    check(os.geteuid()==0 and os.uname().machine=='x86_64' and 'VERSION_CODENAME=noble' in Path('/etc/os-release').read_text() and Path('/run/systemd/system').is_dir(),'Requires Ubuntu 24.04 amd64 with systemd and sudo')
    if args.import_xui:
        selected={int(v) for v in args.ids.split(',')} if args.ids!=None else set()
        with open('/run/smile-deploy.lock','a') as lock,tempfile.TemporaryDirectory() as work:
            fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
            return unpack(MERGE_SOURCE)['transfer'](unpack(PANEL_SOURCE),args.import_xui,selected,args.apply)
    shop['discover_panel']=unpack(PANEL_SOURCE)['discover']
    cli=Path('/usr/bin/smile-panel')
    if not args.shop_only and os.path.lexists(cli):
        check(not cli.is_symlink() and cli.is_file() and shop['safe'](cli) and b'VPNUI_BIN' in cli.read_bytes(),'Unexpected smile-panel command')
    def update_store():
        patch['upgrade']()
        if args.random_path:cmd('python3','-I',shop['ROOT']/'manage.py','--random-path')
    if args.upgrade_panel or args.upgrade:
        with open('/run/smile-deploy.lock','a') as lock:
            fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
            unpack(PANEL_SOURCE)['main'](args.offline,keep_menu=args.upgrade_panel)
        if args.upgrade_panel:return
        if (shop['ROOT']/'.activated').is_file():update_store()
        elif shop['ROOT'].exists():print('Unrecognized or unfinished shop preserved. Check its status.')
        return
    if args.shop_only:
        return update_store()
    if args.activate:
        check((shop['ROOT']/'shop.json').exists(),'Offline shop not installed')
        return shop['main'](patch['upgrade'])
    if packed:
        args.offline=Path(sys.argv[0]).resolve()
        if args.full_offline and not (shop['ROOT']/'.activated').exists():
            shop['offline_dir']=packed
            check(not Path('/etc/apache2/apache2.conf').exists(),'Existing Apache found')
            if not shop['ROOT'].exists():
                for item in (shop['C'],shop['D'],shop['LINK'],'/var/lib/mysql','/etc/systemd/system/smile-shop.service'):
                    check(not os.path.lexists(item),'Existing service or data: '+str(item))
        install_local_packages(packed,args.full_offline)
    if not args.panel_only and not packed and not sys.stdin.isatty():
        fd=os.open('/dev/tty',os.O_RDWR)
        os.dup2(fd,0)
        os.close(fd)
        sys.stdin=open(0,'r',closefd=False)
    include=args.full_offline
    if not args.panel_only and not args.full_offline:
        answer=input('Install or update Telegram sales bot and Mini App? [y/N] ').strip().lower()
        check(answer in ('','y','n','yes','no'),'Answer y or n')
        include=answer in ('y','yes')
    if not Path('/opt/vpn-ui').exists():
        import shutil
        if args.offline:
            check(args.offline.is_file(),'Offline package not found')
            for name in ('systemctl','bash','openssl','ip','ss','iptables','tar'):
                check(shutil.which(name),'Missing command: '+name)
        else:
            packages=['curl','ca-certificates','openssl','iproute2','iptables','unzip','tar','cron']
            missing=[p for p in packages if subprocess.run(['dpkg-query','-W','-f=${db:Status-Status}',p],capture_output=True,text=True).stdout!='installed']
            if missing:
                print('Installing missing packages:',*missing,flush=True)
                cmd('apt-get','-o','Acquire::Retries=1','-o','Acquire::http::Timeout=15','update')
                cmd('apt-get','install','-y','--no-install-recommends',*missing,env={**os.environ,'DEBIAN_FRONTEND':'noninteractive','NEEDRESTART_MODE':'l'})
    fresh=panel(shop,args.offline)
    if include:
        if not (shop['ROOT']/'.activated').exists():
            shop['main'](patch['upgrade'])
            if args.full_offline:return
        patch['upgrade']()
        if fresh:
            print('Before linking the shop, configure trusted TLS and the panel subscription URL. Use smile-panel > 17 for TLS.')
if __name__=='__main__':
    try:main()
    except Exception as e:sys.exit('Smile setup stopped: '+str(e))
