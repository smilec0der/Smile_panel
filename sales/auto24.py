#!/usr/bin/env python3
"""Upgrade a running Smile/vpn-ui 1.9.4 or 2.4 installation, without reinitializing its database."""
import hashlib, os, platform, re, shutil, signal, sqlite3, subprocess, sys, tempfile, time, zipfile
from contextlib import closing
from pathlib import Path

REPO = "smilec0der/Smile_panel"
RELEASE = "v2.4-smilexray.4"
ZIP_SHA='8e3d0902b5a87e4e8660727d23c69555bf151cb960b0e02410a051ad95b7d829'

def require(ok, msg):
    if not ok:
        raise RuntimeError(msg)

def output(*args):
    return subprocess.check_output(args, text=True, timeout=30).strip()

def prop(unit, key):
    return output("systemctl", "show", "-p", key, "--value", unit)

def digest(p):
    h = hashlib.sha256()
    with p.open("rb") as f:
        for chunk in iter(lambda: f.read(1024*1024), b""):
            h.update(chunk)
    return h.hexdigest()

def inspect_process(proc):
    exe = (proc/"exe").resolve(strict=True)
    env = dict(x.split(b"=", 1) for x in (proc/"environ").read_bytes().split(b"\0") if b"=" in x)
    folder = os.fsdecode(env.get(b"VPNUI_DB_FOLDER") or os.fsencode(exe.parent))
    db = ((proc/"cwd").resolve(strict=True)/folder/"vpn-ui.db").resolve(strict=True)
    sockets = set()
    opened = False
    for fd in (proc/"fd").iterdir():
        try:
            target = os.readlink(fd)
            if target.startswith("socket:"):
                sockets.add(target)
            elif target.startswith("/") and fd.samefile(db):
                opened = True
        except FileNotFoundError:
            continue
    require(opened, "Live database does not match VPNUI_DB_FOLDER or executable folder")
    ports = set()
    for name in ("tcp","tcp6"):
        table = proc/"net"/name
        if table.exists():
            for line in table.read_text().splitlines()[1:]:
                v = line.split()
                if v[3]=="0A" and "socket:["+v[9]+"]" in sockets:
                    ports.add(int(v[1].split(":")[1],16))
    require(ports, "No live TCP listener")
    return exe, db, ports

def discover():
    found = []
    for proc in Path("/proc").glob("[0-9]*"):
        try:
            if not any(os.path.basename(os.readlink(f)) in ("vpn-ui.db","vpn-ui.db (deleted)")
                       for f in (proc/"fd").iterdir() if f.is_symlink()):
                continue
            units = re.findall(r"/([A-Za-z0-9_][A-Za-z0-9_.@-]*\.service)(?:/|$)", (proc/"cgroup").read_text(), re.M)
            if not units or units[0] not in ("vpn-ui.service","smile-panel.service") or prop(units[0],"MainPID") != proc.name:
                continue
            found.append((units[0],proc))
        except (FileNotFoundError,PermissionError,ProcessLookupError):
            continue
    require(len(found)==1, "Expected exactly one running systemd panel with vpn-ui.db open. Found "+str(len(found))+". No changes.")
    unit, proc = found[0]
    exe, db, ports = inspect_process(proc)
    for protected in (Path('/etc/x-ui'), Path('/usr/local/x-ui')):
        for p in (exe, db):
            require(not p.is_relative_to(protected.resolve()),'Refusing x-ui path: '+str(p))
    require(db.stat().st_nlink==1,'Shared database file detected')
    require(exe.is_file() and exe.stat().st_uid==0 and not exe.stat().st_mode & 0o022 and exe.stat().st_nlink==1, "Unsafe executable ownership or links")
    require(exe.name in ("vpn-ui","vpn-ui-amd64","Smile_panel","smile-panel","smile-panel-amd64"),"Unexpected executable name: "+exe.name)
    require(db.is_file() and db.stat().st_size>0 and db.name=="vpn-ui.db", "Invalid database")
    require(prop(unit,"NeedDaemonReload")=="no", "Unit configuration has pending changes")
    require(output(exe,"-v").lstrip("v") in ("1.9.4","2.4"),"Expected Smile Panel 1.9.4 or 2.4")
    return unit,exe,db,ports

def snapshot(db):
    with closing(sqlite3.connect(db.as_uri()+"?mode=ro",uri=True,timeout=12)) as c:
        require(c.execute("PRAGMA quick_check").fetchall()==[("ok",)],"Database integrity check failed")
        tables = {r[0] for r in c.execute("SELECT name FROM sqlite_master WHERE type='table'")}
        require({"inbounds","settings","client_traffics"}<=tables,"Unexpected database schema")
        return {t:c.execute("SELECT count(*) FROM "+t).fetchone()[0] for t in
                ("inbounds","accounts","account_inbounds","client_traffics") if t in tables}

def verify_memberships(before, live):
    # Compare keys without loading all customers into RAM or logging private identifiers.
    with closing(sqlite3.connect(live.as_uri()+"?mode=ro",uri=True,timeout=12)) as c:
        c.execute("ATTACH DATABASE ? AS prior",(before.as_uri()+"?mode=ro",))
        c.execute("PRAGMA query_only=ON")
        c.execute("PRAGMA temp_store=FILE")
        for table, fields in [("accounts","email,sub_id"),("account_inbounds","account_id,inbound_id"),("inbounds","id,protocol")]:
            columns={r[1] for r in c.execute("PRAGMA prior.table_info("+table+")")}
            if not set(fields.split(",")) <= columns:
                continue
            query=f"SELECT {fields} FROM prior.{table} EXCEPT SELECT {fields} FROM main.{table} LIMIT 1"
            require(c.execute(query).fetchone() is None,"Existing records missing or changed: "+table)

def download(tmp, offline=None):
    url = f"https://github.com/{REPO}/releases/download/{RELEASE}/Smile_panel-linux-amd64.zip"
    archive = tmp/"panel.zip"
    if offline:
        print("Checking local Smile Offline package",flush=True)
        with zipfile.ZipFile(offline) as package:
            info=package.getinfo('panel.zip')
            require(0<info.file_size<=512*1024**2,'Invalid archive size')
            with package.open(info) as src,archive.open('xb') as dst:
                shutil.copyfileobj(src,dst)
    else:
        print("Downloading verified Linux build", RELEASE, flush=True)
        subprocess.run(["curl","-q","-fSL","--progress-bar","--proto","=https","--proto-redir","=https",
                        "--retry","3","--connect-timeout","30","--max-time","900","-o",archive,url],check=True)
    require(digest(archive)==ZIP_SHA,"Unexpected build digest")
    new = tmp/"vpn-ui-amd64"
    with zipfile.ZipFile(archive) as z:
        with z.open(new.name) as src,new.open("xb") as dst:
            shutil.copyfileobj(src,dst)
        require(digest(new)==z.read("SHA256SUMS").decode().split()[0],"Executable digest mismatch")
    new.chmod(0o700)
    require(output(new,"-v").lstrip("v")=="2.4","Incompatible build")
    return new

def backup_copy(src,dest):
    shutil.copy2(src,dest)
    require(digest(src)==digest(dest),"Backup verification failed for "+src.name)

def ready(unit,exe,db,ports):
    pid = prop(unit,"MainPID")
    if not pid.isdigit() or int(pid)<2:
        return False
    try:
        actual, live, listening = inspect_process(Path("/proc")/pid)
        return actual==exe and live==db and ports<=listening
    except (OSError,RuntimeError):
        return False

def upgrade(unit,exe,db,ports,new,backup):
    old = backup/"previous-binary"
    backup_copy(exe,old)
    st = exe.stat()
    os.chown(old,st.st_uid,st.st_gid)
    restore = new.parent/"restore"
    backup_copy(old,restore)
    os.chown(restore,st.st_uid,st.st_gid)
    new.chmod(st.st_mode & 0o777)
    os.chown(new,st.st_uid,st.st_gid)
    (backup/"paths.txt").write_text(f"{unit}\n{exe}\n{db}\n")
    require(ready(unit,exe,db,ports) and digest(old)==digest(exe),"Panel changed during preparation")
    db_id = (db.stat().st_dev, db.stat().st_ino)
    swapped = False
    try:
        subprocess.run(["systemctl","stop",unit],check=True)
        require(prop(unit,"MainPID")=="0" and prop(unit,"ActiveState")=="inactive","Service did not stop")
        for suffix in ("","-wal","-shm","-journal"):
            src = Path(str(db)+suffix)
            if src.exists():
                require(not src.is_symlink(),"Unexpected SQLite sidecar symlink")
                backup_copy(src,backup/src.name)
        counts = snapshot(backup/db.name)
        require(counts==snapshot(db),"Backup differs from live database")
        os.sync()
        require(db_id==(db.stat().st_dev,db.stat().st_ino),"Database changed")
        swapped = True
        os.replace(new,exe)
        subprocess.run(["systemctl","start",unit],check=True)
        for _ in range(40):
            time.sleep(2)
            if ready(unit,exe,db,ports):
                break
        else:
            raise RuntimeError("New service failed listener or database checks")
        time.sleep(5)
        require(ready(unit,exe,db,ports),"Service not stable")
        after = snapshot(db)
        verify_memberships(backup/db.name,db)
        require(db_id==(db.stat().st_dev,db.stat().st_ino) and all(after.get(t,-1)>=n for t,n in counts.items()),"Data check failed")
    except BaseException:
        print("Restoring original service. Database will not be overwritten.",flush=True)
        if swapped:
            subprocess.run(["systemctl","stop",unit],check=True)
            os.replace(restore,exe)
        subprocess.run(["systemctl","start",unit],check=True)
        raise
    print("Smile Panel installed. Live database and client counts verified.")

def main(offline=None,keep_menu=False):
    menu=Path('/usr/bin/smile-panel')
    if os.path.lexists(menu):
        require(menu.is_file() and not menu.is_symlink() and menu.stat().st_uid==0 and b'VPNUI_BIN' in menu.read_bytes(),'Unexpected smile-panel command')
    require(os.geteuid()==0 and platform.machine()=="x86_64","Requires root and Linux amd64")
    os.umask(0o077)
    import fcntl
    lock=open("/run/smile-vpn.lock","a")
    fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
    unit,exe,db,ports=discover()
    print("Unit:",unit,"\nExecutable:",exe,"\nDatabase:",db,"\nCounts:",snapshot(db),flush=True)
    if "--check" in sys.argv:
        return
    wal = Path(str(db)+"-wal")
    need = 2*exe.stat().st_size+2*db.stat().st_size+1073741824+(wal.stat().st_size if wal.exists() else 0)
    require(shutil.disk_usage(exe.parent).free>need,"Insufficient disk space")
    with tempfile.TemporaryDirectory(dir=exe.parent,prefix=".smile-stage-") as directory:
        new=download(Path(directory),offline) if offline else download(Path(directory))
        if digest(new)==digest(exe):
            if not keep_menu or not menu.is_file():subprocess.run([exe,"install-menu"],check=True)
            print("Already installed.")
            return
        backup=Path(tempfile.mkdtemp(dir=exe.parent,prefix=".smile-backup-"))
        print("Private backup:",backup,flush=True)
        signal.signal(signal.SIGTERM,lambda *_:sys.exit(1))
        legacy=Path('/usr/bin/vpn-ui')
        known=False
        if legacy.is_file() and not legacy.is_symlink() and legacy.stat().st_uid==0 and legacy.stat().st_size<524288:
            content=legacy.read_bytes()
            known=all(k in content for k in (b'VPNUI_BIN',b'/opt/vpn-ui/vpn-ui-amd64',b'item_update()',b'item_password()'))
            if known:backup_copy(legacy,backup/'legacy-menu')
        upgrade(unit,exe,db,ports,new,backup)
        if not keep_menu or not menu.is_file():subprocess.run([exe,"install-menu"],check=True)
        if known and not legacy.is_symlink() and legacy.read_bytes()==content:
            with tempfile.TemporaryDirectory(dir=legacy.parent) as tmp:
                alias=Path(tmp)/'vpn-ui'
                alias.symlink_to(menu)
                alias.replace(legacy)
if __name__=="__main__":
    try:
        main()
    except Exception as e:
        sys.exit("Smile upgrade stopped: "+str(e))
