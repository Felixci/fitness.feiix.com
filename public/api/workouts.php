<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/metrics.php';
require __DIR__ . '/lib/gamification.php';
require __DIR__ . '/lib/training.php';

function normalize_performed_at($value): string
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
    $in = json_input();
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

    $performedAt = normalize_performed_at($in['performed_at'] ?? null);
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

json_out(['error' => 'Method Not Allowed'], 405);
