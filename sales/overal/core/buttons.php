<?php
/**
 * Premium (custom) emoji and colours for the bot's inline buttons.
 *
 * Telegram Bot API, InlineKeyboardButton:
 *   style                 "primary" (blue) | "success" (green) | "danger" (red); omitted = app default
 *   icon_custom_emoji_id  custom emoji shown before the text. Works when the bot's owner has
 *                         Telegram Premium (or the bot bought extra usernames on Fragment).
 * When Telegram refuses a decorated keyboard, the message is sent again without the
 * premium emoji (then without colours), so the bot never stops answering.
 */

/** Main menu buttons that can be styled and arranged: callback_data => [text key in settings/values.php, fallback label, bot setting that shows it]. */
const BTN_MENU_DEF = [
    'requestAgency'      => ['request_agency', '🤝 درخواست نمایندگی', 'agencyState'],
    'mySubscriptions'    => ['my_subscriptions', '📦 کانفیگ‌های من', ''],
    'buySubscription'    => ['buy_subscriptions', '🛒 خرید کانفیگ', 'sellState'],
    'getTestAccount'     => ['test_account', '🎁 اکانت تست رایگان', 'testAccount'],
    'increaseMyWallet'   => ['sharj', '💳 شارژ کیف پول', ''],
    'inviteFriends'      => ['invite_friends', '🎉 دعوت دوستان', ''],
    'myInfo'             => ['my_info', '👤 حساب کاربری', ''],
    'availableServers'   => ['shared_existence', '🌍 موجودی سرورها', 'sharedExistence'],
    'availableServers2'  => ['individual_existence', '🌐 موجودی اختصاصی', 'individualExistence'],
    'reciveApplications' => ['application_links', '📲 آموزش و نرم‌افزارها', ''],
    'supportSection'     => ['my_tickets', '🎧 پشتیبانی', ''],
    'showUUIDLeft'       => ['search_config', '🔍 مشخصات کانفیگ', 'searchState'],
    'agencySettings'     => ['agency_setting', '🤝 پنل نمایندگی', 'agent'],
    'agentOneBuy'        => ['agent_one_buy', '➕ خرید تکی', 'agent'],
    'agentMuchBuy'       => ['agent_much_buy', '📦 خرید عمده', 'agent'],
    'agentConfigsList'   => ['my_subscriptions', '📦 کانفیگ‌های من', 'agent'],
];
/** Default rows of the main menu (as the bot builds them when every option is on). */
const BTN_MENU_ROWS = [
    ['requestAgency'], ['mySubscriptions', 'buySubscription'], ['getTestAccount'], ['increaseMyWallet'],
    ['inviteFriends', 'myInfo'], ['availableServers', 'availableServers2'], ['reciveApplications', 'supportSection'], ['showUUIDLeft'],
];
/** callback_data => label, for every main-menu button that can be styled. */
const BTN_MENU = [
    'buySubscription'   => '🛒 خرید کانفیگ',
    'mySubscriptions'   => '📦 کانفیگ‌های من',
    'getTestAccount'    => '🎁 اکانت تست رایگان',
    'increaseMyWallet'  => '💳 شارژ کیف پول',
    'inviteFriends'     => '🎉 دعوت دوستان',
    'myInfo'            => '👤 حساب کاربری',
    'availableServers'  => '🌍 موجودی سرورها',
    'availableServers2' => '🌐 موجودی اختصاصی',
    'reciveApplications' => '📲 آموزش و نرم‌افزارها',
    'supportSection'    => '🎧 پشتیبانی',
    'showUUIDLeft'      => '🔍 مشخصات کانفیگ',
    'requestAgency'     => '🤝 درخواست نمایندگی',
    'agencySettings'    => '🤝 پنل نمایندگی',
    'agentOneBuy'       => '➕ خرید تکی',
    'agentMuchBuy'      => '📦 خرید عمده',
    'agentConfigsList'  => '📦 کانفیگ‌های من (نماینده)',
    'managePanel'       => '⚙️ مدیریت ربات',
];
const BTN_STYLES = ['' => 'پیش‌فرض', 'primary' => 'آبی', 'success' => 'سبز', 'danger' => 'قرمز'];

/** Which styling key a button belongs to (by its callback data). */
function btn_key($cb)
{
    if (isset(BTN_MENU[$cb])) return 'menu:' . $cb;
    if (preg_match('/^showMainButtonAns(\d+)$/', $cb, $m)) return 'menu:' . $cb;
    if (preg_match('/^selectServer(\d+)_/', $cb, $m)) return 'srv:' . $m[1];
    if (preg_match('/^selectCategory(\d+)_/', $cb, $m)) return 'cat:' . $m[1];
    if (preg_match('/^selectPlan(\d+)_/', $cb, $m)) return 'plan:' . $m[1];
    return null;
}

function btn_rows($connection)
{
    static $rows = null;
    if ($rows !== null) return $rows;
    $rows = [];
    $r = @$connection->query("SELECT * FROM `button_styles`");
    while ($r && ($x = $r->fetch_assoc())) $rows[$x['bkey']] = $x;
    return $rows;
}

/** Strip emoji (incl. flags) from the start of a label; the premium emoji replaces it. */
function btn_strip_lead($text)
{
    $t = preg_replace('/^(?:[\x{1F1E6}-\x{1F1FF}]{2}|[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}\x{2B00}-\x{2BFF}\x{2190}-\x{21FF}\x{2300}-\x{23FF}]\x{FE0F}?(?:\x{200D}[\x{1F000}-\x{1FAFF}\x{2600}-\x{27BF}]\x{FE0F}?)*|[\x{FE0F}\x{200D}\s|])+/u', '', (string)$text);
    return $t === '' || $t === null ? $text : $t;
}

/**
 * Decorate an inline keyboard (JSON string). $level: 2 = emoji + colour, 1 = colour only, 0 = none.
 * Returns [json, changed].
 */
function btn_decorate($markup, $connection, $level = 2)
{
    if ($level <= 0 || !is_string($markup) || strpos($markup, 'inline_keyboard') === false) return [$markup, false];
    $rows = btn_rows($connection);
    if (!$rows) return [$markup, false];
    $kb = json_decode($markup, true);
    if (empty($kb['inline_keyboard']) || !is_array($kb['inline_keyboard'])) return [$markup, false];
    $changed = false;
    foreach ($kb['inline_keyboard'] as &$line) {
        if (!is_array($line)) continue;
        foreach ($line as &$b) {
            $k = isset($b['callback_data']) ? btn_key((string)$b['callback_data']) : null;
            if (!$k || empty($rows[$k])) continue;
            // "back" buttons reuse the menu's callbacks: they keep the plain look
            if (preg_match('/منوی اصلی|بازگشت|برگشت|🔙|⤵️/u', (string)($b['text'] ?? ''))) continue;
            $s = $rows[$k];
            if ($s['style'] !== '' && isset(BTN_STYLES[$s['style']])) { $b['style'] = $s['style']; $changed = true; }
            if ($level >= 2 && $s['emoji_id'] !== '') {
                $b['icon_custom_emoji_id'] = $s['emoji_id'];
                $b['text'] = btn_strip_lead($b['text'] ?? '');
                $changed = true;
            }
        }
        unset($b);
    }
    unset($line);
    return $changed ? [json_encode($kb, JSON_UNESCAPED_UNICODE), true] : [$markup, false];
}

/** Remembered fallback level for this bot (premium emoji refused → colours only for a while). */
function btn_level_file() { return defined('OVERAL_DATA') ? OVERAL_DATA . '/buttons-level.json' : null; }
function btn_level()
{
    $f = btn_level_file();
    if (!$f || !is_readable($f)) return 2;
    $d = json_decode((string)file_get_contents($f), true);
    return ($d['until'] ?? 0) > time() ? (int)$d['level'] : 2;
}
function btn_level_set($level)
{
    if ($f = btn_level_file()) @file_put_contents($f, json_encode(['level' => $level, 'until' => time() + 6 * 3600]));
}

/** Custom emoji info from Telegram (fallback emoji, thumbnail file id). */
function btn_emoji_info($tenant, $id)
{
    $r = tg($tenant['bot_token'], 'getCustomEmojiStickers', ['custom_emoji_ids' => json_encode([(string)$id])]);
    return !empty($r['ok']) && !empty($r['result'][0]) ? $r['result'][0] : null;
}

/** Path of a cached preview image of a custom emoji, downloading it once. */
function btn_emoji_preview($tenant, $id)
{
    $dir = tenant_data_dir($tenant['id']) . '/emoji';
    if (!is_dir($dir)) @mkdir($dir, 0750, true);
    foreach (['webp', 'png', 'jpg'] as $ext) if (is_file("$dir/$id.$ext")) return "$dir/$id.$ext";
    $info = btn_emoji_info($tenant, $id);
    $fid = $info['thumbnail']['file_id'] ?? (!empty($info['is_animated']) || !empty($info['is_video']) ? null : ($info['file_id'] ?? null));
    if (!$fid) return null;
    $f = tg($tenant['bot_token'], 'getFile', ['file_id' => $fid]);
    $path = $f['result']['file_path'] ?? '';
    if ($path === '') return null;
    $api = rtrim(overal_conf('telegram_api') ?: 'https://api.telegram.org', '/');
    $ch = curl_init("{$api}/file/bot{$tenant['bot_token']}/{$path}");
    sxTelegramCurl($ch);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15]);
    $data = curl_exec($ch);
    curl_close($ch);
    if (!is_string($data) || strlen($data) < 20 || strlen($data) > 512000) return null;
    $ext = substr($data, 0, 4) === "\x89PNG" ? 'png' : (substr($data, 0, 3) === "\xFF\xD8\xFF" ? 'jpg' : 'webp');
    file_put_contents("$dir/$id.$ext", $data);
    return "$dir/$id.$ext";
}
