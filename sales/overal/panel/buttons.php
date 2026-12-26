<?php
require __DIR__ . '/includ/ui.php';
require_once __DIR__ . '/../core/buttons.php';
require_once __DIR__ . '/includ/settings.php';
require __DIR__ . '/../settings/values.php';
tenant_db_upgrade(OVERAL_TENANT_ID);

/** Main-menu buttons the owner can arrange: cb => [default label, bot setting that shows it ('' = always)]. */
function menu_items()
{
    global $buttonValues;
    $items = [];
    foreach (BTN_MENU_DEF as $cb => [$vk, $fallback, $cond]) {
        if ($cond === 'agent') continue;
        $items[$cb] = [trim($buttonValues[$vk] ?? $fallback), $cond];
    }
    foreach (q("SELECT id, type FROM setting WHERE type LIKE '%MAIN_BUTTONS%' ORDER BY id") as $r) {
        $items['showMainButtonAns' . $r['id']] = [str_replace('MAIN_BUTTONS', '', $r['type']), ''];
    }
    return $items;
}

handle_post(function ($a) {
    if ($a === 'save') {
        $emoji = $_POST['emoji'] ?? []; $style = $_POST['style'] ?? []; $char = $_POST['char'] ?? [];
        $keys = array_unique(array_merge(array_keys((array)$emoji), array_keys((array)$style)));
        $n = 0;
        foreach ($keys as $k) {
            if (!preg_match('/^(menu:[A-Za-z0-9]{3,40}|srv:\d+|cat:\d+|plan:\d+)$/', $k)) continue;
            $e = preg_replace('/\D/', '', en_num((string)($emoji[$k] ?? '')));
            if ($e !== '' && (strlen($e) < 15 || strlen($e) > 25)) throw new RuntimeException('آیدی ایموجی «' . $e . '» درست نیست؛ آن را با دستور /emoji از ربات بگیرید.');
            $s = (string)($style[$k] ?? '');
            if (!isset(BTN_STYLES[$s])) $s = '';
            $c = mb_substr((string)($char[$k] ?? ''), 0, 8);
            if ($e === '' && $s === '') q("DELETE FROM button_styles WHERE bkey=?", 's', $k);
            else { q("REPLACE INTO button_styles (bkey, emoji_id, emoji_char, style) VALUES (?,?,?,?)", 'ssss', $k, $e, $e === '' ? '' : $c, $s); $n++; }
        }
        // main-menu order, hidden buttons and custom labels
        $lay = json_decode((string)($_POST['layout'] ?? ''), true);
        if (is_array($lay) && isset($lay['items']) && is_array($lay['items'])) {
            $allowed = menu_items();
            $rows = []; $hidden = []; $labels = []; $seen = [];
            foreach ($lay['items'] as $it) {
                $cb = (string)($it['cb'] ?? '');
                if (!isset($allowed[$cb]) || isset($seen[$cb])) continue;
                $seen[$cb] = true;
                $label = trim(mb_substr(preg_replace('/\s+/u', ' ', (string)($it['label'] ?? '')), 0, 60));
                if ($label !== '' && $label !== $allowed[$cb][0]) $labels[$cb] = $label;
                if (!empty($it['hidden'])) $hidden[] = $cb;
                if (!empty($it['join']) && $rows && count($rows[count($rows) - 1]) < 3) $rows[count($rows) - 1][] = $cb;
                else $rows[] = [$cb];
            }
            setting_json_save('MENU_LAYOUT', ['rows' => $rows, 'hidden' => $hidden, 'labels' => $labels]);
        }
        @unlink(tenant_data_dir(OVERAL_TENANT_ID) . '/buttons-level.json');   // try premium emoji again
        flash('ok', 'ظاهر دکمه‌ها ذخیره شد. از این لحظه در ربات اعمال می‌شود.');
    } elseif ($a === 'reset') {
        q("DELETE FROM button_styles");
        q("DELETE FROM setting WHERE type='MENU_LAYOUT'");
        flash('ok', 'همه دکمه‌ها به حالت و چیدمان پیش‌فرض برگشتند.');
    }
});

$saved = [];
foreach (q("SELECT * FROM button_styles") as $r) $saved[$r['bkey']] = $r;
$servers = q("SELECT id, title, flag FROM server_info ORDER BY id");
$cats = q("SELECT id, title FROM server_categories WHERE parent=0 ORDER BY id");
$plans = q("SELECT p.id, p.title, p.price, s.title st FROM server_plans p LEFT JOIN server_info s ON s.id=p.server_id WHERE p.price<>0 ORDER BY p.server_id, p.id");
$level = btn_level();

/* layout editor: items in the saved order, then the rest in default order */
$menu = menu_items();
$layout = setting_json('MENU_LAYOUT');
$botState = setting_json('BOT_STATES');
$order = []; $placed = [];
foreach ((array)($layout['rows'] ?? []) as $row) {
    foreach (array_values((array)$row) as $i => $cb) {
        if (!isset($menu[$cb]) || isset($placed[$cb])) continue;
        $placed[$cb] = true; $order[] = [$cb, $i > 0];
    }
}
$defRows = BTN_MENU_ROWS;
$custom = array_values(array_filter(array_keys($menu), function ($cb) { return strpos($cb, 'showMainButtonAns') === 0; }));
foreach (array_chunk($custom, 2) as $pair) $defRows[] = $pair;
foreach ($defRows as $row) {
    $first = true;
    foreach ($row as $cb) {
        if (!isset($menu[$cb]) || isset($placed[$cb])) continue;
        $placed[$cb] = true; $order[] = [$cb, !$first && !$layout]; $first = false;
    }
}
$hiddenSet = array_flip((array)($layout['hidden'] ?? []));
$labelsSaved = (array)($layout['labels'] ?? []);
$editor = [];
foreach ($order as [$cb, $join]) {
    [$def, $cond] = $menu[$cb];
    $st = $saved['menu:' . $cb] ?? ['emoji_id' => '', 'emoji_char' => '', 'style' => ''];
    $off = $cond !== '' && ($botState[$cond] ?? '') !== 'on';
    $editor[] = ['cb' => $cb, 'def' => $def, 'label' => $labelsSaved[$cb] ?? '', 'join' => $join, 'hidden' => isset($hiddenSet[$cb]),
                 'off' => $off, 'style' => $st['style'], 'emoji' => $st['emoji_id'], 'char' => $st['emoji_char']];
}

function bs_row($key, $label, $sub = '')
{
    global $saved;
    $s = $saved[$key] ?? ['emoji_id' => '', 'emoji_char' => '', 'style' => ''];
    $html = '<div class="bs-row" data-key="' . hs($key) . '">'
        . '<div class="bs-prev"><span class="tgbtn s-' . ($s['style'] ?: 'def') . '">'
        . '<img class="ce" alt="" ' . ($s['emoji_id'] !== '' ? 'src="emoji.php?id=' . hs($s['emoji_id']) . '"' : 'hidden') . '>'
        . '<span class="lbl" data-full="' . h($label) . '">' . h($s['emoji_id'] !== '' ? btn_strip_lead($label) : $label) . '</span></span>'
        . ($sub !== '' ? '<small class="muted">' . h($sub) . '</small>' : '') . '</div>'
        . '<div class="bs-ctrl">'
        . '<div class="emo-in"><input name="emoji[' . hs($key) . ']" value="' . hs($s['emoji_id']) . '" dir="ltr" inputmode="numeric" placeholder="آیدی ایموجی پرمیوم" onchange="emoCheck(this)">'
        . '<input type="hidden" name="char[' . hs($key) . ']" value="' . h($s['emoji_char']) . '">'
        . '<button type="button" class="icon-btn" title="حذف ایموجی" onclick="emoClear(this)">✕</button></div>'
        . '<div class="colors" role="radiogroup" aria-label="رنگ دکمه">';
    foreach (BTN_STYLES as $v => $name) {
        $html .= '<label title="' . $name . '"><input type="radio" name="style[' . hs($key) . ']" value="' . $v . '"' . ($s['style'] === $v ? ' checked' : '') . ' onchange="bsStyle(this)"><i class="c-' . ($v ?: 'def') . '"></i></label>';
    }
    return $html . '</div></div></div>';
}

page_head('ظاهر دکمه‌ها');
?>
<main class="wrap">
<section class="card bs-help">
  <div class="bs-steps">
    <div><b>۱</b><span>در ربات خودتان دستور <code dir="ltr">/emoji</code> را بفرستید و بعد ایموجی پرمیوم دلخواه را ارسال کنید؛ ربات آیدی آن را می‌دهد.</span></div>
    <div><b>۲</b><span>آیدی را جلوی دکمه وارد کنید؛ پیش‌نمایش همان لحظه نشان داده می‌شود. رنگ دکمه را هم انتخاب کنید.</span></div>
    <div><b>۳</b><span>ذخیره را بزنید؛ از پیام بعدی، دکمه‌های ربات با همین ظاهر نمایش داده می‌شوند.</span></div>
  </div>
  <p class="hint">ایموجی پرمیوم روی دکمه فقط وقتی نمایش داده می‌شود که حساب سازنده ربات (مالک ربات در BotFather) تلگرام پرمیوم داشته باشد. اگر تلگرام قبول نکند، ربات خودکار همان ایموجی معمولی متن را نشان می‌دهد و کار ربات متوقف نمی‌شود. رنگ دکمه‌ها به پرمیوم نیاز ندارد و در نسخه‌های جدید تلگرام دیده می‌شود.</p>
  <?php if ($level < 2): ?><div class="flash warn" style="margin:10px 0 0">تلگرام اخیراً ایموجی‌های پرمیوم را رد کرده است، بنابراین ربات فعلاً <?= $level === 1 ? 'فقط رنگ‌ها' : 'ظاهر ساده' ?> را نمایش می‌دهد. با ذخیره دوباره، دوباره امتحان می‌شود.</div><?php endif; ?>
</section>

<form method="post" class="bs-form">
  <?= csrf_field() ?><input type="hidden" name="action" value="save">
  <div class="acc-group">
    <details class="acc" open><summary><i class="acc-ico"><?= svg(ICONS['home'], 19) ?></i><span class="acc-t"><b>منوی اصلی</b><small>چیدمان، متن، رنگ و ایموجی دکمه‌هایی که کاربر بعد از /start می‌بیند</small></span><i class="chev"></i></summary>
      <div class="acc-body"><div class="acc-in">
        <div class="ml-presets">
          <span class="muted small">ترکیب‌های آماده:</span>
          <button type="button" class="chip-btn" onclick="mlPreset('clean')">✨ ساده و شیک</button>
          <button type="button" class="chip-btn" onclick="mlPreset('key')">🎯 فقط دکمه‌های مهم</button>
          <button type="button" class="chip-btn" onclick="mlPreset('bold')">🎨 رنگی و پررنگ</button>
          <span class="ml-sep"></span>
          <span class="muted small">چیدمان:</span>
          <button type="button" class="chip-btn" onclick="mlShape(2)">دو ستونه</button>
          <button type="button" class="chip-btn" onclick="mlShape(1)">تک ستونه</button>
          <button type="button" class="chip-btn" onclick="mlShape(0)">پیش‌فرض</button>
        </div>
        <div class="ml-grid">
          <div class="ml-list" id="mlList"></div>
          <aside class="ml-phone" aria-label="پیش‌نمایش منو در تلگرام">
            <div class="ml-phone-top"><span class="ml-ava"><?= h(mb_strtoupper(mb_substr(ltrim(tenant_display_name(OVERAL_TENANT), '@'), 0, 1))) ?></span><b><?= h(tenant_display_name(OVERAL_TENANT)) ?></b><small>ربات</small></div>
            <div class="ml-chat">
              <div class="ml-bubble"><?= h('👋 به ربات خوش آمدید') ?><br><span><?= h('یکی از گزینه‌های زیر را انتخاب کنید 👇') ?></span></div>
              <div class="ml-kb" id="mlKb" dir="ltr"></div>
            </div>
            <p class="muted small ml-note">✋ دکمه‌ها را بگیرید و بکشید تا جابجا شوند؛ روی یک دکمه رها کنید تا کنارش برود، یا بین دو ردیف تا ردیف جدید شود. با زدن روی هر دکمه، تنظیماتش باز می‌شود.<br>دکمه‌های کم‌رنگ در تنظیمات ربات خاموش هستند و به کاربر نشان داده نمی‌شوند.</p>
          </aside>
        </div>
        <input type="hidden" name="layout" id="mlLayout">
      </div></div></details>

    <details class="acc"><summary><i class="acc-ico"><?= svg(ICONS['server'], 19) ?></i><span class="acc-t"><b>سرورها</b><small><?= fa_num(count($servers)) ?> سرور · مرحله انتخاب لوکیشن در خرید</small></span><i class="chev"></i></summary>
      <div class="acc-body"><div class="acc-in bs-list">
        <?php foreach ($servers as $s) echo bs_row('srv:' . $s['id'], trim($s['flag'] . ' ' . $s['title'])); ?>
        <?php if (!$servers): ?><p class="muted small">هنوز سروری اضافه نکرده‌اید.</p><?php endif; ?>
      </div></div></details>

    <details class="acc"><summary><i class="acc-ico"><?= svg(ICONS['cat'], 19) ?></i><span class="acc-t"><b>دسته‌بندی‌ها</b><small><?= fa_num(count($cats)) ?> دسته</small></span><i class="chev"></i></summary>
      <div class="acc-body"><div class="acc-in bs-list">
        <?php foreach ($cats as $c) echo bs_row('cat:' . $c['id'], $c['title']); ?>
        <?php if (!$cats): ?><p class="muted small">هنوز دسته‌ای ساخته نشده.</p><?php endif; ?>
      </div></div></details>

    <details class="acc"><summary><i class="acc-ico"><?= svg(ICONS['plan'], 19) ?></i><span class="acc-t"><b>پلن‌ها</b><small><?= fa_num(count($plans)) ?> پلن</small></span><i class="chev"></i></summary>
      <div class="acc-body"><div class="acc-in bs-list">
        <?php if (count($plans) > 8): ?><input class="search" type="search" placeholder="جستجوی پلن…" oninput="filterRows(this,'.bs-plan')"><?php endif; ?>
        <?php foreach ($plans as $p) echo str_replace('class="bs-row"', 'class="bs-row bs-plan"', bs_row('plan:' . $p['id'], $p['title'] . ' - ' . number_format($p['price']) . ' تومان', (string)$p['st'])); ?>
        <?php if (!$plans): ?><p class="muted small">هنوز پلنی ساخته نشده.</p><?php endif; ?>
      </div></div></details>
  </div>
  <div class="bs-save">
    <button class="btn primary" type="submit">ذخیره ظاهر دکمه‌ها</button>
    <button class="btn ghost" type="submit" form="bsReset">برگرداندن همه به پیش‌فرض</button>
  </div>
</form>
<form method="post" id="bsReset" data-confirm="همه ایموجی‌ها و رنگ‌ها پاک شوند؟"><?= csrf_field() ?><input type="hidden" name="action" value="reset"></form>
</main>
<script>
var ML = <?= json_encode($editor, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
var ML_T = <?= json_encode(['up' => 'بالا', 'down' => 'پایین', 'join' => 'کنار قبلی', 'hide' => 'نمایش', 'off' => 'در تنظیمات خاموش', 'emoji' => 'آیدی ایموجی پرمیوم', 'color' => 'رنگ دکمه', 'drag' => 'جابجایی', 'label' => 'متن دکمه'], JSON_UNESCAPED_UNICODE) ?>;
var ML_STY = <?= json_encode(array_keys(BTN_STYLES)) ?>;
function mlEsc(s){return String(s).replace(/[&<>"]/g,function(c){return{'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c];});}
function mlRender(){
  var list=document.getElementById('mlList'), html='';
  ML.forEach(function(it,i){
    var key='menu:'+it.cb;
    html+='<div class="ml-item'+(it.hidden?' is-hidden':'')+(it.join&&i>0?' is-join':'')+'" draggable="true" data-i="'+i+'">'
      +'<div class="ml-l1"><span class="ml-drag" title="'+T(ML_T.drag)+'">⋮⋮</span>'
      +'<input class="ml-label" value="'+mlEsc(it.label)+'" placeholder="'+mlEsc(it.def)+'" maxlength="60" aria-label="'+T(ML_T.label)+'" oninput="ML['+i+'].label=this.value;mlKb()">'
      +'<button type="button" class="icon-btn" title="'+T(ML_T.up)+'" onclick="mlMove('+i+',-1)"'+(i==0?' disabled':'')+'>▲</button>'
      +'<button type="button" class="icon-btn" title="'+T(ML_T.down)+'" onclick="mlMove('+i+',1)"'+(i==ML.length-1?' disabled':'')+'>▼</button></div>'
      +'<div class="ml-l2"><div class="emo-in"><input name="emoji['+key+']" value="'+mlEsc(it.emoji)+'" dir="ltr" inputmode="numeric" placeholder="'+T(ML_T.emoji)+'" onchange="mlEmo(this,'+i+')">'
      +'<input type="hidden" name="char['+key+']" value="'+mlEsc(it.char)+'"></div>'
      +'<div class="colors" role="radiogroup" aria-label="'+T(ML_T.color)+'">'
      +ML_STY.map(function(v){return '<label><input type="radio" name="style['+key+']" value="'+v+'"'+(it.style===v?' checked':'')+' onchange="ML['+i+'].style=this.value;mlKb()"><i class="c-'+(v||'def')+'"></i></label>';}).join('')
      +'</div>'
      +(i>0?'<label class="ml-chip"><input type="checkbox"'+(it.join?' checked':'')+' onchange="ML['+i+'].join=this.checked;mlRender()"><span>↔ '+T(ML_T.join)+'</span></label>':'')
      +'<label class="ml-chip"><input type="checkbox"'+(!it.hidden?' checked':'')+' onchange="ML['+i+'].hidden=!this.checked;mlRender()"><span>👁 '+T(ML_T.hide)+'</span></label>'
      +(it.off?'<span class="ml-off">'+T(ML_T.off)+'</span>':'')
      +'</div></div>';
  });
  list.innerHTML=html; mlKb();
}
/* rows of the menu as lists of ML indexes (hidden buttons keep their place) */
function mlRows(){var rows=[];ML.forEach(function(it,i){if(it.join&&rows.length&&i>0)rows[rows.length-1].push(i);else rows.push([i]);});return rows;}
function mlFromRows(rows){var out=[];rows.forEach(function(r){r.forEach(function(i,k){var it=ML[i];it.join=k>0;out.push(it);});});ML=out;}
function mlVis(r){return r.filter(function(i){return !ML[i].hidden;}).length;}
function mlKb(){
  var kb=document.getElementById('mlKb'), html='';
  mlRows().forEach(function(r,ri){
    var vis=r.filter(function(i){return !ML[i].hidden;});
    for(var c=0;c<vis.length;c+=3){
      html+='<div class="ml-row" data-r="'+ri+'">'+vis.slice(c,c+3).map(function(i){var it=ML[i],t=it.label||it.def;
        if(it.emoji)t=stripLead(t);
        return '<span class="tgbtn s-'+(it.style||'def')+(it.off?' is-off':'')+'" data-i="'+i+'" title="'+mlEsc(T(ML_T.drag))+'">'+(it.emoji?'<img class="ce" alt="" draggable="false" src="emoji.php?id='+encodeURIComponent(it.emoji)+'">':'')+'<span class="lbl">'+mlEsc(t)+'</span></span>';}).join('')+'</div>';
    }
  });
  html+='<div class="ml-row"><span class="tgbtn s-def is-adm"><span class="lbl">⚙️ مدیریت ربات</span></span></div>';
  kb.innerHTML=html;
  document.getElementById('mlLayout').value=JSON.stringify({items:ML.map(function(it){return{cb:it.cb,label:it.label,hidden:it.hidden,join:it.join};})});
}
/* drag buttons inside the Telegram preview (mouse and touch) */
(function(){
  var kb=document.getElementById('mlKb'), st=null;
  function clear(){kb.querySelectorAll('.drop-l,.drop-r,.drop-bad').forEach(function(x){x.classList.remove('drop-l','drop-r','drop-bad');});var l=kb.querySelector('.ml-line');if(l)l.remove();}
  function target(x,y){
    st.ghost.style.display='none';var el=document.elementFromPoint(x,y);st.ghost.style.display='';
    if(!el||!kb.contains(el))return null;
    var b=el.closest('.tgbtn[data-i]');
    if(b&&+b.dataset.i!==st.src){var r=b.getBoundingClientRect(),row=b.closest('.ml-row');
      // near the top or bottom edge of a button = between rows
      if(y<r.top+r.height*.25)return {row:+row.dataset.r,above:true,el:row};
      if(y>r.bottom-r.height*.25)return {row:+row.dataset.r,above:false,el:row};
      return {btn:b,i:+b.dataset.i,after:x>r.left+r.width/2};}
    var rows=[].slice.call(kb.querySelectorAll('.ml-row[data-r]'));if(!rows.length)return null;
    for(var k=0;k<rows.length;k++){var rr=rows[k].getBoundingClientRect();if(y<rr.top+rr.height/2)return {row:+rows[k].dataset.r,above:true,el:rows[k]};}
    var last=rows[rows.length-1];return {row:+last.dataset.r,above:false,el:last};
  }
  function show(t){
    clear();if(!t)return;
    if(t.btn){
      var rows=mlRows(),ri=rows.findIndex(function(r){return r.indexOf(t.i)>=0;}),r=rows[ri];
      var full=mlVis(r.filter(function(i){return i!==st.src;}))>=3;
      t.btn.classList.add(full?'drop-bad':(t.after?'drop-r':'drop-l'));t.full=full;
    }else{
      var line=document.createElement('div');line.className='ml-line';
      if(t.above)t.el.parentNode.insertBefore(line,t.el);else t.el.parentNode.insertBefore(line,t.el.nextSibling);
    }
  }
  function drop(t){
    var rows=mlRows().map(function(r){return r.filter(function(i){return i!==st.src;});});
    if(t.btn&&!t.full){
      var ri=rows.findIndex(function(r){return r.indexOf(t.i)>=0;}),pos=rows[ri].indexOf(t.i)+(t.after?1:0);
      rows[ri].splice(pos,0,st.src);
    }else if(t.btn){
      var ri2=rows.findIndex(function(r){return r.indexOf(t.i)>=0;});rows.splice(ri2+1,0,[st.src]);
    }else{
      var at=t.row+(t.above?0:1);
      // row indexes were taken before removing the source; empty rows are dropped afterwards
      rows.splice(at,0,[st.src]);
    }
    mlFromRows(rows.filter(function(r){return r.length;}));mlRender();
  }
  kb.addEventListener('pointerdown',function(e){
    var b=e.target.closest('.tgbtn[data-i]');if(!b||e.button>0)return;
    st={src:+b.dataset.i,btn:b,x:e.clientX,y:e.clientY,on:false,ghost:null,id:e.pointerId};
  });
  window.addEventListener('pointermove',function(e){
    if(!st||e.pointerId!==st.id)return;
    if(!st.on){if(Math.abs(e.clientX-st.x)+Math.abs(e.clientY-st.y)<6)return;
      st.on=true;var r=st.btn.getBoundingClientRect();st.ghost=st.btn.cloneNode(true);st.ghost.classList.add('ml-ghost');
      st.ghost.style.width=r.width+'px';st.dx=e.clientX-r.left;st.dy=e.clientY-r.top;document.body.appendChild(st.ghost);st.btn.classList.add('ml-src');kb.classList.add('dragging');}
    e.preventDefault();
    st.ghost.style.left=(e.clientX-st.dx)+'px';st.ghost.style.top=(e.clientY-st.dy)+'px';
    st.t=target(e.clientX,e.clientY);show(st.t);
  },{passive:false});
  function end(e){
    if(!st||(e&&e.pointerId!==st.id))return;
    var s=st;st=null;clear();kb.classList.remove('dragging');
    if(s.ghost)s.ghost.remove();s.btn.classList.remove('ml-src');
    if(!s.on){mlFocus(s.src);return;}
    st=s;if(s.t)drop(s.t);st=null;
  }
  window.addEventListener('pointerup',end);window.addEventListener('pointercancel',function(){if(st){if(st.ghost)st.ghost.remove();st.btn.classList.remove('ml-src');kb.classList.remove('dragging');clear();st=null;}});
})();
/* tapping a preview button opens its settings in the list */
function mlFocus(i){var el=document.querySelector('.ml-item[data-i="'+i+'"]');if(!el)return;
  el.scrollIntoView({behavior:'smooth',block:'center'});el.classList.remove('flash');void el.offsetWidth;el.classList.add('flash');
  var inp=el.querySelector('.ml-label');setTimeout(function(){inp&&inp.focus({preventScroll:true});},350);}
function mlMove(i,d){var j=i+d;if(j<0||j>=ML.length)return;var t=ML[i];ML[i]=ML[j];ML[j]=t;mlRender();}
function mlShape(n){
  var vis=0;
  ML.forEach(function(it,i){
    if(n===1)it.join=false;
    else if(n===2){it.join=(!it.hidden&&vis%2===1);if(!it.hidden)vis++;}
  });
  if(n===0){var d=<?= json_encode(array_map(function ($r) { return array_values($r); }, $defRows)) ?>,pos={},joins={};
    d.forEach(function(r){r.forEach(function(cb,k){joins[cb]=k>0;pos[cb]=Object.keys(pos).length;});});
    ML.sort(function(a,b){return (pos[a.cb]===undefined?999:pos[a.cb])-(pos[b.cb]===undefined?999:pos[b.cb]);});
    ML.forEach(function(it){it.join=!!joins[it.cb];});}
  mlRender();
}
function mlPreset(p){
  var map={clean:{},key:{buySubscription:'success',increaseMyWallet:'primary'},
    bold:{buySubscription:'success',mySubscriptions:'primary',increaseMyWallet:'primary',getTestAccount:'success',supportSection:'primary',inviteFriends:'primary'}}[p]||{};
  ML.forEach(function(it){it.style=map[it.cb]||'';});
  mlRender(); toast(T('ترکیب انتخاب شد؛ برای اعمال در ربات «ذخیره» را بزنید.'));
}
function mlEmo(inp,i){
  var v=fa2en(inp.value).replace(/\D/g,'');inp.value=v;ML[i].emoji=v;
  var ch=inp.parentNode.querySelector('input[name^=char]');
  if(!v){ch.value='';ML[i].char='';inp.classList.remove('bad');mlKb();return;}
  inp.classList.remove('bad');inp.classList.add('wait');
  api('emoji',{id:v}).then(function(r){inp.classList.remove('wait');
    if(!r.ok){inp.classList.add('bad');toast(r.msg||T('خطا'),true);ML[i].emoji='';mlKb();return;}
    ch.value=r.char||'';ML[i].char=r.char||'';mlKb();}).catch(function(){inp.classList.remove('wait');});
}
/* drag & drop (desktop); the arrows work everywhere */
(function(){var from=null,list=document.getElementById('mlList');
  list.addEventListener('dragstart',function(e){var it=e.target.closest('.ml-item');if(!it||e.target.closest('input'))return;from=+it.dataset.i;it.classList.add('dragging');e.dataTransfer.effectAllowed='move';try{e.dataTransfer.setData('text/plain',String(from));}catch(x){}});
  list.addEventListener('dragend',function(){from=null;list.querySelectorAll('.drop-to,.dragging').forEach(function(x){x.classList.remove('drop-to','dragging');});});
  list.addEventListener('dragover',function(e){if(from===null)return;e.preventDefault();var it=e.target.closest('.ml-item');list.querySelectorAll('.drop-to').forEach(function(x){x.classList.remove('drop-to');});if(it)it.classList.add('drop-to');});
  list.addEventListener('drop',function(e){e.preventDefault();var it=e.target.closest('.ml-item');if(from===null||!it)return;var to=+it.dataset.i;if(to===from)return;var m=ML.splice(from,1)[0];ML.splice(to,0,m);from=null;mlRender();});
})();
mlRender();
function bsRow(el){return el.closest('.bs-row');}
function bsStyle(r){var b=bsRow(r).querySelector('.tgbtn');b.className='tgbtn s-'+(r.value||'def');}
function stripLead(t){return t.replace(/^(?:[\u{1F1E6}-\u{1F1FF}]{2}|[\u{1F000}-\u{1FAFF}\u{2600}-\u{27BF}\u{2B00}-\u{2BFF}]️?|[️‍\s|])+/u,'')||t;}
function emoClear(b){var row=bsRow(b),i=row.querySelector('.emo-in input[name^=emoji]');i.value='';row.querySelector('input[name^=char]').value='';
  var img=row.querySelector('.ce');img.hidden=true;img.removeAttribute('src');var l=row.querySelector('.lbl');l.textContent=l.dataset.full;i.classList.remove('bad');}
function emoCheck(i){var row=bsRow(i),v=fa2en(i.value).replace(/\D/g,'');i.value=v;if(!v)return emoClear(i);
  i.classList.remove('bad');i.classList.add('wait');
  api('emoji',{id:v}).then(function(r){i.classList.remove('wait');
    if(!r.ok){i.classList.add('bad');toast(r.msg||T('خطا'),true);return;}
    row.querySelector('input[name^=char]').value=r.char||'';
    var img=row.querySelector('.ce');img.src=r.preview;img.hidden=false;var l=row.querySelector('.lbl');l.textContent=stripLead(l.dataset.full);
  }).catch(function(){i.classList.remove('wait');});}
</script>
<?php page_foot();
