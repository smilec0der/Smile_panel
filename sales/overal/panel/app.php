<?php
/** v57: «برنامه اختصاصی» — dashboard of the bot's own VPN app. */
require __DIR__ . '/includ/app_ui.php';

handle_post(function ($a) {
    if (!app_allowed()) throw new RuntimeException('اپلیکیشن اختصاصی در پلن شما نیست.');
    if ($a === 'domain') {   // v66: download page on the owner's own subdomain
        $d = strtolower(trim(post_str('domain', 190)));
        $d = preg_replace('#^https?://#', '', $d); $d = rtrim(explode('/', $d)[0], '.');
        if ($d !== '' && !preg_match('/^(?=.{4,190}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,}$/', $d)) throw new RuntimeException('آدرس را مثل app.example.com بنویسید.');
        if ($d !== '' && $d === app_server_host()) throw new RuntimeException('این آدرس خود سرور SmileXray است؛ یک زیردامنه از دامنه خودتان بنویسید.');
        app_domain_set($d);
        flash('ok', $d === '' ? 'دامنه اختصاصی حذف شد؛ لینک‌ها دوباره با آدرس SmileXray ساخته می‌شوند.' : 'ثبت شد. بعد از تنظیم DNS، سرور هر دقیقه بررسی می‌کند و SSL را خودش می‌گیرد.');
        return;
    }
    if ($a === 'toggle') { app_cfg_put(['on' => app_cfg()['on'] ? 0 : 1]); flash('ok', app_cfg()['on'] ? 'برنامه روشن شد.' : 'برنامه خاموش شد؛ کاربرها نمی‌توانند وصل شوند.'); }
});

// v66: live numbers for the auto-refresh below
if (isset($_GET['live'])) {
    header('Content-Type: application/json; charset=utf-8'); header('Cache-Control: no-store');
    $st = app_stats(); $list = app_live_list();
    foreach ($list as &$r) $r['ago'] = app_ago($r['seen']); unset($r);
    echo json_encode(['st' => array_map('fa_num', $st), 'list' => $list, 'sum' => app_dev_summary(), 'chart' => app_online_chart()], JSON_UNESCAPED_UNICODE); exit;
}
$c = app_cfg(); $st = app_stats(); $chart = app_online_chart(); $live = app_live_list(); $sum = app_dev_summary();
foreach ($live as &$r) $r['ago'] = app_ago($r['seen']); unset($r);
$mx = max(1, max(array_column($chart, 'n')));
$recent = q("SELECT d.*, a.username FROM app_devices d LEFT JOIN app_accounts a ON a.id=d.account_id ORDER BY d.last_seen DESC LIMIT 8");
$hasBuild = is_file(app_files_dir() . '/android.apk') || $c['apk_url'] !== '';
app_head('داشبورد برنامه');
?>
<main class="wrap">
<section class="app-hero">
  <div class="app-row" style="justify-content:space-between">
    <div class="app-row"><span class="app-logo" style="width:58px;height:58px;font-size:26px;border-radius:18px"><?= app_logo_img() ?></span>
      <div><h2 style="margin:0"><?= h(app_brand_name()) ?></h2><span class="app-pill <?= $c['on'] ? 'on' : '' ?>"><i></i><?= $c['on'] ? 'روشن — کاربرها می‌توانند وصل شوند' : 'خاموش' ?></span></div></div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="toggle"><button class="btn <?= $c['on'] ? 'ghost' : 'primary' ?>"><?= $c['on'] ? 'خاموش کردن برنامه' : 'روشن کردن برنامه' ?></button></form>
  </div>
  <div class="app-kpis">
    <?= str_replace('<div class="stat ', '<div data-k="online" class="stat ', stat_card('برنامه باز الان', fa_num($st['online']), 'bolt', 'ok')) ?>
    <?= str_replace('<div class="stat ', '<div data-k="connected" class="stat ', stat_card('وصل به VPN الان', fa_num($st['connected']), 'shield', 'ok')) ?>
    <?= str_replace('<div class="stat ', '<div data-k="today" class="stat ', stat_card('فعال ۲۴ ساعت', fa_num($st['today']), 'chart')) ?>
    <?= str_replace('<div class="stat ', '<div data-k="accounts" class="stat ', stat_card('حساب‌های برنامه', fa_num($st['accounts']), 'users')) ?>
    <?= str_replace('<div class="stat ', '<div data-k="devices" class="stat ', stat_card('دستگاه‌های واردشده', fa_num($st['devices']), 'phone')) ?>
    <?= str_replace('<div class="stat ', '<div data-k="anon" class="stat ', stat_card('بدون حساب (کانفیگ شخصی) ۲۴ساعت', fa_num($st['anon']), 'users')) ?>
    <?= str_replace('<div class="stat ', '<div data-k="guests" class="stat ', stat_card('مهمان امروز', fa_num($st['guests']), 'eye')) ?>
    <?= str_replace('<div class="stat ', '<div data-k="errors" class="stat ', stat_card('خطای سرور ۲۴ساعت', fa_num($st['errors']), 'shield', $st['errors'] ? 'warn' : '')) ?>
  </div>
</section>

<?php if (!$c['on'] || !$hasBuild || $c['name'] === ''): ?>
<section class="card" style="margin-top:16px">
  <div class="section-head"><h2>راه‌اندازی در ۴ قدم</h2></div>
  <ol style="line-height:2.3;margin:0;padding-inline-start:20px">
    <li><?= $c['name'] !== '' ? '✅' : '⬜' ?> <a href="app_brand.php">اسم، لوگو و رنگ برند</a> را بگذارید.</li>
    <li><?= $hasBuild ? '✅' : '⬜' ?> در <a href="app_build.php">ساخت و انتشار</a> نسخه اندروید و ویندوز با برند خودتان بسازید.</li>
    <li><?= $c['on'] ? '✅' : '⬜' ?> برنامه را روشن کنید (دکمه بالا).</li>
    <li>⬜ از این پس در ربات، جزئیات هر سرویس دکمه «📱 ورود به برنامه» دارد و کاربر نام کاربری و رمزش را می‌گیرد.</li>
  </ol>
</section>
<?php endif; ?>

<section class="card" style="margin-top:16px">
  <div class="section-head"><h2><span class="app-live"></span> الان در برنامه</h2><span class="muted small" id="liveAt">هر ۱۵ ثانیه خودکار به‌روز می‌شود</span></div>
  <div id="liveSum" class="app-row" style="gap:8px;flex-wrap:wrap;margin-bottom:12px"></div>
  <div id="liveList"></div>
</section>

<div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(320px,1fr));margin-top:16px;gap:16px">
<section class="card">
  <div class="section-head"><h2>دستگاه‌های آنلاین در ۲۴ ساعت</h2><span class="muted small">بیشترین: <?= fa_num($mx) ?></span></div>
  <div class="app-chart" id="liveChart" role="img" aria-label="نمودار ۲۴ ساعت">
  <?php foreach ($chart as $p): ?><i class="<?= $p['n'] ? '' : 'z' ?>" style="height:<?= max(4, round($p['n'] / $mx * 100)) ?>%" title="<?= fa_num(ov_date('H', $p['h'] * 3600)) ?>:۰۰ — <?= fa_num($p['n']) ?>"></i><?php endforeach; ?>
  </div>
  <div class="app-ax"><span>۲۴ ساعت پیش</span><span>۱۲ ساعت پیش</span><span>الان</span></div>
  <div class="app-row" style="margin-top:14px"><span class="app-tag">اندروید ۳۰ روز: <?= fa_num($st['android']) ?></span><span class="app-tag">ویندوز ۳۰ روز: <?= fa_num($st['windows']) ?></span><?php if ($st['pending']): ?><a class="app-tag warn" href="app_users.php?f=pending"><?= fa_num($st['pending']) ?> دستگاه منتظر تأیید</a><?php endif; ?></div>
</section>
<section class="card">
  <div class="section-head"><h2>آخرین دستگاه‌ها</h2><a class="btn ghost sm" href="app_users.php">همه</a></div>
  <?php foreach ($recent as $d): $on = time() - (int)$d['last_seen'] < 180; ?>
    <div class="app-dev"><span class="dot <?= $on ? 'on' : '' ?>"></span>
      <div style="flex:1;min-width:0"><b><?= h($d['name'] ?: $d['model'] ?: 'دستگاه') ?></b>
        <div class="muted small"><?= (int)$d['guest'] ? 'مهمان' : h($d['username'] ?? '—') ?> · <?= $d['platform'] === 'windows' ? 'ویندوز' : 'اندروید' ?> · <?= app_ago($d['last_seen']) ?><?= ($d['ip'] ?? '') !== '' ? ' · IP: <code dir="ltr">' . h($d['ip']) . '</code>' : '' ?></div></div>
      <?php if ((int)$d['is_main']): ?><span class="app-tag main">اصلی</span><?php endif; ?>
      <?php if ($d['status'] === 'pending'): ?><span class="app-tag warn">منتظر تأیید</span><?php endif; ?>
    </div>
  <?php endforeach; ?>
  <?php if (!$recent): ?><p class="muted">هنوز کسی وارد برنامه نشده است.</p><?php endif; ?>
</section>
</div>

<?php $dm = app_domain(); $host = app_server_host(); $ip = @gethostbyname($host); ?>
<section class="card" style="margin-top:16px" id="domain">
  <div class="section-head"><h2>دامنه اختصاصی صفحه دانلود</h2>
    <?php $lbl = ['' => '', 'wait' => ['در انتظار بررسی', 'warn'], 'dns' => ['منتظر DNS', 'warn'], 'ssl' => ['در حال گرفتن SSL', 'warn'], 'ok' => ['فعال ✅', 'main'], 'err' => ['خطا', 'bad']][$dm['state']] ?? ''; ?>
    <?php if ($lbl): ?><span class="app-tag <?= $lbl[1] ?>"><?= $lbl[0] ?></span><?php endif; ?></div>
  <p class="muted small" style="margin-top:0">لینک دانلود برنامه با دامنه خودتان باز شود (مثلاً <code>app.domain-shoma.com</code>) و اسمی از آدرس SmileXray دیده نشود.</p>
  <form method="post" class="app-row" style="gap:8px;flex-wrap:wrap"><?= csrf_field() ?><input type="hidden" name="action" value="domain">
    <input name="domain" dir="ltr" value="<?= h($dm['domain']) ?>" placeholder="app.example.com" style="flex:1;min-width:220px">
    <button class="btn primary">ذخیره</button><?php if ($dm['domain'] !== ''): ?><button class="btn ghost" name="domain" value="">حذف</button><?php endif; ?></form>
  <?php if ($dm['domain'] !== ''): ?>
  <div style="margin-top:14px;line-height:2.1">
    <b>در پنل DNS دامنه‌تان یکی از این دو رکورد را بسازید:</b>
    <div class="app-row" style="gap:8px;flex-wrap:wrap"><span class="app-tag">نوع A</span> نام: <code dir="ltr"><?= h(explode('.', $dm['domain'])[0]) ?></code> مقدار: <code dir="ltr"><?= h($ip) ?></code></div>
    <div class="app-row" style="gap:8px;flex-wrap:wrap"><span class="app-tag">یا CNAME</span> نام: <code dir="ltr"><?= h(explode('.', $dm['domain'])[0]) ?></code> مقدار: <code dir="ltr"><?= h($host) ?></code></div>
    <p class="muted small" style="margin:6px 0 0">اگر کلودفلر دارید، ابر نارنجی (Proxy) را تا «فعال» شدن خاموش بگذارید. بعد از ساخت رکورد، معمولاً ۱ تا ۱۰ دقیقه طول می‌کشد؛ این صفحه را تازه کنید.</p>
    <?php if ($dm['msg'] !== ''): ?><p class="small" style="margin:6px 0 0;color:<?= $dm['state'] === 'err' ? 'var(--bad)' : 'var(--muted)' ?>"><?= h($dm['msg']) ?></p><?php endif; ?>
  </div>
  <?php endif; ?>
</section>

<section class="card" style="margin-top:16px">
  <div class="section-head"><h2>لینک‌ها</h2></div>
  <div class="grid" style="grid-template-columns:repeat(auto-fit,minmax(280px,1fr))">
    <div><div class="muted small">صفحه دانلود (برای کاربرها و کانال)</div><code class="app-code"><?= h(app_dl_url()) ?></code> <a class="btn ghost sm" target="_blank" rel="noopener" href="<?= h(app_dl_url()) ?>">باز کردن</a></div>
    <div><div class="muted small">آدرس سرور برنامه (در نسخه ساخته‌شده قرار می‌گیرد)</div><code class="app-code"><?= h(app_api_url()) ?></code></div>
  </div>
</section>
</main>
<style>.lv-row{display:flex;gap:12px;align-items:center;padding:11px 0;border-top:1px solid var(--line)}.lv-row:first-child{border-top:0}
.lv-ic{width:40px;height:40px;border-radius:12px;display:grid;place-items:center;flex:none;background:color-mix(in srgb,var(--accent) 12%,transparent);color:var(--accent);position:relative}
.lv-ic i{position:absolute;inset-inline-end:-2px;bottom:-2px;width:11px;height:11px;border-radius:50%;background:#94a3b8;border:2px solid var(--card)}.lv-ic i.on{background:#22c55e}
.lv-main{flex:1;min-width:0}.lv-main b{font-weight:800}.lv-meta{display:flex;flex-wrap:wrap;gap:4px 10px;margin-top:3px}.lv-meta span{white-space:nowrap}
.lv-k{font-size:11px;padding:1px 8px;border-radius:99px;background:color-mix(in srgb,var(--muted) 14%,transparent)}.lv-k.acc{background:color-mix(in srgb,var(--accent) 16%,transparent)}
.lv-k.reseller{background:color-mix(in srgb,#f59e0b 18%,transparent)}.lv-k.anon{background:color-mix(in srgb,#06b6d4 16%,transparent)}
.lv-st{text-align:end;flex:none;max-width:42%}.lv-st .app-tag{display:inline-block;max-width:100%;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.lv-old{font-size:11px;padding:1px 7px;border-radius:99px;background:color-mix(in srgb,var(--bad) 16%,transparent);color:var(--bad);font-weight:700}
@media(max-width:560px){.lv-row{flex-wrap:wrap}.lv-st{max-width:100%;text-align:start;padding-inline-start:52px}}
.app-live{display:inline-block;width:10px;height:10px;border-radius:50%;background:#22c55e;box-shadow:0 0 0 0 rgba(34,197,94,.6);animation:lv 1.6s infinite;vertical-align:middle}
@keyframes lv{to{box-shadow:0 0 0 10px rgba(34,197,94,0)}}@media (prefers-reduced-motion:reduce){.app-live{animation:none}}</style>
<script>
(function(){
 var esc=function(t){var d=document.createElement('div');d.textContent=t==null?'':t;return d.innerHTML;};
 var fa=function(n){return String(n).replace(/\d/g,function(d){return '۰۱۲۳۴۵۶۷۸۹'[d];});};
 var KIND={acc:'مشترک',reseller:'کاربر نماینده',guest:'مهمان',anon:'کانفیگ شخصی'};
 var IC={android:'<svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor"><path d="M17.6 9.48l1.84-3.18a.38.38 0 00-.66-.38l-1.86 3.22a11.4 11.4 0 00-9.84 0L5.22 5.92a.38.38 0 00-.66.38L6.4 9.48A10.8 10.8 0 001 18h22a10.8 10.8 0 00-5.4-8.52zM7 15.25a1.25 1.25 0 110-2.5 1.25 1.25 0 010 2.5zm10 0a1.25 1.25 0 110-2.5 1.25 1.25 0 010 2.5z"/></svg>',
  windows:'<svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor"><path d="M3 5.5l7.5-1v7H3zm8.5-1.2L21 3v8.5h-9.5zM3 12.5h7.5v7L3 18.5zm8.5 0H21V21l-9.5-1.3z"/></svg>'};
 function dur(s){if(!s)return '';var h=Math.floor(s/3600),m=Math.floor(s%3600/60);return h?fa(h)+' ساعت'+(m?' و '+fa(m)+' دقیقه':''):(m?fa(m)+' دقیقه':'کمتر از ۱ دقیقه');}
 function draw(list,sum){
  var S=document.getElementById('liveSum'),h='';
  if(sum){h+='<span class="app-tag main">وصل الان — اندروید: '+fa(sum.con.android)+' · ویندوز: '+fa(sum.con.windows)+'</span>';
   var v=Object.keys(sum.vers||{});if(v.length)h+='<span class="app-tag">نسخه‌های اندروید (۳۰ روز): '+v.map(function(k){return fa(esc(k.replace('اندروید ','')))+' ('+fa(sum.vers[k])+')';}).join('، ')+'</span>';
   if(sum.latest)h+='<span class="app-tag '+(sum.old?'warn':'')+'">'+(sum.old?fa(sum.old)+' دستگاه روی نسخه قدیمی برنامه':'همه روی آخرین نسخه ('+fa(sum.latest)+')')+'</span>';}
  S.innerHTML=h;
  var L=document.getElementById('liveList');
  L.innerHTML=list.length?list.map(function(r){
   var meta=['<span class="lv-k '+r.kind+'">'+esc(r.kind==='acc'||r.kind==='reseller'?r.who:KIND[r.kind])+'</span>','<span>'+fa(esc(r.osv))+'</span>'];
   if(r.ver)meta.push('<span>برنامه نسخه '+fa(r.ver)+(r.old?' <b class="lv-old">قدیمی</b>':'')+'</span>');
   if(r.place)meta.push('<span>📍 '+esc(r.place)+'</span>');
   if(r.ip)meta.push('<span>IP: <code dir="ltr" class="ipc" title="کپی" onclick="navigator.clipboard&&navigator.clipboard.writeText(this.textContent)">'+esc(r.ip)+'</code></span>');
   meta.push('<span class="muted">'+esc(r.ago)+'</span>');
   var st=r.conn?'<span class="app-tag main">وصل'+(r.srv?' — '+esc(r.srv):'')+'</span>'+(r.dur?'<div class="muted small" style="margin-top:4px">'+dur(r.dur)+'</div>':''):'<span class="app-tag">برنامه باز، وصل نیست</span>';
   return '<div class="lv-row"><span class="lv-ic">'+(IC[r.os]||IC.android)+'<i class="'+(r.conn?'on':'')+'"></i></span><div class="lv-main"><b>'+esc(r.dev)+'</b>'+(r.model&&r.model!==r.dev?' <span class="muted small" dir="ltr">'+esc(r.model)+'</span>':'')+'<div class="lv-meta muted small">'+meta.join('')+'</div></div><div class="lv-st">'+st+'</div></div>';
  }).join(''):'<p class="muted">الان کسی برنامه را باز نکرده است. (برنامه‌ها از نسخه جدید، هر دقیقه حضورشان را خبر می‌دهند.)</p>';
 }
 draw(<?= json_encode($live, JSON_UNESCAPED_UNICODE) ?>,<?= json_encode($sum, JSON_UNESCAPED_UNICODE) ?>);
 function tick(){ if(document.hidden)return;
  fetch('app.php?live=1',{credentials:'same-origin'}).then(function(r){return r.json();}).then(function(j){
   Object.keys(j.st).forEach(function(k){var b=document.querySelector('[data-k='+k+'] .stat-value, [data-k='+k+'] b');if(b)b.textContent=j.st[k];});
   draw(j.list,j.sum);
   var mx=Math.max(1,Math.max.apply(null,j.chart.map(function(p){return p.n;})));var C=document.getElementById('liveChart');
   [].forEach.call(C.children,function(el,i){var p=j.chart[i];if(!p)return;el.className=p.n?'':'z';el.style.height=Math.max(4,Math.round(p.n/mx*100))+'%';});
   document.getElementById('liveAt').textContent='به‌روز شد: '+new Date().toLocaleTimeString('fa-IR');
  }).catch(function(){});}
 setInterval(tick,15000);document.addEventListener('visibilitychange',tick);
})();
</script>
<?php app_foot();
