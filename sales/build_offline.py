"""Build a self-contained Python upgrade from the two locally downloaded files."""
import sys, hashlib, zipfile
from pathlib import Path
def pack(installer, archive, target):
    code=installer.read_text(encoding="utf-8-sig")
    with archive.open('rb') as f:
        digest=hashlib.file_digest(f,'sha256').hexdigest()
    if 'ZIP_SHA = "' + digest + '"' not in code:
        raise ValueError('Linux package hash does not match the installer')
    start=code.index('    url = ',code.index('def download(tmp):'))
    end=code.index('    require(digest(archive)',start)
    code=code[:start]+"""    archive = tmp/"panel.zip"
    with zipfile.ZipFile(sys.argv[0]) as bundle, bundle.open("panel.zip") as src, archive.open("xb") as dst:
        shutil.copyfileobj(src,dst)
"""+code[end:]
    compile(code,'__main__.py','exec')
    with zipfile.ZipFile(target,'x') as out:
        out.writestr('__main__.py',code)
        out.write(archive,'panel.zip')
if __name__=='__main__':
    pack(*(Path(arg) for arg in sys.argv[1:]))
