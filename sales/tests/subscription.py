"""Only for the disposable runner populated by merge.py."""
import base64,json,sqlite3,subprocess,os,time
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
    expiry=int(time.time())+30*86400
    for i,seconds in [(1,expiry),(2,-30*86400)]:
        email='demo'+str(i)
        db.execute('UPDATE accounts SET expiry_time=? WHERE email=?',(1000*seconds,email))
        db.execute('UPDATE client_traffics SET expiry_time=? WHERE email=?',(1000*seconds,email))
        db.execute("""UPDATE inbounds SET enable=1,listen='127.0.0.1',stream_settings='{"network":"tcp","security":"none"}',
                    settings=json_set(settings,'$.clients[0].expiryTime',?) WHERE port=?""",(1000*seconds,30000+i))
    db.execute("UPDATE accounts SET speed_limit_down=512,speed_limit_up=768 WHERE email='demo1'")
    db.execute("""UPDATE inbounds SET settings=json_set(settings,'$.clients[0].speedLimitDown',512,'$.clients[0].speedLimitUp',768) WHERE port=30001""")
    pending=db.execute("SELECT sub_id FROM accounts WHERE email='demo2'").fetchone()[0]
    sub=db.execute("SELECT sub_id FROM accounts WHERE email='demo1'").fetchone()[0]
service('start')
page=subprocess.check_output(['curl','-fsS','--retry','8','--retry-connrefused','--retry-delay','1','-H','Accept: text/html','http://127.0.0.1:2097/sub/'+sub])
assert b'vless://' in page and b'class="v2-panel"' in page and page.count(b'class="v2-mark"')==2
assert base64.b64encode(Path('sales/overal/assets/smile/v2mark.png').read_bytes()) in page
assert b'ZgotmplZ' not in page
Path('/tmp/rendered.html').write_bytes(page)
print('Verified actual release HTML and both V2 marks')

for key,end in [(sub,expiry),(pending,-30*86400)]:
    url='http://127.0.0.1:2097/sub/'+key
    stats=json.loads(subprocess.check_output(['curl','-fsS',url+'?stats=1']))
    assert stats['expire']==end and stats['totalByte']==1073741824 and stats['usedByte']==46,stats
    headers=subprocess.check_output(['curl','-fsS','-D','-','-o','/dev/null','-A','V2Box',url],text=True).lower()
    assert f'upload=12; download=34; total=1073741824; expire={max(0,end)}' in headers,headers
    rendered=subprocess.check_output(['curl','-fsS','-H','Accept: text/html',url],text=True)
    assert f'data-exp="{end}"' in rendered and '1.00GB' in rendered,stats
    print('Verified subscription limits, stats and import metadata',end)
