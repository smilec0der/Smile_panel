<?php
/**
 * The /start (welcome) message a bot owner writes in the web panel.
 * Stored in the bot's `setting` table as START_MSG: {"text": telegram-HTML, "media": {"type": photo|video, "file": path, "file_id": id}}.
 * Variables: {name} {username} {id} {wallet} {bot}
 */
const WELCOME_TAGS = ['b', 'strong', 'i', 'em', 'u', 'ins', 's', 'strike', 'del', 'code', 'pre', 'a', 'tg-spoiler', 'blockquote', 'tg-emoji'];
const WELCOME_VARS = ['{name}' => 'نام کاربر', '{username}' => 'یوزرنیم', '{id}' => 'آیدی عددی', '{wallet}' => 'موجودی کیف پول', '{bot}' => 'نام ربات'];

/** Keep only the HTML Telegram understands (and only its allowed attributes). */
function welcome_clean($html)
{
    $html = str_replace(["\r\n", "\r"], "\n", (string)$html);
    $html = preg_replace('#<br\s*/?>#i', "\n", $html);
    $allowed = '<' . implode('><', WELCOME_TAGS) . '>';
    $html = strip_tags($html, $allowed);
    $html = preg_replace_callback('#<(/?)([a-z-]+)([^>]*)>#i', function ($m) {
        $tag = strtolower($m[2]);
        if ($m[1] === '/') return "</$tag>";
        if ($tag === 'a' && preg_match('#href\s*=\s*["\']([^"\']+)["\']#i', $m[3], $h) && preg_match('#^(https?://|tg://)#i', $h[1])) return '<a href="' . htmlspecialchars($h[1], ENT_QUOTES) . '">';
        if ($tag === 'tg-emoji' && preg_match('#emoji-id\s*=\s*["\']?(\d{5,25})#i', $m[3], $h)) return '<tg-emoji emoji-id="' . $h[1] . '">';
        if ($tag === 'a') return '<a href="https://t.me">';
        if ($tag === 'tg-emoji') return '';
        if ($tag === 'blockquote' && stripos($m[3], 'expandable') !== false) return '<blockquote expandable>';
        return "<$tag>";
    }, $html);
    // stray < and > that are not tags would break Telegram's parser
    $parts = preg_split('#(</?(?:' . implode('|', array_map('preg_quote', WELCOME_TAGS)) . ')(?:\s[^>]*)?>)#i', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    $out = '';
    foreach ($parts as $i => $p) $out .= $i % 2 ? $p : str_replace(['<', '>'], ['&lt;', '&gt;'], preg_replace('/&(?!(?:amp|lt|gt|quot|#\d+);)/', '&amp;', $p));
    return trim($out);
}

/** Fill in the variables for one user (values are escaped). */
function welcome_fill($html, array $u, $botName = '')
{
    $map = [
        '{name}' => htmlspecialchars((string)($u['name'] ?? ''), ENT_QUOTES),
        '{username}' => !empty($u['username']) && trim($u['username']) !== 'ندارد' ? '@' . htmlspecialchars(trim($u['username']), ENT_QUOTES) : '—',
        '{id}' => (string)($u['userid'] ?? ''),
        '{wallet}' => number_format((float)($u['wallet'] ?? 0)) . ' تومان',
        '{bot}' => htmlspecialchars((string)$botName, ENT_QUOTES),
    ];
    return strtr($html, $map);
}

/** Plain text of the default message as safe HTML. */
function welcome_default_html($plain) { return htmlspecialchars((string)$plain, ENT_NOQUOTES); }

/** Send a photo/video from a local file (multipart). Returns Telegram's answer as array. */
function welcome_send_file($token, $chatId, $type, $file, $caption = '', $markup = null)
{
    $api = rtrim(overal_conf('telegram_api') ?: 'https://api.telegram.org', '/');
    $method = $type === 'video' ? 'sendVideo' : 'sendPhoto';
    $post = ['chat_id' => $chatId, $type => new CURLFile($file)];
    if ($caption !== '') { $post['caption'] = $caption; $post['parse_mode'] = 'HTML'; }
    if ($markup) $post['reply_markup'] = $markup;
    $ch = curl_init("$api/bot$token/$method");
    sxTelegramCurl($ch);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_POSTFIELDS => $post, CURLOPT_TIMEOUT => 60, CURLOPT_CONNECTTIMEOUT => 10]);
    $r = json_decode((string)curl_exec($ch), true);
    curl_close($ch);
    return is_array($r) ? $r : ['ok' => false, 'description' => 'no answer'];
}

/** file_id of the media that Telegram returned. */
function welcome_file_id($res, $type)
{
    if (empty($res['ok'])) return null;
    $m = $res['result'];
    if ($type === 'video') return $m['video']['file_id'] ?? ($m['animation']['file_id'] ?? null);
    $ph = $m['photo'] ?? [];
    return $ph ? end($ph)['file_id'] : null;
}
