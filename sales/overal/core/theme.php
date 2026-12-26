<?php
/**
 * Panel colour themes. Each person picks a colour and dark / light / automatic;
 * the choice is kept in a cookie and in the database so it follows them.
 * The colours themselves live in admin/themes.css.
 */
const OV_THEMES = [
    'overpanel' => ['Over-Panel', '#e2be5b', '#f7e3a1', 'Over-Panel'],
    'opay'   => ['OverPay',  '#7b5cff', '#a48bff', 'OverPay'],
    'teal'   => ['فیروزه‌ای', '#2dd4bf', '#22d3ee', 'Teal'],
    'blue'   => ['آبی',       '#60a5fa', '#818cf8', 'Blue'],
    'green'  => ['سبز',       '#4ade80', '#a3e635', 'Green'],
    'red'    => ['قرمز',      '#ff5a6e', '#ff9e5e', 'Red'],
    'purple' => ['بنفش',      '#a78bfa', '#f472b6', 'Purple'],
    'gold'   => ['طلایی',     '#fbbf24', '#fb923c', 'Gold'],
    'mono'   => ['سفید',      '#e5e7eb', '#94a3b8', 'White'],
];
const OV_MODES = ['dark' => 'تیره', 'light' => 'روشن', 'auto' => 'خودکار'];
const OV_MODES_EN = ['dark' => 'Dark', 'light' => 'Light', 'auto' => 'Auto'];

/** Picker text in the panel language (kept away from the page translator). */
function ov_tl($fa, $en) { return ov_en() ? ov_protect(ov_x($en)) : $fa; }

/** Current theme as [colour, mode]; pass a stored "colour.mode" string to set it. */
function ov_theme($set = null)
{
    static $cur = ['overpanel', 'dark'];
    if ($set !== null) {
        [$c, $m] = array_pad(explode('.', (string)$set, 2), 2, '');
        $cur = [isset(OV_THEMES[$c]) ? $c : 'overpanel', isset(OV_MODES[$m]) ? $m : 'dark'];
    }
    return $cur;
}

/** Pick the theme from the stored value, falling back to the cookie. */
function ov_theme_init($stored)
{
    ov_theme($stored !== null && $stored !== '' ? $stored : ($_COOKIE['ovtheme'] ?? ''));
}

/** ?settheme=red&tmode=light — remember it; answers 204 to the page's own fetch. */
function ov_handle_theme_switch(callable $save)
{
    if (!isset($_GET['settheme']) && !isset($_GET['tmode'])) return;
    [$c, $m] = ov_theme();
    if (isset($_GET['settheme']) && isset(OV_THEMES[$_GET['settheme']])) $c = $_GET['settheme'];
    if (isset($_GET['tmode']) && isset(OV_MODES[$_GET['tmode']])) $m = $_GET['tmode'];
    $v = "$c.$m";
    ov_theme($v);
    setcookie('ovtheme', $v, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    $save($v);
    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) { http_response_code(204); exit; }
    $q = $_GET; unset($q['settheme'], $q['tmode']);
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . ($q ? '?' . http_build_query($q) : ''));
    exit;
}

/** Attributes for <html>, plus the tiny script that resolves "automatic" before the page paints. */
function ov_theme_html_attrs()
{
    [$c, $m] = ov_theme();
    return ' data-theme="' . $c . '" data-pref="' . $m . '" data-mode="' . ($m === 'light' ? 'light' : 'dark') . '"';
}
function ov_theme_head()
{
    return '<script>(function(d){var q=matchMedia("(prefers-color-scheme: light)");function f(){if(d.dataset.pref==="auto")d.dataset.mode=q.matches?"light":"dark";}f();q.addEventListener&&q.addEventListener("change",f);window.__thmResolve=f;})(document.documentElement);</script>';
}

/** Palette button with its pop-over (colours + dark / light / automatic). */
function ov_theme_picker_html($where = 'top')
{
    [$cur, $mode] = ov_theme();
    $ico = '<svg viewBox="0 0 24 24" width="19" height="19" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3a9 9 0 1 0 0 18c1.1 0 1.8-.9 1.8-1.9 0-.5-.2-.9-.5-1.3-.3-.3-.5-.8-.5-1.3 0-1 .8-1.8 1.9-1.8H17a4 4 0 0 0 4-4C21 6.6 17 3 12 3z"/><circle cx="7.5" cy="11" r="1.2"/><circle cx="10.5" cy="7" r="1.2"/><circle cx="15.5" cy="7.5" r="1.2"/></svg>';
    $t = ov_en() ? ov_x('Theme') : 'تم و رنگ پنل';
    $html = '<details class="thm thm-' . $where . '"><summary class="thm-btn" title="' . $t . '" aria-label="' . $t . '">' . $ico
        . ($where === 'side' ? '<span>' . ov_tl('تم و رنگ پنل', 'Theme') . '</span>' : '') . '</summary><div class="thm-pop" role="dialog" aria-label="' . $t . '">'
        . '<b class="thm-h">' . ov_tl('رنگ پنل', 'Colour') . '</b><div class="thm-sw">';
    foreach (OV_THEMES as $k => [$name, $a, $b, $en]) {
        $name = ov_tl($name, $en);
        $html .= '<button type="button" class="' . ($k === $cur ? 'on' : '') . '" data-t="' . $k . '" onclick="thmSet(this)" style="--s1:' . $a . ';--s2:' . $b . '">'
            . '<i></i><span>' . $name . '</span></button>';
    }
    $html .= '</div><b class="thm-h">' . ov_tl('حالت نمایش', 'Appearance') . '</b><div class="thm-mode">';
    $mi = ['dark' => '<path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z"/>',
           'light' => '<circle cx="12" cy="12" r="4"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4"/>',
           'auto' => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/>'];
    foreach (OV_MODES as $k => $name) {
        $name = ov_tl($name, OV_MODES_EN[$k]);
        $html .= '<button type="button" class="' . ($k === $mode ? 'on' : '') . '" data-m="' . $k . '" onclick="thmSet(this)">'
            . '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">' . $mi[$k] . '</svg>' . $name . '</button>';
    }
    return $html . '</div></div></details>';
}

/** Telegram link for a support handle such as "@OveralSupport" or a t.me URL. */
function ov_tg_link($s)
{
    $s = trim((string)$s);
    if ($s === '') return '';
    if (preg_match('~^(?:https?://)?(?:t\.me|telegram\.me)/([A-Za-z0-9_+/-]+)~i', $s, $m)) return 'https://t.me/' . $m[1];
    if (preg_match('~^@?([A-Za-z][A-Za-z0-9_]{3,31})$~', $s, $m)) return 'https://t.me/' . $m[1];
    return '';
}

/** "Message support on Telegram" button; plain text when the handle is not a Telegram username. */
function ov_support_button($support, $variant = '')
{
    $link = ov_tg_link($support);
    $label = htmlspecialchars(trim((string)$support));
    if ($link === '') return '<p class="muted small">' . ov_tl('پشتیبانی:', 'Support:') . ' <span dir="ltr">' . ov_protect($label) . '</span></p>';
    $handle = '@' . htmlspecialchars(basename(parse_url($link, PHP_URL_PATH)));
    return '<a class="tg-support' . ($variant !== '' ? ' ' . $variant : '') . '" href="' . htmlspecialchars($link) . '" target="_blank" rel="noopener">'
        . '<span class="tg-ico"><svg viewBox="0 0 24 24" width="20" height="20" aria-hidden="true"><path fill="currentColor" d="M21.9 4.6 18.7 19.7c-.2 1.1-.9 1.3-1.8.8l-4.9-3.6-2.4 2.3c-.3.3-.5.5-1 .5l.4-5 9.1-8.2c.4-.4-.1-.6-.6-.2L6.3 13.4 1.5 11.9c-1-.3-1.1-1 .2-1.5L20.5 3.2c.9-.3 1.6.2 1.4 1.4z"/></svg></span>'
        . '<span class="tg-txt"><b>' . ov_tl('پشتیبانی در تلگرام', 'Support on Telegram') . '</b><small dir="ltr">' . ov_protect($handle) . '</small></span>'
        . '<svg class="tg-go" viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M7 17 17 7M8 7h9v9"/></svg></a>';
}
