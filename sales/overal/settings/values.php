<?php
/*
 * Texts of the bot. Placeholders in CAPITALS (PRICE, NAME, …) are filled in by the bot — keep them as they are.
 * Some texts are sent as Markdown, so avoid the characters _ * ` [ outside of the HTML ones that already use tags.
 */

$mainValues = [
    'banned' => '⛔️ دسترسی شما به ربات مسدود شده است.
در صورت نیاز با پشتیبانی تماس بگیرید.',
    'customer_custome_plan_day' => "⏰ مدت سرویس را به روز وارد کنید.\n💰 هزینه هر روز: DAY-PRICE",
    'customer_custome_plan_volume'=>"📊 حجم سرویس را به گیگابایت وارد کنید.\n💰 هزینه هر گیگ: VOLUME-PRICE",
    'customer_custome_plan_name'=>'✏️ یک نام برای کانفیگ وارد کنید (فقط حروف انگلیسی و عدد).',
    'send_user_id'=>"🆔 آیدی عددی کاربر را بفرستید:",
    'enter_decrease_amount'=>"➖ مبلغی که می‌خواهید از کیف پول کاربر کم شود را به تومان وارد کنید:",
    'enter_increase_amount'=>"➕ مبلغی که می‌خواهید به کیف پول کاربر اضافه شود را به تومان وارد کنید:",
    'user_not_found'=>"⚠️ کاربری با این مشخصات پیدا نشد. آیدی را بررسی کنید و دوباره بفرستید.",
    'amount_decreased_from_your_wallet'=> "➖ مبلغ AMOUNT تومان از کیف پول شما کسر شد.",
    'amount_decreased_from_user_wallet'=>"✅ مبلغ AMOUNT تومان از کیف پول کاربر کسر شد.",
    'increase_wallet_cart_to_cart'=>"💳 <b>شارژ کیف پول با کارت به کارت</b>
━━━━━━━━━━━━━━
مبلغ را به کارت زیر واریز کنید و تصویر رسید را همین‌جا بفرستید:

💳 <code>ACCOUNT-NUMBER</code>
👤 به نام: HOLDER-NAME

✅ پس از تأیید رسید، مبلغ به کیف پول شما اضافه می‌شود.",
    'order_increase_sent'=>"✅ رسید شما ثبت شد.
پس از بررسی، مبلغ به کیف پول شما اضافه می‌شود و از همین‌جا خبرتان می‌کنیم.",
    'please_send_only_image'=>"🖼 لطفاً فقط تصویر رسید را بفرستید.",
    'reached_main_menu'=>"🏠 به منوی اصلی برگشتید.
یکی از گزینه‌های زیر را انتخاب کنید 👇",
    'increase_wallet_request_message'=>"💳 درخواست شارژ کیف پول
━━━━━━━━━━━━━━
💰 مبلغ: PRICE تومان
👤 نام: NAME
🔖 یوزرنیم: @USERNAME
🆔 آیدی: <code>USER-ID</code>
",
    'out_of_connection_capacity'=>'⚠️ ظرفیت این کانکشن تکمیل شده است.',
    'out_of_server_capacity'=>'⚠️ ظرفیت این سرور تکمیل شده است.',
    'can_create_specific_account'=> "ℹ️ روی این پلن فقط AMOUNT اکانت قابل ساخت است.",
    'buy_account_cart_to_cart'=>"💳 <b>پرداخت کارت به کارت</b>
━━━━━━━━━━━━━━
مبلغ را به کارت زیر واریز کنید، سپس تصویر رسید (یا شماره پیگیری، ساعت پرداخت و نام پرداخت‌کننده) را در یک پیام بفرستید:

💳 <code>ACCOUNT-NUMBER</code>
👤 به نام: HOLDER-NAME

✅ پس از تأیید پرداخت، کانفیگ شما خودکار از همین ربات ارسال می‌شود.",
    'renew_ccount_cart_to_cart'=>"💳 <b>پرداخت کارت به کارت</b>
━━━━━━━━━━━━━━
مبلغ را به کارت زیر واریز کنید، سپس تصویر رسید (یا شماره پیگیری، ساعت پرداخت و نام پرداخت‌کننده) را در یک پیام بفرستید:

💳 <code>ACCOUNT-NUMBER</code>
👤 به نام: HOLDER-NAME",
    'order_buy_sent'=>"✅ سفارش شما ثبت شد.
پس از تأیید پرداخت، کانفیگ از همین‌جا برایتان ارسال می‌شود.",
    'buy_custom_account_request'=>"🛍 خرید پلن دلخواه ( TYPE )
━━━━━━━━━━━━━━
🆔 آیدی کاربر: USER-ID
👤 نام: <a href='tg://user?id=USER-ID'>NAME</a>
🔖 یوزرنیم: @USERNAME
💰 مبلغ: PRICE تومان
✏️ نام سرویس: REMARK
📊 حجم: VOLUME گیگ
⏰ مدت: DAYS روز",
'buy_new_account_request'=>"🛍 خرید جدید ( TYPE )
━━━━━━━━━━━━━━
🆔 آیدی کاربر: USER-ID
👤 نام: NAME
🔖 یوزرنیم: USERNAME
💰 مبلغ: PRICE تومان
🖥 سرور: SERVERNAME
✏️ نام سرویس: REMARK
📊 حجم: VOLUME گیگ
⏰ مدت: DAYS روز",
'buy_new_much_account_request'=>"🛍 خرید عمده ( TYPE )
━━━━━━━━━━━━━━
🆔 آیدی کاربر: USER-ID
👤 نام: NAME
🔖 یوزرنیم: USERNAME
💰 مبلغ: PRICE تومان
📦 تعداد اکانت: ACCOUNT-COUNT
✏️ نام سرویس: REMARK",
'invite_buy_new_account'=>"🎉 خرید زیرمجموعه
━━━━━━━━━━━━━━
🆔 آیدی کاربر: USER-ID
👤 نام: NAME
🔖 یوزرنیم: USERNAME
💰 مبلغ: PRICE تومان
✏️ نام سرویس: REMARK
🗂 سفارش: FILENAME",
    'renew_order_sent'=>"✅ درخواست تمدید شما ثبت شد.
پس از بررسی و تمدید، از همین‌جا به شما اطلاع می‌دهیم. ممنون از صبوری‌تان 🙏",
'renew_account_request_message'=>"♻️ تمدید سرویس ( TYPE )
━━━━━━━━━━━━━━
🆔 آیدی کاربر: USER-ID
👤 نام: NAME
🔖 یوزرنیم: USERNAME
💰 مبلغ: PRICE تومان
✏️ نام سرویس: REMARK
📊 حجم: VOLUME گیگ
⏰ مدت: DAYS روز",
'increase_account_request_message'=>"⏫ درخواست افزایش ( TYPE سرویس )
━━━━━━━━━━━━━━
🆔 آیدی کاربر: USER-ID
👤 نام: NAME
🔖 یوزرنیم: USERNAME
✏️ نام سرویس: REMARK
➕ مقدار افزایش TYPE: INCREASE گیگ/روز
💰 مبلغ: PRICE تومان",
    'waiting_message'=>'⏳ لطفاً چند لحظه صبر کنید…',
    'join_channel_message'=>"📢 برای استفاده از ربات، ابتدا در کانال زیر عضو شوید.

✅ بعد از عضویت، دکمه «عضو شدم» را بزنید.

",
    'bot_is_updating'=> "🛠 ربات در حال به‌روزرسانی است. چند دقیقه دیگر دوباره امتحان کنید.",
    'select_one_to_show_detail'=> "📦 یکی از سرویس هاتو انتخاب کن و مشخصات کاملش رو ببین :",
    'you_dont_have_config'=>'ℹ️ هنوز کانفیگی ندارید. از بخش «خرید کانفیگ» اولین سرویس خود را بخرید.',
    'no_order_found'=> "ℹ️ موردی پیدا نشد.",
    'config_details_message'=>"🔘 وضعیت: STATE
📦 نام کانفیگ: NAME

🔗 لینک اتصال: CONNECT-LINK

🔄 لینک سابسکریپشن: SUB-LINK
",
    'please_wait_message'=>"⏳ لطفاً صبر کنید…",
    'send_only_number'=> "🔢 لطفاً فقط عدد بفرستید.",
    'change_bot_settings_message'=>'⚙️ تنظیمات ربات
هر امکانی که استفاده نمی‌کنید را خاموش کنید.',
    'saved_successfuly'=>"✅ با موفقیت ذخیره شد.",
    'invited_user_joined_message'=>"🎉 یک نفر با لینک دعوت شما وارد ربات شد.",
    'please_select_from_below_buttons'=>"👇 لطفاً فقط از دکمه زیر استفاده کنید.",
    'use_iranian_number_only'=>"⚠️ لطفاً فقط با شماره ایران اقدام کنید.",
    'phone_confirmed'=>"✅ شماره شما تأیید شد.",
    'send_your_phone_number'=>"📱 برای استفاده از ربات، شماره تماس خود را با دکمه زیر ارسال کنید 👇",
    'start_message'=>'👋 به ربات SmileXray خوش آمدید

🌐 اینترنت آزاد، پرسرعت و پایدار — بدون هیچ محدودیتی

⚡️ سرورهای پرسرعت با کیفیت بالا
🛡 اتصال امن و پایدار
🎧 پشتیبانی تا آخرین روز سرویس

یکی از گزینه‌های زیر را انتخاب کنید 👇',
    'new_member_joined'=>"👤 عضو جدید ربات
━━━━━━━━━━━━━━
نام: FULLNAME
یوزرنیم: @USERNAME
آیدی عددی: USERID

💡 می‌توانید با دکمه زیر برایش پیام خوشامد یا پیشنهاد ویژه بفرستید.",
    "not_joine_yet"=>"⚠️ هنوز در کانال عضو نشده‌اید.",
    'insert_discount_code'=>"🏷 کد تخفیف خود را وارد کنید:",
    "not_valid_discount_code"=>"⚠️ این کد تخفیف معتبر نیست یا منقضی شده است.",
    'valid_discount_code'=>"✅ کد تخفیف اعمال شد.
💰 مبلغ تخفیف: AMOUNT تومان",
'used_discount_code'=>"🏷 استفاده از کد تخفیف
━━━━━━━━━━━━━━
🆔 آیدی کاربر: USERID
👤 نام: NAME
🔖 یوزرنیم: USERNAME
🏷 کد: DISCOUNTCODE
💰 مبلغ تخفیف: AMOUNT تومان",
"send_config_uuid"=>"🔍 لینک کانفیگ یا UUID آن را بفرستید تا مشخصات کامل را نمایش دهیم.",
'not_correct_text'=>"⚠️ متن واردشده معتبر نیست.",
'receving_information'=>"⏳ در حال دریافت اطلاعات…",
'request_agency_message'=>"🤝 درخواست نمایندگی
━━━━━━━━━━━━━━
🆔 آیدی کاربر: USERID
👤 نام: NAME
🔖 یوزرنیم: USERNAME",
    'agency_request_sent'=>"✅ درخواست نمایندگی شما ثبت شد. نتیجه از همین‌جا اعلام می‌شود.",
    'agency_request_already_sent'=>"ℹ️ درخواست شما قبلاً ثبت شده و در حال بررسی است.",
    'agency_request_declined'=>"❌ درخواست نمایندگی شما تأیید نشد.",
    'agency_request_approved'=>"🎉 درخواست نمایندگی شما تأیید شد. از منوی اصلی وارد پنل نمایندگی شوید.",
    'send_agent_discount_percent' =>"🏷 درصد تخفیف این نماینده را وارد کنید (مثلاً 10):",
    'agent_setting_message' =>"🤝 پنل نمایندگی
━━━━━━━━━━━━━━
از این بخش می‌توانید خرید تکی و عمده انجام دهید و کانفیگ‌های خریداری‌شده را مدیریت کنید.",
    'selling_is_off'=>"⏸ فروش در حال حاضر متوقف است. کمی بعد دوباره سر بزنید.",
    'no_server_available'=>"⚠️ در حال حاضر سرور فعالی برای فروش وجود ندارد. کمی بعد دوباره امتحان کنید.",
    'buy_sub_select_location' => '🛒 خرید کانفیگ  ·  مرحله ۱ از ۳
━━━━━━━━━━━━━━
🌍 لوکیشن مورد نظر خود را انتخاب کنید:',
    'the_bot_in_not_admin' => "⚠️ ربات هنوز در کانال ادمین نیست. اول ربات را در کانال ادمین کنید و بعد آیدی کانال را بفرستید.",
    'category_not_avilable'=>"ℹ️ برای این سرور دسته‌بندی‌ای وجود ندارد.",
    'receive_categories'=>"⏳ در حال دریافت دسته‌بندی‌ها…",
    'buy_sub_select_category'=> "🛒 خرید کانفیگ  ·  مرحله ۲ از ۳
━━━━━━━━━━━━━━
🗂 دسته‌بندی مورد نظر را انتخاب کنید:",
    'no_plan_available'=>"ℹ️ در این دسته‌بندی پلنی وجود ندارد.",
    'receive_plans'=>"⏳ در حال دریافت پلن‌ها…",
    'buy_sub_select_plan'=> "🛒 خرید کانفیگ  ·  مرحله ۳ از ۳
━━━━━━━━━━━━━━
📋 پلن مورد نظر را انتخاب کنید:",
    'buy_custom_plan'=>'➕ ساخت پلن دلخواه',
    'select_one_plan_to_edit'=>"📋 پلنی را که می‌خواهید ویرایش کنید انتخاب کنید:",
    'enter_account_amount' => "🔢 تعداد اکانت را وارد کنید (حداکثر 6 عدد در هر بار).

⚠️ ساخت تعداد زیاد در یک مرحله ممکن است پنل را کند کند.",
    'send_positive_number'=>"⚠️ لطفاً عددی بزرگ‌تر از صفر وارد کنید.",
    'buy_subscription_detail'=>"🧾 <b>پیش‌فاکتور شما</b>

<blockquote>📋 پلن: <b>PLAN-NAME</b>
📝 DESCRIPTION

💎 مبلغ: <b>PRICE</b></blockquote>

روش پرداخت را انتخاب کنید 👇",
    'buy_much_subscription_detail'=>"🧾 <b>پیش‌فاکتور شما</b>

<blockquote>📋 پلن: <b>PLAN-NAME</b>
📦 تعداد اکانت: <b>ACCOUNT-COUNT</b>
💵 قیمت هر اکانت: PRICE
📝 DESCRIPTION

💎 مبلغ کل: <b>TOTAL-PRICE</b></blockquote>

روش پرداخت را انتخاب کنید 👇",
    'buy_custom_subscription_detail'=>"🧾 <b>پیش‌فاکتور شما</b>

<blockquote>📋 پلن: <b>PLAN-NAME</b>
📊 حجم: <b>VOLUME</b> گیگ
⏰ مدت: <b>DAYS</b> روز
📝 DESCRIPTION

💎 مبلغ: <b>PRICE</b></blockquote>

روش پرداخت را انتخاب کنید 👇",
    "agents_list" => "🤝 لیست نمایندگان
━━━━━━━━━━━━━━
برای دیدن آمار فروش، روی نام نماینده بزنید. از همین بخش می‌توانید درصد تخفیف تعیین کنید یا نماینده را حذف کنید.",
    'agent_deleted_successfuly'=>"✅ نماینده حذف شد.",
    'agent_details'=>'🤝 اطلاعات نماینده AGENT-NAME
━━━━━━━━━━━━━━
ستون راست: درآمد · ستون چپ: تعداد خرید',
    'send_config_remark'=>"✏️ نام (ریمارک) کانفیگ را وارد کنید:",
    'forward_your_message'=>"↪️ پیام مورد نظر را برای ربات فوروارد کنید:",
    "enter_ticket_title"=>"🎫 موضوع تیکت را بنویسید:",
    "enter_ticket_description"=> "✍️ متن یا تصویر مشکل خود را ساده و کوتاه بفرستید:",
    "sent_config_to_user"=> '✅ کانفیگ برای کاربر ارسال شد.
✏️ نام: REMARK
📊 حجم: VOLUME گیگ
⏰ مدت: DAYS روز',
    "renewed_config_to_user"=> '✅ کانفیگ کاربر تمدید شد.
✏️ نام: REMARK
📊 حجم: VOLUME گیگ
⏰ مدت: DAYS روز',
    'sending_config_to_user'=>'⏳ در حال ساخت و ارسال کانفیگ…',
    'config_not_found'=>"⚠️ مشکلی پیش آمد. لطفاً دوباره از ابتدا امتحان کنید.",
    'incorrect_config_name'=>"⚠️ نام واردشده معتبر نیست. فقط از حروف انگلیسی و عدد استفاده کنید.",
    'pay_with_tron_wallet'=>"💎 <b>پرداخت با ترون (TRX)</b>
━━━━━━━━━━━━━━
مبلغ <b>AMOUNT</b> ترون را به آدرس زیر واریز کنید و سپس هش تراکنش (TXID) را همین‌جا بفرستید:

<code>TRON-WALLET</code>",
    'incorrect_tax_id'=>"⚠️ هش تراکنش (TXID) معتبر نیست.",
    'used_tax_id'=>"⚠️ این هش تراکنش قبلاً استفاده شده است.",
    'in_review_tax_id'=>"⏳ تراکنش شما در صف بررسی قرار گرفت. نتیجه از همین‌جا اعلام می‌شود.",
    'user_taxid_rejected'=>"❌ تراکنش ناموفق TYPE (ترون)
━━━━━━━━━━━━━━
🆔 آیدی کاربر: USERID
👤 نام: NAME
🔖 یوزرنیم: USERNAME
#️⃣ TXID: TAXID

<b>پس از 5 بار بررسی تأیید نشد.</b>",
    'your_taxid_rejected'=>"❌ تراکنش TYPE شما با هش TAXID

<b>پس از 5 بار بررسی تأیید نشد.</b>",
    'incorrect_user_taxid_rejected'=>"❌ تراکنش ناموفق TYPE (ترون)
━━━━━━━━━━━━━━
🆔 آیدی کاربر: USERID
👤 نام: NAME
🔖 یوزرنیم: USERNAME
#️⃣ TXID: TAXID

<b>به دلیل اطلاعات نادرست تراکنش رد شد.</b>",
    'your_incorrect_taxid_rejected'=>"❌ تراکنش TYPE شما با هش TAXID

<b>به دلیل اطلاعات نادرست تراکنش رد شد.</b>",
    'partially_paid_user_taxid'=>"❌ تراکنش ناموفق TYPE (ترون)
━━━━━━━━━━━━━━
🆔 آیدی کاربر: USERID
👤 نام: NAME
🔖 یوزرنیم: USERNAME
#️⃣ TXID: TAXID

<b>مبلغ تراکنش با مبلغ سفارش یکی نبود.</b>",
    'you_have_partially_paid'=>"❌ تراکنش TYPE شما با هش TAXID

<b>مبلغ تراکنش با مبلغ سفارش یکی نبود.</b>",
    'agent_discount_settings'=>"🏷 تخفیف‌های نماینده AGENT-NAME",
    'config_doesnt_exist'=>"⚠️ روی سرور پیدا نشد"
];

$buttonValues = [
    'bot_reports'=>"📊 آمار و درآمد",
    'message_to_user'=>"✉️ پیام به کاربر",
    'user_reports'=>"🔑 اطلاعات کاربر",
    'admins_list'=>"👮 ادمین‌ها",
    'increase_wallet'=>"➕ افزایش موجودی",
    'decrease_wallet'=>"➖ کاهش موجودی",
    'create_account'=>"🧩 ساخت اکانت انبوه",
    'ban_user'=>"🚫 مسدود کردن کاربر",
    'unban_user'=>"✅ رفع مسدودی",
    'server_settings'=>'🖥 سرورها',
    'categories_settings'=>'🗂 دسته‌بندی‌ها',
    'plan_settings'=>'📋 پلن‌ها',
    'discount_settings'=>"🏷 کدهای تخفیف",
    'main_button_settings'=>"🔘 دکمه‌های سفارشی منو",
    'gateways_settings'=>'💳 درگاه‌ها و کانال‌ها',
    'bot_settings'=>'⚙️ تنظیمات ربات',
    'tickets_list'=>'🎫 تیکت‌ها',
    'message_to_all'=>"📢 پیام همگانی",
    'forward_to_all'=>"↪️ فوروارد همگانی",
    'back_to_main'=>'🏠 منوی اصلی',
    'cart_to_cart'=>"💳 کارت به کارت",
    'now_payment_gateway'=>"🌐 پرداخت ارزی (NowPayments)",
    'zarinpal_gateway'=> "🏦 درگاه زرین‌پال",
    'nextpay_gateway'=>"🏦 درگاه نکست‌پی",
    'weswap_gateway'=>"💱 درگاه ارزی ریالی",
    'approve' => '✅ تأیید',
    'approved' => '✅ تأیید شد',
    'decline' => '❌ رد',
    'declined' => '❌ رد شد',
    'back_button'=> "🔙 برگشت",
    'renew_connection_link'=>"🚷 قطع دسترسی",
    'update_config_connection'=>"⏳ آپدیت کانفیگ",
    'increase_config_volume'=>"🩸 افزایش حجم",
    'increase_config_days'=>"📅 افزایش زمان",
    'renew_config'=>'♻️ تمدید سرویس',
    'change_config_location'=>'🌍 تغییر لوکیشن',
    'selected_protocol'=>"🧬 پروتکل",
    'volume_left'=>"📊 حجم باقی‌مانده",
    'expire_date'=>"⏳ تاریخ انقضا",
    'buy_date'=>"🗓 تاریخ خرید",
    'plan_name'=>"🗂 پلن",
    'on'=>"✅ روشن",
    'off'=>"⬜️ خاموش",
    'active'=>"🟢 فعال",
    'deactive'=>"🔴 غیرفعال",
    'send_phone_number'=>'📱 ارسال شماره',
    'send_message_to_user'=>"✉️ ارسال پیام به کاربر",
    'cancel' => '😪 منصرف شدم بیخیال',
    'join_channel'=>"📢 عضویت در کانال",
    'have_joined'=>"✅ عضو شدم",
    'gift_volume_day'=>"🎁 هدیه حجم و زمان",
    'test_account'=>"🎁 اکانت تست رایگان",
    'invite_friends'=>"🎉 دعوت دوستان",
    'my_info'=>"👤 حساب کاربری",
    'my_subscriptions'=>'📦 کانفیگ‌های من',
    'buy_subscriptions'=>'🛒 خرید کانفیگ',
    'shared_existence'=>"🌍 موجودی سرورها",
    'individual_existence'=>"🌐 موجودی اختصاصی",
    'application_links'=>'📲 آموزش و نرم‌افزارها',
    'my_tickets'=>"🎧 پشتیبانی",
    'search_config'=>"🔍 مشخصات کانفیگ",
    'delete_config'=>"🗑 حذف کانفیگ",
    'pay_with_wallet' => "👛 پرداخت از کیف پول",
    'request_agency' =>"🤝 درخواست نمایندگی",
    'agency_setting' =>"🤝 پنل نمایندگی",
    'agent_one_buy'=>"➕ خرید تکی",
    'agent_much_buy'=>"📦 خرید عمده",
    'agent_bought_accounts'=>"تعداد خرید",
    'agent_joined_date'=>"تاریخ عضویت",
    'agent_agency_date'=>"تاریخ نمایندگی",
    "agent_list"=>"🤝 لیست نمایندگان",
    'search_agent_config'=>"🔍 جستجوی کانفیگ",
    'search_admin_config'=>"🔍 جستجوی کانفیگ کاربر",
    'sharj'=>"💳 شارژ کیف پول",
    "qr_config"=>"🔳 QR کانفیگ",
    "qr_sub"=>"🔳 QR ساب",
    'start_bot'=>"▶️ شروع ربات",
    'enable_config'=>"▶️ فعال‌سازی کانفیگ",
    'disable_config'=>"⏸ غیرفعال‌سازی کانفیگ",
    "tron_gateway"=>"💎 پرداخت با ترون",
    'plan_discount'=>"روی پلن",
    'server_discount'=>"روی سرور"
];

/* Older button texts still on users' reply keyboards keep working after an update. */
const OV_OLD_BUTTON_TEXT = [
    '✖️ انصراف' => 'cancel',
    '⤵️ برگرد به منوی اصلی ' => 'back_to_main',
    '⤵️ برگرد به منوی اصلی' => 'back_to_main',
];

include __DIR__ . "/values_ref.php";   // texts of the reference bot for keys we did not have
