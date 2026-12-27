package controller

import (
 "io"
 "net/http"
 "net/url"
 "strconv"
 "strings"
 "time"

 "github.com/gin-gonic/gin"
 "github.com/mhsanaei/3x-ui/v2/database"
 "github.com/mhsanaei/3x-ui/v2/database/model"
 "github.com/mhsanaei/3x-ui/v2/web/session"
)

// The delegated principal is scoped to the node inbound router, never a login cookie.
func smilePrincipal(c *gin.Context) { smileAuthorize(c,false) }
func smileAuthorize(c *gin.Context, panel bool) {
 raw,ok:=strings.CutPrefix(c.GetHeader("Authorization"),"Bearer ")
 var p model.SmilePeer
 var u model.User
 db:=database.GetDB()
 if !ok || len(raw)!=64 || db.Where("incoming = ? AND secret = ?",true,smileDigest(raw)).First(&p).Error!=nil ||
 (panel && !p.PanelAccess) || !p.Manage || p.IssuerID<=0 || db.First(&u,p.IssuerID).Error!=nil || !u.Enable || !u.IsSuperAdmin {
  c.AbortWithStatus(403);return
 }
 c.Header("Cache-Control","no-store")
 session.UseNodePrincipal(c,&u)
 c.Next()
}

func smilePeer(c *gin.Context)(model.SmilePeer,bool){
 var peer model.SmilePeer
 id,e:=strconv.ParseUint(c.Param("peer"),10,32)
 if e!=nil || id==0 || database.GetDB().Where("id = ? AND incoming = ?",id,false).First(&peer).Error!=nil || !peer.Manage{
  c.AbortWithStatus(403);return peer,false
 }
 return peer,true
}

func smileManagePath(path string)bool{
 if path!="/defaults" && !strings.HasPrefix(path,"/inbounds/"){return false}
 if strings.ContainsAny(path,"\\%?#\x00"){return false}
 for _,part:=range strings.Split(strings.TrimPrefix(path,"/"),"/"){
  if part==""||part=="."||part==".."{return false}
 }
 return true
}

func smileForward(c *gin.Context){
 p,ok:=smilePeer(c)
 if !ok{return}
 path:=c.Param("path")
 addr,e:=smileURL(p.Address)
 if e!=nil || !smileManagePath(path){c.AbortWithStatus(400);return}
 target,_:=url.Parse(addr)
 target.Path+="/panel/smile/v1/manage"+path
 target.RawPath=""
 target.RawQuery=c.Request.URL.Query().Encode()
 req,e:=http.NewRequestWithContext(c.Request.Context(),c.Request.Method,target.String(),http.MaxBytesReader(c.Writer,c.Request.Body,32<<20))
 if e!=nil{c.AbortWithStatus(400);return}
 req.Header.Set("Authorization","Bearer "+p.Secret)
 req.Header.Set("X-Requested-With","XMLHttpRequest")
 req.Header.Set("Content-Type",c.GetHeader("Content-Type"))
 req.Header.Set("Accept","application/json")
 client:=http.Client{Timeout:90*time.Second,CheckRedirect:func(*http.Request,[]*http.Request)error{return http.ErrUseLastResponse}}
 res,e:=client.Do(req)
 if e!=nil{c.AbortWithStatus(502);return}
 defer res.Body.Close()
 if res.StatusCode!=200{status:=res.StatusCode;if status<400{status=502};c.AbortWithStatus(status);return}
 c.Header("X-Content-Type-Options","nosniff")
 c.Header("Content-Security-Policy","default-src 'none'; sandbox")
 if strings.HasPrefix(res.Header.Get("Content-Type"),"application/json"){
  c.Header("Content-Type","application/json; charset=utf-8")
 }else{
  c.Header("Content-Type","application/octet-stream")
  c.Header("Content-Disposition","attachment; filename=node-config.ovpn")
 }
 _,_=io.Copy(c.Writer,res.Body)
}
