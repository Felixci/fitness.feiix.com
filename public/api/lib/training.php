<?php
declare(strict_types=1);

/**
 * 训练动作库与结算规则。
 * 科学性：
 *  - 力量卡路里：Epley 估算 1RM + Scott 等每次数能耗曲线（力竭组数据，普通组会偏高）
 *  - 有氧/专注：Compendium MET 公式
 *  - 恢复：力量同肌群 48h（ACSM）；有氧仅高强度需恢复；专注无冷却
 *  - 时段奖励 / 每日上限为游戏化参数
 */

const MUSCLE_GROUPS = [
    'chest' => '胸',
    'shoulder' => '肩',
    'back' => '背',
    'legs' => '腿',
    'arms' => '手臂',
    'core' => '核心',
];

const DEFAULT_EXERCISES = [
    // 力量 - 胸
    ['key' => 'chest_pec_deck', 'type' => 'strength', 'name' => '蝴蝶机', 'muscle_group' => 'chest', 'is_bodyweight' => false, 'is_compound' => false, 'met' => null],
    ['key' => 'chest_bench', 'type' => 'strength', 'name' => '卧推', 'muscle_group' => 'chest', 'is_bodyweight' => false, 'is_compound' => true, 'met' => null],
    ['key' => 'chest_incline_db', 'type' => 'strength', 'name' => '上斜哑铃卧推', 'muscle_group' => 'chest', 'is_bodyweight' => false, 'is_compound' => true, 'met' => null],
    // 力量 - 肩
    ['key' => 'shoulder_reverse_pec', 'type' => 'strength', 'name' => '反向蝴蝶机', 'muscle_group' => 'shoulder', 'is_bodyweight' => false, 'is_compound' => false, 'met' => null],
    ['key' => 'shoulder_smith_press', 'type' => 'strength', 'name' => '史密斯机肩推', 'muscle_group' => 'shoulder', 'is_bodyweight' => false, 'is_compound' => true, 'met' => null],
    ['key' => 'shoulder_lateral_raise', 'type' => 'strength', 'name' => '哑铃侧平举', 'muscle_group' => 'shoulder', 'is_bodyweight' => false, 'is_compound' => false, 'met' => null],
    // 力量 - 背
    ['key' => 'back_lat_pulldown', 'type' => 'strength', 'name' => '高位下拉', 'muscle_group' => 'back', 'is_bodyweight' => false, 'is_compound' => true, 'met' => null],
    ['key' => 'back_row', 'type' => 'strength', 'name' => '划船', 'muscle_group' => 'back', 'is_bodyweight' => false, 'is_compound' => true, 'met' => null],
    ['key' => 'back_straight_arm_pulldown', 'type' => 'strength', 'name' => '直臂下压', 'muscle_group' => 'back', 'is_bodyweight' => false, 'is_compound' => false, 'met' => null],
    // 力量 - 腿
    ['key' => 'legs_leg_curl', 'type' => 'strength', 'name' => '腿弯举', 'muscle_group' => 'legs', 'is_bodyweight' => false, 'is_compound' => false, 'met' => null],
    ['key' => 'legs_squat', 'type' => 'strength', 'name' => '深蹲', 'muscle_group' => 'legs', 'is_bodyweight' => false, 'is_compound' => true, 'met' => null],
    ['key' => 'legs_rdl', 'type' => 'strength', 'name' => '罗马尼亚硬拉', 'muscle_group' => 'legs', 'is_bodyweight' => false, 'is_compound' => true, 'met' => null],
    // 力量 - 手臂
    ['key' => 'arms_db_curl', 'type' => 'strength', 'name' => '哑铃弯举', 'muscle_group' => 'arms', 'is_bodyweight' => false, 'is_compound' => false, 'met' => null],
    ['key' => 'arms_tricep_pushdown', 'type' => 'strength', 'name' => '三头下压', 'muscle_group' => 'arms', 'is_bodyweight' => false, 'is_compound' => false, 'met' => null],
    ['key' => 'arms_hammer_curl', 'type' => 'strength', 'name' => '锤式弯举', 'muscle_group' => 'arms', 'is_bodyweight' => false, 'is_compound' => false, 'met' => null],
    // 力量 - 核心
    ['key' => 'core_plank', 'type' => 'strength', 'name' => '平板支撑', 'muscle_group' => 'core', 'is_bodyweight' => true, 'is_compound' => false, 'met' => null],
    ['key' => 'core_crunch', 'type' => 'strength', 'name' => '卷腹', 'muscle_group' => 'core', 'is_bodyweight' => true, 'is_compound' => false, 'met' => null],
    ['key' => 'core_side_plank', 'type' => 'strength', 'name' => '侧平板', 'muscle_group' => 'core', 'is_bodyweight' => true, 'is_compound' => false, 'met' => null],
    // 有氧
    ['key' => 'cardio_treadmill', 'type' => 'cardio', 'name' => '跑步机', 'muscle_group' => null, 'is_bodyweight' => false, 'is_compound' => false, 'met' => 7.0],
    ['key' => 'cardio_bike', 'type' => 'cardio', 'name' => '健身车', 'muscle_group' => null, 'is_bodyweight' => false, 'is_compound' => false, 'met' => 5.5],
    ['key' => 'cardio_elliptical', 'type' => 'cardio', 'name' => '椭圆机', 'muscle_group' => null, 'is_bodyweight' => false, 'is_compound' => false, 'met' => 5.0],
    ['key' => 'cardio_rower', 'type' => 'cardio', 'name' => '划船机', 'muscle_group' => null, 'is_bodyweight' => false, 'is_compound' => false, 'met' => 7.0],
    ['key' => 'cardio_outdoor_run', 'type' => 'cardio', 'name' => '户外跑步', 'muscle_group' => null, 'is_bodyweight' => false, 'is_compound' => false, 'met' => 9.8],
    ['key' => 'cardio_cycling', 'type' => 'cardio', 'name' => '骑行', 'muscle_group' => null, 'is_bodyweight' => false, 'is_compound' => false, 'met' => 7.5],
    ['key' => 'cardio_swimming', 'type' => 'cardio', 'name' => '游泳', 'muscle_group' => null, 'is_bodyweight' => false, 'is_compound' => false, 'met' => 7.0],
    ['key' => 'cardio_jump_rope', 'type' => 'cardio', 'name' => '跳绳', 'muscle_group' => null, 'is_bodyweight' => false, 'is_compound' => false, 'met' => 11.0],
    ['key' => 'cardio_bag', 'type' => 'cardio', 'name' => '沙袋/拳击', 'muscle_group' => null, 'is_bodyweight' => false, 'is_compound' => false, 'met' => 7.8],
    // 专注
    ['key' => 'focus_basketball', 'type' => 'focus', 'name' => '篮球', 'muscle_group' => null, 'is_bodyweight' => false, 'is_compound' => false, 'met' => 6.5],
    ['key' => 'focus_badminton', 'type' => 'focus', 'name' => '羽毛球', 'muscle_group' => null, 'is_bodyweight' => false, 'is_compound' => false, 'met' => 5.5],
    ['key' => 'focus_yoga', 'type' => 'focus', 'name' => '瑜伽', 'muscle_group' => null, 'is_bodyweight' => false, 'is_compound' => false, 'met' => 3.0],
    ['key' => 'focus_meditation', 'type' => 'focus', 'name' => '冥想', 'muscle_group' => null, 'is_bodyweight' => false, 'is_compound' => false, 'met' => 1.2],
    ['key' => 'focus_fishing', 'type' => 'focus', 'name' => '钓鱼', 'muscle_group' => null, 'is_bodyweight' => false, 'is_compound' => false, 'met' => 2.0],
    ['key' => 'focus_shooting', 'type' => 'focus', 'name' => '射击练习', 'muscle_group' => null, 'is_bodyweight' => false, 'is_compound' => false, 'met' => 2.5],
];

function find_builtin_exercise(string $key): ?array
{
    foreach (DEFAULT_EXERCISES as $exercise) {
        if ($exercise['key'] === $key) {
            return $exercise;
        }
    }
    return null;
}

function resolve_exercise(PDO $pdo, int $uid, string $key): ?array
{
    if (str_starts_with($key, 'custom_')) {
        $id = (int)substr($key, 7);
        if ($id <= 0) {
            return null;
        }
        $stmt = $pdo->prepare('SELECT * FROM exercises WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $uid]);
        $row = $stmt->fetch();
        if (!$row) {
            return null;
        }
        return [
            'key' => 'custom_' . $row['id'],
            'type' => $row['type'],
            'name' => $row['name'],
            'muscle_group' => $row['muscle_group'],
            'is_bodyweight' => (bool)$row['is_bodyweight'],
            'is_compound' => (bool)$row['is_compound'],
            'met' => $row['met'] === null ? null : (float)$row['met'],
        ];
    }
    $builtin = find_builtin_exercise($key);
    return $builtin ?: null;
}

/**
 * Scott 等每次数能耗曲线（kcal/次），按 %1RM 线性插值。
 */
function kcal_per_rep_from_intensity(float $pct): float
{
    $points = [
        [37.0, 0.42],
        [46.0, 0.54],
        [56.0, 0.70],
        [70.0, 0.98],
        [80.0, 1.42],
        [90.0, 1.82],
    ];
    if ($pct <= $points[0][0]) {
        return $points[0][1];
    }
    $last = count($points) - 1;
    if ($pct >= $points[$last][0]) {
        return $points[$last][1];
    }
    for ($i = 0; $i < $last; $i++) {
        [$x1, $y1] = $points[$i];
        [$x2, $y2] = $points[$i + 1];
        if ($pct >= $x1 && $pct <= $x2) {
            return $y1 + ($pct - $x1) / ($x2 - $x1) * ($y2 - $y1);
        }
    }
    return 0.98;
}

function strength_kcal(int $sets, int $reps, float $weightKg, float $bodyWeightKg, bool $isBodyweight, bool $isCompound): int
{
    if ($isBodyweight) {
        return (int)round($sets * 9);
    }
    $oneRm = $weightKg * (1 + $reps / 30);
    $pct = $oneRm > 0 ? $weightKg / $oneRm * 100 : 0.0;
    $kcalPerRep = kcal_per_rep_from_intensity($pct);
    $factor = $isCompound ? 1.1 : 0.9;
    // 负荷系数：以 0.6 × 体重为基准负重（1.0），限制在 0.5–2.0，
    // 让相同组数/次数下更重的重量消耗更多（相对强度 pct 只由次数决定）。
    $loadFactor = 1.0;
    if ($bodyWeightKg > 0) {
        $loadFactor = max(0.5, min(2.0, $weightKg / (0.6 * $bodyWeightKg)));
    }
    return (int)round($sets * $reps * $kcalPerRep * $factor * $loadFactor);
}

function strength_xp(int $sets, int $reps, float $weightKg, float $bodyWeightKg, bool $isBodyweight): int
{
    $load = $isBodyweight ? $bodyWeightKg * 0.6 : $weightKg;
    $volume = $sets * $reps * $load;
    $xp = $volume / 100;
    return (int)round(max(4.0, min(80.0, $xp)));
}

function cardio_kcal(float $met, float $weightKg, int $minutes): int
{
    // 净运动消耗：MET 值包含静息代谢（1 MET ≈ 静息），扣除 1 MET 后才是额外运动消耗，
    // 避免与每日非运动基础消耗重复计算（Ainsworth et al., 2011 Compendium）。
    $netMet = max(0.0, $met - 1.0);
    return (int)round($netMet * 3.5 * $weightKg / 200 * $minutes);
}

/** 指定时间范围内的运动消耗合计（workouts.kcal 之和，2026-12 起有氧/专注为新净消耗口径） */
function workout_kcal_between(PDO $pdo, int $uid, string $start, string $endExclusive): int
{
    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(kcal), 0) FROM workouts
         WHERE user_id = ? AND performed_at >= ? AND performed_at < ?'
    );
    $stmt->execute([$uid, $start, $endExclusive]);
    return (int)$stmt->fetchColumn();
}

/** 指定时间范围内按日期分组的运动消耗合计：['YYYY-MM-DD' => kcal] */
function workout_kcal_by_date(PDO $pdo, int $uid, string $start, string $endExclusive): array
{
    $stmt = $pdo->prepare(
        'SELECT DATE(performed_at) AS d, COALESCE(SUM(kcal), 0) AS kcal
         FROM workouts
         WHERE user_id = ? AND performed_at >= ? AND performed_at < ?
         GROUP BY DATE(performed_at)'
    );
    $stmt->execute([$uid, $start, $endExclusive]);
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[$row['d']] = (int)$row['kcal'];
    }
    return $map;
}

function cardio_xp(int $minutes, string $intensity): float
{
    $factors = ['low' => 0.8, 'medium' => 1.0, 'high' => 1.3];
    $factor = $factors[$intensity] ?? 1.0;
    return $minutes * $factor;
}

const SESSION_GAP_HOURS = 3;

function recovery_multiplier_strength(PDO $pdo, int $uid, string $muscleGroup): array
{
    $stmt = $pdo->prepare(
        "SELECT MAX(performed_at) FROM workouts
         WHERE user_id = ? AND type = 'strength' AND muscle_group = ?"
    );
    $stmt->execute([$uid, $muscleGroup]);
    $last = $stmt->fetchColumn();
    if (!$last) {
        return ['multiplier' => 1.0, 'hours_since' => null, 'same_session' => false];
    }
    $hours = (time() - strtotime((string)$last)) / 3600;
    // 同一训练课（3 小时内）连续记多个动作，不触发恢复折扣
    if ($hours < SESSION_GAP_HOURS) {
        return ['multiplier' => 1.0, 'hours_since' => round($hours, 1), 'same_session' => true];
    }
    if ($hours < 24) {
        $m = 0.5;
    } elseif ($hours < 48) {
        $m = 0.75;
    } else {
        $m = 1.0;
    }
    return ['multiplier' => $m, 'hours_since' => round($hours, 1), 'same_session' => false];
}

function recovery_multiplier_cardio(PDO $pdo, int $uid, string $intensity): array
{
    if ($intensity !== 'high') {
        return ['multiplier' => 1.0, 'hours_since' => null];
    }
    $stmt = $pdo->prepare(
        "SELECT MAX(performed_at) FROM workouts
         WHERE user_id = ? AND type = 'cardio' AND intensity = 'high'"
    );
    $stmt->execute([$uid]);
    $last = $stmt->fetchColumn();
    if (!$last) {
        return ['multiplier' => 1.0, 'hours_since' => null];
    }
    $hours = (time() - strtotime((string)$last)) / 3600;
    if ($hours < 24) {
        $m = 0.5;
    } elseif ($hours < 48) {
        $m = 0.75;
    } else {
        $m = 1.0;
    }
    return ['multiplier' => $m, 'hours_since' => round($hours, 1)];
}

function in_workout_window(array $profile, ?int $ts = null): bool
{
    $ts = $ts ?? time();
    $now = date('H:i:s', $ts);
    $start = (string)($profile['workout_start'] ?? '18:00:00');
    $end = (string)($profile['workout_end'] ?? '22:00:00');
    if ($start === '') {
        $start = '18:00:00';
    }
    if ($end === '') {
        $end = '22:00:00';
    }
    if ($start <= $end) {
        return $now >= $start && $now <= $end;
    }
    return $now >= $start || $now <= $end;
}

function xp_earned_today(PDO $pdo, int $uid, string $type, string $date): int
{
    $nextDay = date('Y-m-d', strtotime($date . ' +1 day'));
    $stmt = $pdo->prepare(
        'SELECT COALESCE(SUM(xp_awarded), 0) FROM workouts
         WHERE user_id = ? AND type = ? AND performed_at >= ? AND performed_at < ?'
    );
    $stmt->execute([$uid, $type, $date . ' 00:00:00', $nextDay . ' 00:00:00']);
    return (int)$stmt->fetchColumn();
}

function training_normalize_performed_at($value): string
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

/**
 * 记录一次训练并结算 XP（workouts.php 与 checkin.php 共用）。
 * 校验失败直接 json_out 并退出；成功返回接口响应数组。
 */
function record_workout(PDO $pdo, int $uid, array $in): array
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

    $performedAt = training_normalize_performed_at($in['performed_at'] ?? null);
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

    return [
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
    ];
}
