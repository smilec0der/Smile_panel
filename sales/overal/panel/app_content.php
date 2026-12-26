<?php
/** v57: news, FAQ and ads shown inside the bot's own app. */
require __DIR__ . '/includ/app_ui.php';
$tab = in_array($_GET['tab'] ?? '', ['news', 'faq', 'ads', 'iads'], true) ? $_GET['tab'] : 'news';

handle_post(function ($a) {
    $id = post_int('id');
    switch ($a) {
        case 'news':
            $t = post_str('title', 190); if ($t === '') throw new RuntimeException('عنوان را بنویسید.');
            if ($id) q("UPDATE app_news SET title=?, body=?, important=?, active=? WHERE id=?", 'ssiii', $t, post_str('body', 5000), !empty($_POST['important']) ? 1 : 0, !empty($_POST['active']) ? 1 : 0, $id);
            else q("INSERT INTO app_news (title, body, important, active, created) VALUES (?,?,?,1,?)", 'ssii', $t, post_str('body', 5000), !empty($_POST['important']) ? 1 : 0, time());
            flash('ok', 'خبر ذخیره شد و در برنامه کاربرها نمایش داده می‌شود.'); break;
        case 'news_del': q("DELETE FROM app_news WHERE id=?", 'i', $id); flash('ok', 'حذف شد.'); break;
        case 'faq':
            $qq = post_str('q', 255); if ($qq === '') throw new RuntimeException('سوال را بنویسید.');
            if ($id) q("UPDATE app_faq SET q=?, a=?, sort=?, active=? WHERE id=?", 'ssiii', $qq, post_str('a', 5000), post_int('sort'), !empty($_POST['active']) ? 1 : 0, $id);
            else q("INSERT INTO app_faq (q, a, sort, active) VALUES (?,?,?,1)", 'ssi', $qq, post_str('a', 5000), post_int('sort'));
            flash('ok', 'ذخیره شد.'); break;
        case 'faq_del': q("DELETE FROM app_faq WHERE id=?", 'i', $id); flash('ok', 'حذف شد.'); break;
        // v80: on/off in one tap, order with arrows, ready-made questions
        case 'faq_toggle': q("UPDATE app_faq SET active=1-active WHERE id=?", 'i', $id); flash('ok', 'ذخیره شد.'); break;
        case 'faq_move':
            $all = q("SELECT id FROM app_faq ORDER BY sort, id"); $ids = array_map(fn($r) => (int)$r['id'], $all);
            $i = array_search($id, $ids, true);
            $j = $i === false ? false : ($_POST['dir'] === 'up' ? $i - 1 : $i + 1);
            if ($i !== false && $j >= 0 && $j < count($ids)) { [$ids[$i], $ids[$j]] = [$ids[$j], $ids[$i]]; }
            foreach ($ids as $n => $fid) q("UPDATE app_faq SET sort=? WHERE id=?", 'ii', $n + 1, $fid);
            break;
        case 'faq_seed':
            $n = app_faq_seed(); flash('ok', $n ? fa_num($n) . ' سؤال آماده اضافه شد (خاموش)؛ هر کدام را خواستید روشن کنید.' : 'همه سؤال‌های آماده از قبل هستند.'); break;
        case 'ad':
            $link = post_str('link', 255); if ($link !== '' && !preg_match('#^(https?|tg)://#i', $link)) $link = 'https://' . $link;
            $days = post_int('days');
            $img = app_save_image('image', 'ad', 800);
            if ($id) {
                if ($img) { $old = q1("SELECT image FROM app_ads WHERE id=?", 'i', $id); if ($old && $old['image']) @unlink(app_files_dir() . '/' . basename($old['image'])); q("UPDATE app_ads SET image=? WHERE id=?", 'si', $img, $id); }
                q("UPDATE app_ads SET title=?, text=?, link=?, place=?, active=? WHERE id=?", 'ssssii', post_str('title', 190), post_str('text', 255), $link, ($_POST['place'] ?? '') === 'account' ? 'account' : 'home', !empty($_POST['active']) ? 1 : 0, $id);
            } else {
                q("INSERT INTO app_ads (title, text, image, link, place, active, starts, ends) VALUES (?,?,?,?,?,1,?,?)", 'sssssii', post_str('title', 190), post_str('text', 255), $img, $link,
                    ($_POST['place'] ?? '') === 'account' ? 'account' : 'home', time(), $days > 0 ? time() + $days * 86400 : 0);
            }
            flash('ok', 'تبلیغ ذخیره شد.'); break;
        case 'iad':   // v66: full-screen ad shown right after connecting
            $file = app_save_media('file', 'iad', 15);
            if (!$id && !$file) throw new RuntimeException('عکس یا ویدیوی تبلیغ را انتخاب کنید.');
            $link = post_str('url', 255); if ($link !== '' && !preg_match('#^(https?|tg)://#i', $link)) $link = 'https://' . $link;
            $dur = max(3, min(60, post_int('duration', 10))); $skip = max(0, min(60, post_int('skip_after', 5)));
            if (!empty($_POST['noskip'])) $skip = 999;
            $start = strtotime(post_str('start', 10) ?: 'today') ?: strtotime('today'); $len = max(0, post_int('len_days'));
            $days = 0; foreach ((array)($_POST['wd'] ?? []) as $d) $days |= 1 << max(0, min(6, (int)$d)); if (!$days) $days = 127;
            $hf = max(0, min(23, post_int('h_from', 0))); $ht = max(1, min(24, post_int('h_to', 24)));
            $freq = in_array($_POST['freq'] ?? '', ['each', 'day', 'hours'], true) ? $_POST['freq'] : 'each';
            $target = in_array($_POST['target'] ?? '', ['all', 'guest', 'sub', 'reseller', 'anon'], true) ? $_POST['target'] : 'all';
            $os = in_array($_POST['os'] ?? '', ['all', 'android', 'windows'], true) ? $_POST['os'] : 'all';
            $vals = [post_str('title', 100), $link, post_str('btn', 40), $dur, $skip, $start, $len ? $start + $len * 86400 : 0, $days, $hf, $ht, $freq, max(1, min(168, post_int('freq_h', 6))), $target, post_int('reseller_id'), $os, post_int('prio'), !empty($_POST['active']) || !$id ? 1 : 0];
            if ($id) {
                if ($file) { $old = q1("SELECT file FROM app_iads WHERE id=?", 'i', $id); if ($old && $old['file']) @unlink(app_files_dir() . '/' . basename($old['file']));
                    q("UPDATE app_iads SET file=?, kind=? WHERE id=?", 'ssi', $file, preg_match('/\.(mp4|webm)$/', $file) ? 'video' : 'image', $id); }
                q("UPDATE app_iads SET title=?, url=?, btn=?, duration=?, skip_after=?, starts=?, ends=?, days=?, h_from=?, h_to=?, freq=?, freq_h=?, target=?, reseller_id=?, os=?, prio=?, active=? WHERE id=?",
                    'sssiiiiiiisisisiii', ...[...$vals, $id]);
            } else {
                q("INSERT INTO app_iads (title, url, btn, duration, skip_after, starts, ends, days, h_from, h_to, freq, freq_h, target, reseller_id, os, prio, active, file, kind, created) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)",
                    'sssiiiiiiisisisiissi', ...[...$vals, $file, preg_match('/\.(mp4|webm)$/', $file) ? 'video' : 'image', time()]);
            }
            flash('ok', 'تبلیغ ذخیره شد. برنامه‌ها حداکثر تا ۳ دقیقه دیگر آن را می‌گیرند و از اتصال بعدی نشان می‌دهند.'); break;
        case 'iad_tgl': q("UPDATE app_iads SET active=1-active WHERE id=?", 'i', $id); flash('ok', 'ذخیره شد.'); break;
        case 'iad_del': $old = q1("SELECT file FROM app_iads WHERE id=?", 'i', $id); if ($old && $old['file']) @unlink(app_files_dir() . '/' . basename($old['file'])); q("DELETE FROM app_iads WHERE id=?", 'i', $id); flash('ok', 'حذف شد.'); break;
        case 'ad_del': $old = q1("SELECT image FROM app_ads WHERE id=?", 'i', $id); if ($old && $old['image']) @unlink(app_files_dir() . '/' . basename($old['image'])); q("DELETE FROM app_ads WHERE id=?", 'i', $id); flash('ok', 'حذف شد.'); break;
    }
}, 'tab=' . $tab);

app_head('اخبار، سوالات و تبلیغات');
$TABS = ['news' => 'اخبار و اطلاعیه', 'faq' => 'سوالات متداول', 'ads' => 'بنر تبلیغاتی', 'iads' => 'تبلیغ تمام‌صفحه بعد از اتصال'];
?>
<main class="wrap">
<div class="app-tabs"><?php foreach ($TABS as $k => $l): ?><a class="<?= $tab === $k ? 'on' : '' ?>" href="?tab=<?= $k ?>"><?= $l ?></a><?php endforeach; ?></div>

<?php if ($tab === 'news'): $rows = q("SELECT * FROM app_news ORDER BY id DESC"); ?>
<section class="card">
  <div class="section-head"><h2>خبر جدید</h2><span class="muted small">خبر «مهم» با قاب نورانی نمایش داده می‌شود و موقع باز شدن برنامه یک بار باز می‌شود</span></div>
  <form method="post" class="grid"><?= csrf_field() ?><input type="hidden" name="action" value="news">
    <label class="full">عنوان<input name="title" required maxlength="190"></label>
    <label class="full">متن<textarea name="body" rows="4"></textarea></label>
    <label class="check"><input type="checkbox" name="important" value="1"> خبر مهم</label>
    <div class="full"><button class="btn primary">انتشار در برنامه</button></div></form>
</section>
<?php foreach ($rows as $r): ?>
<section class="card" style="margin-top:12px;<?= $r['important'] ? 'border-color:var(--app-a);box-shadow:0 0 0 1px var(--app-a),0 0 30px -12px var(--app-a)' : '' ?>">
  <details><summary class="app-row" style="cursor:pointer;list-style:none"><b><?= h($r['title']) ?></b><?php if ($r['important']): ?><span class="app-tag main">مهم</span><?php endif; ?><?php if (!$r['active']): ?><span class="app-tag bad">پنهان</span><?php endif; ?><span class="muted small" style="margin-inline-start:auto"><?= jd($r['created']) ?></span></summary>
  <form method="post" class="grid" style="margin-top:12px"><?= csrf_field() ?><input type="hidden" name="action" value="news"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
    <label class="full">عنوان<input name="title" required value="<?= h($r['title']) ?>"></label>
    <label class="full">متن<textarea name="body" rows="4"><?= h($r['body']) ?></textarea></label>
    <label class="check"><input type="checkbox" name="important" value="1" <?= $r['important'] ? 'checked' : '' ?>> مهم</label>
    <label class="check"><input type="checkbox" name="active" value="1" <?= $r['active'] ? 'checked' : '' ?>> نمایش در برنامه</label>
    <div class="full app-row"><button class="btn primary sm">ذخیره</button></div></form>
  <form method="post" data-confirm="این خبر حذف شود؟"><?= csrf_field() ?><input type="hidden" name="action" value="news_del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn ghost sm danger">حذف</button></form></details>
</section>
<?php endforeach; ?>

<?php elseif ($tab === 'faq'): if (setting_get('APP_FAQ_SEEDED', '') !== '1') { app_faq_seed(); setting_set('APP_FAQ_SEEDED', '1'); }
  $rows = q("SELECT * FROM app_faq ORDER BY sort, id"); $on = count(array_filter($rows, fn($r) => (int)$r['active'])); ?>
<style>
.fq-head{display:flex;align-items:center;gap:12px;flex-wrap:wrap}.fq-head .push{flex:1}
.fq{display:flex;align-items:center;gap:12px;padding:12px 14px;border-radius:16px;border:1px solid var(--line);background:var(--panel2);margin-top:10px}
.fq.off{opacity:.62}.fq .ord{display:flex;flex-direction:column;gap:2px}.fq .ord button{width:28px;height:22px;border-radius:7px;border:1px solid var(--line);background:transparent;color:var(--muted);cursor:pointer;font-size:11px;line-height:1}
.fq .ord button:disabled{opacity:.3;cursor:default}.fq .num{width:30px;height:30px;border-radius:10px;display:grid;place-items:center;font-weight:800;background:var(--panel);font-size:13px}
.fq .fq-tx{flex:1;min-width:0}.fq .fq-tx b{display:block}.fq .fq-tx small{display:block;color:var(--muted);font-size:12px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.fq-sw{position:relative;width:46px;height:26px;border-radius:99px;border:0;background:rgba(127,127,127,.35);cursor:pointer;flex:none;transition:.2s}
.fq-sw:after{content:"";position:absolute;top:3px;right:3px;width:20px;height:20px;border-radius:50%;background:#fff;transition:.2s}
.fq-sw.on{background:var(--accent,#7c5cff)}.fq-sw.on:after{right:23px}
.fq details{margin-top:0}.fq-edit{padding:4px 14px 14px;margin-top:-6px;border:1px solid var(--line);border-top:0;border-radius:0 0 16px 16px;background:var(--panel2)}
</style>
<section class="card">
  <div class="fq-head"><div><h2 style="margin:0">سوالات متداول برنامه</h2><p class="muted small" style="margin:4px 0 0"><?= fa_num($on) ?> روشن از <?= fa_num(count($rows)) ?> سؤال · با کلید هر سؤال را در برنامه نشان دهید یا پنهان کنید.</p></div><span class="push"></span>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="faq_seed"><button class="btn ghost sm">📚 افزودن سؤال‌های آماده</button></form>
    <button class="btn primary sm" type="button" onclick="document.getElementById('fqNew').showModal()">+ سؤال جدید</button></div>
  <?php foreach ($rows as $i => $r): $off = !(int)$r['active']; ?>
  <div class="fq <?= $off ? 'off' : '' ?>">
    <form method="post" class="ord"><?= csrf_field() ?><input type="hidden" name="action" value="faq_move"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
      <button name="dir" value="up" <?= $i === 0 ? 'disabled' : '' ?> aria-label="بالا">▲</button><button name="dir" value="down" <?= $i === count($rows) - 1 ? 'disabled' : '' ?> aria-label="پایین">▼</button></form>
    <span class="num"><?= fa_num($i + 1) ?></span>
    <div class="fq-tx"><b><?= h($r['q']) ?></b><small><?= h(mb_substr(preg_replace('/\s+/u', ' ', (string)$r['a']), 0, 120)) ?></small></div>
    <button type="button" class="btn ghost sm" onclick="document.getElementById('fq<?= (int)$r['id'] ?>').showModal()">✏️ ویرایش</button>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="faq_toggle"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="fq-sw <?= $off ? '' : 'on' ?>" title="<?= $off ? 'روشن کردن' : 'خاموش کردن' ?>" aria-label="<?= $off ? 'روشن کردن' : 'خاموش کردن' ?>"></button></form>
  </div>
  <dialog class="pub-dlg" id="fq<?= (int)$r['id'] ?>" onclick="if(event.target===this)this.close()"><form method="post" class="pub-form"><?= csrf_field() ?><input type="hidden" name="action" value="faq"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="sort" value="<?= (int)$r['sort'] ?>">
    <b>ویرایش سؤال</b>
    <label>سؤال<input name="q" required maxlength="255" value="<?= h($r['q']) ?>"></label>
    <label>جواب<textarea name="a" rows="6"><?= h($r['a']) ?></textarea></label>
    <label class="check"><input type="checkbox" name="active" value="1" <?= $r['active'] ? 'checked' : '' ?>> در برنامه نشان داده شود</label>
    <div style="display:flex;gap:8px;justify-content:space-between;align-items:center"><button class="btn ghost sm danger" type="submit" form="fqd<?= (int)$r['id'] ?>">حذف</button>
      <span style="display:flex;gap:8px"><button type="button" class="btn ghost sm" onclick="this.closest('dialog').close()">انصراف</button><button class="btn primary sm">ذخیره</button></span></div></form>
    <form method="post" id="fqd<?= (int)$r['id'] ?>" data-confirm="این سؤال حذف شود؟"><?= csrf_field() ?><input type="hidden" name="action" value="faq_del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"></form></dialog>
  <?php endforeach; ?>
  <?php if (!$rows): ?><p class="muted">هنوز سؤالی نیست؛ «افزودن سؤال‌های آماده» را بزنید یا یک سؤال بنویسید.</p><?php endif; ?>
</section>
<dialog class="pub-dlg" id="fqNew" onclick="if(event.target===this)this.close()"><form method="post" class="pub-form"><?= csrf_field() ?><input type="hidden" name="action" value="faq"><input type="hidden" name="sort" value="<?= count($rows) + 1 ?>">
  <b>سؤال جدید</b>
  <label>سؤال<input name="q" required maxlength="255" placeholder="مثلاً از کجا بفهمم حجمم تمام شده؟"></label>
  <label>جواب<textarea name="a" rows="6"></textarea></label>
  <div style="display:flex;gap:8px;justify-content:flex-end"><button type="button" class="btn ghost sm" onclick="this.closest('dialog').close()">انصراف</button><button class="btn primary sm">افزودن</button></div></form></dialog>
<style>
.pub-dlg{padding:0;border:0;background:transparent;max-width:none;color:inherit;position:fixed;inset:0;margin:auto;width:fit-content;height:fit-content}
.pub-dlg::backdrop{background:rgba(3,4,12,.62);backdrop-filter:blur(5px);-webkit-backdrop-filter:blur(5px)}
.pub-form{width:min(520px,92vw);display:grid;gap:12px;padding:20px;border-radius:20px;background:var(--solid,#14162a);border:1px solid var(--line);box-shadow:0 30px 80px -20px rgba(0,0,0,.7);color:var(--text)}
.pub-form>b{font-size:17px}.pub-form label{display:grid;gap:6px}.pub-form label.check{display:flex;align-items:center;gap:8px}.pub-form textarea{width:100%}
</style>

<?php elseif ($tab === 'iads'):
  $rows = q("SELECT * FROM app_iads ORDER BY active DESC, prio DESC, id DESC"); $rs = q("SELECT id, name FROM app_resellers ORDER BY name");
  $WD = ['شنبه', 'یکشنبه', 'دوشنبه', 'سه‌شنبه', 'چهارشنبه', 'پنجشنبه', 'جمعه'];
  $form = function ($r = null) use ($rs, $WD) { $r = $r ?: ['id' => 0, 'title' => '', 'url' => '', 'btn' => '', 'duration' => 10, 'skip_after' => 5, 'starts' => strtotime('today'), 'ends' => 0, 'days' => 127, 'h_from' => 0, 'h_to' => 24, 'freq' => 'each', 'freq_h' => 6, 'target' => 'all', 'reseller_id' => 0, 'os' => 'all', 'prio' => 0, 'active' => 1]; ob_start(); ?>
  <form method="post" enctype="multipart/form-data" class="grid iad-form"><?= csrf_field() ?><input type="hidden" name="action" value="iad"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>">
    <label>عنوان (برای خودتان)<input name="title" maxlength="100" value="<?= h($r['title']) ?>"></label>
    <label>عکس یا ویدیو<?= $r['id'] ? ' (خالی = همان قبلی)' : '' ?><input type="file" name="file" accept="image/png,image/jpeg,image/webp,image/gif,video/mp4,video/webm" <?= $r['id'] ? '' : 'required' ?>><small class="muted">عکس عمودی ۱۰۸۰×۱۹۲۰ یا ویدیوی MP4 تا ۱۵ مگابایت</small></label>
    <label>لینک دکمه (اختیاری)<input name="url" dir="ltr" placeholder="https://t.me/…" value="<?= h($r['url']) ?>"></label>
    <label>متن دکمه<input name="btn" maxlength="40" placeholder="عضویت در کانال" value="<?= h($r['btn']) ?>"></label>
    <label>مدت نمایش (ثانیه)<input type="number" name="duration" min="3" max="60" value="<?= (int)$r['duration'] ?>"></label>
    <label>دکمه «رد کردن» بعد از (ثانیه)<input type="number" name="skip_after" min="0" max="60" value="<?= min(60, (int)$r['skip_after']) ?>"></label>
    <label class="check"><input type="checkbox" name="noskip" value="1" <?= (int)$r['skip_after'] >= 999 ? 'checked' : '' ?>> رد کردن ممنوع (تا آخر پخش شود)</label>
    <label>از تاریخ<input type="date" name="start" value="<?= date('Y-m-d', (int)$r['starts'] ?: time()) ?>"></label>
    <label>چند روز (۰ = بدون پایان)<input type="number" name="len_days" min="0" value="<?= (int)$r['ends'] ? (int)round(((int)$r['ends'] - (int)$r['starts']) / 86400) : 0 ?>"></label>
    <div class="full"><div class="muted small" style="margin-bottom:6px">روزهای هفته</div><div class="app-row" style="flex-wrap:wrap;gap:6px">
      <?php foreach ($WD as $i => $d): ?><label class="check app-tag"><input type="checkbox" name="wd[]" value="<?= $i ?>" <?= ((int)$r['days'] >> $i) & 1 ? 'checked' : '' ?>> <?= $d ?></label><?php endforeach; ?></div></div>
    <label>از ساعت<input type="number" name="h_from" min="0" max="23" value="<?= (int)$r['h_from'] ?>"></label>
    <label>تا ساعت<input type="number" name="h_to" min="1" max="24" value="<?= (int)$r['h_to'] ?>"></label>
    <label>هر کاربر چند بار ببیند<select name="freq"><option value="each" <?= $r['freq'] === 'each' ? 'selected' : '' ?>>هر بار که وصل می‌شود</option><option value="day" <?= $r['freq'] === 'day' ? 'selected' : '' ?>>روزی یک بار</option><option value="hours" <?= $r['freq'] === 'hours' ? 'selected' : '' ?>>هر چند ساعت یک بار</option></select></label>
    <label>فاصله (ساعت) برای «هر چند ساعت»<input type="number" name="freq_h" min="1" max="168" value="<?= (int)$r['freq_h'] ?>"></label>
    <label>به چه کسانی<select name="target"><?php foreach (['all' => 'همه', 'sub' => 'کاربرهای اشتراکی', 'guest' => 'فقط مهمان‌ها', 'anon' => 'فقط کانفیگ شخصی (بدون حساب)', 'reseller' => 'کاربرهای یک نماینده'] as $k => $l): ?><option value="<?= $k ?>" <?= $r['target'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
    <label>نماینده (برای گزینه بالا)<select name="reseller_id"><option value="0">—</option><?php foreach ($rs as $x): ?><option value="<?= (int)$x['id'] ?>" <?= (int)$r['reseller_id'] === (int)$x['id'] ? 'selected' : '' ?>><?= h($x['name']) ?></option><?php endforeach; ?></select></label>
    <label>دستگاه<select name="os"><?php foreach (['all' => 'اندروید و ویندوز', 'android' => 'فقط اندروید', 'windows' => 'فقط ویندوز'] as $k => $l): ?><option value="<?= $k ?>" <?= $r['os'] === $k ? 'selected' : '' ?>><?= $l ?></option><?php endforeach; ?></select></label>
    <label>اولویت (بیشتر = اول)<input type="number" name="prio" value="<?= (int)$r['prio'] ?>"></label>
    <?php if ($r['id']): ?><label class="check"><input type="checkbox" name="active" value="1" <?= $r['active'] ? 'checked' : '' ?>> فعال</label><?php endif; ?>
    <div class="full"><button class="btn primary"><?= $r['id'] ? 'ذخیره' : 'انتشار تبلیغ' ?></button></div></form>
  <?php return ob_get_clean(); };
?>
<section class="card">
  <div class="section-head"><h2>تبلیغ تمام‌صفحه بعد از اتصال</h2><span class="muted small">کاربر که وصل شد، تبلیغ با شمارش معکوس روی صفحه می‌آید؛ اتصال هیچ‌وقت منتظر تبلیغ نمی‌ماند</span></div>
  <?= $form() ?>
</section>
<?php foreach ($rows as $r): $live = $r['active'] && (int)$r['starts'] <= time() && (!(int)$r['ends'] || (int)$r['ends'] > time()); ?>
<section class="card" style="margin-top:12px"><details><summary class="app-row" style="cursor:pointer;list-style:none;flex-wrap:wrap;gap:10px">
  <?php if ($r['kind'] === 'video'): ?><span class="app-tag">🎬 ویدیو</span><?php else: ?><img src="<?= h(app_bot_url() . 'settings/app_dl.php?img=' . rawurlencode($r['file'])) ?>" alt="" style="width:40px;height:60px;object-fit:cover;border-radius:8px"><?php endif; ?>
  <b><?= h($r['title'] ?: 'تبلیغ #' . $r['id']) ?></b>
  <span class="app-tag <?= $live ? 'main' : 'bad' ?>"><?= $live ? 'در حال پخش' : (!$r['active'] ? 'خاموش' : ((int)$r['starts'] > time() ? 'شروع ' . jd($r['starts']) : 'تمام شده')) ?></span>
  <span class="muted small">نمایش <?= fa_num($r['shows']) ?> · رد <?= fa_num($r['skips']) ?> · کلیک <?= fa_num($r['clicks']) ?><?= $r['shows'] ? ' (' . fa_num(round($r['clicks'] / $r['shows'] * 100, 1)) . '٪)' : '' ?></span></summary>
  <div style="margin-top:12px"><?= $form($r) ?></div>
  <div class="app-row" style="margin-top:8px"><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="iad_tgl"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn ghost sm"><?= $r['active'] ? 'خاموش کردن' : 'روشن کردن' ?></button></form>
  <form method="post" data-confirm="این تبلیغ حذف شود؟"><?= csrf_field() ?><input type="hidden" name="action" value="iad_del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn ghost sm danger">حذف</button></form></div>
</details></section>
<?php endforeach; ?>
<?php if (!$rows): ?><p class="muted" style="margin-top:12px">هنوز تبلیغی نساخته‌اید.</p><?php endif; ?>

<?php else: $rows = q("SELECT * FROM app_ads ORDER BY id DESC"); ?>
<section class="card">
  <div class="section-head"><h2>تبلیغ جدید</h2><span class="muted small">در صفحه اصلی یا صفحه حساب برنامه نمایش داده می‌شود؛ بازدید و کلیک شمرده می‌شود</span></div>
  <form method="post" enctype="multipart/form-data" class="grid"><?= csrf_field() ?><input type="hidden" name="action" value="ad">
    <label>عنوان<input name="title" maxlength="190"></label><label>متن کوتاه<input name="text" maxlength="255"></label>
    <label>لینک<input name="link" dir="ltr" placeholder="https://"></label>
    <label>تصویر (حداکثر ۸۰۰ کیلوبایت)<input type="file" name="image" accept="image/png,image/jpeg,image/webp"></label>
    <label>محل نمایش<select name="place"><option value="home">صفحه اصلی</option><option value="account">صفحه حساب</option></select></label>
    <label>مدت (روز، ۰ = همیشه)<input type="number" name="days" min="0" value="0"></label>
    <div class="full"><button class="btn primary">انتشار</button></div></form>
</section>
<section class="card table-card" style="margin-top:12px"><table class="table"><thead><tr><th>تبلیغ</th><th>محل</th><th>بازدید</th><th>کلیک</th><th>پایان</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?><tr>
  <td><div class="app-row"><?php if ($r['image']): ?><img src="<?= h(app_bot_url() . 'settings/app_dl.php?img=' . rawurlencode($r['image'])) ?>" alt="" style="width:54px;height:36px;object-fit:cover;border-radius:8px"><?php endif; ?><div><b><?= h($r['title'] ?: '—') ?></b><div class="muted small"><?= h($r['text']) ?></div></div></div></td>
  <td><?= $r['place'] === 'account' ? 'حساب' : 'اصلی' ?><?= $r['active'] ? '' : ' <span class="app-tag bad">خاموش</span>' ?></td>
  <td><?= fa_num($r['views']) ?></td><td><?= fa_num($r['clicks']) ?><?= $r['views'] ? ' <span class="muted small">(' . fa_num(round($r['clicks'] / $r['views'] * 100, 1)) . '٪)</span>' : '' ?></td>
  <td class="muted small"><?= $r['ends'] ? jd($r['ends']) : 'همیشه' ?></td>
  <td><form method="post" style="display:inline"><?= csrf_field() ?><input type="hidden" name="action" value="ad"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="title" value="<?= h($r['title']) ?>"><input type="hidden" name="text" value="<?= h($r['text']) ?>"><input type="hidden" name="link" value="<?= h($r['link']) ?>"><input type="hidden" name="place" value="<?= h($r['place']) ?>"><?php if (!$r['active']): ?><input type="hidden" name="active" value="1"><?php endif; ?><button class="btn ghost sm"><?= $r['active'] ? 'خاموش' : 'روشن' ?></button></form>
    <form method="post" style="display:inline" data-confirm="حذف شود؟"><?= csrf_field() ?><input type="hidden" name="action" value="ad_del"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="btn ghost sm danger">حذف</button></form></td></tr>
<?php endforeach; ?>
<?php if (!$rows): ?><tr><td colspan="6" class="muted">تبلیغی ثبت نشده.</td></tr><?php endif; ?>
</tbody></table></section>
<?php endif; ?>
</main>
<?php app_foot();
