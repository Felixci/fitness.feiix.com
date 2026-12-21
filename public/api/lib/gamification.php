<?php
declare(strict_types=1);

/**
 * 属性、等级、衰减与体型规则。
 * 科学性说明：
 *  - 力量 28 天、有氧 14 天保护期（停训研究）
 *  - 专注永不衰减（设计选择）
 *  - 等级阈值 / 衰减比例属于游戏化参数
 */

const LEVEL_THRESHOLDS = [0, 300, 800, 1500]; // [Lv1, Lv2, Lv3, Lv4]

const ATTRIBUTE_API_ORDER = ['strength', 'cardio', 'focus'];

const DECAY_GRACE_DAYS = [
    'strength' => 28,
    'cardio' => 14,
    'focus' => null, // 永不为负
];

const DECAY_WEEKLY_PCT = 10.0;
const DECAY_MAX_PCT = 40.0;

const DAILY_XP_CAP = 120;

function level_from_xp(int $xp): array
{
    $level = 1;
    foreach (LEVEL_THRESHOLDS as $index => $threshold) {
        if ($xp >= $threshold) {
            $level = $index + 1;
        }
    }
    $current = LEVEL_THRESHOLDS[$level - 1];
    $next = $level < count(LEVEL_THRESHOLDS) ? LEVEL_THRESHOLDS[$level] : null;
    if ($next === null) {
        $progress = 100.0;
    } else {
        $progress = round(max(0, $xp - $current) / ($next - $current) * 100, 1);
    }
    return [
        'level' => $level,
        'current_threshold' => $current,
        'next_threshold' => $next,
        'progress' => $progress,
    ];
}

function effective_xp(string $type, int $xp, ?int $lastTs): int
{
    if ($xp <= 0) {
        return 0;
    }
    $grace = DECAY_GRACE_DAYS[$type] ?? null;
    if ($grace === null || $lastTs === null) {
        return $xp;
    }
    $daysInactive = (time() - $lastTs) / 86400;
    $beyond = $daysInactive - $grace;
    if ($beyond <= 0) {
        return $xp;
    }
    $pct = min(DECAY_MAX_PCT, $beyond / 7 * DECAY_WEEKLY_PCT);
    return (int)round($xp * (1 - $pct / 100));
}

function last_workout_at(PDO $pdo, int $uid, ?string $type = null): ?int
{
    if ($type === null) {
        $stmt = $pdo->prepare('SELECT MAX(performed_at) FROM workouts WHERE user_id = ?');
        $stmt->execute([$uid]);
    } else {
        $stmt = $pdo->prepare('SELECT MAX(performed_at) FROM workouts WHERE user_id = ? AND type = ?');
        $stmt->execute([$uid, $type]);
    }
    $value = $stmt->fetchColumn();
    if (!$value) {
        return null;
    }
    $ts = strtotime((string)$value);
    return $ts === false ? null : $ts;
}

/**
 * 一次查询各类型最近训练时间：['strength' => ts, 'cardio' => ts, ...]；无记录的 type 不出现。
 */
function last_workout_map(PDO $pdo, int $uid): array
{
    $stmt = $pdo->prepare(
        'SELECT type, MAX(performed_at) AS last_at FROM workouts WHERE user_id = ? GROUP BY type'
    );
    $stmt->execute([$uid]);
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $value = $row['last_at'] ?? null;
        if (!$value) {
            continue;
        }
        $ts = strtotime((string)$value);
        if ($ts !== false) {
            $map[$row['type']] = $ts;
        }
    }
    return $map;
}

function attributes_progress(PDO $pdo, int $uid, ?array $lastMap = null): array
{
    $stmt = $pdo->prepare('SELECT type, xp FROM attributes WHERE user_id = ?');
    $stmt->execute([$uid]);
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[$row['type']] = (int)$row['xp'];
    }

    if ($lastMap === null) {
        $lastMap = last_workout_map($pdo, $uid);
    }

    $result = [];
    foreach (ATTRIBUTE_API_ORDER as $type) {
        $xp = $rows[$type] ?? 0;
        $last = $lastMap[$type] ?? null;
        $effective = effective_xp($type, $xp, $last);
        $info = level_from_xp($effective);
        $result[] = [
            'type' => $type,
            'xp' => $xp,
            'effective_xp' => $effective,
            'decay_pct' => $xp > 0 ? round(($xp - $effective) / $xp * 100, 1) : 0.0,
            'level' => $info['level'],
            'progress' => $info['progress'],
            'current_threshold' => $info['current_threshold'],
            'next_threshold' => $info['next_threshold'],
        ];
    }
    return $result;
}

function muscle_level_from_strength(int $strengthLevel): string
{
    if ($strengthLevel <= 1) {
        return 'low';
    }
    if ($strengthLevel <= 3) {
        return 'medium';
    }
    return 'high';
}

function body_type_label(?string $muscleLevel, ?string $fatLevel): ?string
{
    if ($muscleLevel === null || $fatLevel === null) {
        return null;
    }
    $map = [
        'low' => ['low' => '偏瘦', 'medium' => '匀称偏软', 'high' => '超重'],
        'medium' => ['low' => '精瘦', 'medium' => '匀称', 'high' => '微胖'],
        'high' => ['low' => '精壮', 'medium' => '健壮', 'high' => '壮硕'],
    ];
    return $map[$muscleLevel][$fatLevel] ?? null;
}

function activity_status(?int $lastAnyTs): string
{
    if ($lastAnyTs === null) {
        return '待训练';
    }
    $days = (time() - $lastAnyTs) / 86400;
    if ($days <= 7) {
        return '活跃';
    }
    if ($days > 14) {
        return '久未训练';
    }
    return '待训练';
}
