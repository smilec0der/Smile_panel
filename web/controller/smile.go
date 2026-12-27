package controller

import (
 "context"
 "crypto/rand"
 "crypto/sha256"
 "encoding/hex"
 "encoding/json"
 "errors"
 "fmt"
 "io"
 "net/http"
 "net/url"
 "os"
 "strconv"
 "strings"
 "time"

 "github.com/gin-gonic/gin"
 "github.com/mhsanaei/3x-ui/v2/web/session"
 "github.com/mhsanaei/3x-ui/v2/database"
 "github.com/mhsanaei/3x-ui/v2/database/model"
 "github.com/mhsanaei/3x-ui/v2/web/service"
)

type smileRow struct {
 ID int `json:"id"`
 Name string `json:"name"`
 Protocol string `json:"protocol"`
 Port int `json:"port"`
 Enabled bool `json:"enabled"`
 Clients int `json:"clients"`
 Up int64 `json:"up"`
 Down int64 `json:"down"`
 Total int64 `json:"total"`
}
type smileReport struct {
 Manage bool `json:"manage"`
 Version int `json:"version"`
 Rows []smileRow `json:"rows"`
}
func smileLocal() (smileReport,error) {
 var svc service.InboundService
 list,err:=svc.GetAllInbounds()
 report:=smileReport{Version:1,Rows:make([]smileRow,0,len(list))}
 if err!=nil{return report,err}
 for _,i:=range list{
  report.Rows=append(report.Rows,smileRow{ID:i.Id,Name:i.Remark,Port:i.Port,Protocol:string(i.Protocol),Enabled:i.Enable,Clients:len(i.ClientStats),Up:i.Up,Down:i.Down,Total:i.Total})
 }
 return report,nil
}

func smileURL(raw string)(string,error){
 u,e:=url.Parse(strings.TrimSpace(raw))
 if e!=nil || u.Scheme!="https" || u.Hostname()=="" || u.User!=nil || u.RawQuery!="" || u.ForceQuery || u.Fragment!="" || len(raw)>1024 {
  return "",errors.New("آدرس HTTPS پنل با مسیر پایه را وارد کنید")
 }
 return strings.TrimRight(u.String(),"/"),nil
}
func smileRemote(ctx context.Context,p model.SmilePeer)(smileReport,error){
 var result smileReport
 addr,e:=smileURL(p.Address)
 if e!=nil{return result,e}
 req,e:=http.NewRequestWithContext(ctx,"GET",addr+"/panel/smile/v1/inbounds",nil)
 if e!=nil{return result,errors.New("آدرس نامعتبر")}
 req.Header.Set("Authorization","Bearer "+p.Secret)
 req.Header.Set("Accept","application/json")
 client:=http.Client{Timeout:9*time.Second,CheckRedirect:func(*http.Request,[]*http.Request)error{return http.ErrUseLastResponse}}
 res,e:=client.Do(req)
 if e!=nil{return result,errors.New("اتصال یا بررسی گواهی ناموفق بود")}
 defer res.Body.Close()
 if res.StatusCode!=200{return result,fmt.Errorf("HTTP %d · مسیر و توکن را بررسی کنید",res.StatusCode)}
 body,e:=io.ReadAll(io.LimitReader(res.Body,64<<20))
 if e!=nil || json.Unmarshal(body,&result)!=nil || result.Version!=1 || result.Rows==nil{return smileReport{},errors.New("پاسخ نود معتبر نیست")}
 return result,nil
}
func smileDigest(token string)string{return fmt.Sprintf("%x",sha256.Sum256([]byte(token)))}
func smilePeerAPI(c *gin.Context){
 c.Header("Cache-Control","no-store")
 token,ok:=strings.CutPrefix(c.GetHeader("Authorization"),"Bearer ")
 if !ok || len(token)!=64 {c.AbortWithStatus(404);return}
 var grant model.SmilePeer
 if database.GetDB().Model(&model.SmilePeer{}).Where("incoming = ? AND secret = ?",true,smileDigest(token)).First(&grant).Error!=nil {c.AbortWithStatus(404);return}
 if grant.IssuerID>0 {
  var u model.User
  if database.GetDB().First(&u,grant.IssuerID).Error!=nil || !u.Enable || !u.IsSuperAdmin {c.AbortWithStatus(404);return}
 }
 report,e:=smileLocal()
 if e!=nil{c.AbortWithStatus(503);return}
 report.Manage=grant.Manage
 c.JSON(200,report)
}

func smileRoutes(g,api *gin.RouterGroup){
 g.GET("/panel/smile/v1/inbounds",smilePeerAPI)
 admin:=api.Group("/smile",requireSuperAdmin(),func(c *gin.Context){
  c.Header("Cache-Control","private, no-store")
  if c.Request.Method=="POST" && c.GetHeader("X-Smile-Action")!="1" {c.AbortWithStatus(403);return}
  c.Next()
 })
 remote:=g.Group("/panel/smile/v1/manage",smilePrincipal)
 NewInboundController(remote.Group("/inbounds"))
 remote.POST("/defaults",(&SettingController{}).getDefaultSettings)
 admin.GET("/manage/:peer/*path",smileForward)
 admin.POST("/manage/:peer/*path",smileForward)
 admin.GET("/shop",func(c *gin.Context){
  var cfg struct{Host string;Port int}
  data,e:=os.ReadFile("/etc/overal/shop.json")
  if e!=nil || json.Unmarshal(data,&cfg)!=nil || cfg.Host=="" || cfg.Port<1 || cfg.Port>65535 || strings.Trim(cfg.Host,"abcdefghijklmnopqrstuvwxyz0123456789-.")!="" {
   jsonObj(c,"",nil);return
  }
  jsonObj(c,fmt.Sprintf("https://%s:%d/overal-bot/panel/",cfg.Host,cfg.Port),nil)
 })
 admin.GET("/peers",func(c *gin.Context){
  var list []model.SmilePeer
  e:=database.GetDB().Order("id").Find(&list).Error
  jsonObj(c,list,e)
 })
 admin.POST("/save",func(c *gin.Context){
  name:=strings.TrimSpace(c.PostForm("name"))
  if name=="" || len(name)>160{jsonObj(c,nil,errors.New("نام معتبر وارد کنید"));return}
  p:=model.SmilePeer{Name:name,Incoming:c.PostForm("mode")=="issue"}
  issued:=""
  if p.Incoming{
   p.PanelAccess=c.PostForm("scope")=="panel"
   p.Manage=p.PanelAccess || c.PostForm("scope")=="manage"
   p.IssuerID=session.GetLoginUser(c).Id
   var b [32]byte
   if _,err:=rand.Read(b[:]);err!=nil{jsonObj(c,nil,err);return}
   issued=hex.EncodeToString(b[:])
   p.Secret=smileDigest(issued)
  }else{
   var e error
   p.Address,e=smileURL(c.PostForm("address"))
   if e!=nil{jsonObj(c,nil,e);return}
   p.Secret=strings.TrimSpace(c.PostForm("token"))
   if raw:=c.PostForm("id");raw!="" && raw!="0" {
    id,err:=strconv.ParseUint(raw,10,32)
    var old model.SmilePeer
    if err!=nil || id==0 || database.GetDB().Where("id=? AND incoming=?",id,false).First(&old).Error!=nil {c.AbortWithStatus(404);return}
    p.ID=old.ID
    if p.Secret=="" && old.Address==p.Address {p.Secret=old.Secret}
   }
   if _,err:=hex.DecodeString(p.Secret);err!=nil || len(p.Secret)!=64{jsonObj(c,nil,errors.New("توکن نامعتبر"));return}
   r,e:=smileRemote(c.Request.Context(),p);if e!=nil{jsonObj(c,nil,e);return};p.Manage=r.Manage
   if c.PostForm("mode")=="test"{jsonObj(c,len(r.Rows),nil);return}
   if p.ID>0 {
    result:=database.GetDB().Model(&p).Where("incoming=?",false).Select("Name","Secret","Address","Manage").Updates(&p)
    if result.Error!=nil || result.RowsAffected!=1{jsonObj(c,nil,errors.New("ویرایش انجام نشد"));return}
    jsonObj(c,nil,nil);return
   }
  }
  if database.GetDB().Create(&p).Error!=nil{jsonObj(c,nil,errors.New("ذخیره نشد. تکراری بودن توکن را بررسی کنید"));return}
  jsonObj(c,issued,nil)
 })
 admin.POST("/remove",func(c *gin.Context){
  id,e:=strconv.ParseUint(c.PostForm("id"),10,32)
  if e!=nil || id==0{c.AbortWithStatus(400);return}
  jsonObj(c,nil,database.GetDB().Delete(&model.SmilePeer{},id).Error)
 })
 admin.GET("/inventory/:id",func(c *gin.Context){
  id,e:=strconv.ParseUint(c.Param("id"),10,32)
  if e!=nil{c.AbortWithStatus(400);return}
  start:=time.Now()
  var r smileReport
  if id==0 { r,e=smileLocal() } else {
   var peer model.SmilePeer
   if database.GetDB().Where("id = ? AND incoming = ?",id,false).First(&peer).Error!=nil{c.AbortWithStatus(404);return}
   r,e=smileRemote(c.Request.Context(),peer)
  }
  jsonObj(c,gin.H{"manage":id==0 || r.Manage,"rows":r.Rows,"ms":time.Since(start).Milliseconds()},e)
 })
 admin.GET("/backup",smileBackup)
 admin.POST("/restore",smileRestore)
}
