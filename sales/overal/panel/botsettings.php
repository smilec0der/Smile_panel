<?php
/** All bot switches and options, in tabs, saved at once. Same settings as the bot's own settings menu. */
require __DIR__ . '/includ/ui.php';
require_once __DIR__ . '/../settings/overal_ui.php';

const BS_HINTS = [
    'botState' => 'خاموش باشد فقط ادمین‌ها با ربات کار می‌کنند',
    'sellState' => 'بستن همه خریدهای جدید',
    'testAccount' => 'دکمه دریافت اکانت تست رایگان',
    'plandelkhahState' => 'کاربر حجم و روز را خودش انتخاب کند',
    'renewAccountState' => 'تمدید سرویس از داخل ربات',
    'configLinkState' => 'لینک کانفیگ زیر مشخصات سرویس',
    'subLinkState' => 'لینک ساب و صفحه مشخصات وب',
    'requirePhone' => 'قبل از خرید شماره تماس بگیرد',
    'agencyState' => 'دکمه درخواست نمایندگی',
    'cartToCartAutoAcceptState' => 'رسید کارت‌به‌کارت بعد از چند دقیقه خودکار تأیید شود',
];

handle_post(function ($a) {
    if ($a !== 'save') return;
    $st = bot_states();
    foreach (OV_SETTING_GROUPS as [, $items]) foreach ($items as [$f]) {
        if (!isset($_POST['seen'][$f])) continue;
        $st[$f] = !empty($_POST['on'][$f]) ? 'on' : 'off';
    }
    if (isset($_POST['remark'])) $st['remark'] = in_array($_POST['remark'], ['digits', 'manual'], true) ? $_POST['remark'] : 'idanddigits';
    if (isset($_POST['updateConnectionState'])) $st['updateConnectionState'] = $_POST['updateConnectionState'] === 'robot' ? 'robot' : 'site';
    if (isset($_POST['rewaredTime'])) $st['rewaredTime'] = (string)max(0, post_int('rewaredTime'));
    foreach (['exp_warnDays' => 30, 'exp_warnGB' => 50, 'exp_deleteDays' => 60] as $k => $max)
        if (isset($_POST[$k])) $st[$k] = (string)max(0, min($max, (float)en_num($_POST[$k])));
    if (isset($_POST['tgProxy'])) {
        $p = trim((string)$_POST['tgProxy']);
        if ($p !== '' && !preg_match('~^(socks5h?|socks4|https?)://[^\s]+:\d+$~i', $p)) throw new RuntimeException('قالب پروکسی درست نیست. مثال: socks5://1.2.3.4:1080');
        $st['tgProxy'] = $p;
    }
    if (isset($_POST['starsRate'])) {
        $st['starsRate'] = (string)max(0, post_int('starsRate'));
        $st['starsState'] = !empty($_POST['starsState']) && (int)$st['starsRate'] > 0 ? 'on' : 'off';
    }
    if (isset($_POST['cartToCartAutoAcceptType'])) $st['cartToCartAutoAcceptType'] = in_array($_POST['cartToCartAutoAcceptType'], ['0', '1', '2'], true) ? $_POST['cartToCartAutoAcceptType'] : '0';
    if (isset($_POST['cartToCartAutoAcceptTime'])) $st['cartToCartAutoAcceptTime'] = (string)max(1, post_int('cartToCartAutoAcceptTime', 10));
    if (isset($_POST['agencyPlanDiscount'])) $st['agencyPlanDiscount'] = $_POST['agencyPlanDiscount'] === 'on' ? 'on' : 'off';
    bot_states_save($st);
    flash('ok', 'تنظیمات ذخیره شد و همین حالا در ربات اعمال است.');
}, 'tab=' . rawurlencode($_POST['tab'] ?? ''));

$st = bot_states();
$groups = OV_SETTING_GROUPS;
$tabs = [];
foreach ($groups as $g => [$title, $items]) {
    $on = 0; foreach ($items as [$f]) if (ov_on($st, $f)) $on++;
    $tabs[$g] = preg_replace('/^\S+\s/u', '', $title) . ' <small>' . fa_num($on) . '/' . fa_num(count($items)) . '</small>';
}
$tabs['other'] = 'سایر';
$tab = isset($tabs[$_GET['tab'] ?? '']) ? $_GET['tab'] : array_key_first($tabs);
page_head('تنظیمات ربات');
?>
<main class="wrap">
<p class="muted small">این تنظیمات مستقیماً روی رفتار ربات اثر می‌گذارند و با منوی تنظیمات داخل ربات یکی هستند.</p>
<?= tabs_bar($tabs, $tab) ?>
<form class="card" method="post">
  <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="tab" value="<?= h($tab) ?>">
<?php if ($tab !== 'other'): [$title, $items] = $groups[$tab]; ?>
  <?= card_h(h($title)) ?>
  <div class="tgl-grid">
  <?php foreach ($items as [$f, $label]): ?>
    <label class="tgl-row"><span><b><?= h($label) ?></b><?php if (isset(BS_HINTS[$f])): ?><small><?= BS_HINTS[$f] ?></small><?php endif; ?></span>
      <input type="hidden" name="seen[<?= h($f) ?>]" value="1">
      <span class="switch"><input type="checkbox" name="on[<?= h($f) ?>]" value="1"<?= ov_on($st, $f) ? ' checked' : '' ?>><i></i></span></label>
  <?php endforeach; ?>
  </div>
  <?php if ($tab === 'users'): ?>
  <div class="form-grid mt"><label>تخفیف نمایندگی روی
    <select name="agencyPlanDiscount"><option value="off"<?= ($st['agencyPlanDiscount'] ?? '') !== 'on' ? ' selected' : '' ?>>سرور</option><option value="on"<?= ($st['agencyPlanDiscount'] ?? '') === 'on' ? ' selected' : '' ?>>پلن</option></select></label></div>
  <?php elseif ($tab === 'pay'): ?>
  <div class="form-grid mt">
    <label>تأیید خودکار برای
      <select name="cartToCartAutoAcceptType"><?php foreach (['0' => 'نمایندگان', '1' => 'کاربران عادی', '2' => 'همه'] as $k => $l): ?><option value="<?= $k ?>"<?= (string)($st['cartToCartAutoAcceptType'] ?? '0') === (string)$k ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
    <label>بعد از چند دقیقه<input name="cartToCartAutoAcceptTime" inputmode="numeric" dir="ltr" value="<?= h($st['cartToCartAutoAcceptTime'] ?? 10) ?>"></label>
  </div>
  <div class="card-h mt"><h2>⭐️ استارز تلگرام (شارژ کیف پول)</h2><p class="muted small">کاربر کیف پول را با استارز تلگرام شارژ می‌کند؛ استارزها در حساب ربات شما جمع می‌شود (BotFather ← Balance).</p></div>
  <div class="form-grid">
    <label class="tgl-row"><span><b>پرداخت با استارز</b><small>دکمه در صفحه شارژ کیف پول</small></span><span class="switch"><input type="checkbox" name="starsState" value="1"<?= ($st['starsState'] ?? '') === 'on' ? ' checked' : '' ?>><i></i></span></label>
    <label>ارزش هر استار (تومان)<input name="starsRate" inputmode="numeric" dir="ltr" value="<?= h($st['starsRate'] ?? '') ?>" placeholder="مثلاً 1500"></label>
  </div>
  <?php endif; ?>
<?php else: ?>
  <?= card_h('سایر تنظیمات') ?>
  <div class="form-grid">
    <label>نام کانفیگ‌ها (ریمارک)
      <select name="remark"><option value="idanddigits"<?= !in_array($st['remark'] ?? '', ['digits', 'manual'], true) ? ' selected' : '' ?>>آیدی + عدد تصادفی</option><option value="digits"<?= ($st['remark'] ?? '') === 'digits' ? ' selected' : '' ?>>عدد تصادفی ۵ رقمی</option><option value="manual"<?= ($st['remark'] ?? '') === 'manual' ? ' selected' : '' ?>>انتخاب توسط کاربر</option></select></label>
    <label>روش به‌روزرسانی لینک کانفیگ
      <select name="updateConnectionState"><option value="site"<?= ($st['updateConnectionState'] ?? '') !== 'robot' ? ' selected' : '' ?>>از روی سایت</option><option value="robot"<?= ($st['updateConnectionState'] ?? '') === 'robot' ? ' selected' : '' ?>>از روی ربات</option></select></label>
    <label>ارسال گزارش درآمد هر چند ساعت (۰ = خاموش)<input name="rewaredTime" inputmode="numeric" dir="ltr" value="<?= h($st['rewaredTime'] ?? 0) ?>"></label>
  </div>
  <div class="card-h mt"><h2>⏳ اتمام سرویس</h2><p class="muted small">پیام هشدار به کاربر و حذف خودکار سرویس‌های تمام‌شده.</p></div>
  <div class="form-grid">
    <label>هشدار وقتی کمتر از چند روز مانده<input name="exp_warnDays" inputmode="decimal" dir="ltr" value="<?= h($st['exp_warnDays'] ?? 1) ?>"></label>
    <label>هشدار وقتی کمتر از چند گیگ مانده<input name="exp_warnGB" inputmode="decimal" dir="ltr" value="<?= h($st['exp_warnGB'] ?? 1) ?>"></label>
    <label>حذف سرویس تمام‌شده بعد از چند روز (۰ = هرگز)<input name="exp_deleteDays" inputmode="numeric" dir="ltr" value="<?= h($st['exp_deleteDays'] ?? 2) ?>"></label>
  </div>
  <div class="card-h mt"><h2>🔌 پروکسی اتصال به تلگرام</h2><p class="muted small">فقط اگر سرور ربات به تلگرام دسترسی مستقیم ندارد. خالی = اتصال مستقیم. از داخل ربات (تنظیمات ← پروکسی) قبل از ذخیره تست هم می‌شود.</p></div>
  <label>آدرس پروکسی<input name="tgProxy" dir="ltr" value="<?= h($st['tgProxy'] ?? '') ?>" placeholder="socks5://user:pass@1.2.3.4:1080"></label>
<?php endif; ?>
  <div class="btn-row mt"><button class="btn primary">ذخیره همه تنظیمات</button></div>
</form>
</main>
<?php page_foot();
