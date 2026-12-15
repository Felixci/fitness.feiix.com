<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/diet.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $stmt = $pdo->prepare(
        'SELECT id, name, slot, kcal, protein_g, eaten_at
         FROM meals WHERE user_id = ?
         ORDER BY eaten_at DESC, id DESC
         LIMIT 100'
    );
    $stmt->execute([$uid]);

    $rows = [];
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = [
            'id' => (int)$r['id'],
            'name' => $r['name'],
            'slot' => $r['slot'],
            'kcal' => (int)$r['kcal'],
            'protein_g' => (float)$r['protein_g'],
            'eaten_at' => $r['eaten_at'],
        ];
    }
    json_out(['meals' => $rows]);
}

if ($method === 'POST') {
    $in = json_input();
    $name = trim((string)($in['name'] ?? ''));
    $len = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);
    if ($name === '' || $len > 64) {
        json_out(['error' => '食物名称需为 1-64 个字符'], 422);
    }

    $kcal = (int)($in['kcal'] ?? 0);
    if ($kcal < 0 || $kcal > 5000) {
        json_out(['error' => '热量需在 0–5000 kcal 之间'], 422);
    }

    $protein = (float)($in['protein_g'] ?? 0);
    if ($protein < 0 || $protein > 300) {
        json_out(['error' => '蛋白质需在 0–300 g 之间'], 422);
    }

    $slot = $in['slot'] ?? null;
    if ($slot === '') {
        $slot = null;
    }
    if ($slot !== null && !isset(DIET_SLOTS[$slot])) {
        json_out(['error' => '餐次不合法'], 422);
    }

    $eatenAt = diet_normalize_datetime($in['eaten_at'] ?? null);

    $stmt = $pdo->prepare(
        'INSERT INTO meals (user_id, name, slot, kcal, protein_g, eaten_at)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$uid, $name, $slot, $kcal, $protein, $eatenAt]);
    $id = (int)$pdo->lastInsertId();

    json_out([
        'meal' => [
            'id' => $id,
            'name' => $name,
            'slot' => $slot,
            'kcal' => $kcal,
            'protein_g' => $protein,
            'eaten_at' => $eatenAt,
        ],
    ]);
}

if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        json_out(['error' => '缺少记录 id'], 422);
    }
    $stmt = $pdo->prepare('DELETE FROM meals WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $uid]);
    if ($stmt->rowCount() === 0) {
        json_out(['error' => '记录不存在'], 404);
    }
    json_out(['ok' => true]);
}

json_out(['error' => 'Method Not Allowed'], 405);
