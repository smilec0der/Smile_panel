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
$stmt=$db->prepare('SELECT url,sid,plan_id,order_key FROM smile_sales WHERE ready=1 AND sub_id=?');
$stmt->bind_param('s',$m[2]);
$stmt->execute();
$sale=$stmt->get_result()->fetch_assoc();
if(!$sale)sxStop(404);
$dest=$sale['url'];
$public=sx_public_sub_base(OVERAL_TENANT_ID).$m[2];
$config=$m[3]??'';
$stats=($_GET['stats']??'')==='1';
$details=!$stats&&!$config&&($_GET['details']??'')==='1';
$query=$stats?'?stats=1':(($details||($_GET['html']??'')==='1')?'?html=1':'');
function sxOriginOK($url,$id,$public){
    return str_starts_with($url,'https://') && str_ends_with($url,'/'.$id) &&
        filter_var($url,FILTER_VALIDATE_URL) && !preg_match('/[@?#\s]/',$url) &&
        !(strcasecmp(parse_url($url,PHP_URL_HOST),parse_url($public,PHP_URL_HOST))===0 &&
          (parse_url($url,PHP_URL_PORT)?:443)===(parse_url($public,PHP_URL_PORT)?:443) &&
          preg_match('~/(?:s|t/[0-9]+/s)/[a-f0-9]{32}$~D',parse_url($url,PHP_URL_PATH)));
}
// Only an administrator-configured source for this same trial server and
// inbound may be used. Never accept a destination from the HTTP request.
function sxTrialSources($db,$sale,$id){
    if((int)$sale['plan_id']!==0)return [];
    $q=$db->prepare("SELECT t.proto,s.value FROM sx_trials t JOIN setting s ON s.type='sx_trials'
        WHERE t.url=? AND SHA2(t.uuid,256)=? LIMIT 1");
    $q->bind_param('ss',$sale['url'],$sale['order_key']);
    $q->execute();
    $t=$q->get_result()->fetch_assoc();
    if(!$t)return [];
    $rule=json_decode($t['value'],true)['rules'][$t['proto']]??null;
    if(!$rule||(int)$rule['sid']!==(int)$sale['sid'])return [];
    $sources=[rtrim($rule['base'],'/').'/'.$id];
    $q=$db->prepare("SELECT DISTINCT TRIM(TRAILING '/' FROM smile_base) AS base FROM server_plans
        WHERE server_id=? AND active=1 AND price>0 AND smile_base LIKE 'https://%'
        AND (inbound_id=? OR FIND_IN_SET(?,smile_ids)) LIMIT 2");
    $iid=(int)$rule['iid'];
    $q->bind_param('iii',$sale['sid'],$iid,$iid);
    $q->execute();
    $bases=$q->get_result()->fetch_all(MYSQLI_ASSOC);
    if(count($bases)===1)$sources[]=$bases[0]['base'].'/'.$id;
    return $sources;
}
function sxRequest($dest,$config,$query,$details){
$ch=curl_init($dest.$config.$query);
$headers=[];$body='';
curl_setopt_array($ch,[CURLOPT_PROXY=>'',CURLOPT_PROTOCOLS=>CURLPROTO_HTTPS,CURLOPT_FOLLOWLOCATION=>false,
    CURLOPT_ENCODING=>'',CURLOPT_TIMEOUT=>16,CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_USERAGENT=>$details?'SmileXray Mini App':substr($_SERVER['HTTP_USER_AGENT']??'Smile',0,512),
    CURLOPT_HTTPHEADER=>[$details?'Accept: text/html':'Accept: '.substr($_SERVER['HTTP_ACCEPT']??'*/*',0,512)],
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
$ok=curl_exec($ch);
$status=curl_getinfo($ch,CURLINFO_RESPONSE_CODE);
if(!$ok||$status!==200){
    error_log('Smile subscription origin: curl='.curl_errno($ch).' http='.$status);
    return [$ok?$status:502,[],''];
}
return [200,$headers,$body];
}
$status=404;
$sources=[$dest];
try{
    $trial=sxTrialSources($db,$sale,$m[2]);
    if($trial)$sources=array_unique($trial);
}catch(mysqli_sql_exception $e){error_log('Smile trial lookup: '.$e->getCode());}
foreach($sources as $origin){
    if(!sxOriginOK($origin,$m[2],$public))continue;
    [$status,$headers,$body]=sxRequest($origin,$config,$query,$details);
    if($status===200){$dest=$origin;break;}
    if(in_array($status,[401,403,410,429],true))break;
}
if($status!==200){
    header('Content-Type: text/plain; charset=utf-8');
    http_response_code(in_array($status,[400,401,403,404,410,429],true)?$status:502);
    exit('دریافت اشتراک از پنل مبدأ انجام نشد. آدرس و گواهی ساب را با پشتیبانی بررسی کنید.');
}
if($details){
    header('Content-Type: application/json; charset=utf-8');
    if(!str_starts_with(strtolower($headers['content-type']??''),'text/html')||!$body)sxStop(502);
    $doc=new DOMDocument();
    if(!@$doc->loadHTML('<?xml encoding="UTF-8">'.$body,LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING))sxStop(502);
    $x=new DOMXPath($doc);
    $groups=[];
    foreach($x->query('//main/article') as $article){
        $fields=[];
        $name=trim($x->evaluate('string(.//h3[1])',$article));
        foreach($x->query('.//div[@class="cred"]',$article) as $card){
            $input=$x->query('.//input|.//textarea',$card)->item(0);
            if(!$input)continue;
            $value=$input->tagName==='input'?$input->getAttribute('value'):$input->textContent;
            if($value==='')continue;
            $label=$input->tagName==='input'?trim($card->firstChild->textContent):strtoupper(parse_url($value,PHP_URL_SCHEME)?:'Config');
            $fields[]=['label'=>$label,'value'=>$value,'secret'=>$input->getAttribute('type')==='password'];
        }
        foreach($x->query('.//a[@class="file"]',$article) as $a){
            if(preg_match('~(/configs/[a-zA-Z0-9_-]{1,128})$~D',$a->getAttribute('href'),$file))
                $fields[]=['label'=>$a->getAttribute('download'),'url'=>$public.$file[1]];
        }
        if($fields)$groups[]=['name'=>$name?:'دانلود کانفیگ','fields'=>$fields];
    }
    $usage=[];
    foreach($x->query('//main/article/aside/div/b') as $v)$usage[]=trim($v->textContent);
    $expire=$x->evaluate('string(//*[@id="expiry"]/@data-exp)');
    echo json_encode(['groups'=>$groups,'remaining'=>trim($x->evaluate('string(//main/article/section/div/strong)')),
        'total'=>trim($x->evaluate('string(//main/article/section/div/small/bdi)')),'usage'=>$usage,
        'expire'=>$expire===''?null:(int)$expire,'now'=>time()],JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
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
