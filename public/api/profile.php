<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/metrics.php';
require __DIR__ . '/lib/body.php';
require __DIR__ . '/lib/schedule.php';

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
    $activity = (string)($row['activity_level'] ?? 'sedentary');
    if (!isset(ACTIVITY_FACTORS[$activity])) {
        $activity = 'sedentary';
    }
    return [
        'gender' => $row['gender'],
        'birth_year' => $row['birth_year'] === null ? null : (int)$row['birth_year'],
        'height_cm' => $row['height_cm'] === null ? null : (float)$row['height_cm'],
        'weight_kg' => $row['weight_kg'] === null ? null : (float)$row['weight_kg'],
        'activity_level' => $activity,
        'workout_start' => substr((string)$row['workout_start'], 0, 5),
        'workout_end' => substr((string)$row['workout_end'], 0, 5),
        'workout_days' => parse_workout_days(isset($row['workout_days']) ? (string)$row['workout_days'] : null),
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

    $existing = fetch_profile($pdo, $uid);
    $existingDays = parse_workout_days(isset($existing['workout_days']) ? (string)$existing['workout_days'] : null);
    $startDefault = substr((string)($existing['workout_start'] ?? '09:00:00'), 0, 5);
    $endDefault = substr((string)($existing['workout_end'] ?? '09:50:00'), 0, 5);
    $start = (string)($in['workout_start'] ?? $startDefault);
    $end = (string)($in['workout_end'] ?? $endDefault);
    if (!valid_time($start) || !valid_time($end)) {
        json_out(['error' => '训练时段格式应为 HH:MM'], 422);
    }
    if ($end <= $start) {
        json_out(['error' => '结束时间必须晚于开始时间'], 422);
    }
    if (array_key_exists('workout_days', $in)) {
        $days = normalize_workout_days_input($in['workout_days']);
        if (!$days) {
            json_out(['error' => '训练日至少选择一天'], 422);
        }
    } else {
        $days = $existingDays;
    }
    $daysStr = implode(',', $days);

    $strict = !empty($in['strict_mode']) ? 1 : 0;

    $stmt = $pdo->prepare(
        'UPDATE profiles SET
            gender = ?, birth_year = ?, height_cm = ?, weight_kg = ?,
            activity_level = ?, workout_start = ?, workout_end = ?, workout_days = ?, strict_mode = ?
         WHERE user_id = ?'
    );
    $stmt->execute([
        $gender, $birthYear, $height, $weight,
        $activity, $start . ':00', $end . ':00', $daysStr, $strict, $uid,
    ]);

    $row = fetch_profile($pdo, $uid);
    json_out([
        'user' => ['id' => $uid, 'username' => $user['username']],
        'profile' => normalize_profile($row),
        'metrics' => build_metrics($row, latest_measured_body_fat($pdo, $uid)),
    ]);
}

json_out(['error' => 'Method Not Allowed'], 405);
