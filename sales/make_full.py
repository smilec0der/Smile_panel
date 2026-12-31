import hashlib,subprocess,sys,json,zipfile
from pathlib import Path
import standalone as s,auto24 as a
root=Path(sys.argv[1]).resolve()
store=root/s.ARCHIVE
s.fetch(s.BASE+s.ARCHIVE,s.SHA,store)
s.fetch(f'https://github.com/{a.REPO}/releases/download/{a.RELEASE}/Smile_panel-linux-amd64.zip',a.ZIP_SHA,root/'panel.zip')
subprocess.run([sys.executable,'sales/bundle.py',store,'/tmp/refresh.py',root/'Smile.py'],check=True)
with zipfile.ZipFile('SmileFull.pyz','x') as bundle:
    bundle.write('sales/full_offline.py','__main__.py')
    hashes={}
    for f in [root/'Smile.py',root/'panel.zip',store,root/'Packages',root/'packages',*root.glob('*.deb')]:
        bundle.write(f,f.name)
        if f.name not in ('Smile.py','panel.zip'):
            with f.open('rb') as data:hashes[f.name]=hashlib.file_digest(data,'sha256').hexdigest()
    bundle.writestr('hashes.json',json.dumps(hashes))
