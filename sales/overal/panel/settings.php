<?php
require __DIR__ . '/includ/ui.php';

$qrFile = tenant_data_dir(OVERAL_TENANT_ID) . '/qr_bg.jpg';
if (isset($_GET['qrbg'])) {
    header('Content-Type: image/jpeg'); header('Cache-Control: no-store');
    readfile(is_file($qrFile) ? $qrFile : __DIR__ . '/../settings/QRCode.jpg');
    exit;
}

handle_post(function ($a) {
    if ($a === 'password') {
        [$user, $pass] = tenant_panel_creds(OVERAL_TENANT_ID);
        if (!hash_equals($pass, (string)($_POST['current'] ?? ''))) throw new RuntimeException('رمز فعلی اشتباه است.');
        $new = (string)($_POST['new'] ?? '');
        if(panel_admin_uid())throw new RuntimeException('فقط مالک ربات مجاز است.');
        if ($new !== ($_POST['confirm'] ?? '')) throw new RuntimeException('تکرار رمز جدید یکسان نیست.');
        sxUpdateLogin(OVERAL_TENANT_ID,(string)($_POST['username']??$user),$new===''?$pass:$new);
        tenant_log(OVERAL_TENANT_ID, 'panel_pass', 'changed by owner');
        flash('ok', 'اطلاعات ورود پنل ذخیره شد.');
    } elseif ($a === 'qrbg') {
        global $qrFile;
        $f = $_FILES['img'] ?? null;
        if (!$f || $f['error'] !== UPLOAD_ERR_OK) throw new RuntimeException('عکس را انتخاب کنید.');
        if ($f['size'] > 5 * 1024 * 1024) throw new RuntimeException('حجم عکس حداکثر ۵ مگابایت.');
        $src = @imagecreatefromstring((string)file_get_contents($f['tmp_name']));
        if (!$src) throw new RuntimeException('فایل عکس معتبر نیست (JPG یا PNG بفرستید).');
        // fill a 1200×1200 square from the centre; the QR is printed in the middle 600×600
        $w = imagesx($src); $hh = imagesy($src); $side = min($w, $hh);
        $dst = imagecreatetruecolor(1200, 1200);
        imagecopyresampled($dst, $src, 0, 0, (int)(($w - $side) / 2), (int)(($hh - $side) / 2), 1200, 1200, $side, $side);
        @mkdir(dirname($qrFile), 0770, true);
        imagejpeg($dst, $qrFile, 90);
        imagedestroy($src); imagedestroy($dst);
        flash('ok', 'پس‌زمینه QR ذخیره شد. از این به بعد QR کانفیگ‌ها روی این عکس ساخته می‌شوند.');
    } elseif ($a === 'qrbg_reset') {
        global $qrFile;
        @unlink($qrFile);
        flash('ok', 'پس‌زمینه پیش‌فرض برگشت.');
    }
});

$t = OVERAL_TENANT;
[$user] = tenant_panel_creds(OVERAL_TENANT_ID);
page_head('تنظیمات پنل');
?>
<main class="wrap">
<div class="dash-grid">
  <section class="card">
    <div class="section-head"><h2>اطلاعات ربات</h2></div>
    <dl class="facts">
      <div><dt>ربات</dt><dd dir="ltr">@<?= h($t['bot_username']) ?></dd></div>
      <div><dt>وضعیت</dt><dd><?= (($t['status'] ?? 'active') === 'active') ? 'فعال' : 'متوقف' ?></dd></div>
      <div class="wide"><dt>آدرس پنل</dt><dd dir="ltr" class="mono"><?= h(overal_panel_url()) ?></dd></div>
    </dl>
    </section>

  <section class="card">
    <div class="section-head"><h2>تغییر نام کاربری و رمز پنل</h2></div>
    <form method="post" class="grid">
      <?= csrf_field() ?><input type="hidden" name="action" value="password">
      <label class="full">نام کاربری<input name="username" required maxlength="64" value="<?= h($user) ?>" dir="ltr"></label>
      <label class="full">رمز فعلی<input name="current" type="password" required dir="ltr" autocomplete="current-password"></label>
      <label>رمز جدید (خالی یعنی حفظ رمز)<input name="new" type="password" dir="ltr" autocomplete="new-password"></label>
      <label>تکرار رمز جدید (خالی یعنی حفظ رمز)<input name="confirm" type="password" dir="ltr" autocomplete="new-password"></label>
      <button class="btn primary full">ذخیره اطلاعات ورود</button>
    </form>
  </section>

  <section class="card">
    <div class="section-head"><h2>پس‌زمینه QR کد</h2></div>
    <p class="muted small">QR کانفیگ‌هایی که ربات می‌فرستد وسط این عکس چاپ می‌شود. عکس مربعی بفرستید (JPG یا PNG)؛ وسط آن پوشیده می‌شود.</p>
    <div class="qr-prev"><img src="settings.php?qrbg=1&amp;t=<?= is_file($qrFile) ? filemtime($qrFile) : 0 ?>" alt="پس‌زمینه فعلی" width="120" height="120"><span class="pill-badge <?= is_file($qrFile) ? 'on' : '' ?>"><?= is_file($qrFile) ? 'عکس اختصاصی شما' : 'پیش‌فرض' ?></span></div>
    <form method="post" enctype="multipart/form-data" class="btn-row mt"><?= csrf_field() ?><input type="hidden" name="action" value="qrbg">
      <input type="file" name="img" accept="image/jpeg,image/png" required><button class="btn primary">آپلود</button></form>
    <?php if (is_file($qrFile)): ?><div class="mt"><?= row_btn('qrbg_reset', 0, 'برگرداندن پیش‌فرض', 'ghost', 'پس‌زمینه پیش‌فرض برگردد؟') ?></div><?php endif; ?>
  </section>
</div>
<p class="muted small" style="margin-top:14px">کانال بکاپ از بخش <a href="backup.php">بکاپ</a>، درگاه‌ها از <a href="gateways.php">درگاه‌های پرداخت</a> و رفتار ربات از <a href="botsettings.php">تنظیمات ربات</a> تنظیم می‌شود.</p>
</main>
<?php page_foot();
