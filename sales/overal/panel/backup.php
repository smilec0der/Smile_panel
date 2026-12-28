<?php
if (in_array($_POST['action']??'',['sxExport','sxBefore','sxStore'],true) || isset($_GET['download']) || isset($_GET['restore_status'])) $GLOBALS['OV_NO_TRANSLATE'] = true;
require __DIR__ . '/includ/ui.php';
require_once __DIR__ . '/../core/backup.php';
require_once __DIR__ . '/../core/restore_jobs.php';

// progress of a running restore (polled by the page)
if (isset($_GET['restore_status'])) {
    session_write_close();
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    $j = rj_current(OVERAL_TENANT_ID);
    echo json_encode(['ok' => (bool)$j, 'job' => $j ? rj_public($j) : null], JSON_UNESCAPED_UNICODE);
    exit;
}

// download own backup
if (isset($_GET['download'])) {
    if (!hash_equals($_SESSION['pcsrf'] ?? '', $_GET['csrf'] ?? '')) { http_response_code(400); exit('درخواست نامعتبر است.'); }
    $what = in_array($_GET['download'], ['db', 'xui', 'full'], true) ? $_GET['download'] : 'full';
    session_write_close();
    set_time_limit(180);
    try { [$path, $name] = backup_bot_zip(OVERAL_TENANT_ID, $what); }
    catch (Throwable $e) { http_response_code(500); exit('خطا: ' . $e->getMessage()); }
    tenant_log(OVERAL_TENANT_ID, 'backup_download', 'owner ' . $what);
    header('Content-Type: application/zip');
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Content-Length: ' . filesize($path));
    readfile($path); @unlink($path); exit;
}

handle_post(function ($a) {
    if(in_array($a,['sxStore','sxRestore','sxBefore'],true)){
        require_once __DIR__.'/../core/portable.php';
        sxMigrate($a);return;
    }
    if(in_array($a,['sxExport','sxImport'],true)){
        if(panel_admin_uid())throw new RuntimeException('فقط مالک ربات');
        $pass=(string)($_POST['key']??'');
        if(mb_strlen($pass)<10||!function_exists('sodium_crypto_secretbox'))throw new RuntimeException('رمز فایل باید حداقل ۱۰ نویسه باشد و Sodium فعال باشد.');
        $export=$a==='sxExport';
        if(!$export){
            $file=$_FILES['settingsFile']??[];
            if(empty($_POST['confirm'])||!is_uploaded_file($file['tmp_name']??'')||$file['error']||$file['size']>8388608)throw new RuntimeException('فایل یا تأیید نامعتبر است.');
            $raw=file_get_contents($file['tmp_name']);
            if(strlen($raw)<60||substr($raw,0,4)!=='SXB1')throw new RuntimeException('فرمت فایل نامعتبر است.');
        }
        $salt=$export?random_bytes(16):substr($raw,4,16);
        $nonce=$export?random_bytes(24):substr($raw,20,24);
        $key=sodium_crypto_pwhash(32,$pass,$salt,2,33554432,SODIUM_CRYPTO_PWHASH_ALG_ARGON2ID13);
        if($export){
            $rows=q("SELECT type,value FROM setting WHERE type NOT IN ('sx_gifts_enabled') AND value IS NOT NULL");
            $blob='SXB1'.$salt.$nonce.sodium_crypto_secretbox(json_encode($rows,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$nonce,$key);
            if(strlen($blob)>8388608)throw new RuntimeException('حجم بیش از ۸ مگابایت است.');
            header('Content-Type: application/octet-stream');header('Cache-Control: no-store');
            header('Content-Disposition: attachment; filename="SmileXray-settings.sxb"');
            echo $blob;exit;
        }
        $plain=sodium_crypto_secretbox_open(substr($raw,44),$nonce,$key);
        if($plain===false)throw new RuntimeException('رمز نادرست یا فایل آسیب‌دیده است.');
        $rows=json_decode($plain,true,16,JSON_THROW_ON_ERROR);
        require_once __DIR__.'/../settings/trials.php';
        q(SX_TRIAL_DDL);q(SX_GIFT_DDL);
        global $conn;
        $conn->begin_transaction();
        try{
            foreach($rows as $row){
                if(!is_string($row['type'])||!is_string($row['value'])||$row['type']==='sx_gifts_enabled')throw new RuntimeException('دادهٔ نامعتبر');
                setting_set($row['type'],$row['value']);
            }
            $conn->commit();
        }catch(Throwable $e){$conn->rollback();throw $e;}
        flash('ok','تنظیمات بازیابی شد. اتصال سرورها و مشخصات پرداخت را بررسی کنید.');return;
    }
    $id = post_int('id');
    if ($a === 'channel') {
        $ch = post_str('channel', 100);
        if ($ch !== '' && !preg_match('/^(@[A-Za-z0-9_]{4,}|-?\d{5,})$/', $ch)) throw new RuntimeException('آیدی کانال را به‌صورت @channel یا آیدی عددی (مثل -100123…) وارد کنید.');
        if (q1("SELECT id FROM admins LIMIT 1")) q("UPDATE admins SET backupchannel=?", 's', $ch);
        else q("INSERT INTO admins (username, password, backupchannel, lang) VALUES ('', '', ?, 'fa')", 's', $ch);
        flash('ok', 'کانال بکاپ ذخیره شد. ربات باید در کانال ادمین باشد.');
    } elseif ($a === 'save') {
        $f = ['name' => post_str('name', 200), 'ip' => post_str('ip', 200), 'port' => post_int('port', 22) ?: 22,
              'username' => post_str('username', 200), 'password' => post_str('password', 200), 'panel' => post_str('panel', 100) ?: '/etc/x-ui/x-ui.db'];
        if ($f['name'] === '' || $f['ip'] === '' || $f['username'] === '') throw new RuntimeException('نام، آی‌پی و یوزر SSH را وارد کنید.');
        if ($id) {
            if ($f['password'] === '') q("UPDATE servers SET name=?, ip=?, port=?, username=?, panel=? WHERE id=?", 'ssissi', $f['name'], $f['ip'], $f['port'], $f['username'], $f['panel'], $id);
            else q("UPDATE servers SET name=?, ip=?, port=?, username=?, password=?, panel=? WHERE id=?", 'ssisssi', $f['name'], $f['ip'], $f['port'], $f['username'], $f['password'], $f['panel'], $id);
        } else {
            if ($f['password'] === '') throw new RuntimeException('رمز SSH را وارد کنید.');
            q("INSERT INTO servers (ip, port, username, password, name, status, panel) VALUES (?,?,?,?,?,1,?)", 'sissss', $f['ip'], $f['port'], $f['username'], $f['password'], $f['name'], $f['panel']);
        }
        flash('ok', 'سرور بکاپ ذخیره شد.');
    } elseif ($a === 'restore') {
        $f = $_FILES['restore_file'] ?? null;
        if (!$f || $f['error'] === UPLOAD_ERR_NO_FILE) throw new RuntimeException('فایل بکاپ را انتخاب کنید.');
        if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) throw new RuntimeException('حجم فایل بیشتر از حد مجاز سرور (' . ini_get('upload_max_filesize') . ') است.');
        if ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) throw new RuntimeException('بارگذاری فایل ناموفق بود؛ دوباره امتحان کنید.');
        if (!preg_match('/\.(zip|sql|gz)$/i', (string)$f['name'])) throw new RuntimeException('فقط فایل بکاپ (.zip) یا فایل دیتابیس (.sql / .sql.gz) قابل قبول است.');
        $mode = (($_POST['mode'] ?? 'merge') === 'replace') ? 'replace' : 'merge';
        $job = rj_create(OVERAL_TENANT_ID, ['kind' => 'file', 'file' => $f['tmp_name'], 'name' => $f['name']], ['mode' => $mode, 'notify' => false, 'origin' => 'restore']);
        tenant_log(OVERAL_TENANT_ID, 'restore_start', $mode . ' from ' . $job['label']);
        rj_launch($job['id']);
        flash('ok', 'بازیابی شروع شد؛ پیشرفت را در همین صفحه می‌بینید.');
    } elseif ($a === 'toggle') {
        q("UPDATE servers SET status = IF(status=1,0,1) WHERE id=?", 'i', $id);
        flash('ok', 'وضعیت تغییر کرد.');
    } elseif ($a === 'delete') {
        q("DELETE FROM servers WHERE id=?", 'i', $id);
        flash('ok', 'حذف شد.');
    }
});

$channel = (string)qv("SELECT backupchannel FROM admins LIMIT 1");
$rjob = rj_current(OVERAL_TENANT_ID);
$maxUp = ini_get('upload_max_filesize');
$rows = q("SELECT * FROM servers ORDER BY id");
$tk = csrf_token();
page_head('بکاپ');
?>
<main class="wrap">
<?php if(!panel_admin_uid()): ?>
<section class="card"><h2>انتقال کامل ربات به سرور دیگر</h2>
<p>فایل رمزدار SXM شامل تمام جداول ربات، مشتریان، کیف پول، تراکنش‌ها، سرورها، اتصال اینباندها، پلن‌ها، سفارش‌ها، تست‌ها، تنظیمات و رسانه‌هاست. این فایل حاوی اطلاعات محرمانه است.</p>
<p>در مقصد همین نسخه و همان ربات را فعال کنید. در زمان انتقال فروش، پرداخت و پردازش پیام را متوقف کنید. پنل VPN و اینباندهای واقعی آن جداگانه منتقل می‌شوند. دامنه، گواهی، ورود مالک و وبهوک مقصد حفظ می‌شوند.</p>
<form method="post" enctype="multipart/form-data"><?=csrf_field()?>
<label>رمز فایل انتقال (حداقل ۱۲ نویسه)<input name="migrationKey" minlength="12" type="password" autocomplete="new-password" required></label>
<button class="btn primary" name="action" value="sxStore">دانلود بک‌آپ کامل ربات</button>
<?php if(is_file(tenant_data_dir(OVERAL_TENANT_ID).'/.previous.sxm')): ?>
<button class="btn" name="action" value="sxBefore">دانلود نسخه قبل از آخرین انتقال</button><?php endif ?>
<hr><label>انتخاب فایل .sxm (حداکثر <?=h($maxUp)?>)<input name="migration" type="file" accept=".sxm"></label>
<label><input name="replaceStore" type="checkbox"> جایگزینی تمام داده‌های ربات مقصد را تأیید می‌کنم. موجودی‌ها جمع نمی‌شوند.</label>
<button class="btn danger" name="action" value="sxRestore" onclick="return confirm('تمام اطلاعات ربات مقصد با این نسخه جایگزین شود؟')">بازیابی کامل ربات</button>
</form></section>
<section class="card"><h2>انتقال تنظیمات SmileXray</h2>
<p>فقط تنظیمات جدول setting شامل اطلاعات حساس پرداخت و تنظیمات مینی‌اپ منتقل می‌شود. مشتریان، کیف پول، اتصال سرورها، فایل‌ها و صف هدایا تغییر نمی‌کنند. شناسه‌های سرور و اینباند در مقصد را بررسی کنید.</p>
<form method="post" enctype="multipart/form-data"><?=csrf_field()?>
<label>رمز فایل<input type="password" minlength="10" name="key" autocomplete="new-password" required></label>
<button class="btn" name="action" value="sxExport">دانلود تنظیمات رمزگذاری‌شده</button>
<input type="file" name="settingsFile" accept=".sxb"><label><input type="checkbox" name="confirm"> جایگزینی تنظیمات هم‌نام را تأیید می‌کنم</label>
<button class="btn" name="action" value="sxImport">بازیابی تنظیمات</button></form></section>
<?php endif ?>
<section class="card">
  <div class="section-head"><h2>دریافت بکاپ</h2></div>
  <p class="muted small" style="margin-bottom:12px">بکاپ دیتابیس ربات شامل همه کاربران، کیف پول‌ها، سفارش‌ها، پرداخت‌ها، سرورها و پلن‌هاست.</p>
  <div class="btn-row three">
    <a class="btn ghost" href="?download=db&csrf=<?= $tk ?>">🗄 دیتابیس ربات</a>
    <a class="btn ghost" href="?download=xui&csrf=<?= $tk ?>">🧩 پنل‌های x-ui</a>
    <a class="btn primary" href="?download=full&csrf=<?= $tk ?>">📦 بکاپ کامل</a>
  </div>
</section>

<section class="card restore-card">
  <div class="section-head"><h2>♻️ بازیابی بکاپ قدیمی</h2><span class="muted small">حداکثر حجم فایل: <?= h($maxUp) ?></span></div>
  <p class="muted small" style="margin-bottom:12px">اگر از قبل بکاپ ربات خود را دارید (فایل <b dir="ltr">.zip</b> یا <b dir="ltr">.sql</b>)، از همین‌جا کاربران، کیف پول‌ها، سفارش‌ها، پلن‌ها و تنظیمات قدیمی را برگردانید. پیش از هر تغییر، یک نسخه از اطلاعات فعلی در پوشه‌ی داده‌ی ربات ذخیره می‌شود.</p>
  <form method="post" enctype="multipart/form-data" class="restore-form" id="rsForm" onsubmit="return rsConfirm(this)">
    <?= csrf_field() ?><input type="hidden" name="action" value="restore">
    <label class="rs-file"><input type="file" name="restore_file" accept=".zip,.sql,.gz" required><span>📂 انتخاب فایل بکاپ (.zip / .sql / .sql.gz)</span></label>
    <div class="rs-modes">
      <label class="rs-mode"><input type="radio" name="mode" value="merge" checked><span><b>🔗 ادغام امن (پیشنهادی)</b><small>چیزی پاک نمی‌شود؛ فقط اطلاعات جاافتاده اضافه می‌شود و موجودی کیف پول دوبار حساب نمی‌شود.</small></span></label>
      <label class="rs-mode"><input type="radio" name="mode" value="replace"><span><b>🔁 جایگزینی کامل</b><small>دیتابیس ربات دقیقاً مثل بکاپ می‌شود (تنظیمات هم جایگزین می‌شود).</small></span></label>
    </div>
    <button class="btn primary" <?= $rjob && in_array($rjob['state'], ['queued', 'running'], true) ? 'disabled' : '' ?>>🚀 شروع بازیابی</button>
  </form>
  <div class="rs-prog" id="rsProg" <?= $rjob ? '' : 'hidden' ?>>
    <div class="rs-prog-top"><b id="rsStep">…</b><span id="rsPct" dir="ltr">0%</span></div>
    <div class="rs-bar"><i id="rsFill" style="width:0%"></i></div>
    <p class="muted small" id="rsDetail"></p>
  </div>
</section>

<section class="card">
  <div class="section-head"><h2>کانال بکاپ خودکار</h2></div>
  <form method="post" class="inline-form">
    <?= csrf_field() ?><input type="hidden" name="action" value="channel">
    <input name="channel" value="<?= h($channel) ?>" dir="ltr" placeholder="@mybackups یا -1001234567890">
    <button class="btn primary">ذخیره</button>
  </form>
  <p class="hint" style="margin-top:8px">هر ساعت از سرورهای زیر بکاپ x-ui گرفته و در این کانال ارسال می‌شود.</p>
</section>

<div class="toolbar-row">
  <h2 style="font-size:15px">سرورهای بکاپ (SSH)</h2>
  <span class="push"></span>
  <button class="btn primary" type="button" onclick='editRow("dlgSsh",{"id":0,"name":"","ip":"","port":22,"username":"root","password":"","panel":"/etc/x-ui/x-ui.db"})'>+ افزودن</button>
</div>
<?php if ($rows): ?>
<section class="bot-grid">
  <?php foreach ($rows as $r): ?>
  <article class="card srv <?= $r['status'] ? 'online' : 'paused' ?>">
    <div class="bot-head">
      <div class="who"><span class="avatar"><?= svg(ICONS['backup'], 18) ?></span><div><b class="uname"><?= h($r['name']) ?></b><div class="muted small mono"><?= h($r['username']) ?>@<?= h($r['ip']) ?>:<?= (int)$r['port'] ?></div></div></div>
      <span class="pill-badge <?= $r['status'] ? 'on' : 'off' ?>"><?= $r['status'] ? 'فعال' : 'متوقف' ?></span>
    </div>
    <div class="muted small mono" style="margin-bottom:10px"><?= h($r['panel']) ?></div>
    <div class="cfoot">
      <button class="btn primary sm" type="button" onclick='editRow("dlgSsh",<?= json_encode(['id' => $r['id'], 'name' => $r['name'], 'ip' => $r['ip'], 'port' => $r['port'], 'username' => $r['username'], 'password' => '', 'panel' => $r['panel']], JSON_UNESCAPED_UNICODE | JSON_HEX_APOS) ?>)'><?= svg(ICONS['edit'], 15) ?> ویرایش</button>
      <div class="tgl-mini"><?= toggle_form('toggle', $r['id'], $r['status'], 'بکاپ خودکار') ?></div>
      <?= more_menu([menu_item('delete', $r['id'], 'حذف سرور بکاپ', 'danger', 'حذف شود؟')]) ?>
    </div>
  </article>
  <?php endforeach; ?>
</section>
<?php else: ?>
  <?= empty_state('سرور بکاپی اضافه نشده. با افزودن اطلاعات SSH، فایل دیتابیس x-ui به‌صورت خودکار بکاپ گرفته می‌شود.') ?>
<?php endif; ?>
</main>
<script>
(function(){
  var names={upload:'در حال دریافت فایل',load:'خواندن فایل بکاپ',snapshot:'ذخیره‌ی نسخه‌ی فعلی',copy:'بازگردانی اطلاعات',finish:'پایان'};
  var box=document.getElementById('rsProg'); if(!box) return;
  var fill=document.getElementById('rsFill'),pct=document.getElementById('rsPct'),st=document.getElementById('rsStep'),dt=document.getElementById('rsDetail'),timer=null;
  function paint(j){
    if(!j){ box.hidden=true; return false; }
    box.hidden=false; fill.style.width=(j.pct||0)+'%'; pct.textContent=(j.pct||0)+'%';
    box.className='rs-prog '+(j.state||'');
    if(j.state==='done'){ st.textContent='✅ بازیابی کامل شد'; dt.textContent=j.summary||''; return false; }
    if(j.state==='error'){ st.textContent='⚠️ بازیابی ناموفق بود'; dt.textContent=j.error||''; return false; }
    st.textContent='⏳ '+(names[j.step]||'در حال انجام'); dt.textContent=j.detail||(j.label||''); return true;
  }
  function poll(){
    fetch('backup.php?restore_status=1',{credentials:'same-origin'}).then(function(r){return r.json();}).then(function(d){
      var more=paint(d.ok?d.job:null); if(more) timer=setTimeout(poll,1500);
    }).catch(function(){ timer=setTimeout(poll,3000); });
  }
  if(!box.hidden) poll();
  window.rsConfirm=function(f){
    var m=f.querySelector('input[name=mode]:checked');
    if(m&&m.value==='replace') return confirm('جایگزینی کامل، دیتابیس فعلی ربات را با بکاپ عوض می‌کند. ادامه می‌دهید؟');
    return true;
  };
})();
</script>
<dialog class="sheet mini" id="dlgSsh">
  <form method="post" class="mini-body">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="0">
    <h3>سرور بکاپ</h3>
    <div class="grid">
      <label class="full">نام<input name="name" required></label>
      <label>آی‌پی<input name="ip" required dir="ltr"></label>
      <label>پورت SSH<input name="port" inputmode="numeric" dir="ltr" value="22"></label>
      <label>یوزر<input name="username" required dir="ltr" value="root" autocomplete="off"></label>
      <label>رمز<input name="password" type="password" dir="ltr" autocomplete="new-password" placeholder="برای ویرایش، خالی = بدون تغییر"></label>
      <label class="full">مسیر فایل دیتابیس x-ui<input name="panel" dir="ltr" value="/etc/x-ui/x-ui.db"></label>
    </div>
    <div class="btn-row"><button class="btn primary">ذخیره</button><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">انصراف</button></div>
  </form>
</dialog>
<?php page_foot();
