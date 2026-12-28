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
  if strings.Contains(html,"v2-mark") || strings.Contains(html,"OpenVPN Connect")!=tc.ov || strings.Contains(html,"download.wireguard.com")!=tc.wg || !strings.Contains(html,"60 B") {
   t.Fatalf("unexpected page for %+v",tc)
  }
 }
}

func TestSmileMixedSubscription(t *testing.T) {
 tpl, err := template.New("").Funcs(template.FuncMap{"i18n":func(s string, a ...string) string{return s}}).ParseFS(webpkg.EmbeddedHTML(),"html/settings/panel/subscription/subpage.html")
 if err!=nil { t.Fatal(err) }
 var buf bytes.Buffer
 err=tpl.ExecuteTemplate(&buf,"pulse.html",map[string]any{
  "v2":[]string{"vless://test@example.org:443?security=tls&x=1"},
  "logins":[]smileLogin{{Kind:"l2tp",Name:"L2TP",Username:"test",Password:"<sample>",Secret:"sample-psk"}},
  "hasAWG":true, "configs":[]SubConfigLink{{Protocol:"awg",Label:"AmneziaWG",Filename:"test.conf",Url:"https://example.org/test.conf"}},
 })
 if err!=nil {t.Fatal(err)}
 html:=buf.String()
 for _,want:=range []string{`class="v2-panel"`,`class="v2-mark"`,"کپی کانفیگ","V2Box","Streisand","NPV Tunnel","vless://","sample-psk","AmneziaWG","SmileXray","SmileC0der"} {
  if !strings.Contains(html,want){t.Errorf("missing %s",want)}
 }
 if strings.Contains(html,"<sample>") || strings.Contains(html,"Cisco AnyConnect") {t.Fatal("unescaped or unrelated credential")}
}
