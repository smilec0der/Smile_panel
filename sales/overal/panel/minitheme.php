<?php
/** v75: «تم مینی‌اپ» — ready themes with mini previews, background effect, card style, corners, day/night, and a live preview that changes before saving. */
require __DIR__ . '/includ/ui.php';
require_once __DIR__ . '/../settings/ov_miniui.php';

$cfg = ov_mini_ui(json_decode((string)setting_get('MINI_UI', '{}'), true) ?: []);
handle_post(function ($a) use ($cfg) {
    if ($a !== 'save') return;
    $c = $cfg;
    $c['theme'] = post_str('theme', 12); $c['c1'] = post_str('c1', 7); $c['c2'] = post_str('c2', 7); $c['mode'] = post_str('mode', 6);
    $c['bgfx'] = post_str('bgfx', 10); $c['cards'] = post_str('cards', 10); $c['radius'] = post_str('radius', 10);
    $c['fx'] = [];
    foreach (OV_MINI_FX as $k => $_) $c['fx'][$k] = !empty($_POST['fx'][$k]) ? 1 : 0;
    setting_set('MINI_UI', json_encode(ov_mini_ui($c), JSON_UNESCAPED_UNICODE));
    flash('ok', 'تم مینی‌اپ ذخیره شد؛ کاربرها دفعه بعد که مینی‌اپ را باز کنند، تم تازه را می‌بینند.');
});
$base = rtrim(tenant_bot_url(OVERAL_TENANT_ID), '/') . '/settings/miniapp.php';
$pv = hash_hmac('sha256', 'mini-preview|' . floor(time() / 86400), (string)($GLOBALS['__overalTenant']['webhook_secret'] ?? ''));
$pick = function ($name, array $opts, $cur) {
    $o = '';
    foreach ($opts as $k => $l) $o .= '<label><input type="radio" name="' . $name . '" value="' . h($k) . '" ' . ($cur === $k ? 'checked' : '') . '><span>' . h($l) . '</span></label>';
    return '<div class="mu-seg">' . $o . '</div>';
};
page_head('تم مینی‌اپ');
?>
<style>
.mt-gal{display:grid;grid-template-columns:repeat(auto-fill,minmax(128px,1fr));gap:12px}
.mt-t{position:relative;margin:0;cursor:pointer;display:flex;flex-direction:column;gap:8px;align-items:center;font-size:13px;font-weight:700}
.mt-t input{position:absolute;opacity:0;width:1px;height:1px}
.mt-ph{width:100%;aspect-ratio:.8;border-radius:18px;padding:9px;background:var(--bg);position:relative;overflow:hidden;border:2px solid transparent;transition:transform .15s,border-color .15s;box-shadow:0 14px 30px -18px rgba(0,0,0,.6)}
.mt-ph:before{content:"";position:absolute;inset:-30% -40% auto;height:70%;background:radial-gradient(closest-side,color-mix(in srgb,var(--c1) 45%,transparent),transparent 70%)}
.mt-t:hover .mt-ph{transform:translateY(-3px)}
.mt-t:has(input:checked) .mt-ph{border-color:var(--c2);box-shadow:0 0 0 4px color-mix(in srgb,var(--c2) 25%,transparent),0 14px 30px -18px rgba(0,0,0,.6)}
.mt-t:has(input:checked) b:after{content:" ✓";color:var(--acc,#7b5cff)}
.mt-ph i{position:relative;display:block;border-radius:8px}
.mt-ph .h{width:46%;height:7px;background:rgba(255,255,255,.55);margin:4px 0 8px auto}
.mt-ph .s{height:30%;background:linear-gradient(120deg,var(--c1),var(--c2))}
.mt-ph .r{display:grid!important;grid-template-columns:1fr 1fr;gap:5px;margin-top:6px;background:none!important}
.mt-ph .r u{height:24px;border-radius:7px;background:rgba(255,255,255,.09);display:block}
.mt-ph .n{position:absolute!important;inset:auto 9px 9px;height:13px;background:rgba(255,255,255,.12)}
.mt-ph .n:after{content:"";position:absolute;left:50%;top:-5px;width:15px;height:15px;transform:translateX(-50%) rotate(45deg);border-radius:5px;background:linear-gradient(120deg,var(--c1),var(--c2))}
.mt-opts{display:grid;gap:16px}
.mt-opts .lbl{font-size:13px;font-weight:700;margin-bottom:8px;display:block}
.mt-opts .mu-seg{flex-wrap:wrap}
.mt-col{display:flex;gap:12px;flex-wrap:wrap}
.mt-col label{display:flex;align-items:center;gap:8px;margin:0}
.mt-col input[type=color]{width:44px;height:34px;border:0;background:none;padding:0;cursor:pointer}
.mt-fx{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:8px}
.mt-f{position:relative;display:flex;align-items:center;gap:10px;margin:0;padding:11px 12px;border-radius:14px;border:1px solid var(--line);background:var(--panel2);cursor:pointer;font-size:13px}
.mt-f input{position:absolute;opacity:0;width:1px;height:1px}
.mt-f .sw2{width:38px;height:22px;border-radius:99px;background:rgba(127,127,127,.35);position:relative;flex:none;transition:.2s}
.mt-f .sw2:after{content:"";position:absolute;top:3px;right:3px;width:16px;height:16px;border-radius:50%;background:#fff;transition:.2s}
.mt-f:has(input:checked){border-color:var(--acc,#7b5cff)}
.mt-f:has(input:checked) .sw2{background:var(--acc,#7b5cff)}.mt-f:has(input:checked) .sw2:after{right:19px}
.mt-bar{position:sticky;bottom:12px;display:flex;align-items:center;gap:12px;margin-top:16px;padding:12px 16px;border-radius:16px;background:var(--panel);border:1px solid var(--line);box-shadow:0 14px 40px -20px rgba(0,0,0,.6);z-index:3}
</style>
<main class="wrap mu">
<div class="mu-grid">
<div class="mu-main">
<form method="post" id="mtForm"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<section class="card">
  <?= card_h('تم‌های آماده', 'روی هر تم بزنید؛ پیش‌نمایش کنار صفحه همان لحظه عوض می‌شود. تا «ذخیره» را نزنید، کاربرها چیزی نمی‌بینند.') ?>
  <div class="mt-gal">
  <?php foreach (OV_MINI_THEMES as $k => [$tn, $bg, $c1, $c2]): ?>
    <label class="mt-t"><input type="radio" name="theme" value="<?= h($k) ?>" <?= $cfg['theme'] === $k ? 'checked' : '' ?>>
      <span class="mt-ph" style="--bg:<?= $bg ?>;--c1:<?= $c1 ?>;--c2:<?= $c2 ?>"><i class="h"></i><i class="s"></i><i class="r"><u></u><u></u><u></u><u></u></i><i class="n"></i></span><b><?= h($tn) ?></b></label>
  <?php endforeach; ?>
    <label class="mt-t"><input type="radio" name="theme" value="custom" <?= $cfg['theme'] === 'custom' ? 'checked' : '' ?>>
      <span class="mt-ph" id="mtCustom" style="--bg:#151530;--c1:<?= h($cfg['c1']) ?>;--c2:<?= h($cfg['c2']) ?>"><i class="h"></i><i class="s"></i><i class="r"><u></u><u></u><u></u><u></u></i><i class="n"></i></span><b>رنگ دلخواه</b></label>
  </div>
  <div class="mt-col mt">
    <label>رنگ اول <input type="color" name="c1" value="<?= h($cfg['c1']) ?>"></label>
    <label>رنگ دوم <input type="color" name="c2" value="<?= h($cfg['c2']) ?>"></label>
    <span class="muted small">با تغییر رنگ، «رنگ دلخواه» انتخاب می‌شود.</span>
  </div>
</section>
<section class="card mt">
  <?= card_h('حال و هوا') ?>
  <div class="mt-opts">
    <div><span class="lbl">پس‌زمینه</span><?= $pick('bgfx', OV_MINI_BGFX, $cfg['bgfx']) ?></div>
    <div><span class="lbl">افکت‌های نور <small class="muted">(هر چندتا که بخواهید)</small></span><div class="mt-fx">
      <?php foreach (OV_MINI_FX as $k => $l): ?><label class="mt-f"><input type="checkbox" name="fx[<?= $k ?>]" value="1" <?= !empty($cfg['fx'][$k]) ? 'checked' : '' ?>><span class="sw2"></span><?= h($l) ?></label><?php endforeach; ?></div></div>
    <div><span class="lbl">کارت‌ها</span><?= $pick('cards', OV_MINI_CARDS, $cfg['cards']) ?></div>
    <div><span class="lbl">گوشه‌ها</span><?= $pick('radius', OV_MINI_RADIUS, $cfg['radius']) ?></div>
    <div><span class="lbl">روز و شب</span><?= $pick('mode', ['auto' => 'خودکار (طبق تلگرام)', 'dark' => 'همیشه شب', 'light' => 'همیشه روز'], $cfg['mode']) ?></div>
  </div>
</section>
<div class="mt-bar"><button class="btn primary"><?= svg(ICONS['check'], 16) ?> ذخیره تم</button><span class="muted small" id="mtState">تغییری نکرده</span>
  <span class="push"></span><a class="btn ghost sm" href="miniui.php">لوگو، بنر و متن‌ها ←</a></div>
</form>
</div>
<div class="mu-side">
  <div class="mu-phone"><div class="notch"></div><iframe id="muPv" src="<?= h($base . '?preview=' . $pv) ?>" title="پیش‌نمایش مینی‌اپ"></iframe></div>
  <p class="muted small center mt">پیش‌نمایش زنده با اطلاعات نمونه</p>
</div>
</div>
</main>
<script>
(function(){var f=document.getElementById('mtForm'),pv=document.getElementById('muPv'),base=<?= json_encode($base . '?preview=' . $pv) ?>,t=null,first=new FormData(f);
 function val(n){var x=f.querySelector('[name='+n+']:checked')||f.querySelector('[name='+n+']');return x?x.value:'';}
 function upd(){clearTimeout(t);t=setTimeout(function(){var o={};['theme','c1','c2','mode','bgfx','cards','radius'].forEach(function(n){o[n]=val(n);});
   o.fx={};f.querySelectorAll('input[name^="fx["]').forEach(function(i){o.fx[i.name.slice(3,-1)]=i.checked?1:0;});
   pv.src=base+'&pt='+encodeURIComponent(JSON.stringify(o));var ch=false;['theme','c1','c2','mode','bgfx','cards','radius'].forEach(function(n){if(first.get(n)!==o[n])ch=true;});Object.keys(o.fx).forEach(function(k){if((first.get('fx['+k+']')?1:0)!==o.fx[k])ch=true;});
   document.getElementById('mtState').textContent=ch?'تغییرها هنوز ذخیره نشده':'تغییری نکرده';},250);}
 f.addEventListener('change',upd);
 f.querySelectorAll('input[type=color]').forEach(function(i){i.addEventListener('input',function(){var c=document.getElementById('mtCustom');c.style.setProperty(i.name==='c1'?'--c1':'--c2',i.value);f.querySelector('input[name=theme][value=custom]').checked=true;upd();});});
})();
</script>
<?php page_foot();
