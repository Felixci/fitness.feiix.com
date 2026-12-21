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
    return (int)round($sets * $reps * $kcalPerRep * $factor);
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
    return (int)round($met * 3.5 * $weightKg / 200 * $minutes);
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
