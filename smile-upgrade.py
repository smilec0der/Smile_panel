#!/usr/bin/env python3
"""Smile VPN for the standard vpn-ui 1.9.4 Linux installation."""
from contextlib import closing
import hashlib,os,platform,re,shutil,signal,sqlite3,subprocess,sys,tempfile,time
from pathlib import Path
root=Path('/opt/vpn-ui')
binary=root/'vpn-ui-amd64'
db=root/'vpn-ui.db'

def check(ok,msg):
    if not ok: raise RuntimeError(msg)
def run(*args,**kw):
    subprocess.run(args,check=True,**kw)
def out(*args):
    return subprocess.check_output(args,text=True).strip()
def digest(f):
    h=hashlib.sha256()
    with open(f,'rb') as stream:
        for chunk in iter(lambda:stream.read(1048576),b''): h.update(chunk)
    return h.hexdigest()
def version(f):
    check(out(f,'-v').lstrip('v')=='1.9.4','Only vpn-ui 1.9.4 is supported')
def ports(unit):
    pid=int(out('systemctl','show','--property=MainPID','--value',unit))
    proc=Path('/proc')/str(pid)
    check(pid>1 and (proc/'exe').samefile(binary),'Unexpected service process')
    sockets=set()
    for f in (proc/'fd').iterdir():
        try:sockets.add(os.readlink(f))
        except FileNotFoundError:pass
    result=set()
    for name in ['tcp','tcp6']:
        table=proc/'net'/name
        if not table.exists():continue
        for row in table.read_text().splitlines()[1:]:
            v=row.split()
            if v[3]=='0A' and 'socket:['+v[9]+']' in sockets:result.add(int(v[1].split(':')[1],16))
    check(result,'No active TCP listener')
    return result
def verify_db(file):
    with closing(sqlite3.connect(file.as_uri()+'?mode=ro',uri=True)) as c:
        check(c.execute('pragma quick_check').fetchall()==[('ok',)],'SQLite check failed')
        return c.execute('select count(*) from inbounds').fetchone()[0]
def deploy(new,unit,backup):
    expected=ports(unit)
    staged=backup/'candidate'
    shutil.copy2(new,staged)
    st=binary.stat()
    os.chown(staged,st.st_uid,st.st_gid)
    staged.chmod(st.st_mode & 0o777)
    check(staged.stat().st_dev==binary.stat().st_dev,'Different filesystems')
    old=backup/binary.name
    shutil.copy2(binary,old)
    os.chown(old,st.st_uid,st.st_gid)
    check(digest(binary)==digest(old),'Backup failed')
    print('Private backup:',backup,flush=True)
    swapped=False
    try:
        run('systemctl','stop',unit)
        check(out('systemctl','show','--property=MainPID','--value',unit)=='0','Service still running')
        for f in [db,Path(str(db)+'-wal'),Path(str(db)+'-shm'),Path(str(db)+'-journal')]:
            if f.exists():
                shutil.copy2(f,backup/f.name)
                check(digest(f)==digest(backup/f.name),'Database backup failed')
        count=verify_db(backup/db.name)
        os.sync()
        swapped=True
        os.replace(staged,binary)
        run('systemctl','start',unit)
        for i in range(30):
            time.sleep(2)
            try:
                if expected<=ports(unit):break
            except (RuntimeError,OSError,ValueError):pass
        else:raise RuntimeError('Listener check failed')
        time.sleep(5)
        check(expected<=ports(unit) and verify_db(db)>=count,'Post-install check failed')
    except BaseException:
        print('Recovering original service...',flush=True)
        if swapped:
            run('systemctl','stop',unit)
            shutil.copy2(old,staged)
            os.chown(staged,st.st_uid,st.st_gid)
            os.replace(staged,binary)
        run('systemctl','start',unit)
        raise
def main():
    import fcntl
    check(os.geteuid()==0 and platform.machine()=='x86_64','Requires root on Linux amd64')
    lock=open('/run/smile-vpn.lock','a')
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    check(all(f.is_file() and not f.is_symlink() for f in [binary,db]),'Expected standard installation under /opt/vpn-ui')
    version(binary)
    unit=out(binary,'info','--get','systemdUnit')
    check(re.fullmatch(r'[A-Za-z0-9_][A-Za-z0-9_.@-]*',unit),'Invalid unit')
    ports(unit)
    folder=Path(__file__).resolve().parent
    new=folder/binary.name
    check(new.is_file() and not new.is_symlink() and not new.samefile(binary),'Extract the complete artifact outside the live install')
    expected=(folder/'SHA256SUMS').read_text().split()[0]
    check(digest(new)==expected,'Binary checksum mismatch')
    new.chmod(0o700)
    version(new)
    check(shutil.disk_usage('/opt').free>2*(binary.stat().st_size+new.stat().st_size+db.stat().st_size)+268435456,'Insufficient backup space')
    backup=Path(tempfile.mkdtemp(dir='/opt',prefix='smile-backup-'))
    signal.signal(signal.SIGTERM,lambda *_:sys.exit(1))
    deploy(new,unit,backup)
    print('Smile_panel installed. Keep the private backup until verification is complete.')
if __name__=='__main__':main()
