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
    if manual and not pending:return
    folder=Path(tempfile.mkdtemp(dir=T))
    ok=False
    try:
        if pending:
            chain,key=[base64.b64decode(v,validate=True) for v in json.loads(pending)]
        else:
            chain,key=[Path(conf[k]).read_bytes() for k in ('cert','key')]
        validate(folder,conf['host'],chain,key)
        if old and all((old/n).read_bytes()==(folder/n).read_bytes() for n in ('cert.pem','key.pem')):
            ok=True
            return
        link(folder)
        try:
            if old and subprocess.call(['systemctl','is-active','--quiet','smile-shop.service'])==0:
                run('/usr/sbin/apache2','-f','/etc/overal/apache.conf','-t')
                run('systemctl','reload','smile-shop.service')
        except Exception:
            link(old)
            raise
        if pending:
            (T/'manual').touch()
            manual=True
        ok=True
        if old: shutil.rmtree(old)
    finally:
        if active.resolve()!=folder:shutil.rmtree(folder)
        if active.is_symlink():
            expiry=run('openssl','x509','-in',active/'cert.pem','-noout','-enddate').decode().strip().split('=',1)[1]
            tmp=C/'status.tmp'
            tmp.write_text(json.dumps(dict(expiry=expiry,manual=manual,ok=ok)))
            os.chown(tmp,0,grp.getgrnam('www-data').gr_gid)
            tmp.chmod(0o640)
            tmp.replace(status)
if __name__=='__main__':update()
