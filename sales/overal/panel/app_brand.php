<?php
/**
 * v57/v65: «برند و ظاهر» of the bot's own app — name, logo, colours, ready looks and every visual option
 * (connect button, server frame, loading, cards, menu), with a live phone / Windows preview.
 * The app reads these on start and every 3 minutes, so no new version is needed.
 */
if (isset($_GET['logo'])) {      // logo for the panel itself
    require __DIR__ . '/includ/db.php';
    if (empty($_SESSION['ovt']) || !defined('OVERAL_TENANT_ID')) { http_response_code(404); exit; }
    $conn->set_charset('utf8mb4');
    require __DIR__ . '/../settings/ov_app.php';
    $cc = app_cfg(); $w = (string)$_GET['logo'];
    $pick = ['raw' => $cc['logo_raw'] ?: $cc['logo'], 'icon' => app_logo_file('icon'), 'dl' => $cc['logo_dl'] ?: $cc['logo'],
        'raw_icon' => $cc['logo_icon_raw'], 'raw_head' => $cc['logo_head_raw'], 'raw_dl' => $cc['logo_dl_raw']];
    $f = app_files_dir() . '/' . basename(($pick[$w] ?? $cc['logo']) ?: 'none');
    if (!is_file($f)) { http_response_code(404); exit; }
    header('Content-Type: ' . (mime_content_type($f) ?: 'image/png')); header('Cache-Control: private, max-age=86400'); readfile($f); exit;
}
require __DIR__ . '/includ/app_ui.php';

// v89: live preview of a logo for one place, before saving (the file is processed and handed back, nothing is kept)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'logo_pv') {
    csrf_check();
    header('Content-Type: application/json; charset=utf-8');
    $f = $_FILES['f'] ?? null; $slot = (string)($_POST['slot'] ?? 'icon');
    $sp = ['icon' => [true, 0.86], 'head' => [true, 0.86], 'dl' => [false, 0.94]][$slot] ?? [true, 0.86];
    if (!$f || $f['error'] !== 0 || $f['size'] > 3 * 1048576 || !@getimagesize($f['tmp_name'])) { echo json_encode(['ok' => false, 'msg' => 'فایل تصویر معتبر نیست (حداکثر ۳ مگابایت).'], JSON_UNESCAPED_UNICODE); exit; }
    $tmp = tempnam(sys_get_temp_dir(), 'lgpv');
    $r = (int)($_POST['tidy'] ?? 1) ? app_logo_tidy($f['tmp_name'], $tmp, $sp[0], $sp[1], 512) : false;
    $png = $r ? (string)file_get_contents($tmp) : (string)file_get_contents($f['tmp_name']);
    @unlink($tmp);
    $mime = $r ? 'image/png' : (getimagesize($f['tmp_name'])['mime'] ?? 'image/png');
    echo json_encode(['ok' => true, 'src' => 'data:' . $mime . ';base64,' . base64_encode($png), 'bg' => $r['bg'] ?? ''], JSON_UNESCAPED_UNICODE);
    exit;
}

handle_post(function ($a) {
    if ($a === 'save') {
        $col = fn($k, $d) => preg_match('/^#[0-9a-fA-F]{6}$/', post_str($k, 7)) ? post_str($k, 7) : $d;
        $pick = fn($k, $list, $d) => isset($list[$_POST[$k] ?? '']) ? (string)$_POST[$k] : $d;
        $url = function ($k) { $v = post_str($k, 255); if ($v === '') return ''; if (!preg_match('#^(https?://|tg://)#i', $v)) $v = 'https://' . ltrim($v, '/'); return filter_var($v, FILTER_VALIDATE_URL) || str_starts_with($v, 'tg://') ? $v : ''; };
        // the look of one platform: '' = Android (and older builds), 'w_' = Windows
        $look = function ($p) use ($col, $pick) {
            $preset = $pick($p . 'preset', APP_PRESETS, 'default');
            $n = [
                $p . 'accent' => $col($p . 'accent', '#7C5CFF'), $p . 'accent2' => $col($p . 'accent2', '#12D6C5'),
                $p . 'theme' => $pick($p . 'theme', APP_THEMES, 'galaxy'), $p . 'effect' => $pick($p . 'effect', APP_EFFECTS, 'aurora'),
                $p . 'bg' => $pick($p . 'bg', APP_BGS, 'galaxy'), $p . 'glow' => max(0, min(100, post_int($p . 'glow', 70))),
                $p . 'preset' => $preset, $p . 'mode' => $pick($p . 'mode', APP_MODES, 'dark'), $p . 'card' => $pick($p . 'card', APP_CARDS, 'glass'),
                $p . 'blur' => max(0, min(40, post_int($p . 'blur', 18))), $p . 'button' => $pick($p . 'button', APP_BUTTONS, 'pulse'),
                $p . 'frame' => $pick($p . 'frame', APP_FRAMES, 'card'), $p . 'loader' => $pick($p . 'loader', APP_LOADERS, 'ring'),
            ];
            if ($preset !== 'custom') {    // a ready look brings its own colours; older app versions get the nearest old theme
                [, $n[$p . 'accent'], $n[$p . 'accent2'], , $n[$p . 'theme']] = APP_PRESETS[$preset];
                if ($preset === 'daynight') $n[$p . 'mode'] = 'auto';
                if (!empty(APP_PRESETS[$preset][5])) $n[$p . 'mode'] = APP_PRESETS[$preset][5];
            }
            return $n;
        };
        $n = $look('') + $look('w_') + [
            'w_same' => !empty($_POST['w_same']) ? 1 : 0, 'nav' => $pick('nav', APP_NAVS, 'bar'),
            'name' => post_str('name', 40), 'short' => post_str('short', 2), 'slogan' => post_str('slogan', 80),
            'buy_url' => $url('buy_url'), 'support_url' => $url('support_url'), 'tutorial_url' => $url('tutorial_url'), 'channel_url' => $url('channel_url'),
            'site_hidden' => !empty($_POST['site_hidden']) ? 1 : 0, 'buy_login' => !empty($_POST['buy_login']) ? 1 : 0, 'lang' => in_array($_POST['lang'] ?? '', ['fa', 'en', 'ar', 'tr', 'ru', 'zh'], true) ? $_POST['lang'] : 'fa', 'notice' => post_str('notice', 300),
            'browser_on' => !empty($_POST['browser_on']) ? 1 : 0, 'browser_links' => post_str('browser_links', 2000),
            'browser_block' => implode(',', array_values(array_intersect(array_keys(APP_BLOCK_CATS), (array)($_POST['browser_block'] ?? [])))),
            'flags' => isset(APP_FLAG_STYLES[$_POST['flags'] ?? '']) ? $_POST['flags'] : 'image',
            'browser_block_list' => post_str('browser_block_list', 6000), 'browser_allow_list' => post_str('browser_allow_list', 3000), 'renew_on' => !empty($_POST['renew_on']) ? 1 : 0,
            // v81: the app icon (used by the next build)
            'icon_shape' => $pick('icon_shape', APP_ICON_SHAPES, 'squircle'), 'icon_fit' => ($_POST['icon_fit'] ?? '') === 'plate' ? 'plate' : 'fill',
            'icon_bg' => preg_match('/^#[0-9a-fA-F]{6}$/', (string)($_POST['icon_bg'] ?? '')) && empty($_POST['icon_bg_auto']) ? $_POST['icon_bg'] : '',
            'icon_on' => preg_match('/^#[0-9a-fA-F]{6}$/', (string)($_POST['icon_on'] ?? '')) ? $_POST['icon_on'] : '#20D68C',
            'icon_style' => $pick('icon_style', APP_ICON_STYLES, 'ring'),
        ];
        // v89: the main logo plus an own one per place (optional); each is tidied for where it is shown
        $cur = app_cfg(); $dir = app_files_dir();
        $drop = function ($f) use ($dir) { if ($f !== '') @unlink($dir . '/' . basename($f)); };
        $main = $cur['logo_raw'] ?: ($cur['logo_icon'] === '' && strpos($cur['logo'], 'lg') !== 0 && strpos($cur['logo'], 'logot_') !== 0 ? $cur['logo'] : '');
        if ($img = app_save_image('logo', 'logo', 3072)) { $drop($main); $main = $img; }
        if (!empty($_POST['nologo'])) { $drop($main); $main = ''; }
        $own = [];
        foreach (['icon', 'head', 'dl'] as $sl) {
            $own[$sl] = $cur["logo_{$sl}_raw"];
            if ($img = app_save_image("logo_$sl", "logo$sl", 3072)) { $drop($own[$sl]); $own[$sl] = $img; }
            if (!empty($_POST["nologo_$sl"])) { $drop($own[$sl]); $own[$sl] = ''; }
            $n["logo_{$sl}_raw"] = $own[$sl];
        }
        $n['logo_raw'] = $main;
        $n['logo_tidy'] = !empty($_POST['logo_tidy']) ? 1 : 0;
        $n['logo_bg'] = empty($_POST['logo_bg_auto']) && preg_match('/^#[0-9a-fA-F]{6}$/', (string)($_POST['logo_bg'] ?? '')) ? $_POST['logo_bg'] : '';
        app_cfg_put($n); $n = [];
        $n = app_logos_build($main, $own, (int)app_cfg()['logo_tidy']);
        app_cfg_put($n);
        flash('ok', 'ذخیره شد. برنامه کاربرها حداکثر تا ۳ دقیقه دیگر ظاهر جدید را می‌گیرد؛ نسخه جدید لازم نیست.');
    }
});
$c = app_cfg();
app_head('ظاهر اپ');
$opts = function ($name, $list, $cur, $p = '') {
    foreach ($list as $k => $l) echo '<label class="br-opt"><input type="radio" name="' . $p . $name . '" value="' . h($k) . '"' . ((string)$cur === (string)$k ? ' checked' : '') . '><span><i class="ico ico-' . $name . ' ico-' . $name . '-' . h($k) . '" aria-hidden="true"><b></b><b></b><b></b><b></b><b></b></i>' . h(is_array($l) ? $l[0] : $l) . '</span></label>';
};
// Windows starts from the Android values until the owner changes it
$w = $c; foreach (APP_LOOK as $k) if (($c['w_' . $k] ?? '') !== '') $w[$k] = $c['w_' . $k];
/** every look option of one platform */
$lookHtml = function ($p, $v) use ($opts) {
    ob_start(); ?>
<section class="card">
  <div class="section-head"><h2>قالب آماده</h2><span class="muted small">با یک کلیک رنگ و حال‌وهوای کل برنامه عوض می‌شود</span></div>
  <div class="br-opts">
  <?php foreach (APP_PRESETS as $k => $pr): [$l, $p1, $p2, $pbg] = $pr; $pm = $pr[5] ?? ''; ?>
    <label class="br-opt"><input type="radio" name="<?= $p ?>preset" value="<?= $k ?>" <?= $v['preset'] === $k ? 'checked' : '' ?> data-a="<?= $p1 ?>" data-b="<?= $p2 ?>" data-bg="<?= $pbg ?>" data-mode="<?= $pm ?>"><span>
      <i class="sw" style="background:<?= $k === 'custom' ? 'conic-gradient(from 90deg,#FF2E4D,#FFB547,#10B981,#22D3EE,#7C5CFF,#EC4899,#FF2E4D)' : ($k === 'daynight' ? 'linear-gradient(90deg,#EEF0F8 50%,' . $pbg . ' 50%)' : ($pm === 'light' ? 'radial-gradient(circle at 25% 30%,' . $p1 . ',transparent 55%),radial-gradient(circle at 80% 80%,' . $p2 . ',transparent 50%),#F2F7FF' : 'radial-gradient(circle at 25% 30%,' . $p1 . ',transparent 55%),radial-gradient(circle at 80% 80%,' . $p2 . ',transparent 50%),' . $pbg)) ?>"></i><?= h($l) ?></span></label>
  <?php endforeach; ?>
  </div>
  <div class="br-cols" data-cust style="margin-top:12px"><label>رنگ اصلی<input type="color" name="<?= $p ?>accent" value="<?= h($v['accent']) ?>"></label><label>رنگ دوم<input type="color" name="<?= $p ?>accent2" value="<?= h($v['accent2']) ?>"></label>
    <label>پس‌زمینه سفارشی<select name="<?= $p ?>theme"><?php foreach (APP_THEMES as $k => $l): ?><option value="<?= $k ?>" <?= $v['theme'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label></div>
  <p class="muted small" style="margin:8px 0 0">با تغییر رنگ‌ها، قالب خودکار روی «سفارشی» می‌رود.</p>
  <div class="br-q">حالت نمایش</div>
  <div class="br-opts"><?php $opts('mode', APP_MODES, $v['mode'], $p); ?></div>
</section>
<section class="card" style="margin-top:16px">
  <div class="section-head"><h2>پس‌زمینه زنده</h2><span class="muted small">صحنه متحرکی که پشت همه صفحه‌ها پخش می‌شود؛ بعد از اتصال پرانرژی‌تر می‌شود</span></div>
  <div class="br-opts br-bgs"><?php foreach (APP_BGS as $k => $l): ?><label class="br-opt"><input type="radio" name="<?= $p ?>bg" value="<?= $k ?>" <?= $v['bg'] === $k ? 'checked' : '' ?>><span><canvas class="bgthumb" data-bg="<?= $k ?>" width="120" height="70" aria-hidden="true"></canvas><?= h($l) ?></span></label><?php endforeach; ?></div>
</section>
<section class="card" style="margin-top:16px">
  <div class="section-head"><h2>دکمه اتصال</h2><span class="muted small">بزرگ‌ترین چیزی که کاربر هر روز می‌بیند</span></div>
  <div class="br-opts"><?php $opts('button', APP_BUTTONS, $v['button'], $p); ?></div>
  <div data-eff><div class="br-q">افکت نور دور دکمه <small>فقط برای «هسته پالسی»</small></div>
  <div class="br-opts"><?php $opts('effect', APP_EFFECTS, $v['effect'], $p); ?></div></div>
  <label style="margin-top:14px"><span>شدت نور: <b data-glv><?= (int)$v['glow'] ?></b>٪</span><input type="range" name="<?= $p ?>glow" min="0" max="100" value="<?= (int)$v['glow'] ?>"></label>
</section>
<section class="card" style="margin-top:16px">
  <div class="section-head"><h2>کارت‌ها، سرورها و لودینگ</h2></div>
  <div class="br-q" style="margin-top:4px">سبک کارت‌ها</div>
  <div class="br-opts"><?php $opts('card', APP_CARDS, $v['card'], $p); ?></div>
  <label style="margin-top:12px" data-blur><span>شدت بلور شیشه: <b data-blv><?= (int)$v['blur'] ?></b></span><input type="range" name="<?= $p ?>blur" min="0" max="40" value="<?= (int)$v['blur'] ?>"></label>
  <div class="br-q">مدل کادر سرور <small>در صفحه سرورها</small></div>
  <div class="br-opts"><?php $opts('frame', APP_FRAMES, $v['frame'], $p); ?></div>
  <div class="br-q">مدل لودینگ <small>هنگام ورود، بارگذاری و تست سرورها</small></div>
  <div class="br-opts"><?php $opts('loader', APP_LOADERS, $v['loader'], $p); ?></div>
</section>
<?php return ob_get_clean();
};
?>
<style>
.br-grid{display:grid;grid-template-columns:minmax(0,1fr) 380px;gap:18px;align-items:start}
@media(max-width:1080px){.br-grid{grid-template-columns:1fr}.pvw{order:-1;position:static}}
.br-opts{display:grid;grid-template-columns:repeat(auto-fill,minmax(128px,1fr));gap:8px}
.br-opt{position:relative}.br-opt input{position:absolute;opacity:0}
.br-opt span{display:flex;flex-direction:column;align-items:center;gap:6px;text-align:center;padding:10px 6px;border-radius:14px;border:1px solid var(--line);cursor:pointer;font-size:12.5px;line-height:1.5;transition:border-color .15s,background .15s}
.br-opt span:hover{border-color:color-mix(in srgb,var(--app-a) 50%,var(--line))}
.br-opt input:checked+span{border-color:var(--app-a);background:color-mix(in srgb,var(--app-a) 14%,transparent);box-shadow:0 0 0 1px var(--app-a)}
.br-opt input:focus-visible+span{outline:2px solid var(--app-a);outline-offset:2px}
.br-q{margin:18px 0 8px;font-weight:700;font-size:13.5px;display:flex;justify-content:space-between;gap:10px}
.br-q small{font-weight:400;color:var(--muted)}
.br-cols{display:flex;gap:10px}.br-cols label{flex:1}.br-cols input[type=color]{width:100%;height:42px;padding:2px;border-radius:10px}
/* preset swatches */
.sw{width:100%;height:30px;border-radius:10px;display:block;position:relative;overflow:hidden}
.sw:after{content:"";position:absolute;inset:0;background:linear-gradient(135deg,rgba(255,255,255,.25),transparent 50%)}
/* platform tabs */
.plat{display:flex;gap:6px;padding:5px;border-radius:16px;background:var(--panel);border:1px solid var(--line);margin-bottom:16px;position:sticky;top:8px;z-index:6}
.plat button{flex:1;border:0;background:none;color:var(--muted);font:inherit;font-weight:700;padding:10px;border-radius:12px;cursor:pointer}
.plat button.on{background:linear-gradient(135deg,var(--app-a),color-mix(in srgb,var(--app-a) 55%,var(--app-b)));color:#fff;box-shadow:0 8px 24px -10px var(--app-a)}
#lookWf.same{opacity:.4;pointer-events:none;filter:grayscale(.6)}
.wsame{display:none;position:sticky;top:70px;z-index:7;margin-bottom:14px;padding:12px 14px;border-radius:14px;align-items:center;gap:12px;flex-wrap:wrap;justify-content:space-between;
 background:color-mix(in srgb,var(--app-a) 14%,var(--panel));border:1.5px solid var(--app-a);box-shadow:0 14px 30px -18px var(--app-a)}
.wsame.on{display:flex}
.bgthumb{width:100%;height:56px;border-radius:10px;background:#05061A;display:block}
/* small moving icons of each option */
.ico{display:block;width:44px;height:26px;position:relative;--c:var(--app-a);--c2:var(--app-b)}
.ico b{position:absolute;display:none}
.ico-button-pulse,.ico-button-orbit,.ico-button-liquid{width:26px;margin:0 9px;border-radius:50%}
.ico-button-pulse{background:radial-gradient(circle at 35% 30%,#fff,var(--c) 55%);box-shadow:0 0 0 0 var(--c);animation:icP 1.6s ease-out infinite}
@keyframes icP{0%{box-shadow:0 0 0 0 color-mix(in srgb,var(--c) 70%,transparent)}100%{box-shadow:0 0 0 9px transparent}}
.ico-button-orbit{border:1.5px dashed color-mix(in srgb,var(--c) 70%,transparent);animation:brSpin 3s linear infinite}
.ico-button-orbit b:first-child{display:block;width:7px;height:7px;border-radius:50%;background:var(--c2);top:-4px;left:8px;box-shadow:0 0 6px var(--c2)}
.ico-button-orbit b:nth-child(2){display:block;inset:6px;border-radius:50%;background:radial-gradient(circle at 35% 30%,#fff,var(--c) 60%)}
.ico-button-liquid{border:2px solid var(--c);overflow:hidden}
.ico-button-liquid b:first-child{display:block;left:-60%;width:220%;height:220%;top:45%;border-radius:40%;background:var(--c);animation:brSpin 4s linear infinite}
.ico-button-neon{width:44px;height:22px;border-radius:99px;border:2px solid var(--c);box-shadow:0 0 10px var(--c),inset 0 0 6px var(--c)}
.ico-button-neon b:first-child{display:block;width:14px;height:14px;border-radius:50%;top:2px;inset-inline-end:2px;background:radial-gradient(circle at 35% 30%,#fff,var(--c));animation:icN 2.4s ease-in-out infinite}
@keyframes icN{0%,100%{inset-inline-end:2px}50%{inset-inline-end:22px}}
.ico-button-slider{width:48px;height:20px;border-radius:99px;background:color-mix(in srgb,var(--c) 22%,transparent)}
.ico-button-slider b:first-child{display:block;width:16px;height:16px;border-radius:50%;top:2px;inset-inline-start:2px;background:var(--c);animation:icS 2s ease-in-out infinite}
@keyframes icS{0%,20%{inset-inline-start:2px}70%,100%{inset-inline-start:30px}}
.ico-button-tile{width:30px;height:26px;margin:0 7px;border-radius:8px;background:linear-gradient(135deg,var(--c),var(--c2))}
.ico-button-tile b:first-child{display:block;width:8px;height:8px;border-radius:50%;border:2px solid #fff;border-top-color:transparent;top:4px;inset-inline-start:4px}
.ico-button-tile b:nth-child(2){display:block;height:3px;width:16px;border-radius:2px;background:#fff;bottom:5px;inset-inline-start:4px;opacity:.85}
/* server frames */
.ico-frame b{display:block;background:color-mix(in srgb,var(--c) 35%,transparent);border-radius:5px}
.ico-frame-card b:nth-child(1){inset:1px 0 14px}.ico-frame-card b:nth-child(2){inset:14px 0 1px}
.ico-frame-capsule b:nth-child(1){left:0;right:0;top:2px;height:9px;border-radius:9px}.ico-frame-capsule b:nth-child(2){left:0;right:0;top:14px;height:9px;border-radius:9px}
.ico-frame-flag b:nth-child(1){top:0;bottom:0;left:4px;width:17px;border-radius:6px}.ico-frame-flag b:nth-child(2){top:0;bottom:0;right:4px;width:17px;border-radius:6px}
/* cards */
.ico-card{border-radius:8px}
.ico-card-glass{background:linear-gradient(135deg,color-mix(in srgb,var(--c) 40%,transparent),color-mix(in srgb,var(--c2) 18%,transparent));border:1px solid rgba(255,255,255,.35);box-shadow:inset 0 1px 0 rgba(255,255,255,.4)}
.ico-card-solid{background:var(--c)}.ico-card-line{border:2px solid var(--c)}
/* modes */
.ico-mode{border-radius:8px;border:1px solid var(--line)}
.ico-mode-dark{background:#0b0d1e}.ico-mode-light{background:#eef0f8}.ico-mode-auto{background:linear-gradient(90deg,#eef0f8 50%,#0b0d1e 50%)}
/* menus */
.ico-nav{border-radius:7px;border:1px solid var(--line)}
.ico-nav b:first-child{display:block;background:var(--c);border-radius:3px}
.ico-nav-bar b:first-child{left:6px;right:6px;bottom:3px;height:5px}
.ico-nav-rail b:first-child{top:3px;bottom:3px;inset-inline-start:3px;width:6px;transition:width .3s}
.br-opt:hover .ico-nav-rail b:first-child{width:16px}
.ico-nav-side b:first-child{top:3px;bottom:3px;inset-inline-start:3px;width:15px}
/* loaders: each moves the way it does in the app */
.ico-loader b{display:block}
.ico-loader-ring b:first-child{inset:2px 10px;border-radius:50%;border:3px solid color-mix(in srgb,var(--c) 20%,transparent);border-top-color:var(--c);animation:brSpin .8s linear infinite}
.ico-loader-dots b{width:7px;height:7px;border-radius:50%;background:var(--c);top:10px;animation:icD 1s ease-in-out infinite}
.ico-loader-dots b:nth-child(1){left:9px}.ico-loader-dots b:nth-child(2){left:19px;animation-delay:.15s;background:color-mix(in srgb,var(--c) 50%,var(--c2))}.ico-loader-dots b:nth-child(3){left:29px;animation-delay:.3s;background:var(--c2)}.ico-loader-dots b:nth-child(n+4){display:none}
@keyframes icD{50%{transform:translateY(-7px);opacity:.5}}
.ico-loader-wave b{width:4px;top:3px;bottom:3px;border-radius:3px;background:linear-gradient(var(--c),var(--c2));animation:icW .9s ease-in-out infinite}
.ico-loader-wave b:nth-child(1){left:9px}.ico-loader-wave b:nth-child(2){left:15px;animation-delay:.1s}.ico-loader-wave b:nth-child(3){left:21px;animation-delay:.2s}.ico-loader-wave b:nth-child(4){left:27px;animation-delay:.3s}.ico-loader-wave b:nth-child(5){left:33px;animation-delay:.4s}
@keyframes icW{50%{transform:scaleY(.3)}}
.ico-loader-pulse b:nth-child(1){left:13px;top:6px;width:16px;height:16px;border-radius:50%;background:var(--c);animation:icPl 1.2s ease-out infinite}.ico-loader-pulse b:nth-child(2){left:17px;top:10px;width:8px;height:8px;border-radius:50%;background:var(--c)}.ico-loader-pulse b:nth-child(n+3){display:none}
@keyframes icPl{from{transform:scale(.5);opacity:.9}to{transform:scale(1.9);opacity:0}}
.ico-loader-skeleton b{left:0;height:6px;border-radius:4px;background:linear-gradient(90deg,var(--line),color-mix(in srgb,var(--c) 50%,transparent),var(--line));background-size:200% 100%;animation:icSk 1.2s linear infinite}
.ico-loader-skeleton b:nth-child(1){top:5px;right:0}.ico-loader-skeleton b:nth-child(2){top:15px;right:14px}.ico-loader-skeleton b:nth-child(n+3){display:none}
@keyframes icSk{to{background-position:-200% 0}}
.ico-loader-bar b:nth-child(1){left:0;right:0;top:10px;height:5px;border-radius:4px;background:var(--line);overflow:hidden}
.ico-loader-bar b:nth-child(2){top:10px;height:5px;width:16px;border-radius:4px;background:linear-gradient(90deg,var(--c),var(--c2));animation:icB 1.2s ease-in-out infinite}.ico-loader-bar b:nth-child(n+3){display:none}
@keyframes icB{from{left:-16px}to{left:44px}}
.ico-loader-bar{overflow:hidden}
.ico-loader-orbit b:nth-child(1){left:9px;top:0;width:26px;height:26px;border-radius:50%;border:1px dashed color-mix(in srgb,var(--c) 60%,transparent);animation:brSpin 1.1s linear infinite}
.ico-loader-orbit b:nth-child(1):after{content:"";position:absolute;top:-4px;left:9px;width:7px;height:7px;border-radius:50%;background:var(--c);box-shadow:0 0 6px var(--c)}
.ico-loader-orbit b:nth-child(n+2){display:none}
/* glow effects around the pulse core */
.ico-effect{width:26px;margin:0 9px;border-radius:50%;background:radial-gradient(circle at 35% 30%,#fff,var(--c) 60%)}
.ico-effect-aurora{box-shadow:0 0 0 3px color-mix(in srgb,var(--c2) 60%,transparent),0 0 14px var(--c)}
.ico-effect-pulse{animation:icP 1.4s ease-out infinite}
.ico-effect-flow b:first-child{display:block;inset:-5px;border-radius:50%;border:2px dashed var(--c2);animation:brSpin 2.5s linear infinite}
.ico-effect-nebula{box-shadow:0 0 12px 5px color-mix(in srgb,var(--c2) 55%,transparent),0 0 20px 8px color-mix(in srgb,var(--c) 40%,transparent)}
.ico-effect-wave b{display:block;inset:0;border-radius:50%;border:1px solid var(--c);animation:icWv 1.8s ease-out infinite}.ico-effect-wave b:nth-child(2){animation-delay:.6s}.ico-effect-wave b:nth-child(3){animation-delay:1.2s}.ico-effect-wave b:nth-child(n+4){display:none}
@keyframes icWv{from{transform:scale(1);opacity:.9}to{transform:scale(1.9);opacity:0}}
.ico-effect-neon{background:radial-gradient(circle,#fff 10%,var(--c) 45%,transparent 70%);box-shadow:0 0 0 2px var(--c),0 0 16px var(--c)}
@keyframes brSpin{to{transform:rotate(360deg)}}

/* ------------------------------------------------ live preview */
.pvw{position:sticky;top:16px}
.pv-tabs,.pv-dev{display:flex;gap:4px;padding:4px;border-radius:14px;background:var(--panel);border:1px solid var(--line);margin-bottom:10px}
.pv-tabs button,.pv-dev button{flex:1;border:0;background:none;color:var(--muted);font:inherit;font-size:12px;padding:7px 4px;border-radius:10px;cursor:pointer}
.pv-tabs button.on,.pv-dev button.on{background:var(--app-a);color:#fff;font-weight:700}
.pv{--pa:#7C5CFF;--pb:#12D6C5;--pbg:#05061A;--pt:#EEF0FF;--pm:#8F95C2;--pc:rgba(255,255,255,.06);--pl:rgba(255,255,255,.1);--pg:.7;--pblur:18px;
  position:relative;width:310px;height:640px;margin:0 auto;border-radius:44px;padding:10px;background:#000;box-shadow:0 30px 80px -30px var(--pa),inset 0 0 0 2px #222}
.pv.light{--pbg:#F3F5FB;--pt:#141833;--pm:#6A7096;--pc:rgba(255,255,255,.8);--pl:rgba(20,24,51,.09)}
.pv.desk{width:100%;height:270px;overflow:hidden;border-radius:14px;padding:0;box-shadow:0 20px 60px -30px var(--pa),0 0 0 1px #333}
.pv-in{position:relative;width:100%;height:100%;border-radius:35px;overflow:hidden;background:var(--pbg);color:var(--pt);font-family:Vazirmatn,sans-serif;font-size:11px}
.pv.desk .pv-in{border-radius:28px;width:200%;height:200%;transform:scale(.5);transform-origin:top left;position:absolute;top:0;left:0;font-size:12px}
.pv-blob{position:absolute;border-radius:50%;filter:blur(34px);pointer-events:none}
.pv-b1{width:360px;height:300px;top:-120px;right:-130px;background:radial-gradient(closest-side,var(--pa),transparent);opacity:calc(var(--pg) * .75);animation:pvA 14s ease-in-out infinite}
.pv-b2{width:320px;height:280px;bottom:-120px;left:-140px;background:radial-gradient(closest-side,var(--pb),transparent);opacity:calc(var(--pg) * .45);animation:pvA 18s ease-in-out infinite reverse}
.pv.light .pv-blob{opacity:calc(var(--pg) * .25)}
@keyframes pvA{50%{transform:translate(30px,40px) scale(1.15)}}
.pv-cv{position:absolute;inset:0;width:100%;height:100%;pointer-events:none}
/* glow effect of the pulse core */
.eff-pulse .cb-pulse b{display:none}
.eff-flow .cb-pulse i{display:none}.eff-flow .cb-pulse b{border:2px dashed var(--pb);animation-duration:3s}
.eff-nebula .cb-pulse b{border-width:8px;filter:blur(5px);border-right-color:var(--pb)}
.eff-wave .cb-pulse i{border-width:1px;animation-duration:1.6s}.eff-wave .cb-pulse b{border-width:1px}
.eff-neon .cb-pulse .core{background:radial-gradient(circle,#fff 0,var(--pa) 45%,color-mix(in srgb,var(--pa) 25%,#000) 100%);box-shadow:0 0 0 3px var(--pa),0 0 calc(var(--pg) * 60px) var(--pa)}
.pv-bg-plain .pv-blob{display:none}
.scr{position:absolute;inset:0;padding:30px 14px 70px;display:none;flex-direction:column;gap:9px;animation:scrIn .35s ease}
.scr.on{display:flex}
@keyframes scrIn{from{opacity:0;transform:translateY(8px)}}
/* cards */
.q-c{border-radius:16px;padding:10px 12px;background:var(--pc);border:1px solid var(--pl)}
.card-glass .q-c{backdrop-filter:blur(var(--pblur));-webkit-backdrop-filter:blur(var(--pblur));background:linear-gradient(135deg,color-mix(in srgb,var(--pt) 10%,transparent),color-mix(in srgb,var(--pt) 3%,transparent));border-color:color-mix(in srgb,var(--pt) 16%,transparent);box-shadow:inset 0 1px 0 color-mix(in srgb,#fff 18%,transparent)}
.card-solid .q-c{background:color-mix(in srgb,var(--pbg) 70%,color-mix(in srgb,var(--pt) 14%,var(--pa) 6%));border-color:transparent}
.card-line .q-c{background:transparent;border:1.5px solid color-mix(in srgb,var(--pa) 45%,var(--pl))}
.pv.light.card-solid .q-c{background:#fff}
.q-top{display:flex;align-items:center;gap:8px}
.q-lg{width:30px;height:30px;border-radius:10px;display:grid;place-items:center;font-weight:900;color:#fff;background:linear-gradient(135deg,var(--pa),var(--pb));overflow:hidden;flex:none;box-shadow:0 0 calc(var(--pg) * 18px) var(--pa)}
.q-lg img{width:100%;height:100%;object-fit:cover}
.q-nm{font-weight:800;font-size:13px}.q-sub{font-size:9.5px;color:var(--pm)}
.q-rb{margin-inline-start:auto;width:28px;height:28px;border-radius:50%;background:var(--pc);border:1px solid var(--pl)}
.q-mut{color:var(--pm)}
.q-st{align-self:center;padding:4px 10px;border-radius:99px;font-size:10px;font-weight:700;color:#4DF5B4;background:rgba(77,245,180,.1);border:1px solid rgba(77,245,180,.35)}
.q-tm{align-self:center;font:700 25px 'Space Grotesk',Vazirmatn,sans-serif;letter-spacing:2px;text-shadow:0 0 18px var(--pa);direction:ltr}
/* connect button variants */
.cb{align-self:center;position:relative;display:grid;place-items:center;width:190px;height:190px;margin:4px 0}
.cb>*{display:none}
.power{width:34px;height:34px}
.btn-pulse .cb-pulse,.btn-orbit .cb-orbit,.btn-neon .cb-neon,.btn-slider .cb-slider,.btn-liquid .cb-liquid,.btn-tile .cb-tile{display:grid}
.cb-pulse{position:relative;width:190px;height:190px;place-items:center}
.cb-pulse i{position:absolute;inset:36px;border-radius:50%;border:2px solid var(--pa);animation:pvW 2.4s ease-out infinite}.cb-pulse i+i{animation-delay:1.2s}
.cb-pulse b{position:absolute;inset:0;border-radius:50%;border:2px solid transparent;border-top-color:var(--pa);border-left-color:color-mix(in srgb,var(--pb) 70%,transparent);animation:brSpin 6s linear infinite}
.core{position:relative;width:112px;height:112px;border-radius:50%;display:grid;place-items:center;background:radial-gradient(circle at 35% 30%,#fff 0,var(--pa) 42%,color-mix(in srgb,var(--pa) 35%,#000) 100%);box-shadow:0 0 calc(var(--pg) * 60px) calc(var(--pg) * 8px) var(--pa)}
@keyframes pvW{0%{transform:scale(.95);opacity:.8}100%{transform:scale(1.55);opacity:0}}
.cb-orbit{position:relative;width:190px;height:190px;place-items:center}
.cb-orbit u{position:absolute;inset:6px;border-radius:50%;border:1px dashed color-mix(in srgb,var(--pt) 30%,transparent);animation:brSpin 20s linear infinite}
.cb-orbit u+u{inset:26px;border-style:solid;border-color:color-mix(in srgb,var(--pa) 40%,transparent);animation-duration:9s;animation-direction:reverse}
.cb-orbit u:after{content:"";position:absolute;top:-5px;left:50%;width:10px;height:10px;margin-left:-5px;border-radius:50%;background:var(--pb);box-shadow:0 0 14px var(--pb)}
.cb-orbit u+u:after{background:#fff;box-shadow:0 0 14px var(--pa)}
.cb-orbit .core{width:96px;height:96px}
.cb-neon{width:170px;height:84px;border-radius:99px;border:3px solid var(--pa);box-shadow:0 0 calc(var(--pg) * 30px) var(--pa),inset 0 0 calc(var(--pg) * 24px) color-mix(in srgb,var(--pa) 60%,transparent);position:relative;align-content:center;padding:0 10px}
.cb-neon:before{content:"ON";position:absolute;inset-inline-start:24px;top:50%;transform:translateY(-50%);font:800 16px 'Space Grotesk',sans-serif;color:var(--pa);text-shadow:0 0 12px var(--pa)}
.cb-neon:after{content:"";position:absolute;inset-inline-end:8px;top:8px;width:62px;height:62px;border-radius:50%;background:radial-gradient(circle at 35% 30%,#fff,var(--pa) 60%);box-shadow:0 0 24px var(--pa)}
.cb-slider{width:240px;height:62px;border-radius:99px;position:relative;background:linear-gradient(90deg,color-mix(in srgb,var(--pa) 35%,transparent),transparent);border:1px solid color-mix(in srgb,var(--pa) 50%,transparent);align-content:center;justify-items:center;color:var(--pm);font-weight:700}
.cb-slider:after{content:"";position:absolute;inset-inline-start:5px;top:5px;width:50px;height:50px;border-radius:50%;background:radial-gradient(circle at 35% 30%,#fff,var(--pa) 60%);box-shadow:0 0 20px var(--pa);animation:sl 2.6s ease-in-out infinite}
@keyframes sl{50%{inset-inline-start:40%}}
.cb-liquid{width:170px;height:170px;border-radius:50%;position:relative;overflow:hidden;border:3px solid color-mix(in srgb,var(--pa) 70%,transparent);box-shadow:0 0 calc(var(--pg) * 40px) color-mix(in srgb,var(--pa) 60%,transparent);place-items:center}
.cb-liquid i{position:absolute;left:-50%;width:200%;height:200%;top:38%;border-radius:42%;background:linear-gradient(var(--pa),color-mix(in srgb,var(--pb) 70%,var(--pa)));animation:brSpin 7s linear infinite;opacity:.9}
.cb-liquid i+i{top:41%;border-radius:40%;opacity:.45;animation-duration:11s}
.cb-liquid b{position:relative;font:800 26px 'Space Grotesk',sans-serif;color:#fff;text-shadow:0 2px 8px rgba(0,0,0,.4);text-align:center;line-height:1.1}
.cb-liquid b small{display:block;font:600 10px Vazirmatn,sans-serif}
.cb-tile{width:200px;height:150px;border-radius:24px;background:linear-gradient(145deg,var(--pa),color-mix(in srgb,var(--pa) 50%,var(--pb)));box-shadow:0 18px 40px -14px var(--pa);padding:14px;align-content:space-between;justify-items:start;color:#fff}
.cb-tile b{font-size:16px}.cb-tile small{opacity:.8}
/* server frames */
.q-srv{display:flex;align-items:center;gap:9px}
.q-fl{width:30px;height:30px;border-radius:50%;display:grid;place-items:center;font:800 10px 'Space Grotesk',sans-serif;background:color-mix(in srgb,var(--pa) 18%,transparent);flex:none}
.q-sn{flex:1;min-width:0}.q-sn b{display:block;font-size:11.5px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.q-tg{display:inline-block;padding:1px 6px;border-radius:6px;font-size:8.5px;font-weight:700;margin-inline-end:3px;color:var(--pb);background:color-mix(in srgb,var(--pb) 14%,transparent)}
.q-tg.g{color:#FF8A3D;background:rgba(255,138,61,.14)}
.q-png{font:700 10px 'Space Grotesk',sans-serif;color:#4DF5B4;direction:ltr}
.q-png.w{color:#FFB547}
.q-list{display:flex;flex-direction:column;gap:7px}
.frame-capsule .q-list .q-c{border-radius:99px;padding:6px 10px}.frame-capsule .q-fl{width:22px;height:22px;font-size:8px}.frame-capsule .q-tg{display:none}
.frame-flag .q-list{display:grid;grid-template-columns:1fr 1fr}
.frame-flag .q-list .q-srv{flex-direction:column;align-items:flex-start;gap:5px;padding:10px}
.frame-flag .q-fl{width:42px;height:30px;border-radius:8px;font-size:12px;background:linear-gradient(135deg,color-mix(in srgb,var(--pa) 40%,transparent),color-mix(in srgb,var(--pb) 25%,transparent))}
.frame-flag .q-sn{width:100%}
.on-srv{box-shadow:0 0 0 1px #4DF5B4,0 0 calc(var(--pg) * 18px) -4px #4DF5B4}
.q-chips{display:flex;gap:5px;overflow:hidden}.q-chips span{padding:4px 9px;border-radius:99px;background:var(--pc);border:1px solid var(--pl);white-space:nowrap;font-size:9.5px}
.q-chips span:first-child{background:color-mix(in srgb,var(--pa) 22%,transparent);border-color:var(--pa)}
.q-inp{height:34px;border-radius:12px;background:color-mix(in srgb,var(--pt) 7%,transparent);display:flex;align-items:center;padding:0 12px;color:var(--pm)}
.q-pbtn{height:38px;border-radius:13px;display:grid;place-items:center;font-weight:800;color:#fff;background:linear-gradient(90deg,var(--pa),color-mix(in srgb,var(--pa) 45%,var(--pb)));box-shadow:0 10px 26px -10px var(--pa)}
/* loaders */
.ld{align-self:center;height:34px;display:grid;place-items:center}
.ld>*{display:none}
.ld-ring .l-ring,.ld-dots .l-dots,.ld-wave .l-wave,.ld-pulse .l-pulse,.ld-skeleton .l-skeleton,.ld-bar .l-bar,.ld-orbit .l-orbit{display:flex}
.l-ring{width:28px;height:28px;border-radius:50%;border:3px solid color-mix(in srgb,var(--pa) 20%,transparent);border-top-color:var(--pa);animation:brSpin .8s linear infinite}
.l-dots{gap:5px}.l-dots i{width:8px;height:8px;border-radius:50%;background:var(--pa);animation:dt 1s ease-in-out infinite}.l-dots i:nth-child(2){animation-delay:.15s;background:color-mix(in srgb,var(--pa) 50%,var(--pb))}.l-dots i:nth-child(3){animation-delay:.3s;background:var(--pb)}
@keyframes dt{50%{transform:translateY(-8px);opacity:.5}}
.l-wave{gap:3px;align-items:center;height:26px}.l-wave i{width:4px;height:100%;border-radius:3px;background:linear-gradient(var(--pa),var(--pb));animation:wv 1s ease-in-out infinite}
.l-wave i:nth-child(2){animation-delay:.1s}.l-wave i:nth-child(3){animation-delay:.2s}.l-wave i:nth-child(4){animation-delay:.3s}.l-wave i:nth-child(5){animation-delay:.4s}
@keyframes wv{50%{transform:scaleY(.3)}}
.l-pulse{width:28px;height:28px;position:relative}.l-pulse i{position:absolute;inset:0;border-radius:50%;background:var(--pa);animation:pvW 1.2s ease-out infinite}.l-pulse i+i{inset:9px;animation:none}
.l-skeleton{flex-direction:column;gap:5px;width:180px}.l-skeleton i{height:8px;border-radius:5px;background:linear-gradient(90deg,var(--pl),color-mix(in srgb,var(--pa) 35%,transparent),var(--pl));background-size:200% 100%;animation:sk 1.2s linear infinite}.l-skeleton i+i{width:70%}
@keyframes sk{to{background-position:-200% 0}}
.l-bar{width:180px;height:5px;border-radius:5px;background:var(--pl);overflow:hidden;position:relative}.l-bar i{position:absolute;top:0;bottom:0;width:40%;border-radius:5px;background:linear-gradient(90deg,var(--pa),var(--pb));animation:br 1.2s ease-in-out infinite}
@keyframes br{from{left:-40%}to{left:100%}}
.l-orbit{width:30px;height:30px;border-radius:50%;border:1px dashed color-mix(in srgb,var(--pa) 50%,transparent);position:relative;animation:brSpin 1.1s linear infinite}.l-orbit i{position:absolute;top:-4px;left:50%;margin-left:-4px;width:8px;height:8px;border-radius:50%;background:var(--pa);box-shadow:0 0 10px var(--pa)}
/* chat and devices */
.q-bub{max-width:78%;padding:8px 11px;border-radius:14px;line-height:1.7}
.q-bub.me{align-self:flex-start;background:linear-gradient(135deg,var(--pa),color-mix(in srgb,var(--pa) 55%,var(--pb)));color:#fff;border-end-start-radius:4px}
.q-bub.ad{align-self:flex-end;border-end-end-radius:4px}
.q-dv{display:flex;align-items:center;gap:9px}.q-dv .q-fl{border-radius:10px}
.q-ok{color:#4DF5B4}
/* bottom bar and side menus */
.q-nav{position:absolute;bottom:12px;left:12px;right:12px;height:46px;border-radius:18px;display:flex;justify-content:space-around;align-items:center;font-size:9.5px}
.q-nav span{display:flex;flex-direction:column;align-items:center;gap:2px;color:var(--pm)}.q-nav span i{width:16px;height:16px;border-radius:5px;background:currentColor;opacity:.7}
.q-nav span.on{color:var(--pa);font-weight:700}.q-nav span.on i{opacity:1;box-shadow:0 0 10px var(--pa)}
.desk-only{display:none}
.pv:not(.desk) .desk-only{display:none!important}
/* Windows: the same screens beside the menu; the home screen has its own two-column layout */
.pv.desk{--mw:64px}.pv.desk.nav-side{--mw:150px}.pv.desk.nav-bar{--mw:0px}
.pv.desk .phone-only .scr{left:auto;right:calc(var(--mw) + 12px);width:calc(100% - var(--mw) - 24px);padding:26px 22px 20px}
.pv.desk .phone-only .scr[data-s=home]{display:none!important}
.pv.desk .phone-only .q-nav{display:none}
.pv.desk.nav-bar .phone-only .q-nav{display:flex;left:30%;right:30%;bottom:14px}
.pv.desk.nav-bar .dk-menu{display:none}
.pv.desk.nav-bar .phone-only .scr{padding-bottom:80px}
.pv.desk:not(.t-home) .dk-main{display:none}
.pv.desk .scr[data-s=login]{right:0;width:100%;padding:40px 30%}
.pv.desk.t-login .dk-menu{display:none}
.pv.desk .q-list{display:grid;grid-template-columns:1fr 1fr}
.pv.desk.frame-flag .q-list{grid-template-columns:repeat(3,1fr)}
.dk{position:absolute;inset:0;display:flex;gap:10px;padding:12px;pointer-events:none}.dk>*{pointer-events:auto}
.dk-menu{flex:none;border-radius:18px;padding:10px 6px;display:flex;flex-direction:column;gap:5px;transition:width .25s}
.dk-menu span{display:flex;align-items:center;gap:7px;padding:6px 7px;border-radius:99px;color:var(--pm);white-space:nowrap;overflow:hidden}
.dk-menu span i{flex:none;width:14px;height:14px;border-radius:4px;background:currentColor;opacity:.75}
.dk-menu span.on{background:var(--pa);color:#fff;box-shadow:0 6px 16px -6px var(--pa)}
.dk-menu hr{border:0;height:1px;background:var(--pl);margin:4px 6px;width:auto}
.nav-side .dk-menu{width:118px}.nav-rail .dk-menu,.nav-bar .dk-menu{width:30px;border-radius:99px}
.nav-rail .dk-menu:hover{width:118px;border-radius:18px}
.dk-main{flex:1;display:grid;grid-template-columns:1.1fr 1fr;gap:10px}
.dk-main .q-c{display:flex;flex-direction:column;justify-content:center;align-items:center;gap:6px}
.dk .cb{transform:scale(.85);margin:-14px 0}
@media (prefers-reduced-motion:reduce){.pv *,.ico,.ico *{animation:none!important}}

/* ---------- v67: more modes, buttons, frames and loaders ---------- */
.ico-mode-amoled{background:#000;border-color:#333}.ico-mode-cream{background:#F8F1E4}.ico-mode-system{background:linear-gradient(135deg,#eef0f8 50%,#0b0d1e 50%)}
.ico-mode-system b:first-child{display:block;left:15px;top:6px;width:14px;height:12px;border-radius:2px;border:1.5px solid var(--c)}
.ico-mode-amoled b:first-child{display:block;left:16px;top:7px;width:12px;height:12px;border-radius:50%;box-shadow:inset -4px -3px 0 0 var(--c)}
.ico-mode-cream b:first-child{display:block;left:16px;top:7px;width:12px;height:12px;border-radius:50%;background:#E8B76B;box-shadow:0 0 8px #E8B76B}
.ico-button-reactor,.ico-button-radar,.ico-button-equalizer,.ico-button-finger{width:26px;margin:0 9px;border-radius:50%}
.ico-button-reactor{background:radial-gradient(circle,#fff 0 18%,var(--c) 30%,transparent 34%)}
.ico-button-reactor b:first-child{display:block;inset:0;border-radius:50%;border:3px dotted var(--c);animation:brSpin 2.4s linear infinite}
.ico-button-reactor b:nth-child(2){display:block;inset:5px;border-radius:50%;border:2px dashed var(--c2);animation:brSpin 1.6s linear infinite reverse}
.ico-button-shield{width:24px;margin:0 10px;background:linear-gradient(var(--c),var(--c2));clip-path:path('M12 0C16 2 20 2 24 3C24 14 20 22 12 26C4 22 0 14 0 3C4 2 8 2 12 0Z');overflow:hidden}
.ico-button-shield b:first-child{display:block;left:0;right:0;height:6px;background:linear-gradient(transparent,rgba(255,255,255,.7),transparent);animation:icSh 1.8s linear infinite}
@keyframes icSh{from{top:-6px}to{top:26px}}
.ico-button-radar{border:1.5px solid color-mix(in srgb,var(--c) 70%,transparent);background:radial-gradient(circle,transparent 40%,color-mix(in srgb,var(--c) 30%,transparent) 42% 44%,transparent 46%);overflow:hidden}
.ico-button-radar b:first-child{display:block;inset:0;border-radius:50%;background:conic-gradient(from 0deg,transparent 70%,var(--c));animation:brSpin 1.6s linear infinite}
.ico-button-equalizer{border:1.5px solid color-mix(in srgb,var(--c) 60%,transparent)}
.ico-button-equalizer b{display:block;bottom:7px;width:3px;height:12px;border-radius:2px;background:linear-gradient(var(--c2),var(--c));transform-origin:bottom;animation:icEq .8s ease-in-out infinite alternate}
.ico-button-equalizer b:nth-child(1){left:5px;animation-delay:-.2s}.ico-button-equalizer b:nth-child(2){left:9.5px;animation-delay:-.5s}.ico-button-equalizer b:nth-child(3){left:14px}.ico-button-equalizer b:nth-child(4){left:18.5px;animation-delay:-.35s}.ico-button-equalizer b:nth-child(5){display:none}
@keyframes icEq{from{transform:scaleY(.25)}to{transform:scaleY(1)}}
.ico-button-crystal{width:24px;margin:0 10px;clip-path:polygon(50% 0,100% 25%,100% 75%,50% 100%,0 75%,0 25%);background:linear-gradient(135deg,#fff,var(--c) 40%,var(--c2));animation:icCr 2.6s ease-in-out infinite}
@keyframes icCr{50%{filter:brightness(1.35) hue-rotate(15deg)}}
.ico-button-finger{background:repeating-radial-gradient(circle at 50% 60%,var(--c) 0 1.5px,transparent 1.5px 4px);-webkit-mask:linear-gradient(#000 70%,transparent);mask:linear-gradient(#000 70%,transparent)}
.ico-button-finger b:first-child{display:block;left:0;right:0;height:2px;background:var(--c2);box-shadow:0 0 6px var(--c2);animation:icSh 1.6s ease-in-out infinite alternate}
.ico-frame-chart b:nth-child(1){inset:1px 0 1px;border-radius:6px}
.ico-frame-chart b:nth-child(2){inset:8px 4px 8px 22px;background:none;border-radius:0;border-bottom:2px solid var(--c2);clip-path:polygon(0 70%,25% 30%,50% 55%,75% 10%,100% 40%,100% 100%,0 100%);background:color-mix(in srgb,var(--c2) 35%,transparent)}
.ico-frame-row b{left:0;right:0;height:1px;border-radius:0;background:color-mix(in srgb,var(--c) 45%,transparent)}
.ico-frame-row b:nth-child(1){top:8px}.ico-frame-row b:nth-child(2){top:17px}.ico-frame-row b:nth-child(3){display:block;top:2px;left:0;width:5px;height:4px;border-radius:2px;background:var(--c)}.ico-frame-row b:nth-child(4){display:block;top:11px;left:0;width:5px;height:4px;border-radius:2px;background:var(--c)}
.ico-frame-neon b:nth-child(1){inset:3px 0;border-radius:7px;background:transparent;border:1.5px solid var(--c);box-shadow:0 0 6px var(--c),inset 0 0 4px var(--c);animation:icNe 1.8s ease-in-out infinite}
@keyframes icNe{50%{box-shadow:0 0 12px var(--c),inset 0 0 6px var(--c)}}
.ico-frame-map b:nth-child(1){inset:0;border-radius:7px;background:radial-gradient(circle,color-mix(in srgb,var(--c) 55%,transparent) 1px,transparent 1.4px) 0 0/5px 5px,color-mix(in srgb,var(--c) 12%,transparent)}
.ico-frame-map b:nth-child(2){left:27px;top:9px;width:6px;height:6px;border-radius:50%;background:var(--c2);box-shadow:0 0 0 0 var(--c2);animation:icP 1.4s ease-out infinite}
.ico-loader-dna b{width:5px;height:5px;border-radius:50%;top:10px;background:var(--c);animation:icDna 1.2s ease-in-out infinite}
.ico-loader-dna b:nth-child(1){left:8px}.ico-loader-dna b:nth-child(2){left:15px;animation-delay:-.2s}.ico-loader-dna b:nth-child(3){left:22px;animation-delay:-.4s}.ico-loader-dna b:nth-child(4){left:29px;animation-delay:-.6s}.ico-loader-dna b:nth-child(5){left:36px;animation-delay:-.8s;background:var(--c2)}
@keyframes icDna{0%,100%{transform:translateY(-7px)}50%{transform:translateY(7px);opacity:.5}}
.ico-loader-heart b:first-child{inset:0;background:none;-webkit-mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 44 26'%3E%3Cpath d='M0 13h14l3-5 4 14 4-20 3 11h16' fill='none' stroke='%23000' stroke-width='2.5' stroke-linejoin='round'/%3E%3C/svg%3E") center/100% 100%;mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 44 26'%3E%3Cpath d='M0 13h14l3-5 4 14 4-20 3 11h16' fill='none' stroke='%23000' stroke-width='2.5' stroke-linejoin='round'/%3E%3C/svg%3E") center/100% 100%;background:linear-gradient(90deg,transparent 0 30%,var(--c) 45%,transparent 60%) 0 0/200% 100%;animation:icHb 1.3s linear infinite}
@keyframes icHb{from{background-position:100% 0}to{background-position:-100% 0}}
.ico-loader-heart b:nth-child(n+2){display:none}
.ico-loader-hourglass b:first-child{left:14px;top:1px;width:16px;height:24px;background:linear-gradient(var(--c2) 0 40%,transparent 40% 60%,var(--c2) 60%);clip-path:polygon(0 0,100% 0,58% 50%,100% 100%,0 100%,42% 50%);animation:icHg 2.4s ease-in-out infinite}
@keyframes icHg{80%{transform:rotate(0)}100%{transform:rotate(180deg)}}
.ico-loader-hourglass b:nth-child(n+2){display:none}
.ico-loader-planet b:nth-child(1){left:15px;top:6px;width:14px;height:14px;border-radius:50%;background:radial-gradient(circle at 35% 35%,#fff,var(--c) 60%)}
.ico-loader-planet b:nth-child(2){left:8px;top:10px;width:28px;height:6px;border-radius:50%;border:1.5px solid var(--c2);transform:rotate(-18deg)}
.ico-loader-planet b:nth-child(3){left:20px;top:2px;width:4px;height:4px;border-radius:50%;background:#fff;transform-origin:2px 11px;animation:brSpin 1.6s linear infinite}
.ico-loader-planet b:nth-child(n+4){display:none}
.ico-loader-petals b:first-child{left:9px;top:-4px;width:26px;height:26px;border-radius:50%;background:conic-gradient(var(--c) 0 10%,transparent 10% 12.5%,color-mix(in srgb,var(--c) 75%,transparent) 12.5% 22.5%,transparent 22.5% 25%,color-mix(in srgb,var(--c) 55%,transparent) 25% 35%,transparent 35% 37.5%,color-mix(in srgb,var(--c) 35%,transparent) 37.5% 47.5%,transparent 47.5% 50%,color-mix(in srgb,var(--c) 20%,transparent) 50% 60%,transparent 60%);-webkit-mask:radial-gradient(circle,transparent 30%,#000 32%);mask:radial-gradient(circle,transparent 30%,#000 32%);animation:brSpin 1.4s steps(8) infinite;transform:scale(.8)}
.ico-loader-petals b:nth-child(n+2){display:none}
.ico-loader-squares b{width:9px;height:9px;border-radius:3px;background:var(--c);animation:icSq 1.6s ease-in-out infinite}
.ico-loader-squares b:nth-child(1){left:12px;top:3px}.ico-loader-squares b:nth-child(2){left:23px;top:3px;animation-delay:-.4s;background:color-mix(in srgb,var(--c) 60%,var(--c2))}.ico-loader-squares b:nth-child(3){left:23px;top:14px;animation-delay:-.8s;background:var(--c2)}.ico-loader-squares b:nth-child(n+4){display:none}
@keyframes icSq{25%{transform:translate(-11px,0)}50%{transform:translate(-11px,11px)}75%{transform:translate(0,11px)}}
/* preview: new modes */
.pv.amoled{--pbg:#000;--pc:rgba(255,255,255,.045)}
.pv.cream{--pt:#2B2118;--pm:#8A7864;--pc:rgba(255,251,243,.82);--pl:rgba(43,33,24,.1)}
/* preview: new buttons */
.btn-reactor .cb-reactor,.btn-shield .cb-shield,.btn-radar .cb-radar,.btn-equalizer .cb-eq,.btn-crystal .cb-crystal,.btn-finger .cb-finger{display:grid}
.cb-reactor,.cb-radar,.cb-eq,.cb-finger{width:170px;height:170px;border-radius:50%;position:relative;place-items:center}
.cb-reactor{background:radial-gradient(circle,color-mix(in srgb,var(--pa) 45%,transparent),transparent 70%)}
.cb-reactor u{position:absolute;border-radius:50%;inset:6px;border:7px dotted var(--pa);animation:brSpin 8s linear infinite}
.cb-reactor u+u{inset:28px;border:9px dashed color-mix(in srgb,var(--pa) 75%,var(--pb));animation-duration:5s;animation-direction:reverse}
.cb-reactor .core{width:72px;height:72px}
.cb-shield{width:150px;height:170px;position:relative;place-items:center;filter:drop-shadow(0 0 calc(var(--pg) * 24px) var(--pa))}
.cb-shield:before{content:"";position:absolute;inset:0;background:linear-gradient(color-mix(in srgb,var(--pa) 85%,#fff),color-mix(in srgb,var(--pb) 70%,var(--pa)));clip-path:path('M75 0C100 12 125 10 150 18C150 95 125 145 75 170C25 145 0 95 0 18C25 10 50 12 75 0Z')}
.cb-shield:after{content:"";position:absolute;left:0;right:0;height:30px;top:0;background:linear-gradient(transparent,rgba(255,255,255,.45),transparent);clip-path:path('M75 0C100 12 125 10 150 18C150 95 125 145 75 170C25 145 0 95 0 18C25 10 50 12 75 0Z');animation:shSw 3s linear infinite}
@keyframes shSw{from{transform:translateY(-30px)}to{transform:translateY(170px)}}
.cb-shield .power{position:relative;z-index:1}
.cb-radar{background:radial-gradient(circle,transparent 31%,color-mix(in srgb,var(--pa) 35%,transparent) 32% 33%,transparent 34% 63%,color-mix(in srgb,var(--pa) 35%,transparent) 64% 65%,transparent 66%),color-mix(in srgb,var(--pbg) 80%,var(--pa));border:2px solid color-mix(in srgb,var(--pa) 60%,transparent);overflow:hidden}
.cb-radar:before{content:"";position:absolute;inset:0;border-radius:50%;background:conic-gradient(from 0deg,transparent 75%,color-mix(in srgb,var(--pa) 70%,transparent));animation:brSpin 2.5s linear infinite}
.cb-radar b{position:relative;font:900 22px 'Space Grotesk',sans-serif;letter-spacing:3px;color:var(--pa);text-shadow:0 0 14px var(--pa)}
.cb-eq{border:3px solid color-mix(in srgb,var(--pa) 50%,transparent);display:none;grid-auto-flow:column;gap:6px;align-content:center;justify-content:center;box-shadow:0 0 calc(var(--pg) * 30px) color-mix(in srgb,var(--pa) 40%,transparent)}
.btn-equalizer .cb-eq{display:grid}
.cb-eq i{width:10px;height:70px;border-radius:6px;background:linear-gradient(var(--pb),var(--pa),var(--pb));transform-origin:center;animation:eqP .9s ease-in-out infinite alternate}
.cb-eq i:nth-child(2){animation-delay:-.3s}.cb-eq i:nth-child(3){animation-delay:-.6s;height:90px}.cb-eq i:nth-child(4){animation-delay:-.15s}.cb-eq i:nth-child(5){animation-delay:-.45s;height:56px}
@keyframes eqP{from{transform:scaleY(.25)}to{transform:scaleY(1)}}
.cb-crystal{width:160px;height:170px;position:relative;place-items:center;filter:drop-shadow(0 0 calc(var(--pg) * 26px) var(--pa))}
.cb-crystal:before{content:"";position:absolute;inset:0;clip-path:polygon(50% 0,100% 25%,100% 75%,50% 100%,0 75%,0 25%);background:conic-gradient(from 30deg,color-mix(in srgb,var(--pa) 90%,#fff),var(--pa),color-mix(in srgb,var(--pb) 70%,var(--pa)),color-mix(in srgb,var(--pa) 60%,#fff),var(--pa),var(--pb),color-mix(in srgb,var(--pa) 90%,#fff));animation:icCr 3s ease-in-out infinite}
.cb-crystal:after{content:"";position:absolute;inset:44px 40px;clip-path:polygon(50% 0,100% 25%,100% 75%,50% 100%,0 75%,0 25%);background:radial-gradient(circle,#fff,color-mix(in srgb,var(--pa) 50%,#fff))}
.cb-crystal .power{position:relative;z-index:1;stroke:var(--pa)}
.cb-finger{background:repeating-radial-gradient(circle at 50% 46%,color-mix(in srgb,var(--pa) 85%,transparent) 0 3px,transparent 3px 10px);-webkit-mask:radial-gradient(circle at 50% 46%,#000 58%,transparent 60%);mask:radial-gradient(circle at 50% 46%,#000 58%,transparent 60%);overflow:hidden}
.cb-finger:after{content:"";position:absolute;left:10%;right:10%;height:3px;background:var(--pb);box-shadow:0 0 12px var(--pb);animation:fgS 2s ease-in-out infinite alternate}
@keyframes fgS{from{top:12%}to{top:80%}}
/* preview: new server frames */
.frame-chart .q-srv .q-png{display:flex;flex-direction:column;align-items:flex-end;gap:3px}
.frame-chart .q-srv .q-png:after{content:"";width:46px;height:14px;background:linear-gradient(currentColor,currentColor) 0 100%/100% 0 no-repeat;-webkit-mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 46 14'%3E%3Cpath d='M1 10L7 6 13 9 19 4 25 7 31 3 37 8 45 5' fill='none' stroke='%23000' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 46 14'%3E%3Cpath d='M1 10L7 6 13 9 19 4 25 7 31 3 37 8 45 5' fill='none' stroke='%23000' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");background:currentColor}
.frame-row .q-list{gap:0}.frame-row .q-list .q-c{background:none;border:0;border-bottom:1px solid var(--pl);border-radius:0;backdrop-filter:none;box-shadow:none;padding:8px 2px}.frame-row .q-fl{width:20px;height:20px;background:none}.frame-row .q-tg{display:none}
.frame-row .on-srv b{color:var(--pa)}
.frame-neon .q-list .q-c{background:color-mix(in srgb,#07080F 90%,var(--pa));border:1.5px solid var(--pa);box-shadow:0 0 calc(var(--pg) * 14px) var(--pa);backdrop-filter:none}
.pv.light.frame-neon .q-list .q-c{background:#fff}
.frame-neon .on-srv{border-color:#4DF5B4!important;box-shadow:0 0 calc(var(--pg) * 16px) #4DF5B4!important}
.frame-neon .q-sn b{text-shadow:0 0 8px var(--pa)}
.frame-map .q-list .q-srv{flex-direction:column;align-items:flex-start;gap:6px;min-height:84px;justify-content:flex-end;background-image:radial-gradient(circle at 70% 45%,var(--pa) 0 3px,color-mix(in srgb,var(--pa) 35%,transparent) 4px 7px,transparent 8px),radial-gradient(circle,color-mix(in srgb,var(--pt) 22%,transparent) 1px,transparent 1.5px);background-size:auto,7px 7px;position:relative}
.frame-map .q-sn{width:100%}.frame-map .q-png{position:absolute;top:12px;inset-inline-end:12px}.frame-map .q-list{gap:6px}
/* preview: new loaders */
.ld-dna .l-dna,.ld-heart .l-heart,.ld-hourglass .l-hourglass,.ld-planet .l-planet,.ld-petals .l-petals,.ld-squares .l-squares{display:flex}
.l-dna{gap:5px;align-items:center;height:30px}.l-dna i{width:7px;height:7px;border-radius:50%;background:var(--pa);animation:icDna 1.4s ease-in-out infinite}.l-dna i:nth-child(even){background:var(--pb)}
.l-dna i:nth-child(2){animation-delay:-.2s}.l-dna i:nth-child(3){animation-delay:-.4s}.l-dna i:nth-child(4){animation-delay:-.6s}.l-dna i:nth-child(5){animation-delay:-.8s}.l-dna i:nth-child(6){animation-delay:-1s}
.l-heart{width:90px;height:30px;-webkit-mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 90 30'%3E%3Cpath d='M0 15h30l5-7 7 19 8-26 6 14h34' fill='none' stroke='%23000' stroke-width='3' stroke-linejoin='round' stroke-linecap='round'/%3E%3C/svg%3E") center/100% 100%;mask:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 90 30'%3E%3Cpath d='M0 15h30l5-7 7 19 8-26 6 14h34' fill='none' stroke='%23000' stroke-width='3' stroke-linejoin='round' stroke-linecap='round'/%3E%3C/svg%3E") center/100% 100%;background:linear-gradient(90deg,color-mix(in srgb,var(--pa) 18%,transparent) 0 35%,var(--pa) 50%,color-mix(in srgb,var(--pa) 18%,transparent) 65%) 0 0/200% 100%;animation:icHb 1.4s linear infinite}
.l-hourglass{width:20px;height:30px;background:linear-gradient(var(--pb) 0 40%,transparent 40% 60%,var(--pb) 60%);clip-path:polygon(0 0,100% 0,58% 50%,100% 100%,0 100%,42% 50%);animation:icHg 2.6s ease-in-out infinite;outline:2px solid var(--pa)}
.l-planet{width:44px;height:30px;position:relative}.l-planet i{position:absolute}.l-planet i:nth-child(1){left:13px;top:6px;width:18px;height:18px;border-radius:50%;background:radial-gradient(circle at 35% 35%,#fff,var(--pa) 60%)}
.l-planet i:nth-child(2){left:2px;top:11px;width:40px;height:8px;border-radius:50%;border:2px solid var(--pb);transform:rotate(-18deg)}.l-planet i:nth-child(3){left:20px;top:0;width:5px;height:5px;border-radius:50%;background:#fff;transform-origin:2.5px 15px;animation:brSpin 2s linear infinite}
.l-petals{width:32px;height:32px;border-radius:50%;background:conic-gradient(var(--pa) 0 10%,transparent 10% 12.5%,color-mix(in srgb,var(--pa) 80%,transparent) 12.5% 22.5%,transparent 22.5% 25%,color-mix(in srgb,var(--pa) 60%,transparent) 25% 35%,transparent 35% 37.5%,color-mix(in srgb,var(--pa) 45%,transparent) 37.5% 47.5%,transparent 47.5% 50%,color-mix(in srgb,var(--pa) 30%,transparent) 50% 60%,transparent 60% 62.5%,color-mix(in srgb,var(--pa) 18%,transparent) 62.5% 72.5%,transparent 72.5%);-webkit-mask:radial-gradient(circle,transparent 28%,#000 30%);mask:radial-gradient(circle,transparent 28%,#000 30%);animation:brSpin 1.6s steps(8) infinite}
.l-squares{width:30px;height:30px;position:relative}.l-squares i{position:absolute;width:13px;height:13px;border-radius:4px;background:var(--pa);animation:lSq 2s ease-in-out infinite}
.l-squares i:nth-child(1){left:16px;top:0}.l-squares i:nth-child(2){left:16px;top:16px;background:var(--pb);animation-delay:-.5s}.l-squares i:nth-child(3){left:0;top:16px;opacity:.5;animation-delay:-1s}
@keyframes lSq{25%{transform:translate(-16px,0)}50%{transform:translate(-16px,16px)}75%{transform:translate(0,16px)}}
@media (prefers-reduced-motion:reduce){.ico *,.ico,.cb *,.cb>*,.ld *{animation:none!important}}
.bblk{padding:0}
/* v68: sections of this page */
.bcat{display:grid;grid-template-columns:repeat(3,1fr);gap:8px;margin-bottom:16px}
.bcat button{display:flex;align-items:center;gap:10px;text-align:start;padding:12px 14px;border-radius:16px;border:1.5px solid var(--line);background:var(--panel);color:var(--text);font:inherit;cursor:pointer;transition:.2s}
.bcat button i{font-style:normal;font-size:22px;width:40px;height:40px;display:grid;place-items:center;border-radius:12px;background:color-mix(in srgb,var(--app-a) 12%,transparent)}
.bcat button span{display:flex;flex-direction:column;font-weight:800}.bcat button small{font-weight:400;color:var(--muted);font-size:11.5px}
.bcat button.on{border-color:var(--app-a);background:color-mix(in srgb,var(--app-a) 9%,var(--panel));box-shadow:0 10px 26px -16px var(--app-a)}
.bcat button:focus-visible{outline:2px solid var(--app-a);outline-offset:2px}
#brF.nopv{grid-template-columns:minmax(0,1fr)}#brF.nopv .pvw{display:none}
@media(max-width:700px){.bcat{grid-template-columns:1fr}.bcat button small{display:none}}
/* browser card */
.wb{display:grid;grid-template-columns:minmax(0,1fr) 260px;gap:18px;align-items:start}@media(max-width:820px){.wb{grid-template-columns:1fr}}
.wb-sw{display:flex!important;flex-direction:row!important;justify-content:flex-start;gap:12px;align-items:center;padding:12px 14px;border-radius:14px;border:1.5px solid var(--line);cursor:pointer}
.wb-sw input{flex:none;margin:0;width:20px;height:20px;accent-color:var(--app-a)}.wb-sw span{display:flex;flex-direction:column}.wb-sw small{color:var(--muted);font-size:11.5px}
.wb-pv{border-radius:22px;padding:14px;background:linear-gradient(170deg,#11142b,#070915);color:#e8eaff;box-shadow:0 18px 40px -22px var(--app-a);display:flex;flex-direction:column;gap:12px;min-height:300px}
.wb-bar{display:flex;align-items:center;gap:8px;padding:8px 12px;border-radius:12px;background:rgba(255,255,255,.07);font-size:11.5px;color:#9aa0c8}.wb-bar i{width:8px;height:8px;border-radius:50%;background:#4DF5B4;box-shadow:0 0 8px #4DF5B4}
.wb-logo{text-align:center;font:800 30px 'Space Grotesk',sans-serif;letter-spacing:-1px;margin-top:8px;color:#4285F4}.wb-logo b{color:#EA4335}.wb-logo u{color:#FBBC05;text-decoration:none}.wb-logo s{color:#34A853;text-decoration:none}
.wb-search{padding:10px 14px;border-radius:99px;background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.12);font-size:12px;color:#aab}
.wb-tiles{display:grid;grid-template-columns:repeat(3,1fr);gap:8px}
.wb-tiles a{display:flex;flex-direction:column;align-items:center;gap:5px;font-size:10.5px;color:#cfd3f5;text-decoration:none;min-width:0}
.wb-tiles a b{width:38px;height:38px;border-radius:12px;display:grid;place-items:center;font:800 15px 'Space Grotesk',sans-serif;color:#fff;background:linear-gradient(135deg,var(--app-a),var(--app-b))}
.wb-tiles a span{max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.wb-ip{margin-top:auto;text-align:center;font-size:11px;color:#4DF5B4}
.ico-flag-image b:first-child{display:block;left:7px;top:5px;width:30px;height:17px;border-radius:4px;background:linear-gradient(#000 0 33%,#DD0000 33% 66%,#FFCE00 66%);box-shadow:0 2px 6px rgba(0,0,0,.3)}
.ico-flag-emoji b:first-child{display:block;left:12px;top:1px;font-size:20px;line-height:24px}.ico-flag-emoji b:first-child:after{content:"🇩🇪"}
.ico-flag-code b:first-child{display:block;left:8px;top:5px;width:28px;height:17px;border-radius:5px;background:linear-gradient(135deg,var(--c),var(--c2));color:#fff;font:800 10px/17px sans-serif;text-align:center}.ico-flag-code b:first-child:after{content:"DE"}
.bblk-cats{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:8px}
.bblk-c{position:relative;cursor:pointer}.bblk-c input{position:absolute;opacity:0}
.bblk-c span{display:grid;grid-template-columns:auto 1fr;column-gap:10px;align-items:center;padding:10px 12px;border-radius:12px;border:1.5px solid var(--line);font-weight:700;transition:.2s}
.bblk-c i{grid-row:span 2;font-style:normal;font-size:22px}.bblk-c small{font-weight:400;color:var(--muted);font-size:11px}
.bblk-c input:checked+span{border-color:var(--bad,#ef4444);background:color-mix(in srgb,var(--bad,#ef4444) 9%,transparent)}
.bblk-c input:focus-visible+span{outline:2px solid var(--app-a);outline-offset:2px}
</style>
<main class="wrap">
<form method="post" enctype="multipart/form-data" class="br-grid" id="brF" oninput="pv()" onchange="pv()"><?= csrf_field() ?><input type="hidden" name="action" value="save">
<div>
<nav class="bcat" role="tablist" aria-label="بخش">
  <button type="button" class="on" data-cat="look" role="tab"><i>🎨</i><span>ظاهر<small>قالب، دکمه، پس‌زمینه</small></span></button>
  <button type="button" data-cat="brand" role="tab"><i>🏷</i><span>برند و لینک‌ها<small>اسم، لوگو، پشتیبانی</small></span></button>
  <button type="button" data-cat="web" role="tab"><i>🌐</i><span>مرورگر<small>میان‌برها و سایت‌های مسدود</small></span></button>
</nav>
<div data-c="look">
<div class="plat" role="tablist" aria-label="دستگاه"><button type="button" class="on" data-plat="a" role="tab">📱 ظاهر اندروید</button><button type="button" data-plat="w" role="tab">🖥 ظاهر ویندوز</button></div>
<div id="lookA"><?= $lookHtml('', $c) ?></div>
<div id="lookW" hidden>
  <section class="card" style="margin-bottom:16px">
    <label class="check"><input type="checkbox" name="w_same" value="1" <?= (int)$c['w_same'] ? 'checked' : '' ?>> ویندوز هم مثل اندروید باشد</label>
    <p class="muted small" style="margin:6px 0 0">خاموشش کنید تا ویندوز قالب، دکمه، پس‌زمینه و بقیه ظاهر خودش را داشته باشد.</p>
    <div class="br-q">منوی برنامه در ویندوز</div>
    <div class="br-opts"><?php $opts('nav', APP_NAVS, $c['nav']); ?></div>
  </section>
  <div class="wsame" id="wSameNote" role="status"><span>🔗 الان ظاهر ویندوز <b>همان ظاهر اندروید</b> است؛ برای همین گزینه‌های زیر کم‌رنگ و قفل‌اند.</span>
    <button type="button" class="btn primary sm" id="wSplit">جدا کردن و ویرایش ظاهر ویندوز</button></div>
  <div id="lookWf"><?= $lookHtml('w_', $w) ?></div>
</div>
<section class="card" style="margin-top:16px">
  <div class="section-head"><h2>پرچم کشورها</h2><span class="muted small">کنار اسم سرورها؛ برای اندروید و ویندوز</span></div>
  <div class="br-opts"><?php foreach (APP_FLAG_STYLES as $k => $l): ?><label class="br-opt"><input type="radio" name="flags" value="<?= $k ?>" <?= $c['flags'] === $k ? 'checked' : '' ?>><span><i class="ico ico-flag-<?= $k ?>" aria-hidden="true"><b></b><b></b><b></b></i><?= h($l) ?></span></label><?php endforeach; ?></div>
  <p class="muted small" style="margin:8px 0 0">«پرچم واقعی» روی همه دستگاه‌ها یکسان و مرتب دیده می‌شود (ویندوز اموجی پرچم ندارد و فقط کد مثل DE را نشان می‌داد).</p>
</section>
</div>
<div data-c="brand" hidden>
<section class="card">
  <div class="section-head"><h2>هویت برند</h2></div>
  <div class="grid">
    <label>اسم برنامه<input name="name" maxlength="40" value="<?= h($c['name']) ?>" placeholder="<?= h(app_brand_name()) ?>"></label>
    <label>شعار<input name="slogan" maxlength="80" value="<?= h($c['slogan']) ?>"></label>
    <label>حرف لوگو (بدون تصویر)<input name="short" maxlength="2" value="<?= h($c['short']) ?>" placeholder="<?= h(mb_substr(app_brand_name(), 0, 1)) ?>"></label>
  </div>
</section>
<?php include __DIR__ . '/includ/app_logos.php'; ?>
<section class="card" style="margin-top:16px">
  <div class="section-head"><h2>لینک‌ها و متن</h2></div>
  <div class="grid">
    <label>صفحه خرید و تمدید<input name="buy_url" dir="ltr" value="<?= h($c['buy_url']) ?>" placeholder="خالی = ربات تلگرام"></label>
    <label>پشتیبانی<input name="support_url" dir="ltr" value="<?= h($c['support_url']) ?>" placeholder="https://t.me/support"></label>
    <label>آموزش<input name="tutorial_url" dir="ltr" value="<?= h($c['tutorial_url']) ?>"></label>
    <label>کانال<input name="channel_url" dir="ltr" value="<?= h($c['channel_url']) ?>"></label>
    <label class="check full"><input type="checkbox" name="buy_login" value="1" <?= $c['buy_login'] ? 'checked' : '' ?>> نام کاربری و رمز برنامه در پیام خرید ربات هم فرستاده شود</label>
    <label class="check full"><input type="checkbox" name="site_hidden" value="1" <?= $c['site_hidden'] ? 'checked' : '' ?>> صفحه خرید داخل خود برنامه باز شود و آدرسش دیده نشود</label>
    <label>زبان پیش‌فرض<select name="lang"><?php foreach (OV_LANGS as $lk => $ln): ?><option value="<?= $lk ?>" <?= $c['lang'] === $lk ? 'selected' : '' ?>><?= ov_protect($ln) ?></option><?php endforeach; ?></select></label>
    <label class="full">اطلاعیه بالای صفحه اصلی (خالی = هیچ)<textarea name="notice" rows="2" maxlength="300"><?= h($c['notice']) ?></textarea></label>
    <label class="check full"><input type="checkbox" name="renew_on" value="1" <?= $c['renew_on'] ? 'checked' : '' ?>> تمدید اشتراک از داخل برنامه با درگاه OverPay (گزارش هر تمدید در ربات برایتان می‌آید)</label>
  </div>
</section>
</div>
<div data-c="web" hidden>
<section class="card">
  <div class="section-head"><h2>مرورگر امن داخل برنامه</h2><span class="muted small">IP کاربر مخفی، سایت‌های تحریم‌شده باز</span></div>
  <div class="wb">
    <div class="wb-side">
      <label class="wb-sw"><input type="checkbox" name="browser_on" value="1" <?= $c['browser_on'] ? 'checked' : '' ?>><span><b>مرورگر روشن باشد</b><small>دکمه 🌐 بالای صفحه اصلی برنامه</small></span></label>
      <label style="margin-top:12px;display:block">میان‌برهای صفحه شروع — هر خط «اسم | آدرس»<textarea name="browser_links" id="wbLinks" rows="6" dir="auto" placeholder="کانال ما | https://t.me/channel&#10;گوگل | google.com"><?= h($c['browser_links']) ?></textarea></label>
      <p class="muted small" style="margin:6px 0 0">خالی بگذارید تا گوگل، یوتیوب، ChatGPT، گیت‌هاب، ویکی‌پدیا و X نشان داده شود.</p>
    </div>
    <div class="wb-pv" aria-label="پیش‌نمایش صفحه شروع مرورگر">
      <div class="wb-bar"><i></i><span>جستجو یا آدرس سایت…</span></div>
      <div class="wb-logo">G<b>o</b><u>o</u>g<s>l</s>e</div>
      <div class="wb-search">🔍 <span>جستجو در گوگل</span></div>
      <div class="wb-tiles" id="wbTiles"></div>
      <div class="wb-ip">🛡 IP شما مخفی است</div>
    </div>
  </div>
</section>
<section class="card" style="margin-top:16px">
    <?php $bOn = array_filter(explode(',', (string)$c['browser_block'])); $bl = app_browser_block($c); ?>
    <div class="bblk">
      <div class="section-head" style="margin-bottom:0"><h2>سایت‌های مسدود</h2></div>
      <p class="muted small" style="margin:4px 0 10px">کاربرها این سایت‌ها را در مرورگر برنامه نمی‌توانند باز کنند (زیرصفحه‌ها و زیردامنه‌ها هم بسته می‌شوند). روی اتصال VPN خود گوشی اثری ندارد.</p>
      <div class="bblk-cats"><?php foreach (APP_BLOCK_CATS as $k => $x): ?>
        <label class="bblk-c"><input type="checkbox" name="browser_block[]" value="<?= $k ?>" <?= in_array($k, $bOn, true) ? 'checked' : '' ?>><span><i><?= $x['icon'] ?></i><?= h($x['label']) ?><small><?= $x['d'] ? fa_num(count($x['d'])) . ' سایت' : '' ?><?= $x['d'] && ($x['k'] || $x['t']) ? ' + ' : '' ?><?= $x['t'] ? 'پسوندهای ' . h(implode(' ', array_map(fn($t) => str_starts_with($t, 'xn--') ? '' : '.' . $t, $x['t']))) : ($x['k'] ? 'کلمه‌های کلیدی' : '') ?><?= !empty($x['safe']) ? ' · جستجوی امن گوگل' : '' ?></small></span></label>
      <?php endforeach; ?></div>
      <label style="margin-top:10px;display:block">سایت‌ها یا کلمه‌های دیگر — هر خط یکی (مثلاً <code dir="ltr">example.com</code> یا فقط یک کلمه مثل <code dir="ltr">casino</code>)<textarea name="browser_block_list" rows="3" dir="ltr" placeholder="example.com&#10;badsite.net&#10;casino"><?= h($c['browser_block_list']) ?></textarea></label>
      <label style="margin-top:8px;display:block">استثنا — این‌ها همیشه باز می‌شوند، حتی اگر در دسته‌های بالا باشند (مثلاً سایت بانک‌تان با .ir)<textarea name="browser_allow_list" rows="2" dir="ltr" placeholder="shaparak.ir"><?= h($c['browser_allow_list']) ?></textarea></label>
      <p class="muted small" style="margin:6px 0 0">الان <?= fa_num(count($bl['domains'])) ?> سایت، <?= fa_num(count($bl['keywords'])) ?> کلمه و <?= fa_num(count($bl['tlds'])) ?> پسوند بسته است. بعد از ذخیره، حداکثر تا ۳ دقیقه در برنامه کاربرها اعمال می‌شود.</p>
    </div>
</section>
</div>
<div style="margin-top:16px;position:sticky;bottom:12px;z-index:5"><button class="btn primary" style="box-shadow:0 10px 30px -10px var(--app-a)">ذخیره و اعمال در برنامه</button></div>
</div>

<div class="pvw">
  <div class="pv-dev" role="tablist" aria-label="دستگاه"><button type="button" class="on" data-d="phone">📱 گوشی</button><button type="button" data-d="desk">🖥 ویندوز</button></div>
  <div class="pv-tabs" role="tablist" aria-label="صفحه"><button type="button" data-t="login">ورود</button><button type="button" class="on" data-t="home">خانه</button><button type="button" data-t="servers">سرورها</button><button type="button" data-t="chat">چت</button><button type="button" data-t="devices">دستگاه‌ها</button></div>
  <div class="pv" id="pv" aria-label="پیش‌نمایش زنده">
    <div class="pv-in">
      <i class="pv-blob pv-b1"></i><i class="pv-blob pv-b2"></i><canvas id="pvBg" class="pv-cv" aria-hidden="true"></canvas>
      <div class="phone-only" style="position:absolute;inset:0">
      <!-- login -->
      <div class="scr" data-s="login" style="justify-content:center;padding-bottom:30px">
        <div class="q-lg" style="width:64px;height:64px;border-radius:20px;align-self:center;font-size:26px" data-logo></div>
        <div class="q-nm" style="text-align:center;font-size:16px" data-name></div><div class="q-sub" style="text-align:center;margin-top:-6px" data-slogan></div>
        <div class="q-c" style="display:flex;flex-direction:column;gap:8px;margin-top:10px"><div class="q-inp">نام کاربری</div><div class="q-inp">رمز عبور</div><div class="q-pbtn">ورود</div></div>
        <div class="ld" data-ld></div><div class="q-mut" style="text-align:center;font-size:9.5px">ورود با کد یا QR از دستگاه دیگر</div>
      </div>
      <!-- home -->
      <div class="scr on" data-s="home">
        <div class="q-top"><span class="q-lg" data-logo></span><div><div class="q-nm" data-name></div><div class="q-sub">اشتراک ۵۰ گیگ</div></div><span class="q-rb"></span></div>
        <div class="q-st">● متصل</div><div class="q-tm">01:24:08</div>
        <div class="cb" data-cb></div>
        <div class="q-c q-srv"><span class="q-fl">DE</span><div class="q-sn"><b>آلمان - گیم</b><span class="q-tg g">🎮 گیم</span><span class="q-tg">VLESS</span></div><span class="q-png">48ms</span></div>
        <div class="q-c" style="display:flex;justify-content:space-between"><div><b style="font-size:15px;direction:ltr;display:block">31.6 GB</b><span class="q-mut">حجم باقی‌مانده</span></div><div><b style="font-size:15px;display:block">۱۲</b><span class="q-mut">روز مانده</span></div></div>
      </div>
      <!-- servers -->
      <div class="scr" data-s="servers">
        <div class="q-nm" style="font-size:16px">سرورها</div>
        <div class="q-inp">جستجو…</div>
        <div class="q-chips"><span>همه ۸</span><span>DE ۳</span><span>NL ۲</span><span>TR ۲</span></div>
        <div class="q-list">
          <div class="q-c q-srv on-srv"><span class="q-fl">DE</span><div class="q-sn"><b>آلمان - گیم</b><span class="q-tg g">🎮 گیم</span><span class="q-tg">REALITY</span></div><span class="q-png">48ms</span></div>
          <div class="q-c q-srv"><span class="q-fl">NL</span><div class="q-sn"><b>هلند - دانلود</b><span class="q-tg">⬇️ دانلود</span></div><span class="q-png">92ms</span></div>
          <div class="q-c q-srv"><span class="q-fl">TR</span><div class="q-sn"><b>ترکیه</b><span class="q-tg">⚡ پرسرعت</span></div><span class="q-png w">210ms</span></div>
          <div class="q-c q-srv"><span class="q-fl">FI</span><div class="q-sn"><b>فنلاند</b><span class="q-tg">✨ جدید</span></div><span class="q-png">120ms</span></div>
        </div>
        <div class="ld" data-ld></div>
      </div>
      <!-- chat -->
      <div class="scr" data-s="chat">
        <div class="q-nm" style="font-size:16px">پشتیبانی</div>
        <div class="q-bub me">سلام، سرور آلمان کند شده</div>
        <div class="q-bub ad q-c">سلام وقت بخیر 🌹 لطفاً یک بار برنامه را ببندید و باز کنید.</div>
        <div class="q-bub me">درست شد، ممنون 🙏</div>
        <div style="flex:1"></div><div class="q-inp" style="border-radius:99px">پیام بنویسید…</div>
      </div>
      <!-- devices -->
      <div class="scr" data-s="devices">
        <div class="q-nm" style="font-size:16px">دستگاه‌ها <span class="q-mut" style="font-weight:400">۲ از ۳</span></div>
        <div class="q-c q-dv"><span class="q-fl">📱</span><div class="q-sn"><b>Galaxy A54 <span class="q-tg">اصلی</span></b><span class="q-mut">همین دستگاه</span></div><span class="q-ok">●</span></div>
        <div class="q-c q-dv"><span class="q-fl">🖥</span><div class="q-sn"><b>Windows 11</b><span class="q-mut">۳ دقیقه پیش</span></div><span class="q-mut">✕</span></div>
        <div class="q-c" style="text-align:center"><b>افزودن دستگاه با کد</b><div class="q-tm" style="font-size:20px;margin-top:4px">K7Q2 · M9XD</div></div>
      </div>
      <div class="q-nav q-c"><span class="on"><i></i>اتصال</span><span><i></i>سرورها</span><span><i></i>تست سرعت</span><span><i></i>حساب</span></div>
      </div>
      <!-- Windows: the menu and the home screen; the other tabs reuse the screens above -->
      <div class="dk desk-only">
        <div class="dk-menu q-c"><span class="on"><i></i>اتصال</span><span><i></i>سرورها</span><span><i></i>تست سرعت</span><hr><span><i></i>پشتیبانی</span><span><i></i>تنظیمات</span><span><i></i>حساب</span></div>
        <div class="dk-main"><div class="q-c"><div class="q-st">● متصل</div><div class="cb" data-cb></div><div class="q-tm" style="font-size:16px">01:24:08</div></div>
          <div style="display:flex;flex-direction:column;gap:8px"><div class="q-c q-srv" style="flex-direction:row"><span class="q-fl">DE</span><div class="q-sn"><b>آلمان - گیم</b><span class="q-tg g">🎮 گیم</span></div><span class="q-png">48ms</span></div>
          <div class="q-c" style="align-items:stretch"><span class="q-mut">دانلود</span><b style="font-size:14px;direction:ltr">12.4 MB/s</b></div><div class="q-c" style="align-items:stretch"><span class="q-mut">حجم باقی‌مانده</span><b style="font-size:14px;direction:ltr">31.6 GB</b></div></div></div>
      </div>
    </div>
  </div>
  <p class="muted small" style="text-align:center">پیش‌نمایش زنده — با هر تغییر به‌روز می‌شود<span id="pvNav"></span></p>
</div>
</form>
</main>
<script>
var TH={galaxy:'#05061A',neon:'#030308',glass:'#0E1222',ocean:'#031522',sunset:'#1A0B16',light:'#05061A'};
var DEFN=<?= json_encode(app_brand_name(), JSON_UNESCAPED_UNICODE) ?>, LOGO=<?= json_encode((string)app_logo_img()) ?>;
var CB='<div class="cb-pulse"><i></i><i></i><b></b><div class="core">'+pw()+'</div></div><div class="cb-orbit"><u></u><u></u><div class="core">'+pw()+'</div></div><div class="cb-neon"></div><div class="cb-slider">بکشید تا وصل شوید</div><div class="cb-liquid"><i></i><i></i><b>63٪<small>حجم باقی</small></b></div><div class="cb-tile">'+pw()+'<div><b>متصل</b><br><small>آلمان · 48ms</small></div></div>'
 +'<div class="cb-reactor"><u></u><u></u><div class="core">'+pw()+'</div></div><div class="cb-shield">'+pw()+'</div><div class="cb-radar"><b>ON</b></div><div class="cb-eq"><i></i><i></i><i></i><i></i><i></i></div><div class="cb-crystal">'+pw()+'</div><div class="cb-finger"></div>';
var LD='<span class="l-ring"></span><span class="l-dots"><i></i><i></i><i></i></span><span class="l-wave"><i></i><i></i><i></i><i></i><i></i></span><span class="l-pulse"><i></i><i></i></span><span class="l-skeleton"><i></i><i></i></span><span class="l-bar"><i></i></span><span class="l-orbit"><i></i></span><span class="l-dna"><i></i><i></i><i></i><i></i><i></i><i></i></span><span class="l-heart"></span><span class="l-hourglass"></span><span class="l-planet"><i></i><i></i><i></i></span><span class="l-petals"></span><span class="l-squares"><i></i><i></i><i></i></span>';
function pw(){return '<svg class="power" viewBox="0 0 24 24" fill="none" stroke="#fff" stroke-width="2.4" stroke-linecap="round" aria-hidden="true"><path d="M12 3v8"/><path d="M6.3 6.8a8 8 0 1 0 11.4 0"/></svg>';}
document.querySelectorAll('[data-cb]').forEach(function(e){e.innerHTML=CB;});
document.querySelectorAll('[data-ld]').forEach(function(e){e.innerHTML=LD;});
var f=document.getElementById('brF'),p=document.getElementById('pv'),dev='phone',P='',tab='home';
// which platform's options feed the preview: Windows uses its own unless «same as Android» is on
function lp(){return P==='w_'&&!f.w_same.checked?'w_':'';}
function box(){return document.getElementById(P==='w_'?'lookWf':'lookA');}
function val(n){var e=f.querySelector('[name='+lp()+n+']:checked');return e?e.value:'';}
function inp(n){return f.elements[lp()+n];}
function pv(){
 var q=lp(),pr=f.querySelector('[name='+q+'preset]:checked'),custom=!pr||pr.value==='custom';
 if(pr&&!custom){inp('accent').value=pr.dataset.a;inp('accent2').value=pr.dataset.b;}
 var mode=val('mode'); if(pr&&pr.value==='daynight')mode='auto';
 if(pr&&pr.dataset.mode&&!pv.lock){var mr=f.querySelector('[name='+q+'mode][value='+pr.dataset.mode+']');if(mr&&!mr.checked&&pv.last!==pr.value){mr.checked=true;mode=pr.dataset.mode;}}
 if(pr)pv.last=pr.value;
 var h=new Date().getHours(), sys=window.matchMedia&&matchMedia('(prefers-color-scheme: light)').matches;
 var light=mode==='light'||mode==='cream'||(mode==='system'&&sys)||(mode==='auto'&&h>=7&&h<19);
 p.style.setProperty('--pa',inp('accent').value);p.style.setProperty('--pb',inp('accent2').value);
 p.style.setProperty('--pbg',light?(mode==='cream'?'#F8F1E4':'#F3F5FB'):mode==='amoled'?'#000':custom?(TH[inp('theme').value]||'#05061A'):(pr.dataset.bg||'#05061A'));
 p.style.setProperty('--pg',(inp('glow').value/100).toFixed(2));p.style.setProperty('--pblur',inp('blur').value+'px');
 document.querySelectorAll('[data-glv]').forEach(function(e){e.textContent=e.closest('[id^=look]').querySelector('[name$=glow]').value;});
 document.querySelectorAll('[data-blv]').forEach(function(e){e.textContent=e.closest('[id^=look]').querySelector('[name$=blur]').value;});
 p.className='pv'+(light?' light':'')+(mode==='cream'&&light?' cream':'')+(mode==='amoled'&&!light?' amoled':'')+(dev==='desk'?' desk':'')+' t-'+tab+' card-'+val('card')+' btn-'+val('button')+' frame-'+val('frame')+' nav-'+(f.querySelector('[name=nav]:checked')||{value:'bar'}).value+' pv-bg-'+val('bg')+' eff-'+val('effect');
 document.querySelectorAll('[data-ld]').forEach(function(e){e.className='ld ld-'+val('loader');});
 document.querySelectorAll('[data-name]').forEach(function(e){e.textContent=f.name.value||DEFN;});
 document.querySelectorAll('[data-slogan]').forEach(function(e){e.textContent=f.slogan.value;});
 document.querySelectorAll('[data-logo]').forEach(function(e){if(!e.querySelector('img'))e.textContent=(f.short.value||f.name.value||DEFN).slice(0,1);});
 ['','w_'].forEach(function(x){var bx=document.getElementById(x?'lookWf':'lookA'),c=bx.querySelector('[name='+x+'preset]:checked');
   bx.querySelector('[data-cust]').style.opacity=(!c||c.value==='custom')?1:.55;
   var bt=bx.querySelector('[name='+x+'button]:checked');bx.querySelector('[data-eff]').hidden=!!bt&&bt.value!=='pulse';
   var cd=bx.querySelector('[name='+x+'card]:checked');bx.querySelector('[data-blur]').hidden=!!cd&&cd.value!=='glass';});
 document.getElementById('lookWf').classList.toggle('same',f.w_same.checked);document.getElementById('wSameNote').classList.toggle('on',f.w_same.checked);
 document.getElementById('pvNav').textContent=dev==='desk'&&p.classList.contains('nav-rail')?' — موس را روی منو ببرید تا باز شود':'';
 BG.kind=val('bg');BG.a=inp('accent').value;BG.b=inp('accent2').value;BG.light=light;BG.g=inp('glow').value/100;
}
['','w_'].forEach(function(x){['accent','accent2','theme'].forEach(function(n){f.elements[x+n].addEventListener('input',function(){var c=f.querySelector('[name='+x+'preset][value=custom]');if(c)c.checked=true;pv();});});});
function setTab(t){tab=t;document.querySelectorAll('.pv-tabs button').forEach(function(x){x.classList.toggle('on',x.dataset.t===t);});
 document.querySelectorAll('.scr').forEach(function(s){s.classList.toggle('on',s.dataset.s===t);});pv();}
document.querySelectorAll('.pv-tabs button').forEach(function(b){b.onclick=function(){setTab(b.dataset.t);};});
// the device of the preview and the platform tab of the options move together
function setDev(d){dev=d;P=d==='desk'?'w_':'';
 document.querySelectorAll('.pv-dev button').forEach(function(x){x.classList.toggle('on',x.dataset.d===d);});
 document.querySelectorAll('.plat button').forEach(function(x){x.classList.toggle('on',x.dataset.plat===(P?'w':'a'));x.setAttribute('aria-selected',x.classList.contains('on'));});
 document.getElementById('lookA').hidden=!!P;document.getElementById('lookW').hidden=!P;pv();}
document.querySelectorAll('.pv-dev button').forEach(function(b){b.onclick=function(){setDev(b.dataset.d);};});
document.querySelectorAll('.plat button').forEach(function(b){b.onclick=function(){setDev(b.dataset.plat==='w'?'desk':'phone');};});
document.getElementById('wSplit').onclick=function(){f.w_same.checked=false;f.w_same.dispatchEvent(new Event('change',{bubbles:true}));pv();};
f.w_same.addEventListener('change',function(){if(!f.w_same.checked){ // start Windows from the current Android look
 ['preset','mode','card','button','frame','loader','bg','effect'].forEach(function(n){var a=f.querySelector('[name='+n+']:checked'),w=f.querySelector('[name=w_'+n+'][value="'+(a?a.value:'')+'"]');if(a&&w&&!f.dataset.wTouched)w.checked=true;});
 ['accent','accent2','theme','glow','blur'].forEach(function(n){if(!f.dataset.wTouched)f.elements['w_'+n].value=f.elements[n].value;});f.dataset.wTouched=1;}pv();});

/* ------------------------------------------------ live scenes (same drawings as the app) */
var BG={kind:'galaxy',a:'#7C5CFF',b:'#12D6C5',light:false,g:.7};
function rnd(i,s){var x=Math.sin(i*12.9898+s*78.233)*43758.5453;return x-Math.floor(x);}
function rgba(hex,o){var n=parseInt(hex.slice(1),16);return 'rgba('+(n>>16)+','+((n>>8)&255)+','+(n&255)+','+Math.max(0,Math.min(1,o)).toFixed(3)+')';}
var TAU=Math.PI*2;
function stars(x,w,h,t,g,n,shoot){for(var i=0;i<n;i++){var tw=.5+.5*Math.sin(TAU*(t*(1+i%4)+rnd(i,3))),px=rnd(i,1)*w,py=rnd(i,2)*h;
  x.fillStyle=tw>.75?'rgba(255,255,255,'+(.9*g)+')':'rgba(220,225,255,'+(.35*g)+')';x.fillRect(px,py,tw>.75?2:1.3,tw>.75?2:1.3);}
 if(!shoot)return;for(var k=0;k<2;k++){var ph=(t*2+k*.5)%1;if(ph>.14)continue;var q=ph/.14,sx=w*(.25+.5*rnd(k,9)),sy=h*(.05+.2*rnd(k,8)),hx=sx-w*.55*q,hy=sy+w*.55*q*.55;
  var gr=x.createLinearGradient(hx+w*.18,hy-w*.1,hx,hy);gr.addColorStop(0,'rgba(255,255,255,0)');gr.addColorStop(1,'rgba(255,255,255,'+((1-q)*g)+')');x.strokeStyle=gr;x.lineWidth=2;x.beginPath();x.moveTo(hx+w*.18,hy-w*.1);x.lineTo(hx,hy);x.stroke();}}
function drawBg(x,w,h,o,t,e){var A=o.a,B=o.b,g=o.g*(o.light?.45:1),k=o.kind;x.clearRect(0,0,w,h);
 if(k==='galaxy'){stars(x,w,h,t,g,70);var cx=w*.62,cy=h*.3,R=Math.max(w,h)*.6,rg=x.createRadialGradient(cx,cy,0,cx,cy,R*.5);rg.addColorStop(0,'rgba(255,255,255,'+(.35*g)+')');rg.addColorStop(.25,rgba(A,.25*g));rg.addColorStop(1,rgba(A,0));x.fillStyle=rg;x.fillRect(0,0,w,h);
  for(var i=0;i<420;i++){var arm=i%3,d=Math.pow(rnd(i,4),.7),an=arm*TAU/3+d*5.2+TAU*t*(1+e)+(rnd(i,5)-.5)*.5,rr=d*R+(rnd(i,6)-.5)*R*.06;
   x.fillStyle=d<.25?'rgba(255,255,255,'+(.9*g)+')':(d<.6?rgba(A,.75*g):rgba(B,.65*g));var z=d<.25?2.2:1.5;x.fillRect(cx+Math.cos(an)*rr,cy+Math.sin(an)*rr*.42,z,z);}}
 else if(k==='network'){var n=28,pts=[];for(var i=0;i<n;i++)pts.push([w*(rnd(i,1)+.06*Math.sin(TAU*(t*(1+i%3)+rnd(i,2)))),h*(rnd(i,3)+.04*Math.cos(TAU*(t*(1+(i+1)%2)+rnd(i,4))))]);
  var md=Math.min(w,h)*.32,ed=[];for(i=0;i<n;i++)for(var j=i+1;j<n;j++){var dd=Math.hypot(pts[i][0]-pts[j][0],pts[i][1]-pts[j][1]);if(dd<md){ed.push([i,j]);x.strokeStyle=rgba(i%2?A:B,(1-dd/md)*(.25+.3*e)*g);x.lineWidth=1;x.beginPath();x.moveTo(pts[i][0],pts[i][1]);x.lineTo(pts[j][0],pts[j][1]);x.stroke();}}
  for(var m=0;m<ed.length;m+=3){var qq=(t*(2+m%3)+rnd(m,7))%1,a1=pts[ed[m][0]],b1=pts[ed[m][1]];x.fillStyle='rgba(255,255,255,'+(.85*g)+')';x.beginPath();x.arc(a1[0]+(b1[0]-a1[0])*qq,a1[1]+(b1[1]-a1[1])*qq,1.8,0,TAU);x.fill();}
  for(i=0;i<n;i++){x.fillStyle=rgba(i%6?A:B,.9*g);x.beginPath();x.arc(pts[i][0],pts[i][1],i%6?2:3.2,0,TAU);x.fill();}}
 else if(k==='globe'){stars(x,w,h,t,g,50);var R2=Math.min(w*.62,h*.36),gx=w*.5,gy=h*.42,rot=TAU*t;x.lineWidth=1;
  for(var la=-2;la<=2;la++){var lat=la*Math.PI/7;x.strokeStyle=rgba(A,.22*g);x.beginPath();x.ellipse(gx,gy-Math.sin(lat)*R2,Math.cos(lat)*R2,Math.cos(lat)*R2*.18,0,0,TAU);x.stroke();}
  for(var lo=0;lo<8;lo++){var ww=Math.abs(Math.cos(rot+lo*Math.PI/8))*R2;x.strokeStyle=rgba(B,.16*g);x.beginPath();x.ellipse(gx,gy,Math.max(.1,ww),R2,0,0,TAU);x.stroke();}
  x.strokeStyle=rgba(A,.45*g);x.beginPath();x.arc(gx,gy,R2,0,TAU);x.stroke();
  function pj(lat,lon){var X=Math.cos(lat)*Math.sin(lon+rot),Z=Math.cos(lat)*Math.cos(lon+rot);return Z<0?null:[gx+X*R2,gy-Math.sin(lat)*R2];}
  x.fillStyle=rgba(B,.8*g);for(i=0;i<160;i++){var pp=pj((rnd(i,1)-.5)*2.4,rnd(i,2)*TAU);if(pp)x.fillRect(pp[0],pp[1],2,2);}
  for(var c2=0;c2<5;c2++){var a2=pj((rnd(c2,11)-.5)*1.8,rnd(c2,12)*TAU),b2=pj((rnd(c2,13)-.5)*1.8,rnd(c2,14)*TAU);if(!a2||!b2||Math.hypot(a2[0]-b2[0],a2[1]-b2[1])<R2*.3)continue;
   var mx=(a2[0]+b2[0])/2,my=(a2[1]+b2[1])/2,ux=mx-gx,uy=my-gy,ul=Math.hypot(ux,uy)||1,cpx=mx+ux/ul*R2*.45,cpy=my+uy/ul*R2*.45;
   x.strokeStyle=rgba(A,(.35+.3*e)*g);x.lineWidth=1.4;x.beginPath();x.moveTo(a2[0],a2[1]);x.quadraticCurveTo(cpx,cpy,b2[0],b2[1]);x.stroke();
   var u=(t*3+c2*.2)%1,qx=(1-u)*(1-u)*a2[0]+2*(1-u)*u*cpx+u*u*b2[0],qy=(1-u)*(1-u)*a2[1]+2*(1-u)*u*cpy+u*u*b2[1];x.fillStyle='rgba(255,255,255,'+(.95*g)+')';x.beginPath();x.arc(qx,qy,2.2,0,TAU);x.fill();}}
 else if(k==='warp'){var wx=w*.5,wy=h*.4,mr=Math.hypot(w,h)*.6,sp=2+Math.round(e*2);for(i=0;i<140;i++){var an2=rnd(i,1)*TAU,z=(rnd(i,2)+t*sp)%1,r0=Math.pow(z,2.2)*mr,len=(8+70*z*z)*(.6+e),dx=Math.cos(an2),dy=Math.sin(an2);
   var col=i%3===0?B:(i%3===1?A:'#FFFFFF'),g2=x.createLinearGradient(wx+dx*Math.max(0,r0-len),wy+dy*Math.max(0,r0-len),wx+dx*r0,wy+dy*r0);g2.addColorStop(0,rgba(col,0));g2.addColorStop(1,rgba(col,Math.min(1,z*1.6)*g));
   x.strokeStyle=g2;x.lineWidth=.6+2.2*z;x.lineCap='round';x.beginPath();x.moveTo(wx+dx*Math.max(0,r0-len),wy+dy*Math.max(0,r0-len));x.lineTo(wx+dx*r0,wy+dy*r0);x.stroke();}}
 else if(k==='neongrid'){var hy=h*.64,sr=Math.min(w,h)*.24,sx=w*.5,sy=hy-h*.02;x.save();x.beginPath();x.rect(0,0,w,hy);x.clip();
  var sg=x.createLinearGradient(0,sy-sr,0,sy+sr);sg.addColorStop(0,rgba(B,.95*g));sg.addColorStop(1,rgba(A,.95*g));x.fillStyle=sg;x.beginPath();x.arc(sx,sy,sr,0,TAU);x.fill();
  x.globalCompositeOperation='destination-out';for(var st=0;st<6;st++)x.fillRect(sx-sr,sy+sr*(.1+st*.16),sr*2,2+st*1.6);x.globalCompositeOperation='source-over';x.restore();
  x.strokeStyle=rgba(B,.8*g);x.lineWidth=2;x.beginPath();x.moveTo(0,hy);x.lineTo(w,hy);x.stroke();x.lineWidth=1.2;var fl=h-hy,sp2=2+Math.round(e*2);
  for(i=0;i<14;i++){var zz=(i/14+t*sp2/4)%1,yy=hy+fl*Math.pow(zz,2.4);x.strokeStyle=rgba(A,(.15+.6*zz)*g);x.beginPath();x.moveTo(0,yy);x.lineTo(w,yy);x.stroke();}
  for(i=-10;i<=10;i++){x.strokeStyle=rgba(A,.35*g);x.beginPath();x.moveTo(w*.5+i*w*.05,hy);x.lineTo(w*.5+i*w*.32,h);x.stroke();}}
 else if(k==='stars'){stars(x,w,h,t,g,90,true);}
 else if(k==='particles'||k==='aurora'){var np=k==='particles'?26:10;for(i=0;i<np;i++){var sd=i*97.31,px=(sd*13.7)%w,spd=.4+(i%5)*.15+e*.6,py=h-((t*h*spd*3+sd*31)%(h+40)),rr2=1+i%3;
   x.fillStyle=rgba(i%2?B:A,.12*g);x.beginPath();x.arc(px,py,rr2*2.6,0,TAU);x.fill();x.fillStyle=rgba(i%2?B:A,.85*g);x.beginPath();x.arc(px,py,rr2*.9,0,TAU);x.fill();}}
 else if(k==='grid'){x.strokeStyle=o.light?'rgba(20,24,51,.05)':'rgba(255,255,255,.04)';x.lineWidth=1;for(var gx2=0;gx2<w;gx2+=26){x.beginPath();x.moveTo(gx2,0);x.lineTo(gx2,h);x.stroke();}for(var gy2=0;gy2<h;gy2+=26){x.beginPath();x.moveTo(0,gy2);x.lineTo(w,gy2);x.stroke();}}
}
var cv=document.getElementById('pvBg'),thumbs=[].slice.call(document.querySelectorAll('.bgthumb'));
function frame(now){var t=(now/30000)%1;
 if(cv.offsetWidth){var r=Math.min(2,window.devicePixelRatio||1);if(cv.width!==cv.offsetWidth*r){cv.width=cv.offsetWidth*r;cv.height=cv.offsetHeight*r;}var x=cv.getContext('2d');x.setTransform(r,0,0,r,0,0);drawBg(x,cv.offsetWidth,cv.offsetHeight,BG,t,1);}
 thumbs.forEach(function(c){if(!c.offsetWidth)return;var x=c.getContext('2d');x.fillStyle=BG.light?'#F3F5FB':'#05061A';x.fillRect(0,0,c.width,c.height);drawBg(x,c.width,c.height,{kind:c.dataset.bg,a:BG.a,b:BG.b,light:BG.light,g:Math.max(.6,BG.g)},t,.5);});
 if(!BG.once)requestAnimationFrame(frame);}
if(!window.matchMedia('(prefers-reduced-motion: reduce)').matches)requestAnimationFrame(frame);else{BG.once=1;setTimeout(function(){frame(0);},50);}
(function(){var K='ovBrandCat',bs=document.querySelectorAll('.bcat button');
 function show(c){bs.forEach(function(b){var on=b.dataset.cat===c;b.classList.toggle('on',on);b.setAttribute('aria-selected',on);});
  document.querySelectorAll('[data-c]').forEach(function(d){d.hidden=d.dataset.c!==c;});document.getElementById('brF').classList.toggle('nopv',c!=='look');try{localStorage.setItem(K,c);}catch(e){}
  if(c==='look'&&window.pv)setTimeout(pv,30);}
 bs.forEach(function(b){b.onclick=function(){show(b.dataset.cat);};});
 var h=(location.hash||'').slice(1),st='';try{st=localStorage.getItem(K)||'';}catch(e){}
 show(['look','brand','web'].indexOf(h)>=0?h:(['look','brand','web'].indexOf(st)>=0?st:'look'));
 var T=document.getElementById('wbLinks'),W=document.getElementById('wbTiles');
 function tiles(){var l=T.value.split(/\n/).map(function(x){var p=x.split('|');return p.length>1?[p[0].trim(),p[1].trim()]:null;}).filter(function(x){return x&&x[0];}).slice(0,12);
  if(!l.length)l=[['Google'],['YouTube'],['ChatGPT'],['GitHub'],['Wikipedia'],['X']];
  W.innerHTML='';l.forEach(function(x){var a=document.createElement('a'),b=document.createElement('b'),s=document.createElement('span');b.textContent=x[0].charAt(0).toUpperCase();s.textContent=x[0];a.appendChild(b);a.appendChild(s);W.appendChild(a);});}
 if(T&&W){T.addEventListener('input',tiles);tiles();}
})();
function pvLogo(i){if(!i.files[0])return;var r=new FileReader();r.onload=function(){document.querySelectorAll('[data-logo]').forEach(function(e){e.innerHTML='<img alt="" src="'+r.result+'">';});if(window.icPv)icPv();};r.readAsDataURL(i.files[0]);}
if(LOGO)document.querySelectorAll('[data-logo]').forEach(function(e){e.innerHTML=LOGO;});
pv();
</script>
<?php app_foot();
