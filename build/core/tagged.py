"""Key traffic by inbound and account at both Xray dispatcher entry points."""
import json, sys
from pathlib import Path

source=Path(sys.argv[1]).resolve()/'app/dispatcher/default.go'
out=Path(sys.argv[2]).resolve()
code=source.read_text()
for direction in ('uplink','downlink'):
    old='"user>>>" + user.Email + ">>>traffic>>>'+direction+'"'
    if code.count(old)!=2:
        raise RuntimeError('Unrecognized Xray dispatcher. Review both counter paths before upgrading.')
    code=code.replace(old,'smileStatName(sessionInbound.Tag, user.Email, "'+direction+'")')
code=code.replace('import (','import (\n\t"encoding/base64"',1)
code+="""
func smileStatName(tag, email, direction string) string {
    enc := base64.RawURLEncoding
    return "smile>>>" + enc.EncodeToString([]byte(tag)) + ">>>" + enc.EncodeToString([]byte(email)) + ">>>" + direction
}
"""
replacement=out/'tagged.go'
replacement.write_text(code)
(out/'overlay.json').write_text(json.dumps({'Replace':{str(source):str(replacement)}}))
