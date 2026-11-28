<?php
/* فقط ذخیره می‌کند؛ هیچ اطلاعاتی از دیتابیس برنمی‌گرداند */
require __DIR__ . '/lib.php';
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function out(int $code, array $data): void { http_response_code($code); echo json_encode($data); exit; }
function text($v, int $max): ?string {
    if (!is_string($v)) return null;
    $v = trim($v);
    return preg_match('/^[^\p{Cc}<>]{1,' . $max . '}$/u', $v) ? $v : null;
}
function hex32($v): bool { return is_string($v) && preg_match('/^[a-f0-9]{32}$/D', $v) === 1; }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') out(405, ['ok' => false]);
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) out(415, ['ok' => false]);
$raw = file_get_contents('php://input', false, null, 0, 65537);
if (strlen($raw) > 65536) out(413, ['ok' => false]);
$in = json_decode($raw, true);
if (!is_array($in) || !hex32($in['token'] ?? null) || !is_array($in['student'] ?? null)) out(422, ['ok' => false]);

$s = $in['student'];
$st = [];
foreach (['first' => 40, 'last' => 60, 'province' => 40, 'city' => 40, 'school' => 80] as $f => $max) {
    $st[$f] = text($s[$f] ?? null, $max);
    if ($st[$f] === null) out(422, ['ok' => false]);
}
$grade = $s['grade'] ?? null;
$gender = $s['gender'] ?? null;
if (!is_int($grade) || $grade < 0 || $grade > 11 || !in_array($gender, ['f', 'm'], true)) out(422, ['ok' => false]);
$results = $in['results'] ?? [];
if (!is_array($results) || count($results) > 50) out(422, ['ok' => false]);

try {
    $db = db();
    if (too_many('api:' . ip_hash(), 120)) out(429, ['ok' => false]);
    $skey = implode('|', [...array_values($st), $grade]);
    $db->beginTransaction();
    $q = $db->prepare('SELECT id FROM students WHERE token = ? AND skey = ?');
    $q->execute([$in['token'], $skey]);
    $id = $q->fetchColumn();
    if ($id === false) {
        $c = $db->prepare('SELECT COUNT(*) FROM students WHERE ip = ? AND created > ?');
        $c->execute([ip_hash(), time() - 3600]);
        if ((int)$c->fetchColumn() >= 200) { $db->rollBack(); out(429, ['ok' => false]); }
        $db->prepare('INSERT INTO students(token, skey, first, last, province, city, school, grade, gender, ip, created, updated) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)')
           ->execute([$in['token'], $skey, $st['first'], $st['last'], $st['province'], $st['city'], $st['school'], $grade, $gender, ip_hash(), time(), time()]);
        $id = $db->lastInsertId();
    } else {
        $db->prepare('UPDATE students SET updated = ? WHERE id = ?')->execute([time(), $id]);
    }
    $c = $db->prepare('SELECT COUNT(*) FROM results WHERE student_id = ?');
    $c->execute([$id]);
    $have = (int)$c->fetchColumn();
    $ins = $db->prepare('INSERT OR IGNORE INTO results(student_id, uid, part, level, good, total, status, time) VALUES(?,?,?,?,?,?,?,?)');
    foreach ($results as $r) {
        if (!is_array($r) || !hex32($r['uid'] ?? null) || $have >= 5000) continue;
        $part = text($r['part'] ?? null, 150);
        $good = $r['good'] ?? null; $total = $r['total'] ?? null; $time = $r['time'] ?? null;
        if ($part === null || !is_int($good) || !is_int($total) || $total < 1 || $total > 100 || $good < 0 || $good > $total) continue;
        if (!in_array($r['level'] ?? null, ['e', 'm', 'h'], true) || !in_array($r['status'] ?? null, ['done', 'cheat'], true) || !is_int($time) || $time < 0) continue;
        $ins->execute([$id, $r['uid'], $part, $r['level'], $good, $total, $r['status'], min(intdiv($time, 1000), time())]);
        $have += $ins->rowCount();
    }
    $db->commit();
    out(200, ['ok' => true]);
} catch (Throwable $e) {
    error_log('mathcity api: ' . $e->getMessage());
    out(500, ['ok' => false]);
}
