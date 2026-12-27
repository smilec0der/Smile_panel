package controller

import (
 "archive/zip"
 "os"
 "os/exec"
 "encoding/pem"
 "fmt"
 "net/http"
 "net/http/httptest"
 "net/url"
 "strconv"
 "strings"
 "testing"

 "github.com/gin-gonic/gin"
 "github.com/mhsanaei/3x-ui/v2/database"
 "github.com/mhsanaei/3x-ui/v2/database/model"
 "github.com/mhsanaei/3x-ui/v2/web/locale"
)

func TestSmileDelegatedInventory(t *testing.T) {
 env:=newBulkMembershipEnv(t)
 db:=database.GetDB()
 in:=seedMembershipInbound(t,env.admin.Id,model.VLESS,26833,"")
 token:=strings.Repeat("a",64)
 grant:=model.SmilePeer{Incoming:true,Name:"test",IssuerID:env.admin.Id,Secret:smileDigest(token)}
 if e:=db.Create(&grant).Error;e!=nil{t.Fatal(e)}
 init:=func(local bool)*gin.Engine{
  r:=gin.New()
  r.Use(func(c *gin.Context){
   if local{c.Set("LOGIN_USER_ROW",env.admin)}
   c.Set("base_path","/")
   c.Set("I18n",func(tp locale.I18nType,key string,args ...string)string{return key})
   c.Next()
  })
  g:=r.Group("/test")
  smileRoutes(g,g.Group("/panel/api"))
  return r
 }
 dest:=httptest.NewTLSServer(init(false))
 defer dest.Close()
 original:=http.DefaultTransport
 http.DefaultTransport=dest.Client().Transport
 defer func(){http.DefaultTransport=original}()
 master:=init(true)
 peer:=model.SmilePeer{Name:"West",Address:dest.URL+"/test",Manage:true,Secret:token}
 if e:=db.Create(&peer).Error;e!=nil{t.Fatal(e)}
 report,e:=smileRemote(t.Context(),peer)
 if e!=nil || report.Manage || len(report.Rows)!=1 {t.Fatal(report,e)}
 call:=func(method,path,data string,status int){
  req:=httptest.NewRequest(method,fmt.Sprintf("/test/panel/api/smile/manage/%d/inbounds/",peer.ID)+path,strings.NewReader(data))
  req.Header.Set("X-Smile-Action","1")
  req.Header.Set("Content-Type","application/x-www-form-urlencoded")
  w:=httptest.NewRecorder()
  master.ServeHTTP(w,req)
  if w.Code!=status || status==200 && !strings.Contains(w.Body.String(),`"success":true`){t.Fatalf("%s: %d %s",path,w.Code,w.Body.String())}
 }
 call("GET","list","",403)
 if e=db.Model(&grant).Update("manage",true).Error;e!=nil{t.Fatal(e)}
 call("GET","list","",200)
 for _,mode:=range []string{"test","connect"} {
  data:=url.Values{"mode":{mode},"id":{strconv.Itoa(int(peer.ID))},"name":{"East"},"address":{peer.Address}}
  req:=httptest.NewRequest("POST","/test/panel/api/smile/save",strings.NewReader(data.Encode()))
  req.Header.Set("X-Smile-Action","1")
  req.Header.Set("Content-Type","application/x-www-form-urlencoded")
  w:=httptest.NewRecorder()
  master.ServeHTTP(w,req)
  if w.Code!=200 || !strings.Contains(w.Body.String(),"\"success\":true"){t.Fatal(w.Code,w.Body.String())}
  var saved model.SmilePeer
  if e=db.First(&saved,peer.ID).Error;e!=nil || (mode=="test")!=(saved.Name=="West") || saved.Secret!=token || !saved.Manage {t.Fatal("node save",mode,e)}
 }
 auth:=gin.New()
 auth.GET("/panel/api/test",(&APIController{}).checkAPIAuth,requireSuperAdmin(),func(c *gin.Context){c.Status(204)})
 verify:=func(key string,status int){
  req:=httptest.NewRequest("GET","/panel/api/test",nil)
  req.Header.Set("Authorization","Bearer "+key)
  w:=httptest.NewRecorder()
  auth.ServeHTTP(w,req)
  if w.Code!=status || w.Header().Get("Set-Cookie")!="" {t.Fatalf("API auth %d want %d",w.Code,status)}
 }
 verify(token,403)
 if e=db.Model(&grant).Update("panel_access",true).Error;e!=nil{t.Fatal(e)}
 verify(token,204)
 verify(token+"x",403)
 if e=db.Model(&grant).Update("panel_access",false).Error;e!=nil{t.Fatal(e)}
 verify(token,403)
 id:=strconv.Itoa(in.Id)
 values:=url.Values{"remark":{"remote"},"port":{"26833"},"protocol":{"vless"},"enable":{"true"},"settings":{in.Settings}}
 values.Set("port","26834")
 values.Set("remark","new-node-inbound")
 values.Set("streamSettings",`{"network":"tcp","security":"none"}`)
 values.Set("sniffing",`{"enabled":false}`)
 call("POST","add",values.Encode(),200)
 var added model.Inbound
 if e=db.Where("port = ?",26834).First(&added).Error;e!=nil{t.Fatal(e)}
 call("POST","del/"+strconv.Itoa(added.Id),"",200)
 values.Set("port","26833")
 values.Set("remark","remote")
 call("POST","update/"+id,values.Encode(),200)
 var got model.Inbound
 if e=db.First(&got,in.Id).Error;e!=nil || got.Remark!="remote"{t.Fatal(e,got.Remark)}
 if os.Getenv("SMILE_PHP_TEST")=="1"{
  extra:=seedMembershipInbound(t,env.admin.Id,model.VMESS,26835,"")
  cert:=t.TempDir()+"/ca.pem"
  if e=os.WriteFile(cert,pem.EncodeToMemory(&pem.Block{Type:"CERTIFICATE",Bytes:dest.Certificate().Raw}),0600);e!=nil{t.Fatal(e)}
  php:=exec.Command("php","-d","curl.cainfo="+cert,"../../sales/tests/remote.php",peer.Address,id,strconv.Itoa(extra.Id))
  if data,err:=php.CombinedOutput();err!=nil{t.Fatalf("shop: %v %s",err,data)}
  var count int64
  if e=db.Model(&model.AccountInbound{}).Count(&count).Error;e!=nil || count!=2{t.Fatal("missing memberships",count,e)}
 }
 path,e:=smileArchive(t.TempDir())
 if e!=nil{t.Fatal(e)}
 z,e:=zip.OpenReader(path)
 if e!=nil{t.Fatal(e)}
 defer z.Close()
 if e=smileExtract(&z.Reader,t.TempDir());e!=nil{t.Fatal(e)}
 call("POST","del/"+id,"",200)
 if e=db.Delete(&grant).Error;e!=nil{t.Fatal(e)}
 call("GET","list","",403)
}
