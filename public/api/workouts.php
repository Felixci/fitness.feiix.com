<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/metrics.php';
require __DIR__ . '/lib/gamification.php';
require __DIR__ . '/lib/training.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $stmt = $pdo->prepare(
        'SELECT id, type, exercise, muscle_group, sets, reps, weight_kg, intensity,
                minutes, kcal, xp_awarded, in_window, performed_at
         FROM workouts WHERE user_id = ?
         ORDER BY performed_at DESC, id DESC
         LIMIT 100'
    );
    $stmt->execute([$uid]);

    $rows = [];
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = [
            'id' => (int)$r['id'],
            'type' => $r['type'],
            'exercise' => $r['exercise'],
            'muscle_group' => $r['muscle_group'],
            'sets' => $r['sets'] === null ? null : (int)$r['sets'],
            'reps' => $r['reps'] === null ? null : (int)$r['reps'],
            'weight_kg' => $r['weight_kg'] === null ? null : (float)$r['weight_kg'],
            'intensity' => $r['intensity'],
            'minutes' => (int)$r['minutes'],
            'kcal' => (int)$r['kcal'],
            'xp_awarded' => (int)$r['xp_awarded'],
            'in_window' => (bool)$r['in_window'],
            'performed_at' => $r['performed_at'],
        ];
    }
    json_out(['workouts' => $rows]);
}

if ($method === 'DELETE') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        json_out(['error' => '缺少记录 id'], 422);
    }
    $stmt = $pdo->prepare('SELECT * FROM workouts WHERE id = ? AND user_id = ?');
    $stmt->execute([$id, $uid]);
    $workout = $stmt->fetch();
    if (!$workout) {
        json_out(['error' => '记录不存在'], 404);
    }

    $pdo->beginTransaction();
    try {
        $pdo->prepare('DELETE FROM workouts WHERE id = ? AND user_id = ?')->execute([$id, $uid]);
        $xp = (int)$workout['xp_awarded'];
        if ($xp > 0) {
            $stmt = $pdo->prepare(
                'UPDATE attributes SET xp = IF(xp >= ?, xp - ?, 0) WHERE user_id = ? AND type = ?'
            );
            $stmt->execute([$xp, $xp, $uid, $workout['type']]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
    json_out(['ok' => true]);
}

if ($method === 'POST') {
    json_out(record_workout($pdo, $uid, json_input()));
}

json_out(['error' => 'Method Not Allowed'], 405);
