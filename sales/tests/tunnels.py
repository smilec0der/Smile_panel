"""Only for the isolated GitHub runner. Neither namespace has external connectivity."""
import ipaddress,json,os,subprocess as sp,sys,tempfile,threading,time
from pathlib import Path
from http.server import BaseHTTPRequestHandler,ThreadingHTTPServer

assert os.environ['GITHUB_ACTIONS']=='true'
def run(*args, client=False, data=None):
    return sp.check_output((peer if client else [])+list(args),input=data,timeout=30)
assert len(run('ip','-o','link').splitlines())==1
fixture=json.loads(Path(sys.argv[1]).read_text())
proto=sys.argv[2]
listener=fixture['inbounds'][['wg-c','openvpn','l2tp'].index(proto)]
ip=str(ipaddress.ip_interface(fixture['ips'][proto][0]).ip)
gateway=ip.rsplit('.',1)[0]+'.1'
target='11.0.0.1'
ns=sp.Popen(['unshare','--net','sleep','150'])
peer=['nsenter','-t',str(ns.pid),'-n']
time.sleep(.4)
assert os.readlink('/proc/self/ns/net')!=os.readlink('/proc/%s/ns/net'%ns.pid)
work=tempfile.TemporaryDirectory()
os.chdir(work.name)
procs=[ns]
def spawn(*args,client=False):
    procs.append(sp.Popen((peer if client else [])+list(args)))

def setup():
    run('ip','link','add','srv','type','veth','peer','name','cli')
    run('ip','link','set','cli','netns',str(ns.pid))
    for c,dev,addr in [(False,'srv','172.24.0.1'),(True,'cli','172.24.0.2')]:
        run('ip','link','set','lo','up',client=c)
        run('ip','addr','add',addr+'/30','dev',dev,client=c)
        run('ip','link','set',dev,'up',client=c)
    # Give the target a distinct network stack: TPROXY needs the original
    # UDP destination socket in the router namespace to be free for replies.
    global destination
    destination=sp.Popen(['unshare','--net','sleep','150'])
    procs.append(destination)
    time.sleep(.4)
    dst=['nsenter','-t',str(destination.pid),'-n']
    run('ip','link','add','wan','type','veth','peer','name','sink')
    run('ip','link','set','sink','netns',str(destination.pid))
    run('ip','addr','add','11.0.0.2/30','dev','wan')
    run('ip','link','set','wan','up')
    run(*dst,'ip','addr','add',target+'/30','dev','sink')
    run(*dst,'ip','link','set','sink','up')
    run(*dst,'ip','link','set','lo','up')
    dev='tun0'
    if proto=='wg-c':
        dev='wg0'
        keys=[run('wg','genkey') for _ in range(2)]
        for c in [0,1]:
            run('ip','link','add',dev,'type','wireguard',client=c)
            run('wg','set',dev,'listen-port','51820','private-key','/dev/stdin','peer',
                run('wg','pubkey',data=keys[1-c]).decode().strip(),'allowed-ips',
                target+'/32' if c else ip+'/32','endpoint',f'172.24.0.{2-c}:51820',client=c,data=keys[c])
            run('ip','addr','add',(ip if c else gateway)+'/32','dev',dev,client=c)
            run('ip','link','set',dev,'mtu','1380','up',client=c)
        run('ip','route','add',ip+'/32','dev',dev)
    elif proto=='openvpn':
        run('openvpn','--genkey','secret','session.key')
        for c in [0,1]:
            spawn('openvpn','--dev',dev,'--proto','udp','--port','1194','--remote',f'172.24.0.{2-c}',
                  '--secret','session.key','--cipher','AES-256-CBC','--auth','SHA256','--ifconfig',
                  ip if c else gateway,gateway if c else ip,'--tun-mtu','1380','--disable-dco',client=c)
    else:
        dev='ppp0'
        for c in [0,1]:
            opts=Path(f'options{c}').resolve()
            opts.write_text('noauth\nnoccp\nnoipdefault\nmtu 1380\nmru 1380\n'+('ipcp-accept-local\nipcp-accept-remote\n' if c else ''))
            cfg=Path(f'side{c}.conf')
            cfg.write_text('[global]\nport = 1701\n'+('[lac local]\nlns = 172.24.0.1\n' if c else
                f'[lns default]\nip range = {ip}-{ip}\nlocal ip = {gateway}\n')+
                f'require authentication = no\npppoptfile = {opts}\nlength bit = yes\n')
            spawn('xl2tpd','-D','-c',str(cfg.resolve()),'-p',str(Path(f'pid{c}').resolve()),
                  '-C',str(Path(f'control{c}').resolve()),client=c)
        time.sleep(1)
        fd=os.open('control1',os.O_WRONLY|os.O_NONBLOCK)
        os.write(fd,b'c local\n');os.close(fd)
    for _ in range(60):
        if any(a['local']==ip for d in json.loads(run('ip','-j','-4','addr',client=True)) if d['ifname']==dev for a in d['addr_info']):break
        time.sleep(.2)
    else:raise RuntimeError('No tunnel address: '+str(run('ip','-o','addr',client=True)))
    run('ip','route','add',target+'/32','dev',dev,'src',ip,client=True)
    run('ip','rule','add','fwmark','1','lookup','100')
    run('ip','route','add','local','0.0.0.0/0','dev','lo','table','100')
    run('nft','-f','-',data=f"""table ip lab {{
 chain intercept {{
  type filter hook prerouting priority mangle; policy accept;
  iifname "{dev}" meta l4proto udp counter tproxy to :{listener['port']} meta mark set 1 accept
  iifname "{dev}" meta l4proto tcp counter tproxy to :{listener['port']} meta mark set 1 accept
 }}
}}
""".encode())
    print('Tunnel up',proto,ip,dev,listener['port'],flush=True)

payload=b'X'*(4*1024*1024)
class Handler(BaseHTTPRequestHandler):
    def do_GET(self):
        assert self.client_address[0]=='11.0.0.2'
        self.send_response(200);self.send_header('Content-Length',str(len(payload)));self.end_headers()
        self.wfile.write(payload)
    def do_POST(self):
        assert self.client_address[0]=='11.0.0.2'
        assert self.rfile.read(int(self.headers['Content-Length']))==payload
        self.send_response(200);self.send_header('Content-Length','0');self.end_headers()

def at_destination(factory):
    with open('/proc/self/ns/net','rb') as current, open(f'/proc/{destination.pid}/ns/net','rb') as dest:
        os.setns(dest.fileno(),0)
        try:return factory()
        finally:os.setns(current.fileno(),0)

def udp_probe():
    # A paced flow in each direction, below the path capacity but above both rates.
    script = """
import socket,sys,time
def send(sock,addr):
    start=time.monotonic()
    for i in range(15000):
        sock.sendto(b'U'*1100,addr)
        delay=start+(i+1)/1500-time.monotonic()
        if delay>0:time.sleep(delay)
def receive(sock):
    # Measure delivery time, excluding both the initial burst and queue drain.
    sock.settimeout(2)
    sock.recv(1400)
    start=time.monotonic()
    total=0
    while True:
        packet=sock.recv(1400)
        elapsed=time.monotonic()-start
        if elapsed>=9:return round(total/6/1024,1)
        if elapsed>=3:total+=len(packet)
"""
    ctx={}
    exec(script,ctx)
    udp=at_destination(lambda:ctx['socket'].socket(ctx['socket'].AF_INET,ctx['socket'].SOCK_DGRAM))
    udp.bind((target,0))
    udp.settimeout(5)
    def answer():
        msg,addr=udp.recvfrom(1024)
        assert msg==b'down'
        ctx['send'](udp,addr)
    thread=threading.Thread(target=answer,daemon=True)
    thread.start()
    down=float(run('python3','-c',script+"""
s=socket.socket(socket.AF_INET,socket.SOCK_DGRAM)
s.sendto(b'down',(sys.argv[1],int(sys.argv[2])))
print(receive(s))
""",target,str(udp.getsockname()[1]),client=True))
    thread.join()
    child=sp.Popen(peer+['python3','-c',script+"""
s=socket.socket(socket.AF_INET,socket.SOCK_DGRAM)
send(s,(sys.argv[1],int(sys.argv[2])))
""",target,str(udp.getsockname()[1])])
    up=ctx['receive'](udp)
    assert child.wait(timeout=6)==0
    udp.close()
    return down,up

def measure(limited):
    policy=Path('policy.json').resolve()
    # Baseline keeps other accounts limited so a global limiter cannot pass.
    policy.write_text(json.dumps({'users':[u for u in fixture['policy']['users'] if limited or u['email']!=proto]}))
    cfg=Path('config.json').resolve()
    cfg.write_text(json.dumps(dict(inbounds=[listener],outbounds=[dict(protocol='freedom',tag='direct')],log=dict(loglevel='warning'))))
    proc=sp.Popen(['/opt/vpn-ui/bin/xray-linux-amd64','run','-c',str(cfg)],env=dict(os.environ,XRAY_SPEEDLIMIT_FILE=str(policy)))
    try:
        time.sleep(2)
        assert proc.poll() is None
        if fixture['policy']['users'][0]['downBps']==5120000:
            from concurrent.futures import ThreadPoolExecutor
            totals=[]
            def stream(_):
                for i in range(3):
                    with sp.Popen(peer+['curl','-fsS','--noproxy','*','--max-time','25',f'http://{target}:{srv.server_port}/'],stdout=sp.PIPE) as proc:
                        received=0
                        while chunk:=proc.stdout.read(32768):
                            assert chunk==b'X'*len(chunk)
                            received+=len(chunk)
                            totals.append((time.monotonic(),len(chunk)))
                        assert proc.wait()==0 and received==len(payload)
            start=time.monotonic()
            with ThreadPoolExecutor(max_workers=5) as pool:list(pool.map(stream,range(5)))
            elapsed=time.monotonic()-start
            print('RESULT',proto,'5 downloads 60 MiB elapsed',elapsed,'KiB/s',61440/elapsed,flush=True)
            if limited:
                steady=sum(n for when,n in totals if 2<=when-start<10)/8192
                print('RESULT steady aggregate KiB/s',proto,steady,flush=True)
                assert 10.7<elapsed<15 and 4700<steady<5300,(elapsed,steady)
            else:assert elapsed<9,elapsed
            return [],[]
        times=[]
        for up in (False,True):
            start=time.monotonic()
            body=run('curl','-fsS','--noproxy','*','--max-time','24',*(['-H','Expect:','--data-binary','@-'] if up else []),
                     f'http://{target}:{srv.server_port}/',client=True,data=payload if up else None)
            assert body==(b'' if up else payload)
            times.append(time.monotonic()-start)
        print('RESULT',proto,'limited' if limited else 'baseline','4MiB down/up seconds',times,flush=True)
        udp=udp_probe()
        print('RESULT UDP',proto,'limited' if limited else 'baseline','steady KiB/s down/up',udp,flush=True)
        return times,udp
    finally:
        proc.terminate();proc.wait(timeout=5)

try:
    setup()
    srv=at_destination(lambda:ThreadingHTTPServer((target,0),Handler))
    threading.Thread(target=srv.serve_forever,daemon=True).start()
    control,udp0=measure(False)
    capped,udp1=measure(True)
    print(run('nft','list','table','ip','lab').decode())
    for baseline,limited,rate in zip(control,capped,[512,768]):
        assert limited>baseline*2 and 4096/rate-1.6<limited<4096/rate+3,(proto,baseline,limited)
    for baseline,limited,rate in zip(udp0,udp1,[512,768]):
        assert baseline>1350 and 0.9*rate<limited<1.1*rate,(proto,baseline,limited)
finally:
    for proc in reversed(procs):
        proc.terminate()
        try:proc.wait(timeout=3)
        except sp.TimeoutExpired:proc.kill()
