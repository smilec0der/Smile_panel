package sub

import (
 "encoding/json"
 "fmt"
 "net"
 "strings"

 "github.com/mhsanaei/3x-ui/v2/database/model"
)

type smileLogin struct { Name, Kind, Server, Username, Password, Secret string }
type smileView struct {
 Logins []smileLogin
 V2 []string
 AWG []string
}

func (v *smileView) collect(ib *model.Inbound, username, email, password, host, link string) {
 switch string(ib.Protocol) {
 case "vmess","vless","trojan","shadowsocks","hysteria","hysteria2","tuic","anytls","naive":
  for _, item := range strings.Split(link,"\n") {
   if strings.Contains(item,"://") { v.V2 = append(v.V2,item) }
  }
 case "awg":
  if link!="" { v.AWG = append(v.AWG,link) }
 case "l2tp","openconnect","openvpn","sstp","pptp","ikev2":
  if username=="" { username=email }
  if l:=strings.TrimSpace(ib.Listen); l!="" && l!="0.0.0.0" && l!="::" && l!="[::]" && !strings.HasPrefix(l,"@") {host=l}
  var opt struct { IPSec bool `json:"ipsecEnable"`; PSK string `json:"ipsecPsk"`; Mode string `json:"authMode"` }
  _=json.Unmarshal([]byte(ib.Settings),&opt)
  k:=string(ib.Protocol)
  card:=smileLogin{Name:protocolLabel(ib.Protocol),Kind:k,Server:host,Username:username,Password:password}
  if k=="openconnect" || k=="sstp" {
   card.Server="https://"+net.JoinHostPort(strings.Trim(host,"[]"),fmt.Sprint(ib.Port))
   if k=="openconnect" { card.Name="Cisco AnyConnect" }
  }
  if k=="l2tp" && opt.IPSec || k=="ikev2" && opt.Mode=="psk" {card.Secret=opt.PSK}
  v.Logins=append(v.Logins,card)
 }
}
