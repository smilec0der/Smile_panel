# Smile_panel

پنل مدیریت اشتراک Smile VPN برای لینوکس AMD64، بر پایهٔ [vpn-ui 1.9.4](https://github.com/Sir-MmD/vpn-ui/tree/9b5b5b1d18a8999aedceb5ba1756fb15194c84e2)

## Quick Install | نصب سریع

تا وقتی مخزن خصوصی است، دانلود با curl بدون توکن خطای ۴۰۴ می‌دهد. برای نصب آفلاین، با حساب مجاز [بستهٔ لینوکس](https://github.com/smilec0der/Smile_panel/releases/tag/v1.9.4-smile.2) و [smile-auto.py](https://github.com/smilec0der/Smile_panel/blob/smile-installer/smile-auto.py) را دانلود کنید. روی رایانه با Python 3.11 یا جدیدتر دستور زیر را اجرا کنید.

```bash
python3 sales/build_offline.py smile-auto.py Smile_panel-linux-amd64.zip Smile-2.pyz
```

فایل Smile-2.pyz را به /root سرور منتقل کنید و `sudo python3 /root/Smile-2.pyz` را اجرا کنید.

### روش دانلود مستقیم در مخزن عمومی

برای ارتقای پنل فعال **vpn-ui 1.9.4** روی لینوکس **AMD64** با **systemd**، دستور زیر را روی سرور اجرا کنید. به Python 3 و curl نیاز دارید. نصب روی سرور خالی پشتیبانی نمی‌شود.

```bash
curl -fsSL https://raw.githubusercontent.com/smilec0der/Smile_panel/smile-installer/smile-auto.py | sudo python3 -
```

[نصب‌کننده](https://github.com/smilec0der/Smile_panel/blob/smile-installer/smile-auto.py) مسیر پنل و دیتابیس را پیدا می‌کند، نسخهٔ کامپایل‌شده را در صورت عمومی بودن مخزن بدون توکن دانلود می‌کند و پیش از جایگزینی فایل اجرایی، از آن و دیتابیس پشتیبان می‌گیرد. هنگام ارتقا سرویس برای مدت کوتاهی متوقف می‌شود.

## بات فروش و مینی‌اپ تلگرام

[راهنمای راه‌اندازی فروشگاه Smile](sales/README.md) شامل نصب روی میزبان HTTPS، اتصال بات به پنل، انتخاب چند اینباند و تنظیم نمایش پلن‌هاست. دستور ارتقای بالا فقط پنل را به‌روز می‌کند. بات PHP و MariaDB جداگانه نصب می‌شوند.

## مدیریت مشتری

در تنظیمات، Subscription را با نشانی HTTPS فعال کنید. در Clients برای مشتری شناسهٔ اشتراک یکتا بسازید و «کپی لینک ساب» را بزنید. این نشانی اجازهٔ دانلود فایل‌های شخصی و کلیدهای اتصال را می‌دهد. آن را محرمانه نگه دارید.

صفحهٔ فارسی میزان مصرف، حجم باقی‌مانده و فعالیت ۹۰ ثانیهٔ اخیر را نشان می‌دهد. هر دقیقه در تب فعال فقط آمار خوانده می‌شود. بسته به ورودی‌های مشتری، فایل‌های VPN، اطلاعات ورود یا متن کانفیگ نمایش داده می‌شود. در V2Box همان نشانی را به عنوان Subscription اضافه کنید. نحوهٔ نمایش حجم و تاریخ انقضا به برنامه بستگی دارد.

دکمهٔ خروجی ساب در Clients لینک‌های انتخابی را در فایل متنی ذخیره می‌کند. بدون انتخاب، تمام نتایج جستجو ذخیره می‌شوند. این فایل را عمومی نکنید.

در فرم مشتری، تعداد دستگاه‌های همزمان را از ۱ تا ۳ انتخاب کنید. سقف هر ورودی اولویت دارد. در WireGuard نوع wg-c برای هر دستگاه یک کلید و برای هر مقصد یک فایل صادر می‌شود. این تنظیم به هر ورودی جداگانه اعمال می‌شود. حساب‌های قدیمی بدون سقف اختصاصی از تنظیم ورودی استفاده می‌کنند.

## ساخت

GitHub Actions روی شاخهٔ main گردش کار Smile Linux را اجرا می‌کند. پس از موفقیت، بستهٔ Smile_panel-linux-amd64 را از همان اجرا دریافت کنید. ساخت محلی به Linux، Docker، Git، ابزارهای توسعهٔ C و نسخهٔ Go مشخص‌شده در go.mod نیاز دارد.

    git submodule update --init --recursive
    bash build.sh
    go test ./web/service -run '^TestSmile'
    go test ./sub ./web -run 'Smile|Template|SubConfig'

## ارتقای نصب استاندارد ۱.۹.۴

پیش از ارتقا، نسخهٔ پشتیبان مستقل بگیرید. بستهٔ ساخته‌شده را در یک پوشهٔ خالی خارج از /opt/vpn-ui استخراج کنید. از داخل همان پوشه اجرا کنید.

    sha256sum -c SHA256SUMS
    sudo python3 smile-upgrade.py

اسکریپت به سرویس فعال systemd، فایل اجرایی vpn-ui-amd64 و دیتابیس vpn-ui.db در /opt/vpn-ui نیاز دارد. اگر مسیر متفاوت است، ابتدا مسیر نصب را بررسی کنید. اسکریپت برای نصب تازه طراحی نشده است. هنگام جایگزینی، سرویس موقتاً قطع می‌شود. اسکریپت از فایل اجرایی و دیتابیس پشتیبان می‌گیرد و در صورت شکست بررسی راه‌اندازی، فایل اجرایی قبلی را بازمی‌گرداند. دیتابیس به‌طور خودکار بازیابی نمی‌شود.

## License

Modified distribution under GPL-3.0. See LICENSE and README.upstream.md for upstream credits. Third-party marks belong to their owners. Space Grotesk is distributed with its embedded OFL notice.
