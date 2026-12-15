<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/metrics.php';
require __DIR__ . '/lib/gamification.php';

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

$metrics = build_metrics($profile);
$attributes = attributes_progress($pdo, $uid);

$strengthLevel = 1;
foreach ($attributes as $attr) {
    if ($attr['type'] === 'strength') {
        $strengthLevel = (int)$attr['level'];
        break;
    }
}
$muscleLevel = muscle_level_from_strength($strengthLevel);
$bodyType = body_type_label($muscleLevel, $metrics['fat_level']);

$lastAny = last_workout_at($pdo, $uid);
$status = activity_status($lastAny);

$today = date('Y-m-d');
$stmt = $pdo->prepare(
    'SELECT COALESCE(SUM(minutes), 0) AS minutes,
            COALESCE(SUM(kcal), 0) AS kcal,
            COALESCE(MAX(in_window), 0) AS in_window
     FROM workouts
     WHERE user_id = ? AND DATE(performed_at) = ?'
);
$stmt->execute([$uid, $today]);
$todayRow = $stmt->fetch() ?: ['minutes' => 0, 'kcal' => 0, 'in_window' => 0];

json_out([
    'user' => ['id' => $uid, 'username' => $user['username']],
    'metrics' => $metrics,
    'attributes' => $attributes,
    'body_type' => [
        'label' => $bodyType,
        'muscle_level' => $muscleLevel,
        'fat_level' => $metrics['fat_level'],
    ],
    'status' => $status,
    'today' => [
        'minutes' => (int)$todayRow['minutes'],
        'kcal' => (int)$todayRow['kcal'],
        'in_window' => (bool)$todayRow['in_window'],
    ],
]);
