<?php
/** Bot admins: who can open the management menu in the bot (and the web panel), with a permission for every section. */
require __DIR__ . '/includ/ui.php';

handle_post(function ($a) {
    global $admin;
    if (panel_admin_uid()) throw new RuntimeException('فقط مالک ربات ادمین‌ها و دسترسی‌ها را تغییر می‌دهد.');
    $all = json_decode((string)setting_get('ADMIN_PERMS', '{}'), true) ?: [];
    if ($a === 'add') {
        $uid = preg_replace('/\D/', '', en_num(post_str('uid', 20)));
        $u = q1("SELECT * FROM users WHERE userid=?", 's', $uid);
        if (!$u) throw new RuntimeException('این کاربر هنوز ربات را استارت نکرده است. اول ربات را استارت کند.');
        if ((string)$uid === (string)$admin) throw new RuntimeException('این آیدی مالک ربات است و همه دسترسی‌ها را دارد.');
        q("UPDATE users SET isAdmin=1 WHERE userid=?", 's', $uid);
        if (!empty($_POST['notify'])) bot_api('sendMessage', ['chat_id' => $uid, 'text' => "🛡 شما ادمین ربات شدید.\nبرای باز شدن منوی مدیریت، /start را بزنید."]);
        flash('ok', ($u['name'] ?: $uid) . ' ادمین شد.');
        back('#adm-' . $uid);
    }
    $uid = preg_replace('/\D/', '', post_str('id', 20));
    if ($a === 'perm') {
        $all = ov_perm_toggle($all, $uid, post_str('k', 20));
    } elseif ($a === 'pgroup') {
        $all = ov_perm_toggle($all, $uid, null, post_str('g', 20), !empty($_POST['on']));
    } elseif ($a === 'pall') {
        $all = ov_perm_store($all, $uid, !empty($_POST['on']) ? array_keys(ov_perm_flat()) : []);
    } elseif ($a === 'remove') {
        q("UPDATE users SET isAdmin=0 WHERE userid=?", 's', $uid);
        flash('ok', 'دسترسی ادمین برداشته شد.');
        back();
    } else return;
    setting_set('ADMIN_PERMS', json_encode($all));
    flash('ok', 'دسترسی‌ها ذخیره شد.');
    back('#adm-' . $uid);
});

$perms = json_decode((string)setting_get('ADMIN_PERMS', '{}'), true) ?: [];
$rows = q("SELECT * FROM users WHERE isAdmin=1 ORDER BY id");
$owner = q1("SELECT * FROM users WHERE userid=?", 's', (string)$admin);
$flat = ov_perm_flat();
$canEdit = !panel_admin_uid();
$pform = function ($action, $uid, array $extra, $inner, $class = '') use ($canEdit) {
    if (!$canEdit) return '<span class="' . $class . ' ro">' . $inner . '</span>';
    $h = '<form method="post">' . csrf_field() . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="id" value="' . h($uid) . '">';
    foreach ($extra as $k => $v) $h .= '<input type="hidden" name="' . $k . '" value="' . h($v) . '">';
    return $h . '<button class="' . $class . '">' . $inner . '</button></form>';
};
page_head('ادمین‌ها');
?>
<main class="wrap">
<section class="two adm-top">
  <?php if ($canEdit): ?>
  <form class="card" method="post">
    <?= csrf_field() ?><input type="hidden" name="action" value="add">
    <?= card_h('افزودن ادمین جدید', 'کاربر باید قبلاً ربات را استارت کرده باشد. بعد از افزودن، دسترسی‌های او را پایین همین صفحه تعیین کنید.') ?>
    <label>آیدی عددی کاربر<input name="uid" required inputmode="numeric" dir="ltr" placeholder="مثلاً 123456789"></label>
    <label class="check"><input type="checkbox" name="notify" value="1" checked> به کاربر اطلاع داده شود</label>
    <div class="btn-row mt"><button class="btn primary"><?= svg(ICONS['plus'], 16) ?> افزودن ادمین</button></div>
  </form>
  <?php endif; ?>
  <section class="card">
    <?= card_h('دسترسی‌ها چطور کار می‌کنند؟') ?>
    <ul class="muted small adm-help">
      <li>هر ادمین فقط بخش‌هایی را می‌بیند که برایش روشن است؛ <b>هم در ربات و هم در پنل وب</b>.</li>
      <li>«همه / هیچ‌کدام» کنار هر دسته، کل آن دسته را یکجا عوض می‌کند.</li>
      <li>برای ورود به پنل وب از داخل ربات، دسترسی «ورود به پنل وب» لازم است.</li>
      <li>مالک ربات همیشه همه دسترسی‌ها را دارد و فقط او دسترسی‌ها را تغییر می‌دهد.</li>
    </ul>
  </section>
</section>

<section class="card mt">
  <div class="adm-row owner"><div class="who"><span class="avatar">👑</span><div><b><?= h($owner['name'] ?? 'مالک ربات') ?></b><div class="muted small mono"><?= h($admin) ?></div></div></div>
    <span class="pill-badge on">مالک · همه دسترسی‌ها</span></div>
</section>

<?php foreach ($rows as $r): if ((string)$r['userid'] === (string)$admin) continue; $uid = (string)$r['userid']; $have = ov_perm_resolve($perms, $uid); $n = count($have); ?>
<section class="card mt adm" id="adm-<?= h($uid) ?>">
  <div class="adm-row">
    <a class="who" href="user.php?id=<?= h($uid) ?>"><span class="avatar"><?= h(mb_substr($r['name'] ?: '?', 0, 1)) ?></span><div><b><?= h($r['name'] ?: '—') ?></b>
      <div class="muted small mono"><?= h($uid) ?><?= $r['username'] && $r['username'] !== 'ندارد' ? ' · @' . h(ltrim($r['username'], '@')) : '' ?></div></div></a>
    <div class="adm-meter" style="--p:<?= round(100 * $n / count($flat)) ?>"><i></i><span><?= fa_num($n) ?> از <?= fa_num(count($flat)) ?> دسترسی</span></div>
    <div class="iacts">
      <?php if ($canEdit): ?>
      <?= $pform('pall', $uid, ['on' => 1], 'همه', 'btn ghost sm') ?>
      <?= $pform('pall', $uid, ['on' => 0], 'هیچ‌کدام', 'btn ghost sm') ?>
      <?= icon_btn('remove', $uid, 'trash', 'برداشتن ادمین', 'danger', 'دسترسی ادمین «' . ($r['name'] ?: $uid) . '» برداشته شود؟') ?>
      <?php endif; ?>
    </div>
  </div>
  <div class="pgroups">
  <?php foreach (OV_PERM_GROUPS as $g => [$title, $items]): $gn = count(array_intersect(array_keys($items), $have)); $full = $gn === count($items); ?>
    <div class="pgroup<?= $gn ? ' some' : '' ?><?= $full ? ' full' : '' ?>">
      <div class="pgroup-h"><b><?= $title ?></b><span class="muted small"><?= fa_num($gn) ?>/<?= fa_num(count($items)) ?></span>
        <?= $pform('pgroup', $uid, ['g' => $g, 'on' => $full ? 0 : 1], $full ? 'هیچ‌کدام' : 'همه', 'pgroup-all') ?></div>
      <div class="pchips">
      <?php foreach ($items as $k => $l): $on = in_array($k, $have, true); ?>
        <?= $pform('perm', $uid, ['k' => $k], '<i>' . ($on ? svg(ICONS['check'], 13) : '') . '</i>' . $l, 'pchip2' . ($on ? ' on' : '')) ?>
      <?php endforeach; ?>
      </div>
    </div>
  <?php endforeach; ?>
  </div>
</section>
<?php endforeach; ?>
<?php if (!array_filter($rows, fn($r) => (string)$r['userid'] !== (string)$admin)): ?><div class="card mt empty-card slim"><div class="empty-ico"><?= svg(ICONS['crown'], 24) ?></div><p>غیر از شما ادمین دیگری تعریف نشده.</p></div><?php endif; ?>
</main>
<?php page_foot();
