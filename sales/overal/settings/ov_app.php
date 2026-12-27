<?php
/**
 * v57: «برنامه اختصاصی» — the bot's own VPN app for Android and Windows.
 * Only bots whose subscription plan includes it (feature «app») may use it.
 *
 * Every bought config (orders_list row) can get an app account (username + password). The app logs in,
 * reads the config's subscription (settings/subLink.php, so 3x-ui / Marzban / PasarGuard all work and the
 * volume / days come from the server itself), and shows the bot's own name, logo, colours, news, FAQ and ads.
 * Works in the bot and in the owner panel ($connection or $conn).
 */

const APP_DEF = [
    'on' => 0,
    'name' => '', 'short' => '', 'logo' => '', 'slogan' => 'اتصال امن و پرسرعت',
    'logo_raw' => '', 'logo_tidy' => 1,   // v87: the uploaded file, and «بهینه‌سازی خودکار لوگو»
    // v89: a logo per place (icon / inside the app / download page; empty = the main one) and the icon's background
    'logo_icon' => '', 'logo_icon_raw' => '', 'logo_head_raw' => '', 'logo_dl' => '', 'logo_dl_raw' => '', 'logo_bg' => '', 'logo_bg_auto' => '',
    'accent' => '#7C5CFF', 'accent2' => '#12D6C5', 'theme' => 'galaxy', 'effect' => 'aurora', 'bg' => 'particles', 'glow' => 70,
    'buy_url' => '', 'support_url' => '', 'tutorial_url' => '', 'channel_url' => '', 'site_hidden' => 1,
    'lang' => 'fa', 'notice' => '',
    'dev_default' => 2, 'dev_approve' => 0, 'dev_protect' => 1,
    'guest_on' => 0, 'guest_minutes' => 30, 'guest_per_day' => 1, 'guest_ip_day' => 3, 'guest_net_day' => 10, 'guest_emu' => 1,
    'auto_switch' => 1, 'report_off' => 3,
    'icon_shape' => 'squircle', 'icon_fit' => 'fill', 'icon_bg' => '', 'icon_on' => '#20D68C', 'icon_style' => 'ring', 'min_version' => 0, 'latest_version' => 0, 'rel_notes' => '', 'rel_force' => 0, 'rel_at' => 0, 'apk_url' => '', 'exe_url' => '', 'pkg' => '', 'app_name' => '',
    // v58: resellers
    'buy_login' => 1,
    // v60
    'happ_on' => 1, 'hwid_limit' => 0, 'enc' => 0, 'enc_key' => '', 'chat_on' => 1, 'canned' => "سلام، وقت بخیر 🌹\nلطفاً برنامه را یک بار ببندید و دوباره باز کنید.\nمشکل بررسی و برطرف شد ✅",   // v59: app username / password inside the bot's purchase message
    'r_open' => 1, 'r_discount' => 0, 'r_price_gb' => 0, 'r_price_day' => 0, 'r_price_extra' => 0,
    // v65: «ظاهر اپ» — read by the app on every start and every 3 minutes, no new version needed
    'preset' => 'default', 'mode' => 'dark', 'card' => 'glass', 'blur' => 18, 'button' => 'pulse', 'frame' => 'card', 'loader' => 'ring', 'nav' => 'bar',
    // v66: Windows looks (copied from the Android ones until the owner separates them)
    'bk_daily' => 0, 'browser_on' => 1, 'browser_links' => '', 'renew_on' => 1, 'browser_block' => '', 'flags' => 'image', 'browser_block_list' => '', 'browser_allow_list' => '',
    'w_same' => 1, 'w_preset' => '', 'w_accent' => '', 'w_accent2' => '', 'w_theme' => '', 'w_mode' => '', 'w_card' => '', 'w_blur' => '', 'w_button' => '',
    'w_frame' => '', 'w_loader' => '', 'w_bg' => '', 'w_effect' => '', 'w_glow' => '',
];
/** v65: ready looks — [label, accent, accent2, background, old-app theme] ('custom' keeps the owner's colours) */
const APP_PRESETS = [
    'default' => ['پیش‌فرض', '#7C5CFF', '#12D6C5', '#05061A', 'galaxy'],
    'emerald' => ['زمردی', '#10B981', '#5EEAD4', '#03140F', 'ocean'],
    'daynight' => ['شب و روز خودکار', '#6366F1', '#22D3EE', '#070A1F', 'glass'],
    'navygold' => ['سرمه‌ای طلایی', '#F5B942', '#FFE08A', '#070D24', 'galaxy'],
    'galaxy' => ['بنفش کهکشانی', '#A855F7', '#EC4899', '#0B0420', 'galaxy'],
    'sunset' => ['غروب', '#FF6B4A', '#FFB547', '#1A0B16', 'sunset'],
    'gaming' => ['گیمینگ', '#FF2E4D', '#FF8A3D', '#0D0E12', 'neon'],
    // v67 (6th value: the display mode this look comes with)
    'ruby' => ['یاقوتی', '#E11D48', '#FB7185', '#19050B', 'sunset'],
    'ocean' => ['اقیانوسی', '#0EA5E9', '#22D3EE', '#021826', 'ocean'],
    'neonpink' => ['صورتی نئون', '#FF2E9A', '#B517FF', '#12031A', 'neon'],
    'blackgold' => ['مشکی طلایی', '#D4AF37', '#F7E7A1', '#000000', 'neon', 'amoled'],
    'forest' => ['جنگلی', '#22C55E', '#A3E635', '#04130A', 'ocean'],
    'aurora' => ['شفق قطبی', '#2DD4BF', '#A78BFA', '#041019', 'galaxy'],
    'snow' => ['برفی', '#3B82F6', '#38BDF8', '#0A1428', 'light', 'light'],
    'coffee' => ['قهوه‌ای', '#C08552', '#E8C39E', '#160E09', 'sunset'],
    'custom' => ['سفارشی', '', '', '', ''],
];
const APP_MODES = ['dark' => 'همیشه تیره', 'light' => 'همیشه روشن', 'auto' => 'خودکار (روز روشن، شب تیره)',
    'amoled' => 'مشکی خالص (AMOLED)', 'cream' => 'روشن ملایم (کرم)', 'system' => 'هماهنگ با گوشی'];
const APP_CARDS = ['glass' => 'شیشه‌ای iOS', 'solid' => 'توپر', 'line' => 'خطی'];
const APP_BUTTONS = ['pulse' => 'هسته پالسی', 'slider' => 'کشیدن برای اتصال', 'orbit' => 'اوربیت', 'neon' => 'کلید نئون', 'liquid' => 'موج مایع (حجم)', 'tile' => 'کاشی داشبورد',
    'reactor' => 'راکتور', 'shield' => 'سپر', 'radar' => 'رادار', 'equalizer' => 'اکولایزر', 'crystal' => 'کریستال', 'finger' => 'اثر انگشت'];
const APP_FRAMES = ['card' => 'کارت کامل', 'capsule' => 'کپسول جمع‌وجور', 'flag' => 'کاشی پرچم بزرگ',
    'chart' => 'کارت با نمودار پینگ', 'row' => 'ردیف مینیمال', 'neon' => 'کارت نئونی', 'map' => 'کاشی بزرگ با نقشه'];
const APP_LOADERS = ['ring' => 'حلقه', 'dots' => 'نقطه‌ها', 'wave' => 'موج', 'pulse' => 'پالس', 'skeleton' => 'اسکلتون', 'bar' => 'نوار', 'orbit' => 'اوربیت',
    'dna' => 'DNA', 'heart' => 'ضربان قلب', 'hourglass' => 'ساعت شنی', 'planet' => 'سیاره', 'petals' => 'گلبرگ', 'squares' => 'مربع‌های پرشی'];
/** v68: how country flags look next to the servers */
const APP_FLAG_STYLES = ['image' => 'پرچم واقعی', 'emoji' => 'اموجی گوشی', 'code' => 'کد کشور'];
const APP_NAVS = ['bar' => 'نوار پایین شناور', 'rail' => 'منوی کناری بازشونده', 'side' => 'منوی کناری ثابت'];
/** v65: labels the owner puts on the app's own servers */
const APP_TAGS = ['' => 'بدون برچسب', 'game' => '🎮 مخصوص گیم', 'download' => '⬇️ دانلود', 'stream' => '🎬 فیلم و استریم', 'social' => '💬 شبکه اجتماعی', 'fast' => '⚡ پرسرعت', 'new' => '✨ جدید'];
const APP_THEMES = ['galaxy' => 'کهکشانی', 'neon' => 'نئون', 'glass' => 'شیشه مات', 'ocean' => 'اقیانوسی', 'sunset' => 'غروب', 'light' => 'روشن مینیمال'];
const APP_EFFECTS = ['aurora' => 'شفق', 'pulse' => 'تپش', 'flow' => 'جریان', 'nebula' => 'کهکشان', 'wave' => 'موج', 'neon' => 'نئون'];
const APP_BGS = ['galaxy' => 'کهکشان چرخان', 'network' => 'شبکه اتصال', 'globe' => 'کره زمین نورانی', 'warp' => 'سفر نوری', 'neongrid' => 'افق نئونی', 'stars' => 'آسمان پرستاره',
    'particles' => 'ذرات نور', 'aurora' => 'ابرهای نوری', 'grid' => 'شبکه ساده', 'plain' => 'بدون حرکت'];
/** v68: what the owner can block in the in-app browser. Lists live here (not in the app), so they improve without a new build.
 *  d = whole domains (with their subdomains), k = words anywhere in the address, t = country endings (.ir …) */
const APP_BLOCK_CATS = [
    'adult' => ['label' => 'سایت‌های بزرگسال (پورن)', 'icon' => '🔞', 'safe' => 1,
        'd' => ['pornhub.com', 'xvideos.com', 'xnxx.com', 'xhamster.com', 'redtube.com', 'youporn.com', 'tube8.com', 'spankbang.com', 'eporner.com', 'tnaflix.com',
                'onlyfans.com', 'fansly.com', 'chaturbate.com', 'stripchat.com', 'bongacams.com', 'livejasmin.com', 'cam4.com', 'myfreecams.com', 'camsoda.com',
                'brazzers.com', 'realitykings.com', 'bangbros.com', 'naughtyamerica.com', 'youjizz.com', 'motherless.com', 'beeg.com', 'porntrex.com', 'hqporner.com',
                'rule34.xxx', 'e-hentai.org', 'nhentai.net', 'hanime.tv', 'literotica.com', 'adultfriendfinder.com', 'fapello.com', 'thothub.to', 'sxyprn.com',
                'porn.com', 'pornone.com', 'txxx.com', 'hclips.com', 'upornia.com', 'xozilla.com', 'ixxx.com', 'porntube.com', 'sunporno.com', 'drtuber.com'],
        'k' => ['porn', 'xxx', 'hentai', 'xvideo', 'xnxx', 'xhamster', 'nsfw', 'camgirl', 'sexcam', 'escort'], 't' => ['xxx', 'adult', 'porn', 'sex']],
    'gambling' => ['label' => 'شرط‌بندی و کازینو', 'icon' => '🎰',
        'd' => ['bet365.com', '1xbet.com', 'betfair.com', 'stake.com', 'pinnacle.com', 'williamhill.com', 'betway.com', 'unibet.com', 'bwin.com', 'pokerstars.com',
                '888.com', '888casino.com', 'mostbet.com', 'melbet.com', 'betwinner.com', '22bet.com', 'parimatch.com', 'dafabet.com', 'betsson.com', 'leovegas.com',
                'roobet.com', 'bc.game', 'betano.com', 'sportingbet.com', 'betforward.com', 'manotobet.com', 'takbet.com', 'hattrickbet.com', 'enfejar.com', 'jetbet.com',
                'hotbet.com', 'bet90.com', 'royalbet.com', 'winro.com', 'tatalbet.com', 'betkhan.com', 'shirbet.com', 'nitrobet.com', 'mega-pari.com', 'linebet.com'],
        'k' => ['casino', '1xbet', 'bet365', 'mostbet', 'melbet', 'betwinner', 'parimatch', 'megapari', 'betforward', 'takbet', 'manotobet', 'enfejar', 'poker', 'roulette', 'gambl'],
        't' => ['bet', 'casino', 'poker']],
    'ir' => ['label' => 'سایت‌های ایرانی (.ir)', 'icon' => '🇮🇷', 'd' => [], 'k' => [], 't' => ['ir', 'xn--mgba3a4f16a']],
    'cn' => ['label' => 'سایت‌های چینی (.cn)', 'icon' => '🇨🇳', 'd' => ['baidu.com', 'qq.com', 'weibo.com', 'taobao.com', 'tmall.com', 'jd.com', 'sohu.com', 'sina.com.cn', '163.com',
                'bilibili.com', 'douyin.com', 'iqiyi.com', 'youku.com', 'zhihu.com', 'csdn.net', 'aliexpress.com', 'alibaba.com', 'pinduoduo.com', 'xiaohongshu.com', 'kuaishou.com'],
        'k' => [], 't' => ['cn', 'xn--fiqs8s', 'xn--fiqz9s']],
    'ua' => ['label' => 'سایت‌های اوکراینی (.ua)', 'icon' => '🇺🇦', 'd' => ['rozetka.com.ua', 'olx.ua', 'prom.ua', 'ukr.net', 'privatbank.ua', 'pravda.com.ua', 'unian.net', 'tsn.ua', 'rbc.ua', 'censor.net'],
        'k' => [], 't' => ['ua', 'xn--j1amh']],
    'ru' => ['label' => 'سایت‌های روسی (.ru و .рф)', 'icon' => '🇷🇺', 'd' => ['vk.com', 'ok.ru', 'mail.ru', 'yandex.com', 'rutube.ru'], 'k' => [], 't' => ['ru', 'su', 'xn--p1ai']],
];
/** the app gets one ready list: domains, words, endings and whether Google search is forced to SafeSearch */
function app_browser_block($c = null)
{
    $c = $c ?: app_cfg(); $on = array_filter(explode(',', (string)($c['browser_block'] ?? '')));
    $d = []; $k = []; $t = []; $safe = 0;
    foreach ($on as $cat) { if (!isset(APP_BLOCK_CATS[$cat])) continue; $x = APP_BLOCK_CATS[$cat];
        $d = array_merge($d, $x['d']); $k = array_merge($k, $x['k']); $t = array_merge($t, $x['t']); $safe |= (int)($x['safe'] ?? 0); }
    $clean = function ($l) { $l = strtolower(trim($l)); $l = preg_replace('#^[a-z]+://#', '', $l); $l = preg_replace('#[/?].*$#', '', $l); return ltrim(preg_replace('/^www\./', '', $l), '.*'); };
    foreach (preg_split('/[\r\n,]+/', (string)($c['browser_block_list'] ?? '')) as $l) {
        $l = $clean($l); if ($l === '') continue;
        if (!str_contains($l, '.')) $k[] = $l;   // a single word blocks every address containing it
        else $d[] = $l;
    }
    $allow = [];
    foreach (preg_split('/[\r\n,]+/', (string)($c['browser_allow_list'] ?? '')) as $l) { $l = $clean($l); if ($l !== '' && str_contains($l, '.')) $allow[] = $l; }
    $u = fn($a) => array_values(array_unique(array_filter($a, fn($x) => preg_match('/^[a-z0-9.\-]{2,80}$/', $x))));
    return ['domains' => $u($d), 'keywords' => $u($k), 'tlds' => $u($t), 'allow' => $u($allow), 'safe' => $safe];
}

/** v66: visual keys that Windows may set on its own (w_ + key) when «w_same» is off */
/** v81: app icon options (panel → ظاهر اپ → هویت برند) */
const APP_ICON_SHAPES = ['squircle' => 'گرد نرم', 'circle' => 'دایره', 'rounded' => 'مربع گرد', 'square' => 'مربع'];
const APP_ICON_STYLES = ['ring' => 'قاب رنگی دور آیکون', 'tint' => 'رنگ کل زمینه', 'dot' => 'نقطه گوشه'];

const APP_LOOK = ['preset', 'accent', 'accent2', 'theme', 'mode', 'card', 'blur', 'button', 'frame', 'loader', 'bg', 'effect', 'glow'];
/** the looks one platform gets: Windows uses its own w_ values unless the owner keeps both the same */
function app_look($c, $os)
{
    if ($os !== 'windows' || (int)($c['w_same'] ?? 1)) return $c;
    foreach (APP_LOOK as $k) if (isset($c['w_' . $k]) && $c['w_' . $k] !== '') $c[$k] = $c['w_' . $k];
    return $c;
}

function app_db() { return $GLOBALS['connection'] ?? $GLOBALS['conn']; }
function app_q($sql, $types = '', ...$args)
{
    $st = app_db()->prepare($sql);
    if (!$st) throw new RuntimeException('DB: ' . app_db()->error);
    if ($types !== '') $st->bind_param($types, ...$args);
    if (!$st->execute()) throw new RuntimeException('DB: ' . $st->error);
    $r = $st->get_result();
    $out = $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
    $GLOBALS['app_insert_id'] = $st->insert_id; $GLOBALS['app_affected'] = $st->affected_rows;
    $st->close();
    return $out;
}
function app_q1($sql, $types = '', ...$a) { $r = app_q($sql, $types, ...$a); return $r[0] ?? null; }
function app_setting($k, $def = '') { $r = app_q1("SELECT value FROM setting WHERE type=?", 's', $k); return $r ? (string)$r['value'] : $def; }
function app_setting_put($k, $v)
{
    if (app_q1("SELECT 1 x FROM setting WHERE type=?", 's', $k)) app_q("UPDATE setting SET value=? WHERE type=?", 'ss', (string)$v, $k);
    else app_q("INSERT INTO setting (type, value) VALUES (?, ?)", 'ss', $k, (string)$v);
}

function app_schema()
{
    static $done = false; if ($done) return; $done = true;
    if (app_setting('APP_SCHEMA', '') === '8') return;
    $db = app_db(); $cs = ' DEFAULT CHARSET=utf8mb4';
    $db->query("CREATE TABLE IF NOT EXISTS `app_accounts` (`id` int NOT NULL AUTO_INCREMENT, `order_id` int NOT NULL DEFAULT 0, `userid` varchar(32) NOT NULL DEFAULT '',
        `username` varchar(64) NOT NULL, `pass` varchar(64) NOT NULL, `max_dev` int NOT NULL DEFAULT 0, `status` tinyint NOT NULL DEFAULT 1, `note` varchar(190) NOT NULL DEFAULT '',
        `created` int NOT NULL DEFAULT 0, `last_login` int NOT NULL DEFAULT 0, PRIMARY KEY (`id`), UNIQUE KEY `un` (`username`), KEY `o` (`order_id`))$cs");
    $db->query("CREATE TABLE IF NOT EXISTS `app_devices` (`id` int NOT NULL AUTO_INCREMENT, `account_id` int NOT NULL DEFAULT 0, `device_id` varchar(80) NOT NULL,
        `name` varchar(100) NOT NULL DEFAULT '', `model` varchar(100) NOT NULL DEFAULT '', `platform` varchar(20) NOT NULL DEFAULT '', `app_ver` varchar(20) NOT NULL DEFAULT '',
        `token` varchar(64) NOT NULL, `is_main` tinyint NOT NULL DEFAULT 0, `status` varchar(10) NOT NULL DEFAULT 'ok', `guest` tinyint NOT NULL DEFAULT 0,
        `ip` varchar(45) NOT NULL DEFAULT '', `created` int NOT NULL DEFAULT 0, `last_seen` int NOT NULL DEFAULT 0, `used` bigint NOT NULL DEFAULT 0, `server` varchar(120) NOT NULL DEFAULT '',
        `guest_until` int NOT NULL DEFAULT 0, PRIMARY KEY (`id`), UNIQUE KEY `tk` (`token`), KEY `a` (`account_id`), KEY `d` (`device_id`), KEY `ls` (`last_seen`))$cs");
    $db->query("CREATE TABLE IF NOT EXISTS `app_codes` (`code` varchar(16) NOT NULL, `account_id` int NOT NULL, `created` int NOT NULL, `expires` int NOT NULL,
        `used_by` int NOT NULL DEFAULT 0, PRIMARY KEY (`code`))$cs");
    $db->query("CREATE TABLE IF NOT EXISTS `app_news` (`id` int NOT NULL AUTO_INCREMENT, `title` varchar(190) NOT NULL, `body` text, `important` tinyint NOT NULL DEFAULT 0,
        `active` tinyint NOT NULL DEFAULT 1, `created` int NOT NULL DEFAULT 0, PRIMARY KEY (`id`))$cs");
    $db->query("CREATE TABLE IF NOT EXISTS `app_faq` (`id` int NOT NULL AUTO_INCREMENT, `q` varchar(255) NOT NULL, `a` text, `sort` int NOT NULL DEFAULT 0,
        `active` tinyint NOT NULL DEFAULT 1, PRIMARY KEY (`id`))$cs");
    $db->query("CREATE TABLE IF NOT EXISTS `app_ads` (`id` int NOT NULL AUTO_INCREMENT, `title` varchar(190) NOT NULL DEFAULT '', `text` varchar(255) NOT NULL DEFAULT '',
        `image` varchar(255) NOT NULL DEFAULT '', `link` varchar(255) NOT NULL DEFAULT '', `place` varchar(12) NOT NULL DEFAULT 'home', `active` tinyint NOT NULL DEFAULT 1,
        `starts` int NOT NULL DEFAULT 0, `ends` int NOT NULL DEFAULT 0, `views` int NOT NULL DEFAULT 0, `clicks` int NOT NULL DEFAULT 0, PRIMARY KEY (`id`))$cs");
    $db->query("CREATE TABLE IF NOT EXISTS `app_servers` (`id` int NOT NULL AUTO_INCREMENT, `kind` varchar(6) NOT NULL DEFAULT 'paid', `name` varchar(120) NOT NULL,
        `country` varchar(4) NOT NULL DEFAULT '', `link` text, `mult` decimal(4,2) NOT NULL DEFAULT 1.00, `active` tinyint NOT NULL DEFAULT 1, `sort` int NOT NULL DEFAULT 0,
        `fails` int NOT NULL DEFAULT 0, PRIMARY KEY (`id`))$cs");
    $db->query("CREATE TABLE IF NOT EXISTS `app_reports` (`id` int NOT NULL AUTO_INCREMENT, `device` int NOT NULL DEFAULT 0, `server` varchar(160) NOT NULL DEFAULT '',
        `kind` varchar(12) NOT NULL, `value` bigint NOT NULL DEFAULT 0, `msg` varchar(255) NOT NULL DEFAULT '', `created` int NOT NULL, PRIMARY KEY (`id`), KEY `k` (`kind`, `created`))$cs");
    $db->query("CREATE TABLE IF NOT EXISTS `app_online` (`hour` int NOT NULL, `device` int NOT NULL, PRIMARY KEY (`hour`, `device`))$cs");
    $db->query("CREATE TABLE IF NOT EXISTS `app_guest_log` (`day` int NOT NULL, `kind` varchar(8) NOT NULL, `k` varchar(80) NOT NULL, `n` int NOT NULL DEFAULT 0,
        PRIMARY KEY (`day`, `kind`, `k`))$cs");
    // v58: resellers of the app
    $db->query("CREATE TABLE IF NOT EXISTS `app_resellers` (`id` int NOT NULL AUTO_INCREMENT, `username` varchar(64) NOT NULL, `pass` varchar(255) NOT NULL,
        `name` varchar(100) NOT NULL DEFAULT '', `tag` varchar(40) NOT NULL DEFAULT '', `tg_id` varchar(32) NOT NULL DEFAULT '', `active` tinyint NOT NULL DEFAULT 1,
        `expires` int NOT NULL DEFAULT 0, `level` varchar(8) NOT NULL DEFAULT 'full', `mode` varchar(8) NOT NULL DEFAULT 'both',
        `max_users` int NOT NULL DEFAULT 0, `max_servers` int NOT NULL DEFAULT 0, `max_gb` int NOT NULL DEFAULT 0, `max_days` int NOT NULL DEFAULT 0, `max_dev` int NOT NULL DEFAULT 0,
        `wallet` bigint NOT NULL DEFAULT 0, `credit` bigint NOT NULL DEFAULT 0, `discount` int NOT NULL DEFAULT -1, `price_gb` int NOT NULL DEFAULT -1, `price_day` int NOT NULL DEFAULT -1,
        `price_extra` int NOT NULL DEFAULT -1, `settle_days` int NOT NULL DEFAULT 0, `debt_since` int NOT NULL DEFAULT 0, `reminded` int NOT NULL DEFAULT 0,
        `plans` text, `brand` text, `code` int NOT NULL DEFAULT 0, `created` int NOT NULL DEFAULT 0, `last_login` int NOT NULL DEFAULT 0, `note_seen` int NOT NULL DEFAULT 0,
        PRIMARY KEY (`id`), UNIQUE KEY `un` (`username`))$cs");
    $db->query("CREATE TABLE IF NOT EXISTS `app_rplans` (`id` int NOT NULL AUTO_INCREMENT, `reseller_id` int NOT NULL DEFAULT 0, `title` varchar(100) NOT NULL DEFAULT '',
        `price` bigint NOT NULL DEFAULT 0, `gb` int NOT NULL DEFAULT 0, `days` int NOT NULL DEFAULT 30, `devices` int NOT NULL DEFAULT 1, `sort` int NOT NULL DEFAULT 0,
        `active` tinyint NOT NULL DEFAULT 1, PRIMARY KEY (`id`))$cs");
    $db->query("CREATE TABLE IF NOT EXISTS `app_rnotes` (`id` int NOT NULL AUTO_INCREMENT, `reseller_id` int NOT NULL DEFAULT 0, `kind` varchar(8) NOT NULL DEFAULT 'info',
        `title` varchar(190) NOT NULL DEFAULT '', `body` text, `created` int NOT NULL, PRIMARY KEY (`id`))$cs");
    $db->query("CREATE TABLE IF NOT EXISTS `app_rlog` (`id` int NOT NULL AUTO_INCREMENT, `reseller_id` int NOT NULL, `amount` bigint NOT NULL, `balance` bigint NOT NULL DEFAULT 0,
        `reason` varchar(190) NOT NULL DEFAULT '', `created` int NOT NULL, PRIMARY KEY (`id`), KEY `r` (`reseller_id`))$cs");
    foreach ([['app_accounts', 'reseller_id', "int NOT NULL DEFAULT 0"], ['app_accounts', 'paid', "bigint NOT NULL DEFAULT 0"], ['app_accounts', 'gb', "int NOT NULL DEFAULT 0"],
              ['app_servers', 'reseller_id', "int NOT NULL DEFAULT 0"], ['app_servers', 'tag', "varchar(12) NOT NULL DEFAULT ''"]] as [$t, $c, $def]) {
        $r = $db->query("SHOW COLUMNS FROM `$t` LIKE '$c'");
        if ($r && !$r->num_rows) $db->query("ALTER TABLE `$t` ADD COLUMN `$c` $def");
    }
    // v60: in-app support chat, devices seen by subscription apps (Happ…)
    $db->query("CREATE TABLE IF NOT EXISTS `app_chat` (`id` int NOT NULL AUTO_INCREMENT, `account_id` int NOT NULL, `admin` tinyint NOT NULL DEFAULT 0, `text` text,
        `created` int NOT NULL, `seen` tinyint NOT NULL DEFAULT 0, PRIMARY KEY (`id`), KEY `a` (`account_id`, `id`))$cs");
    $db->query("CREATE TABLE IF NOT EXISTS `app_hwid` (`order_id` int NOT NULL, `hwid` varchar(64) NOT NULL, `model` varchar(100) NOT NULL DEFAULT '', `os` varchar(40) NOT NULL DEFAULT '',
        `first` int NOT NULL DEFAULT 0, `last` int NOT NULL DEFAULT 0, PRIMARY KEY (`order_id`, `hwid`))$cs");
    // v66: live presence, users without an account (own configs), full-screen ads after connecting, renewals paid in the app
    foreach ([['app_devices', 'connected', "tinyint NOT NULL DEFAULT 0"], ['app_devices', 'server', "varchar(80) NOT NULL DEFAULT ''"]] as [$t, $c, $def]) {
        $r = $db->query("SHOW COLUMNS FROM `$t` LIKE '$c'");
        if ($r && !$r->num_rows) $db->query("ALTER TABLE `$t` ADD COLUMN `$c` $def");
    }
    $db->query("CREATE TABLE IF NOT EXISTS `app_anon` (`did` varchar(64) NOT NULL, `platform` varchar(12) NOT NULL DEFAULT '', `model` varchar(100) NOT NULL DEFAULT '',
        `ver` varchar(16) NOT NULL DEFAULT '', `connected` tinyint NOT NULL DEFAULT 0, `server` varchar(80) NOT NULL DEFAULT '', `first` int NOT NULL DEFAULT 0, `last_seen` int NOT NULL DEFAULT 0,
        PRIMARY KEY (`did`), KEY `ls` (`last_seen`))$cs");
    $db->query("CREATE TABLE IF NOT EXISTS `app_iads` (`id` int NOT NULL AUTO_INCREMENT, `title` varchar(100) NOT NULL DEFAULT '', `kind` varchar(8) NOT NULL DEFAULT 'image',
        `file` varchar(120) NOT NULL DEFAULT '', `url` varchar(255) NOT NULL DEFAULT '', `btn` varchar(40) NOT NULL DEFAULT '', `duration` int NOT NULL DEFAULT 10, `skip_after` int NOT NULL DEFAULT 5,
        `starts` int NOT NULL DEFAULT 0, `ends` int NOT NULL DEFAULT 0, `days` int NOT NULL DEFAULT 127, `h_from` int NOT NULL DEFAULT 0, `h_to` int NOT NULL DEFAULT 24,
        `freq` varchar(8) NOT NULL DEFAULT 'each', `freq_h` int NOT NULL DEFAULT 6, `target` varchar(10) NOT NULL DEFAULT 'all', `reseller_id` int NOT NULL DEFAULT 0, `os` varchar(10) NOT NULL DEFAULT 'all',
        `prio` int NOT NULL DEFAULT 0, `active` tinyint NOT NULL DEFAULT 1, `shows` int NOT NULL DEFAULT 0, `skips` int NOT NULL DEFAULT 0, `clicks` int NOT NULL DEFAULT 0, `created` int NOT NULL DEFAULT 0,
        PRIMARY KEY (`id`))$cs");
    $db->query("CREATE TABLE IF NOT EXISTS `app_renew` (`id` int NOT NULL AUTO_INCREMENT, `account_id` int NOT NULL, `order_id` int NOT NULL, `plan_id` int NOT NULL DEFAULT 0,
        `amount` bigint NOT NULL DEFAULT 0, `status` varchar(10) NOT NULL DEFAULT 'new', `ref` varchar(64) NOT NULL DEFAULT '', `created` int NOT NULL DEFAULT 0, `done` int NOT NULL DEFAULT 0,
        PRIMARY KEY (`id`), KEY `a` (`account_id`))$cs");
    // v67: what each device is (Android / Windows version), since when it is connected, and roughly where (by IP)
    foreach ([['app_devices', 'osver', "varchar(40) NOT NULL DEFAULT ''"], ['app_devices', 'since', "int NOT NULL DEFAULT 0"], ['app_devices', 'cc', "varchar(4) NOT NULL DEFAULT ''"],
              ['app_devices', 'city', "varchar(48) NOT NULL DEFAULT ''"], ['app_anon', 'osver', "varchar(40) NOT NULL DEFAULT ''"], ['app_anon', 'since', "int NOT NULL DEFAULT 0"],
              ['app_anon', 'cc', "varchar(4) NOT NULL DEFAULT ''"], ['app_anon', 'city', "varchar(48) NOT NULL DEFAULT ''"], ['app_anon', 'ip', "varchar(45) NOT NULL DEFAULT ''"],
              ['app_anon', 'name', "varchar(100) NOT NULL DEFAULT ''"]] as [$t, $c, $def]) {
        $r = $db->query("SHOW COLUMNS FROM `$t` LIKE '$c'");
        if ($r && !$r->num_rows) $db->query("ALTER TABLE `$t` ADD COLUMN `$c` $def");
    }
    $db->query("CREATE TABLE IF NOT EXISTS `app_geo` (`ip` varchar(45) NOT NULL, `cc` varchar(4) NOT NULL DEFAULT '', `city` varchar(48) NOT NULL DEFAULT '', `at` int NOT NULL DEFAULT 0,
        PRIMARY KEY (`ip`), KEY `at` (`at`))$cs");
    app_setting_put('APP_SCHEMA', '8');
}

function app_cfg() { $c = &$GLOBALS['__appCfg']; if ($c === null) $c = array_merge(APP_DEF, json_decode(app_setting('APP_CFG', '{}'), true) ?: []); return $c; }
function app_cfg_put(array $n)
{
    $new = array_intersect_key(array_merge(app_cfg(), $n), APP_DEF);
    app_setting_put('APP_CFG', json_encode($new, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    $GLOBALS['__appCfg'] = array_merge(APP_DEF, $new);
}
/** the plan allows the app (super admin → پلن‌ها) */
function app_allowed() { return function_exists('tenant_feature') && tenant_feature('app') === 1; }
/** allowed and switched on by the owner */
function app_enabled() { return app_allowed() && (int)app_cfg()['on'] === 1; }

function app_brand_name()
{
    $c = app_cfg();
    if ($c['name'] !== '') return $c['name'];
    $t = $GLOBALS['__overalTenant'] ?? [];
    return function_exists('tenant_display_name') && $t ? ltrim(tenant_display_name($t), '@') : 'VPN';
}
function app_bot_url() { return $GLOBALS['botUrl'] ?? (defined('OVERAL_TENANT_ID') ? tenant_bot_url(OVERAL_TENANT_ID) : ''); }
function app_api_url() { return app_bot_url() . 'settings/app_api.php'; }
/** v67: direct installer links for the in-app updater (only files it can run itself; anything else opens the download page) */
function app_update_files()
{
    $dir = app_files_dir(); $b = app_bot_url() . 'settings/app_dl.php?f=';
    $o = [];
    if (is_file("$dir/android.apk")) $o['android'] = ['url' => $b . 'android', 'size' => (int)filesize("$dir/android.apk")];
    if (is_file("$dir/windows.exe")) $o['windows'] = ['url' => $b . 'windows', 'size' => (int)filesize("$dir/windows.exe")];
    return $o ?: new stdClass();
}
function app_dl_url() { $d = app_domain(); return $d['state'] === 'ok' ? 'https://' . $d['domain'] . '/' : app_bot_url() . 'settings/app_dl.php'; }

/* ---------------------------------------------------------------- v66: the owner's own (sub)domain for the download page
 * The panel writes {data_dir}/domains/t{id}.json; a root job on the server (installed by install-overal.sh, every minute)
 * checks the DNS, adds the web-server site, gets the certificate and writes t{id}.state back. */
function app_domain_dir() { $d = rtrim((string)overal_conf('data_dir'), '/') . '/domains'; if (!is_dir($d)) @mkdir($d, 0770, true); return $d; }
function app_domain()
{
    static $c = null; if ($c !== null) return $c;
    $f = app_domain_dir() . '/t' . (int)OVERAL_TENANT_ID;
    $want = is_file("$f.json") ? (json_decode((string)@file_get_contents("$f.json"), true) ?: []) : [];
    $st = is_file("$f.state") ? (json_decode((string)@file_get_contents("$f.state"), true) ?: []) : [];
    $dom = (string)($want['domain'] ?? '');
    $state = $dom === '' ? '' : ((($st['domain'] ?? '') === $dom) ? (string)($st['state'] ?? 'wait') : 'wait');
    return $c = ['domain' => $dom, 'state' => $state, 'msg' => (string)($st['msg'] ?? ''), 'at' => (int)($st['at'] ?? 0)];
}
function app_domain_set($domain)
{
    $f = app_domain_dir() . '/t' . (int)OVERAL_TENANT_ID;
    if ($domain === '') { @file_put_contents("$f.json", json_encode(['tid' => (int)OVERAL_TENANT_ID, 'domain' => '', 'at' => time()])); return; }
    @file_put_contents("$f.json", json_encode(['tid' => (int)OVERAL_TENANT_ID, 'domain' => $domain, 'at' => time()]));
    @unlink("$f.state");
}
/** host and public IP of this server, for the DNS instructions */
function app_server_host() { return (string)parse_url(app_bot_url(), PHP_URL_HOST); }
/** v89: head = inside the app (and the default everywhere), icon = the app icon, dl = the download page's own logo */
function app_logo_file($slot = 'head')
{
    $c = app_cfg();
    if ($slot === 'icon' && $c['logo_icon'] !== '') return $c['logo_icon'];
    if ($slot === 'dl') return $c['logo_dl'];
    return $c['logo'];
}
function app_logo_url($slot = 'head')
{
    $f = app_logo_file($slot);
    return $f !== '' ? app_bot_url() . 'settings/app_dl.php?logo=' . substr(md5($f), 0, 8) . ($slot !== 'head' ? '&p=' . $slot : '') : '';
}
/** the colour behind the mark in the icon and the logo tiles: the owner's, else the one that suits the mark */
function app_logo_bg() { $c = app_cfg(); return $c['logo_bg'] ?: ($c['logo_bg_auto'] ?: '#FFFFFF'); }

/**
 * v89: makes the logo of each place from what the owner uploaded. $own = per-place uploads (may be empty), $main = the main logo.
 * Returns the cfg values to store.
 */
function app_logos_build($main, array $own, $tidy)
{
    $cur = app_cfg(); $dir = app_files_dir();
    $spec = ['icon' => [true, 0.86], 'head' => [true, 0.86], 'dl' => [false, 0.94]];
    $out = []; $auto = $cur['logo_bg_auto'];
    foreach ($spec as $sl => [$strip, $fill]) {
        $raw = ($own[$sl] ?? '') ?: ($sl === 'dl' ? '' : $main);
        if ($raw === '' || !is_file("$dir/$raw")) { $out[$sl] = ''; continue; }
        if (!$tidy) { $out[$sl] = $raw; continue; }
        $t = 'lg' . $sl . '_' . substr(md5($raw . '|' . $sl . '|2'), 0, 12) . '.png';
        if (!is_file("$dir/$t") || ($sl === 'icon' && $auto === '')) {
            $r = app_logo_tidy("$dir/$raw", "$dir/$t", $strip, $fill);
            if (!$r) { $out[$sl] = $raw; continue; }
            if ($sl === 'icon') $auto = $r['bg'];
        }
        $out[$sl] = $t;
    }
    $keep = array_filter([$out['head'], $out['icon'], $out['dl'], $main, $own['icon'] ?? '', $own['head'] ?? '', $own['dl'] ?? '']);
    foreach ([$cur['logo'], $cur['logo_icon'], $cur['logo_dl']] as $f) if ($f !== '' && !in_array($f, $keep, true)) @unlink("$dir/" . basename($f));
    return ['logo' => $out['head'], 'logo_icon' => $out['icon'], 'logo_dl' => $out['dl'], 'logo_bg_auto' => $auto ?: '#FFFFFF'];
}
/**
 * v87/v89: a logo made ready for the app, like the icons of well-known apps.
 *  - a plain background (white, black, any one colour) becomes transparent, with soft edges
 *  - $strip: words under or beside the mark (the brand name, a web address) are left out: only the mark stays
 *  - the empty margins are cut and the mark is centred on a square canvas ($fill of the side)
 * A picture with a busy background is only cut to a centred square. Writes a PNG.
 * Returns ['bg' => a background colour that suits the mark (white for a dark mark, deep for a light one), 'clear' => bool]
 * or false when the file is no image.
 */
function app_logo_tidy($src, $dst, $strip = false, $fill = 0.84, $size = 1024)
{
    if (!function_exists('imagecreatefromstring')) return false;
    $im = @imagecreatefromstring((string)@file_get_contents($src));
    if (!$im) return false;
    $w = imagesx($im); $h = imagesy($im);
    $k = min(1, 768 / max($w, $h));
    $W = max(1, (int)round($w * $k)); $H = max(1, (int)round($h * $k));
    $a = imagecreatetruecolor($W, $H);
    imagealphablending($a, false); imagesavealpha($a, true);
    imagefill($a, 0, 0, imagecolorallocatealpha($a, 0, 0, 0, 127));
    imagecopyresampled($a, $im, 0, 0, 0, 0, $W, $H, $w, $h);
    imagedestroy($im);

    // the edge decides: mostly transparent already, one plain colour, or a busy picture
    $edge = [];
    $sx = max(1, intdiv($W, 48)); $sy = max(1, intdiv($H, 48));
    for ($x = 0; $x < $W; $x += $sx) { $edge[] = [$x, 0]; $edge[] = [$x, $H - 1]; }
    for ($y = 0; $y < $H; $y += $sy) { $edge[] = [0, $y]; $edge[] = [$W - 1, $y]; }
    $clear = 0; $buckets = [];
    foreach ($edge as [$x, $y]) {
        $c = imagecolorat($a, $x, $y);
        if ((($c >> 24) & 127) > 100) { $clear++; continue; }
        $buckets[(($c >> 20) & 15) . '.' . (($c >> 12) & 15) . '.' . (($c >> 4) & 15)][] = $c;
    }
    $mode = 'pic';
    if ($clear >= count($edge) * 0.6) $mode = 'clear';
    elseif ($buckets) {
        uasort($buckets, function ($p, $q) { return count($q) - count($p); });
        $top = reset($buckets);
        if (count($top) >= count($edge) * 0.6) {
            $mode = 'solid';
            $r = $g = $b = 0;
            foreach ($top as $c) { $r += ($c >> 16) & 255; $g += ($c >> 8) & 255; $b += $c & 255; }
            $n = count($top); $br = $r / $n; $bg = $g / $n; $bb = $b / $n;
        }
    }

    if ($mode === 'solid') {
        // flood from the edges through everything close to the background colour
        $T = 52; $T2 = $T * $T; $in = $T * 0.55;
        $seen = str_repeat("\0", $W * $H);
        $q = [];
        $push = function ($o) use (&$q, &$seen) { if ($seen[$o] === "\0") { $seen[$o] = "\1"; $q[] = $o; } };
        for ($x = 0; $x < $W; $x++) { $push($x); $push(($H - 1) * $W + $x); }
        for ($y = 0; $y < $H; $y++) { $push($y * $W); $push($y * $W + $W - 1); }
        for ($i = 0; $i < count($q); $i++) {
            $o = $q[$i]; $x = $o % $W; $y = intdiv($o, $W);
            $c = imagecolorat($a, $x, $y);
            $dr = (($c >> 16) & 255) - $br; $dg = (($c >> 8) & 255) - $bg; $db = ($c & 255) - $bb;
            $d2 = $dr * $dr + $dg * $dg + $db * $db;
            if ($d2 > $T2) continue;
            $d = sqrt($d2);
            $al = $d <= $in ? 127 : (int)round(127 * (1 - ($d - $in) / ($T - $in)));
            $old = ($c >> 24) & 127;
            imagesetpixel($a, $x, $y, ($c & 0xFFFFFF) | (max($al, $old) << 24));
            if ($x > 0) $push($o - 1);
            if ($x < $W - 1) $push($o + 1);
            if ($y > 0) $push($o - $W);
            if ($y < $H - 1) $push($o + $W);
        }
        unset($q, $seen);
    }

    $out = imagecreatetruecolor($size, $size);
    imagealphablending($out, false); imagesavealpha($out, true);
    imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
    $sug = '#FFFFFF';
    if ($mode === 'pic') {
        // a picture: centred square, edge to edge
        $m = min($W, $H);
        imagecopyresampled($out, $a, 0, 0, (int)(($W - $m) / 2), (int)(($H - $m) / 2), $size, $size, $m, $m);
    } else {
        // what is visible: per row and per column, and the brightness of the mark
        $rows = array_fill(0, $H, 0); $cols = array_fill(0, $W, 0);
        $lum = 0; $cnt = 0;
        for ($y = 0; $y < $H; $y++) for ($x = 0; $x < $W; $x++) {
            $c = imagecolorat($a, $x, $y);
            if ((($c >> 24) & 127) < 110) {
                $rows[$y]++; $cols[$x]++;
                $lum += 0.2126 * (($c >> 16) & 255) + 0.7152 * (($c >> 8) & 255) + 0.0722 * ($c & 255); $cnt++;
            }
        }
        if (!$cnt) { imagedestroy($a); imagedestroy($out); return false; }
        $box = app_logo_box($rows, $cols);
        if ($strip) $box = app_logo_mark($a, $box);
        [$x0, $y0, $x1, $y1] = $box;
        $lum = $lum / $cnt / 255;
        $sug = $lum < 0.62 ? '#FFFFFF' : '#14162B';
        $cw = $x1 - $x0 + 1; $ch = $y1 - $y0 + 1;
        $s = $size * $fill / max($cw, $ch);
        $tw = (int)round($cw * $s); $th = (int)round($ch * $s);
        imagecopyresampled($out, $a, (int)(($size - $tw) / 2), (int)(($size - $th) / 2), $x0, $y0, $tw, $th, $cw, $ch);
    }
    imagedestroy($a);
    $ok = imagepng($out, $dst, 6);
    imagedestroy($out);
    return $ok ? ['bg' => $sug, 'clear' => $mode !== 'pic'] : false;
}

/** the smallest box around everything visible: [x0, y0, x1, y1] */
function app_logo_box(array $rows, array $cols)
{
    $y0 = 0; while ($y0 < count($rows) - 1 && !$rows[$y0]) $y0++;
    $y1 = count($rows) - 1; while ($y1 > $y0 && !$rows[$y1]) $y1--;
    $x0 = 0; while ($x0 < count($cols) - 1 && !$cols[$x0]) $x0++;
    $x1 = count($cols) - 1; while ($x1 > $x0 && !$cols[$x1]) $x1--;
    return [$x0, $y0, $x1, $y1];
}

/**
 * The mark without the words: the logo is split at empty bands (rows, then columns); a band that is short and wide
 * (a line of text under the mark) or a run of narrow pieces beside it (letters) is left out. Nothing found → the box as it was.
 */
function app_logo_mark($img, array $box)
{
    [$x0, $y0, $x1, $y1] = $box;
    $segs = function (array $prof, $from, $to, $gapMin) {
        $out = []; $start = null; $gap = 0;
        for ($i = $from; $i <= $to; $i++) {
            if ($prof[$i] > 0) { if ($start === null) $start = $i; $last = $i; $gap = 0; }
            elseif ($start !== null) { $gap++; if ($gap >= $gapMin) { $out[] = [$start, $last]; $start = null; } }
        }
        if ($start !== null) $out[] = [$start, $last];
        return $out;
    };
    $profile = function ($bx0, $by0, $bx1, $by1, $axis) use ($img) {
        $p = [];
        if ($axis === 'y') { for ($y = $by0; $y <= $by1; $y++) { $n = 0; for ($x = $bx0; $x <= $bx1; $x++) if (((imagecolorat($img, $x, $y) >> 24) & 127) < 110) $n++; $p[$y] = $n; } }
        else { for ($x = $bx0; $x <= $bx1; $x++) { $n = 0; for ($y = $by0; $y <= $by1; $y++) if (((imagecolorat($img, $x, $y) >> 24) & 127) < 110) $n++; $p[$x] = $n; } }
        return $p;
    };
    $H = $y1 - $y0 + 1; $W = $x1 - $x0 + 1;
    // 1) rows: the mark is the tallest band; lines of text under or over it go
    $rows = $profile($x0, $y0, $x1, $y1, 'y');
    $bands = $segs($rows, $y0, $y1, max(2, (int)($H * 0.02)));
    if (count($bands) >= 2) {
        usort($bands, function ($p, $q) { return ($q[1] - $q[0]) - ($p[1] - $p[0]); });
        $main = $bands[0];
        if (($main[1] - $main[0] + 1) >= $H * 0.4) { $y0 = $main[0]; $y1 = $main[1]; }
    }
    // tighten the columns to the kept rows
    $cols = $profile($x0, $y0, $x1, $y1, 'x');
    $cs = $segs($cols, $x0, $x1, 1);
    if ($cs) { $x0 = $cs[0][0]; $x1 = end($cs)[1]; }
    // 2) columns: a word beside the mark: an end piece about as wide as it is tall, next to pieces that are clearly
    //    shorter than it (letters are lower than the mark)
    $W = $x1 - $x0 + 1; $H = $y1 - $y0 + 1;
    $pieces = $segs($cols, $x0, $x1, max(2, (int)($W * 0.025)));
    if (count($pieces) >= 2) {
        foreach ([reset($pieces), end($pieces)] as $pc) {
            $pw = $pc[1] - $pc[0] + 1;
            if ($pw < $H * 0.5 || $pw > $H * 1.7) continue;
            $ox0 = $pc === reset($pieces) ? $pc[1] + 1 : $x0;
            $ox1 = $pc === reset($pieces) ? $x1 : $pc[0] - 1;
            if ($ox1 <= $ox0) continue;
            $orow = $profile($ox0, $y0, $ox1, $y1, 'y');
            $os = $segs($orow, $y0, $y1, 1);
            if (!$os) continue;
            $oh = end($os)[1] - $os[0][0] + 1;
            if ($oh <= $H * 0.8) {
                $x0 = $pc[0]; $x1 = $pc[1];
                $rows = $profile($x0, $y0, $x1, $y1, 'y');
                $rs = $segs($rows, $y0, $y1, 1);
                if ($rs) { $y0 = $rs[0][0]; $y1 = end($rs)[1]; }
                break;
            }
        }
    }
    return [$x0, $y0, $x1, $y1];
}

function app_files_dir() { $d = OVERAL_DATA . '/app'; if (!is_dir($d)) @mkdir($d, 0775, true); return $d; }

function app_rand($n, $abc = 'abcdefghjkmnpqrstuvwxyz23456789') { $s = ''; for ($i = 0; $i < $n; $i++) $s .= $abc[random_int(0, strlen($abc) - 1)]; return $s; }

/** App account of a bought config (made on first use). */
function app_account_for_order($orderId, $make = true)
{
    app_schema();
    $a = app_q1("SELECT * FROM app_accounts WHERE order_id=? ORDER BY id LIMIT 1", 'i', (int)$orderId);
    if ($a || !$make) return $a;
    $o = app_q1("SELECT id, userid, remark FROM orders_list WHERE id=?", 'i', (int)$orderId);
    if (!$o) return null;
    if ($p = app_q1("SELECT id FROM app_accounts WHERE order_id=0 AND note=?", 's', 'pending:' . $o['remark'])) {   // made for the purchase message
        app_q("UPDATE app_accounts SET order_id=?, userid=?, note='' WHERE id=?", 'isi', (int)$o['id'], (string)$o['userid'], (int)$p['id']);
        return app_q1("SELECT * FROM app_accounts WHERE id=?", 'i', (int)$p['id']);
    }
    $u = app_new_username($o['remark'], 'u' . (int)$o['id']);
    app_q("INSERT INTO app_accounts (order_id, userid, username, pass, max_dev, created) VALUES (?,?,?,?,0,?)", 'isssi', (int)$o['id'], (string)$o['userid'], $u, app_rand(8), time());
    return app_q1("SELECT * FROM app_accounts WHERE id=?", 'i', (int)$GLOBALS['app_insert_id']);
}
function app_max_dev($acc) { return (int)$acc['max_dev'] > 0 ? (int)$acc['max_dev'] : max(1, (int)app_cfg()['dev_default']); }

function app_new_username($remark, $fallback)
{
    // v66: no leading / trailing «-» or «_» (a remark like «-7173424303-11445» made names people mistyped)
    $base = trim(substr(strtolower(preg_replace('/[^A-Za-z0-9_\-]/', '', (string)$remark)), 0, 24), '-_');
    if (strlen($base) < 3) $base = $fallback;
    $u = $base; $i = 0;
    while (app_q1("SELECT 1 x FROM app_accounts WHERE username=?", 's', $u)) $u = $base . (++$i > 3 ? app_rand(3) : $i);
    return $u;
}

/**
 * v59: block added to the bot's purchase message — the app login of the new config.
 * The order row is written after the message, so the account is made now and tied to it when the request ends.
 */
function app_buy_login_block($remark)
{
    if (!app_enabled() || !(int)app_cfg()['buy_login'] || trim((string)$remark) === '') return '';
    try {
        app_schema();
        $o = app_q1("SELECT id FROM orders_list WHERE remark=? ORDER BY id DESC LIMIT 1", 's', $remark);
        $acc = $o ? app_account_for_order($o['id'], false) : null;
        if (!$acc) $acc = app_q1("SELECT * FROM app_accounts WHERE order_id=0 AND note=?", 's', 'pending:' . $remark);
        if (!$acc) {
            app_q("INSERT INTO app_accounts (order_id, userid, username, pass, max_dev, note, created) VALUES (0,'',?,?,0,?,?)", 'sssi', app_new_username($remark, 'u' . app_rand(5, '0123456789')), app_rand(8), 'pending:' . $remark, time());
            $acc = app_q1("SELECT * FROM app_accounts WHERE id=?", 'i', (int)$GLOBALS['app_insert_id']);
            register_shutdown_function('app_buy_link', $remark);
        } elseif (!(int)$acc['order_id']) register_shutdown_function('app_buy_link', $remark);
        return "\n\n<blockquote><b>📱 ورود به برنامه " . htmlspecialchars(app_brand_name()) . "</b>\n"
             . "👤 نام کاربری: <code>" . htmlspecialchars($acc['username']) . "</code>\n"
             . "🔑 رمز عبور: <code>" . htmlspecialchars($acc['pass']) . "</code></blockquote>\n"
             . "⬇️ <a href=\"" . htmlspecialchars(app_dl_url()) . "\">دانلود برنامه</a> — بدون وارد کردن کانفیگ، با همین نام کاربری و رمز وصل شوید.";
    } catch (Throwable $e) { return ''; }
}
/** v80: ready-made questions for «سوالات متداول» (added switched off; the owner turns on the ones they want) */
function app_faq_seed()
{
    app_schema();
    $L = [
        ['چطور به سرویس وصل شوم؟', "در صفحه اصلی دکمه بزرگ وسط را بزنید. برنامه خودش بهترین سرور را انتخاب می‌کند؛ اگر سرور خاصی می‌خواهید، از بخش «سرورها» آن را انتخاب کنید و دوباره دکمه را بزنید."],
        ['چرا وصل نمی‌شوم یا اینترنت بعد از اتصال کار نمی‌کند؟', "۱. اینترنت گوشی را یک بار خاموش و روشن کنید.\n۲. از بخش «سرورها» یک سرور دیگر را امتحان کنید.\n۳. مطمئن شوید حجم و زمان سرویس تمام نشده (در «حساب» می‌بینید).\n۴. برنامه را به آخرین نسخه به‌روز کنید.\nاگر باز هم وصل نشد، از «پشتیبانی آنلاین» به ما پیام بدهید."],
        ['حجم و زمان باقی‌مانده‌ام را کجا ببینم؟', 'در صفحه «حساب» حجم مصرف‌شده، حجم باقی‌مانده و روزهای باقی‌مانده سرویس شما نشان داده می‌شود.'],
        ['چطور سرویسم را تمدید کنم؟', 'در صفحه «حساب» دکمه «تمدید» را بزنید و پلن دلخواه را انتخاب کنید. پرداخت از درگاه، کیف پول یا کارت به کارت انجام می‌شود و سرویس شما بلافاصله تمدید می‌شود.'],
        ['روی چند دستگاه می‌توانم وارد شوم؟', 'تعداد دستگاه‌ها به پلن شما بستگی دارد. در «حساب ← دستگاه‌های متصل» دستگاه‌های واردشده را می‌بینید و می‌توانید هر کدام را خارج کنید.'],
        ['سرعتم پایین است، چه کار کنم؟', 'از بخش «سرورها» دکمه تست پینگ را بزنید و سروری را انتخاب کنید که کمترین پینگ را دارد. سرورهای نزدیک‌تر معمولاً سریع‌ترند.'],
        ['چطور فقط بعضی برنامه‌ها از VPN رد شوند؟', 'در «تنظیمات ← اتصال ← جداسازی برنامه‌ها» برنامه‌هایی را که نمی‌خواهید از VPN رد شوند انتخاب کنید (فقط اندروید).'],
        ['آیا برنامه اطلاعات من را ذخیره می‌کند؟', 'خیر. برنامه هیچ اطلاعاتی از سایت‌هایی که باز می‌کنید ذخیره نمی‌کند؛ فقط حجم مصرفی برای نمایش در حساب شما ثبت می‌شود.'],
        ['برنامه را روی ویندوز هم دارید؟', 'بله. از صفحه دانلود برنامه، نسخه ویندوز را بگیرید و با همان نام کاربری و رمز وارد شوید.'],
        ['رمزم را فراموش کرده‌ام، چه کنم؟', 'در ربات تلگرام به بخش «سرویس‌های من» بروید و دکمه «ورود به برنامه» را بزنید تا نام کاربری و رمز دوباره برایتان فرستاده شود.'],
    ];
    $have = array_map(fn($r) => $r['q'], app_q("SELECT q FROM app_faq"));
    $sort = (int)(app_q1("SELECT MAX(sort) m FROM app_faq")['m'] ?? 0);
    $n = 0;
    foreach ($L as [$q, $a]) {
        if (in_array($q, $have, true)) continue;
        app_q("INSERT INTO app_faq (q, a, sort, active) VALUES (?,?,?,0)", 'ssi', $q, $a, ++$sort);
        $n++;
    }
    return $n;
}

/* ------------------------------------------------------------------ v75: one-tap login from the bot */

/** the app account of a config by its remark (made now if the order row is not written yet) */
function app_account_for_remark($remark)
{
    if (!app_enabled() || trim((string)$remark) === '') return null;
    app_schema();
    $o = app_q1("SELECT id FROM orders_list WHERE remark=? ORDER BY id DESC LIMIT 1", 's', $remark);
    if ($o && ($a = app_account_for_order($o['id']))) return $a;
    $acc = app_q1("SELECT * FROM app_accounts WHERE order_id=0 AND note=?", 's', 'pending:' . $remark);
    if (!$acc) {
        app_q("INSERT INTO app_accounts (order_id, userid, username, pass, max_dev, note, created) VALUES (0,'',?,?,0,?,?)", 'sssi', app_new_username($remark, 'u' . app_rand(5, '0123456789')), app_rand(8), 'pending:' . $remark, time());
        $acc = app_q1("SELECT * FROM app_accounts WHERE id=?", 'i', (int)$GLOBALS['app_insert_id']);
    }
    register_shutdown_function('app_buy_link', $remark);
    return $acc;
}
function app_go_sig($accId) { return substr(hash_hmac('sha256', 'appgo|' . (int)$accId, (string)($GLOBALS['__overalTenant']['webhook_secret'] ?? 'x')), 0, 16); }
/** link that opens the app already logged in to this account (a page that makes a fresh code each time) */
function app_go_url($accId) { return app_bot_url() . 'settings/app_dl.php?go=' . (int)$accId . '.' . app_go_sig($accId); }
/** the app's own link scheme (its package name: unique per bot) */
function app_scheme() { $p = strtolower(trim((string)(app_cfg()['pkg'] ?? ''))); if ($p === '' && defined('OVERAL_TENANT_ID')) $p = 'app.overal.t' . (int)OVERAL_TENANT_ID; return preg_match('/^[a-z][a-z0-9.]+$/', $p) ? $p : ''; }
/** «📲 ورود مستقیم به اپلیکیشن» under a new config (switch: appDirectBtn) */
function app_direct_button($remark)
{
    if (!function_exists('ov_flag') || !ov_flag('appDirectBtn') || !app_enabled() || !preg_match('#^https://#', app_bot_url())) return null;
    try { $a = app_account_for_remark($remark); } catch (Throwable $e) { return null; }
    if (!$a || (int)$a['status'] !== 1) return null;
    return ['text' => '📲 ورود مستقیم به اپلیکیشن ' . app_brand_name(), 'url' => app_go_url((int)$a['id'])];
}

/** end of the request: tie the account made for the purchase message to its order */
function app_buy_link($remark)
{
    try {
        $acc = app_q1("SELECT * FROM app_accounts WHERE order_id=0 AND note=?", 's', 'pending:' . $remark); if (!$acc) return;
        $o = app_q1("SELECT id, userid FROM orders_list WHERE remark=? ORDER BY id DESC LIMIT 1", 's', $remark);
        if (!$o) { if ((int)$acc['created'] < time() - 3600) app_q("DELETE FROM app_accounts WHERE id=?", 'i', (int)$acc['id']); return; }
        if (app_q1("SELECT 1 x FROM app_accounts WHERE order_id=?", 'i', (int)$o['id'])) { app_q("DELETE FROM app_accounts WHERE id=?", 'i', (int)$acc['id']); return; }
        app_q("UPDATE app_accounts SET order_id=?, userid=?, note='' WHERE id=?", 'isi', (int)$o['id'], (string)$o['userid'], (int)$acc['id']);
    } catch (Throwable $e) {}
}

/** Telegram message with the login of one config. */
function app_login_text($acc)
{
    $c = app_cfg(); $n = app_brand_name();
    $t = "📱 <b>ورود به برنامه {$n}</b>\n\n"
       . "👤 نام کاربری: <code>" . htmlspecialchars($acc['username']) . "</code>\n"
       . "🔑 رمز عبور: <code>" . htmlspecialchars($acc['pass']) . "</code>\n"
       . "📲 حداکثر دستگاه: " . app_max_dev($acc) . "\n\n"
       . "برنامه را نصب کنید، نام کاربری و رمز را بزنید و بدون وارد کردن کانفیگ، به همه سرورها وصل شوید.";
    return $t;
}
function app_login_keys($acc, $back = '')
{
    $k = [];
    if (preg_match('#^https://#', app_bot_url())) $k[] = [['text' => '📲 ورود مستقیم به اپلیکیشن', 'url' => app_go_url((int)$acc['id'])]];   // v75
    $k[] = [['text' => '⬇️ دانلود برنامه', 'url' => app_dl_url()]];
    $k[] = [['text' => '🔄 رمز جدید', 'callback_data' => 'ovAppRp' . (int)$acc['order_id']], ['text' => '📵 خروج همه دستگاه‌ها', 'callback_data' => 'ovAppOut' . (int)$acc['order_id']]];
    if ($back !== '') $k[] = [['text' => '↩️ برگشت', 'callback_data' => $back]];
    return $k;
}
/** «📱 ورود به برنامه» in a config's details */
function app_order_button($orderId) { return app_enabled() ? ['text' => '📱 ورود به برنامه', 'callback_data' => 'ovApp' . (int)$orderId] : null; }

/** Bot callbacks: ovApp{id} / ovAppRp{id} / ovAppOut{id} */
function ov_app_handle()
{
    global $data, $from_id, $message_id;
    if ($data === 'ovAppMe') {   // v75: «ورود به اپلیکیشن» in the account section
        if (!app_enabled()) { alert('برنامه اختصاصی فعال نیست.'); exit; }
        $os = app_q("SELECT id, remark, expire_date FROM orders_list WHERE userid=? AND status=1 ORDER BY id DESC LIMIT 20", 's', (string)$from_id);
        if (!$os) { alert('هنوز سرویسی نداری؛ بعد از خرید می‌تونی وارد اپلیکیشن بشی.', true); exit; }
        if (count($os) === 1) { $data = 'ovApp' . (int)$os[0]['id']; }
        else {
            $kb = [];
            foreach ($os as $o) $kb[] = [['text' => '📱 ' . $o['remark'] . ((int)$o['expire_date'] && (int)$o['expire_date'] < time() ? ' (تمام شده)' : ''), 'callback_data' => 'ovApp' . (int)$o['id']]];
            $kb[] = [['text' => '⬇️ دانلود برنامه', 'url' => app_dl_url()]];
            $kb[] = [['text' => '↩️ برگشت', 'callback_data' => 'myInfo']];
            alert('');
            editText($message_id, "📱 <b>ورود به اپلیکیشن " . htmlspecialchars(app_brand_name()) . "</b>\n\nبا کدام سرویس وارد برنامه می‌شوی؟", json_encode(['inline_keyboard' => $kb], JSON_UNESCAPED_UNICODE), 'HTML');
            exit;
        }
    }
    if (!is_string($data) || !preg_match('/^ovApp(Rp|Out)?(\d+)$/', $data, $m)) return;
    if (!app_enabled()) { alert('برنامه اختصاصی فعال نیست.'); exit; }
    $o = app_q1("SELECT id, userid FROM orders_list WHERE id=?", 'i', (int)$m[2]);
    $isAdm = (string)$from_id === (string)($GLOBALS['admin'] ?? '');
    if (!$o || ((string)$o['userid'] !== (string)$from_id && !$isAdm)) { alert('این سرویس پیدا نشد.'); exit; }
    $acc = app_account_for_order($o['id']);
    if (!$acc) { alert('خطا در ساخت حساب برنامه.'); exit; }
    if ((int)$acc['status'] !== 1) { alert('حساب برنامه این سرویس غیرفعال شده است.', true); exit; }
    if ($m[1] === 'Rp') {
        app_q("UPDATE app_accounts SET pass=? WHERE id=?", 'si', app_rand(8), (int)$acc['id']);
        app_q("DELETE FROM app_devices WHERE account_id=?", 'i', (int)$acc['id']);
        $acc = app_account_for_order($o['id']);
        alert('رمز جدید ساخته شد و همه دستگاه‌ها خارج شدند.');
    } elseif ($m[1] === 'Out') {
        app_q("DELETE FROM app_devices WHERE account_id=? AND status<>'banned'", 'i', (int)$acc['id']);
        alert('همه دستگاه‌ها از برنامه خارج شدند.', true); exit;
    }
    $kb = app_login_keys($acc, 'orderDetails' . (int)$o['id'] . '_0');
    if ($m[1] === 'Rp') editText($message_id, app_login_text($acc), json_encode(['inline_keyboard' => $kb]), 'HTML');
    else sendMessage(app_login_text($acc), json_encode(['inline_keyboard' => $kb]), 'HTML');
    exit;
}

/* ------------------------------------------------------------------ stats for the panel */

function app_stats()
{
    app_schema(); $now = time(); $live = $now - 150;
    $n = fn($sql, $t = '', ...$a) => (int)(app_q1($sql, $t, ...$a)['n'] ?? 0);
    return [
        'accounts' => $n("SELECT COUNT(*) n FROM app_accounts"),
        'devices' => $n("SELECT COUNT(*) n FROM app_devices WHERE guest=0 AND status='ok'"),
        // v66: «online» = the app reported in the last 150 s (it does every minute), with or without an account
        'online' => $n("SELECT COUNT(*) n FROM app_devices WHERE last_seen>? AND status='ok'", 'i', $live) + $n("SELECT COUNT(*) n FROM app_anon WHERE last_seen>?", 'i', $live),
        'connected' => $n("SELECT COUNT(*) n FROM app_devices WHERE last_seen>? AND connected=1", 'i', $live) + $n("SELECT COUNT(*) n FROM app_anon WHERE last_seen>? AND connected=1", 'i', $live),
        'anon' => $n("SELECT COUNT(*) n FROM app_anon WHERE last_seen>?", 'i', $now - 86400),
        'today' => $n("SELECT COUNT(*) n FROM app_devices WHERE last_seen>?", 'i', $now - 86400) + $n("SELECT COUNT(*) n FROM app_anon WHERE last_seen>?", 'i', $now - 86400),
        'guests' => $n("SELECT COUNT(*) n FROM app_devices WHERE guest=1 AND created>?", 'i', $now - 86400),
        'pending' => $n("SELECT COUNT(*) n FROM app_devices WHERE status='pending'"),
        'errors' => $n("SELECT COUNT(*) n FROM app_reports WHERE kind='error' AND created>?", 'i', $now - 86400),
        'android' => $n("SELECT COUNT(*) n FROM app_devices WHERE platform='android' AND last_seen>?", 'i', $now - 86400 * 30) + $n("SELECT COUNT(*) n FROM app_anon WHERE platform='android' AND last_seen>?", 'i', $now - 86400 * 30),
        'windows' => $n("SELECT COUNT(*) n FROM app_devices WHERE platform='windows' AND last_seen>?", 'i', $now - 86400 * 30) + $n("SELECT COUNT(*) n FROM app_anon WHERE platform='windows' AND last_seen>?", 'i', $now - 86400 * 30),
    ];
}
const APP_CC_FA = ['IR' => 'ایران', 'DE' => 'آلمان', 'NL' => 'هلند', 'TR' => 'ترکیه', 'AE' => 'امارات', 'US' => 'آمریکا', 'GB' => 'انگلیس', 'FR' => 'فرانسه', 'CA' => 'کانادا',
    'SE' => 'سوئد', 'FI' => 'فنلاند', 'IQ' => 'عراق', 'AF' => 'افغانستان', 'AM' => 'ارمنستان', 'AZ' => 'آذربایجان', 'GE' => 'گرجستان', 'RU' => 'روسیه', 'OM' => 'عمان', 'QA' => 'قطر',
    'IT' => 'ایتالیا', 'ES' => 'اسپانیا', 'AU' => 'استرالیا', 'JP' => 'ژاپن', 'SG' => 'سنگاپور', 'CH' => 'سوئیس', 'AT' => 'اتریش', 'NO' => 'نروژ', 'DK' => 'دانمارک', 'BE' => 'بلژیک'];
const APP_CITY_FA = ['Tehran' => 'تهران', 'Mashhad' => 'مشهد', 'Isfahan' => 'اصفهان', 'Karaj' => 'کرج', 'Shiraz' => 'شیراز', 'Tabriz' => 'تبریز', 'Qom' => 'قم', 'Ahvaz' => 'اهواز',
    'Kermanshah' => 'کرمانشاه', 'Urmia' => 'ارومیه', 'Rasht' => 'رشت', 'Zahedan' => 'زاهدان', 'Kerman' => 'کرمان', 'Hamadan' => 'همدان', 'Yazd' => 'یزد', 'Ardabil' => 'اردبیل',
    'Bandar Abbas' => 'بندرعباس', 'Arak' => 'اراک', 'Zanjan' => 'زنجان', 'Sanandaj' => 'سنندج', 'Qazvin' => 'قزوین', 'Khorramabad' => 'خرم‌آباد', 'Gorgan' => 'گرگان', 'Sari' => 'ساری',
    'Bushehr' => 'بوشهر', 'Birjand' => 'بیرجند', 'Ilam' => 'ایلام', 'Semnan' => 'سمنان', 'Yasuj' => 'یاسوج', 'Shahr-e Kord' => 'شهرکرد', 'Bojnurd' => 'بجنورد', 'Amol' => 'آمل',
    'Kashan' => 'کاشان', 'Dezful' => 'دزفول', 'Sabzevar' => 'سبزوار', 'Neyshabur' => 'نیشابور', 'Babol' => 'بابل', 'Qods' => 'قدس', 'Eslamshahr' => 'اسلامشهر'];
/** v67: rough country / city of an IP (cached a week; at most 20 new look-ups a minute so the free service never blocks us) */
function app_geo($ip)
{
    $ip = trim((string)$ip);
    if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) return ['', ''];
    $r = app_q1("SELECT cc, city, at FROM app_geo WHERE ip=?", 's', $ip);
    if ($r && ((int)$r['at'] > time() - 7 * 86400 || ($r['cc'] === '' && (int)$r['at'] > time() - 86400))) return [$r['cc'], $r['city']];
    $min = intdiv(time(), 60); $k = 'APP_GEO_' . $min;
    $n = (int)app_setting($k, '0'); if ($n >= 20) return $r ? [$r['cc'], $r['city']] : ['', ''];
    app_setting_put($k, (string)($n + 1)); app_setting_put('APP_GEO_' . ($min - 2), '');
    $cc = ''; $city = '';
    $ctx = stream_context_create(['http' => ['timeout' => 2, 'ignore_errors' => true, 'header' => "User-Agent: Overal\r\n"]]);
    $j = json_decode((string)@file_get_contents('http://ip-api.com/json/' . rawurlencode($ip) . '?fields=status,countryCode,city', false, $ctx), true);
    if (is_array($j) && ($j['status'] ?? '') === 'success') { $cc = substr((string)$j['countryCode'], 0, 4); $city = mb_substr((string)($j['city'] ?? ''), 0, 48); }
    app_q("INSERT INTO app_geo (ip, cc, city, at) VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE cc=VALUES(cc), city=VALUES(city), at=VALUES(at)", 'sssi', $ip, $cc, $city, time());
    return [$cc, $city];
}
function app_place($cc, $city)
{
    if ($cc === '') return '';
    $c = APP_CC_FA[$cc] ?? $cc;
    $t = $city !== '' ? (APP_CITY_FA[$city] ?? $city) : '';
    return $t !== '' && $t !== $c ? "{$c}، {$t}" : $c;
}
/** «Android 14» → «اندروید ۱۴»; «Windows 11 Pro (22631)» → «ویندوز ۱۱ Pro» */
function app_os_label($plat, $os)
{
    $os = trim((string)$os);
    if ($plat === 'windows') return $os !== '' ? 'ویندوز ' . trim(preg_replace(['/^Windows\s*/i', '/\s*\(\d+\)$/'], '', $os)) : 'ویندوز';
    return $os !== '' ? 'اندروید ' . trim(preg_replace('/^Android\s*/i', '', $os)) : 'اندروید';
}
/** v66/v67: who has the app open right now (newest first), with what device, since when connected and roughly where */
function app_live_list($limit = 30)
{
    $now = time(); $live = $now - 150; $latest = (int)app_cfg()['latest_version'];
    $a = app_q("SELECT d.id, d.name, d.model, d.platform, d.osver, d.app_ver, d.guest, d.connected, d.server, d.since, d.cc, d.city, d.ip, d.last_seen, a.username, a.reseller_id
                FROM app_devices d LEFT JOIN app_accounts a ON a.id=d.account_id
                WHERE d.last_seen>? AND d.status='ok' ORDER BY d.connected DESC, d.last_seen DESC LIMIT " . (int)$limit, 'i', $live);
    $b = app_q("SELECT name, model, platform, osver, ver, connected, server, since, cc, city, ip, last_seen FROM app_anon WHERE last_seen>? ORDER BY connected DESC, last_seen DESC LIMIT " . (int)$limit, 'i', $live);
    $out = [];
    $row = function ($r, $who, $kind, $ver) use ($now, $latest) {
        $v = (int)$ver; $since = (int)$r['since'];
        return ['who' => $who, 'kind' => $kind, 'dev' => ($r['name'] ?? '') ?: ($r['model'] ?: 'دستگاه'), 'model' => (string)$r['model'], 'os' => $r['platform'],
            'osv' => app_os_label($r['platform'], $r['osver']), 'ver' => $v, 'old' => $latest > 0 && $v > 0 && $v < $latest ? 1 : 0,
            'conn' => (int)$r['connected'], 'srv' => $r['server'], 'dur' => (int)$r['connected'] && $since > 0 && $since <= $now ? $now - $since : 0,
            'place' => app_place($r['cc'], $r['city']), 'ip' => (string)($r['ip'] ?? ''), 'seen' => (int)$r['last_seen']];   // v77: IP for the owner
    };
    foreach ($a as $r) $out[] = $row($r, (int)$r['guest'] ? 'مهمان' : ($r['username'] ?? '—'), (int)$r['guest'] ? 'guest' : ((int)($r['reseller_id'] ?? 0) ? 'reseller' : 'acc'), $r['app_ver']);
    foreach ($b as $r) $out[] = $row($r, 'کانفیگ شخصی', 'anon', $r['ver']);
    usort($out, fn($x, $y) => [$y['conn'], $y['seen']] <=> [$x['conn'], $x['seen']]);
    return array_slice($out, 0, $limit);
}
/** v67: the summary under «الان در برنامه»: connected per platform, Android versions in use, devices on an old app */
function app_dev_summary()
{
    $now = time(); $live = $now - 150; $month = $now - 30 * 86400; $latest = (int)app_cfg()['latest_version'];
    $n = fn($sql, $t = '', ...$a) => (int)(app_q1($sql, $t, ...$a)['n'] ?? 0);
    $con = []; foreach (['android', 'windows'] as $p)
        $con[$p] = $n("SELECT COUNT(*) n FROM app_devices WHERE last_seen>? AND connected=1 AND platform=?", 'is', $live, $p) + $n("SELECT COUNT(*) n FROM app_anon WHERE last_seen>? AND connected=1 AND platform=?", 'is', $live, $p);
    $vers = [];
    foreach (array_merge(app_q("SELECT osver, COUNT(*) n FROM app_devices WHERE platform='android' AND last_seen>? AND osver<>'' GROUP BY osver", 'i', $month),
                         app_q("SELECT osver, COUNT(*) n FROM app_anon WHERE platform='android' AND last_seen>? AND osver<>'' GROUP BY osver", 'i', $month)) as $r)
        $vers[app_os_label('android', $r['osver'])] = ($vers[app_os_label('android', $r['osver'])] ?? 0) + (int)$r['n'];
    arsort($vers);
    $old = $latest > 0 ? $n("SELECT COUNT(*) n FROM app_devices WHERE last_seen>? AND app_ver<>'' AND CAST(app_ver AS UNSIGNED)<?", 'ii', $month, $latest)
        + $n("SELECT COUNT(*) n FROM app_anon WHERE last_seen>? AND ver<>'' AND CAST(ver AS UNSIGNED)<?", 'ii', $month, $latest) : 0;
    return ['con' => $con, 'vers' => array_slice($vers, 0, 6, true), 'old' => $old, 'latest' => $latest];
}
/** devices seen in each of the last 24 hours */
function app_online_chart()
{
    app_schema(); $h = intdiv(time(), 3600); $out = [];
    $rows = app_q("SELECT hour, COUNT(*) n FROM app_online WHERE hour>? GROUP BY hour", 'i', $h - 24);
    $map = []; foreach ($rows as $r) $map[(int)$r['hour']] = (int)$r['n'];
    for ($i = $h - 23; $i <= $h; $i++) $out[] = ['h' => $i, 'n' => $map[$i] ?? 0];
    return $out;
}

/* ================================================================== v58: resellers */

const APP_RLEVELS = ['full' => 'کامل (ساخت، تمدید، حذف)', 'limited' => 'محدود (ساخت و تمدید، بدون حذف)', 'view' => 'فقط مشاهده'];
const APP_RMODES = ['both' => 'پلن‌ها + دلخواه', 'plans' => 'فقط پلن‌های ثابت', 'custom' => 'فقط دلخواه'];
const APP_NOTE_KINDS = ['info' => ['اطلاع‌رسانی', 'ℹ️'], 'good' => ['خبر خوب', '🎉'], 'warn' => ['هشدار', '⚠️'], 'urgent' => ['مهم', '🚨']];

function app_reseller($id) { app_schema(); return app_q1("SELECT * FROM app_resellers WHERE id=?", 'i', (int)$id); }
function app_r_plans_allowed($r) { return array_values(array_filter(array_map('intval', json_decode((string)($r['plans'] ?? '[]'), true) ?: []))); }
function app_r_brand($r) { return json_decode((string)($r['brand'] ?? '{}'), true) ?: []; }
/** discount and prices of one reseller (own value, else the default) */
function app_r_prices($r)
{
    $c = app_cfg();
    $gb = (int)$r['price_gb'] >= 0 ? (int)$r['price_gb'] : (int)$c['r_price_gb'];
    return ['discount' => (int)$r['discount'] >= 0 ? (int)$r['discount'] : (int)$c['r_discount'], 'gb' => $gb,
        'day' => (int)$r['price_day'] >= 0 ? (int)$r['price_day'] : (int)$c['r_price_day'],
        'extra' => (int)$r['price_extra'] >= 0 ? (int)$r['price_extra'] : ((int)$c['r_price_extra'] > 0 ? (int)$c['r_price_extra'] : $gb)];
}
function app_r_final($r, $base) { $d = app_r_prices($r)['discount']; return (int)round($base * (100 - $d) / 100); }
/** why this reseller may not create / renew now ('' = may) */
function app_r_block($r, $write = true)
{
    if (!(int)app_cfg()['r_open']) return 'دسترسی نمایندگان موقتاً بسته است.';
    if (!(int)$r['active']) return 'حساب نمایندگی شما غیرفعال است.';
    if ((int)$r['expires'] && (int)$r['expires'] < time()) return 'اعتبار حساب نمایندگی شما تمام شده است. برای تمدید با مدیریت تماس بگیرید.';
    if ($write && $r['level'] === 'view') return 'سطح دسترسی شما فقط مشاهده است.';
    if ($write && (int)$r['wallet'] < 0 && (int)$r['settle_days'] > 0 && (int)$r['debt_since'] && (int)$r['debt_since'] + (int)$r['settle_days'] * 86400 < time())
        return 'مهلت تسویه بدهی تمام شده؛ تا تسویه، ساخت و تمدید بسته است.';
    return '';
}
/** money in / out of a reseller wallet (negative = charge). false = not enough credit. */
function app_r_wallet($rid, $amount, $reason, $force = false)
{
    $r = app_reseller($rid); if (!$r) return false;
    $new = (int)$r['wallet'] + (int)$amount;
    if (!$force && $amount < 0 && $new < -(int)$r['credit']) return false;
    $since = $new < 0 ? ((int)$r['debt_since'] ?: time()) : 0;
    app_q("UPDATE app_resellers SET wallet=?, debt_since=?, reminded=IF(?=0,0,reminded) WHERE id=?", 'iiii', $new, $since, $since, (int)$rid);
    app_q("INSERT INTO app_rlog (reseller_id, amount, balance, reason, created) VALUES (?,?,?,?,?)", 'iiisi', (int)$rid, (int)$amount, $new, mb_substr($reason, 0, 190), time());
    return true;
}
function app_tg($chat, $text)
{
    global $botToken;
    if ((string)$chat === '' || empty($botToken)) return;
    $base = defined('OVERAL_TG') ? OVERAL_TG : 'https://api.telegram.org';
    $ch = curl_init($base . '/bot' . $botToken . '/sendMessage');
    sxTelegramCurl($ch);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_POSTFIELDS => ['chat_id' => (string)$chat, 'text' => $text, 'parse_mode' => 'HTML']]);
    curl_exec($ch); curl_close($ch);
}
function app_r_notify($rid, $kind, $title, $body, $tg = true)
{
    app_q("INSERT INTO app_rnotes (reseller_id, kind, title, body, created) VALUES (?,?,?,?,?)", 'isssi', (int)$rid, $kind, $title, $body, time());
    if (!$tg) return 0;
    $k = APP_NOTE_KINDS[$kind] ?? APP_NOTE_KINDS['info']; $n = 0;
    $rows = (int)$rid ? app_q("SELECT tg_id FROM app_resellers WHERE id=? AND tg_id<>''", 'i', (int)$rid) : app_q("SELECT tg_id FROM app_resellers WHERE active=1 AND tg_id<>''");
    foreach ($rows as $x) { app_tg($x['tg_id'], $k[1] . ' <b>' . htmlspecialchars($title) . "</b>\n\n" . htmlspecialchars($body)); $n++; }
    return $n;
}
/** usage of a bought config read from its panel: ['used', 'total', 'expire'] or null */
function app_order_usage($o)
{
    if (empty($o['server_id'])) { $o = app_q1("SELECT * FROM orders_list WHERE token=?", 's', (string)($o['token'] ?? '')); if (!$o) return null; }
    $sid = (int)$o['server_id']; $iid = (int)$o['inbound_id']; $uuid = (string)($o['uuid'] ?? '');
    $type = app_q1("SELECT type FROM server_config WHERE id=?", 'i', $sid)['type'] ?? '';
    if ($type === 'marzban') {
        $u = getMarzbanUser($sid, $o['remark']);
        return is_object($u) && isset($u->username) ? ['used' => (int)($u->used_traffic ?? 0), 'total' => (int)($u->data_limit ?? 0), 'expire' => (int)($u->expire ?? 0)] : null;
    }
    $rows = getJson($sid)->obj ?? null;
    if (!is_array($rows)) return null;
    foreach ($rows as $row) {
        $clients = json_decode($row->settings)->clients ?? [];
        if ($iid == 0) {
            $c = $clients[0] ?? null;
            if ($c && (($c->id ?? null) == $uuid || ($c->password ?? null) == $uuid)) return ['used' => (int)$row->up + (int)$row->down, 'total' => (int)$row->total, 'expire' => (int)floor(($row->expiryTime ?? 0) / 1000)];
            continue;
        }
        if ($row->id != $iid) continue;
        $email = '';
        foreach ($clients as $c) if (($c->id ?? null) == $uuid || ($c->password ?? null) == $uuid || ($c->email ?? null) === $o['remark']) { $email = $c->email ?? ''; break; }
        foreach ($row->clientStats ?? [] as $cs) if ($email !== '' && ($cs->email ?? '') === $email) return ['used' => (int)$cs->up + (int)$cs->down, 'total' => (int)$cs->total, 'expire' => (int)floor(($cs->expiryTime ?? 0) / 1000)];
    }
    return null;
}
/** add volume (GB) and / or days to the config of an order (all panel types) */
function app_order_extend($orderId, $gb, $days)
{
    $o = app_q1("SELECT * FROM orders_list WHERE id=?", 'i', (int)$orderId); if (!$o) return false;
    $sid = (int)$o['server_id']; $iid = (int)$o['inbound_id']; $uuid = $o['uuid'] ?? '0';
    $type = app_q1("SELECT type FROM server_config WHERE id=?", 'i', $sid)['type'] ?? '';
    $ok = true;
    if ($type === 'marzban') {
        $info = ['remark' => $o['remark']]; if ($gb > 0) $info['plus_volume'] = $gb; if ($days > 0) $info['plus_day'] = $days;
        $r = editMarzbanConfig($sid, $info); $ok = !empty($r->success);
    } else {
        $r = $iid > 0 ? editClientTraffic($sid, $iid, $uuid, $gb, $days) : editInboundTraffic($sid, $uuid, $gb, $days); $ok = is_object($r) && !empty($r->success);
    }
    if ($ok && $days > 0) app_q("UPDATE orders_list SET expire_date=GREATEST(expire_date, ?)+?, notif=0 WHERE id=?", 'iii', time(), $days * 86400, (int)$orderId);
    return $ok;
}
function app_order_delete($orderId)
{
    $o = app_q1("SELECT * FROM orders_list WHERE id=?", 'i', (int)$orderId); if (!$o) return true;
    $sid = (int)$o['server_id']; $iid = (int)$o['inbound_id']; $uuid = $o['uuid'] ?? '0';
    $type = app_q1("SELECT type FROM server_config WHERE id=?", 'i', $sid)['type'] ?? '';
    if ($type === 'marzban') deleteMarzban($sid, $o['remark']); elseif ($iid > 0) deleteClient($sid, $iid, $uuid, 1); else deleteInbound($sid, $uuid, 1);
    app_q("DELETE FROM orders_list WHERE id=?", 'i', (int)$orderId);
    return true;
}
/** daily: reminder one day before a reseller's settlement deadline */
function app_reseller_cron()
{
    if (!function_exists('tenant_feature') || !app_allowed()) return;
    app_schema(); $now = time();
    // hourly: old statistics and logs are removed so the tables stay small
    if ((int)app_setting('APP_CLEAN_AT', '0') < $now - 3600) {
        app_setting_put('APP_CLEAN_AT', (string)$now);
        app_q("DELETE FROM app_online WHERE hour<?", 'i', intdiv($now, 3600) - 48);
        app_q("DELETE FROM app_anon WHERE last_seen<?", 'i', $now - 86400 * 60);
        app_q("DELETE FROM app_reports WHERE created<?", 'i', $now - 30 * 86400);
        app_q("DELETE FROM app_guest_log WHERE day<?", 'i', (int)date('Ymd', $now - 3 * 86400));
        app_q("DELETE FROM app_codes WHERE expires<?", 'i', $now - 600);
        app_q("DELETE FROM app_devices WHERE guest=1 AND guest_until<?", 'i', $now - 7 * 86400);
        app_q("DELETE FROM app_accounts WHERE order_id=0 AND note LIKE 'pending:%' AND created<?", 'i', $now - 86400);
    }
    foreach (app_q("SELECT * FROM app_resellers WHERE wallet<0 AND settle_days>0 AND debt_since>0 AND reminded=0") as $r) {
        $dl = (int)$r['debt_since'] + (int)$r['settle_days'] * 86400;
        if ($now >= $dl - 86400) {
            app_r_notify((int)$r['id'], 'warn', 'یادآوری تسویه بدهی', 'بدهی شما ' . number_format(-(int)$r['wallet']) . ' تومان است و مهلت تسویه تا ۲۴ ساعت دیگر تمام می‌شود. بعد از آن ساخت و تمدید کاربر بسته می‌شود.');
            app_q("UPDATE app_resellers SET reminded=1 WHERE id=?", 'i', (int)$r['id']);
        }
    }
}

/* ================================================================== v60 */

/** encryption key baked into this bot's app builds (AES-256, hex) */
function app_enc_key()
{
    $c = app_cfg();
    if (preg_match('/^[0-9a-f]{64}$/', $c['enc_key'])) return $c['enc_key'];
    $k = bin2hex(random_bytes(32)); app_cfg_put(['enc_key' => $k]); return $k;
}
function app_encrypt($plain)
{
    $iv = random_bytes(16);
    return base64_encode($iv . openssl_encrypt($plain, 'aes-256-cbc', hex2bin(app_enc_key()), OPENSSL_RAW_DATA, $iv));
}

/** «🍏 آیفون (Happ)»: the subscription as an encrypted Happ link (cached per order) */
function app_happ_link($order)
{
    $key = 'HAPP_' . (int)$order['id'];
    if (($c = app_setting($key, '')) !== '') return $c;
    $sub = app_bot_url() . 'settings/subLink.php?token=' . rawurlencode((string)$order['token']);
    $ch = curl_init('https://crypto.happ.su/api-v2.php');
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_POST => true, CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_POSTFIELDS => json_encode(['url' => $sub])]);
    $r = (string)curl_exec($ch); curl_close($ch);
    $link = '';
    if (preg_match('#happ://crypt[0-9]*/[^\s"\'<>\\\\]+#', str_replace('\\/', '/', $r), $m)) $link = $m[0];
    if ($link !== '') app_setting_put($key, $link);
    return $link;
}
function app_happ_button($orderId) { return app_enabled() && (int)app_cfg()['happ_on'] ? ['text' => '🍏 آیفون (Happ)', 'callback_data' => 'ovHapp' . (int)$orderId] : null; }

/**
 * Device limit for subscription apps that send x-hwid (Happ, v2RayTun, Streisand…), checked in subLink.php.
 * Returns '' when allowed, else the message to show.
 */
function app_hwid_check($order)
{
    if (!app_enabled() || !(int)app_cfg()['hwid_limit']) return '';
    $hw = (string)($_SERVER['HTTP_X_HWID'] ?? '');
    if (!preg_match('/^[A-Za-z0-9=\-]{6,64}$/', $hw)) return '';
    app_schema();
    $oid = (int)$order['id']; $now = time();
    if (app_q1("SELECT 1 x FROM app_hwid WHERE order_id=? AND hwid=?", 'is', $oid, $hw)) { app_q("UPDATE app_hwid SET last=? WHERE order_id=? AND hwid=?", 'iis', $now, $oid, $hw); return ''; }
    $acc = app_q1("SELECT * FROM app_accounts WHERE order_id=?", 'i', $oid);
    $max = $acc ? app_max_dev($acc) : max(1, (int)app_cfg()['dev_default']);
    $n = (int)(app_q1("SELECT COUNT(*) n FROM app_hwid WHERE order_id=?", 'i', $oid)['n'] ?? 0);
    if ($n >= $max) return 'ظرفیت دستگاه این اشتراک (' . $max . ') پر است.';
    app_q("INSERT INTO app_hwid (order_id, hwid, model, os, first, last) VALUES (?,?,?,?,?,?)", 'isssii', $oid, $hw, mb_substr((string)($_SERVER['HTTP_X_DEVICE_MODEL'] ?? ''), 0, 100),
        mb_substr(trim(($_SERVER['HTTP_X_DEVICE_OS'] ?? '') . ' ' . ($_SERVER['HTTP_X_VER_OS'] ?? '')), 0, 40), $now, $now);
    return '';
}

function ov_app_happ_handle()
{
    global $data, $from_id;
    if (!is_string($data) || !preg_match('/^ovHapp(\d+)$/', $data, $m)) return;
    if (!app_enabled() || !(int)app_cfg()['happ_on']) { alert('این بخش فعال نیست.'); exit; }
    $o = app_q1("SELECT * FROM orders_list WHERE id=?", 'i', (int)$m[1]);
    if (!$o || ((string)$o['userid'] !== (string)$from_id && (string)$from_id !== (string)($GLOBALS['admin'] ?? ''))) { alert('این سرویس پیدا نشد.'); exit; }
    $link = app_happ_link($o);
    if ($link === '') { alert('ساخت لینک آیفون الان ممکن نشد؛ چند دقیقه بعد دوباره امتحان کنید.', true); exit; }
    sendMessage("🍏 <b>اتصال در آیفون و آیپد</b>\n\n"
        . "۱. برنامه <b>Happ</b> را از App Store نصب کنید.\n"
        . "۲. لینک زیر را لمس کنید تا کپی شود، Happ را باز کنید و از دکمه + گزینه «وارد کردن از کلیپ‌بورد» را بزنید.\n\n"
        . "<code>" . htmlspecialchars($link) . "</code>\n\n"
        . "🔒 این لینک رمزنگاری شده و فقط در Happ کار می‌کند.",
        json_encode(['inline_keyboard' => [[['text' => '⬇️ نصب Happ از App Store', 'url' => 'https://apps.apple.com/app/happ-proxy-utility/id6504287215']]]]), 'HTML');
    exit;
}

/** owner: someone wrote in the in-app support chat */
function app_chat_notify_owner($acc, $text)
{
    $adm = $GLOBALS['admin'] ?? '';
    if ($adm) app_tg($adm, "💬 <b>پیام پشتیبانی از برنامه</b>\n👤 " . htmlspecialchars($acc['username']) . "\n\n" . htmlspecialchars(mb_substr($text, 0, 800)) . "\n\nپاسخ: پنل برنامه ← پشتیبانی");
}

/** queue a background job (settings/app_jobs.php) and start the worker */
function app_job_kick(array $job)
{
    $f = app_files_dir() . '/jobs.json';
    $jobs = is_file($f) ? (json_decode((string)file_get_contents($f), true) ?: []) : [];
    $jobs[] = $job; file_put_contents($f, json_encode($jobs));
    $php = PHP_BINDIR . '/php'; if (!is_executable($php)) $php = '/usr/bin/php';
    if (!function_exists('exec') || !is_executable($php)) return false;
    $ini = ''; if (($v = ini_get('mysqli.default_socket')) !== false && $v !== '') $ini = ' -d ' . escapeshellarg("mysqli.default_socket=$v");
    $env = getenv('OVERAL_CONFIG') ? 'OVERAL_CONFIG=' . escapeshellarg(getenv('OVERAL_CONFIG')) . ' ' : '';
    exec($env . 'nohup ' . escapeshellarg($php) . $ini . ' ' . escapeshellarg(realpath(__DIR__ . '/../core/cron_job.php')) . ' ' . (int)OVERAL_TENANT_ID . ' settings/app_jobs.php > /dev/null 2>&1 &', $o, $code);
    return $code === 0;
}


/* ---------------------------------------------------------------- v66: renewing from inside the app
 * The app talks to the bot's own renewal flow (the same one the Telegram mini app uses): the bot's replies are
 * recorded instead of sent, and the app shows them. Payment is the bot's (OverPay, wallet…), so delivery and the
 * owner's sale report are exactly those of the bot; app_renew remembers which payments came from the app. */
function app_renew_on()
{
    return (int)app_cfg()['renew_on'] === 1 && (($GLOBALS['botState']['renewAccountState'] ?? 'on') === 'on');
}
function app_bot_dispatch($uid, $cb, $photo = null)
{
    global $botUrl;
    $u = ov_q("SELECT * FROM users WHERE userid=?", 's', (string)$uid); $u = $u[0] ?? null;
    if (!$u) return null;
    $from = ['id' => (int)$uid, 'is_bot' => false, 'first_name' => (string)($u['name'] ?? ''), 'username' => ltrim((string)($u['username'] ?? ''), '@')];
    $chat = ['id' => (int)$uid, 'type' => 'private', 'first_name' => $from['first_name']];
    $upd = ['update_id' => random_int(1, 2000000000), 'callback_query' => ['id' => 'ovapp' . random_int(1, 1e9), 'from' => $from, 'chat_instance' => '0', 'data' => (string)$cb,
        'message' => ['message_id' => 0, 'chat' => $chat, 'date' => time(), 'text' => '.']]];
    // v75: a receipt photo sent from the app goes through the bot like one sent in Telegram
    if ($photo !== null) $upd = ['update_id' => $upd['update_id'], 'message' => ['message_id' => 0, 'from' => $from, 'chat' => $chat, 'date' => time(), 'photo' => [['file_id' => (string)$photo, 'file_unique_id' => 'app', 'width' => 1280, 'height' => 1280]]]];
    $url = $botUrl . 'bot.php';
    $send = function ($resolve) use ($url, $upd) {
        $ch = curl_init($url);
        $o = [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($upd, JSON_UNESCAPED_UNICODE), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 90, CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'X-Telegram-Bot-Api-Secret-Token: ' . $GLOBALS['__overalTenant']['webhook_secret'], 'X-Overal-Mini: capture']];
        if ($resolve) {
            $h = parse_url($url, PHP_URL_HOST); $port = parse_url($url, PHP_URL_PORT) ?: (parse_url($url, PHP_URL_SCHEME) === 'https' ? 443 : 80);
            if ($h && !filter_var($h, FILTER_VALIDATE_IP)) $o[CURLOPT_RESOLVE] = ["$h:$port:127.0.0.1"];
        }
        curl_setopt_array($ch, $o);
        $r = curl_exec($ch); $code = curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
        return ($r !== false && $code === 200) ? $r : null;
    };
    $r = $send(true);
    if ($r === null) $r = $send(false);
    if ($r === null || ($i = strrpos($r, "<<OVMINI>>")) === false) return null;
    $j = json_decode(substr($r, $i + 10), true);
    return is_array($j) ? $j : null;
}
/** The bot's replies as the app shows them: [messages, offered callbacks] */
function app_bot_view(array $log, $rich = false)
{
    $msgs = []; $cbs = [];
    foreach ($log as $r) {
        if (isset($r['alert'])) { $msgs[] = ['text' => trim(strip_tags($r['alert'])), 'buttons' => [], 'alert' => true]; continue; }
        $btn = [];
        $km = is_string($r['kb'] ?? null) ? json_decode($r['kb'], true) : null;
        foreach ((array)($km['inline_keyboard'] ?? []) as $row) foreach ((array)$row as $b) {
            $t = trim((string)($b['text'] ?? ''));
            if (isset($b['callback_data'])) {
                $d = (string)$b['callback_data'];
                // navigation of the bot, and receipts that need a photo sent in Telegram, are left to the bot itself
                if (preg_match('/^(mainMenu|overalch|dontsendanymore|selectCategory|selectServer|buySubscription|agentOneBuy|agentMuchBuy|myInfo|mySubscriptions|backplan|orderDetails|payWithTronWallet|payWithWeSwap)/', $d)) continue;
                // v75: card to card works in the app too (the receipt photo is sent from the app)
                $card = (bool)preg_match('/^pay(Renew)?WithCartToCart/', $d);
                if ($card && !$rich) continue;   // older app builds cannot send the receipt photo
                $btn[] = ['t' => $t, 'cb' => $d] + ($card ? ['card' => true] : []); $cbs[] = $d;
            } elseif (isset($b['url'])) $btn[] = ['t' => $t, 'url' => (string)$b['url']];
            elseif ($rich && isset($b['copy_text']['text'])) $btn[] = ['t' => $t, 'copy' => (string)$b['copy_text']['text']];   // v75
        }
        $txt = trim(html_entity_decode(strip_tags(preg_replace('~<br\s*/?>~i', "\n", (string)$r['text'])), ENT_QUOTES, 'UTF-8'));
        if ($txt === '' && !$btn) continue;
        $msgs[] = ['text' => $txt, 'buttons' => $btn];
    }
    return [$msgs, $cbs];
}
