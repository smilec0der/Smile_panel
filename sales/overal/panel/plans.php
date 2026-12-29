<?php
require_once __DIR__.'/../settings/smile.php';
require __DIR__ . '/includ/ui.php';



require_once __DIR__.'/../settings/catalog.php';
const TABS = ['shared' => 'پلن اشتراکی', 'rahgozar' => 'پلن رهگذر'];
$tab = array_key_exists($_GET['tab'] ?? '', TABS) ? $_GET['tab'] : 'shared';

handle_post(function ($a) use ($tab) {
    $id = post_int('id');
    if ($a === 'save') {
        $kind = array_key_exists($_POST['kind'] ?? '', TABS) ? $_POST['kind'] : 'shared';
        $f = [
            'title' => post_str('title', 150), 'catid' => post_int('catid'), 'server_id' => post_int('server_id'),
            'protocol' => in_array($_POST['protocol'] ?? '', ['vless', 'vmess', 'trojan', 'wireguard'], true) ? $_POST['protocol'] : 'vless',
            'type' => in_array($_POST['type'] ?? '', ['tcp', 'ws', 'grpc', 'kcp', 'http', 'quic', 'httpupgrade', 'splithttp', 'udp'], true) ? $_POST['type'] : 'tcp',
            'days' => post_num('days'), 'volume' => post_num('volume'), 'price' => post_int('price'), 'limitip' => post_int('limitip', 1),
            'descr' => post_str('descr', 2000), 'inbound_id' => in_array($kind, ['shared', 'rahgozar'], true) ? post_int('inbound_id') : 0,
            'acount' => in_array($kind, ['shared', 'rahgozar'], true) ? post_int('acount') : 0, 'rahgozar' => $kind === 'rahgozar' ? 1 : 0,
            'flow' => in_array($_POST['flow'] ?? '', ['None', 'xtls-rprx-vision', 'xtls-rprx-vision-udp443'], true) ? $_POST['flow'] : 'None',
            'dest' => post_str('dest', 250), 'spiderX' => post_str('spiderX', 250),
        ];
        // Reality: "a.com, b.com" → ["a.com","b.com"]; the target needs a port
        $names = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', str_replace(['[', ']', '"', "'"], ' ', (string)($_POST['serverNames'] ?? ''))))));
        $f['serverNames'] = $names ? json_encode($names) : null;
        if ($f['dest'] !== '' && strpos($f['dest'], ':') === false) $f['dest'] .= ':443';
        if ($f['title'] === '') throw new RuntimeException('نام پلن را وارد کنید.');
        if (!$f['server_id'] || !q1("SELECT id FROM server_info WHERE id=?", 'i', $f['server_id'])) throw new RuntimeException('سرور پلن را انتخاب کنید. اگر سروری ندارید، اول از بخش «سرورها» اضافه کنید.');
        // test (رهگذر) plans need no category
        if ($kind === 'rahgozar' && !$f['catid']) $f['catid'] = 0;
        elseif (!$f['catid'] || !q1("SELECT id FROM server_categories WHERE id=?", 'i', $f['catid'])) throw new RuntimeException('دسته پلن را انتخاب کنید. اگر دسته‌ای ندارید، اول از بخش «دسته‌بندی‌ها» بسازید.');
        if ($kind === 'rahgozar' && $f['inbound_id'] > 0 && $f['acount'] < 1) $f['acount'] = 1000;
        if ($f['days'] < 0 || $f['volume'] < 0) throw new RuntimeException('روز و حجم نمی‌تواند منفی باشد.');
        if ($kind === 'shared' && $f['inbound_id'] < 1) throw new RuntimeException('برای پلن اشتراکی، آیدی سطر اینباند پنل را وارد کنید.');
        global $conn;
        if ($kind==='shared') {
            $GLOBALS['connection']=$conn;
            require_once __DIR__.'/../settings/xui_compat.php';
            $base=rtrim(post_str('smile_base',500),'/');
            if(!filter_var($base,FILTER_VALIDATE_URL)||!preg_match('~^https://[^@?#]+$~D',$base))throw new RuntimeException('آدرس HTTPS ساب را بدون شناسه و پارامتر وارد کنید.');
            if($f['limitip']<1 || $f['limitip']>3)throw new RuntimeException('تعداد کاربران بین ۱ تا ۳ باشد.');
            $ids=smile_plan_ids($f['inbound_id'],$_POST['smile_ids']??'');
            $types=smile_validate($ids,smile_panel_list($f['server_id']));
            require_once __DIR__.'/../settings/catalog.php';
            if(!sxValidPlan(json_decode(setting_get('sxcat_'.$f['catid'],'{}'),true)?:[],implode(',',$types),$f['days']))throw new RuntimeException('مدت یا پروتکل این پلن با دسته انتخاب‌شده هماهنگ نیست.');
            $f['protocol']=in_array($types[0],['vmess','vless'],true)?$types[0]:'vless';
        } elseif ($f['inbound_id'] > 0) {
            // the inbound must exist on the panel, and the plan takes its network type
            $GLOBALS['connection'] = $GLOBALS['conn'];
            require_once __DIR__ . '/../settings/xui_compat.php';
            $j = json_decode((string)xui_legacy($f['server_id'], '/panel/inbound/list', []), true);
            if (!empty($j['success'])) {
                $hit = null; foreach ((array)($j['obj'] ?? []) as $row) if ((int)$row['id'] === $f['inbound_id']) $hit = $row;
                if (!$hit) throw new RuntimeException('اینباندی با آیدی ' . $f['inbound_id'] . ' روی پنل این سرور پیدا نشد.');
                $net = json_decode((string)$hit['streamSettings'], true)['network'] ?? null;
                if (strtolower((string)($hit['protocol'] ?? '')) === 'wireguard') { $f['protocol'] = 'wireguard'; $f['type'] = 'udp'; }
                elseif ($net) $f['type'] = $net;
            }
        }
        $rates=sxRates($_POST);
        $members=$id && !empty($_POST['syncMembers']);
        $limits=$id && !empty($_POST['syncLimits']);
        $sync=$kind==='shared'&&($members||$limits);
        if($sync&&!panel_can('owner'))throw new RuntimeException('فقط مالک می‌تواند سرویس‌های قبلی را تغییر دهد.');
        if($kind==='shared'&&$id){
            q(SX_JOB_DDL);
            $old=q1('SELECT * FROM server_plans WHERE id=?','i',$id);
            if(!$old)throw new RuntimeException('پلن پیدا نشد.');
            if(qv("SELECT COUNT(*) FROM sx_jobs WHERE kind='sync' AND plan=? AND state IN ('queued','failed')",'i',$id))
                throw new RuntimeException('ابتدا همگام‌سازی قبلی را در بخش ساخت انبوه تمام یا متوقف کنید.');
            if($sync&&$old['server_id']!=$f['server_id'])throw new RuntimeException('همگام‌سازی بین دو سرور مجزا ممکن نیست.');
        }
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
        $conn->begin_transaction();
        try {
        $savedId=$id;
        if ($id) {
            q("UPDATE server_plans SET title=?, catid=?, server_id=?, protocol=?, type=?, days=?, volume=?, price=?, limitip=?, descr=?, inbound_id=?, acount=? WHERE id=?",
              'siissddiisiii', $f['title'], $f['catid'], $f['server_id'], $f['protocol'], $f['type'], $f['days'], $f['volume'], $f['price'], $f['limitip'], $f['descr'], $f['inbound_id'], $f['acount'], $id);
            q("UPDATE server_plans SET flow=?, dest=?, serverNames=?, spiderX=? WHERE id=?", 'ssssi', $f['flow'], $f['dest'] ?: null, $f['serverNames'], $f['spiderX'] ?: null, $id);
            flash('ok', 'پلن ذخیره شد.');
        } else {
            q("INSERT INTO server_plans (fileid, catid, server_id, inbound_id, acount, limitip, title, protocol, days, volume, type, price, descr, pic, active, step, date, rahgozar)
               VALUES ('', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '', 1, 10, ?, ?)",
              'iiiiissddsissi', $f['catid'], $f['server_id'], $f['inbound_id'], $f['acount'], $f['limitip'], $f['title'], $f['protocol'], $f['days'], $f['volume'], $f['type'], $f['price'], $f['descr'], (string)time(), $f['rahgozar']);
            $savedId=$conn->insert_id;
            q("UPDATE server_plans SET flow=?, dest=?, serverNames=?, spiderX=? WHERE id=?", 'ssssi', $f['flow'], $f['dest'] ?: null, $f['serverNames'], $f['spiderX'] ?: null, (int)$conn->insert_id);
            flash('ok', 'پلن ساخته شد و در ربات قابل خرید است.');
        }
        if($kind==='shared')q("UPDATE server_plans SET smile_base=?,smile_ids=?,smile_protocols=?,smile_mini=? WHERE id=?", 'sssii',$base,implode(',',$ids),implode(',',$types),post_int('smile_mini',1),$savedId);
        if($kind==='shared'){
            setting_set('sx_rates_'.$savedId,json_encode($rates));
            if($sync){
                $stat=q1("SELECT COUNT(*) n,MAX(o.id) topid FROM orders_list o JOIN smile_sales s ON s.sid=o.server_id AND s.order_key=SHA2(o.uuid,256)
                    WHERE o.fileid=? AND o.server_id=? AND o.status=1 AND s.plan_id=o.fileid AND s.ready=1",'ii',$id,$f['server_id']);
                if($stat['n']){
                    $cfg=compact('rates','members','limits')+['sid'=>$f['server_id'],'ids'=>implode(',',$ids),'max'=>$stat['topid'],
                        'previous'=>smile_plan_ids($old['inbound_id'],$old['smile_ids']),'prefix'=>$f['title']];
                    q("INSERT INTO sx_jobs(nonce,kind,plan,cfg,total,created) VALUES(?,'sync',?,?,?,?)",'sisii',bin2hex(random_bytes(16)),$id,json_encode($cfg),$stat['n'],time());
                    flash('ok','در صف همگام‌سازی برای '.$stat['n'].' سرویس. پیشرفت را در ساخت انبوه ببینید.');
                }
            }
        }
        $conn->commit();
        }catch(Throwable $e){$conn->rollback();throw $e;}
    } elseif ($a === 'copy') {
        $src = q1("SELECT * FROM server_plans WHERE id=?", 'i', $id);
        if (!$src) throw new RuntimeException('پلن پیدا نشد.');
        global $conn;
        $cols = ['smile_base','smile_ids','smile_protocols','smile_mini','fileid', 'catid', 'server_id', 'inbound_id', 'acount', 'limitip', 'title', 'protocol', 'days', 'volume', 'type', 'price', 'descr', 'pic', 'rahgozar',
                 'dest', 'serverNames', 'spiderX', 'flow', 'custom_path', 'custom_port', 'custom_sni'];
        $cols = array_values(array_filter($cols, function ($c) use ($src) { return array_key_exists($c, $src); }));
        $vals = []; foreach ($cols as $c) $vals[] = $src[$c];
        $vals[array_search('title', $cols)] = mb_substr($src['title'], 0, 140) . ' (کپی)';
        $sql = "INSERT INTO server_plans (" . implode(',', array_map(function ($c) { return "`$c`"; }, $cols)) . ", active, step, date) VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ", 0, 10, ?)";
        $vals[] = (string)time();
        q($sql, str_repeat('s', count($vals)), ...array_map(function ($v) { return $v === null ? null : (string)$v; }, $vals));
        $newId = (int)$conn->insert_id;
        setting_set('sx_rates_'.$newId,setting_get('sx_rates_'.$id,'{}'));
        flash('ok', 'یک کپی از پلن ساخته شد (خاموش). تنظیماتش را ویرایش و بعد روشنش کنید.');
        back('tab=' . $tab . '&edit=' . $newId);
    } elseif ($a === 'toggle') {
        q("UPDATE server_plans SET active = IF(active=1,0,1), step=10 WHERE id=?", 'i', $id);
        flash('ok', 'وضعیت پلن تغییر کرد.');
    } elseif ($a === 'move_orphans') {
        $to = post_int('server_id');
        if (!$to || !q1("SELECT id FROM server_info WHERE id=?", 'i', $to)) throw new RuntimeException('سرور مقصد را انتخاب کنید.');
        $ids = array_column(q("SELECT p.id FROM server_plans p LEFT JOIN server_info s ON s.id=p.server_id WHERE s.id IS NULL"), 'id');
        foreach ($ids as $pid) q("UPDATE server_plans SET server_id=? WHERE id=?", 'ii', $to, $pid);
        flash('ok', fa_num(count($ids)) . ' پلن به سرور انتخاب‌شده منتقل شد.');
    } elseif ($a === 'delete') {
        q("DELETE FROM server_plans WHERE id=?", 'i', $id);
        flash('ok', 'پلن حذف شد.');
    }
}, 'tab=' . $tab . (in_array($_GET['st'] ?? '', ['on', 'off'], true) ? '&st=' . $_GET['st'] : ''));

q("DELETE FROM server_plans WHERE active=0 AND step < 10 AND title='' AND date < ?", 's', (string)(time() - 3600));   // abandoned bot-wizard rows
$cats = []; foreach (q("SELECT id, title FROM server_categories WHERE parent=0 AND title<>'' ORDER BY id") as $c) {
    $meta=json_decode(setting_get('sxcat_'.$c['id'],'{}'),true);
    $names=sxNames($meta['proto']??'');
    $cats[$c['id']]=$c['title'].($names?' - '.$names:'');
}
$srvs = []; foreach (q("SELECT id, title, flag FROM server_info ORDER BY id") as $s) $srvs[$s['id']] = trim($s['flag'] . ' ' . $s['title']);
$srvReality = []; foreach (q("SELECT id, reality FROM server_config") as $s) $srvReality[(int)$s['id']] = $s['reality'] === 'true';

$where = ['single' => 'rahgozar=0 AND inbound_id=0', 'shared' => 'rahgozar=0 AND inbound_id>0', 'rahgozar' => 'rahgozar=1'][$tab];
$cats[0] = $cats[0] ?? 'بدون دسته (اکانت تست)';
if (!empty($_GET['cat'])) $where .= ' AND catid=' . (int)$_GET['cat'];
$rows = q("SELECT p.*, (SELECT COUNT(*) FROM orders_list o WHERE o.fileid=p.id) sold FROM server_plans p WHERE $where AND (active=1 OR step>=10) ORDER BY catid, price");
$st = in_array($_GET['st'] ?? '', ['on', 'off'], true) ? $_GET['st'] : 'all';
$groups = [];
foreach ($rows as $p) {
    $g = isset($srvs[$p['server_id']]) ? (int)$p['server_id'] : 0;
    $groups[$g][] = $p;
}
// known servers first (in their order), plans without a server last
$order = array_values(array_filter(array_keys($srvs), function ($id) use ($groups) { return isset($groups[$id]); }));
if (isset($groups[0])) $order[] = 0;
$nOn = count(array_filter($rows, function ($p) { return $p['active']; }));
$nOff = count($rows) - $nOn;
$counts = [];
foreach (['single' => 'rahgozar=0 AND inbound_id=0', 'shared' => 'rahgozar=0 AND inbound_id>0', 'rahgozar' => 'rahgozar=1'] as $k => $w) $counts[$k] = (int)qv("SELECT COUNT(*) FROM server_plans WHERE $w AND (active=1 OR step>=10)");

$empty = ['id' => 0, 'kind' => $tab, 'title' => '', 'catid' => array_key_first($cats) ?? 0, 'server_id' => array_key_first($srvs) ?? 0, 'protocol' => 'vless', 'type' => 'tcp',
          'days' => 30, 'volume' => 50, 'price' => '', 'limitip' => 1, 'descr' => '', 'inbound_id' => '', 'acount' => '',
          'smile_base'=>'','smile_ids'=>'','smile_mini'=>1,'flow' => 'None', 'dest' => '', 'serverNames' => '', 'spiderX' => ''];
$empty+=sxRates([])+['syncMembers'=>0,'syncLimits'=>0];
$missing = !$cats || !$srvs;

function plan_card($p, $tab, $cats, $srvs)
{
    $data = ['id' => $p['id'], 'kind' => $tab, 'title' => $p['title'], 'catid' => $p['catid'], 'server_id' => $p['server_id'], 'protocol' => $p['protocol'], 'type' => $p['type'],
             'days' => $p['days'] + 0, 'volume' => $p['volume'] + 0, 'price' => number_format($p['price']), 'limitip' => $p['limitip'], 'descr' => $p['descr'], 'inbound_id' => $p['inbound_id'], 'acount' => $p['acount'],
             'smile_base'=>$p['smile_base'],'smile_ids'=>$p['smile_ids'],'smile_mini'=>$p['smile_mini'],'flow' => $p['flow'] ?: 'None', 'dest' => $p['dest'] ?? '', 'serverNames' => implode(', ', json_decode((string)($p['serverNames'] ?? ''), true) ?: []), 'spiderX' => $p['spiderX'] ?? ''];
    $data+=sxRates(json_decode(setting_get('sx_rates_'.$p['id'],'{}'),true)?:[])+['syncMembers'=>0,'syncLimits'=>0];
    ob_start(); ?>
  <article class="card plan <?= $p['active'] ? '' : 'disabled' ?>">
    <div class="bot-head">
      <div class="who"><span class="avatar"><?= svg(ICONS['plan'], 18) ?></span>
        <div><b class="uname"><?= h($p['title']) ?></b><div class="muted small"><?= h($cats[$p['catid']] ?? 'بدون دسته') ?></div></div></div>
      <span class="pill-badge <?= $p['active'] ? 'on' : 'off' ?>"><?= $p['active'] ? 'فعال' : 'خاموش' ?></span>
    </div>
    <div class="tiles" style="grid-template-columns:1fr 1fr">
      <div class="tile"><div><span>حجم</span><b><?= $p['volume'] > 0 ? fa_num($p['volume'] + 0) . ' گیگ' : 'نامحدود' ?></b></div></div>
      <div class="tile"><div><span>مدت</span><b><?= $p['days'] > 0 ? fa_num($p['days'] + 0) . ' روز' : 'نامحدود' ?></b></div></div>
      <div class="tile plan premium"><div><span>قیمت</span><b><?= money($p['price']) ?></b></div></div>
      <div class="tile"><div><span>فروش</span><b><?= fa_num($p['sold']) ?></b></div></div>
    </div>
    <div class="muted small" style="margin-top:8px"><?= h(strtoupper($p['smile_protocols'] ?: $p['protocol'])) ?> · <?= h($p['type']) ?> · <?= fa_num($p['limitip']) ?> کاربره<?= $tab === 'shared' ? ' · اینباند ' . fa_num($p['inbound_id']) . ' · ظرفیت ' . fa_num($p['acount']) : '' ?></div>
    <div class="cfoot" style="margin-top:12px">
      <button class="btn primary sm" type="button" id="pe<?= (int)$p['id'] ?>" onclick='editRow("dlgPlan",<?= json_encode($data, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS) ?>);planKind()'><?= svg(ICONS['edit'], 15) ?> ویرایش</button>
      <div class="tgl-mini"><?= toggle_form('toggle', $p['id'], $p['active'], 'روشن') ?></div>
      <?= more_menu([menu_item('copy', $p['id'], '📋 کپی پلن'), menu_item('delete', $p['id'], 'حذف پلن', 'danger', 'پلن حذف شود؟ کانفیگ‌های فروخته‌شده تغییری نمی‌کنند.')]) ?>
    </div>
  </article>
<?php return ob_get_clean();
}

page_head('پلن‌ها');
?>
<main class="wrap">
<nav class="tabs">
  <?php foreach (TABS as $k => $label): ?>
    <a href="?tab=<?= $k ?>" class="<?= $tab === $k ? 'active' : '' ?>"><?= $label ?> <span class="muted">(<?= fa_num($counts[$k]) ?>)</span></a>
  <?php endforeach; ?>
</nav>

<?php if ($missing): ?>
  <div class="flash warn" style="margin:0 0 14px">
    برای ساخت پلن اول باید <?= !$srvs ? '<a href="servers.php">یک سرور</a>' : '' ?><?= !$srvs && !$cats ? ' و ' : '' ?><?= !$cats ? '<a href="category.php">یک دسته‌بندی</a>' : '' ?> اضافه کنید.
  </div>
<?php endif; ?>

<div class="toolbar-row">
  <span class="muted"><?= ['single' => 'هر خرید یک کانفیگ جدید روی پنل می‌سازد.', 'shared' => 'کاربران روی یک اینباند مشترک (با ظرفیت محدود) اضافه می‌شوند.', 'rahgozar' => 'کانفیگ‌های رهگذر برای عبور از محدودیت‌ها.'][$tab] ?></span>
  <span class="push"></span>
  <?php if (!$missing): ?><button class="btn primary" type="button" onclick='editRow("dlgPlan",<?= json_encode($empty, JSON_UNESCAPED_UNICODE | JSON_HEX_APOS) ?>);planKind()'>+ پلن جدید</button><?php endif; ?>
</div>

<?php if ($rows): ?>
<div class="pl-filter" role="group" aria-label="فیلتر وضعیت">
  <?php $q = function ($v) use ($tab) { return '?tab=' . $tab . ($v !== 'all' ? '&st=' . $v : '') . (!empty($_GET['cat']) ? '&cat=' . (int)$_GET['cat'] : ''); }; ?>
  <a href="<?= $q('all') ?>" class="<?= $st === 'all' ? 'on' : '' ?>">همه <em><?= fa_num(count($rows)) ?></em></a>
  <a href="<?= $q('on') ?>" class="<?= $st === 'on' ? 'on' : '' ?>"><i class="d on"></i>فعال <em><?= fa_num($nOn) ?></em></a>
  <a href="<?= $q('off') ?>" class="<?= $st === 'off' ? 'on' : '' ?>"><i class="d off"></i>خاموش <em><?= fa_num($nOff) ?></em></a>
  <span class="push"></span>
  <button type="button" class="chip-btn" onclick="plAll(true)">باز کردن همه</button>
  <button type="button" class="chip-btn" onclick="plAll(false)">بستن همه</button>
</div>
<div class="acc-group pl-groups">
<?php foreach ($order as $gi => $gid):
    $list = $groups[$gid];
    $on = array_values(array_filter($list, function ($p) { return $p['active']; }));
    $off = array_values(array_filter($list, function ($p) { return !$p['active']; }));
    if ($st === 'on' && !$on) continue;
    if ($st === 'off' && !$off) continue;
    $name = $gid ? $srvs[$gid] : 'پلن‌های بدون سرور'; ?>
  <details class="acc pl-acc<?= $gid ? '' : ' orphan' ?>" data-key="pl<?= $tab . $gid ?>"<?= count($order) === 1 ? ' open' : '' ?>>
    <summary>
      <i class="acc-ico"><?= $gid ? svg(ICONS['server'], 19) : svg('<path d="M12 9v4M12 17h.01"/><path d="M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0z"/>', 19) ?></i>
      <span class="acc-t"><b><?= h($name) ?></b>
        <small><?= fa_num(count($list)) ?> پلن · <span class="c-on"><?= fa_num(count($on)) ?> فعال</span><?= $off ? ' · <span class="c-off">' . fa_num(count($off)) . ' خاموش</span>' : '' ?><?= $gid ? '' : ' · سرور این پلن‌ها حذف شده و در ربات قابل خرید نیستند' ?></small></span>
      <span class="pl-sum" aria-hidden="true"><?php foreach (array_slice($list, 0, 14) as $p) echo '<i class="' . ($p['active'] ? 'on' : 'off') . '"></i>'; ?></span>
      <i class="chev"></i>
    </summary>
    <div class="acc-body"><div class="acc-in">
      <?php if (!$gid && $srvs): ?>
      <form method="post" class="pl-move"><?= csrf_field() ?><input type="hidden" name="action" value="move_orphans">
        <span class="muted small">انتقال همه این پلن‌ها به سرور:</span>
        <select name="server_id"><?php foreach ($srvs as $k => $v) echo '<option value="' . $k . '">' . h($v) . '</option>'; ?></select>
        <button class="btn ok sm">انتقال</button>
      </form>
      <?php endif; ?>
      <?php if ($on && $st !== 'off'): ?><section class="bot-grid"><?php foreach ($on as $p) echo plan_card($p, $tab, $cats, $srvs); ?></section><?php endif; ?>
      <?php if ($off && $st !== 'on'): ?>
        <?php if ($on && $st === 'all'): ?><div class="pl-sep"><span>خاموش‌ها · <?= fa_num(count($off)) ?></span></div><?php endif; ?>
        <section class="bot-grid pl-off"><?php foreach ($off as $p) echo plan_card($p, $tab, $cats, $srvs); ?></section>
      <?php endif; ?>
    </div></div>
  </details>
<?php endforeach; ?>
</div>
<?php elseif (!$missing): ?>
  <?= empty_state('هنوز پلنی در این بخش نساخته‌اید.', '+ پلن جدید', 'dlgPlan') ?>
<?php endif; ?>
</main>

<dialog class="sheet wide" id="dlgPlan">
  <form method="post" class="mini-body">
    <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="0"><input type="hidden" name="kind" value="<?= $tab ?>">
    <h3><?= TABS[$tab] ?></h3>
    <div class="grid3">
      <label class="full">نام پلن<input name="title" required placeholder="مثلاً ۳۰ روزه ۵۰ گیگ"></label>
      <label>دسته<select name="catid"><?php if ($tab === 'rahgozar') echo '<option value="0">بدون دسته (اکانت تست)</option>'; foreach ($cats as $k => $v) echo '<option value="' . $k . '">' . h($v) . '</option>'; ?></select></label>
      <label>سرور<select name="server_id"><?php foreach ($srvs as $k => $v) echo '<option value="' . $k . '">' . h($v) . '</option>'; ?></select></label>
      <label>قیمت (تومان)<input name="price" required inputmode="numeric" dir="ltr" oninput="fmtMoney(this)" placeholder="0"></label>
      <label>حجم (گیگ، ۰ = نامحدود)<input name="volume" inputmode="decimal" dir="ltr" value="50"></label>
      <label>مدت (روز، ۰ = نامحدود)<input name="days" inputmode="decimal" dir="ltr" value="30"></label>
      <label>تعداد کاربر همزمان<input <?= $tab==="shared" ? 'type="number" min="1" max="3" required' : "" ?> name="limitip" inputmode="numeric" dir="ltr" value="1"></label>
      <label <?= $tab==="shared" ? "hidden" : "" ?>>پروتکل<select name="protocol"><option value="vless">vless</option><option value="vmess">vmess</option><option value="trojan">trojan</option><option value="wireguard">wireguard (فایل .conf)</option></select></label>
      <label>نوع شبکه<select name="type"><option>tcp</option><option>ws</option><option>grpc</option><option>httpupgrade</option><option>splithttp</option><option>udp</option><option>kcp</option><option>http</option><option>quic</option></select></label>
      <label class="ov-inb-raw-lbl shared-only">آیدی سطر اینباند در پنل<?= $tab === 'rahgozar' ? ' <small class="muted">(اختیاری — اگر بزنید، اکانت روی همین اینباند ساخته می‌شود)</small>' : '' ?><input name="inbound_id" inputmode="numeric" dir="ltr"></label>
<?php if($tab==='shared'): ?>
<label>مسیر ساب Smile بدون شناسه<input type="url" required name="smile_base" dir="ltr" placeholder="https://sub.example.com/sub/"></label>
<label>نمایش در مینی‌اپ<select name="smile_mini"><option value="1">بله</option><option value="0">خیر</option></select></label>
<?php sxRateForm(); if(panel_can('owner')): ?>
<div class="full" style="grid-column:1/-1;border:1px solid #aa874855;border-radius:14px;padding:12px">
<b>اعمال روی سرویس‌های قبلی همین پلن</b>
<label class="check"><input type="checkbox" name="syncMembers" value="1"> اضافه و حذف کردن اینباندهای پلن برای همهٔ مشتریان فعلی</label>
<label class="check"><input type="checkbox" name="syncLimits" value="1"> جایگزینی سرعت اختصاصی مشتریان فعلی با مقادیر بالا</label>
<small class="muted">بدون انتخاب، تغییرات فقط برای خریدهای بعدی است. حساب و لینک ساب حفظ می‌شود. نتیجه در «ساخت انبوه و حذف خودکار» قابل مشاهده است.</small>
</div><?php endif ?>
<label>ورودی‌های منتخب با سهمیهٔ مشترک<input readonly name="smile_ids" dir="ltr"></label>
<?php endif; ?>
<!-- OV_INB_PICKER_BOX_START -->
<div class="shared-only full ov-inb-box" id="ovInbBox">
  <div class="ov-inb-head">
    <span class="ov-inb-title">📡 انتخاب اینباند از روی پنل سرور</span>
    <div class="ov-inb-acts">
      <input type="search" id="ovInbSearch" class="ov-inb-search" placeholder="جستجوی نام، پورت یا آیدی...">
      <button type="button" class="chip-btn" id="ovInbRefresh">🔄 بروزرسانی</button>
    </div>
  </div>
  <div class="ov-inb-status muted small" id="ovInbStatus">در حال آماده‌سازی...</div>
  <div class="ov-inb-grid" id="ovInbGrid"></div>
</div>
<!-- OV_INB_PICKER_BOX_END -->
      <label class="shared-only">ظرفیت این اینباند<input name="acount" inputmode="numeric" dir="ltr"></label>
      <div class="form-sec rl-only">Reality <small class="muted">— این سرور Reality است</small> <button type="button" class="chip-btn" onclick="rlRead(this)">خواندن از پنل</button></div>
      <label class="rl-only">Flow<select name="flow"><option value="None">بدون flow</option><option>xtls-rprx-vision</option><option>xtls-rprx-vision-udp443</option></select></label>
      <label class="rl-only single-only">Dest (target)<input name="dest" dir="ltr" placeholder="www.speedtest.net:443"></label>
      <label class="rl-only single-only">serverNames (SNI)<input name="serverNames" dir="ltr" placeholder="www.speedtest.net, speedtest.net"></label>
      <label class="rl-only single-only">spiderX<input name="spiderX" dir="ltr" placeholder="/"></label>
      <p class="hint rl-only">پلن‌های اشتراکی کلید و SNI را از خود اینباند پنل می‌گیرند؛ فقط flow لازم است.</p>
      <label class="full">توضیحات (به کاربر نمایش داده می‌شود)<textarea name="descr" rows="3"></textarea></label>
    </div>
    <div class="btn-row"><button class="btn primary">ذخیره پلن</button><button class="btn ghost" type="button" onclick="this.closest('dialog').close()">انصراف</button></div>
  </form>
</dialog>
<script>
/* remember which server groups are open */
(function(){document.querySelectorAll('.pl-acc').forEach(function(d){
  var k='ov_'+d.dataset.key;try{if(localStorage.getItem(k)==='1')d.open=true;}catch(e){}
  d.addEventListener('toggle',function(){try{localStorage.setItem(k,d.open?'1':'0');}catch(e){}});});})();
/* after «کپی پلن»: open the copy for editing */
(function(){var m=location.search.match(/[?&]edit=(\d+)/);if(!m)return;var b=document.getElementById('pe'+m[1]);if(!b)return;
  var acc=b.closest('details');if(acc)acc.open=true;setTimeout(function(){b.scrollIntoView({block:'center'});b.click();},80);})();
function plAll(o){document.querySelectorAll('.pl-acc').forEach(function(d){d.open=o;});}
var SRV_REALITY = <?= json_encode($srvReality) ?>;
function planKind(){var shared=<?= $tab === 'shared' ? 'true' : 'false' ?>, inb=<?= in_array($tab, ['shared', 'rahgozar'], true) ? 'true' : 'false' ?>;document.querySelectorAll('#dlgPlan .shared-only').forEach(function(e){e.hidden=!inb;});
  var sel=document.querySelector('#dlgPlan [name=server_id]'),rl=!!SRV_REALITY[sel.value]&&document.querySelector('#dlgPlan [name=protocol]').value==='vless';
  document.querySelectorAll('#dlgPlan .rl-only').forEach(function(e){e.hidden=!rl||(shared&&e.classList.contains('single-only'));});}
document.addEventListener('change',function(e){if(e.target.closest('#dlgPlan')&&/^(server_id|protocol)$/.test(e.target.name))planKind();});
function rlRead(b){var f=b.closest('form');b.disabled=true;api('reality_read',{server_id:+f.server_id.value}).then(function(r){b.disabled=false;
  if(!r.ok){toast(r.msg||T('خطا'),true);return;}
  if(r.dest)f.dest.value=r.dest;if(r.serverNames)f.serverNames.value=r.serverNames.join(', ');if(r.spiderX!==undefined)f.spiderX.value=r.spiderX;if(r.flow)f.flow.value=r.flow;
  toast(T('تنظیمات Reality از اینباند «')+r.remark+T('» خوانده شد.'));}).catch(function(){b.disabled=false;});}
</script>
<!-- OV_INB_PICKER_UI_START -->
<?php
$_ovSrvTypes = [];
try {
    foreach ((array)q("SELECT id, type FROM server_config") as $_sr) {
        $_ovSrvTypes[(int)($_sr['id'] ?? 0)] = strtolower(trim((string)($_sr['type'] ?? '')));
    }
} catch (\Throwable $_e) {}
?>
<style>
#dlgPlan.ov-inb-picker .ov-inb-raw-lbl{display:none !important}
#dlgPlan.ov-inb-manual #ovInbBox{display:none !important}
.ov-inb-box{grid-column:1/-1;border:1px solid var(--border,rgba(148,163,184,.22));background:var(--surface,rgba(255,255,255,.03));border-radius:14px;padding:12px 13px;display:flex;flex-direction:column;gap:9px;margin:2px 0 4px}
.ov-inb-head{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-wrap:wrap}
.ov-inb-title{font-size:12.5px;font-weight:800}
.ov-inb-acts{display:flex;align-items:center;gap:6px;flex-wrap:nowrap;flex:1 1 240px;max-width:340px}
.ov-inb-search{width:auto !important;flex:1 1 140px;height:32px !important;margin:0 !important;padding:0 10px !important;border-radius:9px;border:1px solid var(--border,rgba(148,163,184,.25));background:var(--input-bg,rgba(0,0,0,.18));color:inherit;font-size:12px}
#ovInbRefresh{white-space:nowrap;flex-shrink:0;margin:0 !important}
.ov-inb-status{font-size:11.5px;line-height:1.5}
.ov-inb-status.is-err{color:#fb7185;font-weight:700}
.ov-inb-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:8px;max-height:220px;overflow-y:auto;padding:2px}
.ov-inb-card{text-align:start;font-family:inherit;color:inherit;cursor:pointer;border:1px solid var(--border,rgba(148,163,184,.22));background:var(--input-bg,rgba(0,0,0,.16));border-radius:11px;padding:9px 10px;display:flex;flex-direction:column;gap:5px;transition:border-color .15s,background .15s,transform .12s}
.ov-inb-card:hover{border-color:var(--accent,#e2be5b);transform:translateY(-1px)}
.ov-inb-card.is-sel{border-color:var(--accent,#e2be5b);background:rgba(226,190,91,.14);box-shadow:0 0 0 1px rgba(226,190,91,.45) inset}
.ov-inb-card.is-off{opacity:.65}
.ov-inb-top{display:flex;align-items:center;justify-content:space-between;gap:6px}
.ov-inb-rem{font-size:12.5px;font-weight:800;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.ov-inb-id{font-size:11px;font-weight:900;padding:1px 7px;border-radius:999px;background:rgba(226,190,91,.18);color:var(--accent,#e2be5b);direction:ltr;flex-shrink:0}
.ov-inb-tags{display:flex;align-items:center;gap:5px;flex-wrap:wrap;font-size:10.5px;direction:ltr}
.ov-inb-tag{padding:1px 6px;border-radius:6px;background:rgba(148,163,184,.14);font-weight:700}
.ov-inb-tag.is-on{color:#34d399;background:rgba(16,185,129,.16)}
.ov-inb-tag.is-off{color:#fb7185;background:rgba(244,63,94,.16)}
.ov-inb-tag.is-rl{color:#38bdf8;background:rgba(56,189,248,.16)}
</style>
<script>
window.OV_SRV_TYPES = <?= json_encode($_ovSrvTypes, JSON_UNESCAPED_UNICODE) ?>;
(function(){
  const cache = Object.create(null);
  let curItems = [], reqSeq = 0;
  const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[m]));
  const dlg = () => document.getElementById('dlgPlan');
  const el = id => document.getElementById(id);

  function isManualPanel(sid){
    const t = String((window.OV_SRV_TYPES && window.OV_SRV_TYPES[sid]) || '').toLowerCase();
    return t === 'marzban' || t === 'pasarguard';
  }

  function syncMode(){
    const d = dlg();
    if (!d) return false;
    const sid = Number(d.querySelector('[name=server_id]')?.value || 0);
    const manual = isManualPanel(sid);
    d.classList.toggle('ov-inb-manual', manual);
    d.classList.toggle('ov-inb-picker', !manual);
    return !manual;
  }

  function setSel(s, v){
    if (!s || !v) return;
    const lv = String(v).toLowerCase();
    for (const o of s.options) if (String(o.value).toLowerCase() === lv) { s.value = o.value; return; }
  }

  function render(){
    const d = dlg(), grid = el('ovInbGrid'), st = el('ovInbStatus');
    if (!d || !grid) return;
    const q = (el('ovInbSearch')?.value || '').trim().toLowerCase();
    const curId = String(d.querySelector('[name=inbound_id]')?.value || '').trim();
    const list = curItems.filter(it => !q || `${it.id} ${it.remark} ${it.port} ${it.protocol} ${it.network} ${it.security}`.toLowerCase().includes(q));
    if (!curItems.length) { grid.innerHTML = ''; return; }
    if (!list.length) { grid.innerHTML = '<div class="muted small" style="grid-column:1/-1;text-align:center;padding:10px">اینباندی با این جستجو پیدا نشد.</div>'; return; }
    grid.innerHTML = list.map(it => {
      const sel = (d.querySelector('[name=smile_ids]')?.value || curId).split(',').includes(String(it.id));
      const sec = it.security && it.security !== 'none' ? `<span class="ov-inb-tag is-rl">${esc(it.security.toUpperCase())}</span>` : '';
      const net = it.network ? `<span class="ov-inb-tag">${esc(it.network.toUpperCase())}</span>` : '';
      return `<button type="button" class="ov-inb-card ${sel?'is-sel':''} ${it.enable?'':'is-off'}" data-inb-id="${it.id}" ${it.enable?"":"disabled"}>
        <div class="ov-inb-top"><span class="ov-inb-rem" title="${esc(it.remark)}">${esc(it.remark||('Inbound #'+it.id))}</span><span class="ov-inb-id">#${it.id}</span></div>
        <div class="ov-inb-tags"><span class="ov-inb-tag">${esc((it.protocol||'').toUpperCase())}</span>${net}${sec}<span class="ov-inb-tag">:${it.port}</span><span class="ov-inb-tag">👥 ${it.clients}</span><span class="ov-inb-tag ${it.enable?'is-on':'is-off'}">${it.enable?'فعال':'خاموش'}</span></div>
      </button>`;
    }).join('');
    if (st && !st.classList.contains('is-err')) {
      st.textContent = curId ? `اینباند انتخاب‌شده: #${curId} · مجموع ${curItems.length} اینباند روی سرور` : `یک یا چند اینباند انتخاب کنید (${curItems.length} اینباند روی سرور یافت شد)`;
    }
  }

  async function load(force){
    if (!syncMode()) return;
    const d = dlg(), box = el('ovInbBox'), st = el('ovInbStatus'), grid = el('ovInbGrid');
    if (!d || !box || !st || !grid || getComputedStyle(box).display === 'none') return;
    const sid = Number(d.querySelector('[name=server_id]')?.value || 0);
    if (!sid) { curItems = []; grid.innerHTML = ''; st.className = 'ov-inb-status muted small'; st.textContent = 'ابتدا یک سرور انتخاب کنید.'; return; }
    if (!force && cache[sid]) { curItems = cache[sid]; st.className = 'ov-inb-status muted small'; render(); return; }
    const seq = ++reqSeq;
    st.className = 'ov-inb-status muted small'; st.textContent = 'در حال دریافت لیست اینباندها از پنل سرور...'; grid.innerHTML = '';
    try {
      const j = await api('inbounds_list', { server_id: sid });
      if (seq !== reqSeq || !syncMode()) return;
      if (!j || j.error) { curItems = []; st.className = 'ov-inb-status is-err'; st.textContent = '⚠ ' + (j?.error || j?.msg || 'خطا در دریافت لیست اینباندها'); return; }
      curItems = cache[sid] = Array.isArray(j.inbounds) ? j.inbounds : [];
      st.className = 'ov-inb-status muted small';
      if (!curItems.length) { st.textContent = 'هیچ اینباندی روی این سرور ساخته نشده است.'; grid.innerHTML = ''; return; }
      render();
    } catch (err) {
      if (seq !== reqSeq) return;
      curItems = []; st.className = 'ov-inb-status is-err'; st.textContent = '⚠ ' + (err && err.message ? err.message : 'خطا در ارتباط با سرور برای دریافت اینباندها.');
    }
  }

  document.addEventListener('click', e => {
    const c = e.target.closest('#ovInbGrid .ov-inb-card');
    if (c) {
      const d = dlg(); if (!d) return;
      const rawId = Number(c.getAttribute('data-inb-id') || 0);
      const kindVal = d.querySelector('[name=kind]')?.value || '';
      const prevId = Number(d.querySelector('[name=inbound_id]')?.value || 0);
      let id = (kindVal === 'rahgozar' && prevId === rawId) ? 0 : rawId;
      const multi=d.querySelector('[name=smile_ids]');
      if(multi && kindVal==='shared'){
        const ids=new Set((multi.value||String(prevId)).split(',').map(Number).filter(Boolean));
        if(ids.has(rawId))ids.delete(rawId);else ids.add(rawId);
        multi.value=[...ids].join(',');id=[...ids][0]||0;
      }
      const it = curItems.find(x => x.id === id);
      const inp = d.querySelector('[name=inbound_id]');
      if (inp) { inp.value = id > 0 ? String(id) : ''; inp.dispatchEvent(new Event('input', {bubbles:true})); inp.dispatchEvent(new Event('change', {bubbles:true})); }
      if (it) { setSel(d.querySelector('[name=protocol]'), it.protocol); setSel(d.querySelector('[name=type]'), it.network); if (typeof planKind === 'function') try { planKind(); } catch(_){} }
      render();
      return;
    }
    if (e.target.closest('#ovInbRefresh')) load(true);
  });

  document.addEventListener('input', e => {
    if (e.target.id === 'ovInbSearch') render();
  });

  document.addEventListener('change', e => {
    if (e.target.closest('#dlgPlan') && e.target.name === 'server_id') {
      if(e.isTrusted)dlg().querySelectorAll('[name=smile_ids],[name=inbound_id]').forEach(x=>x.value='');
      const s = el('ovInbSearch'); if (s) s.value = '';
      syncMode();
      setTimeout(() => load(false), 30);
    }
  });

  const frm = document.querySelector('#dlgPlan form');
  if (frm && !frm.dataset.ovInbGuard) {
    frm.dataset.ovInbGuard = '1';
    frm.addEventListener('submit', e => {
      const d = dlg(), box = el('ovInbBox');
      if (!d || !d.classList.contains('ov-inb-picker') || !box || getComputedStyle(box).display === 'none') return;
      const kind = frm.querySelector('[name=kind]')?.value || '';
      const inp = frm.querySelector('[name=inbound_id]');
      if (kind === 'shared' && (!inp || Number(inp.value) < 1)) {
        e.preventDefault();
        const st = el('ovInbStatus');
        if (st) { st.className = 'ov-inb-status is-err'; st.textContent = '⚠ لطفاً یکی از اینباندهای زیر را انتخاب کنید.'; }
        box.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    });
  }

  if (typeof window.planKind === 'function') {
    const _orig = window.planKind;
    window.planKind = function(){ const r = _orig.apply(this, arguments); syncMode(); setTimeout(() => load(false), 25); return r; };
  }

  const d0 = dlg();
  if (d0) {
    syncMode();
    new MutationObserver(() => {
      if (d0.hasAttribute('open')) {
        const s = el('ovInbSearch'); if (s) s.value = '';
        syncMode();
        setTimeout(() => load(false), 45);
      }
    }).observe(d0, { attributes: true, attributeFilter: ['open', 'class', 'style'] });
  }
})();
</script>
<!-- OV_INB_PICKER_UI_END -->



<?php page_foot();
