#!/usr/bin/env python3
"""Upgrade a running isolated Smile store. Release packages embed a checked file manifest."""
import os,sys,stat,subprocess,base64,json,zlib,hashlib,shutil,tempfile,grp,fcntl
from pathlib import Path
R=Path('/opt/smile-shop')
C=Path('/etc/smile-shop')
PAYLOAD=''
def digest(data):return hashlib.sha256(data).hexdigest()
def check(cond,msg):
    if not cond:raise RuntimeError(msg)
def cmd(*args):subprocess.run(args,check=True)
def write(path,data,group,mode):
    with tempfile.NamedTemporaryFile(dir=path.parent,delete=False) as t:
        t.write(data)
        os.fchown(t.fileno(),0,group)
        os.fchmod(t.fileno(),mode)
    os.replace(t.name,path)
def secure(p):
    return not p.is_symlink() and p.stat().st_uid==0 and not p.stat().st_mode&0o022
def menu(source):
    if '/opt/smile-shop/manage.py' in source:return source
    if all(k in source for k in ('17) item_ssl ;;','choose [0-17]',"printf '    %s9)")):
        return source.replace("printf '    %s9)", "printf '    18) SmileXray Telegram Shop\\n'\n    printf '    %s9)").replace('choose [0-17]','choose [0-18]').replace('17) item_ssl ;;','17) item_ssl ;;\n            18) python3 -I /opt/smile-shop/manage.py || true ;;')
    check('bash' in source.splitlines()[0],'Unrecognized vpn-ui command. No changes.')
    prefix='if [[ $# == 0 && -t 0 ]]; then\n    printf \'\\n[Enter] VPN Panel    [18] SmileXray Telegram Shop\\n\'\n    read -r sx_choice\n    if [[ "$sx_choice" == 18 ]]; then exec python3 -I /opt/smile-shop/manage.py; fi\nfi\n'
    return source.replace('\n','\n'+prefix,1)
def upgrade(initial=False):
    check(os.geteuid()==0,'Requires sudo')
    os.umask(0o077)
    os.environ.pop('OVERAL_CONFIG',None)
    if not initial:lock=open('/run/smile-deploy.lock','a');fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    check(secure(R) and secure(C) and (C/'smile-db-ready').exists() and (R/'version').read_text().strip()=='isolated-7ab8b172d5159e8ef0b8e3b15346ce92694d19fa1ca923330cf8c028de848b69','Requires the existing separate Smile .4 store')
    group=grp.getgrnam('smilebot').gr_gid
    manifest=json.loads(zlib.decompress(base64.b64decode(PAYLOAD)))
    changes={}
    for rel,(old,value) in manifest.items():
        data=base64.b64decode(value)
        targets=[R/rel]
        if rel.startswith('overal/'):targets.append(R/'www/overal-bot'/rel[7:])
        for p in targets:
            check(p.resolve()==p and secure(p.parent),'Unexpected path '+str(p))
            if p.exists():
                check(secure(p),'Unsafe file '+str(p))
                if p.read_bytes()==data:continue
                check(digest(p.read_bytes()) in old,'Modified file preserved: '+str(p))
            else:check(not old[0],'Missing original: '+str(p))
            changes[p]=(data,group if 'www' in p.parts else 0,0o640 if 'www' in p.parts else 0o644)
    # Serve only subscription IDs and their downloads at the site root.
    route='\n# Smile public subscriptions\nRewriteEngine On\nRewriteRule ^/s/[a-f0-9]{32}(/configs/[A-Za-z0-9_-]{1,128})?$ /overal-bot/settings/smileSub.php [END]\n'
    for p in (C/'apache.conf',R/'apache.template'):
        check(secure(p),'Unexpected Apache configuration')
        if route not in p.read_text():
            changes[p]=(p.read_bytes()+route.encode(),p.stat().st_gid,stat.S_IMODE(p.stat().st_mode))
    gift=Path('/etc/cron.d/smilexray-gifts')
    job=b'* * * * * smilebot /usr/bin/php /opt/smile-shop/gifts.php\n'
    if os.path.lexists(gift):check(secure(gift) and gift.read_bytes()==job,'Custom gift job found')
    else:changes[gift]=(job,0,0o644)
    cron=Path('/etc/cron.d/smilexray-poll')
    schedule=b'* * * * * smilebot /usr/bin/php /opt/smile-shop/poll.php\n'
    if os.path.lexists(cron):check(secure(cron) and cron.read_bytes()==schedule,'Custom poll job found')
    else:changes[cron]=(schedule,0,0o644)
    cli=Path(shutil.which('smile-panel') or shutil.which('vpn-ui') or '/usr/bin/smile-panel').resolve()
    check(cli.is_file() and secure(cli) and secure(cli.parent),'Unexpected vpn-ui command')
    code=menu(cli.read_text()).encode()
    if cli.read_bytes()!=code:changes[cli]=(code,0,0o755)
    backup=Path(tempfile.mkdtemp(dir=R,prefix='.sx-backup-'))
    print('Private file backup:',backup,flush=True)
    for p,(data,g,m) in changes.items():
        if p.exists():
            dest=backup/str(p).lstrip('/')
            dest.parent.mkdir(parents=True,exist_ok=True)
            shutil.copy2(p,dest)
        if p.suffix=='.php':
            subprocess.run(['php','-l'],input=data,stdout=subprocess.DEVNULL,check=True)
        if p==cli:subprocess.run(['bash','-n'],input=data,check=True)
        if p.suffix=='.py':compile(data,str(p),'exec')
    done=[]
    try:
        for p,(data,g,m) in changes.items():
            write(p,data,g,m);done.append(p)
        if changes:
            cmd('/usr/sbin/apache2','-f',C/'apache.conf','-t')
            cmd('systemctl','reload','smile-shop')
        cfg=json.loads((C/'shop.json').read_text())
        host,port=cfg['host'],cfg['port']
        base=(C/'basepath').read_text().strip() if (C/'basepath').exists() else 'overal-bot'
        cmd('curl','-q','--noproxy','*','--retry','4','--retry-connrefused','-fsS','--max-time','12','--resolve',f'{host}:{port}:127.0.0.1','-o','/dev/null',f'https://{host}:{port}/{base}/panel/login.php')
        if not initial:cmd('php',R/'manage.php','brand')
    except BaseException:
        for p in reversed(done):
            dest=backup/str(p).lstrip('/')
            if dest.exists():write(p,dest.read_bytes(),changes[p][1],stat.S_IMODE(dest.stat().st_mode))
            else:p.unlink()
        if done:subprocess.run(['systemctl','reload','smile-shop'])
        raise
    print('SmileXray installed. Run sudo smile-panel > 18.')
    if initial:return
    if not (C/'channel').exists():
        if subprocess.run(['php',R/'manage.php','check','@SmileXray']).returncode==0:
            write(C/'channel',b'@SmileXray',group,0o640)
            print('Join required: @SmileXray')
        else:print('Join not enabled. Add bot as channel admin, then smile-panel > 18 > 5.')
    print('Existing Telegram webhook and delivery mode preserved.')
if __name__=='__main__':
    try:upgrade()
    except Exception as e:sys.exit('Shop update stopped: '+str(e))
