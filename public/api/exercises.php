<?php
declare(strict_types=1);

/**
 * 兼容保留（已废弃）：前端已改用 checkin.php 的 action=exercise 添加自定义动作；
 * 保留本接口仅为兼容可能的外部调用，如确认无外部客户端可删除。
 */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/training.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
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

    json_out(['exercises' => $list, 'muscle_groups' => MUSCLE_GROUPS]);
}

if ($method === 'POST') {
    $in = json_input();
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

json_out(['error' => 'Method Not Allowed'], 405);
