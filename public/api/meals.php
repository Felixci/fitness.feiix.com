<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/metrics.php';
require __DIR__ . '/lib/body.php';
require __DIR__ . '/lib/diet.php';
require __DIR__ . '/lib/training.php';

function meals_format_row(array $r): array
{
    return [
        'id' => (int)$r['id'],
        'name' => $r['name'],
        'portion' => isset($r['portion']) && $r['portion'] !== null && $r['portion'] !== '' ? (string)$r['portion'] : null,
        'slot' => $r['slot'],
        'kcal' => (int)$r['kcal'],
        'protein_g' => (float)$r['protein_g'],
        'eaten_at' => $r['eaten_at'],
        'source' => isset($r['source']) && $r['source'] !== '' ? (string)$r['source'] : 'manual',
    ];
}

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    // 饮食历史月历：?month=YYYY-MM 返回该月按日分组的饮食记录与当日 TDEE
    $month = isset($_GET['month']) ? trim((string)$_GET['month']) : '';
    if ($month !== '') {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            json_out(['error' => '月份格式应为 YYYY-MM'], 422);
        }
        $start = $month . '-01 00:00:00';
        $end = date('Y-m-d', strtotime($month . '-01 +1 month')) . ' 00:00:00';
        $stmt = $pdo->prepare(
            'SELECT id, name, slot, kcal, protein_g, portion, source, eaten_at
             FROM meals WHERE user_id = ? AND eaten_at >= ? AND eaten_at < ?
             ORDER BY eaten_at ASC, id ASC'
        );
        $stmt->execute([$uid, $start, $end]);
        $days = [];
        foreach ($stmt->fetchAll() as $r) {
            $row = meals_format_row($r);
            $date = substr((string)$row['eaten_at'], 0, 10);
            if (!isset($days[$date])) {
                $days[$date] = ['kcal' => 0, 'protein_g' => 0.0, 'meals' => []];
            }
            $days[$date]['meals'][] = $row;
            $days[$date]['kcal'] += $row['kcal'];
            $days[$date]['protein_g'] = round($days[$date]['protein_g'] + $row['protein_g'], 1);
        }
        ksort($days);

        // 每天总消耗 = 非运动基础消耗 + 当天运动消耗（用于日历赤字/平衡/过剩着色）
        $baseKcal = null;
        $stmt = $pdo->prepare('SELECT * FROM profiles WHERE user_id = ?');
        $stmt->execute([$uid]);
        $profile = $stmt->fetch();
        if ($profile) {
            $metrics = build_metrics($profile, latest_measured_body_fat($pdo, $uid));
            $baseKcal = $metrics['base_expenditure_kcal'];
        }
        $exerciseByDate = workout_kcal_by_date($pdo, $uid, $start, $end);
        foreach ($days as $date => &$dayInfo) {
            $exercise = (int)($exerciseByDate[$date] ?? 0);
            $dayInfo['exercise_kcal'] = $exercise;
            $dayInfo['tdee_kcal'] = $baseKcal === null ? null : (int)$baseKcal + $exercise;
        }
        unset($dayInfo);

        json_out([
            'month' => $month,
            'base_expenditure_kcal' => $baseKcal,
            // 兼容旧字段：现在指非运动基础消耗；每日总消耗见 days[date].tdee_kcal
            'tdee_kcal' => $baseKcal,
            'days' => (object)$days,
        ]);
    }

    // 兼容保留（已废弃）：旧版最近 100 条列表；前端饮食历史只使用 ?month=YYYY-MM
    $stmt = $pdo->prepare(
        'SELECT id, name, slot, kcal, protein_g, portion, source, eaten_at
         FROM meals WHERE user_id = ?
         ORDER BY eaten_at DESC, id DESC
         LIMIT 100'
    );
    $stmt->execute([$uid]);

    $rows = [];
    foreach ($stmt->fetchAll() as $r) {
        $rows[] = meals_format_row($r);
    }
    json_out(['meals' => $rows]);
}

if ($method === 'POST') {
    // 兼容保留（已废弃）：旧手动记录接口；新前端已改用 AI 饮食面板（ai-meal.php）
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
        'INSERT INTO meals (user_id, name, slot, kcal, protein_g, portion, source, eaten_at)
         VALUES (?, ?, ?, ?, ?, NULL, ?, ?)'
    );
    $stmt->execute([$uid, $name, $slot, $kcal, $protein, 'manual', $eatenAt]);
    $id = (int)$pdo->lastInsertId();

    json_out([
        'meal' => [
            'id' => $id,
            'name' => $name,
            'slot' => $slot,
            'kcal' => $kcal,
            'protein_g' => $protein,
            'portion' => null,
            'source' => 'manual',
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
