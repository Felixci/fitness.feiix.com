<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/schedule.php';

function valid_schedule_time(string $value): bool
{
    return (bool)preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value);
}

function schedule_fetch_row(PDO $pdo, int $uid): array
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

function schedule_payload(array $row): array
{
    return [
        'workout_start' => substr((string)($row['workout_start'] ?? '09:00:00'), 0, 5),
        'workout_end' => substr((string)($row['workout_end'] ?? '09:50:00'), 0, 5),
        'workout_days' => parse_workout_days(isset($row['workout_days']) ? (string)$row['workout_days'] : null),
    ];
}

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    json_out(['schedule' => schedule_payload(schedule_fetch_row($pdo, $uid))]);
}

if ($method === 'PUT') {
    $in = json_input();
    $current = schedule_payload(schedule_fetch_row($pdo, $uid));

    $start = (string)($in['workout_start'] ?? $current['workout_start']);
    $end = (string)($in['workout_end'] ?? $current['workout_end']);
    if (!valid_schedule_time($start) || !valid_schedule_time($end)) {
        json_out(['error' => '时段格式应为 HH:MM'], 422);
    }
    if ($end <= $start) {
        json_out(['error' => '结束时间必须晚于开始时间'], 422);
    }

    $days = array_key_exists('workout_days', $in)
        ? normalize_workout_days_input($in['workout_days'])
        : $current['workout_days'];
    if (!$days) {
        json_out(['error' => '训练日至少选择一天'], 422);
    }

    $stmt = $pdo->prepare(
        'UPDATE profiles SET workout_start = ?, workout_end = ?, workout_days = ? WHERE user_id = ?'
    );
    $stmt->execute([$start . ':00', $end . ':00', implode(',', $days), $uid]);

    json_out(['schedule' => schedule_payload(schedule_fetch_row($pdo, $uid))]);
}

json_out(['error' => 'Method Not Allowed'], 405);
