import sqlite3,json,uuid,subprocess,zipfile
from pathlib import Path
src=Path('/tmp/x-ui.db')
db=sqlite3.connect(src)
db.execute('CREATE TABLE inbounds(id INTEGER,port INTEGER,protocol TEXT,settings TEXT,tag TEXT,enable INTEGER)')
db.execute('CREATE TABLE client_traffics(inbound_id INTEGER,email TEXT,up INTEGER,down INTEGER,enable INTEGER)')
for i,proto in enumerate(['vless','vmess','trojan','shadowsocks'],1):
    c=dict(email='demo'+str(i),enable=True,subId='MySub00000'+str(i),totalGB=1073741824,tgId='42')
    if i<3:c['id']=str(uuid.uuid4())
    else:c['password']='test'+str(i)
    db.execute('INSERT INTO inbounds VALUES(?,?,?,?,?,1)',(i,30000+i,proto,json.dumps({'clients':[c]}),'inbound-'+str(i)))
    db.execute('INSERT INTO client_traffics VALUES(?,?,12,34,1)',(i,c['email']))
db.commit();db.close()
with zipfile.ZipFile('/tmp/test.zip','w') as z:z.write(src,'backup/x-ui.db')
dest=sqlite3.connect('file:/opt/vpn-ui/vpn-ui.db?mode=ro',uri=True)
def count():return dest.execute('select count(*) from accounts').fetchone()[0]
args=['python3','/tmp/Smile.py','--import-xui']
n=count()
subprocess.run(args+[str(src)],check=True)
assert count()==n
dest.close()
subprocess.run(args+['/tmp/test.zip','--apply'],check=True)
dest=sqlite3.connect('file:/opt/vpn-ui/vpn-ui.db?mode=ro',uri=True)
assert count()==n+4
assert dest.execute("SELECT COUNT(*) FROM inbounds WHERE enable=0 AND port BETWEEN 30001 AND 30004").fetchone()[0]==4
assert dest.execute("SELECT count(*) FROM client_traffics WHERE email LIKE 'demo%' AND up=12 AND down=34").fetchone()[0]==4
assert subprocess.run(args+[str(src),'--apply','--ids','1']).returncode!=0 and count()==n+4
