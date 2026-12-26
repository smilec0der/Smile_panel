<?php
/** Every message and button text of the bot, editable. Only texts that differ from the default are stored. */
$GLOBALS['OV_NO_TRANSLATE'] = true;   // these are the bot's own texts; never run them through the page translator
require __DIR__ . '/includ/ui.php';
include __DIR__ . '/../settings/values.php';   // defaults: $mainValues, $buttonValues

$tab = ($_GET['tab'] ?? '') === 'buttons' ? 'buttons' : 'messages';
$defaults = $tab === 'buttons' ? $buttonValues : $mainValues;
$store = $tab === 'buttons' ? 'buttons' : 'main';
$over = json_decode((string)setting_get('BOT_TEXTS', '{}'), true) ?: [];

handle_post(function ($a) use ($defaults, $store, &$over) {
    if ($a === 'save') {
        $n = 0;
        foreach ((array)($_POST['t'] ?? []) as $k => $v) {
            if (!isset($defaults[$k])) continue;
            $v = str_replace("\r\n", "\n", (string)$v);
            if (trim($v) === '' || $v === $defaults[$k]) unset($over[$store][$k]);
            else { $over[$store][$k] = mb_substr($v, 0, 4000); $n++; }
        }
        setting_set('BOT_TEXTS', json_encode($over, JSON_UNESCAPED_UNICODE));
        flash('ok', 'ذخیره شد. متن‌ها از همین حالا در ربات استفاده می‌شوند.');
    } elseif ($a === 'reset') {
        $k = post_str('key', 100);
        unset($over[$store][$k]);
        setting_set('BOT_TEXTS', json_encode($over, JSON_UNESCAPED_UNICODE));
        flash('ok', 'متن به حالت پیش‌فرض برگشت.');
    }
}, http_build_query(['tab' => $tab, 's' => $_GET['s'] ?? '', 'p' => $_GET['p'] ?? 1, 'n' => $_GET['n'] ?? '']));

$search = trim($_GET['s'] ?? '');
$only = !empty($_GET['changed']);
$keys = [];
foreach ($defaults as $k => $v) {
    $cur = $over[$store][$k] ?? $v;
    if ($only && !isset($over[$store][$k])) continue;
    if ($search !== '' && mb_stripos($k . ' ' . $cur . ' ' . $v, $search) === false) continue;
    $keys[] = $k;
}
[$lim, $off, $page, $per] = pg_args(25);
$total = count($keys);
$slice = array_slice($keys, $off, $per ?: null);
$changed = count($over[$store] ?? []);
page_head('متن‌های ربات');
?>
<main class="wrap">
<?= tabs_bar(['messages' => 'پیام‌های ربات (' . fa_num(count($mainValues)) . ')', 'buttons' => 'متن دکمه‌ها (' . fa_num(count($buttonValues)) . ')'], $tab) ?>
<p class="muted small">پیام شروع از بخش <a href="welcome.php">پیام خوشامد</a> و چیدمان و برچسب دکمه‌های منوی اصلی از بخش <a href="buttons.php">ظاهر دکمه‌ها</a> تنظیم می‌شوند.
  کلمات بزرگ انگلیسی مثل AMOUNT، NAME و PRICE هنگام ارسال با مقدار واقعی جایگزین می‌شوند؛ آن‌ها را حذف نکنید.</p>
<form class="toolbar-row" method="get"><input type="hidden" name="tab" value="<?= $tab ?>">
  <input class="search" type="search" name="s" value="<?= h($search) ?>" placeholder="جستجو در نام یا متن…">
  <label class="check" style="margin:0"><input type="checkbox" name="changed" value="1"<?= $only ? ' checked' : '' ?> onchange="this.form.submit()"> فقط تغییر داده‌شده‌ها (<?= fa_num($changed) ?>)</label>
  <button class="btn primary">جستجو</button>
</form>
<form class="card" method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="save">
  <?= pager_bar($total, $per, $page, ['tab' => $tab, 's' => $search, 'changed' => $only ? 1 : '']) ?>
  <?php if (!$slice): ?><p class="muted empty">موردی پیدا نشد.</p><?php endif; ?>
  <div class="tx-list">
  <?php foreach ($slice as $k): $def = $defaults[$k]; $isOver = isset($over[$store][$k]); $cur = $over[$store][$k] ?? $def; $lines = min(8, max(1, substr_count($cur, "\n") + 1 + (int)(mb_strlen($cur) / 90))); ?>
    <div class="tx<?= $isOver ? ' changed' : '' ?>">
      <div class="tx-h"><code><?= h($k) ?></code><?php if ($isOver): ?><span class="pill-badge warn">تغییر داده شده</span>
        <button class="chip-btn" type="submit" form="rs_<?= h($k) ?>">بازگشت به پیش‌فرض</button><?php endif; ?></div>
      <?php if ($tab === 'buttons'): ?><input name="t[<?= h($k) ?>]" value="<?= h($cur) ?>" dir="auto">
      <?php else: ?><textarea name="t[<?= h($k) ?>]" rows="<?= $lines ?>" dir="auto"><?= h($cur) ?></textarea><?php endif; ?>
    </div>
  <?php endforeach; ?>
  </div>
  <?php if ($slice): ?><div class="btn-row mt sticky-save"><button class="btn primary">ذخیره تغییرات این صفحه</button></div><?php endif; ?>
</form>
<?php foreach ($slice as $k): if (!isset($over[$store][$k])) continue; ?>
<form id="rs_<?= h($k) ?>" method="post" hidden><?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="key" value="<?= h($k) ?>"></form>
<?php endforeach; ?>
</main>
<?php page_foot();
