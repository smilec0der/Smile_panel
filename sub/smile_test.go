package sub

import (
 "bytes"
 "html/template"
 "strings"
 "testing"

 webpkg "github.com/mhsanaei/3x-ui/v2/web"
)

func TestSmileProtocolVisibility(t *testing.T) {
 tpl, err := template.New("").Funcs(template.FuncMap{"i18n":func(s string, a ...string) string{return s}}).ParseFS(webpkg.EmbeddedHTML(),"html/settings/panel/subscription/subpage.html")
 if err != nil { t.Fatal(err) }
 for _, tc := range []struct{wg, ov bool}{{true,false},{false,true},{false,false},{true,true}} {
  var buf bytes.Buffer
  err = tpl.ExecuteTemplate(&buf,"pulse.html",map[string]any{
   "hasWG":tc.wg, "hasOV":tc.ov, "totalByte":100,"used":"40 B","remained":"60 B",
   "downloadByte":30,"uploadByte":10,"lastOnline":0,"serverNow":100,
  })
  if err != nil {t.Fatal(err)}
  html:=buf.String()
  if strings.Contains(html,"OpenVPN Connect")!=tc.ov || strings.Contains(html,"download.wireguard.com")!=tc.wg || !strings.Contains(html,"60 B") {
   t.Fatalf("unexpected page for %+v",tc)
  }
 }
}
