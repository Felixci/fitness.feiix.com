<?php
declare(strict_types=1);

/**
 * 健康科普详情页（运动型 / 热量平衡）所需的轻量状态接口。
 * 只返回当前状态与相关派生指标，口径与 dashboard.php 完全一致。
 */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/metrics.php';
require __DIR__ . '/lib/gamification.php';
require __DIR__ . '/lib/diet.php';
require __DIR__ . '/lib/body.php';
require __DIR__ . '/lib/training.php';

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

$metrics = build_metrics($profile, latest_measured_body_fat($pdo, $uid));
$lastWorkoutMap = last_workout_map($pdo, $uid);
$attributes = attributes_progress($pdo, $uid, $lastWorkoutMap);

$strengthLevel = 1;
foreach ($attributes as $attr) {
    if ($attr['type'] === 'strength') {
        $strengthLevel = (int)$attr['level'];
        break;
    }
}
$muscleLevel = muscle_level_from_strength($strengthLevel);
$bodyType = body_type_label($muscleLevel, $metrics['fat_level']);

// 今日总消耗 = 非运动基础消耗 + 今日运动净消耗
$today = date('Y-m-d');
$tomorrow = date('Y-m-d', strtotime('+1 day'));
$baseKcal = $metrics['base_expenditure_kcal'];
$exerciseKcal = workout_kcal_between($pdo, $uid, $today . ' 00:00:00', $tomorrow . ' 00:00:00');
$totalKcal = $baseKcal === null ? null : (int)$baseKcal + $exerciseKcal;
$nutrition = nutrition_snapshot($pdo, $uid, $totalKcal);

json_out([
    'body_type' => [
        'label' => $bodyType,
        'muscle_level' => $muscleLevel,
        'fat_level' => $metrics['fat_level'],
    ],
    'nutrition' => $nutrition,
    'energy' => [
        'base_kcal' => $baseKcal,
        'exercise_kcal' => $exerciseKcal,
        'total_kcal' => $totalKcal,
    ],
    'metrics' => [
        'age' => $metrics['age'],
        'weight_kg' => $metrics['weight_kg'],
        'bmi' => $metrics['bmi'],
        'body_fat_pct' => $metrics['body_fat_pct'],
        'body_fat_source' => $metrics['body_fat_source'],
        'bmr_kcal' => $metrics['bmr_kcal'],
        'activity_level' => $metrics['activity_level'],
        'activity_factor' => $metrics['activity_factor'],
        'base_expenditure_kcal' => $baseKcal,
        'tdee_kcal' => $metrics['tdee_kcal'],
    ],
]);
