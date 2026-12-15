<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/body.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

function normalize_measured_date($value): string
{
    if ($value === null || $value === '') {
        return date('Y-m-d');
    }
    $s = trim((string)$value);
    $dt = DateTime::createFromFormat('Y-m-d', $s);
    if ($dt === false || $dt->format('Y-m-d') !== $s) {
        json_out(['error' => '日期格式应为 YYYY-MM-DD'], 422);
    }
    if ($s > date('Y-m-d')) {
        json_out(['error' => '不能记录未来的日期'], 422);
    }
    return $s;
}

if ($method === 'GET') {
    $stmt = $pdo->prepare(
        'SELECT id, weight_kg, body_fat_pct, measured_at
         FROM body_metrics WHERE user_id = ?
         ORDER BY measured_at DESC, id DESC
         LIMIT 60'
    );
    $stmt->execute([$uid]);

    $rows = [];
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = [
            'id' => (int)$r['id'],
            'weight_kg' => (float)$r['weight_kg'],
            'body_fat_pct' => $r['body_fat_pct'] === null ? null : (float)$r['body_fat_pct'],
            'measured_at' => $r['measured_at'],
        ];
    }
    json_out(['records' => $rows]);
}

if ($method === 'POST') {
    $in = json_input();

    $weight = (float)($in['weight_kg'] ?? 0);
    if ($weight < 30 || $weight > 300) {
        json_out(['error' => '体重需在 30–300 kg 之间'], 422);
    }

    $hasBodyFat = array_key_exists('body_fat_pct', $in);
    $bodyFat = null;
    if ($hasBodyFat && $in['body_fat_pct'] !== null && $in['body_fat_pct'] !== '') {
        $bodyFat = (float)$in['body_fat_pct'];
        if ($bodyFat < 3 || $bodyFat > 60) {
            json_out(['error' => '体脂率需在 3–60% 之间'], 422);
        }
    }

    $date = normalize_measured_date($in['measured_at'] ?? null);

    $stmt = $pdo->prepare('SELECT id FROM body_metrics WHERE user_id = ? AND measured_at = ?');
    $stmt->execute([$uid, $date]);
    $existingId = $stmt->fetchColumn();

    if ($existingId) {
        if ($hasBodyFat) {
            $stmt = $pdo->prepare(
                'UPDATE body_metrics SET weight_kg = ?, body_fat_pct = ? WHERE id = ? AND user_id = ?'
            );
            $stmt->execute([$weight, $bodyFat, (int)$existingId, $uid]);
        } else {
            $stmt = $pdo->prepare(
                'UPDATE body_metrics SET weight_kg = ? WHERE id = ? AND user_id = ?'
            );
            $stmt->execute([$weight, (int)$existingId, $uid]);
        }
        $id = (int)$existingId;
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO body_metrics (user_id, weight_kg, body_fat_pct, measured_at)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$uid, $weight, $hasBodyFat ? $bodyFat : null, $date]);
        $id = (int)$pdo->lastInsertId();
    }

    sync_profile_weight($pdo, $uid);

    $stmt = $pdo->prepare('SELECT id, weight_kg, body_fat_pct, measured_at FROM body_metrics WHERE id = ?');
    $stmt->execute([$id]);
    $row = $stmt->fetch();

    json_out([
        'record' => [
            'id' => (int)$row['id'],
            'weight_kg' => (float)$row['weight_kg'],
            'body_fat_pct' => $row['body_fat_pct'] === null ? null : (float)$row['body_fat_pct'],
            'measured_at' => $row['measured_at'],
        ],
    ]);
}

if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        json_out(['error' => '缺少记录 id'], 422);
    }
    $stmt = $pdo->prepare('DELETE FROM body_metrics WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $uid]);
    if ($stmt->rowCount() === 0) {
        json_out(['error' => '记录不存在'], 404);
    }
    sync_profile_weight($pdo, $uid);
    json_out(['ok' => true]);
}

json_out(['error' => 'Method Not Allowed'], 405);
