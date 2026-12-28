<?php
$requested=parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if(str_starts_with($requested,'/s/')){
    $_GET['_t']='1';
    $requested='/t/1'.$requested;
}
require __DIR__.'/../baseInfo.php';
header('Cache-Control: private, no-store');
header('Referrer-Policy: no-referrer');
header('X-Content-Type-Options: nosniff');
header('Vary: Accept, User-Agent');
function sxStop($code){http_response_code($code);exit;}
$path=$requested;
if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD'],true)||
   !preg_match('~/t/([0-9]+)/s/([0-9a-f]{32})(/configs/[A-Za-z0-9_-]{1,128})?$~D',$path,$m)||
   (int)$m[1]!==OVERAL_TENANT_ID)sxStop(404);
$db=new mysqli(overal_conf('db_host'),$dbUserName,$dbPassword,$dbName);
$stmt=$db->prepare('SELECT url FROM smile_sales WHERE ready=1 AND sub_id=?');
$stmt->bind_param('s',$m[2]);
$stmt->execute();
$dest=$stmt->get_result()->fetch_assoc()['url']??'';
$public=sx_public_sub_base(OVERAL_TENANT_ID).$m[2];
if(!$dest||!str_starts_with($dest,'https://')||!str_ends_with($dest,'/'.$m[2])||$dest===$public||
    !filter_var($dest,FILTER_VALIDATE_URL)||preg_match('/[@?#\s]/',$dest))sxStop(404);
$config=$m[3]??'';
$stats=($_GET['stats']??'')==='1';
$query=$stats?'?stats=1':(($_GET['html']??'')==='1'?'?html=1':'');
$ch=curl_init($dest.$config.$query);
$headers=[];$body='';
curl_setopt_array($ch,[CURLOPT_PROXY=>'',CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,
    CURLOPT_TIMEOUT=>25,CURLOPT_CONNECTTIMEOUT=>8,CURLOPT_USERAGENT=>substr($_SERVER['HTTP_USER_AGENT']??'Smile',0,512),
    CURLOPT_HTTPHEADER=>['Accept: '.substr($_SERVER['HTTP_ACCEPT']??'*/*',0,512)],
    CURLOPT_HEADERFUNCTION=>function($ch,$line)use(&$headers){
        if(str_contains($line,':')){
            [$k,$v]=explode(':',$line,2);
            $headers[strtolower(trim($k))]=trim($v);
        }
        return strlen($line);
    },
    CURLOPT_WRITEFUNCTION=>function($ch,$data)use(&$body){
        if(strlen($body)+strlen($data)>16777216)return 0;
        $body.=$data;
        return strlen($data);
    }]);
if(!curl_exec($ch))sxStop(502);
$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
if($status!==200)sxStop(in_array($status,[400,403,404,410,429])?$status:502);
foreach(['subscription-userinfo','profile-title','profile-update-interval','support-url'] as $name)
    if(isset($headers[$name]))header($name.': '.$headers[$name]);
header('profile-web-page-url: '.$public);
if($config){
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: '.($headers['content-disposition']??'attachment'));
}elseif($stats){
    header('Access-Control-Allow-Origin: null');
    header('Content-Type: application/json');
}elseif(str_starts_with(strtolower($headers['content-type']??''),'text/html')){
    header("Content-Security-Policy: sandbox allow-scripts allow-downloads allow-popups; default-src 'none'; script-src 'unsafe-inline'; style-src 'unsafe-inline'; img-src data:; font-src data:; connect-src https://".parse_url($public,PHP_URL_HOST).':'.(parse_url($public,PHP_URL_PORT)?:443)."; base-uri 'none'; frame-ancestors 'none'");
    header('Content-Type: text/html; charset=utf-8');
    $body=str_replace($dest,$public,$body);
}else header('Content-Type: text/plain; charset=utf-8');
echo $body;
