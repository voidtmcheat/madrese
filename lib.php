<?php
require __DIR__ . '/config.php';

/* دیتابیس در اولین درخواست خودش ساخته می‌شود */
function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $dir = DATA_DIR;
    if (!is_dir($dir) && !mkdir($dir, 0700, true) && !is_dir($dir)) throw new RuntimeException('data dir');
    // جلوگیری از دانلود مستقیم
    if (!is_file("$dir/.htaccess")) file_put_contents("$dir/.htaccess", "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
    if (!is_file("$dir/index.html")) file_put_contents("$dir/index.html", '');
    // نام تصادفی برای فایل دیتابیس (برای سرورهایی که .htaccess را نمی‌خوانند)
    $keyFile = "$dir/key.php";
    $h = @fopen($keyFile, 'x');
    if ($h) { fwrite($h, "<?php return 'db_" . bin2hex(random_bytes(16)) . ".sqlite';\n"); fclose($h); }
    $name = null;
    for ($i = 0; $i < 20; $i++) {
        clearstatcache();
        if (filesize($keyFile) > 40) { $name = include $keyFile; break; }
        usleep(50000);
    }
    if (!is_string($name)) throw new RuntimeException('key file');
    $p = new PDO("sqlite:$dir/$name", null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
    $p->exec('PRAGMA busy_timeout = 5000');
    $p->exec('PRAGMA foreign_keys = ON');
    $p->exec('CREATE TABLE IF NOT EXISTS students(
        id INTEGER PRIMARY KEY AUTOINCREMENT, token TEXT NOT NULL, skey TEXT NOT NULL,
        first TEXT, last TEXT, province TEXT, city TEXT, school TEXT, grade INTEGER, gender TEXT,
        ip TEXT, created INTEGER, updated INTEGER, UNIQUE(token, skey))');
    $p->exec('CREATE TABLE IF NOT EXISTS results(
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        student_id INTEGER NOT NULL REFERENCES students(id) ON DELETE CASCADE,
        uid TEXT NOT NULL, part TEXT, level TEXT, good INTEGER, total INTEGER, status TEXT, time INTEGER,
        UNIQUE(student_id, uid))');
    $p->exec('CREATE TABLE IF NOT EXISTS hits(k TEXT, win INTEGER, n INTEGER, PRIMARY KEY(k, win))');
    return $pdo = $p;
}

function ip_hash(): string { return substr(hash('sha256', $_SERVER['REMOTE_ADDR'] ?? ''), 0, 24); }

/* محدودیت تعداد درخواست در هر دقیقه */
function too_many(string $key, int $limit): bool {
    $win = intdiv(time(), 60);
    db()->prepare('DELETE FROM hits WHERE win < ?')->execute([$win - 2]);
    db()->prepare('INSERT INTO hits(k, win, n) VALUES(?, ?, 1) ON CONFLICT(k, win) DO UPDATE SET n = n + 1')->execute([$key, $win]);
    $q = db()->prepare('SELECT n FROM hits WHERE k = ? AND win = ?');
    $q->execute([$key, $win]);
    return (int)$q->fetchColumn() > $limit;
}
