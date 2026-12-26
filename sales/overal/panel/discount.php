<?php
require __DIR__ . '/includ/ui.php';

handle_post(function ($a) {
    if ($a === 'add') {
        $code = preg_replace('/[^A-Za-z0-9_-]/', '', post_str('code', 40));
        if ($code === '') $code = substr(str_shuffle('ABCDEFGHJKLMNPQRSTUVWXYZ23456789'), 0, 8);
        if (q1("SELECT id FROM discounts WHERE hash_id=?", 's', $code)) throw new RuntimeException('این کد قبلاً ساخته شده.');
        $type = ($_POST['type'] ?? '') === 'percent' ? 'percent' : 'amount';
        $amount = post_int('amount');
        if ($amount <= 0 || ($type === 'percent' && $amount > 100)) throw new RuntimeException('مقدار تخفیف نامعتبر است.');
        $days = post_int('days');
        $expire = $days > 0 ? time() + $days * 86400 : 0;
        $count = post_int('count'); $count = $count > 0 ? $count : -1;
        $canUse = post_int('can_use'); $canUse = $canUse > 0 ? $canUse : -1;
        q("INSERT INTO discounts (hash_id, type, amount, expire_date, expire_count, can_use) VALUES (?,?,?,?,?,?)", 'ssiiii', $code, $type, $amount, $expire, $count, $canUse);
        flash('ok', "کد تخفیف {$code} ساخته شد.");
    } elseif ($a === 'delete') {
        q("DELETE FROM discounts WHERE id=?", 'i', post_int('id'));
        flash('ok', 'کد تخفیف حذف شد.');
    }
});

$rows = q("SELECT * FROM discounts ORDER BY id DESC");
page_head('کد تخفیف');
?>
<main class="wrap">
<div class="toolbar-row"><span class="push"></span><button class="btn primary" type="button" onclick="openDlg('dlgDisc')">+ کد تخفیف جدید</button></div>
<?php if ($rows): ?>
<section class="card table-card">
  <table class="table">
    <thead><tr><th>کد</th><th>تخفیف</th><th>انقضا</th><th>تعداد باقی‌مانده</th><th>هر کاربر</th><th>استفاده شده</th><th>وضعیت</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $d):
        $used = $d['used_by'] ? count(array_filter(explode(',', $d['used_by']))) : 0;
        $expired = ($d['expire_date'] && $d['expire_date'] < time()) || (int)$d['expire_count'] === 0; ?>
      <tr>
        <td><b class="mono" style="color:#9ff3e5"><?= h($d['hash_id']) ?></b></td>
        <td><b><?= $d['type'] === 'percent' ? fa_num($d['amount']) . '٪' : money($d['amount']) . ' تومان' ?></b></td>
        <td class="muted small"><?= $d['expire_date'] ? jd($d['expire_date']) : 'نامحدود' ?></td>
        <td><?= (int)$d['expire_count'] < 0 ? 'نامحدود' : fa_num($d['expire_count']) ?></td>
        <td><?= (int)$d['can_use'] < 0 ? 'نامحدود' : fa_num($d['can_use']) . ' بار' ?></td>
        <td><?= fa_num($used) ?></td>
        <td><span class="pill-badge <?= $expired ? 'off' : 'on' ?>"><?= $expired ? 'تمام شده' : 'فعال' ?></span></td>
        <td><div class="iacts"><?= icon_btn('delete', $d['id'], 'trash', 'حذف', 'danger', 'کد تخفیف حذف شود؟') ?></div></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>
</section>
<?php else: ?>
  <?= empty_state('هنوز کد تخفیفی نساخته‌اید.', '+ کد تخفیف جدید', 'dlgDisc') ?>
<?php endif; ?>
</main>
<dialog class="sheet mini" id="dlgDisc">
  <form method="post" class="mini-body">
    <?= csrf_field() ?><input type="hidden" name="action" value="add">
    <h3>کد تخفیف جدید</h3>
    <div class="grid">
      <label class="full">کد (خالی = ساخت خودکار)<input name="code" dir="ltr" placeholder="YALDA1405" maxlength="40"></label>
      <label>نوع<select name="type"><option value="percent">درصدی</option><option value="amount">مبلغ ثابت</option></select></label>
      <label>مقدار<input name="amount" required inputmode="numeric" dir="ltr" placeholder="مثلاً 20"></label>
      <label>مدت اعتبار (روز، ۰ = نامحدود)<input name="days" inputmode="numeric" dir="ltr" value="0"></label>
      <label>تعداد کل استفاده (۰ = نامحدود)<input name="count" inputmode="numeric" dir="ltr" value="0"></label>
      <label class="full">تعداد استفاده هر کاربر (۰ = نامحدود)<input name="can_use" inputmode="numeric" dir="ltr" value="1"></label>
    </div>
    <div class="btn-row"><button class="btn primary">ساخت کد</button><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">انصراف</button></div>
  </form>
</dialog>
<?php page_foot();
