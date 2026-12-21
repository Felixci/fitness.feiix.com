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

const EXCITED_HOURS = 4; // 完成后打勾激励期

/**
 * 纯函数：健身时段进度条（GTA 风格）。
 * 状态：
 * - rest_done：周末 / 计划休息 → 粉色满条 + ✓
 * - completed：当天时段内完成计划，完成后 4 小时激励期内 → 粉色满条 + ✓
 * - charging：激励期结束（或未完成时段结束后 4 小时）→ 下一次非休息工作日时段开始，0% → 100% 向右流
 * - ongoing：工作日时段开放中未完成 → 剩余时间递减，向左流
 * - waiting：工作日时段开始前等待（无更早充能起点时从当天 0:00 起算）→ 空条
 * - missed：工作日时段已结束且未完成（结束后 4 小时内）→ 哭脸 + 空条
 */
function workout_window_state(
    array $days,
    string $startStr,
    string $endStr,
    bool $completed,
    int $nowTs,
    ?int $doneAtTs = null,
    ?int $nextStartTs = null,
    bool $restDay = false,
    ?int $preChargeStartTs = null,
    bool $preWindowCharge = false
): array {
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
    $chargeStartTs = $doneAtTs !== null ? $doneAtTs + EXCITED_HOURS * 3600 : null;

    if ($restDay) {
        $status = 'rest_done';
        $progress = 100.0;
        $completed = false;
    } elseif ($doneAtTs !== null && $completed) {
        if ($chargeStartTs !== null && $nextStartTs !== null && $nextStartTs > $chargeStartTs
            && $nowTs >= $chargeStartTs) {
            if ($nowTs < $nextStartTs) {
                $status = 'charging';
                $progress = (($nowTs - $chargeStartTs) / max(1, $nextStartTs - $chargeStartTs)) * 100;
            } else {
                $status = 'waiting';
                $progress = 0.0;
            }
        } else {
            $status = 'completed';
            $progress = 100.0;
        }
    } elseif ($trainingToday && $nowTs < $todayStart) {
        // 时段开始前：等待充能（前一天完成后 4h 延续而来，或当天 0:00 起）
        $origin = $preChargeStartTs ?? strtotime($today . ' 00:00:00');
        $nextStartTs = $todayStart;
        $chargeStartTs = $origin;
        $status = $preWindowCharge ? 'charging' : 'waiting';
        if ($todayStart > $origin && $nowTs >= $origin) {
            $progress = (($nowTs - $origin) / ($todayStart - $origin)) * 100;
        } else {
            $progress = 100.0;
        }
    } elseif ($trainingToday && $nowTs >= $todayStart && $nowTs <= $todayEnd) {
        $status = 'ongoing';
        $progress = (($todayEnd - $nowTs) / max(1, $todayEnd - $todayStart)) * 100;
    } else {
        // 时段结束未完成：4 小时内显示「已错过」，之后向下一非休息工作日时段开始充能
        $missChargeStart = $todayEnd + EXCITED_HOURS * 3600;
        if ($nowTs <= $missChargeStart) {
            $status = 'missed';
            $progress = 0.0;
        } elseif ($nextStartTs !== null && $nextStartTs > $missChargeStart) {
            $chargeStartTs = $missChargeStart;
            if ($nowTs < $nextStartTs) {
                $status = 'charging';
                $progress = (($nowTs - $missChargeStart) / max(1, $nextStartTs - $missChargeStart)) * 100;
            } else {
                $status = 'waiting';
                $progress = 0.0;
            }
        } else {
            $status = 'missed';
            $progress = 0.0;
        }
    }

    return [
        'is_training_day' => $trainingToday,
        'is_rest_day' => $restDay,
        'status' => $status,
        'progress' => $clamp($progress),
        'completed' => $completed && $status === 'completed',
        'day_completed' => $doneAtTs !== null && $completed,
        'window_start' => substr($startStr, 0, 5),
        'window_end' => substr($endStr, 0, 5),
        'start_ts' => $todayStart,
        'end_ts' => $todayEnd,
        'now_ts' => $nowTs,
        'done_at_ts' => $doneAtTs,
        'charge_start_ts' => $chargeStartTs,
        'next_start_ts' => $nextStartTs,
        'pre_window_charge' => $preWindowCharge,
        'workout_days' => $days,
    ];
}

/** 当天时段内最早一次满足计划的训练时间戳；未完成返回 null */
function workout_done_at(PDO $pdo, int $uid, string $date, ?string $planValue, string $startStr, string $endStr): ?int
{
    if ($planValue === 'rest') {
        return null;
    }
    $from = $date . ' ' . $startStr;
    $to = $date . ' ' . $endStr;
    if ($planValue === null) {
        $stmt = $pdo->prepare(
            'SELECT MIN(performed_at) FROM workouts
             WHERE user_id = ? AND performed_at >= ? AND performed_at <= ?'
        );
        $stmt->execute([$uid, $from, $to]);
    } else {
        $stmt = $pdo->prepare(
            "SELECT MIN(performed_at) FROM workouts
             WHERE user_id = ? AND type = 'strength' AND performed_at >= ? AND performed_at <= ? AND muscle_group = ?"
        );
        $stmt->execute([$uid, $from, $to, $planValue]);
    }
    $value = $stmt->fetchColumn();
    return $value ? (int)strtotime((string)$value) : null;
}

/** 下一个非休息工作日（跳过周末和计划=休息的日期）的时段开始时间戳 */
function next_active_window_start(PDO $pdo, int $uid, string $startStr, int $nowTs): ?int
{
    $base = strtotime(date('Y-m-d', $nowTs));
    $stmt = $pdo->prepare('SELECT plan_value FROM workout_plans WHERE user_id = ? AND plan_date = ?');
    for ($i = 1; $i <= 60; $i++) {
        $dayTs = strtotime('+' . $i . ' day', $base);
        $date = date('Y-m-d', $dayTs);
        if (!is_training_day(DEFAULT_WORKOUT_DAYS, $date)) {
            continue;
        }
        $stmt->execute([$uid, $date]);
        $plan = $stmt->fetchColumn();
        if ($plan === 'rest') {
            continue;
        }
        return strtotime($date . ' ' . $startStr);
    }
    return null;
}

/** 最近一个有效训练日（工作日且计划≠休息）的完成情况，跳过周末和休息日 */
function previous_active_day_done(PDO $pdo, int $uid, string $startStr, string $endStr, int $nowTs): ?array
{
    $base = strtotime(date('Y-m-d', $nowTs));
    $stmt = $pdo->prepare('SELECT plan_value FROM workout_plans WHERE user_id = ? AND plan_date = ?');
    for ($i = 1; $i <= 60; $i++) {
        $dayTs = strtotime('-' . $i . ' day', $base);
        $date = date('Y-m-d', $dayTs);
        if (!is_training_day(DEFAULT_WORKOUT_DAYS, $date)) {
            continue;
        }
        $stmt->execute([$uid, $date]);
        $plan = $stmt->fetchColumn();
        $planValue = ($plan === false || $plan === null) ? null : (string)$plan;
        if ($planValue === 'rest') {
            continue;
        }
        $doneAt = workout_done_at($pdo, $uid, $date, $planValue, $startStr, $endStr);
        return ['date' => $date, 'plan' => $planValue, 'done_at_ts' => $doneAt];
    }
    return null;
}

function compute_workout_window(
    PDO $pdo,
    int $uid,
    array $profile,
    ?bool $completedOverride = null,
    ?int $nowTs = null,
    ?string $planValue = null
): array {
    $nowTs = $nowTs ?? time();
    $days = DEFAULT_WORKOUT_DAYS; // 每周规则固定：周一~周五
    $startStr = (string)($profile['workout_start'] ?? '09:00:00');
    $endStr = (string)($profile['workout_end'] ?? '09:50:00');
    if ($startStr === '') {
        $startStr = '09:00:00';
    }
    if ($endStr === '') {
        $endStr = '09:50:00';
    }
    $today = date('Y-m-d', $nowTs);
    $dayStartTs = strtotime($today . ' 00:00:00');
    // 时段无效（结束不晚于开始）时回退默认
    if (strtotime($today . ' ' . $endStr) <= strtotime($today . ' ' . $startStr)) {
        $startStr = '09:00:00';
        $endStr = '09:50:00';
    }
    $todayStartTs = strtotime($today . ' ' . $startStr);
    $trainingToday = is_training_day($days, $today);
    $restDay = !$trainingToday || $planValue === 'rest';

    $doneAtTs = null;
    $completed = false;
    if (!$restDay) {
        $doneAtTs = workout_done_at($pdo, $uid, $today, $planValue, $startStr, $endStr);
        $completed = $doneAtTs !== null;
    }
    if ($completedOverride !== null) {
        $completed = $completedOverride;
        if (!$completed) {
            $doneAtTs = null;
        }
    }
    $nextStartTs = $restDay ? null : next_active_window_start($pdo, $uid, $startStr, $nowTs);

    // 时段开始前：默认当天 0:00 起充能；若上一有效训练日有充能起点
    // （完成 → 完成+4h；未完成 → 该日时段结束+4h）且早于今日开始，则延续该起点连续充能
    $preWindowCharge = false;
    $preChargeStartTs = $dayStartTs;
    if (!$restDay && !$completed && $nowTs < $todayStartTs) {
        $prev = previous_active_day_done($pdo, $uid, $startStr, $endStr, $nowTs);
        if ($prev !== null) {
            $prevOrigin = $prev['done_at_ts'] !== null
                ? (int)$prev['done_at_ts'] + EXCITED_HOURS * 3600
                : (int)strtotime($prev['date'] . ' ' . $endStr) + EXCITED_HOURS * 3600;
            if ($prevOrigin < $todayStartTs) {
                $preWindowCharge = true;
                $preChargeStartTs = $prevOrigin;
            }
        }
    }

    return workout_window_state(
        $days,
        $startStr,
        $endStr,
        $completed,
        $nowTs,
        $doneAtTs,
        $nextStartTs,
        $restDay,
        $preChargeStartTs,
        $preWindowCharge
    );
}
