<?php
require __DIR__ . '/includ/ui.php';

if (($_POST['action'] ?? '') === 'layout') {
    csrf_check();
    $order = array_values(array_filter(explode(',', (string)($_POST['order'] ?? '')), function ($k) { return preg_match('/^[a-z0-9_]{1,20}$/', $k); }));
    setting_set('DASH_LAYOUT', json_encode($order));
    http_response_code(204); exit;
}
$t = OVERAL_TENANT;

$users   = (int)qv("SELECT COUNT(*) FROM users");
$orders  = (int)qv("SELECT COUNT(*) FROM orders_list");
$revenue = sales_sum(0);
$active  = (int)qv("SELECT COUNT(*) FROM orders_list WHERE status=1 AND expire_date > ?", 'i', time());
$tickets = (int)qv("SELECT COUNT(*) FROM chats WHERE state != 2");
$today   = (int)qv("SELECT COALESCE(SUM(amount),0) FROM orders_list WHERE date >= ?", 's', (string)strtotime('today'));

// sales for the last 14 days
$days = [];
for ($i = 13; $i >= 0; $i--) $days[date('Y-m-d', strtotime("-{$i} days"))] = 0;
foreach (q("SELECT date, amount FROM orders_list WHERE date >= ?", 's', (string)strtotime('-13 days 00:00')) as $r) {
    $d = date('Y-m-d', (int)$r['date']);
    if (isset($days[$d])) $days[$d] += (int)$r['amount'];
}
$max = max(1, max($days));

$recentUsers = q("SELECT u.*, (SELECT COUNT(*) FROM orders_list o WHERE o.userid=u.userid) cnt FROM users u ORDER BY u.id DESC LIMIT 8");
$recentOrders = q("SELECT o.*, u.name FROM orders_list o LEFT JOIN users u ON u.userid=o.userid ORDER BY o.id DESC LIMIT 6");

require_once __DIR__ . '/includ/sysstats.php';
$sys = panel_sys_stats(150);
page_head('داشبورد');
?>
<main class="wrap">

<section class="card hero op-hero">
  <div class="op-hero-bg" aria-hidden="true"></div>
  <div class="op-sys" id="opSys" data-init="<?= h(json_encode($sys, JSON_UNESCAPED_UNICODE)) ?>">
    <div class="sg" data-k="cpu"><div class="sg-ring"><b>–</b><small>CPU</small></div><div class="sg-cap"><span>پردازنده</span><em>–</em></div></div>
    <div class="sg" data-k="ram"><div class="sg-ring"><b>–</b><small>RAM</small></div><div class="sg-cap"><span>حافظه</span><em>–</em></div></div>
    <div class="sg" data-k="disk"><div class="sg-ring"><b>–</b><small>DISK</small></div><div class="sg-cap"><span>دیسک</span><em>–</em></div></div>
    <div class="op-sys-foot"><span class="live"><i></i> زنده</span><span id="sysUp">–</span><span id="sysLoad">–</span></div>
  </div>
  <div class="op-hero-main">
    <div class="op-hero-kicker"><span class="op-tag">OVER-PANEL</span><span class="op-tag soft">⚡ ربات فروش پیشرفته</span></div>
    <h2><?= h(tenant_display_name($t)) ?></h2>
    <p class="op-hero-sub"><a href="https://t.me/<?= h($t['bot_username']) ?>" target="_blank" rel="noopener" dir="ltr">@<?= h($t['bot_username']) ?></a>
      <span class="pill-badge <?= (($t['status'] ?? 'active') === 'active') ? 'on' : 'off' ?>"><?= (($t['status'] ?? 'active') === 'active') ? 'ربات آنلاین' : 'ربات متوقف' ?></span></p>
    <div class="op-hero-chips">
      <div class="op-chip"><span>درآمد امروز</span><b><?= money($today) ?> <small>تومان</small></b></div>
      <div class="op-chip"><span>کانفیگ فعال</span><b><?= fa_num($active) ?></b></div>
      <div class="op-chip"><span>کاربران</span><b><?= fa_num($users) ?></b></div>
      <div class="op-chip"><span>تیکت باز</span><b><?= fa_num($tickets) ?></b></div>
    </div>
    <div class="hero-actions op-hero-acts">
      <a class="btn primary" href="https://t.me/<?= h($t['bot_username']) ?>" target="_blank" rel="noopener">باز کردن ربات</a>
      <a class="btn ghost" href="servers.php">مدیریت سرورها</a>
      <a class="btn ghost" href="plans.php">پلن‌ها</a>
    </div>
  </div>
</section>
<script>
(function(){
  var box=document.getElementById('opSys'); if(!box) return;
  var fa=function(n){return Number(n).toLocaleString('fa-IR');};
  function sz(b){var u=['بایت','کیلوبایت','مگابایت','گیگابایت','ترابایت'],i=0;b=Number(b)||0;while(b>=1024&&i<4){b/=1024;i++;}return fa(i>=3?b.toFixed(1):Math.round(b))+' '+u[i];}
  function up(s){s=Number(s)||0;var d=Math.floor(s/86400),h=Math.floor(s%86400/3600),m=Math.floor(s%3600/60);return d>0?fa(d)+' روز و '+fa(h)+' ساعت':(h>0?fa(h)+' ساعت و '+fa(m)+' دقیقه':fa(m)+' دقیقه');}
  function set(k,pct,cap){var g=box.querySelector('.sg[data-k="'+k+'"]'); if(!g) return; var p=Math.max(0,Math.min(100,Number(pct)||0));
    g.querySelector('.sg-ring').style.setProperty('--p',p); g.querySelector('b').textContent=fa(Math.round(p))+'٪';
    g.querySelector('em').textContent=cap; g.dataset.lv=p>=85?'crit':(p>=65?'warn':'ok');}
  function paint(d){ if(!d||!d.ok) return;
    set('cpu',d.cpu.pct,fa(d.cpu.cores)+' هسته');
    set('ram',d.ram.pct,sz(d.ram.used)+' از '+sz(d.ram.total));
    set('disk',d.disk.pct,sz(d.disk.used)+' از '+sz(d.disk.total));
    document.getElementById('sysUp').textContent='⏱ '+up(d.uptime);
    document.getElementById('sysLoad').innerHTML='📈 بار: <bdi>'+fa(Number(d.load).toFixed(2))+'</bdi>'; }
  try{ paint(JSON.parse(box.getAttribute('data-init')||'null')); }catch(e){}
  function poll(){ if(document.hidden){ setTimeout(poll,5000); return; }
    fetch('api.php?a=sys',{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/json','X-CSRF':window.CSRF||''},body:'{}'})
      .then(function(r){return r.json();}).then(function(d){paint(d);}).catch(function(){}).then(function(){setTimeout(poll,4000);}); }
  setTimeout(poll,1500);
})();
</script>

<?php
$OK = "('approved','paid','paid_with_wallet')";
$now = time(); $tz = 12600;
$day0 = (int)(floor(($now + $tz) / 86400) * 86400 - $tz);
$sum = function ($from) { return sales_sum($from); };
$sU = day_series('users', 'date', 14); $sO = day_series('orders_list', 'date', 14); $sI = sales_series(14);
$half = function ($s) { $v = array_values($s); return [array_sum(array_slice($v, 7)), array_sum(array_slice($v, 0, 7))]; };
[$u1, $u0] = $half($sU); [$o1, $o0] = $half($sO); [$i1, $i0] = $half($sI);
$W = [
  'users'   => ['کاربران', fa_num($users), 'users', spark_svg($sU, 'v'), delta_badge($u1, $u0), 'user.php'],
  'income'  => ['درآمد کل', money($revenue) . ' <small>تومان</small>', 'coin', spark_svg($sI, 'g'), delta_badge($i1, $i0), 'reports.php?tab=income'],
  'orders'  => ['سفارش‌ها', fa_num($orders), 'cart', spark_svg($sO, 'b'), delta_badge($o1, $o0), 'orders.php'],
  'tickets' => ['تیکت‌های باز', fa_num($tickets), 'ticket', '', '', 'tickets.php'],
  'buyers'  => ['خریداران', fa_num(qv("SELECT COUNT(DISTINCT userid) FROM orders_list")), 'check', '', '', 'reports.php?tab=top'],
  'active'  => ['کانفیگ فعال', fa_num($active), 'box', '', '', 'orders.php'],
  'expired' => ['غیرفعال / منقضی', fa_num($orders - $active), 'orders', '', '', 'reports.php?tab=orders'],
  'banned'  => ['مسدود شده‌ها', fa_num(qv("SELECT COUNT(*) FROM users WHERE step='banned'")), 'shield', '', '', 'users.php'],
  'testers' => ['تست‌کننده‌ها', fa_num(qv("SELECT COUNT(*) FROM users WHERE freetrial IS NOT NULL AND freetrial<>''")), 'gift', '', '', 'stats.php?tab=tests'],
  'agents'  => ['نماینده‌ها', fa_num(qv("SELECT COUNT(*) FROM users WHERE is_agent=1")), 'shield', '', '', 'agents.php'],
  'servers' => ['سرورها', fa_num(qv("SELECT COUNT(*) FROM server_info")), 'server', '', '', 'servers.php'],
  'plans'   => ['پلن‌ها', fa_num(qv("SELECT COUNT(*) FROM server_plans")), 'plan', '', '', 'plans.php'],
  'cats'    => ['دسته‌ها', fa_num(qv("SELECT COUNT(*) FROM server_categories WHERE parent=0")), 'cat', '', '', 'category.php'],
  'i_day'   => ['درآمد امروز', money($sum($day0)) . ' <small>تومان</small>', 'wallet', '', '', 'stats.php'],
  'i_week'  => ['درآمد ۷ روز', money($sum($now - 7 * 86400)) . ' <small>تومان</small>', 'wallet', '', '', 'stats.php?tab=sales'],
  'i_month' => ['درآمد ۳۰ روز', money($sum($now - 30 * 86400)) . ' <small>تومان</small>', 'wallet', '', '', 'stats.php?tab=sales'],
];
$saved = json_decode((string)setting_get('DASH_LAYOUT', '[]'), true) ?: [];
$order = array_values(array_unique(array_merge(array_values(array_intersect($saved, array_keys($W))), array_keys($W))));
?>
<div class="wg-note"><span><?= svg('<path d="M12 3v18M3 12h18M7 7l-4 5 4 5M17 7l4 5-4 5"/>', 15) ?> کارت‌ها را بکشید و جابه‌جا کنید؛ چیدمان خودکار ذخیره می‌شود.</span><button type="button" class="chip-btn" onclick="wgReset()">بازنشانی چیدمان</button></div>
<section class="wgrid" id="wgrid">
<?php foreach ($order as $k): [$label, $val, $ico, $spark, $delta, $href] = $W[$k]; ?>
  <a class="wg<?= $spark ? ' has-sp' : '' ?>" draggable="true" data-k="<?= $k ?>" href="<?= h($href) ?>">
    <div class="wg-top"><i class="ico"><?= svg(ICONS[$ico], 19) ?></i><span><?= $label ?></span><?= $delta ?></div>
    <b class="wg-v"><?= $val ?></b><?= $spark ?>
  </a>
<?php endforeach; ?>
</section>


<div class="dash-grid">
  <section class="card">
    <div class="section-head"><h2>روند درآمد</h2><span class="muted small">۱۴ روز اخیر · <?= money(array_sum($sI)) ?> تومان</span></div>
    <?= bars_svg($sI, true) ?>
  </section>
  <section class="card">
    <div class="section-head"><h2>سفارش‌های روزانه</h2><span class="muted small">۷ روز اخیر · <?= fa_num(array_sum(array_slice($sO, 7, null, true))) ?> سفارش</span></div>
    <?= bars_svg(array_slice($sO, 7, null, true)) ?>
  </section>


</div>

<div class="dash-grid" style="margin-top:14px">
  <section class="card">
    <div class="section-head"><h2>آخرین سفارش‌ها</h2><a class="small" href="orders.php">همه ←</a></div>
    <?php if ($recentOrders): ?>
      <ul class="list">
      <?php foreach ($recentOrders as $o): ?>
        <li><span class="avatar sm"><?= h(mb_substr($o['name'] ?: '?', 0, 1)) ?></span>
          <span class="dash-li-main"><b><?= h($o['name'] ?: $o['userid']) ?></b><span class="muted small mono"><?= h($o['remark']) ?></span></span>
          <b class="push"><?= money($o['amount']) ?></b></li>
      <?php endforeach; ?>
      </ul>
    <?php else: ?><p class="muted">هنوز سفارشی ثبت نشده.</p><?php endif; ?>
  </section>

  <section class="card">
    <div class="section-head"><h2>کاربران جدید</h2><a class="small" href="users.php">همه کاربران ←</a></div>
    <?php if ($recentUsers): ?>
      <ul class="list">
      <?php foreach ($recentUsers as $u): $banned = $u['step'] === 'banned'; ?>
        <li><a class="who" href="user.php?id=<?= h($u['userid']) ?>"><span class="avatar sm"><?= h(mb_substr($u['name'] ?: '?', 0, 1)) ?></span><span class="dash-li-main"><b><?= h($u['name']) ?></b><span class="muted small mono"><?= ($u['username'] && $u['username'] !== 'ندارد') ? '@' . h($u['username']) : h($u['userid']) ?></span></span></a>
          <span class="muted small"><?= fa_num($u['cnt']) ?> خرید</span>
          <span class="pill-badge <?= $banned ? 'off' : 'on' ?>"><?= $banned ? 'مسدود' : 'فعال' ?></span></li>
      <?php endforeach; ?>
      </ul>
    <?php else: ?><p class="muted">هنوز کاربری ربات را استارت نکرده.</p><?php endif; ?>
  </section>
</div>

</main>
<script>
(function(){var g=document.getElementById('wgrid'),drag=null,moved=false;
function save(){var o=[].map.call(g.children,function(c){return c.dataset.k}).join(',');var f=new FormData();f.append('action','layout');f.append('order',o);f.append('csrf',window.CSRF);fetch('index.php',{method:'POST',body:f});}
g.addEventListener('dragstart',function(e){drag=e.target.closest('.wg');if(!drag)return;drag.classList.add('drag');e.dataTransfer.effectAllowed='move';try{e.dataTransfer.setData('text/plain',drag.dataset.k)}catch(x){}});
g.addEventListener('dragover',function(e){if(!drag)return;e.preventDefault();var t=e.target.closest('.wg');if(!t||t===drag)return;var r=t.getBoundingClientRect(),after=(document.dir==='rtl')?(e.clientX<r.left+r.width/2):(e.clientX>r.left+r.width/2);g.insertBefore(drag,after?t.nextSibling:t);moved=true;});
g.addEventListener('dragend',function(){if(drag)drag.classList.remove('drag');drag=null;if(moved){moved=false;save();}});
g.addEventListener('click',function(e){if(g.classList.contains('just'))e.preventDefault();});
window.wgReset=function(){var f=new FormData();f.append('action','layout');f.append('order','');f.append('csrf',window.CSRF);fetch('index.php',{method:'POST',body:f}).then(function(){location.reload()});};
})();
</script>
<?php page_foot();
