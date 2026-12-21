<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/metrics.php';
require __DIR__ . '/lib/gamification.php';
require __DIR__ . '/lib/diet.php';
require __DIR__ . '/lib/body.php';
require __DIR__ . '/lib/schedule.php';
require __DIR__ . '/lib/plan.php';

require_method('GET');

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

$stmt = $pdo->prepare('SELECT * FROM profiles WHERE user_id = ?');
$stmt->execute([$uid]);
$profile = $stmt->fetch();
if (!$profile) {
    $pdo->prepare('INSERT INTO profiles (user_id) VALUES (?)')->execute([$uid]);
    $stmt->execute([$uid]);
    $profile = $stmt->fetch();
}

settle_weekly_penalties($pdo, $uid);

$metrics = build_metrics($profile, latest_measured_body_fat($pdo, $uid));
$lastWorkoutMap = last_workout_map($pdo, $uid);
$attributes = attributes_progress($pdo, $uid, $lastWorkoutMap);

// 属性卡恢复冷却条：仅力量卡显示（48 小时完全恢复）
foreach ($attributes as &$attr) {
    if ($attr['type'] !== 'strength') {
        $attr['recovery_progress'] = null;
        continue;
    }
    $lastStrengthAt = $lastWorkoutMap['strength'] ?? null;
    if ($lastStrengthAt === null) {
        $attr['recovery_progress'] = 100;
        continue;
    }
    $hours = (time() - $lastStrengthAt) / 3600;
    $attr['recovery_progress'] = (int)round(max(0.0, min(100.0, ($hours / 48.0) * 100.0)));
}
unset($attr);

$strengthLevel = 1;
foreach ($attributes as $attr) {
    if ($attr['type'] === 'strength') {
        $strengthLevel = (int)$attr['level'];
        break;
    }
}
$muscleLevel = muscle_level_from_strength($strengthLevel);
$bodyType = body_type_label($muscleLevel, $metrics['fat_level']);

$lastAny = $lastWorkoutMap ? max($lastWorkoutMap) : null;
$status = activity_status($lastAny);

$todayPlan = plan_fetch_for_date($pdo, $uid, date('Y-m-d'));
$completedToday = plan_day_done($pdo, $uid, date('Y-m-d'), $todayPlan);
$workoutWindow = compute_workout_window($pdo, $uid, $profile, $completedToday, null, $todayPlan);

// 连续打卡（标准口径：当天有任意训练即打卡）
// 只需覆盖从今天/昨天往前最多 400 个连续日期，限定 performed_at 范围以便走索引
$streakSince = date('Y-m-d 00:00:00', strtotime('-400 days'));
$stmt = $pdo->prepare(
    'SELECT DISTINCT DATE(performed_at) AS d FROM workouts
     WHERE user_id = ? AND performed_at >= ?
     ORDER BY d DESC LIMIT 400'
);
$stmt->execute([$uid, $streakSince]);
$workoutDates = array_column($stmt->fetchAll(), 'd');
$dateSet = array_flip($workoutDates);
$todayDate = date('Y-m-d');
$yesterdayDate = date('Y-m-d', strtotime('-1 day'));
$streakAnchor = isset($dateSet[$todayDate])
    ? $todayDate
    : (isset($dateSet[$yesterdayDate]) ? $yesterdayDate : null);
$streakDays = 0;
if ($streakAnchor !== null) {
    $cursor = strtotime($streakAnchor);
    while (isset($dateSet[date('Y-m-d', $cursor)])) {
        $streakDays++;
        $cursor = strtotime('-1 day', $cursor);
    }
}

$today = date('Y-m-d');
$todayStart = $today . ' 00:00:00';
$tomorrowStart = date('Y-m-d', strtotime('+1 day')) . ' 00:00:00';
$stmt = $pdo->prepare(
    'SELECT COUNT(*) AS count,
            COALESCE(SUM(minutes), 0) AS minutes,
            COALESCE(SUM(kcal), 0) AS kcal,
            COALESCE(MAX(in_window), 0) AS in_window
     FROM workouts
     WHERE user_id = ? AND performed_at >= ? AND performed_at < ?'
);
$stmt->execute([$uid, $todayStart, $tomorrowStart]);
$todayRow = $stmt->fetch() ?: ['count' => 0, 'minutes' => 0, 'kcal' => 0, 'in_window' => 0];

// 今日饮食：有明细用明细，否则用画像基线估算
$stmt = $pdo->prepare(
    'SELECT COUNT(*) AS cnt, COALESCE(SUM(kcal), 0) AS kcal, COALESCE(SUM(protein_g), 0) AS protein
     FROM meals WHERE user_id = ? AND eaten_at >= ? AND eaten_at < ?'
);
$stmt->execute([$uid, $todayStart, $tomorrowStart]);
$mealRow = $stmt->fetch() ?: ['cnt' => 0, 'kcal' => 0, 'protein' => 0];
$recordedCount = (int)$mealRow['cnt'];

$dietProfile = diet_profile_fetch($pdo, $uid);

if ($recordedCount > 0) {
    $intakeKcal = (int)$mealRow['kcal'];
    $intakeProtein = round((float)$mealRow['protein'], 1);
    $intakeSource = 'recorded';
} elseif ($dietProfile['configured']) {
    $intakeKcal = (int)$dietProfile['baseline_kcal'];
    $intakeProtein = (float)$dietProfile['baseline_protein_g'];
    $intakeSource = 'estimated';
} else {
    $intakeKcal = null;
    $intakeProtein = null;
    $intakeSource = 'none';
}

$tdee = $metrics['tdee_kcal'];
$balanceKcal = ($intakeKcal !== null && $tdee !== null) ? $intakeKcal - $tdee : null;

json_out([
    'user' => ['id' => $uid, 'username' => $user['username'], 'avatar' => $user['avatar'] ?: null],
    'metrics' => $metrics,
    'attributes' => $attributes,
    'body_type' => [
        'label' => $bodyType,
        'muscle_level' => $muscleLevel,
        'fat_level' => $metrics['fat_level'],
    ],
    'status' => $status,
    'workout_window' => $workoutWindow,
    'streak' => [
        'current' => $streakDays,
        'last_date' => $lastAny !== null ? date('Y-m-d', $lastAny) : null,
    ],
    'today' => [
        'count' => (int)($todayRow['count'] ?? 0),
        'minutes' => (int)$todayRow['minutes'],
        'kcal' => (int)$todayRow['kcal'],
        'in_window' => (bool)$todayRow['in_window'],
    ],
    'nutrition' => [
        'intake_kcal' => $intakeKcal,
        'intake_source' => $intakeSource,
        'protein_g' => $intakeProtein,
        'baseline_kcal' => $dietProfile['configured'] ? (int)$dietProfile['baseline_kcal'] : null,
        'balance_kcal' => $balanceKcal,
        'balance_status' => balance_status($balanceKcal === null ? null : (float)$balanceKcal),
        'recorded_meals_today' => $recordedCount,
    ],
]);
