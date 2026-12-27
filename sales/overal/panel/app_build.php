<?php
/**
 * v57: «ساخت و انتشار» — builds the Android / Windows app with this bot's name, logo and server address
 * (GitHub Actions of the SmileXray app repository, set by the SmileXray management), then puts the files
 * on the bot's download page.
 */
require __DIR__ . '/includ/app_ui.php';

function gh_cfg() { $g = json_decode((string)overal_setting('APP_GH', '{}'), true) ?: []; return (!empty($g['repo']) && !empty($g['token'])) ? $g : null; }
function gh_call($method, $path, $body = null, $raw = false)
{
    $g = gh_cfg(); if (!$g) throw new RuntimeException('ساخت برنامه هنوز توسط مدیریت SmileXray راه‌اندازی نشده است.');
    $ch = curl_init(str_starts_with($path, 'https://') ? $path : 'https://api.github.com/repos/' . $g['repo'] . $path);
    $h = ['Authorization: Bearer ' . $g['token'], 'User-Agent: Overal', 'X-GitHub-Api-Version: 2022-11-28', 'Accept: application/vnd.github+json'];
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_HTTPHEADER => $h, CURLOPT_TIMEOUT => $raw ? 600 : 25, CURLOPT_FOLLOWLOCATION => true, CURLOPT_CONNECTTIMEOUT => 10]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body));
    $r = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); $err = curl_error($ch); curl_close($ch);
    if ($r === false) throw new RuntimeException('ارتباط با گیت‌هاب ناموفق بود: ' . $err);
    if ($code >= 400) throw new RuntimeException('گیت‌هاب خطا داد (' . $code . '): ' . mb_substr((string)(json_decode($r, true)['message'] ?? $r), 0, 160));
    return $raw ? $r : json_decode($r, true);
}
/** files inside a zip: name => bytes */
function app_unzip($path)
{
    $out = [];
    if (class_exists('ZipArchive')) {
        $z = new ZipArchive();
        if ($z->open($path) === true) { for ($i = 0; $i < $z->numFiles; $i++) { $n = $z->getNameIndex($i); $out[basename($n)] = $z->getFromIndex($i); } $z->close(); }
        return $out;
    }
    $dir = $path . '.d'; @mkdir($dir);
    exec('unzip -o -q ' . escapeshellarg($path) . ' -d ' . escapeshellarg($dir));
    foreach (glob($dir . '/*') ?: [] as $f) { $out[basename($f)] = file_get_contents($f); @unlink($f); }
    @rmdir($dir);
    return $out;
}
function app_pkg() { $c = app_cfg(); return $c['pkg'] !== '' ? $c['pkg'] : 'app.overal.t' . (int)OVERAL_TENANT_ID; }

handle_post(function ($a) {
    $c = app_cfg(); $tid = (int)OVERAL_TENANT_ID;
    if ($a === 'meta') {
        $pkg = strtolower(post_str('pkg', 100));
        if ($pkg !== '' && !preg_match('/^[a-z][a-z0-9_]*(\.[a-z][a-z0-9_]*){2,}$/', $pkg)) throw new RuntimeException('شناسه بسته باید شبیه com.brand.vpn باشد (فقط حروف کوچک انگلیسی، عدد و نقطه).');
        app_cfg_put(['app_name' => post_str('app_name', 30), 'pkg' => $pkg, 'min_version' => max(0, post_int('min_version')), 'apk_url' => post_str('apk_url', 255), 'exe_url' => post_str('exe_url', 255)]);
        flash('ok', 'ذخیره شد.');
    } elseif ($a === 'build') {
        if ($c['name'] === '' && $c['app_name'] === '') throw new RuntimeException('اول در «ظاهر اپ» اسم برنامه را بگذارید.');
        $ver = (int)app_setting('APP_BUILDNO', '0') + 1;
        gh_call('POST', '/actions/workflows/build.yml/dispatches', ['ref' => 'main', 'inputs' => [
            'tenant' => (string)$tid, 'name' => $c['app_name'] ?: app_brand_name(), 'pkg' => app_pkg(), 'api' => app_api_url(),
            'logo' => app_logo_url('icon'), 'accent' => $c['accent'], 'accent2' => $c['accent2'], 'version' => (string)$ver, 'key' => app_enc_key(),
            // v81: the icon's look from «ظاهر اپ»
            // v89: iclean = like the icons of well-known apps (Windows: the mark alone; Android: the mark on one colour)
            'opts' => 'ishape=' . ($c['icon_shape'] ?: 'squircle') . ';ifit=' . ($c['icon_fit'] ?: 'fill') . ';ibg=' . ltrim((int)$c['logo_tidy'] ? app_logo_bg() : (string)$c['icon_bg'], '#') . ';ion=' . ltrim((string)($c['icon_on'] ?: '#20D68C'), '#') . ';istyle=' . ($c['icon_style'] ?: 'ring') . ';iclean=' . ((int)$c['logo_tidy'] && app_logo_file('icon') !== '' ? 1 : 0),
        ]]);
        app_setting_put('APP_BUILDNO', (string)$ver); app_setting_put('APP_BUILD_AT', (string)time());
        flash('ok', 'ساخت نسخه ' . fa_num($ver) . ' شروع شد. حدود ۵ تا ۱۰ دقیقه طول می‌کشد؛ این صفحه را بعداً دوباره باز کنید.');
    } elseif ($a === 'publish') {     // artifacts of a finished build → the bot's download page
        $run = gh_call('GET', '/actions/runs/' . post_int('run'));
        if (!preg_match('/^build t' . $tid . ' v(\d+)$/', (string)($run['display_title'] ?? ''), $m) || ($run['conclusion'] ?? '') !== 'success') throw new RuntimeException('این ساخت قابل انتشار نیست.');
        @set_time_limit(900); $n = 0;
        foreach (gh_call('GET', '/actions/runs/' . (int)$run['id'] . '/artifacts')['artifacts'] ?? [] as $art) {
            $zip = gh_call('GET', '/actions/artifacts/' . (int)$art['id'] . '/zip', null, true);
            $tmp = app_files_dir() . '/art.zip'; file_put_contents($tmp, $zip);
            foreach (app_unzip($tmp) as $fname => $bin) {
                $to = str_ends_with($fname, '.apk') ? 'android.apk' : (str_ends_with($fname, '-setup.exe') ? 'windows.exe' : (str_ends_with($fname, '.zip') ? 'windows.zip' : ''));
                if (!$to || strlen($bin) < 100000) continue;
                file_put_contents(app_files_dir() . "/$to.part", $bin); rename(app_files_dir() . "/$to.part", app_files_dir() . "/$to"); $n++;
            }
            @unlink($tmp);
        }
        if (!$n) throw new RuntimeException('فایلی در این ساخت پیدا نشد (فایل‌های ساخت ۳۰ روز نگه داشته می‌شوند).');
        $force = !empty($_POST['force']);
        $put = ['latest_version' => (int)$m[1], 'rel_notes' => mb_substr(trim((string)($_POST['notes'] ?? '')), 0, 1500), 'rel_force' => $force ? 1 : 0, 'rel_at' => time()];
        if ($force) $put['min_version'] = (int)$m[1];
        app_cfg_put($put);
        flash('ok', 'نسخه ' . fa_num($m[1]) . ' روی صفحه دانلود قرار گرفت. ' . ($force ? 'به‌روزرسانی اجباری است: برنامه‌های قدیمی تا به‌روز نشوند وصل نمی‌شوند.' : 'برنامه‌های قدیمی پیام «نسخه جدید آماده است» می‌گیرند.'));
    } elseif ($a === 'del' || $a === 'del_failed') {   // v67: remove old builds (and their GitHub run) so the list stays short
        $ids = $a === 'del' ? [post_int('run')] : array_map('intval', array_filter(explode(',', (string)($_POST['runs'] ?? ''))));
        $done = 0; $cancel = 0; $err = '';
        foreach (array_slice($ids, 0, 40) as $id) {
            try {
                $run = gh_call('GET', '/actions/runs/' . $id);
                if (!preg_match('/^build t' . $tid . ' v(\d+)$/', (string)($run['display_title'] ?? ''), $m)) continue;
                if ((int)$m[1] === (int)$c['latest_version'] && ($run['conclusion'] ?? '') === 'success') { $err = 'نسخه منتشرشده فعلی را نمی‌شود حذف کرد.'; continue; }
                if (($run['status'] ?? '') !== 'completed') { gh_call('POST', '/actions/runs/' . $id . '/cancel'); $cancel++; continue; }
                gh_call('DELETE', '/actions/runs/' . $id); $done++;
            } catch (Throwable $e) { $err = $e->getMessage(); }
        }
        if (!$done && !$cancel && $err) throw new RuntimeException($err);
        flash('ok', trim(($done ? fa_num($done) . ' نسخه حذف شد. ' : '') . ($cancel ? 'ساخت در جریان لغو شد؛ چند ثانیه بعد می‌توانید حذفش کنید. ' : '') . ($err ? '(' . $err . ')' : '')) ?: 'چیزی برای حذف نبود.');
    } elseif ($a === 'enc') {
        $on = !empty($_POST['enc']) ? 1 : 0;
        app_cfg_put(['enc' => $on]);
        flash('ok', $on ? 'رمزنگاری روشن شد. نسخه‌های جدید (از نسخه ۶۰ SmileXray به بعد) لینک‌ها را رمزنگاری‌شده می‌گیرند و نسخه‌های قدیمی مثل قبل کار می‌کنند.' : 'رمزنگاری خاموش شد.');
    } elseif ($a === 'export') {   // v66: the whole app (settings, accounts, devices, servers, resellers, chats, images and ad videos) as one zip
        require_once __DIR__ . '/../core/backup.php';
        [$path, $name] = backup_app_zip(OVERAL_TENANT_ID);
        header('Content-Type: application/zip'); header('Content-Disposition: attachment; filename="' . $name . '"'); header('Content-Length: ' . filesize($path));
        readfile($path); @unlink($path); exit;
    } elseif ($a === 'import') {
        require_once __DIR__ . '/../core/backup.php';
        $f = $_FILES['file'] ?? null; if (!$f || $f['error'] !== 0) throw new RuntimeException('فایل پشتیبان را انتخاب کنید (حجم مجاز آپلود سرور: ' . ini_get('upload_max_filesize') . ').');
        [$n, $ok, $lost] = backup_app_restore($f['tmp_name']);
        flash('ok', 'پشتیبان برنامه برگردانده شد: ' . fa_num($n) . ' حساب' . ($ok ? '، ' . fa_num($ok) . ' حساب به کانفیگ‌های همین ربات وصل شد' : '') . ($lost ? '، ' . fa_num($lost) . ' حساب کانفیگش در این ربات نبود و غیرفعال ماند' : '') . '.');
    } elseif ($a === 'bk_send') {
        require_once __DIR__ . '/../core/backup.php';
        if (!backup_app_send_to_owner(OVERAL_TENANT_ID, "📱 بکاپ اپلیکیشن اختصاصی — " . date('Y-m-d H:i'))) throw new RuntimeException('ارسال در تلگرام نشد؛ ربات را یک بار استارت کنید.');
        flash('ok', 'بکاپ برنامه در ربات برایتان فرستاده شد.');
    } elseif ($a === 'bk_daily') {
        app_cfg_put(['bk_daily' => !empty($_POST['on']) ? 1 : 0]);
        flash('ok', app_cfg()['bk_daily'] ? 'هر روز یک بکاپ برنامه در ربات برایتان فرستاده می‌شود.' : 'بکاپ روزانه خاموش شد.');
    } elseif ($a === 'upload') {
        $f = $_FILES['file'] ?? null;
        if (!$f || $f['error'] !== 0) throw new RuntimeException('آپلود ناموفق بود (حجم مجاز آپلود سرور: ' . ini_get('upload_max_filesize') . ').');
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['apk', 'zip'], true)) throw new RuntimeException('فقط فایل APK یا ZIP.');
        move_uploaded_file($f['tmp_name'], app_files_dir() . '/' . ($ext === 'apk' ? 'android.apk' : 'windows.zip'));
        flash('ok', 'فایل روی صفحه دانلود قرار گرفت.');
    }
});

$c = app_cfg(); $tid = (int)OVERAL_TENANT_ID; $gh = gh_cfg();
$runs = []; $ghErr = '';
if ($gh) {
    try {
        foreach ((gh_call('GET', '/actions/workflows/build.yml/runs?per_page=50&event=workflow_dispatch')['workflow_runs'] ?? []) as $r) if (preg_match('/^build t' . $tid . ' v\d+$/', (string)($r['display_title'] ?? ''))) $runs[] = $r;
    } catch (Throwable $e) { $ghErr = $e->getMessage(); }
}
$dir = app_files_dir();
$files = ['android.apk' => 'اندروید', 'windows.exe' => 'ویندوز (نصب‌کننده)', 'windows.zip' => 'ویندوز (فایل zip)'];
app_head('ساخت و انتشار');
?>
<main class="wrap">
<section class="app-hero">
  <div class="app-row" style="justify-content:space-between">
    <div><h2 style="margin:0">نسخه اختصاصی <?= h($c['app_name'] ?: app_brand_name()) ?></h2>
      <p class="muted" style="margin:6px 0 0">اسم، آیکون و آدرس سرور داخل نسخه قرار می‌گیرد؛ رنگ، تم، اخبار و بقیه چیزها بدون نسخه جدید عوض می‌شوند.</p></div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="build"><button class="btn primary" <?= $gh ? '' : 'disabled' ?>>⚙️ ساخت نسخه جدید</button></form>
  </div>
  <?php if (!$gh): ?><p class="flash warn" style="margin-top:12px">ساخت خودکار هنوز توسط مدیریت SmileXray فعال نشده؛ تا آن موقع می‌توانید فایل را دستی آپلود کنید.</p><?php endif; ?>
  <?php if ($ghErr): ?><p class="flash error" style="margin-top:12px"><?= h($ghErr) ?></p><?php endif; ?>
  <div class="app-kpis">
    <?php foreach ($files as $fn => $l): $ok = is_file("$dir/$fn"); ?>
      <div class="stat <?= $ok ? 'ok' : '' ?>"><i class="ico"><?= svg(ICONS['phone'], 22) ?></i><div><span><?= $l ?> روی صفحه دانلود</span><b><?= $ok ? round(filesize("$dir/$fn") / 1048576, 1) . ' MB' : 'ندارد' ?></b></div></div>
    <?php endforeach; ?>
    <div class="stat"><i class="ico"><?= svg(ICONS['refresh'], 22) ?></i><div><span>آخرین نسخه منتشرشده</span><b><?= $c['latest_version'] ? fa_num($c['latest_version']) : '—' ?></b></div></div>
  </div>
</section>

<?php $failed = array_values(array_filter($runs, fn($r) => $r['status'] === 'completed' && $r['conclusion'] !== 'success')); ?>
<section class="card" style="margin-top:16px"><div class="section-head"><h2>نسخه‌های ساخته‌شده</h2>
  <div class="app-row" style="gap:8px"><span class="muted small">فایل هر ساخت ۳۰ روز نگه داشته می‌شود</span>
  <?php if ($failed): ?><form method="post" data-confirm="<?= fa_num(count($failed)) ?> ساخت ناموفق پاک شود؟"><?= csrf_field() ?><input type="hidden" name="action" value="del_failed"><input type="hidden" name="runs" value="<?= h(implode(',', array_map(fn($r) => (int)$r['id'], $failed))) ?>"><button class="btn ghost sm">🧹 پاک کردن ناموفق‌ها (<?= fa_num(count($failed)) ?>)</button></form><?php endif; ?></div></div>
<?php foreach (array_slice($runs, 0, 15) as $r): preg_match('/v(\d+)$/', $r['display_title'], $m); $v = (int)($m[1] ?? 0);
    $done = $r['status'] === 'completed'; $okb = $done && $r['conclusion'] === 'success'; $pub = $okb && $v === (int)$c['latest_version'];
    $st = $done ? ($okb ? ['آماده', 'main'] : ($r['conclusion'] === 'cancelled' ? ['لغو شده', ''] : ['ناموفق', 'bad'])) : ['در حال ساخت…', 'warn']; ?>
  <div class="app-dev bld"><span class="dot <?= !$done ? 'on' : '' ?>"></span>
    <div style="flex:1;min-width:0"><b>نسخه <?= fa_num($v) ?></b><?= $pub ? ' <span class="app-tag main">منتشرشده</span>' . ((int)$c['rel_force'] ? ' <span class="app-tag warn">اجباری</span>' : '') : '' ?><div class="muted small"><?= jd(strtotime($r['created_at']), 'Y/m/d H:i') ?></div></div>
    <span class="app-tag <?= $st[1] ?>"><?= $st[0] ?></span>
    <?php if ($okb): ?>
    <button type="button" class="btn primary sm" onclick="document.getElementById('pub<?= (int)$r['id'] ?>').showModal()"><?= $pub ? 'انتشار دوباره' : 'انتشار' ?></button>
    <dialog class="pub-dlg" id="pub<?= (int)$r['id'] ?>" onclick="if(event.target===this)this.close()">
      <form method="post" class="pub-form"><?= csrf_field() ?><input type="hidden" name="action" value="publish"><input type="hidden" name="run" value="<?= (int)$r['id'] ?>">
        <b>انتشار نسخه <?= fa_num($v) ?></b>
        <label>چه چیزهایی تازه است؟ (در پیام به‌روزرسانی برنامه نشان داده می‌شود)<textarea name="notes" rows="4" maxlength="1500" placeholder="مثلاً: اتصال پایدارتر روی اندروید، ظاهر جدید"><?= $pub ? h($c['rel_notes']) : '' ?></textarea></label>
        <label class="check"><input type="checkbox" name="force" value="1" <?= $pub && (int)$c['rel_force'] ? 'checked' : '' ?>> به‌روزرسانی اجباری (نسخه‌های قدیمی تا به‌روز نشوند وصل نمی‌شوند)</label>
        <p class="muted small" style="margin:0">قرار دادن فایل‌ها روی صفحه دانلود چند دقیقه طول می‌کشد.</p>
        <div style="display:flex;gap:8px;justify-content:flex-end"><button type="button" class="btn ghost sm" onclick="this.closest('dialog').close()">انصراف</button><button class="btn primary sm">انتشار نسخه <?= fa_num($v) ?></button></div></form></dialog>
    <?php endif; ?>
    <?php if ($pub): ?><span class="btn ghost sm" style="opacity:.45;cursor:not-allowed" title="نسخه منتشرشده فعلی حذف نمی‌شود">🗑</span>
    <?php else: ?><form method="post" data-confirm="<?= $done ? 'نسخه ' . fa_num($v) . ' و فایل‌هایش حذف شود؟' : 'ساخت نسخه ' . fa_num($v) . ' لغو شود؟' ?>"><?= csrf_field() ?><input type="hidden" name="action" value="del"><input type="hidden" name="run" value="<?= (int)$r['id'] ?>"><button class="btn ghost sm" title="<?= $done ? 'حذف' : 'لغو' ?>" aria-label="<?= $done ? 'حذف' : 'لغو' ?>"><?= $done ? '🗑' : '✕' ?></button></form><?php endif; ?>
  </div>
<?php endforeach; ?>
<?php if (!$runs): ?><p class="muted">هنوز نسخه‌ای ساخته نشده.</p><?php endif; ?>
</section>
<style>.bld{flex-wrap:wrap}
/* v79: the publish form is a real dialog (on top of everything, solid background) */
.pub-dlg{padding:0;border:0;background:transparent;max-width:none;color:inherit;position:fixed;inset:0;margin:auto;width:fit-content;height:fit-content}
.pub-dlg::backdrop{background:rgba(3,4,12,.62);backdrop-filter:blur(5px);-webkit-backdrop-filter:blur(5px)}
.pub-dlg[open]{animation:pubIn .18s ease-out}
@keyframes pubIn{from{opacity:0;transform:translateY(10px) scale(.98)}}
.pub-form{width:min(460px,92vw);display:grid;gap:12px;padding:20px;border-radius:20px;background:var(--solid,#14162a);border:1px solid var(--line);box-shadow:0 30px 80px -20px rgba(0,0,0,.7);color:var(--text)}
.pub-form>b{font-size:17px}.pub-form label{display:grid;gap:6px}.pub-form label.check{display:flex;align-items:flex-start;gap:8px}
.pub-form textarea{width:100%;min-height:110px}</style>

<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(320px,1fr));gap:16px;margin-top:16px">
<section class="card"><div class="section-head"><h2>مشخصات نسخه</h2></div>
  <form method="post" class="grid"><?= csrf_field() ?><input type="hidden" name="action" value="meta">
    <label>اسم زیر آیکون<input name="app_name" maxlength="30" value="<?= h($c['app_name']) ?>" placeholder="<?= h(app_brand_name()) ?>"></label>
    <label>شناسه بسته (اندروید)<input name="pkg" dir="ltr" value="<?= h($c['pkg']) ?>" placeholder="<?= h(app_pkg()) ?>"></label>
    <label>حداقل نسخه مجاز (قدیمی‌ترها باید به‌روزرسانی کنند)<input type="number" name="min_version" min="0" value="<?= (int)$c['min_version'] ?>"></label>
    <label>لینک دانلود اندروید دلخواه (اختیاری)<input name="apk_url" dir="ltr" value="<?= h($c['apk_url']) ?>"></label>
    <label>لینک دانلود ویندوز دلخواه (اختیاری)<input name="exe_url" dir="ltr" value="<?= h($c['exe_url']) ?>"></label>
    <p class="muted small full" style="margin:0">شناسه بسته را بعد از انتشار اول عوض نکنید؛ با شناسه جدید، برنامه روی گوشی کاربرها جدا نصب می‌شود.</p>
    <div class="full"><button class="btn primary sm">ذخیره</button></div></form></section>
<section class="card"><div class="section-head"><h2>رمزنگاری لینک سرورها</h2></div>
  <p class="muted small" style="margin-top:0">با روشن بودن، لینک کانفیگ‌ها با کلید اختصاصی که داخل نسخه شما ساخته می‌شود رمزنگاری می‌شوند و نه در شبکه و نه در برنامه دیگری قابل خواندن نیستند. بعد از روشن کردن، یک نسخه جدید بسازید و منتشر کنید.</p>
  <form method="post" class="app-row"><?= csrf_field() ?><input type="hidden" name="action" value="enc"><label class="check"><input type="checkbox" name="enc" value="1" <?= $c['enc'] ? 'checked' : '' ?>> رمزنگاری روشن</label><button class="btn primary sm">ذخیره</button></form></section>
<section class="card" id="backup"><div class="section-head"><h2>پشتیبان کامل برنامه</h2><span class="muted small">حساب‌ها، دستگاه‌ها، سرورها، نماینده‌ها، چت‌ها، ظاهر، تصاویر و ویدیوهای تبلیغ</span></div>
  <div class="app-row" style="flex-wrap:wrap;gap:8px">
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="export"><button class="btn primary sm">⬇️ دانلود بکاپ</button></form>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="bk_send"><button class="btn ghost sm">📨 ارسال بکاپ در ربات</button></form>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="bk_daily"><label class="check"><input type="checkbox" name="on" value="1" <?= !empty($c['bk_daily']) ? 'checked' : '' ?> onchange="this.form.submit()"> هر روز خودکار در ربات بفرست</label></form>
  </div>
  <form method="post" enctype="multipart/form-data" class="app-row" style="margin-top:12px;flex-wrap:wrap;gap:8px" data-confirm="همه اطلاعات فعلی برنامه با این بکاپ جایگزین شود؟"><?= csrf_field() ?><input type="hidden" name="action" value="import"><input type="file" name="file" accept=".zip,.json" required><button class="btn ghost sm">⬆️ برگرداندن بکاپ</button></form>
  <p class="muted small" style="margin:10px 0 0">روی ربات جدید یا بعد از تمدید هم برمی‌گردد: هر حساب به کانفیگی با همان اسم در این ربات وصل می‌شود و کاربرها با همان نام کاربری و رمز وارد می‌شوند. سه روز مانده به پایان اشتراک ربات، بکاپ برنامه خودکار برایتان فرستاده می‌شود.</p></section>
<section class="card"><div class="section-head"><h2>آپلود دستی</h2></div>
  <form method="post" enctype="multipart/form-data" class="grid"><?= csrf_field() ?><input type="hidden" name="action" value="upload">
    <label class="full">فایل APK یا ZIP ویندوز<input type="file" name="file" accept=".apk,.zip" required></label>
    <div class="full"><button class="btn ghost sm">آپلود</button></div></form>
  <p class="muted small">صفحه دانلود: <a href="<?= h(app_dl_url()) ?>" target="_blank" rel="noopener" dir="ltr"><?= h(app_dl_url()) ?></a></p></section>
</div>
</main>
<?php app_foot();
