<?php
/**
 * v49: how the mini app looks — set by the owner in the web panel («ظاهر مینی‌اپ»), stored as the tenant setting MINI_UI.
 * Pure functions only: the web panel and the bot side both include this file.
 */

/** Ready colour sets: [name, dark background, accent 1, accent 2]. */
const OV_MINI_THEMES = [
    'christmas'=> ['کریسمس', '#071D21', '#13B785', '#F45061'],
    'nowruz'=> ['نوروز', '#071D24', '#00BBA7', '#F5AC45'],
    'valentine'=> ['ولنتاین', '#210D24', '#EC3974', '#B769F3'],
    'smile'    => ['SmileXray', '#0C0819', '#9044FF', '#FF881F'],
    'orbit'    => ['شب بنفش',     '#0F1230', '#8B6CFF', '#2FE0D0'],
    'ocean'    => ['اقیانوس',      '#06182C', '#2F80FF', '#22D3EE'],
    'emerald'  => ['زمرد',         '#05201A', '#10B981', '#A3E635'],
    'gold'     => ['طلایی',        '#1A1408', '#F5B83D', '#FF7A45'],
    'rose'     => ['رز',           '#200B1A', '#FF4D8D', '#B46CFF'],
    'mono'     => ['گرافیتی',      '#121318', '#E8E9F0', '#8F94A8'],
    // v75: more, like the app's themes
    'aurora'   => ['شفق قطبی',     '#071A1F', '#34E5B0', '#7B6CFF'],
    'sunset'   => ['غروب',         '#1E0E12', '#FF7A59', '#FFC145'],
    'neon'     => ['نئون',         '#0A0A14', '#00F0FF', '#FF2BD6'],
    'royal'    => ['سلطنتی',       '#0C0F24', '#4F6BFF', '#F5C451'],
    'mint'     => ['نعنایی',       '#08201C', '#2EE6A8', '#5CC8FF'],
    'cherry'   => ['گیلاسی',       '#1C0810', '#FF3D6E', '#FF9F43'],
    'arctic'   => ['یخی',          '#0B1622', '#9AD7FF', '#E0F4FF'],
    'lava'     => ['آتشفشان',      '#160806', '#FF4D1F', '#FFB020'],
    'forest'   => ['جنگل',         '#0B160C', '#7BD957', '#E2C044'],
    'coffee'   => ['قهوه',         '#17110D', '#C8956D', '#F2D3A1'],
];

/** v75: background, card and corner styles */
const OV_MINI_BGFX = ['glow' => 'هاله رنگی', 'mesh' => 'گرادیان مش', 'aurora' => 'شفق متحرک', 'blobs' => 'حباب‌های رنگی متحرک', 'nebula' => 'سحابی چرخان',
    'waves' => 'موج نور', 'grid' => 'شبکه', 'stars' => 'ستاره‌ها', 'plain' => 'ساده'];
/** v75: light effects (any number of them) */
const OV_MINI_FX = ['border' => 'نور چرخان دور قاب‌ها', 'shine' => 'برق عبوری روی کارت‌ها', 'neon' => 'درخشش نئونی کارت‌ها', 'pulse' => 'تپش نوری دکمه‌ها',
    'float' => 'ذرات نور شناور', 'glint' => 'درخشش عددها و عنوان‌ها'];
const OV_MINI_CARDS = ['glass' => 'شیشه‌ای', 'solid' => 'توپر', 'outline' => 'خطی'];
const OV_MINI_RADIUS = ['round' => 'خیلی گرد', 'soft' => 'گرد', 'sharp' => 'کم‌گرد'];

/** Icons the owner may change: key => [label, default emoji]. */
const OV_MINI_ICONS = [
    'buy' => ['خرید سرویس', '🛒'], 'charge' => ['شارژ کیف پول', '💰'], 'test' => ['تست رایگان', '🎁'], 'support' => ['پشتیبانی', '💬'],
    'services' => ['سرویس‌ها', '📡'], 'guide' => ['آموزش اتصال', '📱'], 'channel' => ['کانال', '📢'], 'renew' => ['تمدید', '♻️'],
    'volume' => ['افزایش حجم', '🔋'], 'day' => ['افزایش زمان', '⏰'], 'pay_wallet' => ['پرداخت با کیف پول', '👛'], 'pay_card' => ['کارت به کارت', '💳'],
    'pay_online' => ['درگاه آنلاین', '🏦'], 'pay_crypto' => ['ارز دیجیتال', '💎'], 'pay_stars' => ['استارز تلگرام', '⭐️'], 'empty' => ['بدون سرویس', '🛰'], 'invite' => ['دعوت دوستان', '🤝'],
];

/** v76: texts of the mini app's buttons and titles the owner may change: key => [group, label, default] */
const OV_MINI_TEXTS = [
    'tab_home' => ['نوار پایین', 'خانه', 'خانه'], 'tab_svc' => ['نوار پایین', 'سرویس‌ها', 'سرویس‌ها'], 'tab_buy' => ['نوار پایین', 'خرید', 'خرید'],
    'tab_wal' => ['نوار پایین', 'کیف پول', 'کیف پول'], 'tab_sup' => ['نوار پایین', 'پشتیبانی', 'پشتیبانی'],
    'q_buy' => ['دسترسی سریع', 'خرید', 'خرید'], 'q_charge' => ['دسترسی سریع', 'شارژ', 'شارژ'], 'q_test' => ['دسترسی سریع', 'تست رایگان', 'تست رایگان'],
    'q_invite' => ['دسترسی سریع', 'دعوت دوستان', 'دعوت دوستان'], 'q_guide' => ['دسترسی سریع', 'آموزش', 'آموزش'], 'q_support' => ['دسترسی سریع', 'پشتیبانی', 'پشتیبانی'],
    'q_channel' => ['دسترسی سریع', 'کانال', 'کانال'], 'q_services' => ['دسترسی سریع', 'سرویس‌ها', 'سرویس‌ها'],
    'h_quick' => ['عنوان‌ها', 'عنوان دسترسی سریع', 'دسترسی سریع'], 'h_mysvc' => ['عنوان‌ها', 'عنوان سرویس‌های من (خانه)', 'سرویس‌های من'],
    'h_configs' => ['عنوان‌ها', 'عنوان صفحه سرویس‌ها', 'کانفیگ‌های من'], 'h_amazing' => ['عنوان‌ها', 'عنوان پیشنهاد شگفت‌انگیز', '⚡️ پیشنهاد شگفت‌انگیز'],
    'b_copy' => ['دکمه‌های سرویس', 'کپی لینک', 'کپی لینک'], 'b_details' => ['دکمه‌های سرویس', 'جزئیات', 'جزئیات'], 'b_renew' => ['دکمه‌های سرویس', 'تمدید', 'تمدید'],
    'b_renew_svc' => ['دکمه‌های سرویس', 'تمدید سرویس (تمام‌شده)', 'تمدید سرویس'], 'b_vol' => ['دکمه‌های سرویس', 'افزایش حجم', 'افزایش حجم'],
    'b_day' => ['دکمه‌های سرویس', 'افزایش زمان', 'افزایش زمان'], 'b_sub' => ['دکمه‌های سرویس', 'کپی لینک ساب', 'کپی لینک ساب'], 'b_qr' => ['دکمه‌های سرویس', 'QR کد', 'QR کد'],
    'b_guide' => ['دکمه‌های سرویس', 'آموزش اتصال', 'آموزش اتصال'],
    'b_buy_svc' => ['خرید و پرداخت', 'خرید سرویس', 'خرید سرویس'], 'b_test' => ['خرید و پرداخت', 'تست رایگان', 'تست رایگان'], 'b_fast' => ['خرید و پرداخت', 'خرید سریع', 'خرید سریع'],
    'b_continue' => ['خرید و پرداخت', 'ادامه خرید', 'ادامه خرید'], 'b_charge' => ['خرید و پرداخت', 'ادامه شارژ', 'ادامه شارژ'],
    'b_support_msg' => ['پشتیبانی و دعوت', 'پیام به پشتیبانی', 'پیام به پشتیبانی'], 'b_invite_send' => ['پشتیبانی و دعوت', 'فرستادن برای دوستان', '📨 فرستادن برای دوستان'],
];

/** Sections that can be hidden. */
const OV_MINI_SHOW = ['notice' => 'نوار اطلاعیه', 'banner' => 'بنرها', 'status' => 'کارت وضعیت سرویس', 'quick' => 'میان‌برها',
    'featured' => 'پیشنهاد ویژه', 'test' => 'دکمه تست رایگان', 'faq' => 'سؤال‌های متداول', 'confetti' => 'انیمیشن بعد از خرید'];

/** Where a banner can lead. */
const OV_MINI_ACTS = ['buy' => 'صفحه خرید', 'srv' => 'یک لوکیشن (آیدی سرور)', 'wallet' => 'شارژ کیف پول', 'test' => 'تست رایگان', 'url' => 'لینک دلخواه', 'none' => 'هیچ‌جا'];

function ov_mini_ui_defaults()
{
    $icons = [];
    foreach (OV_MINI_ICONS as $k => [, $e]) $icons[$k] = $e;
    return ['name' => '', 'tagline' => 'اینترنت آزاد، سریع و پایدار', 'logo' => '', 'theme' => 'smile', 'c1' => '#9044FF', 'c2' => '#FF881F',
        'mode' => 'dark', 'notice' => '', 'welcome' => '', 'banners' => [], 'icons' => $icons, 'show' => array_fill_keys(array_keys(OV_MINI_SHOW), 1),
        'faq' => [], 'channel' => 'https://t.me/SmileXray', 'support' => 'https://t.me/SmileC0der', 'featured' => 0, 'bgfx' => 'glow', 'cards' => 'glass', 'radius' => 'round', 'texts' => [], 'fx' => ['border' => 1, 'shine' => 1, 'neon' => 0, 'pulse' => 1, 'float' => 0, 'glint' => 0]];
}

/** Saved config merged over the defaults, every field checked. */
function ov_mini_ui(array $saved)
{
    $d = ov_mini_ui_defaults();
    $c = array_merge($d, array_intersect_key($saved, $d));
    foreach (['name' => 40, 'tagline' => 80, 'notice' => 160, 'welcome' => 200, 'channel' => 120, 'support' => 120] as $k => $n) $c[$k] = mb_substr(trim(strip_tags((string)$c[$k])), 0, $n);
    if (!isset(OV_MINI_THEMES[$c['theme']]) && $c['theme'] !== 'custom') $c['theme'] = 'orbit';
    foreach (['c1', 'c2'] as $k) if (!preg_match('/^#[0-9a-f]{6}$/i', (string)$c[$k])) $c[$k] = $d[$k];
    if (!in_array($c['mode'], ['auto', 'dark', 'light'], true)) $c['mode'] = 'auto';
    if (!isset(OV_MINI_BGFX[$c['bgfx']])) $c['bgfx'] = 'glow';
    if (!isset(OV_MINI_CARDS[$c['cards']])) $c['cards'] = 'glass';
    if (!isset(OV_MINI_RADIUS[$c['radius']])) $c['radius'] = 'round';
    $tx = is_array($c['texts']) ? $c['texts'] : [];
    $c['texts'] = [];
    foreach (OV_MINI_TEXTS as $k => $_) { $v = mb_substr(trim(strip_tags((string)($tx[$k] ?? ''))), 0, 40); if ($v !== '') $c['texts'][$k] = $v; }
    $fx = is_array($c['fx']) ? $c['fx'] : [];
    $c['fx'] = [];
    foreach (OV_MINI_FX as $k => $_) $c['fx'][$k] = array_key_exists($k, $fx) ? (int)!empty($fx[$k]) : (int)$d['fx'][$k];
    $c['logo'] = ov_mini_file_ok($c['logo']) ? $c['logo'] : '';
    $icons = is_array($c['icons']) ? $c['icons'] : [];
    $c['icons'] = [];
    foreach (OV_MINI_ICONS as $k => [, $e]) { $v = trim((string)($icons[$k] ?? '')); $c['icons'][$k] = $v === '' || (strpos($v, 'img:') === 0 && !ov_mini_file_ok(substr($v, 4))) ? $e : mb_substr($v, 0, 60); }
    $show = is_array($c['show']) ? $c['show'] : [];
    $c['show'] = [];
    foreach (OV_MINI_SHOW as $k => $_) $c['show'][$k] = array_key_exists($k, $show) ? (int)!empty($show[$k]) : 1;
    $c['banners'] = array_values(array_filter(array_map(function ($b) {
        if (!is_array($b) || !ov_mini_file_ok($b['img'] ?? '')) return null;
        $act = isset(OV_MINI_ACTS[$b['act'] ?? '']) ? $b['act'] : 'none';
        return ['img' => $b['img'], 'title' => mb_substr(trim(strip_tags((string)($b['title'] ?? ''))), 0, 60), 'sub' => mb_substr(trim(strip_tags((string)($b['sub'] ?? ''))), 0, 90),
            'act' => $act, 'val' => mb_substr(trim((string)($b['val'] ?? '')), 0, 300)];
    }, (array)$c['banners'])));
    $c['faq'] = array_values(array_filter(array_map(function ($f) {
        if (!is_array($f) || trim((string)($f['q'] ?? '')) === '') return null;
        return ['q' => mb_substr(trim(strip_tags((string)$f['q'])), 0, 120), 'a' => mb_substr(trim(strip_tags((string)($f['a'] ?? ''))), 0, 1200)];
    }, (array)$c['faq'])));
    $c['featured'] = (int)$c['featured'];
    return $c;
}

/** [bg, c1, c2] of the chosen theme. */
function ov_mini_colors(array $c)
{
    if ($c['theme'] === 'custom') {
        // a deep background tinted by the first colour
        $h = hexdec(substr($c['c1'], 1));
        $r = (int)(((($h >> 16) & 255) * .12)) + 8; $g = (int)(((($h >> 8) & 255) * .12)) + 8; $b = (int)((($h & 255) * .12)) + 14;
        return [sprintf('#%02X%02X%02X', $r, $g, $b), strtoupper($c['c1']), strtoupper($c['c2'])];
    }
    $t = OV_MINI_THEMES[$c['theme']];
    return [$t[1], $t[2], $t[3]];
}

/** Uploaded pictures live in <tenant data>/mini/ and are served by settings/miniapp.php?img=… */
function ov_mini_file_ok($f)
{
    return is_string($f) && preg_match('/^[a-z0-9][a-z0-9-]{2,60}\.(png|jpe?g|webp|gif)$/', $f);
}
