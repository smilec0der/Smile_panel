<?php
/** «وضعیت دکمه‌ها»: every feature switch of the bot in four tabs (same switches as inside the bot). */
require __DIR__ . '/includ/ui.php';
require_once __DIR__ . '/../settings/ov_features.php';

$page = (int)($_GET['tab'] ?? 1);
if (!isset(OV_FLAG_PAGES[$page])) $page = 1;

handle_post(function ($a) use ($page) {
    if ($a !== 'save') return;
    $st = bot_states();
    foreach (OV_FLAGS as $k => $fl) {
        [$label, $def, $kind, $p] = $fl;
        if ($p !== $page || $kind === 'link') continue;
        if ($kind === 'choice') { $v = (string)($_POST['f'][$k] ?? ''); if (isset($fl[5][$v])) $st[$k] = $v; continue; }
        if ($kind === 'bool') $st[$k] = !empty($_POST['f'][$k]) ? 'on' : 'off';
        elseif ($kind === 'num') { $v = en_num($_POST['f'][$k] ?? ''); if ($v !== '' && is_numeric($v) && $v >= 0) $st[$k] = (string)$v; }
        else {
            $v = trim((string)($_POST['f'][$k] ?? ''));
            if ($v !== '' && !preg_match('/^[A-Za-z0-9_-]{1,12}$/', $v)) throw new RuntimeException('«' . $label . '» فقط حروف انگلیسی، عدد، - و _ (حداکثر ۱۲ حرف).');
            $st[$k] = $v;
        }
    }
    if ($page === 4) {
        foreach (OV_FLAG_TEXTS as $k => $l) if (isset($_POST['t'][$k])) $st[$k] = htmlspecialchars(mb_substr(trim((string)$_POST['t'][$k]), 0, 3500), ENT_NOQUOTES);
        if (isset($_POST['prizes'])) {
            $out = [];
            foreach (preg_split('/\R/u', trim((string)$_POST['prizes'])) as $ln) {
                if (trim($ln) === '') continue;
                $pp = array_map('trim', explode('|', $ln));
                if (count($pp) < 3 || !is_numeric(en_num($pp[1])) || !is_numeric(en_num($pp[2]))) throw new RuntimeException('جوایز گردونه: خط «' . $ln . '» درست نیست. قالب: نام | مبلغ | شانس');
                $out[] = ['label' => mb_substr($pp[0], 0, 40), 'amount' => (int)en_num($pp[1]), 'weight' => (int)en_num($pp[2])];
            }
            if ($out) setting_set('WHEEL_PRIZES', json_encode($out, JSON_UNESCAPED_UNICODE));
        }
    }
    bot_states_save($st);
    flash('ok', 'ذخیره شد و همین حالا در ربات اعمال است.');
}, 'tab=' . $page);

$st = bot_states();
$val = function ($k) use ($st) { if ($k === 'configLinkState') return ($st[$k] ?? '') === 'off' ? 'off' : 'on'; return $st[$k] ?? OV_FLAGS[$k][1]; };
$tabs = [];
foreach (OV_FLAG_PAGES as $i => $l) $tabs[(string)$i] = $l;
$prizes = json_decode((string)setting_get('WHEEL_PRIZES', ''), true);
if (!is_array($prizes) || !$prizes) $prizes = [['label' => 'پوچ 😅', 'amount' => 0, 'weight' => 60], ['label' => '۵ هزار تومان', 'amount' => 5000, 'weight' => 25], ['label' => '۱۰ هزار تومان', 'amount' => 10000, 'weight' => 12], ['label' => '۵۰ هزار تومان', 'amount' => 50000, 'weight' => 3]];
page_head('وضعیت دکمه‌ها');
?>
<main class="wrap">
<p class="muted small">هر قابلیتی را که در ربات استفاده نمی‌کنید خاموش کنید. همین تنظیمات داخل ربات هم هست (مدیریت ربات ← تنظیمات ← وضعیت دکمه‌ها). کلیدهای اصلی مثل فروش و اکانت تست در <a href="botsettings.php">تنظیمات ربات</a> هستند.</p>
<?= tabs_bar($tabs, (string)$page) ?>
<form class="card" method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="save">
  <div class="tgl-grid">
  <?php foreach (OV_FLAGS as $k => $fl): [$label, $def, $kind, $p, $hint] = $fl; if ($p !== $page || $kind === 'link') continue; ?>
    <?php if ($kind === 'choice'): ?>
    <label class="tgl-row val"><span><b><?= h($label) ?></b><?php if ($hint): ?><small><?= h($hint) ?></small><?php endif; ?></span>
      <select name="f[<?= $k ?>]"><?php foreach ($fl[5] as $ov => $ol): ?><option value="<?= h($ov) ?>"<?= (string)($st[$k] ?? $def) === (string)$ov ? ' selected' : '' ?>><?= h($ol) ?></option><?php endforeach; ?></select></label>
    <?php elseif ($kind === 'bool'): ?>
    <label class="tgl-row"><span><b><?= h($label) ?></b><?php if ($hint): ?><small><?= h($hint) ?></small><?php endif; ?></span>
      <span class="switch"><input type="checkbox" name="f[<?= $k ?>]" value="1"<?= $val($k) === 'on' ? ' checked' : '' ?>><i></i></span></label>
    <?php else: ?>
    <label class="tgl-row val"><span><b><?= h($label) ?></b><?php if ($hint): ?><small><?= h($hint) ?></small><?php endif; ?></span>
      <input name="f[<?= $k ?>]" value="<?= h($val($k)) ?>" dir="ltr" <?= $kind === 'num' ? 'inputmode="numeric"' : 'placeholder="خالی"' ?>></label>
    <?php endif; ?>
  <?php endforeach; ?>
  </div>
  <?php if ($page === 4): ?>
  <div class="form-grid mt">
    <?php foreach (OV_FLAG_TEXTS as $k => $l): ?>
      <label class="full"><?= $l ?><textarea name="t[<?= $k ?>]" rows="4" placeholder="خالی = ارسال نمی‌شود"><?= h(htmlspecialchars_decode((string)($st[$k] ?? ''), ENT_NOQUOTES)) ?></textarea></label>
    <?php endforeach; ?>
    <label class="full">🎁 جوایز گردونه شانس — هر جایزه یک خط: «نام | مبلغ تومان | شانس» (مبلغ 0 = پوچ)
      <textarea name="prizes" rows="5" dir="auto"><?php foreach ($prizes as $pz) echo h($pz['label'] . ' | ' . $pz['amount'] . ' | ' . $pz['weight']) . "\n"; ?></textarea></label>
  </div>
  <p class="muted small">کانفیگ‌های آماده را از صفحه <a href="ready.php">کانفیگ آماده</a> اضافه کنید.</p>
  <?php endif; ?>
  <div class="btn-row mt"><button class="btn primary">ذخیره</button></div>
</form>
</main>
<?php page_foot();
