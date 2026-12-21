<?php
declare(strict_types=1);

/**
 * 头像打卡模块专用接口（独立于训练历史页的 workouts.php / exercises.php）。
 * GET  : 返回打卡表单所需的动作库、肌群、个人资料、恢复摘要与今日已得 XP
 * POST : action=record 记录一次训练；action=exercise 添加自定义动作
 */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/metrics.php';
require __DIR__ . '/lib/gamification.php';
require __DIR__ . '/lib/training.php';

function checkin_fetch_history(PDO $pdo, int $uid, int $limit = 100): array
{
    $stmt = $pdo->prepare(
        'SELECT id, type, exercise, muscle_group, sets, reps, weight_kg, intensity,
                minutes, kcal, xp_awarded, in_window, performed_at
         FROM workouts WHERE user_id = ?
         ORDER BY performed_at DESC, id DESC
         LIMIT ' . $limit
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
    return $rows;
}

function checkin_fetch_exercises(PDO $pdo, int $uid): array
{
    $list = [];
    foreach (DEFAULT_EXERCISES as $exercise) {
        $exercise['custom'] = false;
        $list[] = $exercise;
    }
    $stmt = $pdo->prepare('SELECT * FROM exercises WHERE user_id = ? ORDER BY id');
    $stmt->execute([$uid]);
    foreach ($stmt->fetchAll() as $row) {
        $list[] = [
            'key' => 'custom_' . $row['id'],
            'type' => $row['type'],
            'name' => $row['name'],
            'muscle_group' => $row['muscle_group'],
            'is_bodyweight' => (bool)$row['is_bodyweight'],
            'is_compound' => (bool)$row['is_compound'],
            'met' => $row['met'] === null ? null : (float)$row['met'],
            'custom' => true,
        ];
    }
    return $list;
}

function checkin_add_exercise(PDO $pdo, int $uid, array $in): void
{
    $name = trim((string)($in['name'] ?? ''));
    $len = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);
    if ($name === '' || $len > 32) {
        json_out(['error' => '动作名称需为 1-32 个字符'], 422);
    }
    $type = (string)($in['type'] ?? '');
    if (!in_array($type, ['strength', 'cardio', 'focus'], true)) {
        json_out(['error' => '类型不合法'], 422);
    }
    $muscleGroup = null;
    $isBodyweight = 0;
    $isCompound = 0;
    $met = null;
    if ($type === 'strength') {
        $muscleGroup = (string)($in['muscle_group'] ?? '');
        if (!isset(MUSCLE_GROUPS[$muscleGroup])) {
            json_out(['error' => '请选择有效肌群'], 422);
        }
        $isBodyweight = !empty($in['is_bodyweight']) ? 1 : 0;
        $isCompound = !empty($in['is_compound']) ? 1 : 0;
    } else {
        $rawMet = $in['met'] ?? null;
        $met = ($rawMet === null || $rawMet === '')
            ? ($type === 'cardio' ? 5.0 : 2.5)
            : (float)$rawMet;
        if ($met < 1 || $met > 20) {
            json_out(['error' => 'MET 需在 1–20 之间'], 422);
        }
    }
    $stmt = $pdo->prepare(
        'INSERT INTO exercises (user_id, name, type, muscle_group, is_bodyweight, is_compound, met)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$uid, $name, $type, $muscleGroup, $isBodyweight, $isCompound, $met]);
    $id = (int)$pdo->lastInsertId();
    json_out([
        'exercise' => [
            'key' => 'custom_' . $id,
            'type' => $type,
            'name' => $name,
            'muscle_group' => $muscleGroup,
            'is_bodyweight' => (bool)$isBodyweight,
            'is_compound' => (bool)$isCompound,
            'met' => $met === null ? null : (float)$met,
            'custom' => true,
        ],
    ]);
}

/**
 * 把最近 100 条训练压缩成打卡页需要的摘要：
 * - recovery.strength：各肌群最近一次力量训练时间（同一肌群只保留最新一条）
 * - recovery.cardio_high：最近一次高强度有氧时间
 * - xp_by_type_date[type][date]：按类型 + 日期汇总的已得 XP（原前端从历史记录里累加）
 * 记录按 performed_at DESC, id DESC 排序，摘要取值与原前端 find()/filter() 语义一致。
 */
function checkin_history_summary(array $history): array
{
    $strengthLast = [];
    $cardioHighLast = null;
    $xpByTypeDate = ['strength' => [], 'cardio' => [], 'focus' => []];
    foreach ($history as $w) {
        $type = (string)$w['type'];
        $date = substr((string)$w['performed_at'], 0, 10);
        if (!isset($xpByTypeDate[$type])) {
            $xpByTypeDate[$type] = [];
        }
        $xpByTypeDate[$type][$date] = ($xpByTypeDate[$type][$date] ?? 0) + (int)$w['xp_awarded'];
        if ($type === 'strength' && $w['muscle_group'] !== null && !isset($strengthLast[$w['muscle_group']])) {
            $strengthLast[$w['muscle_group']] = $w['performed_at'];
        }
        if ($cardioHighLast === null && $type === 'cardio' && $w['intensity'] === 'high') {
            $cardioHighLast = $w['performed_at'];
        }
    }
    $xpOut = [];
    foreach ($xpByTypeDate as $type => $map) {
        $xpOut[$type] = (object)$map;
    }
    return [
        'recovery' => [
            'strength' => (object)$strengthLast,
            'cardio_high' => $cardioHighLast,
        ],
        'xp_by_type_date' => $xpOut,
    ];
}

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $stmt = $pdo->prepare('SELECT * FROM profiles WHERE user_id = ?');
    $stmt->execute([$uid]);
    $profile = $stmt->fetch();
    if (!$profile) {
        $pdo->prepare('INSERT INTO profiles (user_id) VALUES (?)')->execute([$uid]);
        $stmt->execute([$uid]);
        $profile = $stmt->fetch();
    }
    $summary = checkin_history_summary(checkin_fetch_history($pdo, $uid));
    json_out([
        'exercises' => checkin_fetch_exercises($pdo, $uid),
        'muscle_groups' => MUSCLE_GROUPS,
        'profile' => [
            'workout_start' => substr((string)($profile['workout_start'] ?? '09:00:00'), 0, 5),
            'workout_end' => substr((string)($profile['workout_end'] ?? '09:50:00'), 0, 5),
            'weight_kg' => $profile['weight_kg'] === null ? null : (float)$profile['weight_kg'],
        ],
        'recovery' => $summary['recovery'],
        'xp_by_type_date' => $summary['xp_by_type_date'],
    ]);
}

if ($method === 'POST') {
    $in = json_input();
    $action = (string)($in['action'] ?? 'record');
    if ($action === 'exercise') {
        checkin_add_exercise($pdo, $uid, $in);
    }
    json_out(record_workout($pdo, $uid, $in));
}

json_out(['error' => 'Method Not Allowed'], 405);
