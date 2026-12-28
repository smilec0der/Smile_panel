"""Only for the disposable runner populated by merge.py."""
import base64,sqlite3,subprocess,os
from pathlib import Path
assert os.environ.get('GITHUB_ACTIONS')=='true'
def service(action):
    subprocess.run(['systemctl',action,'vpn-ui'],check=True)
service('stop')
with sqlite3.connect('/opt/vpn-ui/vpn-ui.db') as db:
    for key,value in dict(subEnable='true',subListen='127.0.0.1',subPort='2097',subPath='/sub/',subCertFile='',subKeyFile='').items():
        db.execute('DELETE FROM settings WHERE key=?',(key,))
        db.execute('INSERT INTO settings (key,value) VALUES (?,?)',(key,value))
    assert db.execute("""UPDATE inbounds SET enable=1,listen='127.0.0.1',stream_settings='{"network":"tcp","security":"none"}',remark='Test' WHERE port=30001 AND protocol='vless'""").rowcount==1
    sub=db.execute("SELECT sub_id FROM accounts WHERE email='demo1'").fetchone()[0]
service('start')
page=subprocess.check_output(['curl','-fsS','--retry','8','--retry-connrefused','--retry-delay','1','-H','Accept: text/html','http://127.0.0.1:2097/sub/'+sub])
assert b'vless://' in page and b'class="v2-panel"' in page and page.count(b'class="v2-mark"')==2
assert base64.b64encode(Path('sales/overal/assets/smile/v2mark.png').read_bytes()) in page
assert b'ZgotmplZ' not in page
Path('/tmp/rendered.html').write_bytes(page)
print('Verified actual release HTML and both V2 marks')
