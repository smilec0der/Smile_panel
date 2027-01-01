<?php
require __DIR__ . '/includ/ui.php';

require_once __DIR__.'/../settings/trials.php';
function sxResetChoices(){
    $cfg=json_decode(setting_get('sx_trials','{}'),true)?:[];
    $labels=[];
    foreach($cfg['rules']??[] as $key=>$rule){
        $types=implode(' + ',array_column(sxProtocols($rule['type']??$key),0));
        $title=trim($rule['title']??'');
        $labels[$key]=($title!==''?$title.' · ':'').($types?:$key).' · '.($rule['gb']??0).' گیگ · '.($rule['hours']??0).' ساعت';
    }
    return $labels;
}
function sxResetRevision($prior,$labels){
    return hash('sha256',$prior.json_encode($labels,JSON_THROW_ON_ERROR));
}
handle_post(function ($a) {
    global $botToken;
    if ($a === 'reset_tests') {
        global $conn;
        q(SX_TRIAL_DDL);
        $lock='sx-reset-tests:'.OVERAL_TENANT_ID;
        if((int)qv('SELECT GET_LOCK(?,2)','s',$lock)!==1)throw new RuntimeException('ریست در حال انجام است.');
        try{
            $prior=setting_get('sx_trial_reset','');
            $labels=sxResetChoices();
            if(!hash_equals(sxResetRevision($prior,$labels),post_str('revision',64)))throw new RuntimeException('پلن‌ها یا سهمیه‌ها تغییر کرده‌اند. صفحه را تازه کنید.');
            $chosen=$_POST['plans']??[];
            if(!is_array($chosen)||!$chosen)throw new RuntimeException('حداقل یک پلن انتخاب کنید.');
            foreach($chosen as $k)if(!is_string($k)||!isset($labels[$k]))throw new RuntimeException('پلن نامعتبر است.');
            $selected=array_intersect_key($labels,array_flip($chosen));
            $template=is_string($_POST['notice']??null)?trim($_POST['notice']):'';
            $text=str_replace('{plans}',implode("\n",array_values($selected)),$template);
            if($text===''||mb_strlen($text)>4000)throw new RuntimeException('متن نهایی پیام باید بین ۱ تا ۴۰۰۰ حرف باشد.');
            if(!$conn->begin_transaction())throw new RuntimeException('شروع عملیات ممکن نشد.');
            // Timestamps have second precision. Remember exactly which claims already
            // existed in the reset second so a new claim immediately consumes quota.
            $at=time();
            $reset=$prior===''?[]:json_decode($prior,true,32,JSON_THROW_ON_ERROR);
            $reset['plans']=array_intersect_key($reset['plans']??[],$labels);
            $ids=[];
            foreach(q('SELECT uuid,proto FROM sx_trials WHERE created=?','i',$at) as $row)$ids[$row['proto']][]=$row['uuid'];
            foreach($selected as $k=>$label)$reset['plans'][$k]=['at'=>$at,'ids'=>$ids[$k]??[]];
            $reset['revision']=bin2hex(random_bytes(8));
            $marker=json_encode($reset,JSON_THROW_ON_ERROR);
            setting_set('sx_trial_reset',$marker);
            if(setting_get('sx_trial_reset')!==$marker)throw new RuntimeException('ذخیرهٔ زمان ریست انجام نشد.');
            if(count($selected)===count($labels))q('UPDATE users SET freetrial=NULL WHERE freetrial IS NOT NULL');
            $payload=json_encode(['html'=>htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),'trial_reset'=>true],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
            if(q("INSERT INTO send_list (type,text,state) VALUES ('webhtml',?,1)",'s',$payload)!==1||!$conn->commit())
                throw new RuntimeException('ثبت ریست و پیام همگانی انجام نشد.');
        }catch(Throwable $e){$conn->rollback();throw $e;}
        finally{qv('SELECT RELEASE_LOCK(?)','s',$lock);}
        flash('ok','سهمیهٔ تست '.fa_num(count($selected)).' پلن برای همه ریست شد. اطلاع‌رسانی در صف «پیام همگانی» است.');
        return;
    }
    $id = post_int('id');
    $u = q1("SELECT * FROM users WHERE id=?", 'i', $id);
    if (!$u) throw new RuntimeException('کاربر پیدا نشد.');
    if ($a === 'ban' || $a === 'unban') {
        q("UPDATE users SET step=? WHERE id=?", 'si', $a === 'ban' ? 'banned' : 'none', $id);
        flash('ok', $a === 'ban' ? 'کاربر مسدود شد.' : 'کاربر از مسدودی خارج شد.');
    } elseif ($a === 'wallet') {
        $amount = post_int('amount');
        $mode = $_POST['mode'] ?? 'add';
        $new = $mode === 'set' ? $amount : ($mode === 'sub' ? (int)$u['wallet'] - $amount : (int)$u['wallet'] + $amount);
        if ($new < 0) throw new RuntimeException('موجودی نمی‌تواند منفی شود.');
        q("UPDATE users SET wallet=? WHERE id=?", 'ii', $new, $id);
        if (!empty($_POST['notify'])) {
            tg($botToken, 'sendMessage', ['chat_id' => $u['userid'], 'text' => "💰 موجودی کیف پول شما به " . number_format($new) . " تومان تغییر کرد."]);
        }
        flash('ok', 'موجودی کیف پول به ' . money($new) . ' تومان تغییر کرد.');
    } elseif ($a === 'message') {
        $text = post_str('text', 3500);
        if ($text === '') throw new RuntimeException('متن پیام خالی است.');
        $r = tg($botToken, 'sendMessage', ['chat_id' => $u['userid'], 'text' => $text]);
        flash(!empty($r['ok']) ? 'ok' : 'error', !empty($r['ok']) ? 'پیام ارسال شد.' : 'ارسال نشد: ' . ($r['description'] ?? ''));
    }
}, http_build_query(['s' => $_GET['s'] ?? '', 'p' => $_GET['p'] ?? 1]));

$search = trim($_GET['s'] ?? '');
[$lim, $off, $page, $per] = pg_args(50);
$where = '1';
$args = [];
$types = '';
if ($search !== '') {
    $where = "(u.name LIKE ? OR u.username LIKE ? OR u.userid LIKE ? OR u.phone LIKE ?)";
    $like = '%' . $search . '%';
    $args = [$like, $like, $like, $like];
    $types = 'ssss';
}
$total = (int)qv("SELECT COUNT(*) FROM users u WHERE $where", $types, ...$args);
$rows = q("SELECT u.*, (SELECT COUNT(*) FROM orders_list o WHERE o.userid=u.userid) cnt FROM users u WHERE $where ORDER BY u.id DESC LIMIT $lim OFFSET $off", $types, ...$args);
$banned = (int)qv("SELECT COUNT(*) FROM users WHERE step='banned'");
$agents = (int)qv("SELECT COUNT(*) FROM users WHERE is_agent=1");
$wallets = (int)qv("SELECT COALESCE(SUM(wallet),0) FROM users");

page_head('کاربران');
?>
<main class="wrap">
<section class="stats">
  <?= stat_card('کل کاربران', fa_num((int)qv("SELECT COUNT(*) FROM users")), 'users') ?>
  <?= stat_card('نماینده‌ها', fa_num($agents), 'check', 'ok') ?>
  <?= stat_card('مجموع کیف پول‌ها', money($wallets), 'coin') ?>
  <?= stat_card('مسدود', fa_num($banned), 'users', $banned ? 'off' : '') ?>
</section>

<form class="toolbar-row" method="get">
  <input class="search" type="search" name="s" value="<?= h($search) ?>" placeholder="جستجو: نام، یوزرنیم، آیدی عددی، موبایل…">
  <button class="btn primary">جستجو</button>
  <span class="push"></span>
</form>
<div class="toolbar-row">
  <button type="button" class="btn ghost sm" onclick="document.getElementById('trialReset').showModal()"><?= svg(ICONS['refresh'], 15) ?> ریست اکانت‌های تست</button>
  <a class="btn ghost sm" href="broadcast.php"><?= svg(ICONS['megaphone'], 15) ?> پیام همگانی</a>
  <a class="btn ghost sm" href="user.php"><?= svg(ICONS['search'], 15) ?> جزئیات کاربر</a>
</div>

<?php if ($rows): ?>
<section class="card table-card">
  <?= pager_bar($total, $per, $page, ['s' => $search]) ?>
  <table class="table">
    <thead><tr><th>کاربر</th><th>یوزرنیم</th><th>موبایل</th><th>کیف پول</th><th>خریدها</th><th>عضویت</th><th>وضعیت</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $u): $isBan = $u['step'] === 'banned'; ?>
      <tr>
        <td><a class="who" href="user.php?id=<?= h($u['userid']) ?>"><span class="avatar"><?= h(mb_substr($u['name'] ?: '?', 0, 1)) ?></span><div><b><?= h($u['name']) ?></b><div class="muted small mono"><?= h($u['userid']) ?></div></div></a></td>
        <td class="mono"><?= $u['username'] && $u['username'] !== 'ندارد' ? '@' . h($u['username']) : '—' ?></td>
        <td class="mono"><?= h($u['phone'] ?: '—') ?></td>
        <td><b><?= money($u['wallet']) ?></b></td>
        <td><?= fa_num($u['cnt']) ?></td>
        <td class="muted small"><?= jd($u['date']) ?></td>
        <td>
          <span class="pill-badge <?= $isBan ? 'off' : 'on' ?>"><?= $isBan ? 'مسدود' : 'فعال' ?></span>
          <?php if ($u['is_agent']): ?><span class="pill-badge warn">نماینده</span><?php endif; ?>
        </td>
        <td><div class="iacts">
          <a class="ibtn acc" href="user.php?id=<?= h($u['userid']) ?>" title="جزئیات کامل"><?= svg(ICONS['eye'], 17) ?></a>
          <button class="ibtn" type="button" title="کیف پول" onclick='editRow("dlgWallet",<?= json_encode(['id' => $u['id'], 'amount' => '', 'who' => $u['name']], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS) ?>);document.getElementById("wName").textContent=<?= json_encode($u['name'] . ' — موجودی ' . number_format($u['wallet']), JSON_UNESCAPED_UNICODE | JSON_HEX_APOS) ?>'><?= svg(ICONS['wallet'], 17) ?></button>
          <button class="ibtn" type="button" title="ارسال پیام" onclick='editRow("dlgMsg",<?= json_encode(['id' => $u['id']]) ?>)'><?= svg(ICONS['send'], 17) ?></button>
          <?= $isBan ? icon_btn('unban', $u['id'], 'check', 'رفع مسدودی', 'ok') : icon_btn('ban', $u['id'], 'shield', 'مسدود کردن', 'danger', 'این کاربر مسدود شود؟') ?>
        </div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>

<?php else: ?>
  <?= empty_state($search !== '' ? 'کاربری با این مشخصات پیدا نشد.' : 'هنوز کاربری ربات را استارت نکرده.') ?>
<?php endif; ?>
</main>

<dialog class="sheet mini" id="dlgWallet">
  <form method="post" class="mini-body">
    <?= csrf_field() ?><input type="hidden" name="action" value="wallet"><input type="hidden" name="id">
    <h3>تغییر کیف پول</h3>
    <p class="muted small" id="wName"></p>
    <label>نوع تغییر<select name="mode"><option value="add">افزایش</option><option value="sub">کاهش</option><option value="set">تنظیم مقدار جدید</option></select></label>
    <label>مبلغ (تومان)<input name="amount" required inputmode="numeric" dir="ltr" oninput="fmtMoney(this)"></label>
    <label class="check"><input type="checkbox" name="notify" value="1" checked> به کاربر اطلاع داده شود</label>
    <div class="btn-row"><button class="btn primary">ذخیره</button><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">انصراف</button></div>
  </form>
</dialog>

<dialog class="sheet mini" id="dlgMsg">
  <form method="post" class="mini-body">
    <?= csrf_field() ?><input type="hidden" name="action" value="message"><input type="hidden" name="id">
    <h3>ارسال پیام به کاربر</h3>
    <textarea name="text" rows="5" required placeholder="متن پیام…"></textarea>
    <div class="btn-row"><button class="btn primary">ارسال</button><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">انصراف</button></div>
  </form>
</dialog>
<?php $trialChoices=sxResetChoices(); ?>
<dialog class="sheet mini" id="trialReset" style="width:min(540px,94vw);max-height:90dvh;overflow:auto">
  <form method="post" class="mini-body" data-confirm="سهمیهٔ پلن‌های انتخابی برای همه ریست و پیام همگانی ارسال شود؟">
    <?= csrf_field() ?><input type="hidden" name="action" value="reset_tests">
    <input type="hidden" name="revision" value="<?= sxResetRevision(setting_get('sx_trial_reset',''),$trialChoices) ?>">
    <h3>ریست اکانت‌های تست</h3>
    <?php if(!$trialChoices): ?>
      <p>هنوز پلن تستی تعریف نشده است.</p><a href="trials.php" class="btn primary">تنظیم پلن تست</a>
    <?php else: ?>
      <p>فقط سهمیهٔ پلن‌های انتخابی برای همه تازه می‌شود. سرویس‌های فعال باقی می‌مانند.</p>
      <label class="check"><input type="checkbox" id="resetAll"> انتخاب همهٔ پلن‌ها</label>
      <div style="display:grid;gap:10px;max-height:28vh;overflow:auto;padding:10px 0">
      <?php foreach($trialChoices as $k=>$label): ?>
        <label class="check"><input type="checkbox" name="plans[]" value="<?= h($k) ?>" data-label="<?= h($label) ?>"><span><?= h($label) ?></span></label>
      <?php endforeach ?>
      </div>
      <label>متن پیام همگانی<textarea name="notice" rows="5" required maxlength="4000">🎁 تست رایگان دوباره در دسترس شماست!

{plans}

برای دریافت اشتراک، در مینی‌اپ SmileXray وارد بخش «تست رایگان» شوید.</textarea></label>
      <small>جای <bdi>{plans}</bdi> نام و مشخصات پلن‌های انتخابی قرار می‌گیرد. می‌توانید این عبارت را حذف کنید.</small>
      <details><summary>پیش‌نمایش پیام</summary><div id="noticePreview" style="white-space:pre-wrap;overflow-wrap:anywhere;padding:12px"></div></details>
      <div class="btn-row"><button class="btn primary" id="resetSubmit" disabled>ریست و ارسال پیام</button>
    <?php endif ?>
    <button type="button" class="btn ghost" onclick="this.closest('dialog').close()">انصراف</button>
    <?php if($trialChoices): ?></div><?php endif ?>
  </form>
</dialog>
<script>
(()=>{
 const f=document.querySelector('#trialReset form'), all=f.querySelector('#resetAll');
 if(!all)return;
 const choices=[...f.querySelectorAll('[name="plans[]"]')], notice=f.elements.notice;
 function update(){
   const picked=choices.filter(x=>x.checked);
   all.checked=picked.length===choices.length;
   all.indeterminate=picked.length>0&&!all.checked;
   const text=notice.value.trim().split('{plans}').join(picked.map(x=>x.dataset.label).join('\n'));
   f.querySelector('#noticePreview').textContent=text;
   notice.setCustomValidity([...text].length>4000?'متن نهایی بیش از ۴۰۰۰ حرف است.':'');
   f.querySelector('#resetSubmit').disabled=!picked.length||!text;
 }
 all.onchange=()=>{choices.forEach(x=>x.checked=all.checked);update()};
 choices.forEach(x=>x.onchange=update);
 notice.oninput=update;update();
})();
</script>
<?php page_foot();
