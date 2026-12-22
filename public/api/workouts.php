<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/metrics.php';
require __DIR__ . '/lib/gamification.php';
require __DIR__ . '/lib/training.php';

function workouts_format_row(array $r): array
{
    return [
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

/**
 * 某个月份的训练记录按日期分组（供训练日历使用）。
 * 返回 ['YYYY-MM-DD' => ['types' => [...], 'count' => N, 'kcal' => N, 'xp' => N, 'workouts' => [...]]]
 */
function workouts_month_days(PDO $pdo, int $uid, string $month): array
{
    $start = $month . '-01 00:00:00';
    $end = date('Y-m-d', strtotime($month . '-01 +1 month')) . ' 00:00:00';
    $stmt = $pdo->prepare(
        'SELECT id, type, exercise, muscle_group, sets, reps, weight_kg, intensity,
                minutes, kcal, xp_awarded, in_window, performed_at
         FROM workouts WHERE user_id = ? AND performed_at >= ? AND performed_at < ?
         ORDER BY performed_at DESC, id DESC'
    );
    $stmt->execute([$uid, $start, $end]);

    $order = ['strength' => 0, 'cardio' => 1, 'focus' => 2];
    $days = [];
    foreach ($stmt->fetchAll() as $r) {
        $row = workouts_format_row($r);
        $date = substr((string)$row['performed_at'], 0, 10);
        if (!isset($days[$date])) {
            $days[$date] = ['types' => [], 'count' => 0, 'kcal' => 0, 'xp' => 0, 'workouts' => []];
        }
        $days[$date]['workouts'][] = $row;
        $days[$date]['count']++;
        $days[$date]['kcal'] += $row['kcal'];
        $days[$date]['xp'] += $row['xp_awarded'];
        if (!in_array($row['type'], $days[$date]['types'], true)) {
            $days[$date]['types'][] = $row['type'];
        }
    }
    foreach ($days as &$day) {
        usort($day['types'], static fn($a, $b) => ($order[$a] ?? 9) <=> ($order[$b] ?? 9));
    }
    unset($day);
    ksort($days);
    return $days;
}

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    // 训练日历：?month=YYYY-MM 返回该月按日分组的数据；不带参数保持原列表行为
    $month = isset($_GET['month']) ? trim((string)$_GET['month']) : '';
    if ($month !== '') {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            json_out(['error' => '月份格式应为 YYYY-MM'], 422);
        }
        json_out([
            'month' => $month,
            'days' => (object)workouts_month_days($pdo, $uid, $month),
        ]);
    }

    // 兼容保留（已废弃）：旧版最近 100 条列表；前端训练日历只使用 ?month=YYYY-MM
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
        $rows[] = workouts_format_row($r);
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
    // 兼容保留（已废弃）：前端训练记录已改用 checkin.php，共用 record_workout()
    json_out(record_workout($pdo, $uid, json_input()));
}

json_out(['error' => 'Method Not Allowed'], 405);
