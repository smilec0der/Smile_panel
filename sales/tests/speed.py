"""Only loopback traffic, using the core and policy from the actual Linux package."""
import json,os,subprocess,time,threading,uuid,tempfile
from pathlib import Path
from http.server import BaseHTTPRequestHandler,ThreadingHTTPServer
assert os.environ['GITHUB_ACTIONS']=='true'
root=Path('/opt/vpn-ui/bin')
policy=root/'speedlimits.json'
for i in range(25):
    if policy.exists() and b'demo1' in policy.read_bytes():break
    time.sleep(1)
print('Installed core and policy',list(root.glob('xray-*')),policy.exists(),flush=True)
user=next(u for u in json.loads(policy.read_text())['users'] if u['email']=='demo1')
assert (user['downBps'],user['upBps'])==(524288,786432)
payload=b'X'*3145728
class Handler(BaseHTTPRequestHandler):
    def do_GET(self):
        self.send_response(200);self.send_header('Content-Length',str(len(payload)));self.end_headers()
        self.wfile.write(payload)
    def do_POST(self):
        assert self.rfile.read(int(self.headers['Content-Length']))==payload
        self.send_response(200);self.send_header('Content-Length','0');self.end_headers()
host='127.0.0.1'
# A local-only alias inside an empty network namespace. No external interface or route.
assert os.listdir('/sys/class/net')==['lo'] or subprocess.check_output(['ip','-o','link','show']).count(b'\n')==1
target='11.0.0.1'
subprocess.run(['ip','link','set','lo','up'],check=True)
subprocess.run(['ip','addr','add',target+'/32','dev','lo'],check=True)
srv=ThreadingHTTPServer((target,0),Handler)
threading.Thread(target=srv.serve_forever,daemon=True).start()
ids=[str(uuid.uuid4()),str(uuid.uuid4())]
ins=[dict(listen=host,port=34901,protocol='vless',tag='server',settings=dict(decryption='none',clients=[dict(id=k,email=e) for k,e in zip(ids,['demo1','control'])]))]
outs=[dict(tag='direct',protocol='freedom')]
rules=[]
for i,k in enumerate(ids):
    tag='test'+str(i)
    ins.append(dict(listen=host,port=34902+i,tag='in'+tag,protocol='socks',settings=dict(auth='noauth')))
    outs.append(dict(tag=tag,protocol='vless',settings=dict(vnext=[dict(address=host,port=34901,users=[dict(id=k,encryption='none')])])))
    rules.append(dict(type='field',inboundTag=['in'+tag],outboundTag=tag))
with tempfile.TemporaryDirectory() as work:
    processes=[]
    try:
        for tag,config in [('server',dict(inbounds=ins[:1],outbounds=outs[:1])),('client',dict(inbounds=ins[1:],outbounds=outs[1:],routing=dict(rules=rules)))]:
            config['log']=dict(loglevel='debug')
            cfg=Path(work)/(tag+'.json')
            cfg.write_text(json.dumps(config))
            processes.append(subprocess.Popen([root/'xray-linux-amd64','run','-c',cfg],cwd=work,env=dict(os.environ,XRAY_SPEEDLIMIT_FILE=str(policy))))
        time.sleep(3)
        for up,limit in [(False,512),(True,768)]:
            times=[]
            for port in [34903,34902]:
                start=time.monotonic()
                body=subprocess.check_output(['curl','-fsS','--max-time','25','--noproxy','','--socks5',f'{host}:{port}',*(['-H','Expect:','--data-binary','@-'] if up else []),f'http://{target}:{srv.server_port}/'],input=payload if up else b'')
                assert body==(b'' if up else payload)
                times.append(time.monotonic()-start)
            print('Upload' if up else 'Download',limit,'KB/s, control and limited seconds:',times,flush=True)
            assert times[1]>2*times[0] and 0.6*3072/limit<times[1]<1.6*3072/limit
    finally:
        for proc in processes:proc.terminate();proc.wait(timeout=10)
