<?php
declare(strict_types=1);

const DEFAULT_WORKOUT_DAYS = [1, 2, 3, 4, 5]; // 周一 ~ 周五

function parse_workout_days(?string $raw): array
{
    if ($raw === null || trim($raw) === '') {
        return DEFAULT_WORKOUT_DAYS;
    }
    $parts = [];
    foreach (explode(',', $raw) as $piece) {
        $d = (int)trim($piece);
        if ($d >= 1 && $d <= 7) {
            $parts[$d] = $d;
        }
    }
    $out = array_values($parts);
    sort($out);
    return $out ?: DEFAULT_WORKOUT_DAYS;
}

function normalize_workout_days_input($value): array
{
    if (!is_array($value)) {
        return [];
    }
    $out = [];
    foreach ($value as $item) {
        $d = (int)$item;
        if ($d >= 1 && $d <= 7) {
            $out[$d] = $d;
        }
    }
    $out = array_values($out);
    sort($out);
    return $out;
}

function is_training_day(array $days, string $date): bool
{
    $n = (int)date('N', strtotime($date)); // 1=周一 … 7=周日
    return in_array($n, $days, true);
}

function find_training_date(array $days, string $fromDate, int $direction, bool $includeSelf): ?string
{
    $ts = strtotime($fromDate);
    if (!$includeSelf) {
        $ts = strtotime($direction > 0 ? '+1 day' : '-1 day', $ts);
    }
    for ($i = 0; $i < 30; $i++) {
        $d = date('Y-m-d', $ts);
        if (is_training_day($days, $d)) {
            return $d;
        }
        $ts = strtotime($direction > 0 ? '+1 day' : '-1 day', $ts);
    }
    return null;
}

/**
 * 纯函数：根据训练日/时段/是否完成/当前时间，计算进度条状态。
 * 周期口径：上一个训练时段结束 → 下一个训练时段开始；
 * 时段内：已过时间 ÷ 时段长度；当天时段内完成训练 → completed 100%。
 */
function workout_window_state(array $days, string $startStr, string $endStr, bool $completed, int $nowTs): array
{
    $today = date('Y-m-d', $nowTs);
    $todayStart = strtotime($today . ' ' . $startStr);
    $todayEnd = strtotime($today . ' ' . $endStr);
    if ($todayEnd <= $todayStart) {
        $todayStart = strtotime($today . ' 09:00:00');
        $todayEnd = strtotime($today . ' 09:50:00');
        $startStr = '09:00:00';
        $endStr = '09:50:00';
    }
    $trainingToday = is_training_day($days, $today);
    $clamp = static fn(float $v): int => (int)round(max(0.0, min(100.0, $v)));
    $progress = 0.0;

    if ($trainingToday && $completed) {
        $status = 'completed';
        $progress = 100.0;
    } elseif ($trainingToday && $nowTs < $todayStart) {
        $status = 'upcoming';
        $prevDate = find_training_date($days, $today, -1, false);
        $cycleStart = $prevDate ? strtotime($prevDate . ' ' . $endStr) : $todayStart - 86400;
        $cycleEnd = $todayStart;
        $progress = $cycleEnd > $cycleStart
            ? (($nowTs - $cycleStart) / ($cycleEnd - $cycleStart)) * 100
            : 100.0;
    } elseif ($trainingToday && $nowTs <= $todayEnd) {
        $status = 'ongoing';
        $progress = (($nowTs - $todayStart) / max(1, $todayEnd - $todayStart)) * 100;
    } elseif ($trainingToday) {
        $status = 'missed';
        $nextDate = find_training_date($days, $today, 1, false);
        $cycleStart = $todayEnd;
        $cycleEnd = $nextDate ? strtotime($nextDate . ' ' . $startStr) : $todayEnd + 86400;
        $progress = $cycleEnd > $cycleStart
            ? (($nowTs - $cycleStart) / ($cycleEnd - $cycleStart)) * 100
            : 0.0;
    } else {
        $status = 'rest';
        $nextDate = find_training_date($days, $today, 1, true);
        $prevDate = find_training_date($days, $today, -1, false);
        $cycleEnd = $nextDate ? strtotime($nextDate . ' ' . $startStr) : $nowTs + 86400;
        $cycleStart = $prevDate ? strtotime($prevDate . ' ' . $endStr) : $cycleEnd - 86400;
        $progress = $cycleEnd > $cycleStart
            ? (($nowTs - $cycleStart) / ($cycleEnd - $cycleStart)) * 100
            : 0.0;
    }

    return [
        'is_training_day' => $trainingToday,
        'status' => $status,
        'progress' => $clamp($progress),
        'completed' => $completed,
        'window_start' => substr($startStr, 0, 5),
        'window_end' => substr($endStr, 0, 5),
        'workout_days' => $days,
    ];
}

function compute_workout_window(PDO $pdo, int $uid, array $profile, ?int $nowTs = null): array
{
    $nowTs = $nowTs ?? time();
    $days = parse_workout_days(isset($profile['workout_days']) ? (string)$profile['workout_days'] : null);
    $startStr = (string)($profile['workout_start'] ?? '09:00:00');
    $endStr = (string)($profile['workout_end'] ?? '09:50:00');
    if ($startStr === '') {
        $startStr = '09:00:00';
    }
    if ($endStr === '') {
        $endStr = '09:50:00';
    }

    $today = date('Y-m-d', $nowTs);
    $trainingToday = is_training_day($days, $today);

    $completed = false;
    if ($trainingToday) {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM workouts
             WHERE user_id = ? AND DATE(performed_at) = ?
               AND TIME(performed_at) >= ? AND TIME(performed_at) <= ?'
        );
        $stmt->execute([$uid, $today, $startStr, $endStr]);
        $completed = (int)$stmt->fetchColumn() > 0;
    }

    return workout_window_state($days, $startStr, $endStr, $completed, $nowTs);
}
