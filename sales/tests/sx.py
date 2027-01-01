import json,subprocess,hmac,hashlib,time,urllib.parse,threading,os
from http.server import BaseHTTPRequestHandler,ThreadingHTTPServer
from pathlib import Path
class Mock(BaseHTTPRequestHandler):
    def do_POST(self):
        body=self.rfile.read(int(self.headers['content-length']))
        if 'senddocument' in self.path.lower():
            if b'wg-1-1.conf' in body and Path('/tmp/reject-second').exists():
                self.send_response(429);self.end_headers()
                self.wfile.write(b'{"ok":false,"error_code":429}');return
            Path('/tmp/wire-docs').open('ab').write(body)
        if 'sendphoto' in self.path.lower():Path('/tmp/sx-caption').write_bytes(body)
        if 'sendmessage' in self.path.lower():
            data=urllib.parse.parse_qs(body.decode(errors='ignore'))
            if 'هدیه امروز' in data.get('text',[''])[0]:
                markup=json.loads(data['reply_markup'][0])
                assert markup=={'inline_keyboard':[[{'text':'دریافت تست رایگان','web_app':{'url':'https://shop.example.org:88/overal-bot/t/1/settings/miniapp.php?tab=trial'}}]]}
                Path('/tmp/reset-notified').open('a').write(data['chat_id'][0]+chr(10))
            Path('/tmp/reply').write_bytes(body)
            if b'renewAccount' in body:Path('/tmp/sx-warnings').open('ab').write(body)
        if self.path.startswith('http://') and 'getMe' in self.path:Path('/tmp/proxied').touch()
        if 'deleteWebhook' in self.path or 'setWebhook' in self.path:Path('/tmp/hook-change').touch()
        self.send_response(200);self.end_headers()
        if 'getChatMember' in self.path and Path('/tmp/leave').exists():self.wfile.write(b'{"ok":true,"result":{"status":"left"}}');return
        self.wfile.write(b'{"ok":true,"result":{"id":7,"message_id":100,"status":"administrator"}}')
server=ThreadingHTTPServer(('127.0.0.1',11346),Mock)
threading.Thread(target=server.serve_forever,daemon=True).start()
def run(*a):return subprocess.check_output(a,text=True).strip()
def db(sql):return run('mariadb','smile4_t_1','-Nse',sql)
conf=Path('/etc/smile-shop/config.php')
conf.write_text(conf.read_text().replace('return [',"return ['telegram_api'=>'http://127.0.0.1:11346',"))
run('systemctl','restart','smile-shop')
import runpy
m=runpy.run_path('/tmp/Smile.py')
m['unpack'](m['PATCH_SOURCE'])['upgrade'](initial=True)
run('php','/opt/smile-shop/manage.php','first')
db("INSERT INTO smile4_master.tenants(id,title,bot_token,bot_id,admin_id,bot_username,expires_at,webhook_secret) VALUES(1,'Smile VPN','fake',7,9,'test','2099-01-01','mock')")
db("SET sql_mode='';INSERT INTO users(userid,name,username,refcode,date) VALUES('11','test','test','test','0')")
db("INSERT INTO pays(hash_id,user_id,type,price,state,request_date) VALUES('receipt1',11,'INCREASE_WALLET',15000,'pending',UNIX_TIMESTAMP())")
db("UPDATE setting SET value=JSON_SET(value,'$.cartToCartState','on','$.miniAppState','on') WHERE type='BOT_STATES'")
db("UPDATE setting SET value=JSON_SET(value,'$.bankAccount','1111222233334444') WHERE type='PAYMENT_KEYS'")
for _ in range(2):print(run('python3','/tmp/sx.py'))
assert 'manage.py' in Path('/usr/bin/vpn-ui').read_text()
assert Path('/etc/smile-shop/channel').read_text()=='@SmileXray'
def api(act,*fields,invoice='receipt1'):
    p=dict(auth_date=str(int(time.time())),user='{"id":11}')
    key=hmac.digest(b'WebAppData',b'fake','sha256')
    p['hash']=hmac.new(key,'\n'.join(k+'='+v for k,v in p.items()).encode(),hashlib.sha256).hexdigest()
    text=run('curl','-sS','https://shop.example.org:88/overal-bot/t/1/settings/miniapp.php?api=1','-F','a='+act,'-F','hash='+invoice,'-F','initData='+urllib.parse.urlencode(p),*fields)
    print(text[:250])
    return json.loads(text)
db("SET sql_mode='';INSERT INTO server_info (id,title,ucount,active,state) VALUES(91,'IRAN',90,1,1);INSERT INTO server_categories(id,title,parent,active) VALUES(92,'WG',0,1);INSERT INTO server_plans(catid,server_id,title,protocol,days,volume,price,active,limitip,smile_protocols,smile_mini) VALUES(92,91,'test','wg-c',7,50,50000,1,2,'wg-c',1)")
plan=api('catalog')['servers'][0]['cats'][0]['plans'][0]
assert plan['ip']==2 and plan['group']['icon']=='wg.png' and plan['group']['key']=='92-wg-c-7'
run('php','-r',"require '/opt/smile-shop/overal/core/master.php';sxSetTransport(['mode'=>'poll','proxy'=>'http://127.0.0.1:11346'],tenant_get(1));sxSetTransport(['mode'=>'webhook','proxy'=>''],tenant_get(1));")
assert Path('/tmp/proxied').exists()
assert not Path('/tmp/hook-change').exists()
assert json.loads(Path('/var/lib/smile-shop/telegram-transport.json').read_text())['mode']=='webhook'
run('runuser','-u','smilebot','--','php','/opt/smile-shop/poll.php')
def start(marker,uid=12,cb=None,text='/start'):
    reply=Path('/tmp/reply')
    reply.unlink(missing_ok=True)
    msg={'message_id':22,'date':int(time.time()),'chat':{'id':uid,'type':'private'},'from':{'id':uid,'first_name':'Test','username':'test'},'text':text}
    update={'message':msg} if cb is None else {'callback_query':{'id':str(time.time_ns()),'data':cb,'from':msg['from'],'message':dict(msg,reply_markup={'inline_keyboard':[]})}}
    run('curl','-fsS','https://shop.example.org:88/overal-bot/t/1/bot.php','-H','X-Telegram-Bot-Api-Secret-Token: mock','-H','Content-Type: application/json','-d',json.dumps({'update_id':int(time.time()),**update}))
    for _ in range(25):
        if reply.exists() and marker in reply.read_bytes():return
        time.sleep(.1)
    raise AssertionError(reply.read_bytes()[:800] if reply.exists() else 'no reply')
start(b'miniapp.php')
reply=Path('/tmp/reply').read_bytes()
assert reply.index(b'miniapp.php')<reply.index(b'sxClassic')
start(b'mySubscriptions',12,'sxClassic')
assert api('home')['invite']['reward']==10000
Path('/tmp/leave').touch()
start(b'haveJoined',13,text='/start 12')
assert api('sxCard')['join']=='https://t.me/SmileXray'
Path('/tmp/leave').unlink()
start(b'miniapp.php',13,'haveJoined/start 12')
assert db("SELECT refered_by FROM users WHERE userid=13")=='12'
db("UPDATE users SET refered_by=12 WHERE userid=11")
assert api('sxCard')['amount']==15000
assert api('sxReceipt','-F','num=1111222233334444','-F','receipt=@sales/overal/assets/smile/smile.jpg')['ok']
assert db("SELECT wallet FROM users WHERE userid=11")=='0'
assert db("SELECT state FROM pays WHERE hash_id='receipt1'")=='have_sent'
testpath=str(Path(__file__).resolve().with_name('trials.php'))
os.chdir('/opt/smile-shop/www/overal-bot')
run('php',testpath)
run('php',str(Path(__file__).resolve().with_name('report.php')))
run('php',str(Path(__file__).resolve().with_name('low.php')))
run('php',str(Path(__file__).resolve().with_name('lifecycle.php')))
run('php',str(Path(__file__).resolve().with_name('operations.php')))
run('php',str(Path(__file__).resolve().with_name('recovery.php')))
assert 'سهمیه' in api('trial','-F','proto=wg-c')['error']
assert len(api('trials')['trialLinks'])==1
assert any(o.get('grant') and o['on'] and o['sub'] and o['left']>0 for o in api('home')['orders'])
token=db("SELECT sub_id FROM smile_sales WHERE ready=1 AND plan_id>0 ORDER BY sub_id LIMIT 1")
mock=Path('mock')
mock.mkdir(mode=0o755)
mock.chmod(0o755)
(mock/'.htaccess').write_text('RewriteEngine On\nRewriteRule ^panel/smile/v1/manage/inbounds/(list|update/1|addClient|updateClient/[^/]+|1/resetClientTraffic/[^/]+|1/delClientByEmail/[^/]+)$ gateway.php [END]\n')
(mock/'gateway.php').write_text('''<?php
$weight='/tmp/weight.json';
if(str_ends_with($_SERVER['REQUEST_URI'],'/update/1')){
 if(count($_POST)!==3)exit;
 file_put_contents($weight,json_encode(['trafficMultiplierEnable'=>$_POST['trafficMultiplierEnable']==='true','trafficMultiplier'=>(float)$_POST['trafficMultiplier'],'trafficMultiplierAfter'=>(int)$_POST['trafficMultiplierAfter']]));
}
$rate=is_file($weight)?json_decode(file_get_contents($weight),true):['trafficMultiplierEnable'=>false,'trafficMultiplierAfter'=>0,'trafficMultiplier'=>1];
$path='/tmp/sx-clients.json';
$all=is_file($path)?json_decode(file_get_contents($path),true):[];
if($_SERVER['REQUEST_METHOD']==='POST'){
 if(str_contains($_SERVER['REQUEST_URI'],'/delClientByEmail/')){
   $target=rawurldecode(basename($_SERVER['REQUEST_URI']));
   $all=array_values(array_filter($all,fn($c)=>$c['email']!==$target));
 }elseif(str_contains($_SERVER['REQUEST_URI'],'/updateClient/')){
   $edit=json_decode($_POST['settings'],true)['clients'][0];
   if(!str_ends_with(rawurldecode($_SERVER['REQUEST_URI']),'/'.$all[0]['id'])||$edit['subId']!==$all[0]['subId'])exit;
   $all[0]=$edit;file_put_contents('/tmp/sx-edits','1',FILE_APPEND);
 }elseif(isset($_POST['settings']))$all[]=json_decode($_POST['settings'],true)['clients'][0];
 file_put_contents($path,json_encode($all));
}
$stats=[];
foreach($all as $c)if(isset($c['mockUsed']))$stats[]=['email'=>$c['email'],'up'=>0,'down'=>$c['mockUsed']];
if($all && is_file('/tmp/sx-near')){
 $all[0]['expiryTime']=(time()+3600)*1000;
 $stats[]=['email'=>$all[0]['email'],'enable'=>true,'up'=>0,'down'=>ceil(.90*$all[0]['totalGB'])];
}
echo json_encode(['success'=>true,'obj'=>[$rate+['port'=>1234,'id'=>1,'enable'=>true,'protocol'=>'wg-c','settings'=>['clients'=>$all],'clientStats'=>$stats]]]);
''')
for path in [mock/'.htaccess',mock/'gateway.php']:path.chmod(0o644)
db("SET sql_mode='';INSERT INTO server_config (id,panel_url,username,password,type) VALUES(91,'https://shop.example.org:88/overal-bot/mock/','smile-token',REPEAT('b',64),'x-ui');INSERT INTO pays(hash_id,user_id,type,price,state,request_date,plan_id) SELECT 'service1',11,'BUY_SUB',50000,'pending',UNIX_TIMESTAMP(),id FROM server_plans WHERE server_id=91 LIMIT 1")
card=api('sxCard',invoice='service1')
assert card['purchase'] and card['amount']==50000
def sendPurchase(amount):
    return api('sxReceipt','-F','amount='+str(amount),'-F','num=1111222233334444','-F','receipt=@assets/smile/smilexray.png',invoice='service1')
assert 'error' in sendPurchase(1)
assert sendPurchase(50000)['ok']
assert 'دسته: WG - WireGuard\nپلن: test'.encode() in Path('/tmp/sx-caption').read_bytes().replace(b'\r\n',b'\n')
assert 'error' in sendPurchase(50000)
assert api('pay',invoice='service1')['state']=='have_sent'
assert any(x.get('track')=='service1' and x['state']=='wait' for x in api('history')['list'])
def approve(i,cb='acceptservice1'):
    update={'update_id':i,'callback_query':{'id':str(i),'from':{'id':9,'first_name':'admin'},'data':cb,'message':{'chat':{'id':9,'type':'private'},'message_id':100,'reply_markup':{'inline_keyboard':[[{'text':'ok','callback_data':'acceptservice1'}]]}}}}
    run('curl','-sS','https://shop.example.org:88/overal-bot/t/1/bot.php','-H','X-Telegram-Bot-Api-Secret-Token: mock','-H','Content-Type: application/json','-d',json.dumps(update))
approve(654);approve(655)
for _ in range(25):
    if db("SELECT COUNT(*) FROM orders_list WHERE userid=11")=='1':break
    time.sleep(.2)
paid=api('pay',invoice='service1')
assert any(x.get('track')=='service1' and x['state']=='ok' for x in api('history')['list'])
assert paid['paid'] and paid['delivery'] and paid['delivery']['sub'].startswith('https://panel.example.org/sub/'),paid
assert db("SELECT COUNT(*) FROM orders_list WHERE userid=11")=='1'
assert db('SELECT wallet FROM users WHERE userid=11')=='0'
assert db('SELECT wallet FROM users WHERE userid=12')=='10000'
db("SET sql_mode='';INSERT INTO pays(hash_id,user_id,type,price,state,request_date,plan_id) SELECT 'service2',11,'BUY_SUB',50000,'declined',UNIX_TIMESTAMP(),id FROM server_plans WHERE server_id=91 LIMIT 1")
declined=api('pay',invoice='service2')
assert declined['state']=='declined' and not declined['delivery'] and not declined['paid']
oid=db("SELECT id FROM orders_list WHERE userid=11 LIMIT 1")
Path('/tmp/sx-near').touch()
for _ in range(3):run('runuser','-u','smilebot','--','php','core/cron_job.php','1','settings/warnusers.php')
assert db('SELECT notif FROM orders_list WHERE userid=11')=='-4'
assert Path('/tmp/sx-warnings').read_bytes().count(('renewAccount'+oid).encode())==1
Path('/tmp/sx-near').unlink()
renew=api('bot','-F','cb=renewAccount'+oid)
assert renew['pay']['type']=='RENEW_ACCOUNT' and renew['pay']['price']==50000,renew
rh=renew['pay']['hash']
assert any(b.get('cb')=='payRenewWithCartToCart'+rh for m in renew['messages'] for b in m['buttons'])
assert api('sxCard',invoice=rh)['purchase']
assert api('sxReceipt','-F','amount=50000','-F','num=1111222233334444','-F','receipt=@assets/smile/smilexray.png',invoice=rh)['ok']
approve(657,'approveRenewAcc'+rh)
for _ in range(50):
    if db("SELECT state FROM pays WHERE type='RENEW_ACCOUNT' LIMIT 1")=='approved':break
    time.sleep(.2)
result=api('pay',invoice=rh)
assert result['paid'] and result['delivery']['sub']==paid['delivery']['sub'],result
approve(658,'approveRenewAcc'+rh)
assert Path('/tmp/sx-edits').read_text()=='1'
assert db('SELECT notif FROM orders_list WHERE userid=11')=='0'
assert db('SELECT COUNT(*) FROM orders_list WHERE userid=11')=='1'
db("UPDATE users SET wallet=50000 WHERE userid=11;UPDATE setting SET value=JSON_SET(value,'$.walletState','on') WHERE type='BOT_STATES'")
wr=api('bot','-F','cb=renewAccount'+oid)
wh=wr['pay']['hash']
assert wh!=rh
api('bot','-F','cb=payRenewWithWallet'+wh,'-F','mode=live')
assert api('pay',invoice=wh)['state']=='paid_with_wallet'
assert db('SELECT wallet FROM users WHERE userid=11')=='0'
assert Path('/tmp/sx-edits').read_text()=='11'
# Exercise the scheduled job against an isolated mock, preserving later fixtures.
clients=Path('/tmp/sx-clients.json')
original=clients.read_bytes()
account=json.loads(original)[0]
te,ts,expiry=db("SELECT email,sub_id,t.expires FROM smile_sales s JOIN sx_trials t ON s.order_key=SHA2(t.uuid,256) WHERE t.proto='second'").split()
trialClient=dict(email=te,subId=ts,totalGB=100,mockUsed=100,expiryTime=(int(time.time())+600)*1000)
other=dict(email='manual',subId='manual',expiryTime=1,totalGB=0)
def cronFixture(items):
    with clients.open('r+b') as out:
        out.write(json.dumps(items).encode());out.truncate()
    run('runuser','-u','smilebot','--','php','core/cron_job.php','1','settings/warnusers.php')
    return json.loads(clients.read_text())
now=int(time.time())
grace=dict(account,expiryTime=(now-6*86400)*1000)
assert cronFixture([grace,trialClient,other])==[grace,other]
assert db("SELECT ready FROM smile_sales WHERE sub_id='"+ts+"'")=='2'
assert db("SELECT COUNT(*) FROM sx_trials WHERE proto='second' AND url IS NOT NULL AND expires<=UNIX_TIMESTAMP()")=='1'
spent=dict(account,totalGB=100,mockUsed=100,expiryTime=0)
assert cronFixture([spent])==[spent]
assert db("SELECT COUNT(*) FROM setting WHERE type LIKE 'sx_end_%'")=='1'
db("UPDATE setting SET value=JSON_SET(value,'$.at',UNIX_TIMESTAMP()-605000) WHERE type LIKE 'sx_end_%'")
assert cronFixture([account])==[account]
assert db("SELECT COUNT(*) FROM setting WHERE type LIKE 'sx_end_%'")=='0'
ended=dict(account,expiryTime=(now-604801)*1000)
db("UPDATE pays SET state='have_sent' WHERE type='RENEW_ACCOUNT' AND state='approved'")
assert cronFixture([ended,other])==[ended,other]
db("UPDATE pays SET state='approved' WHERE type='RENEW_ACCOUNT' AND state='have_sent'")
assert cronFixture([ended,other])==[other]
assert db("SELECT status FROM orders_list WHERE userid=11")=='0'
assert db("SELECT wallet FROM users WHERE userid=11")=='0'
with clients.open('r+b') as out:
    out.write(original);out.truncate()
db(f"UPDATE orders_list SET status=1 WHERE userid=11;UPDATE sx_trials SET expires={int(expiry)} WHERE proto='second';UPDATE smile_sales SET ready=1 WHERE ready=2")
import re
opsUrl='https://shop.example.org:88/overal-bot/panel/'
subprocess.run(['php','/opt/smile-shop/manage.php','credentials'],input=b'["example","temporary-test-password"]',check=True)
opsJar='/tmp/ops.cookies'
run('curl','-fsS','-c',opsJar,'-d','username=example&password=temporary-test-password',opsUrl+'login.php')
opsUrl+='automation.php'
html=run('curl','-fsS','-b',opsJar,opsUrl)
csrf=re.search('name="csrf" value="([^"]+)"',html)[1]
def submit(params):
    run('curl','-fsS','-b',opsJar,'-F','csrf='+csrf,*[val for key,item in params.items() for val in ['-F',key+'='+str(item)]],opsUrl)
opsUrl=opsUrl.replace('automation.php','weights.php')
weightHtml=run('curl','-fsS','-b',opsJar,opsUrl)
version=re.search('name="version" value="([^"]+)"',weightHtml)[1]
submit(dict(action='weight',sid=91,iid=1,version=version,rate=2,after=0))
assert json.loads(Path('/tmp/weight.json').read_text())==dict(trafficMultiplierEnable=True,trafficMultiplier=2,trafficMultiplierAfter=0)
opsUrl=opsUrl.replace('weights.php','automation.php')
submit({'action':'cleanup','order[enabled]':1,**{kind+'['+k+']':v for kind in ['trial','order','gift'] for k,v in dict(time=3,timeUnit='hours',traffic=2,trafficUnit='days').items()}})
policy=json.loads(db("SELECT value FROM setting WHERE type='sx_cleanup'"))
assert not policy['trial']['enabled'] and policy['order']['time']==3 and policy['gift']['traffic']==2
bulk=dict(action='bulk',prefix='Demo',count=2,sid=91,gb=3,limitip=2,first=1,duration=4,unit='hours',ids=1,base='https://panel.example.org/sub',speedLimitDown=512,speedLimitUp=0,nonce='1'*32)
submit(bulk)
submit(bulk)
assert db("SELECT COUNT(*) FROM sx_jobs WHERE kind='bulk'")=='1'
run('runuser','-u','smilebot','--','php','/opt/smile-shop/gifts.php')
state=db("SELECT CONCAT(state,done,issue) FROM sx_jobs WHERE kind='bulk'")
assert state=='done2',state
for client in json.loads(clients.read_text())[-2:]:
    assert client['expiryTime']==-14400000 and client['speedLimitDown']==512 and client['speedLimitUp']==0
urls=run('curl','-fsS','-b',opsJar,opsUrl+'?txt=1').strip().splitlines()
assert len(set(urls))==len(urls)==2 and all(u.startswith('https://') for u in urls)
planId=db('SELECT fileid FROM orders_list WHERE userid=11 LIMIT 1')
opsUrl=opsUrl.replace('automation.php','plans.php')
submit(dict(action='save',id=planId,kind='shared',title='test',catid=92,server_id=91,inbound_id=1,smile_ids=1,smile_base='https://panel.example.org/sub',days=7,volume=50,price=50000,limitip=2,syncMembers=1,syncLimits=1,speedLimitDown=256,speedLimitUp=128))
assert db("SELECT COUNT(*) FROM sx_jobs WHERE kind='sync'")=='1'
run('runuser','-u','smilebot','--','php','/opt/smile-shop/gifts.php')
state=db("SELECT CONCAT(state,done,issue) FROM sx_jobs WHERE kind='sync'")
assert state=='done1',state
synced=json.loads(clients.read_text())[0]
assert synced['speedLimitDown']==256 and synced['speedLimitUp']==128 and synced['subId']==json.loads(original)[0]['subId']
db("DELETE FROM smile_sales WHERE plan_id=0 AND email LIKE 'Demo-%';DELETE FROM setting WHERE type='sx_cleanup'")
with clients.open('r+b') as out:
    out.write(original);out.truncate()
db("DELETE FROM server_config WHERE id=91")

(mock/token).write_text('mock-sub')
(mock/token).chmod(0o644)
db("UPDATE smile_sales SET url=CONCAT('https://shop.example.org:88/overal-bot/mock/',sub_id)")
db("INSERT INTO setting(type,value) VALUES ('sx_sub_host','shop')")
hosted='https://shop.example.org:88/s/'
assert run('curl','-fsS','https://shop.example.org:88/overal-bot/t/1/s/'+token)=='mock-sub'
assert api('trials')['trialLinks'][0]['url'].startswith(hosted)
assert run('curl','-fsS',hosted+token)=='mock-sub'
# Simulate real Telegram multipart delivery on the TLS fixture, including two devices.
paid=db('SELECT sub_id FROM smile_sales s JOIN orders_list o ON s.order_key=SHA2(o.uuid,256) WHERE o.userid=11')
free=db('SELECT sub_id FROM smile_sales s JOIN sx_trials t ON s.order_key=SHA2(t.uuid,256) WHERE t.uid=11 AND t.expires>UNIX_TIMESTAMP() LIMIT 1')
assert len(paid)==len(free)==32
assert db(f"SELECT COUNT(*) FROM sx_wire_docs WHERE sub IN ('{paid}','{free}')")=='2'
(mock/'.htaccess').write_text('RewriteEngine On\nRewriteRule ^[a-f0-9]{32}/configs/wgc-1-[01]$ demo.conf [END]\nForceType text/html\n')
(mock/'demo.conf').write_text('[Interface]\nPrivateKey = mock-key\n[Peer]\n')
(mock/'demo.conf').chmod(0o644)
for ident in (paid,free):
    (mock/ident).write_text('<main><article>'+''.join(f'<a class="file" href="/sub/{ident}/configs/wgc-1-{j}"></a>' for j in [0,1])+'</article></main>')
    (mock/ident).chmod(0o644)
db(f"UPDATE sx_trials t JOIN smile_sales s ON s.order_key=SHA2(t.uuid,256) SET t.url=s.url WHERE s.sub_id='{free}'; UPDATE sx_wire_docs SET due=IF(sub IN ('{paid}','{free}'),UNIX_TIMESTAMP(),0)")
docs=Path('/tmp/wire-docs')
docs.write_bytes(b'')
db(f"UPDATE orders_list SET userid=12 WHERE id={oid}")
assert not api('wireDoc','-F','sub='+paid,'-F','key=wgc-1-0')['sent']
assert not docs.read_bytes()
db(f"UPDATE orders_list SET userid=11 WHERE id={oid}")
Path('/tmp/reject-second').touch()
assert not api('wireDoc','-F','sub='+paid)['sent']
assert docs.read_bytes().count(b'mock-key')==1
Path('/tmp/reject-second').unlink()
assert api('wireDoc','-F','sub='+paid)['sent']
assert not api('wireDoc','-F','sub='+paid)['sent']
assert not api('wireDoc','-F','sub='+paid,'-F','key=ovpn-1-tcp')['sent']
assert docs.read_bytes().count(b'mock-key')==2
run('runuser','-u','smilebot','--','php','/opt/smile-shop/gifts.php')
assert docs.read_bytes().count(b'mock-key')==4
assert docs.read_bytes().count(b'filename="wg-1-0.conf"')==2
headers=run('curl','-fsS','-D','-',hosted+paid+'/configs/wgc-1-0')
assert 'https://web.telegram.org' in headers and 'filename="wg-1-0.conf"' in headers
print('WireGuard paid and trial delivery OK')
# Serve actual HTML from the tested binary over the fixture HTTPS origin.
render=Path('/tmp/rendered.html')
if render.exists():
    (mock/token).write_bytes(render.read_bytes())
    (mock/'.htaccess').write_text('ForceType text/html'+chr(10))
    (mock/'.htaccess').chmod(0o644)
    for prefix in (hosted,'https://shop.example.org:88/overal-bot/t/1/s/'):
        body=run('curl','-fsS','-H','Accept: text/html',prefix+token)
        assert body.count('class="v2-mark"')==2 and 'class="v2-panel"' in body and 'vless://' in body
        assert body==render.read_text().strip()
        assert '1.00GB' in body and 'id="expiry" data-exp="' in body
    print('Bot short and legacy URLs preserved the complete glass card and both marks')
    info=json.loads(run('curl','-fsS',hosted+token+'?details=1'))
    assert 'vless://' in str(info['groups']) and info['total']=='1.00GB' and info['expire']
trial=db("SELECT sub_id FROM smile_sales s JOIN sx_trials t ON s.order_key=SHA2(t.uuid,256) WHERE t.proto='new'")
assert len(trial)==32
saved=db("SELECT HEX(value) FROM setting WHERE type='sx_trials'")
rules=json.dumps({'rules':{'new':{'sid':91,'iid':1,'base':'https://127.0.0.1:1/sub'}}})
db(f"UPDATE setting SET value='{rules}' WHERE type='sx_trials';UPDATE server_plans SET smile_base='https://shop.example.org:88/overal-bot/mock' WHERE server_id=91;UPDATE sx_trials SET url='https://127.0.0.1:1/sub/{trial}' WHERE proto='new';UPDATE smile_sales SET url='https://127.0.0.1:1/sub/{trial}' WHERE sub_id='{trial}'")
(mock/'.htaccess').write_text('ForceType text/html'+chr(10))
(mock/trial).write_text('''<main><article><h3>L2TP</h3><div class="cred">سرور<input readonly value="vpn.example.org"></div><div class="cred">نام کاربری<input readonly value="demo"></div><div class="cred">رمز عبور<input readonly type="password" value="pass&amp;123"></div><div class="cred">Secret<input readonly type="password" value="ipsec"></div></article><article><a class="file" href="/configs/wgc-1-0" download="test.conf"></a></article></main>''')
(mock/trial).chmod(0o644)
groups=json.loads(run('curl','-fsS',hosted+trial+'?details=1'))['groups']
assert [x['value'] for x in groups[0]['fields']]==['vpn.example.org','demo','pass&123','ipsec']
assert groups[0]['fields'][2]['secret'] and groups[0]['fields'][0]['label']=='سرور'
assert groups[1]['fields'][0]['url']==hosted+trial+'/configs/wgc-1-0'
db(f"UPDATE smile_sales SET url='https://shop.example.org:88/overal-bot/mock/{trial}' WHERE sub_id='{trial}';UPDATE sx_trials SET url='https://panel.example.org/sub/{trial}' WHERE proto='new';UPDATE setting SET value=UNHEX('{saved}') WHERE type='sx_trials';UPDATE server_plans SET smile_base='https://panel.example.org/sub' WHERE server_id=91")

(mock/'.htaccess').write_text('RewriteEngine On\nRewriteRule ^[a-f0-9]+(/configs/.+)?$ reply.php [END]\n')
(mock/'reply.php').write_text('''<?php
header('Subscription-Userinfo: upload=1; download=22; total=1000; expire=3000');
if(isset($_GET['stats'])){echo '{"usedByte":23}';exit;}
if(str_contains($_SERVER['REQUEST_URI'],'/configs/')){echo "config";exit;}
if(str_contains($_SERVER['HTTP_ACCEPT'],'text/html')){echo '<a href="https://shop.example.org:88/overal-bot/mock/'''+token+'''/configs/wgc-1-0">test</a>';exit;}
header('Content-Type: text/plain');
echo "client";
''')
for path in [mock/'.htaccess',mock/'reply.php']:path.chmod(0o644)
assert hosted+token+'/configs/' in run('curl','-fsS','-H','Accept: text/html',hosted+token)
assert 'expire=3000' in run('curl','-ifsS',hosted+token)
assert run('curl','-fsS',hosted+token+'/configs/wgc-1-0')=='config'
assert json.loads(run('curl','-fsS',hosted+token+'?stats=1'))['usedByte']==23

assert run('curl','-s','-o','/dev/null','-w','%{http_code}',hosted+'a'*32)=='404'
run('python3','-I','/opt/smile-shop/tls.py')
status=json.loads(Path('/etc/smile-shop/tls-status.json').read_text())
choice=next(iter(status['choices']))
req=Path('/var/lib/smile-shop/t1/tls-request')
req.parent.mkdir(exist_ok=True)
req.write_text(json.dumps({'source':choice}))
req.chmod(0o644)
run('python3','-I','/opt/smile-shop/tls.py')
assert json.loads(Path('/etc/smile-shop/tls-status.json').read_text())['source']==choice
for passwd in ['1','  رمز ! + "  ','پ'*150]:
    subprocess.run(['php','/opt/smile-shop/manage.php','credentials'],input=json.dumps(['User.Name',passwd]).encode(),check=True)
    actual=run('php','-r',"require 'core/master.php';echo json_encode(tenant_panel_creds(1));")
    assert json.loads(actual)==['user.name',passwd]

result=run('php','-r',"""require 'core/master.php';require 'settings/ov_tools.php';require 'settings/sx.php';$connection=new mysqli('localhost','root','','smile4_t_1');echo (int)sxApprove('receipt1'),(int)sxApprove('receipt1');""")
assert result=='10',result
assert db("SELECT wallet FROM users WHERE userid=11")=='15000'

subprocess.run(['php','/opt/smile-shop/manage.php','credentials'],input=b'["example","temporary-test-password"]',check=True)
assert db('SELECT panel_user FROM smile4_master.tenants WHERE id=1')=='example'
url='https://shop.example.org:88/overal-bot/panel/'
jar='/tmp/sx.cookies'
run('curl','-fsS','-c',jar,'-d','username=example&password=temporary-test-password',url+'login.php')
for page in ('certificate','telegram','settings','subscription','category','plans','trials','broadcast','automation','backup'):
    html=run('curl','-fsS','-b',jar,url+page+'.php')
    assert '<main class="wrap' in html and 'name="csrf"' in html,page
assert not Path('/tmp/hook-change').exists()

import re
csrf=re.search('name="csrf" value="([^"]+)"',html)[1]
# Exercise progress rendering and cancellation with a paused fixture only.
job=db("INSERT INTO send_list(type,state,`offset`) VALUES ('webhtml',0,1); SELECT LAST_INSERT_ID()")
assert job.isdigit()
broadcast=url+'broadcast.php'
page=run('curl','-fsS','-b',jar,broadcast)
assert 'توقف ارسال' in page and 'منتظر تأیید در ربات' in page
run('curl','-fsS','-b',jar,'-F','csrf='+csrf,'-F','action=cancel','-F','id='+job,broadcast)
assert db('SELECT COUNT(*) FROM send_list WHERE id='+job)=='0'
# Exercise the actual CSRF form, including a replay, and the real broadcast worker.
users_url=url+'users.php'
before=db('SELECT uuid,uid,proto,created,expires,url FROM sx_trials ORDER BY uuid')
assert before
db("UPDATE users SET freetrial='used' WHERE userid=11")
original_rules=db("SELECT HEX(value) FROM setting WHERE type='sx_trials'")
reset_rules=json.dumps({'rules':{k:dict(title=k,type='wg-c',gb=1,hours=2) for k in ['new','second','wg-c']}})
db(f"UPDATE setting SET value='{reset_rules}' WHERE type='sx_trials'")
users_page=run('curl','-fsS','-b',jar,users_url)
rev=re.search('name="revision" value="([a-f0-9]{64})"',users_page)[1]
def reset_post(*plans,notice='هدیه امروز <&> {plans}'):
    run('curl','-fsS','-b',jar,'-F','csrf='+csrf,'-F','action=reset_tests','-F','revision='+rev,'--form-string','notice='+notice,*[v for p in plans for v in ['-F','plans[]='+p]],users_url)
assert users_page.count('<input type="checkbox" name="plans[]"')==3
reset_post()
reset_post('unknown')
reset_post('new',notice=' ')
assert db("SELECT COUNT(*) FROM setting WHERE type='sx_trial_reset'")=='0'
for _ in range(2):reset_post('new','wg-c')
msg=json.loads(bytes.fromhex(db("SELECT HEX(text) FROM send_list WHERE text LIKE '%trial_reset%' LIMIT 1")))['html']
assert 'هدیه امروز &lt;&amp;&gt;' in msg and 'new' in msg and 'wg-c' in msg and 'second' not in msg and '{plans}' not in msg
assert db("SELECT freetrial FROM users WHERE userid=11")=='used'
assert db('SELECT uuid,uid,proto,created,expires,url FROM sx_trials ORDER BY uuid')==before
assert db("SELECT COUNT(*) FROM send_list WHERE state=1 AND text LIKE '%trial_reset%'")=='1'
assert db("SELECT COUNT(*) FROM setting WHERE type='sx_trial_reset'")=='1'
check_reset=Path(__file__).resolve().with_name('reset.php')
run('php',str(check_reset))
recipients=db("SELECT userid FROM users WHERE userid>0 AND (step IS NULL OR step<>'banned')").split()
assert '11' in recipients
run('runuser','-u','smilebot','--','php','core/cron_job.php','1','settings/messageoveral.php')
assert sorted(Path('/tmp/reset-notified').read_text().split())==sorted(recipients)
db(f"UPDATE setting SET value=UNHEX('{original_rules}') WHERE type='sx_trials'")
print('Trial reset and broadcast verified')
def transfer(action,*args):
    run('curl','-fsS','-b',jar,'-F','csrf='+csrf,'-F','key=local-test-1234','-F','action='+action,*args,url+'backup.php')
transfer('sxExport','-o','/tmp/settings.sxb')
assert Path('/tmp/settings.sxb').read_bytes().startswith(b'SXB1')
old=db("SELECT value FROM setting WHERE type='sx_trials'")
assert old
db("UPDATE setting SET value='{}' WHERE type='sx_trials'")
transfer('sxImport','-F','settingsFile=@/tmp/settings.sxb','-F','confirm=1')
assert old==db("SELECT value FROM setting WHERE type='sx_trials'")
def migrate(action,*args):
    run('curl','-fsS','-b',jar,'-F','csrf='+csrf,'-F','migrationKey=testing-portable-2026','-F','action='+action,*args,url+'backup.php')
    res=run('curl','-fsS','-b',jar,url+'backup.php')
    print([x[:250] for x in res.splitlines() if 'alert' in x or 'flash' in x or 'toast' in x][:5])
db("UPDATE users SET wallet=245678 WHERE userid=11")
assets=Path(run('php','-r',"require 'core/master.php';echo tenant_data_dir(1);"))/'mini'
print('assets directory',assets)
assets.mkdir(exist_ok=True)
run('chown','smilebot:smilebot',str(assets))
asset=assets/'test.png'
asset.write_bytes(b'portable-image')
asset.chmod(0o644)
db("ALTER TABLE users AUTO_INCREMENT=85001") if db("SHOW COLUMNS FROM users LIKE 'id'") and 'auto_increment' in db("SHOW COLUMNS FROM users LIKE 'id'") else None
db("SET sql_mode='';INSERT INTO server_config (id,panel_url,username,password) VALUES(91,'https://panel.example.org','sample','mock-portable-token');UPDATE server_plans SET smile_ids='1,4' WHERE server_id=91;ALTER TABLE server_plans AUTO_INCREMENT=85001")
migrate('sxStore','-o','/tmp/full.sxm')
print(run('runuser','-u','smilebot','--','php','-r',"require 'core/master.php';define('OVERAL_TENANT_ID',1);require 'core/portable.php';echo json_encode(sxPaths());"))
asset.unlink()
full=Path('/tmp/full.sxm').read_bytes()
assert full.startswith(b'SXM1') and b'mock-portable-token' not in full
Path('/tmp/broken.sxm').write_bytes(full[:-10])
db("DELETE FROM server_config WHERE id=91;UPDATE server_plans SET smile_ids='' WHERE server_id=91;ALTER TABLE server_plans AUTO_INCREMENT=20;UPDATE users SET wallet=13 WHERE userid=11;UPDATE server_plans SET inbound_id=8 WHERE server_id=91")
for name,expected in [('broken',13),('full',245678),('full',245678)]:
    migrate('sxRestore','-F','migration=@/tmp/'+name+'.sxm','-F','replaceStore=1')
    assert db("SELECT wallet FROM users WHERE userid=11")==str(expected),name
assert db("SELECT password FROM server_config WHERE id=91")=='mock-portable-token'
assert db("SELECT smile_ids FROM server_plans WHERE server_id=91 LIMIT 1")=='1,4'
assert db("SELECT AUTO_INCREMENT FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='server_plans'")=='85001'
assert asset.read_bytes()==b'portable-image'
assert db("SELECT inbound_id FROM server_plans WHERE server_id=91 LIMIT 1")=='1'
assert db("SELECT state FROM pays WHERE hash_id='receipt1'")=='approved'
assert db("SELECT value FROM setting WHERE type='sx_trials'")==old
subprocess.run(['python3','-I','/opt/smile-shop/manage.py'],input=b'2\n\n8443\nshoptest\n\n\ny\n0\n',check=True)
assert json.loads(Path('/etc/smile-shop/shop.json').read_text())['port']==8443
assert 'password' in run('curl','-fsS','https://shop.example.org:8443/shoptest/panel/login.php')
assert 'SmileXray' in run('curl','-fsS','https://shop.example.org:8443/shoptest/t/1/settings/miniapp.php')

caption=run('php','-r',"""require 'settings/ov_delivery.php';function ov_mv($id,$v){return $v;}$botUrl='https://shop.example.org:8443/shoptest/t/1/';$url='https://example.org/sub/example';$GLOBALS['smile_names'][$url]='WireGuard';echo ov_config_caption('wg-c','Example',10,30,$url,'','sanaei','exampletoken');""")
assert 'https://example.org/sub/example' in caption and 'subLink.php' not in caption and 'Smile Panel' not in caption

db("UPDATE smile_sales SET url=CONCAT('https://shop.example.org:8443/overal-bot/mock/',sub_id)")
run('python3','-I','/opt/smile-shop/manage.py','--random-path')
base=Path('/etc/smile-shop/basepath').read_text().strip()
assert base.startswith('x-') and len(base)==18
origin='https://shop.example.org:8443/'
assert 'password' in run('curl','-fsS',origin+base+'/panel/login.php')
assert 'SmileXray' in run('curl','-fsS',origin+base+'/t/1/settings/miniapp.php')
for prefix in ('s/','shoptest/t/1/s/'):
    assert 'expire=3000' in run('curl','-ifsS',origin+prefix+token)
