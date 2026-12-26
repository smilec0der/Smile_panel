<?php
require __DIR__ . '/includ/ui.php';
require_once __DIR__ . '/includ/settings.php';
require_once __DIR__ . '/../core/welcome.php';
require_once __DIR__ . '/../core/buttons.php';
require __DIR__ . '/../settings/values.php';

$t = OVERAL_TENANT;
$cur = setting_json('START_MSG');
$mediaDir = tenant_data_dir(OVERAL_TENANT_ID) . '/welcome';

handle_post(function ($a) use ($cur, $mediaDir, $t) {
    global $mainValues;
    if ($a === 'save' || $a === 'test') {
        $html = welcome_clean($_POST['text'] ?? '');
        if ($html === '') throw new RuntimeException('متن پیام خوشامد خالی است.');
        if (mb_strlen(strip_tags($html)) > 4000) throw new RuntimeException('متن طولانی‌تر از حد مجاز تلگرام (۴۰۹۶ حرف) است.');
        $data = ['text' => $html, 'media' => $cur['media'] ?? null];
        if (!empty($_POST['media_remove'])) $data['media'] = null;
        $f = $_FILES['media'] ?? null;
        if ($f && $f['error'] === UPLOAD_ERR_OK) {
            $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
            $type = in_array($ext, ['mp4', 'mov', 'gif'], true) ? 'video' : (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) ? 'photo' : null);
            if (!$type) throw new RuntimeException('فقط عکس (jpg, png, webp) یا ویدیو (mp4) قابل قبول است.');
            if ($f['size'] > ($type === 'video' ? 50 : 10) * 1048576) throw new RuntimeException('حجم فایل زیاد است (عکس تا ۱۰ و ویدیو تا ۵۰ مگابایت).');
            if (!is_dir($mediaDir)) @mkdir($mediaDir, 0750, true);
            foreach (glob($mediaDir . '/*') ?: [] as $old) @unlink($old);
            $dest = $mediaDir . '/welcome-' . time() . '.' . $ext;
            if (!move_uploaded_file($f['tmp_name'], $dest)) throw new RuntimeException('ذخیره فایل ممکن نشد.');
            $data['media'] = ['type' => $type, 'file' => $dest, 'file_id' => null, 'name' => $f['name']];
        } elseif ($f && $f['error'] !== UPLOAD_ERR_NO_FILE) {
            throw new RuntimeException('بارگذاری فایل ناموفق بود (حجم بیشتر از حد مجاز سرور؟).');
        }
        if ($data['media'] && mb_strlen(strip_tags($html)) > 1000) flash('warn', 'متن بیشتر از ۱۰۲۴ حرف است؛ عکس/ویدیو جدا و متن بعد از آن ارسال می‌شود.');

        if ($a === 'test') {
            // send to the bot owner, exactly as users will see it (menu buttons are not shown in the test)
            $u = ['userid' => $t['admin_id'], 'name' => 'نام کاربر', 'username' => 'username', 'wallet' => 125000];
            $msg = welcome_fill($html, $u, tenant_display_name($t));
            $res = null;
            if ($data['media']) {
                $cap = mb_strlen(strip_tags($msg)) <= 1000;
                $res = welcome_send_file($t['bot_token'], $t['admin_id'], $data['media']['type'], $data['media']['file'], $cap ? $msg : '');
                if (!empty($res['ok']) && !$cap) $res = tg($t['bot_token'], 'sendMessage', ['chat_id' => $t['admin_id'], 'text' => $msg, 'parse_mode' => 'HTML']);
            } else {
                $res = tg($t['bot_token'], 'sendMessage', ['chat_id' => $t['admin_id'], 'text' => $msg, 'parse_mode' => 'HTML']);
            }
            if (empty($res['ok'])) throw new RuntimeException('تلگرام پیام را قبول نکرد: ' . ($res['description'] ?? '') . ' — متن را بررسی کنید.');
            flash('ok', 'پیام آزمایشی برای شما (مالک ربات) در تلگرام ارسال شد. متن ذخیره نشد؛ اگر درست بود «ذخیره» را بزنید.');
            $_SESSION['welcome_draft'] = $html;
            return;
        }
        setting_json_save('START_MSG', $data);
        unset($_SESSION['welcome_draft']);
        flash('ok', 'پیام خوشامد ذخیره شد و از همین حالا با /start نمایش داده می‌شود.');
    } elseif ($a === 'reset') {
        q("DELETE FROM setting WHERE type='START_MSG'");
        foreach (glob($mediaDir . '/*') ?: [] as $old) @unlink($old);
        unset($_SESSION['welcome_draft']);
        flash('ok', 'پیام خوشامد به حالت پیش‌فرض برگشت.');
    }
});

$cur = setting_json('START_MSG');
$text = $_SESSION['welcome_draft'] ?? ($cur['text'] ?? welcome_default_html($mainValues['start_message']));
$media = $cur['media'] ?? null;
$isDefault = empty($cur['text']);
page_head('پیام خوشامد');
?>
<main class="wrap">
<form method="post" enctype="multipart/form-data" class="wl-grid" id="wlForm">
  <?= csrf_field() ?><input type="hidden" name="action" value="save" id="wlAction">
  <section class="card wl-edit">
    <header class="wl-h">
      <div><h2>پیام /start</h2><p class="muted small">اولین پیامی که کاربر بعد از زدن /start می‌بیند. تغییرات بلافاصله بعد از ذخیره در ربات اعمال می‌شود.</p></div>
      <?php if ($isDefault): ?><span class="pill-badge">پیش‌فرض</span><?php else: ?><span class="pill-badge on">شخصی‌سازی‌شده</span><?php endif; ?>
    </header>

    <div class="wl-tools" role="toolbar" aria-label="قالب‌بندی">
      <button type="button" class="wl-tb" onclick="wlWrap('b')" title="درشت"><b>B</b></button>
      <button type="button" class="wl-tb" onclick="wlWrap('i')" title="کج"><i>I</i></button>
      <button type="button" class="wl-tb" onclick="wlWrap('u')" title="زیرخط"><u>U</u></button>
      <button type="button" class="wl-tb" onclick="wlWrap('s')" title="خط‌خورده"><s>S</s></button>
      <button type="button" class="wl-tb" onclick="wlWrap('code')" title="کد (لمس = کپی)"><span class="mono">&lt;/&gt;</span></button>
      <button type="button" class="wl-tb" onclick="wlWrap('tg-spoiler')" title="مخفی (اسپویلر)">▒</button>
      <button type="button" class="wl-tb" onclick="wlWrap('blockquote')" title="نقل‌قول">❝</button>
      <button type="button" class="wl-tb" onclick="wlLink()" title="لینک">🔗</button>
      <button type="button" class="wl-tb" onclick="wlEmoji()" title="ایموجی پرمیوم">✨</button>
      <span class="wl-sep"></span>
      <?php foreach (WELCOME_VARS as $v => $label): ?>
        <button type="button" class="chip-btn wl-var" onclick="wlIns('<?= $v ?>')" title="<?= $label ?>"><?= $label ?></button>
      <?php endforeach; ?>
    </div>
    <textarea name="text" id="wlText" rows="12" dir="auto" spellcheck="false"><?= htmlspecialchars($text, ENT_NOQUOTES) ?></textarea>
    <div class="wl-meta"><span class="muted small" id="wlCount"></span><span class="muted small">قالب‌بندی تلگرام (HTML) · متغیرها برای هر کاربر با اطلاعات خودش پر می‌شوند</span></div>

    <div class="wl-media">
      <b class="small">عکس یا ویدیو بالای پیام <span class="muted">(اختیاری)</span></b>
      <?php if ($media): ?>
        <div class="wl-file"><span><?= $media['type'] === 'video' ? '🎬' : '🖼' ?> <?= h($media['name'] ?? basename($media['file'])) ?></span>
          <label class="check"><input type="checkbox" name="media_remove" value="1" onchange="wlPrev()"> حذف</label></div>
      <?php endif; ?>
      <label class="drop wl-drop"><b class="drop-name"><?= $media ? 'جایگزین کردن فایل' : 'انتخاب عکس یا ویدیو' ?></b><small class="muted">jpg، png، webp تا ۱۰ مگ · mp4 تا ۵۰ مگ</small>
        <input type="file" name="media" accept="image/jpeg,image/png,image/webp,video/mp4" onchange="wlFile(this)"></label>
    </div>

    <div class="btn-row wl-actions">
      <button class="btn primary" type="submit" onclick="wlAct('save')">ذخیره پیام خوشامد</button>
      <button class="btn ghost" type="submit" onclick="wlAct('test')">ارسال آزمایشی برای من</button>
      <?php if (!$isDefault): ?><button class="btn ghost danger-t" type="submit" onclick="if(!confirm(T('پیام خوشامد به حالت پیش‌فرض برگردد؟')))return false;wlAct('reset')">برگرداندن پیش‌فرض</button><?php endif; ?>
    </div>
  </section>

  <aside class="ml-phone wl-phone" aria-label="پیش‌نمایش در تلگرام">
    <div class="ml-phone-top"><span class="ml-ava"><?= h(mb_strtoupper(mb_substr(ltrim(tenant_display_name($t), '@'), 0, 1))) ?></span><b><?= h(tenant_display_name($t)) ?></b><small>ربات</small></div>
    <div class="ml-chat">
      <div class="wl-me">/start</div>
      <div class="ml-bubble wl-bubble"><div class="wl-img" id="wlImg" <?= $media && $media['type'] === 'photo' ? '' : 'hidden' ?>><?= $media && $media['type'] === 'photo' && is_file($media['file']) ? '<img alt="" src="welcome_media.php?v=' . filemtime($media['file']) . '">' : '' ?></div>
        <div class="wl-vid" id="wlVid" <?= $media && $media['type'] === 'video' ? '' : 'hidden' ?>>🎬 ویدیو</div>
        <div id="wlOut" dir="auto"></div></div>
      <div class="ml-kb wl-kb" dir="ltr"><div class="ml-row"><span class="tgbtn s-def"><span class="lbl">📦 کانفیگ‌های من</span></span><span class="tgbtn s-success"><span class="lbl">🛒 خرید کانفیگ</span></span></div><div class="ml-row"><span class="tgbtn s-def"><span class="lbl">💳 شارژ کیف پول</span></span></div></div>
    </div>
    <p class="muted small ml-note">پیش‌نمایش با اطلاعات یک کاربر نمونه. دکمه‌ها همان منوی اصلی ربات هستند (از بخش «ظاهر دکمه‌ها»).</p>
  </aside>
</form>
</main>
<script>
var WL_SAMPLE = {'{name}':'علی','{username}':'@ali_user','{id}':'123456789','{wallet}':'125,000 تومان','{bot}':<?= json_encode(tenant_display_name($t), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>};
var ta = document.getElementById('wlText');
function wlAct(a){document.getElementById('wlAction').value=a;}
function wlSel(){return [ta.selectionStart, ta.selectionEnd];}
function wlPut(before, after){var s=wlSel(),v=ta.value,mid=v.slice(s[0],s[1]);ta.value=v.slice(0,s[0])+before+mid+after+v.slice(s[1]);ta.focus();ta.selectionStart=s[0]+before.length;ta.selectionEnd=s[0]+before.length+mid.length;wlPrev();}
function wlWrap(t){wlPut('<'+t+'>','</'+t+'>');}
function wlIns(v){wlPut(v,'');}
function wlLink(){var u=prompt('https://');if(!u)return;if(!/^(https?|tg):\/\//i.test(u))u='https://'+u;wlPut('<a href="'+u.replace(/"/g,'')+'">','</a>');}
function wlEmoji(){var id=prompt(T('آیدی ایموجی پرمیوم (از دستور /emoji در ربات):'));if(!id)return;id=fa2en(id).replace(/\D/g,'');if(!id)return;wlPut('<tg-emoji emoji-id="'+id+'">⭐️','</tg-emoji>');}
function wlFile(i){var f=i.files[0];i.parentNode.querySelector('.drop-name').textContent=f?f.name:'';var img=document.getElementById('wlImg'),vid=document.getElementById('wlVid');
  if(f&&/^image\//.test(f.type)){var r=new FileReader();r.onload=function(){img.innerHTML='<img alt="" src="'+r.result+'">';img.hidden=false;vid.hidden=true;};r.readAsDataURL(f);}
  else if(f){img.hidden=true;vid.hidden=false;}}
/* render Telegram HTML safely for the preview */
function wlRender(src){
  var allowed={B:1,STRONG:1,I:1,EM:1,U:1,INS:1,S:1,STRIKE:1,DEL:1,CODE:1,PRE:1,A:1,'TG-SPOILER':1,BLOCKQUOTE:1,'TG-EMOJI':1};
  var doc=new DOMParser().parseFromString('<div>'+src.replace(/\n/g,'<br>')+'</div>','text/html'),root=doc.body.firstChild;
  (function walk(n){[].slice.call(n.childNodes).forEach(function(c){
    if(c.nodeType===1){walk(c);
      if(c.tagName==='BR')return;
      if(!allowed[c.tagName]){while(c.firstChild)n.insertBefore(c.firstChild,c);n.removeChild(c);return;}
      [].slice.call(c.attributes).forEach(function(a){if(!(c.tagName==='A'&&a.name==='href'))c.removeAttribute(a.name);});
      if(c.tagName==='A'&&!/^(https?|tg):/i.test(c.getAttribute('href')||''))c.removeAttribute('href');
      if(c.tagName==='A')c.setAttribute('target','_blank');
    }});})(root);
  return root.innerHTML;
}
function wlPrev(){
  var v=ta.value;Object.keys(WL_SAMPLE).forEach(function(k){v=v.split(k).join(WL_SAMPLE[k].replace(/</g,'&lt;'));});
  document.getElementById('wlOut').innerHTML=wlRender(v);
  var rm=document.querySelector('[name=media_remove]');if(rm){document.getElementById('wlImg').style.opacity=rm.checked?.25:1;}
  var n=ta.value.replace(/<[^>]+>/g,'').length;document.getElementById('wlCount').textContent=n+' / 4096';
}
ta.addEventListener('input',wlPrev);wlPrev();
</script>
<?php page_foot();
