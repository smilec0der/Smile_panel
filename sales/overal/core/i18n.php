<?php
/**
 * Panel languages (Persian / English).
 *
 * Pages are written in Persian. In English mode the finished page is translated
 * on the way out with the dictionary in core/lang/en.php; data that comes from
 * the database (names, titles, notes…) is wrapped by h() in invisible markers so
 * it is never touched. Digits, dates and text direction follow the language.
 */
const OV_LANGS = ['fa' => 'فارسی', 'en' => 'English', 'ar' => 'العربية', 'tr' => 'Türkçe', 'ru' => 'Русский', 'zh' => '中文'];
/** v82: short labels of the language switch */
const OV_LANG_SHORT = ['fa' => 'فا', 'en' => 'EN', 'ar' => 'ع', 'tr' => 'TR', 'ru' => 'RU', 'zh' => '中'];
const OV_P1 = "\u{E000}";
const OV_P2 = "\u{E001}";

function ov_lang($set = null)
{
    static $lang = 'fa';
    if ($set !== null) $lang = isset(OV_LANGS[$set]) ? $set : 'fa';
    return $lang;
}
/** true for every language but Persian (pages are written in Persian and translated on the way out) */
function ov_en() { return ov_lang() !== 'fa'; }
function ov_dir() { return in_array(ov_lang(), ['fa', 'ar'], true) ? 'rtl' : 'ltr'; }
/** v82: English text → the current language (core/lang/xx.json, keyed by the English text); English when missing */
function ov_x($en)
{
    static $m = [];
    $l = ov_lang();
    if ($l === 'en' || $l === 'fa') return $en;
    if (!isset($m[$l])) { $f = __DIR__ . '/lang/' . $l . '.json'; $m[$l] = is_readable($f) ? (json_decode(file_get_contents($f), true) ?: []) : []; }
    return $m[$l][$en] ?? $en;
}

/** Mark user data so the translator leaves it alone. */
function ov_protect($s) { return ov_en() ? OV_P1 . $s . OV_P2 : $s; }

function ov_dict()
{
    static $d = null;
    if ($d === null) {
        $d = is_readable(__DIR__ . '/lang/en.php') ? (require __DIR__ . '/lang/en.php') : [];
        // English text must never break a JavaScript string written with single quotes
        foreach ($d as $k => $v) $d[$k] = str_replace("'", '’', ov_x($v));
    }
    return $d;
}

/** Translate one Persian string (whole or in parts) when the panel is English. */
function tr($s)
{
    if (!ov_en() || $s === '' || !preg_match('/[\x{0600}-\x{06FF}]/u', $s)) return $s;
    return ov_fix_digits(ov_tr_apply($s));
}

/**
 * Replace Persian phrases with the panel language, longest first, in one pass (strtr).
 * Every run of letters is fenced (\x01…\x02) in the text and in the phrases alike, so a phrase only
 * matches whole words: a short entry never eats into a longer word it happens to be part of.
 */
function ov_wrap_words($s) { return preg_replace('~[\x{0620}-\x{065F}\x{066E}-\x{06D3}\x{200C}]+~u', "\x01\$0\x02", $s); }
function ov_tr_apply($s)
{
    static $map = null;
    if ($map === null) {
        $map = [];
        foreach (ov_dict() as $k => $v) if ($k !== '') $map[ov_wrap_words($k)] = $v;
    }
    $w = ov_wrap_words($s);
    if ($w === null) return strtr($s, ov_dict());
    return str_replace(["\x01", "\x02"], '', strtr($w, $map));
}
function ov_fix_digits($s) { return strtr($s, ['۰'=>'0','۱'=>'1','۲'=>'2','۳'=>'3','۴'=>'4','۵'=>'5','۶'=>'6','۷'=>'7','۸'=>'8','۹'=>'9','٬'=>',','،'=>',','؛'=>';','؟'=>'?','٪'=>'%']); }

/** Output filter: translate everything except protected spans, then drop the markers. */
function ov_translate_output($html)
{
    if (!ov_en()) return str_replace([OV_P1, OV_P2], '', $html);
    $parts = preg_split('/(' . OV_P1 . '.*?' . OV_P2 . ')/su', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
    $out = '';
    foreach ($parts as $p) {
        if ($p === '') continue;
        if (strncmp($p, OV_P1, 3) === 0) { $out .= substr($p, 3, -3); continue; }
        $out .= preg_match('/[\x{0600}-\x{06FF}]/u', $p) ? ov_fix_digits(ov_tr_apply($p)) : $p;
    }
    return $out;
}

/** Start translating this response (call once, early). */
function ov_begin_output() { ob_start('ov_translate_output'); }

/** Digits in the panel language. */
function ov_num($n) { return ov_en() ? (string)$n : strtr((string)$n, ['0'=>'۰','1'=>'۱','2'=>'۲','3'=>'۳','4'=>'۴','5'=>'۵','6'=>'۶','7'=>'۷','8'=>'۸','9'=>'۹']); }

/** Date in the panel language: Jalali for Persian, Gregorian for English. */
function ov_date($fmt, $ts = null)
{
    if ($ts === null) $ts = time();
    if (ov_en()) {
        return date(strtr($fmt, ['Y/m/d - H:i' => 'M j, Y - H:i', 'Y/m/d H:i' => 'M j, Y H:i', 'Y/m/d' => 'M j, Y', 'm/d H:i' => 'M j H:i', 'm/d' => 'M j']), $ts);
    }
    if (!function_exists('jdate')) require_once __DIR__ . '/../settings/jdf.php';
    return jdate($fmt, $ts);
}

/** Language picked with ?lang=xx: remember it and reload the page without the parameter. */
function ov_handle_lang_switch(callable $save)
{
    if (!isset($_GET['lang']) || !isset(OV_LANGS[$_GET['lang']])) return;
    $l = $_GET['lang'];
    setcookie('ovlang', $l, ['expires' => time() + 31536000, 'path' => '/', 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS']), 'httponly' => true]);
    $save($l);
    $q = $_GET; unset($q['lang']);
    header('Location: ' . strtok($_SERVER['REQUEST_URI'], '?') . ($q ? '?' . http_build_query($q) : ''));
    exit;
}

function ov_lang_switch_html()
{
    $q = $_GET;
    $html = '<div class="lang-sw" role="group" aria-label="Language">';
    foreach (OV_LANG_SHORT as $code => $label) {
        $q['lang'] = $code;
        $html .= '<a href="?' . htmlspecialchars(http_build_query($q)) . '" class="' . (ov_lang() === $code ? 'on' : '') . '" lang="' . $code . '" title="' . OV_LANGS[$code] . '">' . ov_protect($label) . '</a>';
    }
    return $html . '</div>';
}

/** Strings used by ui.js (a static file), handed to the page in English mode. */
function ov_js_dict()
{
    if (!ov_en()) return '{}';
    $keys = ['کپی شد'];
    $d = ov_dict(); $out = [];
    foreach ($keys as $k) if (isset($d[$k])) $out[$k] = $d[$k];
    return json_encode($out, JSON_UNESCAPED_UNICODE);
}
