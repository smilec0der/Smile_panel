package controller

import (
 "archive/zip"
 "bytes"
 "encoding/json"
 "strings"
 "testing"

 "github.com/mhsanaei/3x-ui/v2/database/model"
)

func TestSmileNodeURL(t *testing.T) {
 for _,raw:=range []string{"http://example.org","https://u:p@example.org/","https://example.org/?q=a","https://example.org/#x","file:///etc/hosts"} {
  if _,e:=smileURL(raw);e==nil{t.Fatalf("accepted %q",raw)}
 }
 got,e:=smileURL("https://example.org:8443/path/")
 if e!=nil || got!="https://example.org:8443/path"{t.Fatal(got,e)}
}
func TestSmileSecretHidden(t *testing.T){
 raw,e:=json.Marshal(model.SmilePeer{Name:"West",Secret:"never-export-me"})
 if e!=nil || strings.Contains(string(raw),"never-export-me"){t.Fatal("secret in node response")}
}
func TestSmileArchiveRejectsInvalidInput(t *testing.T){
 for _,names:=range [][]string{{"../config"},{"panel.db","panel.db"},{"outside"},{"panel.db"}}{
  var buf bytes.Buffer
  z:=zip.NewWriter(&buf)
  for _,n:=range names{
   w,e:=z.Create(n)
   if e!=nil{t.Fatal(e)}
   if _,e=w.Write([]byte("not SQLite"));e!=nil{t.Fatal(e)}
  }
  if e:=z.Close();e!=nil{t.Fatal(e)}
  r,e:=zip.NewReader(bytes.NewReader(buf.Bytes()),int64(buf.Len()))
  if e!=nil{t.Fatal(e)}
  if smileExtract(r,t.TempDir())==nil{t.Fatal("invalid archive accepted")}
 }
}

func TestSmileManagePath(t *testing.T) {
 for _,path:=range []string{"/inbounds/list","/inbounds/update/42","/inbounds/4/delClient/abc","/defaults"}{
  if !smileManagePath(path){t.Fatal(path)}
 }
 for _,path:=range []string{"/server/getDb","/inbounds/../server","/inbounds/%2e%2e/backup","/inbounds//list","/inbounds/list?x=1"}{
  if smileManagePath(path){t.Fatal(path)}
 }
}
