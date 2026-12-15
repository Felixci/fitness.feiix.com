<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/metrics.php';
require __DIR__ . '/lib/gamification.php';
require __DIR__ . '/lib/training.php';

require_method('GET');

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

$type = (string)($_GET['type'] ?? '');
if (!in_array($type, ATTRIBUTE_API_ORDER, true)) {
    json_out(['error' => '属性类型不合法'], 422);
}

$labels = ['strength' => '力量', 'cardio' => '有氧', 'focus' => '专注'];

$attributes = attributes_progress($pdo, $uid);
$attribute = null;
foreach ($attributes as $attr) {
    if ($attr['type'] === $type) {
        $attribute = $attr;
        break;
    }
}
if ($attribute === null) {
    json_out(['error' => '属性不存在'], 404);
}

$stmt = $pdo->prepare(
    'SELECT COUNT(*) AS cnt,
            COALESCE(SUM(kcal), 0) AS kcal,
            COALESCE(SUM(xp_awarded), 0) AS xp,
            COALESCE(SUM(minutes), 0) AS minutes,
            COALESCE(SUM(CASE WHEN type = \'strength\' THEN sets * reps * weight_kg ELSE 0 END), 0) AS volume
     FROM workouts WHERE user_id = ? AND type = ?'
);
$stmt->execute([$uid, $type]);
$statsRow = $stmt->fetch() ?: ['cnt' => 0, 'kcal' => 0, 'xp' => 0, 'minutes' => 0, 'volume' => 0];

$stmt = $pdo->prepare(
    'SELECT id, exercise, muscle_group, sets, reps, weight_kg, minutes, intensity,
            kcal, xp_awarded, performed_at
     FROM workouts WHERE user_id = ? AND type = ?
     ORDER BY performed_at DESC, id DESC LIMIT 10'
);
$stmt->execute([$uid, $type]);
$recent = [];
foreach ($stmt->fetchAll() as $r) {
    $recent[] = [
        'id' => (int)$r['id'],
        'exercise' => $r['exercise'],
        'muscle_group' => $r['muscle_group'],
        'sets' => $r['sets'] === null ? null : (int)$r['sets'],
        'reps' => $r['reps'] === null ? null : (int)$r['reps'],
        'weight_kg' => $r['weight_kg'] === null ? null : (float)$r['weight_kg'],
        'minutes' => (int)$r['minutes'],
        'intensity' => $r['intensity'],
        'kcal' => (int)$r['kcal'],
        'xp_awarded' => (int)$r['xp_awarded'],
        'performed_at' => $r['performed_at'],
    ];
}

$lastTs = last_workout_at($pdo, $uid, $type);

$exercises = [];
foreach (DEFAULT_EXERCISES as $ex) {
    if ($ex['type'] !== $type) {
        continue;
    }
    $exercises[] = [
        'key' => $ex['key'],
        'name' => $ex['name'],
        'muscle_group' => $ex['muscle_group'],
        'is_compound' => (bool)$ex['is_compound'],
        'is_bodyweight' => (bool)$ex['is_bodyweight'],
        'met' => $ex['met'] === null ? null : (float)$ex['met'],
    ];
}

json_out([
    'type' => $type,
    'label' => $labels[$type],
    'attribute' => $attribute,
    'grace_days' => DECAY_GRACE_DAYS[$type] ?? null,
    'last_workout_at' => $lastTs === null ? null : date('Y-m-d H:i:s', $lastTs),
    'stats' => [
        'workouts' => (int)$statsRow['cnt'],
        'kcal' => (int)$statsRow['kcal'],
        'xp' => (int)$statsRow['xp'],
        'minutes' => (int)$statsRow['minutes'],
        'volume' => (float)$statsRow['volume'],
    ],
    'recent' => $recent,
    'exercises' => $exercises,
    'muscle_groups' => MUSCLE_GROUPS,
]);
