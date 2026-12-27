package controller

import (
 "archive/zip"
 "crypto/tls"
 "crypto/x509"
 "database/sql"
 "encoding/pem"
 "errors"
 "fmt"
 "io"
 "net/http"
 "os"
 "path/filepath"
 "sync"
 "time"

 "github.com/gin-gonic/gin"
 "github.com/mhsanaei/3x-ui/v2/config"
 "github.com/mhsanaei/3x-ui/v2/database"
 "github.com/mhsanaei/3x-ui/v2/web/service"
)

var smileBackupLock sync.Mutex
var smileTLSKeys=[]string{"web","sub"}

func smileWriteZip(z *zip.Writer,name string,src io.Reader)error{
 dst,e:=z.Create(name)
 if e!=nil{return e}
 _,e=io.Copy(dst,src)
 return e
}

func smileArchive(dir string)(string,error){
 path:=filepath.Join(dir,"panel.db")
 if e:=database.GetDB().Exec("VACUUM INTO ?",path).Error;e!=nil{return "",e}
 if e:=database.ValidateSQLiteDB(path);e!=nil{return "",e}
 db,e:=sql.Open("sqlite3",path+"?mode=ro")
 if e!=nil{return "",e}
 defer db.Close()
 name:=filepath.Join(dir,"Smile_Panel.zip")
 out,e:=os.OpenFile(name,os.O_CREATE|os.O_EXCL|os.O_WRONLY,0600)
 if e!=nil{return "",e}
 defer out.Close()
 z:=zip.NewWriter(out)
 f,e:=os.Open(path)
 if e!=nil{return "",e}
 defer f.Close()
 if e=smileWriteZip(z,"panel.db",f);e!=nil{return "",e}
 for _,prefix:=range smileTLSKeys{
  var cert,key string
  for k,v:=range map[string]*string{"CertFile":&cert,"KeyFile":&key}{
   e=db.QueryRow("SELECT value FROM settings WHERE key=?",prefix+k).Scan(v)
   if e!=nil && !errors.Is(e,sql.ErrNoRows){return "",e}
  }
  if cert=="" && key==""{continue}
  for _,p:=range []string{cert,key}{
   info,err:=os.Stat(p)
   if err!=nil || !info.Mode().IsRegular() || info.Size()>512<<10{return "",errors.New("missing or invalid TLS file")}
  }
  pair,err:=tls.LoadX509KeyPair(cert,key)
  if err!=nil{return "",err}
  writer,err:=z.Create(prefix+".crt")
  if err!=nil{return "",err}
  for _,der:=range pair.Certificate{
   if err=pem.Encode(writer,&pem.Block{Type:"CERTIFICATE",Bytes:der});err!=nil{return "",err}
  }
  private,err:=x509.MarshalPKCS8PrivateKey(pair.PrivateKey)
  if err!=nil{return "",err}
  writer,err=z.Create(prefix+".key")
  if err!=nil{return "",err}
  if err=pem.Encode(writer,&pem.Block{Type:"PRIVATE KEY",Bytes:private});err!=nil{return "",err}
 }
 if e=z.Close();e!=nil{return "",e}
 return name,out.Sync()
}

func smileBackup(c *gin.Context){
 if !smileBackupLock.TryLock(){c.AbortWithStatus(409);return}
 defer smileBackupLock.Unlock()
 dir,e:=os.MkdirTemp(filepath.Dir(config.GetDBPath()),".smile-export-")
 if e!=nil{c.AbortWithStatus(500);return}
 defer os.RemoveAll(dir)
 name,e:=smileArchive(dir)
 if e!=nil{c.String(500,"Backup failed. Check disk and TLS paths. No files replaced.");return}
 c.FileAttachment(name,"Smile_Panel-"+time.Now().Format("20060102-150405")+".zip")
}

func smileExtract(z *zip.Reader,dir string)error{
 sizes:=map[string]int64{"panel.db":1<<30,"web.crt":1<<20,"web.key":1<<20,"sub.crt":1<<20,"sub.key":1<<20}
 seen:=map[string]bool{}
 for _,entry:=range z.File{
  limit,ok:=sizes[entry.Name]
  if !ok || seen[entry.Name] || entry.UncompressedSize64>uint64(limit){return errors.New("invalid archive entry")}
  seen[entry.Name]=true
  src,e:=entry.Open()
  if e!=nil{return e}
  dst,e:=os.OpenFile(filepath.Join(dir,entry.Name),os.O_CREATE|os.O_EXCL|os.O_WRONLY,0600)
  if e!=nil{src.Close();return e}
  n,e:=io.Copy(dst,io.LimitReader(src,limit+1))
  src.Close()
  closeErr:=dst.Close()
  if e!=nil || closeErr!=nil || n>limit || n==0{return errors.New("archive read failed")}
 }
 if !seen["panel.db"]{return errors.New("missing panel.db")}
 path:=filepath.Join(dir,"panel.db")
 if e:=database.ValidateSQLiteDB(path);e!=nil{return e}
 db,e:=sql.Open("sqlite3",path+"?_journal_mode=DELETE")
 if e!=nil{return e}
 defer db.Close()
 db.SetMaxOpenConns(1)
 if _,e=db.Exec("PRAGMA trusted_schema=OFF");e!=nil{return e}
 for _,t:=range []string{"users","inbounds","settings","accounts","account_inbounds","client_traffics"}{
  var n int
  if e=db.QueryRow("SELECT count(*) FROM "+t).Scan(&n);e!=nil || t=="users" && n==0{return errors.New("incompatible schema")}
 }
 for _,prefix:=range smileTLSKeys{
  cert,key:=prefix+".crt",prefix+".key"
  if !seen[cert] && !seen[key]{
   var n int
   if e=db.QueryRow("SELECT count(*) FROM settings WHERE key IN (?,?) AND value<>''",prefix+"CertFile",prefix+"KeyFile").Scan(&n);e!=nil || n!=0{return errors.New("missing TLS pair")}
   continue
  }
  if _,e=tls.LoadX509KeyPair(filepath.Join(dir,cert),filepath.Join(dir,key));e!=nil{return e}
  for k,v:=range map[string]string{"CertFile":cert,"KeyFile":key}{
   res,err:=db.Exec("UPDATE settings SET value=? WHERE key=?",filepath.Join(dir,v),prefix+k)
   if err!=nil{return err}
   if n,err:=res.RowsAffected();err!=nil || n!=1{return errors.New("invalid TLS settings")}
  }
 }
 return db.Close()
}

func smileRestore(c *gin.Context){
 if !smileBackupLock.TryLock(){c.AbortWithStatus(409);return}
 defer smileBackupLock.Unlock()
 c.Request.Body=http.MaxBytesReader(c.Writer,c.Request.Body,1100<<20)
 src,h,e:=c.Request.FormFile("archive")
 if e!=nil{c.AbortWithStatus(400);return}
 defer src.Close()
 if c.PostForm("confirm")!="RESTORE"{c.AbortWithStatus(400);return}

 base:=filepath.Dir(config.GetDBPath())
 stage,e:=os.MkdirTemp(base,".smile-restored-")
 if e!=nil{c.AbortWithStatus(500);return}
 keep:=false
 defer func(){if !keep{os.RemoveAll(stage)}}()
 if filepath.Ext(h.Filename)==".db" {
  path:=filepath.Join(stage,"panel.db")
  out,err:=os.OpenFile(path,os.O_CREATE|os.O_EXCL|os.O_WRONLY,0600)
  if err!=nil{c.AbortWithStatus(500);return}
  n,err:=io.Copy(out,io.LimitReader(src,(1<<30)+1))
  if out.Close()!=nil || err!=nil || n>1<<30 || database.ValidateSQLiteDB(path)!=nil {jsonObj(c,nil,errors.New("SQLite نامعتبر"));return}
  db,err:=sql.Open("sqlite3",path+"?mode=ro")
  if err!=nil{c.AbortWithStatus(400);return}
  defer db.Close()
  for _,table:=range []string{"users","inbounds","settings","accounts","account_inbounds","client_traffics"}{
   var count int
   if db.QueryRow("SELECT count(*) FROM "+table).Scan(&count)!=nil || table=="users" && count==0 {jsonObj(c,nil,errors.New("دیتابیس ناسازگار"));return}
  }
  db.Close()
 } else if z,err:=zip.NewReader(src,h.Size);err!=nil || smileExtract(z,stage)!=nil{jsonObj(c,nil,errors.New("بسته، دیتابیس یا گواهی معتبر نیست"));return}
 safe,e:=os.MkdirTemp(base,".smile-before-")
 if e!=nil{c.AbortWithStatus(500);return}
 backup,e:=smileArchive(safe)
 if e!=nil{os.RemoveAll(safe);jsonObj(c,nil,errors.New("تهیه نسخهٔ قبلی ممکن نشد"));return}
 os.Remove(filepath.Join(safe,"panel.db"))
 f,e:=os.Open(filepath.Join(stage,"panel.db"))
 if e!=nil{c.AbortWithStatus(500);return}
 defer f.Close()
 var svc service.ServerService
 keep=true
 e=svc.ImportDB(f)
 if e!=nil{jsonObj(c,nil,fmt.Errorf("restore failed, previous backup: %s",backup));return}
 os.Remove(filepath.Join(stage,"panel.db"))
 jsonObj(c,backup,nil)
}
