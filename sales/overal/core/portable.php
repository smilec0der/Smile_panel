<?php
// Owner-only migration. Only local schema definitions are used, never uploaded SQL.
function sxNeed($ok,$msg='فایل ناقص، رمز نادرست یا ساختار ناسازگار است.'){
    if(!$ok)throw new RuntimeException($msg);
}
function sxCatalog(){
    $tables=[];
    foreach(q("SHOW FULL TABLES WHERE Table_type='BASE TABLE'") as $item){
        $name=reset($item);
        sxNeed(preg_match('/^[a-zA-Z0-9_]{1,48}$/D',$name),'نام جدول غیرمنتظره است.');
        if(str_starts_with($name,'_sxm_'))continue;
        $tables[$name]=array_column(q("SHOW COLUMNS FROM `$name`"),'Field');
    }
    ksort($tables);
    sxNeed(!array_diff(['users','setting','orders_list','server_config','server_info','server_categories','server_plans','smile_sales'],$tables?array_keys($tables):[]));
    return $tables;
}
function sxPacket($fp,&$state,$value,$last=false){
    $data=json_encode($value,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
    $box=sodium_crypto_secretstream_xchacha20poly1305_push($state,$data,'',$last?3:0);
    $n=strlen($box);
    sxNeed($n<=33554432&&fwrite($fp,pack('N',$n).$box)===$n+4,'خطای ذخیره فایل یا رکورد بسیار بزرگ.');
}
function sxReadPacket($fp,&$state){
    $size=fread($fp,4);sxNeed(strlen($size)===4);
    $n=unpack('N',$size)[1];sxNeed($n>=17&&$n<=33554432);
    $box=fread($fp,$n);sxNeed(strlen($box)===$n);
    $msg=sodium_crypto_secretstream_xchacha20poly1305_pull($state,$box);
    sxNeed($msg!==false);
    $row=json_decode($msg[0],true,12,JSON_THROW_ON_ERROR);
    sxNeed(is_array($row)&&$msg[1]===($row[0]==='end'?3:0));
    return $row;
}
function sxKey($pass,$salt){
    sxNeed(strlen($salt)===16);
    return sodium_crypto_pwhash(32,$pass,$salt,2,33554432,SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
}
function sxPaths(){
    $dir=tenant_data_dir(OVERAL_TENANT_ID);
    $paths=[];
    foreach(['app','mini','welcome','emoji'] as $folder){
        sxNeed(!is_link("$dir/$folder"));
        if(!is_dir("$dir/$folder"))continue;
        $files=scandir("$dir/$folder");sxNeed($files!==false,'خطا در خواندن رسانه‌ها');
        foreach($files as $item)if($item!=='.'&&$item!=='..'&&is_file("$dir/$folder/$item"))$paths[]=$folder.'/'.$item;
    }
    foreach(['logo.png','buttons-level.json','qr_bg.jpg','gateways.json','temp.txt'] as $n)if(is_file("$dir/$n"))$paths[]=$n;
    foreach(glob("$dir/texts-*.json")?:[] as $p)$paths[]=basename($p);
    return $paths;
}
function sxAsset($path){
    return preg_match('~^(?:(?:mini|app|welcome|emoji)/[a-zA-Z0-9_][a-zA-Z0-9_.-]*|logo\.png|buttons-level\.json|qr_bg\.jpg|gateways\.json|temp\.txt|texts-[a-zA-Z0-9_-]+\.json)$~D',$path);
}
function sxWriteStore($fp,$pass,$tables,$tenant){
    global $conn;
    $salt=random_bytes(16);
    [$state,$head]=sodium_crypto_secretstream_xchacha20poly1305_init_push(sxKey($pass,$salt));
    sxNeed(fwrite($fp,'SXM1'.$salt.$head)===44);
    $channel=overal_conf('data_dir').'/restored-channel';
    if(!is_file($channel))$channel='/etc/smile-shop/channel';
    sxPacket($fp,$state,['store',(string)$tenant['bot_id'],$tables,is_file($channel)?trim(file_get_contents($channel)):'off',sxTransport(),$tenant['panel_lang']??'fa',$tenant['panel_theme']??'']);
    $counts=[];
    sxNeed($conn->query('LOCK TABLES '.implode(',',array_map(fn($t)=>"`$t` READ",array_keys($tables)))),'قفل خواندن دیتابیس ممکن نشد.');
    try{
        $counters=[];
        foreach(q("SHOW TABLE STATUS") as $entry)if(isset($tables[$entry['Name']])&&$entry['Auto_increment']!==null)$counters[$entry['Name']]=(string)$entry['Auto_increment'];
        sxPacket($fp,$state,['counters',$counters]);
        foreach($tables as $t=>$fields){
            $counts[$t]=0;
            $result=$conn->query("SELECT * FROM `$t`",MYSQLI_USE_RESULT);sxNeed($result);
            try{
                while($row=$result->fetch_row()){
                    sxPacket($fp,$state,['row',$t,array_map(fn($x)=>$x===null?null:base64_encode((string)$x),$row)]);
                    $counts[$t]++;
                }
            }finally{$result->free();}
            sxNeed((int)qv("SELECT COUNT(*) FROM `$t`")===$counts[$t]);
        }
    }finally{$conn->query('UNLOCK TABLES');}
    foreach(sxPaths() as $path){
        $file=tenant_data_dir(OVERAL_TENANT_ID).'/'.$path;
        sxNeed(sxAsset($path)&&!is_link($file)&&is_readable($file));
        $in=fopen($file,'rb');sxNeed($in);
        sxPacket($fp,$state,['file',$path,filesize($file)]);
        while(!feof($in)){
            $data=fread($in,262144);sxNeed($data!==false);
            if($data!=='')sxPacket($fp,$state,['data',base64_encode($data)]);
        }
        fclose($in);
    }
    sxPacket($fp,$state,['end',$counts],true);
    sxNeed(fflush($fp));
}

function sxReadStore($fp,$pass,$tables,$tenant){
    global $conn;
    sxNeed(fread($fp,4)==='SXM1');
    $key=sxKey($pass,fread($fp,16));
    $state=sodium_crypto_secretstream_xchacha20poly1305_init_pull(fread($fp,24),$key);
    $meta=sxReadPacket($fp,$state);
    sxNeed($meta[0]==='store'&&$meta[1]===(string)$tenant['bot_id'],'این نسخه متعلق به ربات دیگری است.');
    sxNeed($meta[2]===$tables,'ساختار دیتابیس‌ها متفاوت است. ابتدا هر دو فروشگاه را به نسخه یکسان ارتقا دهید.');
    sxNeed(preg_match('/^(off|@[a-zA-Z0-9_]{5,32})$/D',$meta[3]));
    $transport=['mode'=>sxTransport()['mode'],'proxy'=>sxParseProxy($meta[4]['proxy']??'')];
    $dir=tenant_data_dir(OVERAL_TENANT_ID);
    $prefix='_sxm_'.bin2hex(random_bytes(4));
    $pending=[];$saved=[];$tmp=[];$counts=[];$rename=[];$done=false;
    $out=null;
    try{
        sxNeed($conn->query("SET SESSION sql_mode='STRICT_ALL_TABLES,NO_AUTO_VALUE_ON_ZERO'"));
        foreach($tables as $t=>$fields){
            $shadow=$prefix.'n'.$t;$old=$prefix.'o'.$t;
            q("CREATE TABLE `$shadow` LIKE `$t`");
            $tmp[$shadow]=$old;
            $counts[$t]=0;
            $rename[]="`$t` TO `$old`, `$shadow` TO `$t`";
        }
        $sequence=sxReadPacket($fp,$state);sxNeed($sequence[0]==='counters');
        foreach($sequence[1] as $t=>$next){
            sxNeed(isset($tables[$t])&&ctype_digit($next));
            q("ALTER TABLE `{$prefix}n$t` AUTO_INCREMENT=$next");
        }
        $last='';$remaining=0;
        while(true){
            $packet=sxReadPacket($fp,$state);
            $kind=$packet[0];
            if($kind==='data'){
                $data=base64_decode($packet[1],true);sxNeed($data!==false&&$out&&strlen($data)<=$remaining);
                sxNeed(fwrite($out,$data)===strlen($data));$remaining-=strlen($data);continue;
            }
            sxNeed($remaining===0);
            if($out){sxNeed(fclose($out));$out=null;}
            if($kind==='end'){
                sxNeed($packet[1]===$counts&&fread($fp,1)==='');break;
            }
            if($kind==='file'){
                $path=$packet[1];$remaining=$packet[2];
                sxNeed(sxAsset($path)&&is_int($remaining)&&$remaining>=0);
                $dest="$dir/$path";$parent=dirname($dest);
                sxNeed(!is_link($parent)&&!is_link($dest)&&!isset($pending[$dest]));
                if(!is_dir($parent))sxNeed(mkdir($parent,0750));
                sxNeed(is_writable($parent),'دسترسی نوشتن در پوشه رسانه برقرار نیست.');
                $pending[$dest]=tempnam($parent,'sx-');$out=fopen($pending[$dest],'wb');sxNeed($out);continue;
            }
            sxNeed($kind==='row'&&isset($tables[$packet[1]]));
            $t=$packet[1];$cols=$tables[$t];$n=count($cols);
            sxNeed($n===count($packet[2]));
            if($last!==$t){
                $stmt=$conn->prepare("INSERT INTO `{$prefix}n$t` VALUES (".implode(',',array_fill(0,$n,'?')).')');
                sxNeed($stmt);$last=$t;
            }
            $row=array_map(fn($v)=>$v===null?null:base64_decode($v,true),$packet[2]);
            sxNeed(!in_array(false,$row,true));
            $stmt->bind_param(str_repeat('s',$n),...$row);
            sxNeed($stmt->execute()&&$stmt->affected_rows===1,'ثبت داده در جدول '.$t.' ناموفق بود.');
            $counts[$t]++;
        }
        unset($stmt);
        foreach($counts as $t=>$n)sxNeed((int)qv("SELECT COUNT(*) FROM `{$prefix}n$t`")===$n);
        sxNeed(!qv("SELECT COUNT(*) FROM `{$prefix}nsx_gifts` WHERE state IN ('queued','issuing','sending')"),'ابتدا صف هدیه مبدأ را تکمیل کنید.');
        foreach(sxPaths() as $p)if(!isset($pending["$dir/$p"]))$pending["$dir/$p"]=null;
        foreach(['restored-channel'=>$meta[3],'telegram-transport.json'=>json_encode($transport,JSON_THROW_ON_ERROR)] as $path=>$value){
            $dest=overal_conf('data_dir').'/'.$path;
            $pending[$dest]=tempnam(dirname($dest),'sx-');sxNeed(file_put_contents($pending[$dest],$value)!==false);
        }
        foreach($pending as $dest=>$src){
            sxNeed(!is_link($dest));
            $prev=null;
            if(file_exists($dest)){
                $prev=$dest.'.'.$prefix;
                sxNeed(is_file($dest)&&!file_exists($prev)&&rename($dest,$prev));
            }
            $saved[$dest]=$prev;
            if($src!==null)sxNeed(rename($src,$dest));
        }
        q('RENAME TABLE '.implode(', ',$rename));
        $done=true;
        return $counts;
    }finally{
        if(is_resource($out))fclose($out);
        foreach($saved as $dest=>$prev){
            if(!$done){
                if(is_file($dest))unlink($dest);
                if($prev)rename($prev,$dest);
            }elseif($prev)unlink($prev);
        }
        foreach($pending as $src)if($src&&is_file($src))unlink($src);
        foreach($tmp as $shadow=>$old){
            $drop=$done?$old:$shadow;
            $conn->query("DROP TABLE IF EXISTS `$drop`");
        }
    }
}
function sxMigrate($action){
    sxNeed(!panel_admin_uid()&&OVERAL_TENANT_ID==1,'فقط مالک ربات');
    $pass=(string)($_POST['migrationKey']??'');
    sxNeed(mb_strlen($pass)>=12&&function_exists('sodium_crypto_secretstream_xchacha20poly1305_init_push'),'رمز فایل باید حداقل ۱۲ نویسه باشد و Sodium فعال باشد.');
    set_time_limit(600);
    sxNeed(qv("SELECT GET_LOCK('sxGiftBatch',3)")==1,'عملیات دیگری در حال اجرا است.');
    try{
        require_once __DIR__.'/../settings/trials.php';
        global $connection,$conn;
        $connection=$conn;
        foreach(['ov_tools','ov_features','ov_app','ov_aireceipt','ov_invoice'] as $module)require_once __DIR__."/../settings/$module.php";
        ov_schema();app_schema();ov_air_schema();pp_schema();
        q(SX_TRIAL_DDL);q(SX_GIFT_DDL);
        $tables=sxCatalog();$tenant=tenant_get(OVERAL_TENANT_ID);
        $rollback=tenant_data_dir(OVERAL_TENANT_ID).'/.previous.sxm';
        if($action==='sxRestore'){
            $file=$_FILES['migration']??[];
            sxNeed(!empty($_POST['replaceStore'])&&isset($file['error'])&&!$file['error']&&is_uploaded_file($file['tmp_name']),'فایل انتقال و تأیید جایگزینی لازم است.');
            sxNeed(!qv("SELECT COUNT(*) FROM sx_gifts WHERE state IN ('queued','issuing','sending')"),'ابتدا صف هدیه مقصد را تکمیل کنید.');
            $source=fopen($file['tmp_name'],'rb');
            sxNeed(fread($source,4)==='SXM1');
            $key=sxKey($pass,fread($source,16));
            $state=sodium_crypto_secretstream_xchacha20poly1305_init_pull(fread($source,24),$key);
            $header=sxReadPacket($source,$state);rewind($source);
            sxNeed($header[0]==='store'&&$header[1]===(string)$tenant['bot_id']&&$header[2]===$tables,'شناسه ربات یا ساختار جدول‌ها یکسان نیست.');
            $tmp=tempnam(dirname($rollback),'snapshot-');
            try{
                $before=fopen($tmp,'wb');sxWriteStore($before,$pass,$tables,$tenant);fclose($before);
                $counts=sxReadStore($source,$pass,$tables,$tenant);
                sxNeed(rename($tmp,$rollback),'انتقال انجام شد ولی ذخیره نسخه قبلی خطا داشت.');
            }finally{if(is_file($tmp))unlink($tmp);}
            overal_q('UPDATE tenants SET panel_lang=?,panel_theme=? WHERE id=?','ssi',$header[5],$header[6],OVERAL_TENANT_ID);
            flash('ok','انتقال انجام شد. کاربران '.$counts['users'].'، سرورها '.$counts['server_info'].'، پلن‌ها '.$counts['server_plans'].'، سفارش‌ها '.$counts['orders_list']);
            return;
        }
        if($action==='sxBefore'){
            sxNeed(is_file($rollback)&&!is_link($rollback));$fp=fopen($rollback,'rb');
        }else{
            sxNeed(!qv("SELECT COUNT(*) FROM sx_gifts WHERE state IN ('queued','issuing','sending')"),'تا پایان صف هدایا صبر کنید.');
            $fp=tmpfile();sxWriteStore($fp,$pass,$tables,$tenant);rewind($fp);
        }
        header('Content-Type: application/octet-stream');header('Cache-Control: no-store');
        header('Content-Disposition: attachment; filename="SmileXray-'.$action.'-'.date('Ymd-His').'.sxm"');
        header('Content-Length: '.fstat($fp)['size']);
        fpassthru($fp);exit;
    }finally{qv("SELECT RELEASE_LOCK('sxGiftBatch')");}
}
