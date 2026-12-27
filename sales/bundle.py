"""Build standalone upgrade against the exact published .4 archive."""
import base64,zlib,hashlib,tarfile,json,sys
from pathlib import Path
src=Path(__file__).parent
manifest={}
with tarfile.open(sys.argv[1]) as archive:
    for p in [src/'manage.php',src/'manage.py',src/'activate.php',*(src/'overal').rglob('*.php')]:
        rel=p.relative_to(src).as_posix()
        try:old=archive.extractfile('sales/'+rel).read()
        except KeyError:
            if rel not in ('manage.php','manage.py','overal/settings/sx.php'):raise
            old=None
        data=p.read_bytes().replace(b'\r\n',b'\n')
        if old==data:continue
        if rel in ('overal/core/master.php','overal/panel/certificate.php','overal/core/cron.php'):raise RuntimeError('Adapt standalone paths before packaging '+rel)
        manifest[rel]=[hashlib.sha256(old).hexdigest() if old else '',base64.b64encode(data).decode()]
payload=base64.b64encode(zlib.compress(json.dumps(manifest,sort_keys=True).encode(),9)).decode()
Path(sys.argv[2]).write_text((src/'refresh.py').read_text().replace("PAYLOAD=''","PAYLOAD='"+payload+"'"),newline='\n')
print('Packaged',len(manifest),'changes')
