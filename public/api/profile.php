<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/metrics.php';
require __DIR__ . '/lib/body.php';

function fetch_profile(PDO $pdo, int $uid): array
{
    $stmt = $pdo->prepare('SELECT * FROM profiles WHERE user_id = ?');
    $stmt->execute([$uid]);
    $row = $stmt->fetch();
    if (!$row) {
        $pdo->prepare('INSERT INTO profiles (user_id) VALUES (?)')->execute([$uid]);
        $stmt->execute([$uid]);
        $row = $stmt->fetch();
    }
    return $row;
}

function normalize_profile(array $row): array
{
    return [
        'gender' => $row['gender'],
        'birth_year' => $row['birth_year'] === null ? null : (int)$row['birth_year'],
        'height_cm' => $row['height_cm'] === null ? null : (float)$row['height_cm'],
        'weight_kg' => $row['weight_kg'] === null ? null : (float)$row['weight_kg'],
        'activity_level' => $row['activity_level'] ?? 'sedentary',
        'workout_start' => substr((string)$row['workout_start'], 0, 5),
        'workout_end' => substr((string)$row['workout_end'], 0, 5),
        'strict_mode' => (int)($row['strict_mode'] ?? 0),
        'updated_at' => $row['updated_at'],
    ];
}

function valid_time(string $value): bool
{
    return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value);
}

$user = require_login();
$pdo = db();
$uid = (int)$user['id'];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    $row = fetch_profile($pdo, $uid);
    json_out([
        'user' => ['id' => $uid, 'username' => $user['username']],
        'profile' => normalize_profile($row),
        'metrics' => build_metrics($row, latest_measured_body_fat($pdo, $uid)),
    ]);
}

if ($method === 'PUT') {
    $in = json_input();

    $gender = (string)($in['gender'] ?? 'other');
    if (!in_array($gender, ['male', 'female', 'other'], true)) {
        json_out(['error' => '性别参数不合法'], 422);
    }

    $currentYear = (int)date('Y');
    $birthYear = (int)($in['birth_year'] ?? 0);
    if ($birthYear < 1900 || $birthYear > $currentYear) {
        json_out(['error' => '请填写有效的出生年份'], 422);
    }

    $height = (float)($in['height_cm'] ?? 0);
    if ($height < 100 || $height > 250) {
        json_out(['error' => '身高需在 100–250 cm 之间'], 422);
    }

    $weight = (float)($in['weight_kg'] ?? 0);
    if ($weight < 30 || $weight > 300) {
        json_out(['error' => '体重需在 30–300 kg 之间'], 422);
    }

    $activity = (string)($in['activity_level'] ?? 'sedentary');
    if (!isset(ACTIVITY_FACTORS[$activity])) {
        json_out(['error' => '活动水平参数不合法'], 422);
    }

    $start = (string)($in['workout_start'] ?? '18:00');
    $end = (string)($in['workout_end'] ?? '22:00');
    if (!valid_time($start) || !valid_time($end)) {
        json_out(['error' => '训练时段格式应为 HH:MM'], 422);
    }

    $strict = !empty($in['strict_mode']) ? 1 : 0;

    $stmt = $pdo->prepare(
        'UPDATE profiles SET
            gender = ?, birth_year = ?, height_cm = ?, weight_kg = ?,
            activity_level = ?, workout_start = ?, workout_end = ?, strict_mode = ?
         WHERE user_id = ?'
    );
    $stmt->execute([
        $gender, $birthYear, $height, $weight,
        $activity, $start . ':00', $end . ':00', $strict, $uid,
    ]);

    $row = fetch_profile($pdo, $uid);
    json_out([
        'user' => ['id' => $uid, 'username' => $user['username']],
        'profile' => normalize_profile($row),
        'metrics' => build_metrics($row, latest_measured_body_fat($pdo, $uid)),
    ]);
}

json_out(['error' => 'Method Not Allowed'], 405);
