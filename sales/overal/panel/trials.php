<?php
require __DIR__.'/includ/ui.php';
require_once __DIR__.'/../settings/trials.php';
$plans=sxTrialPlans(q(SX_TRIAL_SQL));
handle_post(function($a)use($plans){
    if($a!=='save')return;
    $read=function($name,$max=3650){
        $v=post_int($name);
        if($v<1||$v>$max)throw new RuntimeException('تعداد و زمان باید مثبت و در محدوده مجاز باشند.');
        return $v;
    };
    $cfg=['limit'=>$read('limit',100),'days'=>$read('days'),'rules'=>[]];
    foreach($plans as $k=>$rows){
        $plan=post_int('plan_'.$k);
        if(!$plan)continue;
        $gb=round((float)post_str('gb_'.$k,12),3);
        if(!isset($rows[$plan])||$gb<0.001||$gb>1000)throw new RuntimeException('پلن یا حجم نامعتبر است.');
        $cfg['rules'][$k]=compact('plan','gb')+['hours'=>$read('hours_'.$k,8760),'limit'=>$read('limit_'.$k,100),'days'=>$read('days_'.$k)];
    }
    q(SX_TRIAL_DDL);
    setting_set('sx_trials',json_encode($cfg,JSON_THROW_ON_ERROR));
    flash('ok','سهمیه‌های تست ذخیره شد.');
});
$cfg=json_decode(setting_get('sx_trials','{}'),true);
page_head('تست رایگان');
function sxNumber($key,$label,$value,$max,$step=1){
    echo '<label>'.h($label).'<input type="number" dir="ltr" required min="'.$step.'" max="'.$max.'" step="'.$step.'" name="'.h($key).'" value="'.h($value).'"></label>';
}
?>
<main class="wrap"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<section class="card"><h3>سقف مشترک همه پروتکل‌ها برای هر کاربر</h3>
<?php sxNumber('limit','تعداد دفعات',$cfg['limit']??1,100);sxNumber('days','در چند روز گذشته',$cfg['days']??30,3650); ?>
<p>برای سهمیه مستقل، سقف مشترک را بالاتر ببرید. هر تست تک‌کاربره است و اینباند و آدرس ساب را از پلن انتخابی می‌گیرد. حجم و اعتبار جداست. فقط پلن‌های فعال پولی از یک خانواده پروتکل قابل انتخاب‌اند. ذخیره این صفحه جایگزین تست‌های قدیمی می‌شود.</p></section>
<?php if(!$plans): ?><p>ابتدا در بخش پلن‌ها یک پلن اشتراکی فعال متصل به پنل بسازید.</p><?php endif ?>
<?php foreach($plans as $k=>$rows): $r=$cfg['rules'][$k]??[]; ?>
<section class="card"><h3><?= h(SX_PROTOCOLS[$k][0]) ?></h3>
<label>پلن مرجع<select name="plan_<?= h($k) ?>"><option value="0">غیرفعال</option>
<?php foreach($rows as $p): ?><option value="<?= (int)$p['id'] ?>" <?= ($r['plan']??0)==$p['id']?'selected':'' ?>><?= h($p['location'].' · '.$p['title']) ?></option><?php endforeach ?></select></label>
<?php sxNumber('gb_'.$k,'حجم به گیگابایت',$r['gb']??0.5,1000,0.001);sxNumber('hours_'.$k,'اعتبار به ساعت',$r['hours']??24,8760);sxNumber('limit_'.$k,'تعداد دفعات',$r['limit']??1,100);sxNumber('days_'.$k,'در چند روز گذشته',$r['days']??30,3650); ?>
</section><?php endforeach ?><button class="btn primary">ذخیره تنظیمات تست</button></form></main>
<?php page_foot(); ?>
