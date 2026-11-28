<?php
require __DIR__ . '/lib.php';
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'");
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict', 'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off']);
session_name('mcadmin');
session_start();

function h($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function page(string $body): void {
    echo '<!doctype html><html lang="fa" dir="rtl"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex"><title>مدیریت</title><style>body{font-family:tahoma,sans-serif;margin:16px;line-height:1.9}.wrap{overflow-x:auto}table{border-collapse:collapse;width:100%}td,th{border:1px solid #bbb;padding:6px;text-align:right}input,button{font:inherit;padding:6px 10px}form{margin:8px 0}</style><body>' . $body . '</body></html>';
    exit;
}
if (strlen(ADMIN_PASSWORD) < 10) page('<p>صفحهٔ مدیریت بسته است. در فایل config.php رمزی با دست‌کم ۱۰ نویسه برای ADMIN_PASSWORD بگذار.</p>');

$post = ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST';
if (empty($_SESSION['admin'])) {
    $msg = '';
    if ($post && is_string($_POST['password'] ?? null)) {
        if (too_many('login:' . ip_hash(), 5)) $msg = 'تلاش زیاد بود؛ یک دقیقه صبر کن.';
        elseif (hash_equals(ADMIN_PASSWORD, $_POST['password'])) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            $_SESSION['csrf'] = bin2hex(random_bytes(16));
            header('Location: admin.php'); exit;
        } else $msg = 'رمز درست نیست.';
    }
    page('<h2>ورود مدیر</h2><p>' . h($msg) . '</p><form method="post"><input type="password" name="password" required placeholder="رمز"> <button>ورود</button></form>');
}
if ($post) {
    if (!hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) { http_response_code(403); page('<p>درخواست نامعتبر</p>'); }
    if (isset($_POST['logout'])) $_SESSION = [];
    if (isset($_POST['delete'])) db()->prepare('DELETE FROM students WHERE id = ?')->execute([(int)$_POST['delete']]);
    header('Location: admin.php'); exit;
}
$csrf = '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">';
$grades = ['اول','دوم','سوم','چهارم','پنجم','ششم','هفتم','هشتم','نهم','دهم','یازدهم','دوازدهم'];
$id = (int)($_GET['id'] ?? 0);
if ($id) {
    $q = db()->prepare('SELECT * FROM students WHERE id = ?'); $q->execute([$id]); $s = $q->fetch();
    if (!$s) page('<p>پیدا نشد. <a href="admin.php">برگشت</a></p>');
    $q = db()->prepare('SELECT * FROM results WHERE student_id = ? ORDER BY time DESC LIMIT 500'); $q->execute([$id]);
    $rows = '';
    $lv = ['e' => 'آسان', 'm' => 'متوسط', 'h' => 'سخت'];
    $tz = new DateTimeZone('Asia/Tehran');
    foreach ($q as $r) {
        $when = (new DateTime('@' . $r['time']))->setTimezone($tz)->format('Y-m-d H:i');
        $rows .= '<tr><td>' . h($r['part']) . '</td><td>' . h($lv[$r['level']]) . '</td><td>' . ($r['status'] === 'cheat' ? '🚫 تقلب' : h($r['good'] . ' از ' . $r['total'])) . '</td><td dir="ltr">' . h($when) . '</td></tr>';
    }
    page('<p><a href="admin.php">→ فهرست</a></p><h2>' . h($s['first'] . ' ' . $s['last']) . '</h2><div class="wrap"><table><tr><th>بخش</th><th>سطح</th><th>نتیجه</th><th>زمان (تاریخ میلادی)</th></tr>' . $rows . '</table></div><form method="post">' . $csrf . '<input type="hidden" name="delete" value="' . $id . '"><label><input type="checkbox" required> مطمئنم</label> <button>حذف این دانش‌آموز و نتیجه‌هایش</button></form>');
}
$n = max(0, (int)($_GET['p'] ?? 0));
$list = db()->query("SELECT s.*, COUNT(CASE WHEN r.status = 'done' THEN 1 END) done, COUNT(CASE WHEN r.status = 'cheat' THEN 1 END) cheat, SUM(CASE WHEN r.status = 'done' THEN r.good END) good, SUM(CASE WHEN r.status = 'done' THEN r.total END) total FROM students s LEFT JOIN results r ON r.student_id = s.id GROUP BY s.id ORDER BY s.updated DESC LIMIT 100 OFFSET " . ($n * 100))->fetchAll();
$rows = '';
foreach ($list as $s) {
    $pct = $s['total'] ? round($s['good'] * 100 / $s['total']) . '٪' : '-';
    $rows .= '<tr><td><a href="admin.php?id=' . (int)$s['id'] . '">' . h($s['first'] . ' ' . $s['last']) . '</a></td><td>' . h($grades[$s['grade']]) . '</td><td>' . h($s['school']) . '</td><td>' . h($s['city']) . '</td><td>' . (int)$s['done'] . '</td><td>' . h($pct) . '</td><td>' . (int)$s['cheat'] . '</td></tr>';
}
$count = (int)db()->query('SELECT COUNT(*) FROM students')->fetchColumn();
$nav = ($n ? '<a href="admin.php?p=' . ($n - 1) . '">قبلی</a> ' : '') . (($n + 1) * 100 < $count ? '<a href="admin.php?p=' . ($n + 1) . '">بعدی</a>' : '');
page('<h2>دانش‌آموزها (' . $count . ')</h2><div class="wrap"><table><tr><th>نام</th><th>پایه</th><th>مدرسه</th><th>شهر</th><th>دورها</th><th>درستی</th><th>تقلب</th></tr>' . $rows . '</table></div><p>' . $nav . '</p><form method="post">' . $csrf . '<button name="logout" value="1">خروج</button></form>');
