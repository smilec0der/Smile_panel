"""Drive simultaneous VLESS streams from one account through two listeners."""
import concurrent.futures,json,os,socket,subprocess,threading,time,tempfile
from pathlib import Path
assert os.environ.get('GITHUB_ACTIONS')=='true'
def run(*args):subprocess.run(args,check=True)
assert len(subprocess.check_output(['ip','-o','link']).splitlines())==1
run('ip','link','set','lo','up')
run('ip','addr','add','11.0.0.1/32','dev','lo')
host='127.0.0.1'
uuid='3fa85f64-5717-4562-b3fc-2c963f66afa6'
server=dict(api=dict(tag='api',listen='127.0.0.1:48163',services=['StatsService']),stats={},
           policy=dict(levels={'0':dict(statsUserUplink=True,statsUserDownlink=True)}),
           inbounds=[],outbounds=[dict(protocol='freedom')])
client=dict(inbounds=[],outbounds=[],routing=dict(rules=[]))
for i in [0,1]:
    tag='vless-'+str(48161+i)
    server['inbounds'].append(dict(listen=host,port=48161+i,tag=tag,protocol='vless',
      settings=dict(decryption='none',clients=[dict(email='same@example.com',id=uuid)])))
    client['inbounds'].append(dict(listen=host,port=48201+i,tag=tag,protocol='dokodemo-door',
        settings=dict(address='11.0.0.1',port=48301+i,network='tcp')))
    client['outbounds'].append(dict(tag='out'+tag,protocol='vless',
        settings=dict(vnext=[dict(address=host,port=48161+i,users=[dict(id=uuid,encryption='none')])])))
    client['routing']['rules'].append(dict(type='field',inboundTag=[tag],outboundTag='out'+tag))
barrier=threading.Barrier(2,timeout=12)
def check(s,count):
    while count:
        chunk=s.recv(min(count,65536))
        assert chunk and chunk==b'X'*len(chunk)
        count-=len(chunk)
def send(i):
    with socket.create_connection((host,48201+i),timeout=15) as sock:
        sock.sendall(b'X'*((1+2*i)<<20))
        check(sock,(2+2*i)<<20)
def receive(i,listener):
    with listener.accept()[0] as s:
        s.settimeout(15)
        check(s,(1+2*i)<<20)
        barrier.wait()
        s.sendall(b'X'*((2+2*i)<<20))
procs=[]
try:
    with tempfile.TemporaryDirectory() as tmp:
        for name,cfg in [('server',server),('client',client)]:
            path=Path(tmp)/(name+'.json')
            path.write_text(json.dumps(cfg))
            procs.append(subprocess.Popen([os.environ['XRAY'],'run','-c',path]))
        time.sleep(2)
        with concurrent.futures.ThreadPoolExecutor(4) as pool:
            tasks=[]
            for i in [0,1]:
                listener=socket.create_server(('11.0.0.1',48301+i))
                listener.settimeout(16)
                tasks.extend([pool.submit(receive,i,listener),pool.submit(send,i)])
            for task in tasks:task.result()
        time.sleep(.5)
        run('/tmp/check-meter','-test.run','^TestSmileConcurrentCounters$','-test.v')
finally:
    for proc in procs:proc.terminate();proc.wait()
