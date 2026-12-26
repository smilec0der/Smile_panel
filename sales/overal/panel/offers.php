<?php
/** v75: «تخفیف ویژه و شگفت‌انگیز» — per-plan offers like Okala: struck old price, percent badge, countdown, limited stock. */
require __DIR__ . '/includ/ui.php';
require_once __DIR__ . '/../settings/ov_offers.php';
ov_offers_schema();

handle_post(function ($a) {
    if ($a === 'add') {
        $pid = post_int('plan_id');
        $p = q1("SELECT id, price FROM server_plans WHERE id=? AND price>0", 'i', $pid);
        if (!$p) throw new RuntimeException('پلن را انتخاب کنید (پلن‌های رایگان تخفیف نمی‌گیرند).');
        $kind = post_str('kind', 8) === 'amazing' ? 'amazing' : 'normal';
        $pct = 0; $price = 0;
        if (post_str('mode', 6) === 'price') {
            $price = post_int('special');
            if ($price <= 0 || $price >= (int)$p['price']) throw new RuntimeException('قیمت ویژه باید کمتر از قیمت فعلی پلن (' . number_format($p['price']) . ' تومان) باشد.');
        } else {
            $pct = (float)post_str('percent', 6);
            if ($pct <= 0 || $pct >= 100) throw new RuntimeException('درصد تخفیف بین ۱ تا ۹۹ باشد.');
        }
        $tz = new DateTimeZone('Asia/Tehran');
        $start = time();
        if (post_str('when', 5) === 'later') {
            $d = DateTime::createFromFormat('Y-m-d\TH:i', post_str('starts', 20), $tz);
            if (!$d) throw new RuntimeException('زمان شروع را درست وارد کنید.');
            $start = $d->getTimestamp();
        }
        $hours = (float)post_str('hours', 8);
        $ends = $hours > 0 ? $start + (int)round($hours * 3600) : 0;
        if ($kind === 'amazing' && !$ends) throw new RuntimeException('پیشنهاد شگفت‌انگیز باید زمان پایان داشته باشد.');
        q("INSERT INTO plan_offers (plan_id, kind, percent, price, starts, ends, qty, label, active, created) VALUES (?,?,?,?,?,?,?,?,1,?)", 'isdiiiisi',
            $pid, $kind, $pct, $price, $start, $ends, max(0, post_int('qty')), post_str('label', 60), time());
        flash('ok', $kind === 'amazing' ? 'پیشنهاد شگفت‌انگیز ساخته شد.' : 'تخفیف ویژه ساخته شد.');
    } elseif ($a === 'toggle') {
        q("UPDATE plan_offers SET active=1-active WHERE id=?", 'i', post_int('id'));
        flash('ok', 'ذخیره شد.');
    } elseif ($a === 'end') {
        q("UPDATE plan_offers SET ends=? WHERE id=?", 'ii', time(), post_int('id'));
        flash('ok', 'پیشنهاد تمام شد.');
    } elseif ($a === 'delete') {
        q("DELETE FROM plan_offers WHERE id=?", 'i', post_int('id'));
        flash('ok', 'حذف شد.');
    }
});

$now = time();
$rows = q("SELECT o.*, p.title pt, p.price pp, p.volume pv, p.days pd, s.title st, s.flag sf FROM plan_offers o
           JOIN server_plans p ON p.id=o.plan_id LEFT JOIN server_info s ON s.id=p.server_id ORDER BY (o.active=1 AND (o.ends=0 OR o.ends>$now)) DESC, o.id DESC LIMIT 200");
$plans = q("SELECT p.id, p.title, p.price, s.title st, s.flag sf FROM server_plans p LEFT JOIN server_info s ON s.id=p.server_id WHERE p.active=1 AND p.price>0 ORDER BY s.id, p.price");
$state = function ($o) use ($now) {
    if (!(int)$o['active']) return ['متوقف', 'off'];
    if ((int)$o['starts'] > $now) return ['شروع ' . jd($o['starts'], 'm/d H:i'), 'wait'];
    if ((int)$o['ends'] && (int)$o['ends'] <= $now) return ['تمام شد', 'off'];
    $o['sold'] = ov_offer_sold_count($o);
    if ((int)$o['qty'] > 0 && $o['sold'] >= (int)$o['qty']) return ['فروش رفت', 'off'];
    return ['در حال اجرا', 'on'];
};
$live = 0; $amz = 0;
foreach ($rows as $o) if ($state($o)[1] === 'on') { $live++; if ($o['kind'] === 'amazing') $amz++; }
page_head('تخفیف ویژه و شگفت‌انگیز');
?>
<style>
.of-hero{display:flex;flex-wrap:wrap;gap:16px;align-items:center;justify-content:space-between;padding:22px;border-radius:22px;border:1px solid var(--line);
  background:radial-gradient(80% 140% at 100% 0,rgba(255,74,110,.20),transparent 60%),radial-gradient(70% 120% at 0 100%,rgba(255,176,32,.16),transparent 60%),var(--panel)}
.of-hero h2{margin:0 0 4px;font-size:20px}.of-hero p{margin:0;color:var(--muted);font-size:13px;max-width:560px;line-height:1.9}
.of-k{display:flex;gap:10px}.of-k div{padding:12px 16px;border-radius:16px;background:var(--panel2);text-align:center;min-width:96px}.of-k b{display:block;font-size:22px}.of-k span{font-size:12px;color:var(--muted)}
.of-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(300px,1fr));gap:14px;margin-top:16px}
.of-card{position:relative;border:1px solid var(--line);border-radius:20px;padding:16px;background:var(--panel);display:flex;flex-direction:column;gap:10px;overflow:hidden}
.of-card.amz{border-color:rgba(255,74,110,.45);background:linear-gradient(160deg,rgba(255,74,110,.10),transparent 45%),var(--panel)}
.of-card.dim{opacity:.55}
.of-badge{position:absolute;top:14px;left:14px;min-width:54px;height:54px;border-radius:50%;display:grid;place-items:center;font-weight:900;font-size:16px;color:#fff;background:linear-gradient(135deg,#FF4A6E,#FF8A3D);box-shadow:0 10px 24px -10px #FF4A6E}
.of-top{display:flex;align-items:center;gap:8px;font-size:12px;color:var(--muted)}.of-top .amz{color:#FF6B8B;font-weight:800}
.of-name{font-size:16px;font-weight:800;padding-inline-end:64px}
.of-price{display:flex;align-items:baseline;gap:10px}.of-price s{color:var(--muted);font-size:13px}.of-price b{font-size:20px;color:#3DDC97}
.of-bar{height:7px;border-radius:99px;background:var(--panel2);overflow:hidden}.of-bar i{display:block;height:100%;background:linear-gradient(90deg,#FF4A6E,#FFB020)}
.of-meta{display:flex;justify-content:space-between;font-size:12px;color:var(--muted)}
.of-timer{display:flex;gap:6px;direction:ltr;justify-content:flex-end}.of-timer span{min-width:34px;padding:5px 6px;border-radius:9px;background:#FF4A6E;color:#fff;text-align:center;font-weight:800;font-size:13px}
.of-acts{display:flex;gap:6px;flex-wrap:wrap}
.of-seg{display:flex;gap:6px;flex-wrap:wrap}.of-seg label{flex-direction:row!important;align-items:center;gap:6px;padding:9px 14px;border-radius:99px;border:1px solid var(--line);background:var(--panel2);cursor:pointer}
.of-seg label:has(input:checked){border-color:#FF4A6E;background:rgba(255,74,110,.14)}
</style>
<main class="wrap">
<section class="of-hero">
  <div><h2>⚡️ تخفیف ویژه و پیشنهاد شگفت‌انگیز</h2>
    <p>روی هر پلن تخفیف بگذارید؛ در ربات و مینی‌اپ قیمت قبلی خط می‌خورد و درصد تخفیف نشان داده می‌شود. «شگفت‌انگیز»ها بالای منوی خرید و صفحه اول مینی‌اپ با شمارش معکوس دیده می‌شوند و می‌توانند تعداد محدود داشته باشند.</p></div>
  <div class="of-k"><div><b><?= fa_num($live) ?></b><span>در حال اجرا</span></div><div><b><?= fa_num($amz) ?></b><span>شگفت‌انگیز</span></div></div>
</section>
<div class="toolbar-row" style="margin-top:14px"><span class="push"></span><button class="btn primary" type="button" onclick="openDlg('dlgOffer')">+ تخفیف تازه</button></div>
<?php if ($rows): ?>
<div class="of-grid">
<?php foreach ($rows as $o): [$sl, $sc] = $state($o); $pct = (int)round(ov_offer_pct($o, (int)$o['pp'])); $final = (int)($o['pp'] - floor($o['pp'] * $pct / 100));
      if ((int)$o['price'] > 0) $final = (int)$o['price'];
      $sold = ov_offer_sold_count($o); ?>
  <article class="of-card <?= $o['kind'] === 'amazing' ? 'amz' : '' ?> <?= $sc === 'off' ? 'dim' : '' ?>">
    <span class="of-badge"><?= fa_num($pct) ?>٪</span>
    <div class="of-top"><?= $o['kind'] === 'amazing' ? '<span class="amz">⚡️ شگفت‌انگیز</span>' : '<span>🔥 تخفیف ویژه</span>' ?> · <span class="pill-badge <?= $sc === 'on' ? 'on' : 'off' ?>"><?= h($sl) ?></span></div>
    <div class="of-name"><?= h(trim(($o['sf'] ?? '') . ' ' . ($o['st'] ?? ''))) ?> · <?= h($o['pt']) ?></div>
    <?php if ($o['label'] !== ''): ?><div class="muted small">🎯 <?= h($o['label']) ?></div><?php endif; ?>
    <div class="of-price"><b><?= money($final) ?> تومان</b><s><?= money($o['pp']) ?></s></div>
    <?php if ((int)$o['ends'] > $now && $sc === 'on'): ?><div class="of-timer" data-end="<?= (int)$o['ends'] ?>"><span>--</span><span>--</span><span>--</span></div><?php endif; ?>
    <?php if ((int)$o['qty'] > 0): ?>
      <div class="of-bar"><i style="width:<?= min(100, round($sold / max(1, (int)$o['qty']) * 100)) ?>%"></i></div>
      <div class="of-meta"><span><?= fa_num($sold) ?> فروخته شد</span><span><?= fa_num(max(0, (int)$o['qty'] - $sold)) ?> باقی مانده</span></div>
    <?php endif; ?>
    <div class="of-meta"><span>شروع: <?= jd($o['starts'], 'm/d H:i') ?></span><span>پایان: <?= (int)$o['ends'] ? jd($o['ends'], 'm/d H:i') : 'ندارد' ?></span></div>
    <form method="post" class="of-acts"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$o['id'] ?>">
      <button class="btn ghost sm" name="action" value="toggle"><?= (int)$o['active'] ? 'توقف' : 'فعال کردن' ?></button>
      <?php if ($sc === 'on'): ?><button class="btn ghost sm" name="action" value="end" onclick="return confirm('همین حالا تمام شود؟')">پایان</button><?php endif; ?>
      <button class="btn ghost sm" name="action" value="delete" onclick="return confirm('حذف شود؟')">حذف</button></form>
  </article>
<?php endforeach; ?>
</div>
<?php else: ?>
  <?= empty_state('هنوز تخفیفی روی پلن‌ها نگذاشته‌اید.', '+ تخفیف تازه', 'dlgOffer') ?>
<?php endif; ?>
</main>
<dialog class="sheet mini" id="dlgOffer">
  <form method="post" class="mini-body"><?= csrf_field() ?><input type="hidden" name="action" value="add">
    <h3>تخفیف تازه</h3>
    <div class="grid">
      <label class="full">پلن<select name="plan_id" required><option value="">انتخاب کنید…</option>
        <?php foreach ($plans as $p): ?><option value="<?= (int)$p['id'] ?>"><?= h(trim($p['sf'] . ' ' . $p['st']) . ' · ' . $p['title'] . ' · ' . number_format($p['price']) . ' تومان') ?></option><?php endforeach; ?></select></label>
      <div class="full"><span class="muted small">نوع</span><div class="of-seg" style="margin-top:6px">
        <label><input type="radio" name="kind" value="normal" checked> 🔥 تخفیف ویژه</label><label><input type="radio" name="kind" value="amazing"> ⚡️ شگفت‌انگیز (با شمارش معکوس)</label></div></div>
      <div class="full"><span class="muted small">مقدار تخفیف</span><div class="of-seg" style="margin-top:6px">
        <label><input type="radio" name="mode" value="pct" checked onchange="ofm()"> درصد</label><label><input type="radio" name="mode" value="price" onchange="ofm()"> قیمت ویژه</label></div></div>
      <label id="ofPct">درصد تخفیف<input name="percent" inputmode="decimal" dir="ltr" placeholder="25"></label>
      <label id="ofPrice" hidden>قیمت ویژه (تومان)<input name="special" inputmode="numeric" dir="ltr" placeholder="150000"></label>
      <label>مدت (ساعت، ۰ = بدون پایان)<input name="hours" inputmode="decimal" dir="ltr" value="24"></label>
      <label>تعداد (۰ = نامحدود)<input name="qty" inputmode="numeric" dir="ltr" value="0"></label>
      <div class="full"><span class="muted small">شروع</span><div class="of-seg" style="margin-top:6px">
        <label><input type="radio" name="when" value="now" checked onchange="document.getElementById('ofStart').hidden=true"> همین الان</label>
        <label><input type="radio" name="when" value="later" onchange="document.getElementById('ofStart').hidden=false"> زمان دیگر</label></div></div>
      <label class="full" id="ofStart" hidden>زمان شروع (به وقت ایران)<input type="datetime-local" name="starts" dir="ltr" value="<?= (new DateTime('+1 hour', new DateTimeZone('Asia/Tehran')))->format('Y-m-d\TH:00') ?>"></label>
      <label class="full">برچسب کوتاه (اختیاری)<input name="label" maxlength="60" placeholder="مثلاً: ویژه شب یلدا"></label>
    </div>
    <div class="btn-row"><button class="btn primary">ساخت</button><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">انصراف</button></div>
  </form>
</dialog>
<script>
function ofm(){var p=document.querySelector('[name=mode]:checked').value==='price';document.getElementById('ofPct').hidden=p;document.getElementById('ofPrice').hidden=!p;}
(function(){var fa=function(n){return String(n).padStart(2,'0').replace(/\d/g,function(d){return '۰۱۲۳۴۵۶۷۸۹'[d];});};
 function tick(){var now=Date.now()/1000;document.querySelectorAll('.of-timer').forEach(function(t){var s=Math.max(0,+t.dataset.end-now),h=Math.floor(s/3600),m=Math.floor(s%3600/60),x=Math.floor(s%60),sp=t.children;
  sp[0].textContent=fa(h);sp[1].textContent=fa(m);sp[2].textContent=fa(x);});}
 tick();setInterval(tick,1000);})();
</script>
<?php page_foot();
