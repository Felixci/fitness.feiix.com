<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/metrics.php';
require __DIR__ . '/lib/diet.php';
require __DIR__ . '/lib/body.php';

require_method('GET');

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

$allowed = [7, 30, 90];
$days = (int)($_GET['days'] ?? 7);
if (!in_array($days, $allowed, true)) {
    $days = 7;
}

$end = date('Y-m-d');
$start = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));

$stmt = $pdo->prepare('SELECT * FROM profiles WHERE user_id = ?');
$stmt->execute([$uid]);
$profile = $stmt->fetch();
if (!$profile) {
    $pdo->prepare('INSERT INTO profiles (user_id) VALUES (?)')->execute([$uid]);
    $stmt->execute([$uid]);
    $profile = $stmt->fetch();
}

$measuredBf = latest_measured_body_fat($pdo, $uid);
$metrics = build_metrics($profile, $measuredBf);

// 时间范围用半开区间，便于走 (user_id, eaten_at)/(user_id, performed_at) 索引
$rangeStart = $start . ' 00:00:00';
$rangeEndExclusive = date('Y-m-d', strtotime($end . ' +1 day')) . ' 00:00:00';

// 每日饮食明细
$mealsByDate = [];
$stmt = $pdo->prepare(
    'SELECT DATE(eaten_at) AS d, COUNT(*) AS cnt, COALESCE(SUM(kcal), 0) AS kcal
     FROM meals WHERE user_id = ? AND eaten_at >= ? AND eaten_at < ?
     GROUP BY DATE(eaten_at)'
);
$stmt->execute([$uid, $rangeStart, $rangeEndExclusive]);
foreach ($stmt->fetchAll() as $row) {
    $mealsByDate[$row['d']] = $row;
}
$dietProfile = diet_profile_fetch($pdo, $uid);

// 每日训练
$workoutsByDate = [];
$stmt = $pdo->prepare(
    'SELECT DATE(performed_at) AS d,
            COUNT(*) AS cnt,
            COALESCE(SUM(minutes), 0) AS minutes,
            COALESCE(SUM(kcal), 0) AS kcal,
            COALESCE(SUM(xp_awarded), 0) AS xp
     FROM workouts WHERE user_id = ? AND performed_at >= ? AND performed_at < ?
     GROUP BY DATE(performed_at)'
);
$stmt->execute([$uid, $rangeStart, $rangeEndExclusive]);
foreach ($stmt->fetchAll() as $row) {
    $workoutsByDate[$row['d']] = $row;
}

// 每日身体数据
$bodyByDate = [];
$stmt = $pdo->prepare(
    'SELECT measured_at, weight_kg, body_fat_pct
     FROM body_metrics
     WHERE user_id = ? AND measured_at BETWEEN ? AND ?
     ORDER BY measured_at ASC, id ASC'
);
$stmt->execute([$uid, $start, $end]);
foreach ($stmt->fetchAll() as $row) {
    $bodyByDate[$row['measured_at']] = $row;
}

$height = (float)($profile['height_cm'] ?? 0);
$birthYear = isset($profile['birth_year']) ? (int)$profile['birth_year'] : 0;
$gender = (string)($profile['gender'] ?? 'other');
$activity = (string)($profile['activity_level'] ?? 'sedentary');
$age = calc_age($birthYear ?: null);
$lastKnownWeight = (float)($profile['weight_kg'] ?? 0);
if ($lastKnownWeight <= 0) {
    $lastKnownWeight = null;
}

$series = [];
$cursor = strtotime($start);
$endTs = strtotime($end);

while ($cursor <= $endTs) {
    $date = date('Y-m-d', $cursor);

    $weight = null;
    $bodyFat = null;
    if (isset($bodyByDate[$date])) {
        $weight = (float)$bodyByDate[$date]['weight_kg'];
        $bodyFat = $bodyByDate[$date]['body_fat_pct'] === null ? null : (float)$bodyByDate[$date]['body_fat_pct'];
        $lastKnownWeight = $weight;
    }

    // 非运动基础消耗（按当日体重推算）
    $baseKcal = null;
    if ($age !== null && $height > 0 && $lastKnownWeight !== null && $lastKnownWeight > 0) {
        $bmr = calc_bmr($lastKnownWeight, $height, $age, $gender);
        $baseFloat = calc_base_expenditure($bmr, $activity);
        $baseKcal = $baseFloat === null ? null : (int)round($baseFloat);
    }

    $workout = $workoutsByDate[$date] ?? null;
    $exerciseKcal = $workout ? (int)$workout['kcal'] : 0;
    // 每日总消耗 = 非运动基础消耗 + 当天运动消耗
    $tdee = $baseKcal === null ? null : $baseKcal + $exerciseKcal;

    $meal = $mealsByDate[$date] ?? null;
    if ($meal && (int)$meal['cnt'] > 0) {
        $intake = (int)$meal['kcal'];
        $source = 'recorded';
    } elseif ($dietProfile['configured']) {
        $intake = (int)$dietProfile['baseline_kcal'];
        $source = 'estimated';
    } else {
        $intake = null;
        $source = 'none';
    }

    $balance = ($intake !== null && $tdee !== null) ? $intake - $tdee : null;

    $series[] = [
        'date' => $date,
        'weight_kg' => $weight,
        'body_fat_pct' => $bodyFat,
        'intake_kcal' => $intake,
        'intake_source' => $source,
        'base_expenditure_kcal' => $baseKcal,
        'exercise_kcal' => $exerciseKcal,
        'tdee_kcal' => $tdee,
        'balance_kcal' => $balance,
        'balance_status' => balance_status($balance === null ? null : (float)$balance),
        'workouts' => $workout ? (int)$workout['cnt'] : 0,
        'minutes' => $workout ? (int)$workout['minutes'] : 0,
        'training_kcal' => $exerciseKcal,
        'xp' => $workout ? (int)$workout['xp'] : 0,
    ];

    $cursor = strtotime('+1 day', $cursor);
}

$weights = array_values(array_filter(array_column($series, 'weight_kg'), static fn($v) => $v !== null));
$weightLatest = count($weights) ? $weights[count($weights) - 1] : ($metrics['weight_kg'] ?? null);
$weightChange = count($weights) >= 2 ? round($weights[count($weights) - 1] - $weights[0], 1) : null;

$balances = array_values(array_filter(array_column($series, 'balance_kcal'), static fn($v) => $v !== null));
$intakes = array_values(array_filter(array_column($series, 'intake_kcal'), static fn($v) => $v !== null));
$avgBalance = count($balances) ? (int)round(array_sum($balances) / count($balances)) : null;
$avgIntake = count($intakes) ? (int)round(array_sum($intakes) / count($intakes)) : null;

$totalWorkouts = array_sum(array_column($series, 'workouts'));
$totalMinutes = array_sum(array_column($series, 'minutes'));
$totalTrainingKcal = array_sum(array_column($series, 'training_kcal'));
$totalXp = array_sum(array_column($series, 'xp'));
$activeDays = count(array_filter($series, static fn($s) => $s['workouts'] > 0));

json_out([
    'range' => $days,
    'start_date' => $start,
    'end_date' => $end,
    'metrics' => $metrics,
    'series' => $series,
    'summary' => [
        'weight_latest' => $weightLatest === null ? null : round((float)$weightLatest, 1),
        'weight_change' => $weightChange,
        'avg_intake' => $avgIntake,
        'avg_balance' => $avgBalance,
        'workouts' => $totalWorkouts,
        'minutes' => $totalMinutes,
        'training_kcal' => $totalTrainingKcal,
        'xp' => $totalXp,
        'active_days' => $activeDays,
    ],
]);
