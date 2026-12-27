<?php
/**
 * SmileXray v14: feature switches ("وضعیت دکمه‌ها") and the features behind them.
 * Every switch lives in BOT_STATES; OV_FLAGS lists them with their default and page.
 */

/* key => [label, default, kind (bool|num|text|choice|link), page, hint, options]
   Pages follow the reference bot's «وضعیت دکمه‌ها». Core bot switches live here too. */
const OV_FLAGS = [
    // page 1
    'updateConnectionState' => ['آپدیت کانفیگ', 'site', 'choice', 1, 'لینک جدید از کجا ساخته شود', ['site' => 'از روی سایت', 'robot' => 'از روی ربات']],
    'agencyState'         => ['نمایندگی', 'off', 'bool', 1, 'بخش نمایندگی ربات'],
    'agencyPlanDiscount'  => ['نوع تخفیف نمایندگی', 'off', 'choice', 1, 'تخفیف نماینده روی پلن یا روی سرور', ['off' => 'روی سرور', 'on' => 'روی پلن']],
    'individualExistence' => ['موجودی اختصاصی', 'off', 'bool', 1, 'نمایش موجودی پلن‌های اختصاصی'],
    'sharedExistence'     => ['موجودی اشتراکی', 'off', 'bool', 1, 'نمایش موجودی پلن‌های اشتراکی'],
    'testAccount'         => ['اکانت تست', 'off', 'bool', 1, 'دریافت اکانت تست رایگان'],
    'miniAppState'        => ['📱 مینی‌اپ', 'off', 'bool', 1, 'دکمه منوی ربات و دکمه دسترسی سریع، مینی اپ را باز کند'],
    'appDirectBtn'        => ['📲 ورود مستقیم به اپ (بعد از خرید)', 'on', 'bool', 1, 'زیر پیام کانفیگ، دکمه‌ای که برنامه اختصاصی را با همین سرویس باز می‌کند'],
    'appAccountBtn'       => ['📱 ورود به اپ در حساب کاربری', 'on', 'bool', 1, 'دکمه ورود به برنامه اختصاصی در بخش حساب کاربری'],
    'changeProtocolState' => ['تغییر پروتکل', 'off', 'bool', 1, ''],
    'renewAccountState'   => ['تمدید سرویس', 'off', 'bool', 1, ''],
    'renewCumulative'     => ['تمدید تجمعی (اضافه‌شدن حجم/زمان)', 'on', 'bool', 1, 'روز و حجم باقی‌مانده به تمدید اضافه شود'],
    'usdPriceState'       => ['ارز دلاری ($)', 'off', 'bool', 1, 'کنار هر مبلغ تومانی معادل دلاری هم نوشته شود'],
    'plandelkhahState'    => ['پلن دلخواه', 'off', 'bool', 1, ''],
    'switchLocationState' => ['تغییر لوکیشن', 'off', 'bool', 1, ''],
    'increaseTimeState'   => ['افزایش زمان', 'off', 'bool', 1, ''],
    'increaseVolumeState' => ['افزایش حجم', 'off', 'bool', 1, ''],
    'requirePhone'        => ['تأیید شماره', 'off', 'bool', 1, ''],
    'requireIranPhone'    => ['تأیید شماره ایرانی', 'off', 'bool', 1, ''],
    'sellState'           => ['فروش', 'off', 'bool', 1, ''],
    'agentMuchBuyState'   => ['خرید انبوه', 'on', 'bool', 1, 'خرید انبوه نماینده‌ها'],
    'agentOneBuyState'    => ['خرید تکی', 'on', 'bool', 1, 'خرید تکی نماینده‌ها'],
    'botState'            => ['وضعیت ربات', 'off', 'bool', 1, 'خاموش = ربات فقط برای ادمین‌ها کار می‌کند'],
    'subLinkState'        => ['لینک ساب ( خرید )', 'off', 'bool', 1, ''],
    'volumeWebState'      => ['لینک ولوم وب ( خرید )', 'off', 'bool', 1, 'صفحه وب مصرف حجم بعد از خرید فرستاده شود'],
    'configLinkState'     => ['لینک کانفیگ ( خرید )', 'on', 'bool', 1, ''],
    'searchState'         => ['افزودن و مشخصات کانفیگ', 'off', 'bool', 1, ''],
    // page 2
    'renewConfigLinkState'=> ['دریافت لینک جدید', 'off', 'bool', 2, ''],
    'updateConfigLinkState'=> ['بروز رسانی لینک', 'off', 'bool', 2, ''],
    'qrConfigState'       => ['کیو آر کد کانفیگ', 'off', 'bool', 2, ''],
    'qrSubState'          => ['کیو آر کد ساب', 'off', 'bool', 2, ''],
    'subChangeState'      => ['تغییر لینک ساب', 'on', 'bool', 2, ''],
    'remark'              => ['نوع ریمارک', 'digits', 'choice', 2, '', ['digits' => 'عدد رندم 5 حرفی', 'manual' => 'انتخاب کاربر', 'idanddigits' => 'آیدی + عدد رندم']],
    'firstUseState'       => ['محاسبه از اولین استفاده', 'off', 'bool', 2, 'زمان از اولین اتصال شروع شود'],
    'walletMax'           => ['حداکثر مبلغ افزایش', '10000000', 'num', 2, 'تومان'],
    'walletMin'           => ['حداقل مبلغ افزایش', '5000', 'num', 2, 'تومان'],
    'readyState'          => ['فروش کانفیگ آماده', 'off', 'bool', 2, ''],
    'walletState'         => ['شارژ کیف پول', 'on', 'bool', 2, ''],
    'myInfoState'         => ['مشخصات کاربری', 'on', 'bool', 2, ''],
    'guideState'          => ['آموزش اتصال', 'on', 'bool', 2, ''],
    'ticketState'         => ['تیکت های من', 'on', 'bool', 2, ''],
    'pendingBalanceState' => ['موجودی معلق', 'off', 'bool', 2, 'شارژهای منتظر تأیید در حساب کاربری نمایش داده شود'],
    'wheelState'          => ['گردونه شانس', 'off', 'bool', 2, ''],
    'ovWheelCfg'          => ['جوایز گردونه شانس ( کلیک کنید )', '', 'link', 2, ''],
    'agentTestUnlimited'  => ['تست نامحدود نماینده', 'off', 'bool', 2, ''],
    'testPerServer'       => ['یک تست از هر سرور', 'off', 'bool', 2, ''],
    'ovGwOrder'           => ['🔀 ترتیب درگاه‌ها', '', 'link', 2, ''],
    'transferWalletState' => ['انتقال موجودی', 'off', 'bool', 2, ''],
    'renameState'         => ['تغییر نام کانفیگ', 'off', 'bool', 2, ''],
    'transferConfigState' => ['انتقال کانفیگ', 'off', 'bool', 2, ''],
    // page 3
    'capacityState'       => ['ظرفیت سرورها', 'off', 'bool', 3, 'نمایش ظرفیت باقی‌مانده کنار نام سرور هنگام خرید'],
    'newMemberState'      => ['عضو جدید', 'on', 'bool', 3, 'خاموش = کاربر جدید نمی‌تواند وارد ربات شود'],
    'deviceAskState'      => ['دیوایس', 'off', 'bool', 3, 'بعد از خرید، دیوایس کاربر پرسیده و مشخصات همان ارسال شود'],
    'rulesState'          => ['قوانین ربات', 'off', 'bool', 3, 'قبل از اولین خرید باید پذیرفته شود'],
    'testNoticeMB'        => ['حجم اعلان اکانت تست', '1024', 'num', 3, 'MB'],
    'testNoticeHours'     => ['زمان اعلان اکانت تست', '24', 'num', 3, 'ساعت'],
    'ovFt_testAccountText'=> ['متن اکانت تست', '', 'link', 3, '📝 ویرایش'],
    'autoRenewState'      => ['تمدید خودکار با موجودی', 'off', 'bool', 3, ''],
    'searchTemplate'      => ['قالب صفحه جستجو', 'simple', 'choice', 3, '', ['simple' => 'ساده', 'full' => 'کامل']],
    'configDeleteState'   => ['امکان حذف کانفیگ', 'on', 'bool', 3, ''],
    'newUserReport'       => ['گزارش خوش آمدگویی', 'off', 'bool', 3, 'ورود هر کاربر جدید به ادمین گزارش شود'],
    'customUnlimitedState'=> ['پلن دلخواه نامحدود', 'off', 'bool', 3, 'در پلن دلخواه، حجم نامحدود هم قابل انتخاب باشد'],
    'xuiSubState'         => ['ساب لینک xui', 'off', 'bool', 3, 'به‌جای صفحه ساب ربات، لینک ساب خود پنل داده شود'],
    'sendLinkAfterBuy'    => ['ارسال لینک بعدخرید', 'off', 'bool', 3, 'بعد از خرید، لینک ساب در پیام جدا هم فرستاده شود'],
    'refOnlyState'        => ['عضویت با لینک معرف', 'off', 'bool', 3, ''],
    'shortLinkState'      => ['کوتاه کننده Pastery', 'off', 'bool', 3, 'لینک ساب کوتاه شود'],
    'testSurveyState'     => ['نظرسنجی اکانت تست', 'off', 'bool', 3, ''],
    'delOldInactiveState' => ['حذف کانفیگ غیرفعال گذشته', 'off', 'bool', 3, 'کانفیگ‌های غیرفعالِ قدیمی‌تر از زمان «حذف کانفیگ غیرفعال سرور» از سرور پاک شوند'],
    'autoDeleteState'     => ['حذف خودکار کانفیگ', 'on', 'bool', 3, 'کانفیگ تمام‌شده بعد از زمان «حذف کانفیگ غیر فعال» حذف شود'],
    'configToggleState'   => ['قابلیت غیر فعال کردن کانفیگ', 'off', 'bool', 3, ''],
    'autoTextBuy'         => ['متن خودکار بعد خرید', 'off', 'bool', 3, ''],
    'autoTextTest'        => ['متن خودکار بعد تست', 'off', 'bool', 3, ''],
    // page 4
    'agentPrefixState'    => ['پیشوند و پسوند برای نماینده', 'off', 'bool', 4, 'نماینده پیشوند و پسوند ریمارک خودش را تعیین کند'],
    'autoCreditState'     => ['اعتبار خودکار', 'off', 'bool', 4, 'نماینده‌ها بدون موجودی (اعتباری) بخرند و بعداً تسویه کنند'],
    'remarkPrefix'        => ['پیشوند کانفیگ', '', 'text', 4, 'حروف انگلیسی، عدد، - و _'],
    'remarkSuffix'        => ['پسوند کانفیگ', '', 'text', 4, 'حروف انگلیسی، عدد، - و _'],
    'ovFt_rulesText'      => ['متن قوانین', '', 'link', 4, '📝 ویرایش'],
    'ovFt_autoTextBuyMsg' => ['متن بعد از خرید', '', 'link', 4, '📝 ویرایش'],
    'ovFt_autoTextTestMsg'=> ['متن بعد از تست', '', 'link', 4, '📝 ویرایش'],
    // set on other screens (cron page)
    'wheelHours'          => ['زمان گردونه شانس', '24', 'num', 0, 'ساعت'],
    'autoRenewDays'       => ['زمان تمدید خودکار', '1', 'num', 0, 'روز'],
];
const OV_FLAG_PAGES = [1 => 'صفحه ۱', 2 => 'صفحه ۲', 3 => 'صفحه ۳', 4 => 'صفحه ۴'];
const OV_FLAG_TEXTS = ['rulesText' => 'متن قوانین', 'autoTextBuyMsg' => 'متن بعد از خرید', 'autoTextTestMsg' => 'متن بعد از تست', 'testAccountText' => 'متن اکانت تست'];

function ov_flag($k)
{
    global $botState;
    $def = OV_FLAGS[$k][1] ?? '';
    $v = $botState[$k] ?? $def;
    if ($k === 'configLinkState') return ($botState[$k] ?? '') !== 'off';
    return (OV_FLAGS[$k][2] ?? 'bool') === 'bool' ? $v === 'on' : $v;
}
function ov_flag_num($k) { $v = ov_flag($k); return is_numeric($v) ? (float)$v : (float)(OV_FLAGS[$k][1] ?? 0); }

/* ------------------------------------------------------------------ storage */

function ov_schema()
{
    static $done = false;
    if ($done) return; $done = true;
    $mark = OVERAL_DATA . '/.ovschema18';
    if (is_file($mark)) return;
    global $connection;
    $connection->query("CREATE TABLE IF NOT EXISTS `ov_user_meta` (`userid` varchar(32) NOT NULL, `data` text, PRIMARY KEY (`userid`)) DEFAULT CHARSET=utf8mb4");
    $connection->query("CREATE TABLE IF NOT EXISTS `ov_ready_plans` (`id` int NOT NULL AUTO_INCREMENT, `title` varchar(100) NOT NULL, `price` int NOT NULL DEFAULT 0, `note` varchar(500) NOT NULL DEFAULT '', `active` tinyint NOT NULL DEFAULT 1, PRIMARY KEY (`id`)) DEFAULT CHARSET=utf8mb4");
    $connection->query("CREATE TABLE IF NOT EXISTS `ov_ready_items` (`id` int NOT NULL AUTO_INCREMENT, `plan_id` int NOT NULL, `config` text NOT NULL, `sold_to` varchar(32) DEFAULT NULL, `sold_at` int DEFAULT NULL, PRIMARY KEY (`id`), KEY `plan` (`plan_id`, `sold_to`)) DEFAULT CHARSET=utf8mb4");
    $connection->query("CREATE TABLE IF NOT EXISTS `ov_seen` (`userid` varchar(32) NOT NULL, `at` int NOT NULL, PRIMARY KEY (`userid`)) DEFAULT CHARSET=utf8mb4");
    $connection->query("CREATE TABLE IF NOT EXISTS `ov_short` (`h` char(40) NOT NULL, `url` text NOT NULL, `short` varchar(100) NOT NULL, PRIMARY KEY (`h`)) DEFAULT CHARSET=utf8mb4");
    @touch($mark);
}
function ov_meta($uid)
{
    ov_schema();
    $r = ov_q("SELECT data FROM ov_user_meta WHERE userid=?", 's', (string)$uid);
    return $r ? (json_decode((string)$r[0]['data'], true) ?: []) : [];
}
function ov_meta_put($uid, array $d)
{
    ov_schema();
    $j = json_encode($d, JSON_UNESCAPED_UNICODE);
    if (ov_q("SELECT 1 x FROM ov_user_meta WHERE userid=?", 's', (string)$uid)) ov_q("UPDATE ov_user_meta SET data=? WHERE userid=?", 'ss', $j, (string)$uid);
    else ov_q("INSERT INTO ov_user_meta (userid, data) VALUES (?, ?)", 'ss', (string)$uid, $j);
}

/* ------------------------------------------------------------------ helpers used by the bot code */

/** Main menu: drop switched-off buttons, add the wheel / ready-config buttons. */
function ov_menu_filter(array $rows)
{
    $off = [];
    foreach (['increaseMyWallet' => 'walletState', 'myInfo' => 'myInfoState', 'supportSection' => 'ticketState', 'reciveApplications' => 'guideState',
              'agentOneBuy' => 'agentOneBuyState', 'agentMuchBuy' => 'agentMuchBuyState'] as $cb => $f) if (!ov_flag($f)) $off[$cb] = 1;
    if ((($GLOBALS['botState']['inviteState'] ?? 'on')) === 'off') $off['inviteFriends'] = 1;
    $out = [];
    foreach ($rows as $row) {
        if (!is_array($row)) continue;
        $row = array_values(array_filter($row, function ($b) use ($off) { return !isset($off[$b['callback_data'] ?? '']); }));
        if ($row) $out[] = $row;
    }
    $extra = [];
    if (ov_flag('wheelState')) $extra[] = ['text' => '🎡 گردونه شانس', 'callback_data' => 'ovWheel'];
    if (ov_flag('readyState')) $extra[] = ['text' => '⚡️ کانفیگ آماده', 'callback_data' => 'ovReady'];
    if ($extra) $out[] = $extra;
    if (ov_flag('miniAppState') && tenant_feature('mini') && function_exists('ov_miniapp_url') && strpos(ov_miniapp_url(), 'https://') === 0) array_unshift($out,[['text'=>'🟣 ✨ پنل من · SmileXray 🟠','style'=>'primary','web_app'=>['url'=>ov_miniapp_url()]]]);
    return $out;
}
/** Name prefix / suffix for new configs (safe characters only). */
function ov_remark_prefix() { $a = function_exists('ov_agent_affix') ? ov_agent_affix('prefix') : null; $p = preg_replace('/[^A-Za-z0-9_-]/', '', $a ?? (string)ov_flag('remarkPrefix')); return $p !== '' ? $p . '-' : ''; }
function ov_remark_suffix() { $a = function_exists('ov_agent_affix') ? ov_agent_affix('suffix') : null; $p = preg_replace('/[^A-Za-z0-9_-]/', '', $a ?? (string)ov_flag('remarkSuffix')); return $p !== '' ? '-' . $p : ''; }
/** Expiry for a new client: when "from first use" is on, 3x-ui takes a negative duration and starts counting at the first connection. */
function ov_first_use($expiryMs)
{
    if (!ov_flag('firstUseState')) return $expiryMs;
    $now = (int)floor(microtime(true) * 1000);
    return $expiryMs > $now ? -($expiryMs - $now) : $expiryMs;
}
/** SQL for renewals: keep the days left when cumulative renewal is on. */
function ov_renew_sql() { return ov_flag('renewCumulative') ? " + GREATEST(CAST(`expire_date` AS SIGNED) - UNIX_TIMESTAMP(), 0)" : ''; }
/** Can this user take a test account (optionally on this server)? Returns a message when not. */
function ov_test_denied($serverId = null)
{
    global $userInfo, $from_id, $admin;
    if ($from_id == $admin || !empty($userInfo['isAdmin'])) return false;
    if (!empty($userInfo['is_agent']) && ov_flag('agentTestUnlimited')) return false;
    if (ov_flag('testPerServer')) {
        if ($serverId === null) return false;
        $done = ov_meta($from_id)['tests'] ?? [];
        return in_array((int)$serverId, array_map('intval', $done), true) ? 'ℹ️ شما قبلاً از این سرور اکانت تست گرفته‌اید؛ سرور دیگری را امتحان کنید.' : false;
    }
    return ($userInfo['freetrial'] ?? null) ? 'ℹ️ شما قبلاً از اکانت تست استفاده کرده‌اید.' : false;
}
function ov_test_mark($serverId)
{
    global $from_id;
    $m = ov_meta($from_id);
    $m['tests'] = array_values(array_unique(array_merge($m['tests'] ?? [], [(int)$serverId])));
    ov_meta_put($from_id, $m);
}
/** Plan id → server id. */
function ov_plan_server($planId) { $r = ov_q("SELECT server_id FROM server_plans WHERE id=?", 'i', (int)$planId); return $r ? (int)$r[0]['server_id'] : null; }

/** Extra buttons on a user's own config card. */
function ov_order_user_keys($id)
{
    $row = [];
    if (ov_flag('renameState')) $row[] = ['text' => '✏️ تغییر نام', 'callback_data' => 'ovRen' . $id];
    if (ov_flag('transferConfigState')) $row[] = ['text' => '🎁 انتقال به دیگری', 'callback_data' => 'ovXfer' . $id];
    if (ov_flag('configToggleState')) $row[] = ['text' => '⏯ خاموش / روشن', 'callback_data' => 'ovTgl' . $id];
    if (ov_flag('autoRenewState')) $row[] = ['text' => (ov_autorenew_on($id) ? '🔁 تمدید خودکار: روشن' : '🔁 تمدید خودکار: خاموش'), 'callback_data' => 'ovAr' . $id];
    if (function_exists('app_order_button') && ($b = app_order_button($id))) $row[] = $b;   // v57
    if (function_exists('app_happ_button') && ($b = app_happ_button($id))) $row[] = $b;     // v60
    return $row;
}

/* ------------------------------------------------------------------ switches screen */

function ov_flags_view($page = 1)
{
    global $botState, $mainValues;
    $page = isset(OV_FLAG_PAGES[$page]) ? $page : 1;
    $rows = [[['text' => 'وضعیت', 'callback_data' => 'overalch'], ['text' => 'قابلیت', 'callback_data' => 'overalch']]];
    foreach (OV_FLAGS as $k => $f) {
        [$label, $def, $kind, $p] = $f;
        if ($p !== $page) continue;
        if ($kind === 'link') {
            if (($f[4] ?? '') !== '') $rows[] = [['text' => $f[4], 'callback_data' => $k], ['text' => $label, 'callback_data' => $k]];
            else $rows[] = [['text' => $label, 'callback_data' => $k]];
            continue;
        }
        if ($kind === 'bool') $v = ov_flag($k) ? '✅ روشن' : '❌ خاموش';
        elseif ($kind === 'num') $v = number_format(ov_flag_num($k)) . ' ' . ($f[4] ?? '');
        elseif ($kind === 'choice') { $cur = (string)($botState[$k] ?? $def); $v = $f[5][$cur] ?? reset($f[5]); }
        else $v = ($botState[$k] ?? '') !== '' ? $botState[$k] : '— خالی';
        $rows[] = [['text' => trim($v), 'callback_data' => 'ovF_' . $k], ['text' => $label, 'callback_data' => 'ovFi_' . $k]];
    }
    $rows[] = [['text' => '📄 صفحه ' . $page . ' از ' . count(OV_FLAG_PAGES), 'callback_data' => 'overalch']];
    $nav = [];
    if ($page > 1) $nav[] = ['text' => '«« صفحه قبل', 'callback_data' => 'ovFp' . ($page - 1)];
    if ($page < count(OV_FLAG_PAGES)) $nav[] = ['text' => 'صفحه بعد »»', 'callback_data' => 'ovFp' . ($page + 1)];
    if ($nav) $rows[] = $nav;
    $rows[] = ov_back('admG_cfg');
    return ['🔰هرکدوم از امکانات رو اگه تو ربات استفاده ای نداره ( خاموش ) کن !', ov_kb($rows)];
}

function ov_wheel_prizes()
{
    $p = json_decode((string)ov_setting('WHEEL_PRIZES', ''), true);
    if (!is_array($p) || !$p) $p = [['label' => 'پوچ 😅', 'amount' => 0, 'weight' => 60], ['label' => '۵ هزار تومان', 'amount' => 5000, 'weight' => 25], ['label' => '۱۰ هزار تومان', 'amount' => 10000, 'weight' => 12], ['label' => '۵۰ هزار تومان', 'amount' => 50000, 'weight' => 3]];
    return $p;
}

/* ------------------------------------------------------------------ handler (called from ov_tools_handle) */

function ov_features_handle()
{
    global $from_id, $admin, $userInfo, $message_id, $update, $botState, $buttonValues, $cancelKey, $removeKeyboard, $uinfo;
    $text = isset($update->callback_query) ? null : ($GLOBALS['text'] ?? null);   // a button press is not a typed answer
    $data = (string)($GLOBALS['data'] ?? '');   // local copy: never create the global (bot.php checks isset($data))
    $step = (string)($userInfo['step'] ?? '');
    $cancel = isset($text) && $text === ($buttonValues['cancel'] ?? '');
    $isAdm = ov_is_admin();
    ov_more_handle();

    /* ---- new members ---- */
    $isNew = isset($uinfo) && is_object($uinfo) && $uinfo->num_rows == 0;
    if ($isNew && isset($update->message) && ov_flag('newMemberState') && !ov_flag('refOnlyState')) {
        // «پیام خوش‌آمد (اولین استارت)»
        $w = json_decode((string)ov_setting('WELCOME_MSG', '{}'), true) ?: [];
        if (!empty($w['photo'])) bot('sendPhoto', ['chat_id' => $from_id, 'photo' => $w['photo'], 'caption' => $w['text'] ?? '', 'parse_mode' => 'HTML']);
        elseif (!empty($w['text'])) sendMessage($w['text'], null, 'HTML');
        if (function_exists('ov_first_buy_code')) ov_first_buy_code($from_id);
    }
    if ($isNew && !$isAdm && isset($update->message)) {
        if (!ov_flag('newMemberState')) { sendMessage("⛔️ ثبت‌نام کاربر جدید در این ربات فعلاً بسته است."); exit; }
        if (ov_flag('refOnlyState')) {
            $inv = preg_match('/^\/start (\d+)$/', (string)$text, $m) ? $m[1] : null;
            if (!$inv || !ov_q("SELECT 1 x FROM users WHERE userid=?", 's', $inv)) { sendMessage("🔒 ورود به این ربات فقط با لینک دعوت ممکن است.\nلینک دعوت را از یکی از کاربران ربات بگیرید."); exit; }
        }
    }

    /* ---- rules before the first purchase ---- */
    if (in_array($data, ['buySubscription', 'agentOneBuy', 'agentMuchBuy', 'ovRulesOk'], true) && ov_flag('rulesState') && trim((string)($botState['rulesText'] ?? '')) !== '' && !$isAdm) {
        if ($data === 'ovRulesOk') {
            $m = ov_meta($from_id); $m['rules'] = time(); ov_meta_put($from_id, $m);
            alert('✅ قوانین پذیرفته شد');
            $data = 'buySubscription';
            $GLOBALS['data'] = 'buySubscription';
            return;   // the bot continues with the purchase menu
        }
        if (empty(ov_meta($from_id)['rules'])) {
            ov_show("📜 <b>قوانین استفاده از سرویس</b>\n" . OV_LINE . "\n" . $botState['rulesText'] . "\n" . OV_LINE . "\nبرای ادامه خرید، قوانین را بپذیرید.",
                ov_kb([[['text' => '✅ قوانین را می‌پذیرم', 'callback_data' => 'ovRulesOk']], [['text' => $buttonValues['back_to_main'], 'callback_data' => 'mainMenu']]]));
            exit;
        }
    }

    /* ---- switched-off parts ---- */
    $gate = ['increaseMyWallet' => 'walletState', 'myInfo' => 'myInfoState', 'supportSection' => 'ticketState', 'reciveApplications' => 'guideState',
             'agentOneBuy' => 'agentOneBuyState', 'agentMuchBuy' => 'agentMuchBuyState', 'transferMyWallet' => 'transferWalletState'];
    if (isset($gate[$data]) && !ov_flag($gate[$data]) && !$isAdm) { alert('⏸ این بخش فعلاً غیرفعال است.'); exit; }
    if (preg_match('/^deleteMyConfig/', $data) && !ov_flag('configDeleteState') && !$isAdm) { alert('⏸ حذف کانفیگ غیرفعال است؛ با پشتیبانی تماس بگیرید.'); exit; }

    /* ---- user: rename / transfer / on-off of an own config ---- */
    if (preg_match('/^ov(Ren|Xfer|Tgl)(\d+)$/', $data, $m)) {
        $o = ov_q("SELECT * FROM orders_list WHERE id=? AND userid=?", 'is', (int)$m[2], (string)$from_id);
        if (!$o) { alert('این کانفیگ متعلق به شما نیست'); exit; }
        $o = $o[0];
        if ($m[1] === 'Ren') {
            if (!ov_flag('renameState')) { alert('غیرفعال است'); exit; }
            $cfg = ov_q("SELECT type FROM server_config WHERE id=?", 'i', $o['server_id']);
            if (($cfg[0]['type'] ?? '') === 'marzban') { alert('تغییر نام برای این سرور ممکن نیست'); exit; }
            setUser('ovRen' . $o['id']); delMessage();
            sendMessage("✏️ نام جدید کانفیگ را بفرستید (فقط حروف انگلیسی، عدد، - و _، حداکثر ۳۰ حرف):", $cancelKey);
            exit;
        }
        if ($m[1] === 'Xfer') {
            if (!ov_flag('transferConfigState')) { alert('غیرفعال است'); exit; }
            setUser('ovXfer' . $o['id']); delMessage();
            sendMessage("🎁 آیدی عددی کاربری که کانفیگ <code>" . htmlspecialchars($o['remark']) . "</code> به او منتقل شود را بفرستید.\nاو باید قبلاً ربات را استارت کرده باشد.", $cancelKey, 'HTML');
            exit;
        }
        if (!ov_flag('configToggleState')) { alert('غیرفعال است'); exit; }
        $cur = ov_config_enabled($o);
        if ($cur === null) { alert('سرور در دسترس نیست؛ کمی بعد امتحان کنید'); exit; }
        $cfg = ov_q("SELECT type FROM server_config WHERE id=?", 'i', $o['server_id']);
        if ((int)$o['inbound_id'] === 0) $r = ($cfg[0]['type'] ?? '') === 'marzban' ? changeMarzbanState($o['server_id'], $o['remark']) : changeInboundState($o['server_id'], $o['uuid']);
        else $r = changeClientState($o['server_id'], $o['inbound_id'], $o['uuid']);
        alert(!empty($r->success) ? ($cur ? '⏸ کانفیگ خاموش شد' : '▶️ کانفیگ روشن شد') : 'انجام نشد');
        $k = getOrderDetailKeys($from_id, $o['id']);
        if (is_array($k)) editText($message_id, $k['msg'], $k['keyboard'], 'HTML');
        exit;
    }
    if (preg_match('/^ovRen(\d+)$/', $step, $m) && !$cancel && isset($text)) {
        $new = trim($text);
        if (!preg_match('/^[A-Za-z0-9_-]{2,30}$/', $new)) { sendMessage('⚠️ فقط حروف انگلیسی، عدد، - و _ (۲ تا ۳۰ حرف).'); exit; }
        $o = ov_q("SELECT * FROM orders_list WHERE id=? AND userid=?", 'is', (int)$m[1], (string)$from_id);
        if (!$o) { setUser(); exit; }
        $o = $o[0];
        if (ov_q("SELECT 1 x FROM orders_list WHERE remark=? AND server_id=?", 'si', $new, $o['server_id'])) { sendMessage('⚠️ این نام قبلاً استفاده شده؛ نام دیگری بفرستید.'); exit; }
        $r = (int)$o['inbound_id'] === 0 ? editInboundRemark($o['server_id'], $o['uuid'], $new) : editClientRemark($o['server_id'], $o['inbound_id'], $o['uuid'], $new);
        if (empty($r->success)) { setUser(); sendMessage('❌ تغییر نام روی سرور انجام نشد. بعداً دوباره امتحان کنید.', $removeKeyboard); exit; }
        ov_q("UPDATE orders_list SET remark=? WHERE id=?", 'si', $new, $o['id']);
        setUser();
        sendMessage("✅ نام کانفیگ به <code>$new</code> تغییر کرد.\nبرای گرفتن لینک جدید، «دریافت لینک جدید» یا لینک ساب را به‌روز کنید.", $removeKeyboard, 'HTML');
        exit;
    }
    if (preg_match('/^ovXfer(\d+)$/', $step, $m) && !$cancel && isset($text)) {
        $to = ov_en_num($text);
        if (!preg_match('/^\d{4,15}$/', $to) || $to == $from_id) { sendMessage('⚠️ آیدی عددی درست بفرستید.'); exit; }
        $u = ov_q("SELECT name FROM users WHERE userid=?", 's', $to);
        if (!$u) { sendMessage('⚠️ این کاربر ربات را استارت نکرده است.'); exit; }
        $o = ov_q("SELECT * FROM orders_list WHERE id=? AND userid=?", 'is', (int)$m[1], (string)$from_id);
        if (!$o) { setUser(); exit; }
        ov_q("UPDATE orders_list SET userid=? WHERE id=?", 'si', $to, (int)$m[1]);
        setUser();
        sendMessage("✅ کانفیگ <code>" . htmlspecialchars($o[0]['remark']) . "</code> به <b>" . htmlspecialchars((string)$u[0]['name']) . "</b> منتقل شد.", $removeKeyboard, 'HTML');
        sendMessage("🎁 کانفیگ <code>" . htmlspecialchars($o[0]['remark']) . "</code> از طرف یک کاربر به شما منتقل شد.\nاز بخش «کانفیگ‌های من» آن را ببینید.", null, 'HTML', $to);
        exit;
    }

    /* ---- test survey answer ---- */
    if (preg_match('/^ovSurvey(\d+)_([1-5])$/', $data, $m)) {
        $stars = str_repeat('⭐️', (int)$m[2]);
        $meta = ov_meta($from_id); $voted = array_map('intval', $meta['survey'] ?? []);
        if (in_array((int)$m[1], $voted, true)) { alert('نظر شما قبلاً ثبت شده است 🙏'); exit; }
        $voted[] = (int)$m[1]; $meta['survey'] = array_slice($voted, -50); ov_meta_put($from_id, $meta);
        editText($message_id, "🙏 ممنون از نظر شما: $stars", ov_kb([[['text' => '🛒 خرید سرویس', 'callback_data' => 'buySubscription']]]));
        sendMessage("📝 نظرسنجی اکانت تست\n👤 <a href='tg://user?id=$from_id'>" . htmlspecialchars((string)$userInfo['name']) . "</a> <code>$from_id</code>\nامتیاز: $stars", null, 'HTML', $admin);
        exit;
    }

    /* ---- lucky wheel ---- */
    if ($data === 'ovWheel' || $data === 'ovWheelSpin') {
        if (!ov_flag('wheelState')) { alert('گردونه شانس فعلاً غیرفعال است'); exit; }
        $prizes = ov_wheel_prizes();
        $meta = ov_meta($from_id);
        $wait = (int)($meta['wheel'] ?? 0) + (int)(ov_flag_num('wheelHours') * 3600) - time();
        if ($data === 'ovWheel') {
            $list = '';
            foreach ($prizes as $p) $list .= "• " . htmlspecialchars($p['label']) . "\n";
            $t = "🎡 <b>گردونه شانس</b>\n" . OV_LINE . "\nجوایز:\n$list" . OV_LINE . "\n" . ($wait > 0 ? "⏳ نوبت بعدی شما: " . ov_wait_text($wait) . " دیگر" : "شانست را امتحان کن! 👇");
            $k = $wait > 0 ? [] : [[['text' => '🎰 بچرخون!', 'callback_data' => 'ovWheelSpin']]];
            $k[] = [['text' => $buttonValues['back_to_main'], 'callback_data' => 'mainMenu']];
            ov_show($t, ov_kb($k));
            exit;
        }
        if ($wait > 0) { alert('⏳ هنوز نوبت شما نشده'); exit; }
        $meta['wheel'] = time(); ov_meta_put($from_id, $meta);
        $sum = array_sum(array_map(function ($p) { return max(0, (int)$p['weight']); }, $prizes)) ?: 1;
        $r = random_int(1, $sum); $win = $prizes[0];
        foreach ($prizes as $p) { $r -= max(0, (int)$p['weight']); if ($r <= 0) { $win = $p; break; } }
        $amount = max(0, (int)$win['amount']);
        if ($amount > 0) ov_q("UPDATE users SET wallet = wallet + ? WHERE userid=?", 'is', $amount, (string)$from_id);
        $dice = bot('sendDice', ['chat_id' => $from_id, 'emoji' => '🎰']);
        usleep(1800000);
        sendMessage($amount > 0 ? "🎉 <b>تبریک!</b>\nجایزه شما: <b>" . htmlspecialchars($win['label']) . "</b>\n💰 " . number_format($amount) . " تومان به کیف پولتان اضافه شد."
                                : "😅 این بار " . htmlspecialchars($win['label']) . "!\nدفعه بعد شانس با شماست.", ov_kb([[['text' => $buttonValues['back_to_main'], 'callback_data' => 'mainMenu']]]), 'HTML');
        exit;
    }

    /* ---- ready configs (wallet payment) ---- */
    if ($data === 'ovReady') {
        if (!ov_flag('readyState')) { alert('غیرفعال است'); exit; }
        ov_schema();
        $plans = ov_q("SELECT p.*, (SELECT COUNT(*) FROM ov_ready_items i WHERE i.plan_id=p.id AND i.sold_to IS NULL) stock FROM ov_ready_plans p WHERE p.active=1 ORDER BY p.id");
        $k = [];
        foreach ($plans as $p) $k[] = [['text' => ($p['stock'] > 0 ? '⚡️ ' : '⛔️ ') . $p['title'] . ' — ' . number_format($p['price']) . ' تومان' . ($p['stock'] > 0 ? '' : ' (ناموجود)'), 'callback_data' => 'ovReadyP' . $p['id']]];
        $k[] = [['text' => $buttonValues['back_to_main'], 'callback_data' => 'mainMenu']];
        ov_show("⚡️ <b>کانفیگ آماده</b>\n" . OV_LINE . "\nتحویل فوری، پرداخت از کیف پول.\n" . ($plans ? 'یکی را انتخاب کنید 👇' : 'فعلاً موردی برای فروش نیست.'), ov_kb($k));
        exit;
    }
    if (preg_match('/^ovReadyP(\d+)$/', $data, $m)) {
        $p = ov_q("SELECT * FROM ov_ready_plans WHERE id=? AND active=1", 'i', (int)$m[1]);
        if (!$p) exit;
        $p = $p[0];
        $stock = ov_q("SELECT COUNT(*) c FROM ov_ready_items WHERE plan_id=? AND sold_to IS NULL", 'i', $p['id'])[0]['c'] ?? 0;
        $wallet = (int)$userInfo['wallet'];
        $k = [];
        if ($stock > 0 && $wallet >= $p['price']) $k[] = [['text' => '✅ خرید با کیف پول (' . number_format($p['price']) . ' تومان)', 'callback_data' => 'ovReadyB' . $p['id']]];
        elseif ($stock > 0) $k[] = [['text' => '💳 شارژ کیف پول', 'callback_data' => 'increaseMyWallet']];
        $k[] = [['text' => '🔙 برگشت', 'callback_data' => 'ovReady']];
        ov_show("⚡️ <b>" . htmlspecialchars($p['title']) . "</b>\n" . OV_LINE . "\n" . ($p['note'] !== '' ? htmlspecialchars($p['note']) . "\n" : '') . "💰 قیمت: " . number_format($p['price']) . " تومان\n📦 موجودی: " . number_format($stock) . "\n👛 کیف پول شما: " . number_format($wallet) . " تومان"
            . ($stock > 0 && $wallet < $p['price'] ? "\n\n⚠️ موجودی کیف پول کافی نیست؛ اول شارژ کنید." : ''), ov_kb($k));
        exit;
    }
    if (preg_match('/^ovReadyB(\d+)$/', $data, $m)) {
        global $connection;
        $p = ov_q("SELECT * FROM ov_ready_plans WHERE id=? AND active=1", 'i', (int)$m[1]);
        if (!$p) exit;
        $p = $p[0];
        // take one config and the money atomically enough for a bot: claim the row first
        $item = ov_q("SELECT id FROM ov_ready_items WHERE plan_id=? AND sold_to IS NULL ORDER BY id LIMIT 1", 'i', $p['id']);
        if (!$item) { alert('⛔️ ناموجود شد'); exit; }
        $claimed = ov_q("UPDATE ov_ready_items SET sold_to=?, sold_at=? WHERE id=? AND sold_to IS NULL", 'sii', (string)$from_id, time(), $item[0]['id']);
        if (!$claimed) { alert('دوباره امتحان کنید'); exit; }
        $paid = ov_q("UPDATE users SET wallet = wallet - ? WHERE userid=? AND wallet >= ?", 'isi', $p['price'], (string)$from_id, $p['price']);
        if (!$paid) { ov_q("UPDATE ov_ready_items SET sold_to=NULL, sold_at=NULL WHERE id=?", 'i', $item[0]['id']); alert('موجودی کیف پول کافی نیست'); exit; }
        $cfg = ov_q("SELECT config FROM ov_ready_items WHERE id=?", 'i', $item[0]['id'])[0]['config'];
        $hash = RandomString();
        ov_q("INSERT INTO pays (hash_id, user_id, type, plan_id, volume, day, price, request_date, state) VALUES (?, ?, 'READY_CONFIG', ?, 0, 0, ?, ?, 'paid_with_wallet')", 'ssiii', $hash, (string)$from_id, $p['id'], $p['price'], time());
        editText($message_id, "✅ <b>خرید انجام شد</b>\n" . OV_LINE . "\n⚡️ " . htmlspecialchars($p['title']) . "\n\n🔗 کانفیگ شما (برای کپی لمس کنید):\n<code>" . htmlspecialchars($cfg) . "</code>", ov_kb([[['text' => $buttonValues['back_to_main'], 'callback_data' => 'mainMenu']]]), 'HTML');
        sendMessage("⚡️ فروش کانفیگ آماده\n👤 <code>$from_id</code> · " . htmlspecialchars($p['title']) . " · " . number_format($p['price']) . " تومان", null, 'HTML', $admin);
        exit;
    }

    if (!$isAdm) return;

    /* ---- admin: switches screen ---- */
    if ($data === 'ovFlags' || preg_match('/^ovFp(\d)$/', $data, $m)) { [$t, $k] = ov_flags_view((int)($m[1] ?? 1)); ov_show($t, $k); exit; }
    if (preg_match('/^ovFi_(\w+)$/', $data, $m) && isset(OV_FLAGS[$m[1]])) { alert(OV_FLAGS[$m[1]][0] . ': ' . (OV_FLAGS[$m[1]][4] ?: '—'), true); exit; }
    if (preg_match('/^ovF_(\w+)$/', $data, $m) && isset(OV_FLAGS[$m[1]])) {
        [$label, $def, $kind, $page] = OV_FLAGS[$m[1]];
        if ($kind === 'bool' || $kind === 'choice') {
            if ($kind === 'bool') $v = ov_flag($m[1]) ? 'off' : 'on';
            else { $opts = array_keys(OV_FLAGS[$m[1]][5]); $i = array_search((string)($botState[$m[1]] ?? $def), $opts, true); $v = $opts[($i === false ? 0 : $i + 1) % count($opts)]; }
            setSettings($m[1], $v); $botState[$m[1]] = $v;
            [$t, $k] = ov_flags_view($page); ov_show($t, $k);
        } else {
            setUser('ovFset_' . $m[1]); delMessage();
            sendMessage("✏️ مقدار جدید «{$label}» را بفرستید" . ($kind === 'num' ? ' (عدد)' : '') . ($kind === 'text' ? "\nبرای خالی کردن، عدد 0 بفرستید." : '') . ":", $cancelKey);
        }
        exit;
    }
    if (preg_match('/^ovFset_(\w+)$/', $step, $m) && isset(OV_FLAGS[$m[1]]) && !$cancel && isset($text)) {
        [$label, , $kind, $page] = OV_FLAGS[$m[1]];
        $v = trim($text);
        if ($kind === 'num') { $v = ov_en_num($v); if (!is_numeric($v) || $v < 0) { sendMessage('⚠️ یک عدد بفرستید.'); exit; } }
        else { if ($v === '0') $v = ''; elseif (!preg_match('/^[A-Za-z0-9_-]{1,12}$/', $v)) { sendMessage('⚠️ فقط حروف انگلیسی، عدد، - و _ (حداکثر ۱۲ حرف).'); exit; } }
        setSettings($m[1], (string)$v); $botState[$m[1]] = (string)$v;
        setUser(); sendMessage('✅ ذخیره شد.', $removeKeyboard);
        [$t, $k] = ov_flags_view($page); sendMessage($t, $k, 'HTML');
        exit;
    }
    if (preg_match('/^ovFt_(\w+)$/', $data, $m) && isset(OV_FLAG_TEXTS[$m[1]])) {
        setUser('ovFtx_' . $m[1]); delMessage();
        $cur = trim((string)($botState[$m[1]] ?? ''));
        sendMessage("📝 <b>" . OV_FLAG_TEXTS[$m[1]] . "</b>\n" . ($cur !== '' ? "متن فعلی:\n" . $cur . "\n\n" : '') . "متن جدید را بفرستید (قالب‌بندی تلگرام حفظ می‌شود). برای پاک کردن، 0 بفرستید.", $cancelKey, 'HTML');
        exit;
    }
    if (preg_match('/^ovFtx_(\w+)$/', $step, $m) && isset(OV_FLAG_TEXTS[$m[1]]) && !$cancel && isset($text)) {
        $v = trim($text) === '0' ? '' : ov_entities_html($text, $update->message->entities ?? []);
        setSettings($m[1], mb_substr($v, 0, 3500)); $botState[$m[1]] = $v;
        setUser(); sendMessage('✅ ذخیره شد.', $removeKeyboard);
        [$t, $k] = ov_flags_view($m[1] === 'testAccountText' ? 3 : 4); sendMessage($t, $k, 'HTML');
        exit;
    }
    if ($data === 'ovWheelCfg') {
        $lines = [];
        foreach (ov_wheel_prizes() as $p) $lines[] = $p['label'] . ' | ' . $p['amount'] . ' | ' . $p['weight'];
        setUser('ovWheelCfg'); delMessage();
        sendMessage("🎁 <b>جوایز گردونه شانس</b>\nهر جایزه در یک خط: <code>نام | مبلغ تومان | شانس</code>\nمبلغ 0 یعنی پوچ. شانس عدد نسبی است (بزرگ‌تر = بیشتر).\n\nفعلی:\n<code>" . htmlspecialchars(implode("\n", $lines)) . "</code>\n\nلیست جدید را بفرستید:", $cancelKey, 'HTML');
        exit;
    }
    if ($step === 'ovWheelCfg' && !$cancel && isset($text)) {
        $out = [];
        foreach (preg_split('/\R/u', trim($text)) as $ln) {
            $pp = array_map('trim', explode('|', $ln));
            if (count($pp) < 3 || $pp[0] === '' || !is_numeric(ov_en_num($pp[1])) || !is_numeric(ov_en_num($pp[2]))) { sendMessage("⚠️ خط «" . $ln . "» درست نیست. قالب: نام | مبلغ | شانس"); exit; }
            $out[] = ['label' => mb_substr($pp[0], 0, 40), 'amount' => (int)ov_en_num($pp[1]), 'weight' => (int)ov_en_num($pp[2])];
        }
        if (!$out) exit;
        ov_setting_put('WHEEL_PRIZES', json_encode($out, JSON_UNESCAPED_UNICODE));
        setUser(); sendMessage('✅ جوایز ذخیره شد (' . count($out) . ' جایزه).', $removeKeyboard);
        [$t, $k] = ov_flags_view(2); sendMessage($t, $k, 'HTML');
        exit;
    }
}

function ov_wait_text($s)
{
    $h = intdiv($s, 3600); $m = intdiv($s % 3600, 60);
    return ($h ? $h . ' ساعت و ' : '') . $m . ' دقیقه';
}
