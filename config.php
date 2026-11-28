<?php
// رمز صفحهٔ مدیریت (admin.php). حتماً یک رمز قوی، دست‌کم ۱۰ نویسه، بین دو کوتیشن بنویس.
// تا وقتی خالی است، صفحهٔ مدیریت بسته می‌ماند.
define('ADMIN_PASSWORD', '');

// جای فایل دیتابیس. اگر هاست اجازه می‌دهد، بهتر است پوشه‌ای بیرون از public_html باشد.
// مثال: define('DATA_DIR', '/home/USERNAME/mathcity_data');
define('DATA_DIR', __DIR__ . '/data');
