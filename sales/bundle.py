"""Build standalone upgrade against the exact published .4 archive."""
import base64,zlib,hashlib,tarfile,json,sys
from pathlib import Path
src=Path(__file__).parent
manifest={}
shop52={
    "overal/settings/miniapp.php": "1925e510a3532cd00586203c6a16ec018f2c0490bd28bf66c4b2bdc026649d99",
    "overal/settings/messageoveral.php": "a6efcf51d9e3e0278afe07aed6dc637e06605993e356b42e7f9938120a4351f2"
}
shop51={
    "overal/panel/users.php": "dd3754d91c0cd3964c76da0cd56f289ffc61a31cead1d43d7a8f078a20513c4e",
    "overal/settings/trials.php": "1370f85b5826f25922ab9b70444a02b8cf60794c3e8a7f5b9aa4896fd06dab60"
}
shop50={
    "overal/panel/users.php": "79c090964d3bb517842d8ea43d28e92a46ee07b7016d285dc208220543a85e70",
    "overal/settings/trials.php": "925f8814a0f8d89382708cfc5b324ce3567fa5dea8f601968183bf7bbff44daa",
    "overal/settings/messageoveral.php": "62fbb2dd556153dcb33410de3c708f0e080b3c0659bcaf61c26a9a20621f8b6b"
}
shop49={
    "overal/settings/trials.php": "06ff5a123acb17defcb95dc2c3e7d8223b0c844bcb203a06df16062737d79665",
    "gifts.php": "08ca8fbbf742b2c8b014c353afea4dbd211c07b0edbc187f194831623f262e0b",
    "overal/settings/smile.php": "c0c30825e21161b5a3555622b9699155c06cac7575ab5728c9289a7376e93aca",
    "overal/settings/miniapp.php": "074200200cada966748ae885c730f54b614c866851469e85aa59d970b770b49e",
    "overal/settings/smileSub.php": "3d48629e5853290cbaaeb04a82a0c5291745716c2e6537a3711eb3d2586e8767"
}
shop47={
    "gifts.php": "3301e0c8eb18576c830dc4560c892cbf87985d5d98c8c76b4cff9b785dbf43c1",
    "overal/panel/includ/ui.php": "56415b2f0203511befefc57dae4f94d9f8c2dd635f63746aecfb970cf4b0d6ff",
    "overal/settings/smileOps.php": "d99c60ea5a2d4e2f27a0d0686719c9031bbcaf18c9374ba46a5a823e3a5a6e26"
}
shop46={
    "gifts.php": "756b8de3f2c27d0cd52ebff673ab1c232438f2a627ea1810266428d2a1707ba2",
    "overal/settings/smile.php": "de3ce6d51ce047312514bda9546069b0d5731ca9cddd0d31468b14084d77b806",
    "overal/settings/trials.php": "f158ae9c8675ed6fe9662963c1204ce1d0f407a40d27d7c96a3ca14894509e3e",
    "overal/settings/smileCleanup.php": "a115624340dee252651ee8b8295bbe016ac8617b5682776fc56d5ae9ddfd0943",
    "overal/panel/includ/ui.php": "0520a939dc07a9b425ba6a6fa55a925765fae14548fc08f0b5d6a23f299ed16d",
    "overal/panel/plans.php": "9e6e522503a2d5ee46ffdd176b264263df4cc99d1b00582cabbd9352eb821cde",
    "overal/panel/trials.php": "00b9cdbf1f934cb41e124f41f135db98e5c9520e681b27f7f20df94edbca2f0a"
}
shop45={
    "overal/settings/smile.php": "cc7d6a1b710a4b527098aecca94db8e5a1eb10e946d68ec5bdd4bd78ee9b7e32",
    "overal/settings/warnusers.php": "88fdfd7d9c1e32c2a9bf8f08bfeecf333ed9f7eba4cee39eecd079f408f1eb4a"
}
shop44={
    "overal/bot.php": "4ba66feeaf37beb8f4a578bd5ff21806496253bdf43d8e8f8c656afe652a8488",
    "overal/settings/catalog.php": "c5c38e2a5061b9960e79a4b0f99a5a15bb1317a9e663b24fe6b4cb7ebe6bd181",
    "overal/settings/sx.php": "81df27917d11d9393674c1f31918381c53c737285fc5c45e9b6317dfa86c4390",
    "overal/settings/ov_receipt.php": "21cd274d26edb54754e9ccbbae39229356dc2e396d1ffebce13b9e13c806adf0"
}
shop43=json.loads((src/'shop43.json').read_text())
shop27=json.loads((src/"shop27.json").read_text())
shop25=json.loads((src/'shop25.json').read_text())
base24=json.loads((src/'smile24-hashes.json').read_text())
last=json.loads((src/'smile6-hashes.json').read_text())
previous=json.loads((src/'smile5-hashes.json').read_text())
prior=json.loads((src/'smile4-hashes.json').read_text())
with tarfile.open(sys.argv[1]) as archive:
    for p in [src/'overal/assets/smile/smilexray.png',src/'gifts.php',src/'overal/assets/smile/v2mark.png',src/'tls.py',src/'overal/.htaccess',src/'poll.php',src/'manage.php',src/'manage.py',src/'activate.php',*(src/'overal').rglob('*.php')]:
        rel=p.relative_to(src).as_posix()
        try:old=archive.extractfile('sales/'+rel).read()
        except KeyError:
            if rel not in ('overal/settings/smileWire.php','overal/panel/weights.php','overal/settings/smileOps.php','overal/panel/automation.php','overal/panel/includ/sxPicker.php','overal/settings/smileCleanup.php','overal/core/portable.php','overal/assets/smile/smilexray.png','gifts.php','overal/assets/smile/v2mark.png','manage.php','manage.py','overal/settings/sx.php','poll.php','overal/panel/telegram.php','overal/core/telegram.php','overal/settings/catalog.php','overal/settings/trials.php','overal/panel/trials.php','overal/panel/subscription.php','overal/settings/smileSub.php'):raise
            old=None
        data=p.read_bytes() if p.suffix=='.png' else p.read_bytes().replace(b'\r\n',b'\n')
        if rel in ('overal/core/master.php','tls.py','overal/panel/certificate.php'):
            def adjust(raw):
                return raw.replace(b'/etc/overal',b'/etc/smile-shop').replace(b'/var/lib/overal',b'/var/lib/smile-shop').replace(b'www-data',b'smilebot').replace(b"getenv('OVERAL_CONFIG') ?: ",b'')
            data,old=adjust(data),adjust(old)
        if old==data:continue
        if rel=='overal/core/cron.php':raise RuntimeError('Adapt standalone paths before packaging '+rel)
        manifest[rel]=[[hashlib.sha256(old).hexdigest() if old else '',shop52.get(rel,''),shop51.get(rel,''),shop50.get(rel,''),shop49.get(rel,''),shop47.get(rel,''),shop46.get(rel,''),shop45.get(rel,''),shop44.get(rel,''),shop43.get(rel,''),prior.get(rel,''),previous.get(rel,''),last.get(rel,''),base24.get(rel,''),shop25.get(rel,''),shop27.get(rel,''),json.loads((src/'shop40.json').read_text()).get(rel,''),json.loads((src/'shop33.json').read_text()).get(rel,''),json.loads((src/'shop32.json').read_text()).get(rel,''),json.loads((src/'shop31.json').read_text()).get(rel,''),json.loads((src/'shop30.json').read_text()).get(rel,''),json.loads((src/'shop29.json').read_text()).get(rel,''),json.loads((src/'shop28.json').read_text()).get(rel,''),{'overal/panel/trials.php': '424d1ed3cc76ceae26f73f239028403cc6b6713223e3e98b6309d462b534e66f', 'overal/settings/miniapp.php': '51c8ce2b3fde99376da79d6bedbeb8e83bd09f2c953dbe014464cf994e63de06'}.get(rel,'')],base64.b64encode(data).decode()]
payload=base64.b64encode(zlib.compress(json.dumps(manifest,sort_keys=True).encode(),9)).decode()
Path(sys.argv[2]).write_text((src/'refresh.py').read_text().replace("PAYLOAD=''","PAYLOAD='"+payload+"'"),newline='\n')
print('Packaged',len(manifest),'changes')

if len(sys.argv)>3:
    code=(src/'complete.py').read_text()
    for key,p in [('PANEL_SOURCE',src/'auto24.py'),('SHOP_SOURCE',src/'standalone.py'),('PATCH_SOURCE',Path(sys.argv[2])),('MERGE_SOURCE',src/'xui_merge.py')]:
        value=base64.b64encode(zlib.compress(p.read_bytes().replace(b'\r\n',b'\n'),9)).decode()
        code=code.replace(key+"=''",key+"='"+value+"'")
    compile(code,'Smile.py','exec')
    Path(sys.argv[3]).write_text(code,newline='\n')
