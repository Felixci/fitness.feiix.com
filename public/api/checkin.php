<?php
declare(strict_types=1);

/**
 * 头像打卡模块专用接口（独立于训练历史页的 workouts.php / exercises.php）。
 * GET  : 返回打卡表单所需的动作库、肌群、个人资料、最近记录（用于恢复提示）
 * POST : action=record 记录一次训练；action=exercise 添加自定义动作
 */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/metrics.php';
require __DIR__ . '/lib/gamification.php';
require __DIR__ . '/lib/training.php';

function checkin_normalize_performed_at($value): string
{
    if ($value === null || $value === '') {
        return date('Y-m-d H:i:s');
    }
    $s = str_replace('T', ' ', trim((string)$value));
    if (strlen($s) === 16) {
        $s .= ':00';
    }
    $dt = DateTime::createFromFormat('Y-m-d H:i:s', $s);
    if ($dt === false || $dt->format('Y-m-d H:i:s') !== $s) {
        json_out(['error' => '时间格式不正确'], 422);
    }
    return $s;
}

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

function checkin_record(PDO $pdo, int $uid, array $in): void
{
    $key = trim((string)($in['exercise_key'] ?? ''));
    if ($key === '') {
        json_out(['error' => '请选择动作'], 422);
    }
    $exercise = resolve_exercise($pdo, $uid, $key);
    if (!$exercise) {
        json_out(['error' => '动作不存在'], 422);
    }
    $type = $exercise['type'];

    $stmt = $pdo->prepare('SELECT * FROM profiles WHERE user_id = ?');
    $stmt->execute([$uid]);
    $profile = $stmt->fetch();
    if (!$profile) {
        $pdo->prepare('INSERT INTO profiles (user_id) VALUES (?)')->execute([$uid]);
        $stmt->execute([$uid]);
        $profile = $stmt->fetch();
    }

    $performedAt = checkin_normalize_performed_at($in['performed_at'] ?? null);
    $performedTs = strtotime($performedAt);
    $date = substr($performedAt, 0, 10);
    $bodyWeight = (float)($profile['weight_kg'] ?? 0);

    $muscleGroup = null;
    $sets = null;
    $reps = null;
    $weightKg = null;
    $minutes = 0;
    $intensity = null;

    if ($type === 'strength') {
        $sets = (int)($in['sets'] ?? 0);
        $reps = (int)($in['reps'] ?? 0);
        if ($sets < 1 || $sets > 50) {
            json_out(['error' => '组数需在 1–50 之间'], 422);
        }
        if ($reps < 1 || $reps > 200) {
            json_out(['error' => '次数需在 1–200 之间'], 422);
        }
        $isBodyweight = (bool)$exercise['is_bodyweight'];
        $weightKg = $isBodyweight ? 0.0 : (float)($in['weight_kg'] ?? 0);
        if (!$isBodyweight && ($weightKg < 0.5 || $weightKg > 500)) {
            json_out(['error' => '重量需在 0.5–500 kg 之间'], 422);
        }
        if ($isBodyweight && $bodyWeight <= 0) {
            json_out(['error' => '自重动作需先在资料中填写体重'], 422);
        }
        $muscleGroup = (string)$exercise['muscle_group'];
        $kcal = strength_kcal($sets, $reps, $weightKg, $bodyWeight, $isBodyweight, (bool)$exercise['is_compound']);
        $baseXp = strength_xp($sets, $reps, $weightKg, $bodyWeight, $isBodyweight);
        $recovery = recovery_multiplier_strength($pdo, $uid, $muscleGroup);
    } else {
        $minutes = (int)($in['minutes'] ?? 0);
        if ($minutes < 1 || $minutes > 600) {
            json_out(['error' => '时长需在 1–600 分钟之间'], 422);
        }
        $intensity = (string)($in['intensity'] ?? 'medium');
        if (!in_array($intensity, ['low', 'medium', 'high'], true)) {
            json_out(['error' => '强度不合法'], 422);
        }
        if ($bodyWeight <= 0) {
            json_out(['error' => '请先在资料中填写体重'], 422);
        }
        $met = $exercise['met'] !== null ? (float)$exercise['met'] : ($type === 'cardio' ? 5.0 : 2.5);
        $kcal = cardio_kcal($met, $bodyWeight, $minutes);
        $baseXp = cardio_xp($minutes, $intensity);
        if ($type === 'cardio') {
            $recovery = recovery_multiplier_cardio($pdo, $uid, $intensity);
        } else {
            $recovery = ['multiplier' => 1.0, 'hours_since' => null];
        }
    }

    $inWindow = in_workout_window($profile, $performedTs);
    $windowMult = $inWindow ? 1.2 : 1.0;
    $rawXp = $baseXp * $windowMult * (float)$recovery['multiplier'];
    $capRemaining = max(0, DAILY_XP_CAP - xp_earned_today($pdo, $uid, $type, $date));
    $awarded = (int)round(min($rawXp, $capRemaining));
    if ($awarded < 0) {
        $awarded = 0;
    }

    $stmt = $pdo->prepare('SELECT xp FROM attributes WHERE user_id = ? AND type = ?');
    $stmt->execute([$uid, $type]);
    $xpBefore = (int)($stmt->fetchColumn() ?: 0);
    $lastBefore = last_workout_at($pdo, $uid, $type);
    $levelBefore = level_from_xp(effective_xp($type, $xpBefore, $lastBefore))['level'];

    $xpAfter = $xpBefore + $awarded;
    $effectiveAfter = effective_xp($type, $xpAfter, $performedTs);
    $infoAfter = level_from_xp($effectiveAfter);

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO workouts
                (user_id, type, exercise, muscle_group, sets, reps, weight_kg, intensity,
                 minutes, kcal, xp_awarded, in_window, performed_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $uid,
            $type,
            $exercise['name'],
            $muscleGroup,
            $sets,
            $reps,
            $type === 'strength' ? $weightKg : null,
            $intensity,
            $minutes,
            $kcal,
            $awarded,
            $inWindow ? 1 : 0,
            $performedAt,
        ]);
        $workoutId = (int)$pdo->lastInsertId();

        $stmt = $pdo->prepare(
            'INSERT INTO attributes (user_id, type, level, xp) VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE xp = xp + VALUES(xp), level = VALUES(level)'
        );
        $stmt->execute([$uid, $type, $infoAfter['level'], $awarded]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    json_out([
        'workout' => [
            'id' => $workoutId,
            'type' => $type,
            'exercise' => $exercise['name'],
            'muscle_group' => $muscleGroup,
            'sets' => $sets,
            'reps' => $reps,
            'weight_kg' => $type === 'strength' ? $weightKg : null,
            'minutes' => $minutes,
            'intensity' => $intensity,
            'kcal' => $kcal,
            'in_window' => $inWindow,
            'performed_at' => $performedAt,
        ],
        'result' => [
            'base_xp' => round((float)$baseXp, 1),
            'window_multiplier' => $windowMult,
            'recovery_multiplier' => $recovery['multiplier'],
            'hours_since_same_muscle' => $recovery['hours_since'],
            'same_session' => !empty($recovery['same_session']),
            'daily_cap_remaining_before' => $capRemaining,
            'xp_awarded' => $awarded,
            'level_before' => $levelBefore,
            'level_after' => $infoAfter['level'],
            'leveled_up' => $infoAfter['level'] > $levelBefore,
            'attribute' => [
                'type' => $type,
                'xp' => $xpAfter,
                'effective_xp' => $effectiveAfter,
                'level' => $infoAfter['level'],
                'progress' => $infoAfter['progress'],
                'current_threshold' => $infoAfter['current_threshold'],
                'next_threshold' => $infoAfter['next_threshold'],
            ],
        ],
    ]);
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
    json_out([
        'exercises' => checkin_fetch_exercises($pdo, $uid),
        'muscle_groups' => MUSCLE_GROUPS,
        'profile' => [
            'workout_start' => substr((string)($profile['workout_start'] ?? '09:00:00'), 0, 5),
            'workout_end' => substr((string)($profile['workout_end'] ?? '09:50:00'), 0, 5),
            'weight_kg' => $profile['weight_kg'] === null ? null : (float)$profile['weight_kg'],
        ],
        'workouts' => checkin_fetch_history($pdo, $uid),
    ]);
}

if ($method === 'POST') {
    $in = json_input();
    $action = (string)($in['action'] ?? 'record');
    if ($action === 'exercise') {
        checkin_add_exercise($pdo, $uid, $in);
    }
    checkin_record($pdo, $uid, $in);
}

json_out(['error' => 'Method Not Allowed'], 405);
