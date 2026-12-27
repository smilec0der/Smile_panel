<?php
/**
 * SmileXray v42: «درگاه OverPay» on the master side — shared by every bot and the super-admin panel.
 *  - own sub-domain for the gateway pages (pay.example.com), with the main domain as fallback
 *  - a ledger of every OverPay transaction and bank SMS across all bots (reports in admin/opay.php)
 *  - the main admin may switch the gateway off for single bots
 */

/* ------------------------------------------------------------------ key / value settings */

function overal_settings_table()
{
    static $done = false;
    if ($done) return;
    $done = true;
    master_db()->query("CREATE TABLE IF NOT EXISTS overal_settings (k VARCHAR(64) NOT NULL, v MEDIUMTEXT NULL, PRIMARY KEY (k)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}
function overal_setting($k, $def = null)
{
    $c = &$GLOBALS['__overalSettings'];
    if (is_array($c) && array_key_exists($k, $c)) return $c[$k] ?? $def;
    overal_settings_table();
    $r = overal_q("SELECT v FROM overal_settings WHERE k=?", 's', (string)$k);
    $c[$k] = ($r && $r[0]['v'] !== null) ? $r[0]['v'] : null;
    return $c[$k] ?? $def;
}
function overal_setting_put($k, $v)
{
    overal_settings_table();
    overal_q("REPLACE INTO overal_settings (k, v) VALUES (?, ?)", 'ss', (string)$k, (string)$v);
    $GLOBALS['__overalSettings'][$k] = (string)$v;
}

/* ------------------------------------------------------------------ gateway domain */

/** The gateway sub-domain, only once its check passed (DNS + HTTPS); '' otherwise. */
function opay_domain()
{
    $d = (string)overal_setting('opay_domain', '');
    return ($d !== '' && overal_setting('opay_domain_ok', '0') === '1') ? $d : '';
}
/** Base address of the gateway pages of one bot (ends with /). */
function opay_base($tenantId)
{
    $d = opay_domain();
    return $d !== '' ? 'https://' . $d . '/t/' . (int)$tenantId . '/' : tenant_bot_url($tenantId) . 'pay/';
}
function opay_page_url($tenantId, $hash) { return opay_base($tenantId) . 'overal.php?hash_id=' . rawurlencode((string)$hash); }

function opay_valid_domain($d) { return (bool)preg_match('/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,24}$/', $d); }

/* ------------------------------------------------------------------ per-bot switch */

function opay_off_list()
{
    $l = json_decode((string)overal_setting('opay_off', '[]'), true);
    return array_map('intval', is_array($l) ? $l : []);
}
function opay_allowed($tenantId)
{
    if (in_array((int)$tenantId, opay_off_list(), true)) return false;
    $t = defined('OVERAL_TENANT_ID') && (int)$tenantId === OVERAL_TENANT_ID ? ($GLOBALS['__overalTenant'] ?? null) : tenant_get((int)$tenantId);
    return !$t || tenant_feature('opay', $t) === 1;   // v50: the plan may not include the SmileXray gateway
}
function opay_set_allowed($tenantId, $on)
{
    $l = array_values(array_diff(opay_off_list(), [(int)$tenantId]));
    if (!$on) $l[] = (int)$tenantId;
    overal_setting_put('opay_off', json_encode($l));
}

/* ------------------------------------------------------------------ ledger */

function opay_tables()
{
    static $done = false;
    if ($done) return;
    $done = true;
    $db = master_db();
    $db->query("CREATE TABLE IF NOT EXISTS opay_tx (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        tenant_id INT UNSIGNED NOT NULL,
        hash_id VARCHAR(40) NOT NULL,
        user_id BIGINT NOT NULL DEFAULT 0,
        kind VARCHAR(30) NOT NULL DEFAULT '',
        amount BIGINT NOT NULL DEFAULT 0,
        phone VARCHAR(15) NOT NULL DEFAULT '',
        src_card VARCHAR(24) NOT NULL DEFAULT '',
        holder VARCHAR(80) NOT NULL DEFAULT '',
        dest_card VARCHAR(30) NOT NULL DEFAULT '',
        dest_holder VARCHAR(80) NOT NULL DEFAULT '',
        state VARCHAR(10) NOT NULL DEFAULT 'started',
        via VARCHAR(10) NOT NULL DEFAULT '',
        reason VARCHAR(255) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        paid_at DATETIME NULL,
        done_at DATETIME NULL,
        PRIMARY KEY (id),
        UNIQUE KEY uq_tx (tenant_id, hash_id),
        KEY k_created (created_at),
        KEY k_tenant (tenant_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $db->query("CREATE TABLE IF NOT EXISTS opay_sms (
        id INT UNSIGNED NOT NULL AUTO_INCREMENT,
        tenant_id INT UNSIGNED NOT NULL,
        from_no VARCHAR(40) NOT NULL DEFAULT '',
        body VARCHAR(400) NOT NULL DEFAULT '',
        amount BIGINT NOT NULL DEFAULT 0,
        result VARCHAR(20) NOT NULL DEFAULT '',
        hash_id VARCHAR(40) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
        PRIMARY KEY (id),
        KEY k_created (created_at),
        KEY k_tenant (tenant_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
}

/** Card number as 6037 99** **** 1234 (the ledger never keeps the full number). */
function opay_mask_card($n)
{
    $d = preg_replace('/\D/', '', (string)$n);
    if (strlen($d) < 10) return $d;
    return substr($d, 0, 4) . ' ' . substr($d, 4, 2) . '** **** ' . substr($d, -4);
}

/** Insert or update one transaction. Unknown keys are ignored. Never throws: the payment must not fail over a report. */
function opay_tx_save($tenantId, $hash, array $f)
{
    try {
        opay_tables();
        $cols = ['user_id' => 'i', 'kind' => 's', 'amount' => 'i', 'phone' => 's', 'src_card' => 's', 'holder' => 's', 'dest_card' => 's', 'dest_holder' => 's',
                 'state' => 's', 'via' => 's', 'reason' => 's', 'paid_at' => 's', 'done_at' => 's'];
        $f = array_intersect_key($f, $cols);
        if (isset($f['src_card'])) $f['src_card'] = opay_mask_card($f['src_card']);
        foreach (['holder', 'dest_holder'] as $k) if (isset($f[$k])) $f[$k] = mb_substr((string)$f[$k], 0, 80);
        if (isset($f['reason'])) $f['reason'] = mb_substr((string)$f['reason'], 0, 255);
        $ex = overal_q("SELECT id FROM opay_tx WHERE tenant_id=? AND hash_id=?", 'is', (int)$tenantId, (string)$hash);
        if ($ex) {
            if (!$f) return;
            $set = []; $types = ''; $vals = [];
            foreach ($f as $k => $v) { $set[] = "`$k`=?"; $types .= $cols[$k]; $vals[] = $v; }
            $types .= 'i'; $vals[] = (int)$ex[0]['id'];
            overal_q("UPDATE opay_tx SET " . implode(',', $set) . " WHERE id=?", $types, ...$vals);
        } else {
            $f = ['tenant_id' => (int)$tenantId, 'hash_id' => (string)$hash] + $f;
            $types = ''; foreach (array_keys($f) as $k) $types .= $k === 'tenant_id' ? 'i' : ($k === 'hash_id' ? 's' : $cols[$k]);
            overal_q("INSERT INTO opay_tx (`" . implode('`,`', array_keys($f)) . "`) VALUES (" . rtrim(str_repeat('?,', count($f)), ',') . ")", $types, ...array_values($f));
        }
    } catch (Throwable $e) { error_log('opay_tx_save: ' . $e->getMessage()); }
}

/** Only updates a transaction that is already in the ledger (used by the shared reject flow). */
function opay_tx_update($tenantId, $hash, array $f)
{
    try {
        opay_tables();
        if (overal_q("SELECT 1 FROM opay_tx WHERE tenant_id=? AND hash_id=?", 'is', (int)$tenantId, (string)$hash)) opay_tx_save($tenantId, $hash, $f);
    } catch (Throwable $e) { error_log('opay_tx_update: ' . $e->getMessage()); }
}

function opay_sms_save($tenantId, $from, $body, $amount, $result, $hash = '')
{
    try {
        opay_tables();
        overal_q("INSERT INTO opay_sms (tenant_id, from_no, body, amount, result, hash_id) VALUES (?,?,?,?,?,?)", 'ississ',
            (int)$tenantId, mb_substr((string)$from, 0, 40), mb_substr((string)$body, 0, 400), (int)$amount, mb_substr((string)$result, 0, 20), (string)$hash);
        if (random_int(1, 200) === 1) overal_q("DELETE FROM opay_sms WHERE created_at < ?", 's', date('Y-m-d H:i:s', time() - 90 * 86400));
    } catch (Throwable $e) { error_log('opay_sms_save: ' . $e->getMessage()); }
}

/* ------------------------------------------------------------------ owner guide (bot + web panel) */

/** Setup steps for a bot owner, as [title, text] in plain text (the bot and the web panel format them). */
function opay_guide_steps()
{
    return [
        ['ثبت کارت مقصد', "«➕ کارت‌های مقصد» ← «افزودن کارت جدید» و شماره ۱۶ رقمی با نام صاحب حساب را بفرستید، مثلاً:\n6037991234567890 - علی رضایی\nاگر چند کارت ثبت کنید، به نوبت به مشتری‌ها نشان داده می‌شوند. کارت مسدود را همان‌جا حذف کنید."],
        ['روشن کردن درگاه', "«وضعیت درگاه» را روشن کنید. با «برای خرید» و «برای افزایش موجودی» مشخص کنید دکمه کجا دیده شود. متن دکمه را از «✏️ نام درگاه» عوض کنید."],
        ['مبلغ رندم', "روشن بماند. چند تومان به هر فاکتور اضافه می‌شود تا مبلغ هر پرداخت یکتا باشد و واریزها با هم قاطی نشوند (برای تأیید با پیامک لازم است). کمینه و بیشینه را می‌توانید عوض کنید."],
        ['آنچه مشتری می‌بیند', "دکمه «💳 OverPay» ← صفحه پرداخت: شماره موبایل، کارت مبدا و نام صاحب کارت ← کارت مقصد و مبلغ دقیق ← بعد از واریز «واریز کردم» ← صفحه «در حال بررسی»."],
        ['بررسی پرداخت', "مشخصات پرداخت برای شما (یا کانال رسیدها) می‌آید. واریز را در برنامه بانک ببینید و «تایید ✅» بزنید تا سرویس ساخته یا کیف پول شارژ شود. با «عدم تایید ❌» دلیلش را بنویسید تا به مشتری نشان داده شود."],
        ['تأیید خودکار با پیامک (اختیاری)', "«📩 تأیید خودکار با پیامک بانک» را روشن کنید و از «🔗 آدرس پیامک» برنامه گوشی را وصل کنید (اندروید: SMS Forwarder یا MacroDroid، آیفون: Shortcuts). گوشی باید همان سیم‌کارتی باشد که پیامک بانکِ کارت مقصد رویش می‌آید. اگر پیامک با مبلغ فاکتور جور باشد، بدون دخالت شما تأیید می‌شود."],
        ['تست', "از یک حساب دیگر کیف پول را با مبلغ کم شارژ کنید. باید پیام پرداخت برای شما بیاید؛ اگر پیامک را وصل کرده‌اید، در «📜 آخرین پیامک‌های دریافتی» کنار پیامک ✅ دیده شود."],
    ];
}
function opay_guide_tips()
{
    return ['مشتری باید مبلغ را دقیق و با همان رقم‌های آخر واریز کند؛ این روی صفحه پرداخت هم نوشته شده.',
        'در گوشیِ پیامک، برنامه فوروارد را از «بهینه‌سازی باتری» خارج کنید تا بسته نشود.',
        'اگر مشتری گفت واریز کرده ولی تأیید نشده، پیام همان پرداخت را در ربات پیدا کنید و دستی تأیید کنید.'];
}

/** Where the owner stands: [[state, label]] with state ok | warn | off. */
function opay_status(array $cfg, $cards, $on, $allowed, $lastSmsAt)
{
    $s = [];
    $s[] = $cards ? ['ok', 'کارت مقصد: ' . $cards . ' کارت'] : ['off', 'کارت مقصد ثبت نشده'];
    $s[] = !$allowed ? ['off', 'درگاه توسط مدیریت SmileXray غیرفعال شده'] : ($on ? ['ok', 'درگاه روشن است'] : ['off', 'درگاه خاموش است']);
    $s[] = (!empty($cfg['rand']) || !empty($cfg['sms'])) ? ['ok', 'مبلغ رندم فعال'] : ['warn', 'مبلغ رندم خاموش'];
    if (empty($cfg['sms'])) $s[] = ['warn', 'تأیید با پیامک خاموش (تأیید دستی)'];
    elseif (!$lastSmsAt) $s[] = ['warn', 'تأیید با پیامک روشن، ولی هنوز پیامکی از گوشی نرسیده'];
    else $s[] = ['ok', 'گوشی وصل است (آخرین پیامک ' . (function_exists('jdate') ? jdate('m/d H:i', (int)$lastSmsAt) : date('m/d H:i', (int)$lastSmsAt)) . ')'];
    return $s;
}

/**
 * v45: steps of the phone guide (bot and web panel): [picture name, text in Telegram HTML].
 * $os = ios | and; $url = this bot's SMS address.
 */
function opay_phone_steps($os, $url)
{
    $u = '<code>' . htmlspecialchars((string)$url) . '</code>';
    if ($os === 'ios') return [
        ['ios-1', "<b>۱. برنامه Shortcuts را باز کنید</b>\n\nبرنامه «Shortcuts» (میانبرها) روی آیفون هست؛ اگر پاکش کرده‌اید از App Store نصب کنید.\n\nپایین صفحه روی <b>➕</b> بزنید تا یک میانبر جدید (New Shortcut) باز شود.\n\n<i>در iOS 17 و 18: تب <b>Automation</b> ← ➕ ← <b>Message</b> را بزنید و از مرحله ۴ ادامه دهید (آخر کار «New Blank Automation»).</i>"],
        ['ios-2', "<b>۲. نوع اجرا: وقتی پیامک می‌رسد</b>\n\nدر پنل پایین روی دکمه آبی <b>Automation</b> بزنید.\n\n⚠️ از لیست اکشن‌ها (Send Message، Open App …) چیزی انتخاب نکنید."],
        ['ios-3', "<b>۳. Message را انتخاب کنید</b>\n\nدر بخش Communication روی <b>Message</b> بزنید («When I get a message from…»)."],
        ['ios-4', "<b>۴. فرستنده = شماره پیامک بانک</b>\n\nروی <b>Sender</b> کم‌رنگ بزنید و شماره یا اسمی را بگذارید که پیامک «واریز» بانک از آن می‌آید.\n\nاگر بانک از چند شماره پیامک می‌دهد، با ➕ همه را اضافه کنید."],
        ['ios-5', "<b>۵. اکشن Get Contents of URL</b>\n\nدر کادر Search پایین بنویسید:\n<code>Get Contents of URL</code>\nو آن را انتخاب کنید (آیکون سبز)."],
        ['ios-6', "<b>۶. آدرس اختصاصی شما</b>\n\nروی کلمه آبی <b>URL</b> بزنید و این آدرس را کپی و Paste کنید:\n\n$u\n\n⚠️ این آدرس محرمانه است."],
        ['ios-7', "<b>۷. POST و JSON</b>\n\nروی فلش ⌄ کنار آدرس بزنید، بعد:\n▫️ <b>Method</b> ← <code>POST</code>\n▫️ <b>Request Body</b> ← <code>JSON</code>"],
        ['ios-8', "<b>۸. فیلد text</b>\n\n<b>Add new field</b> ← <b>Text</b>\n▫️ کادر اول (Key): تایپ کنید <code>text</code>\n▫️ کادر دوم: روی آن بزنید و از نوار بالای کیبورد <b>Shortcut Input</b> را انتخاب کنید.\n\n⚠️ جای این دو جابه‌جا نشود: سمت چپ <code>text</code> سفید، سمت راست Shortcut Input آبی."],
        ['ios-9', "<b>۹. ذخیره و اجازه</b>\n\nبا <b>‹</b> بالا سمت چپ ذخیره کنید.\n\nبار اول که پیامک بانک برسد، آیفون می‌پرسد اجازه اتصال به سرور را می‌دهید یا نه؛ <b>Always Allow</b> را بزنید تا دفعه‌های بعد خودکار کار کند."],
        ['ios-10', "<b>۱۰. تست</b>\n\nدر همان صفحه دکمه ▶️ پایین را بزنید. اگر جواب <code>\"no text\"</code> آمد یعنی اتصال درست است (چون دستی اجرا شد و پیامکی نبود).\n\nحالا «🧪 تست اتصال» را در ربات بزنید، و برای تست کامل یک خرید آزمایشی کارت به کارت کنید."],
    ];
    return [
        ['and-1', "<b>۱. نصب MacroDroid</b>\n\nبرنامه رایگان <b>MacroDroid</b> را از Google Play (یا مایکت / بازار) نصب کنید و باز کنید.\n\nروی <b>Add Macro</b> (➕) بزنید."],
        ['and-2', "<b>۲. شرط: پیامک دریافت شد</b>\n\nدر بخش <b>Triggers</b> روی ➕ بزنید ← <b>Call/SMS</b> ← <b>SMS Received</b>.\n\nاجازه خواندن پیامک را بدهید."],
        ['and-3', "<b>۳. فرستنده = شماره بانک</b>\n\n<b>Incoming From</b> ← <b>Select Number(s)</b> یا <b>Specific number</b> و شماره پیامک بانک را بگذارید.\n\nبرای Content گزینه <b>Any</b> بماند."],
        ['and-4', "<b>۴. کار: درخواست HTTP</b>\n\nدر بخش <b>Actions</b> روی ➕ بزنید ← <b>Connectivity</b> (یا Web Interactions) ← <b>HTTP Request</b>."],
        ['and-5', "<b>۵. آدرس و POST</b>\n\n▫️ <b>Request method</b> ← <code>POST</code>\n▫️ <b>URL</b> ← این آدرس را Paste کنید:\n\n$u\n\n⚠️ این آدرس محرمانه است."],
        ['and-6', "<b>۶. متن پیامک در بدنه</b>\n\nتب <b>Content body</b>:\n▫️ Content type ← <code>text/plain</code>\n▫️ داخل کادر، از دکمه <b>…</b> (Magic Text) گزینه <b>SMS message</b> را انتخاب کنید تا متن پیامک فرستاده شود.\n\n✔️ را بزنید."],
        ['and-7', "<b>۷. ذخیره و باتری</b>\n\nیک اسم بدهید (مثلاً SmileXray) و ✔️ ذخیره کنید.\n\n⚠️ در تنظیمات گوشی ← Apps ← MacroDroid ← Battery را روی <b>Unrestricted / بدون محدودیت</b> بگذارید، وگرنه گوشی برنامه را می‌بندد."],
        ['and-8', "<b>۸. تست</b>\n\nدر MacroDroid روی ماکرو نگه دارید ← <b>Test actions</b>.\n\nبعد «🧪 تست اتصال» را در ربات بزنید، و برای تست کامل یک خرید آزمایشی کارت به کارت کنید."],
    ];
}
