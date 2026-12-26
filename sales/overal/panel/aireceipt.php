<?php
/** v75: «تأیید هوشمند رسید» — AI reads card-to-card receipts and approves the ones that match. */
require __DIR__ . '/includ/ui.php';
require_once __DIR__ . '/../settings/ov_offers.php';     // ov_q / ov_setting for the panel
require_once __DIR__ . '/../settings/ov_aireceipt.php';
ov_air_schema();

$test = null;
// the test shows its answer on this page, so it is handled here and not redirected
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'test') {
    try { csrf_check(); $test = ov_air_test(); } catch (Throwable $e) { $test = ['err' => $e->getMessage()]; }
}
function ov_air_test()
{
    if (empty($_FILES['img']['tmp_name']) || !is_uploaded_file($_FILES['img']['tmp_name'])) throw new RuntimeException('عکس یک رسید را انتخاب کنید.');
    if ($_FILES['img']['size'] > 8 * 1024 * 1024) throw new RuntimeException('عکس بزرگ‌تر از ۸ مگابایت است.');
    $img = file_get_contents($_FILES['img']['tmp_name']);
    if (!@getimagesizefromstring($img)) throw new RuntimeException('فایل عکس نیست.');
    $amount = post_int('amount');
    $t0 = microtime(true);
    $ans = ov_air_ask($img, $amount > 0 ? 'The invoice amount is ' . $amount . ' toman (' . ($amount * 10) . ' rial).' : '');
    [$pass, $L] = ov_air_check($ans, $amount, time());
    return ['pass' => $pass, 'lines' => $L, 'ans' => $ans, 'sec' => round(microtime(true) - $t0, 1)];
}
if ($test === null) handle_post(function ($a) {
    $c = ov_air_cfg();
    if ($a === 'save') {
        $prov = post_str('provider', 20);
        if (!isset(OV_AIR_PROVIDERS[$prov])) $prov = 'custom';
        $base = trim(post_str('base', 200));
        if ($base !== '' && !preg_match('#^https://[^\s]+$#', $base)) throw new RuntimeException('آدرس API باید با https:// شروع شود.');
        if ($prov === 'custom' && $base === '') throw new RuntimeException('برای سرویس دیگر، آدرس API را بنویسید.');
        $key = trim((string)($_POST['key'] ?? ''));
        $c = array_replace($c, [
            'on' => !empty($_POST['on']) ? 1 : 0, 'provider' => $prov, 'base' => $base, 'model' => trim(post_str('model', 80)),
            'key' => $key !== '' ? $key : $c['key'], 'auto' => !empty($_POST['auto']) ? 1 : 0,
            'max_age' => max(1, min(720, post_int('max_age', 24))), 'tol' => max(0, post_int('tol', 0)), 'conf' => max(30, min(100, post_int('conf', 80))),
            'card' => !empty($_POST['card']) ? 1 : 0, 'track' => !empty($_POST['track']) ? 1 : 0,
            'kinds' => ['buy' => !empty($_POST['k_buy']) ? 1 : 0, 'wallet' => !empty($_POST['k_wallet']) ? 1 : 0, 'renew' => !empty($_POST['k_renew']) ? 1 : 0, 'extend' => !empty($_POST['k_extend']) ? 1 : 0],
        ]);
        if ($c['on'] && trim((string)$c['key']) === '') throw new RuntimeException('کلید API را وارد کنید.');
        ov_setting_put('AI_RECEIPT', json_encode($c, JSON_UNESCAPED_UNICODE));
        flash('ok', 'ذخیره شد.');
    } elseif ($a === 'retry') {
        q("UPDATE ai_receipts SET state='queued', created=? WHERE id=? AND state IN ('error','review')", 'ii', time() - 120, post_int('id'));
        flash('ok', 'دوباره در صف بررسی قرار گرفت (تا یک دقیقه دیگر).');
    }
});

$c = ov_air_cfg();
[$base, $model] = ov_air_endpoint($c);
$day = time() - 86400 * 30;
$st = [];
foreach (q("SELECT state, COUNT(*) n FROM ai_receipts WHERE created>? GROUP BY state", 'i', $day) as $r) $st[$r['state']] = (int)$r['n'];
$all = array_sum($st);
$auto = (int)($st['approved'] ?? 0);
$log = q("SELECT * FROM ai_receipts ORDER BY id DESC LIMIT 40");
$kindName = ['buy' => 'خرید', 'wallet' => 'کیف پول', 'renew' => 'تمدید', 'extend' => 'افزایش'];
$stateName = ['queued' => ['در صف', 'wait'], 'running' => ['در حال بررسی', 'wait'], 'approved' => ['تأیید خودکار', 'on'], 'ok' => ['درست (تأیید دستی)', 'on'],
              'review' => ['نیاز به بررسی', 'warn'], 'error' => ['خطا', 'off'], 'skip' => ['قبلاً بررسی شده', 'off']];
page_head('تأیید هوشمند رسید');
?>
<style>
.ai-hero{display:grid;grid-template-columns:1fr auto;gap:18px;align-items:center;padding:22px;border-radius:22px;border:1px solid var(--line);
  background:radial-gradient(70% 140% at 100% 0,rgba(92,240,255,.16),transparent 60%),radial-gradient(60% 120% at 0 100%,rgba(139,108,255,.18),transparent 60%),var(--panel)}
.ai-hero h2{margin:0 0 6px;font-size:20px}.ai-hero p{margin:0;color:var(--muted);font-size:13px;line-height:1.9;max-width:620px}
.ai-k{display:flex;gap:10px}.ai-k div{padding:12px 16px;border-radius:16px;background:var(--panel2);text-align:center;min-width:92px}.ai-k b{display:block;font-size:22px}.ai-k span{font-size:12px;color:var(--muted)}
.ai-flow{display:flex;flex-wrap:wrap;gap:8px;margin-top:14px;font-size:12px}.ai-flow span{padding:6px 12px;border-radius:99px;background:var(--panel2);border:1px solid var(--line)}
.ai-cols{display:grid;grid-template-columns:minmax(0,1.25fr) minmax(0,1fr);gap:14px;margin-top:14px}
@media (max-width:900px){.ai-cols,.ai-hero{grid-template-columns:1fr}}
.ai-res{border-radius:16px;padding:14px;margin-top:12px;border:1px solid var(--line);background:var(--panel2)}
.ai-res.pass{border-color:rgba(61,220,151,.5)}.ai-res.fail{border-color:rgba(255,107,107,.5)}
.ai-res ul{list-style:none;margin:8px 0 0;padding:0;display:grid;gap:6px;font-size:13px}
.ai-res pre{direction:ltr;text-align:left;font-size:11px;max-height:220px;overflow:auto;background:var(--panel);padding:10px;border-radius:10px;margin:10px 0 0}
.ai-log td{font-size:13px;vertical-align:top}.ai-log .notes{font-size:12px;color:var(--muted);max-width:420px}
.pill-badge.warn{background:rgba(255,176,32,.16);color:#FFB020}.pill-badge.wait{background:rgba(92,240,255,.14);color:#5CF0FF}
</style>
<main class="wrap">
<section class="ai-hero">
  <div>
    <h2>🤖 تأیید هوشمند رسید کارت به کارت</h2>
    <p>عکس رسیدی که مشتری می‌فرستد را هوش مصنوعی می‌خواند — از هر بانک و هر اپلیکیشن (همراه بانک، ۷۲۴، آپ، بله، بلو، خودپرداز، کارت‌خوان). مبلغ، کارت مقصد، شماره پیگیری و زمان واریز با فاکتور و کارت‌های شما مقایسه می‌شود؛ اگر همه درست باشد پرداخت خودش تأیید می‌شود، وگرنه رسید با توضیح هوش مصنوعی برای شما می‌ماند.</p>
    <div class="ai-flow"><span>📸 رسید مشتری</span><span>🧠 خواندن رسید</span><span>💰 مبلغ</span><span>💳 کارت مقصد</span><span>🔁 پیگیری تکراری نباشد</span><span>🕐 تازه باشد</span><span>✅ تأیید خودکار</span></div>
  </div>
  <div class="ai-k">
    <div><b><?= $c['on'] ? '🟢' : '⚪️' ?></b><span><?= $c['on'] ? 'روشن' : 'خاموش' ?></span></div>
    <div><b><?= fa_num($all) ?></b><span>رسید (۳۰ روز)</span></div>
    <div><b><?= $all ? fa_num(round($auto / $all * 100)) . '٪' : '—' ?></b><span>تأیید خودکار</span></div>
  </div>
</section>

<div class="ai-cols">
<section class="card">
  <?= card_h('تنظیمات', 'هر سرویس سازگار با OpenAI که عکس می‌فهمد کار می‌کند. کلید فقط در دیتابیس ربات شما ذخیره می‌شود.') ?>
  <form method="post" class="grid" autocomplete="off"><?= csrf_field() ?><input type="hidden" name="action" value="save">
    <label class="switch-row full"><span><b>تأیید هوشمند روشن باشد</b><small>هر رسید کارت به کارت بلافاصله بررسی می‌شود</small></span><span class="switch"><input type="checkbox" name="on" value="1" <?= $c['on'] ? 'checked' : '' ?>><i></i></span></label>
    <label class="full">سرویس هوش مصنوعی<select name="provider" id="aiProv" onchange="aiP()">
      <?php foreach (OV_AIR_PROVIDERS as $k => $p): ?><option value="<?= h($k) ?>" data-base="<?= h($p[1]) ?>" data-model="<?= h($p[2]) ?>" <?= $c['provider'] === $k ? 'selected' : '' ?>><?= h($p[0]) ?></option><?php endforeach; ?>
    </select></label>
    <label>آدرس API<input name="base" id="aiBase" dir="ltr" value="<?= h($c['base']) ?>" placeholder="<?= h($base) ?>"></label>
    <label>مدل (باید عکس بفهمد)<input name="model" id="aiModel" dir="ltr" value="<?= h($c['model']) ?>" placeholder="<?= h($model) ?>"></label>
    <label class="full">کلید API<input name="key" type="password" dir="ltr" placeholder="<?= $c['key'] !== '' ? 'ذخیره شده (…' . h(substr($c['key'], -4)) . ') — برای تغییر بنویسید' : 'sk-…' ?>"></label>
    <label class="switch-row full"><span><b>تأیید خودکار</b><small>خاموش باشد: فقط گزارش هوش مصنوعی زیر رسید می‌آید و تأیید با شماست</small></span><span class="switch"><input type="checkbox" name="auto" value="1" <?= $c['auto'] ? 'checked' : '' ?>><i></i></span></label>
    <label class="switch-row"><span><b>کارت مقصد بررسی شود</b><small>با کارت‌های ثبت‌شده شما</small></span><span class="switch"><input type="checkbox" name="card" value="1" <?= $c['card'] ? 'checked' : '' ?>><i></i></span></label>
    <label class="switch-row"><span><b>شماره پیگیری لازم است</b><small>هر شماره فقط یک بار</small></span><span class="switch"><input type="checkbox" name="track" value="1" <?= $c['track'] ? 'checked' : '' ?>><i></i></span></label>
    <label>رسید تا چند ساعت قبل قبول شود<input name="max_age" inputmode="numeric" dir="ltr" value="<?= (int)$c['max_age'] ?>"></label>
    <label>اختلاف مجاز مبلغ (تومان)<input name="tol" inputmode="numeric" dir="ltr" value="<?= (int)$c['tol'] ?>"></label>
    <label>حداقل اطمینان (٪)<input name="conf" inputmode="numeric" dir="ltr" value="<?= (int)$c['conf'] ?>"></label>
    <div class="full"><span class="muted small">برای کدام پرداخت‌ها</span><div class="chips" style="display:flex;gap:14px;flex-wrap:wrap;margin-top:8px">
      <?php foreach (['buy' => 'خرید سرویس', 'wallet' => 'شارژ کیف پول', 'renew' => 'تمدید', 'extend' => 'افزایش حجم و زمان'] as $k => $l): ?>
        <label style="flex-direction:row;align-items:center;gap:6px;white-space:nowrap"><input type="checkbox" name="k_<?= $k ?>" value="1" <?= !empty($c['kinds'][$k]) ? 'checked' : '' ?>> <?= $l ?></label>
      <?php endforeach; ?></div></div>
    <div class="btn-row full"><button class="btn primary">ذخیره</button></div>
  </form>
</section>

<section class="card">
  <?= card_h('امتحان با یک رسید', 'یک عکس رسید و مبلغ فاکتور را بدهید تا ببینید هوش مصنوعی چه می‌خواند. چیزی تأیید نمی‌شود.') ?>
  <form method="post" enctype="multipart/form-data" class="grid"><?= csrf_field() ?><input type="hidden" name="action" value="test">
    <label class="full">عکس رسید<input type="file" name="img" accept="image/*" required></label>
    <label class="full">مبلغ فاکتور (تومان)<input name="amount" inputmode="numeric" dir="ltr" oninput="fmtMoney(this)" placeholder="250,000"></label>
    <div class="btn-row full"><button class="btn primary" <?= $c['key'] === '' ? 'disabled title="اول کلید API را ذخیره کنید"' : '' ?>>بررسی رسید</button></div>
  </form>
  <?php if (!empty($test['err'])): ?><div class="ai-res fail">⚠️ <?= h($test['err']) ?></div><?php elseif ($test): ?>
    <div class="ai-res <?= $test['pass'] ? 'pass' : 'fail' ?>">
      <b><?= $test['pass'] ? '✅ این رسید تأیید خودکار می‌شد' : '⚠️ این رسید برای بررسی شما می‌ماند' ?></b> <span class="muted small">· <?= fa_num($test['sec']) ?> ثانیه</span>
      <ul><?php foreach ($test['lines'] as [$ok, $t]): ?><li><?= $ok === true ? '✅' : ($ok === false ? '❌' : '▫️') ?> <?= h($t) ?></li><?php endforeach; ?>
        <?php if (!empty($test['ans']['bank'])): ?><li>🏦 <?= h($test['ans']['bank']) ?></li><?php endif; ?>
        <?php if (!empty($test['ans']['notes'])): ?><li>📝 <?= h($test['ans']['notes']) ?></li><?php endif; ?></ul>
      <details><summary class="muted small" style="margin-top:8px;cursor:pointer">پاسخ کامل</summary><pre><?= hs(json_encode($test['ans'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) ?></pre></details>
    </div>
  <?php endif; ?>
</section>
</div>

<section class="card" style="margin-top:14px">
  <?= card_h('رسیدهای اخیر') ?>
  <?php if ($log): ?>
  <div class="table-wrap"><table class="ai-log"><thead><tr><th>زمان</th><th>کاربر</th><th>نوع</th><th>مبلغ</th><th>نتیجه</th><th>جزئیات</th><th></th></tr></thead><tbody>
  <?php foreach ($log as $r): [$sl, $sc] = $stateName[$r['state']] ?? [$r['state'], 'off']; $notes = json_decode((string)$r['notes'], true); ?>
    <tr><td><?= jd($r['created'], 'm/d H:i') ?></td><td dir="ltr"><?= h($r['user_id']) ?></td><td><?= h($kindName[$r['kind']] ?? $r['kind']) ?></td><td><?= money($r['amount']) ?></td>
      <td><span class="pill-badge <?= $sc ?>"><?= h($sl) ?></span></td>
      <td class="notes"><?php if (is_array($notes)) { foreach ($notes as $n) if (is_array($n) && $n[0] !== true) echo ($n[0] === false ? '❌ ' : '▫️ ') . h($n[1]) . '<br>'; if ($r['track'] !== '') echo '🔎 ' . h($r['track']); } else echo h((string)$r['notes']); ?></td>
      <td><?php if (in_array($r['state'], ['error', 'review'], true)): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="retry"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn ghost sm">بررسی دوباره</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?>
  </tbody></table></div>
  <?php else: ?><p class="muted">هنوز رسیدی بررسی نشده.</p><?php endif; ?>
</section>
</main>
<script>
function aiP(){var o=document.getElementById('aiProv').selectedOptions[0];document.getElementById('aiBase').placeholder=o.dataset.base||'https://…/v1';document.getElementById('aiModel').placeholder=o.dataset.model||'model';}
</script>
<?php page_foot();
