<?php
declare(strict_types=1);

require_once __DIR__ . '/schedule.php';

const PLAN_VALUES = [
    'chest' => '胸',
    'shoulder' => '肩',
    'back' => '背',
    'legs' => '腿',
    'rest' => '休息',
];

const PLAN_MUSCLE_VALUES = ['chest', 'shoulder', 'back', 'legs'];
const WEEKLY_TARGET_DAYS = 4;
const PENALTY_PER_DAY_PCT = 5;
const PENALTY_MAX_PCT = 20;

function week_start_date(int $ts): string
{
    $n = (int)date('N', $ts); // 1=周一
    $dayStart = strtotime(date('Y-m-d', $ts));
    return date('Y-m-d', strtotime('-' . ($n - 1) . ' day', $dayStart));
}

function plan_fetch_for_date(PDO $pdo, int $uid, string $date): ?string
{
    $stmt = $pdo->prepare('SELECT plan_value FROM workout_plans WHERE user_id = ? AND plan_date = ?');
    $stmt->execute([$uid, $date]);
    $value = $stmt->fetchColumn();
    return ($value === false || $value === null) ? null : (string)$value;
}

function plan_fetch_map(PDO $pdo, int $uid, string $start, string $end): array
{
    $stmt = $pdo->prepare(
        'SELECT plan_date, plan_value FROM workout_plans WHERE user_id = ? AND plan_date BETWEEN ? AND ?'
    );
    $stmt->execute([$uid, $start, $end]);
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[$row['plan_date']] = $row['plan_value'];
    }
    return $map;
}

function plan_window_times(PDO $pdo, int $uid): array
{
    static $cache = [];
    if (isset($cache[$uid])) {
        return $cache[$uid];
    }
    $stmt = $pdo->prepare('SELECT workout_start, workout_end FROM profiles WHERE user_id = ?');
    $stmt->execute([$uid]);
    $row = $stmt->fetch();
    $start = (string)($row['workout_start'] ?? '09:00:00');
    $end = (string)($row['workout_end'] ?? '09:50:00');
    if ($start === '') {
        $start = '09:00:00';
    }
    if ($end === '') {
        $end = '09:50:00';
    }
    return $cache[$uid] = [$start, $end];
}

function date_has_strength_muscle(PDO $pdo, int $uid, string $date, string $muscle): bool
{
    $nextDay = date('Y-m-d', strtotime($date . ' +1 day'));
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM workouts
         WHERE user_id = ? AND type = 'strength' AND performed_at >= ? AND performed_at < ? AND muscle_group = ?"
    );
    $stmt->execute([$uid, $date . ' 00:00:00', $nextDay . ' 00:00:00', $muscle]);
    return (int)$stmt->fetchColumn() > 0;
}

function date_has_strength_muscle_in_window(PDO $pdo, int $uid, string $date, string $muscle, string $start, string $end): bool
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) FROM workouts
         WHERE user_id = ? AND type = 'strength' AND performed_at >= ? AND performed_at <= ? AND muscle_group = ?"
    );
    $stmt->execute([$uid, $date . ' ' . $start, $date . ' ' . $end, $muscle]);
    return (int)$stmt->fetchColumn() > 0;
}

function date_has_any_workout_in_window(PDO $pdo, int $uid, string $date, string $start, string $end): bool
{
    $stmt = $pdo->prepare(
        'SELECT COUNT(*) FROM workouts
         WHERE user_id = ? AND performed_at >= ? AND performed_at <= ?'
    );
    $stmt->execute([$uid, $date . ' ' . $start, $date . ' ' . $end]);
    return (int)$stmt->fetchColumn() > 0;
}

/**
 * 每日打勾判定（GTA 风格：必须在健身时段内完成）：
 * - 仅限周一~周五训练日
 * - 计划=某部位：当天时段内有该部位的力量训练 → true
 * - 计划=休息：false（不要求训练、不打勾）
 * - 无计划：兜底：当天时段内任意训练 → true
 */
function plan_day_done(PDO $pdo, int $uid, string $date, ?string $planValue): bool
{
    if (!is_training_day(DEFAULT_WORKOUT_DAYS, $date)) {
        return false;
    }
    [$start, $end] = plan_window_times($pdo, $uid);
    if ($planValue === null) {
        return date_has_any_workout_in_window($pdo, $uid, $date, $start, $end);
    }
    if ($planValue === 'rest') {
        return false;
    }
    return date_has_strength_muscle_in_window($pdo, $uid, $date, $planValue, $start, $end);
}

/**
 * 本周（周一~周五）训练计划完成情况。
 */
function plan_week_progress(PDO $pdo, int $uid, int $nowTs, ?array $plans = null): array
{
    $today = date('Y-m-d', $nowTs);
    $weekStart = week_start_date($nowTs);
    $weekEnd = date('Y-m-d', strtotime($weekStart . ' +6 day'));
    if ($plans === null) {
        $plans = plan_fetch_map($pdo, $uid, $weekStart, $weekEnd);
    }
    $labels = ['一', '二', '三', '四', '五'];
    $days = [];
    $completedCount = 0;
    [$winStart, $winEnd] = plan_window_times($pdo, $uid);

    // 一次取出本周力量训练，在 PHP 内按「日期 + 时段」判定完成情况（与原逐日查询等价）
    $doneSet = [];
    $weekEndExclusive = date('Y-m-d', strtotime($weekStart . ' +7 day')) . ' 00:00:00';
    $stmt = $pdo->prepare(
        "SELECT performed_at, muscle_group FROM workouts
         WHERE user_id = ? AND type = 'strength' AND performed_at >= ? AND performed_at < ?"
    );
    $stmt->execute([$uid, $weekStart . ' 00:00:00', $weekEndExclusive]);
    foreach ($stmt->fetchAll() as $row) {
        $ts = strtotime((string)$row['performed_at']);
        if ($ts === false) {
            continue;
        }
        $time = date('H:i:s', $ts);
        if ($time < $winStart || $time > $winEnd) {
            continue;
        }
        $doneSet[date('Y-m-d', $ts) . '|' . $row['muscle_group']] = true;
    }

    for ($i = 0; $i < 5; $i++) {
        $date = date('Y-m-d', strtotime($weekStart . ' +' . $i . ' day'));
        $plan = $plans[$date] ?? null;
        $done = $plan !== null && $plan !== 'rest' && isset($doneSet[$date . '|' . $plan]);
        if ($done) {
            $completedCount++;
        }
        $days[] = [
            'date' => $date,
            'label' => $labels[$i],
            'plan' => $plan,
            'plan_label' => $plan === null ? null : (PLAN_VALUES[$plan] ?? null),
            'is_rest' => $plan === 'rest',
            'completed' => $done,
            'is_today' => $date === $today,
            'is_future' => $date > $today,
        ];
    }

    return [
        'week_start' => $weekStart,
        'days' => $days,
        'completed_count' => $completedCount,
        'target' => WEEKLY_TARGET_DAYS,
        'penalty_per_day_pct' => PENALTY_PER_DAY_PCT,
        'penalty_max_pct' => PENALTY_MAX_PCT,
    ];
}

/**
 * 结算已过完的周（幂等）：
 * - 某周完全没设置过工作日计划 → 豁免不扣
 * - 完成 < 4 天：每少 1 天扣力量 XP 5%，上限 20%
 */
function settle_weekly_penalties(PDO $pdo, int $uid, ?int $nowTs = null): void
{
    $nowTs = $nowTs ?? time();
    $stmt = $pdo->prepare('SELECT MIN(plan_date) FROM workout_plans WHERE user_id = ?');
    $stmt->execute([$uid]);
    $first = $stmt->fetchColumn();
    if (!$first) {
        return;
    }

    $firstWeek = week_start_date(strtotime((string)$first));
    $currentWeek = week_start_date($nowTs);
    $lastCompleteWeek = date('Y-m-d', strtotime($currentWeek . ' -7 day'));

    // 已结算到上周（或更晚）时直接返回：结算按周顺序连续写入，无需逐周检查
    $stmt = $pdo->prepare('SELECT MAX(week_start) FROM weekly_penalties WHERE user_id = ?');
    $stmt->execute([$uid]);
    $maxSettled = $stmt->fetchColumn();
    if ($maxSettled && (string)$maxSettled >= $lastCompleteWeek) {
        return;
    }

    $week = $firstWeek;
    $guard = 0;
    [$winStart, $winEnd] = plan_window_times($pdo, $uid);
    $checkSettled = $pdo->prepare('SELECT id FROM weekly_penalties WHERE user_id = ? AND week_start = ?');
    $insertPenalty = $pdo->prepare(
        'INSERT INTO weekly_penalties (user_id, week_start, completed_days, missed_days, penalty_pct)
         VALUES (?, ?, ?, ?, ?)'
    );
    $selectXp = $pdo->prepare("SELECT xp FROM attributes WHERE user_id = ? AND type = 'strength'");
    $updateXp = $pdo->prepare("UPDATE attributes SET xp = ? WHERE user_id = ? AND type = 'strength'");
    while ($week <= $lastCompleteWeek && $guard < 520) {
        $guard++;
        $checkSettled->execute([$uid, $week]);
        if ($checkSettled->fetchColumn()) {
            $week = date('Y-m-d', strtotime($week . ' +7 day'));
            continue;
        }

        $weekEnd = date('Y-m-d', strtotime($week . ' +6 day'));
        $plans = plan_fetch_map($pdo, $uid, $week, $weekEnd);

        $hasWeekdayPlan = false;
        $completed = 0;
        for ($i = 0; $i < 5; $i++) {
            $date = date('Y-m-d', strtotime($week . ' +' . $i . ' day'));
            $plan = $plans[$date] ?? null;
            if ($plan !== null) {
                $hasWeekdayPlan = true;
            }
            if ($plan !== null && $plan !== 'rest'
                && date_has_strength_muscle_in_window($pdo, $uid, $date, $plan, $winStart, $winEnd)) {
                $completed++;
            }
        }

        if (!$hasWeekdayPlan) {
            $insertPenalty->execute([$uid, $week, 0, 0, 0]);
            $week = date('Y-m-d', strtotime($week . ' +7 day'));
            continue;
        }

        $missed = max(0, WEEKLY_TARGET_DAYS - $completed);
        $pct = min(PENALTY_MAX_PCT, $missed * PENALTY_PER_DAY_PCT);

        if ($pct > 0) {
            $selectXp->execute([$uid]);
            $xp = $selectXp->fetchColumn();
            if ($xp !== false && $xp !== null) {
                $newXp = max(0, (int)round((int)$xp * (100 - $pct) / 100));
                $updateXp->execute([$newXp, $uid]);
            }
        }

        $insertPenalty->execute([$uid, $week, $completed, $missed, $pct]);

        $week = date('Y-m-d', strtotime($week . ' +7 day'));
    }
}

function plan_muscle_status(PDO $pdo, int $uid, ?int $nowTs = null): array
{
    $nowTs = $nowTs ?? time();
    $placeholders = implode(',', array_fill(0, count(PLAN_MUSCLE_VALUES), '?'));
    $stmt = $pdo->prepare(
        "SELECT muscle_group, MAX(performed_at) AS last_at FROM workouts
         WHERE user_id = ? AND type = 'strength' AND muscle_group IN ($placeholders)
         GROUP BY muscle_group"
    );
    $stmt->execute(array_merge([$uid], PLAN_MUSCLE_VALUES));
    $lastMap = [];
    foreach ($stmt->fetchAll() as $row) {
        $lastMap[$row['muscle_group']] = $row['last_at'];
    }

    $out = [];
    foreach (PLAN_MUSCLE_VALUES as $muscle) {
        $last = $lastMap[$muscle] ?? null;
        $hours = $last ? ($nowTs - strtotime((string)$last)) / 3600 : null;
        $out[] = [
            'value' => $muscle,
            'label' => PLAN_VALUES[$muscle],
            'hours_since' => $hours === null ? null : round($hours, 1),
            'recovering' => $hours !== null && $hours < 48,
        ];
    }
    return $out;
}
