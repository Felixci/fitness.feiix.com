<?php
declare(strict_types=1);

const DIET_SLOTS = [
    'breakfast' => '早餐',
    'lunch' => '午餐',
    'dinner' => '晚餐',
    'snack' => '加餐',
];

const BALANCE_THRESHOLD_KCAL = 200;

/**
 * 读取用户的饮食画像（4 个餐次槽 + 基线合计）。
 */
function diet_profile_fetch(PDO $pdo, int $uid): array
{
    $stmt = $pdo->prepare('SELECT * FROM diet_profile_meals WHERE user_id = ?');
    $stmt->execute([$uid]);
    $rows = [];
    foreach ($stmt->fetchAll() as $row) {
        $rows[$row['slot']] = $row;
    }

    $slots = [];
    $baselineKcal = 0;
    $baselineProtein = 0.0;
    $configured = false;

    foreach (DIET_SLOTS as $slot => $label) {
        $row = $rows[$slot] ?? null;
        $name = $row ? (string)$row['name'] : '';
        $kcal = $row ? (int)$row['kcal'] : 0;
        $protein = $row ? (float)$row['protein_g'] : 0.0;
        if ($kcal > 0 || $name !== '') {
            $configured = true;
        }
        $baselineKcal += $kcal;
        $baselineProtein += $protein;
        $slots[] = [
            'slot' => $slot,
            'label' => $label,
            'name' => $name,
            'kcal' => $kcal,
            'protein_g' => $protein,
        ];
    }

    return [
        'slots' => $slots,
        'baseline_kcal' => $baselineKcal,
        'baseline_protein_g' => round($baselineProtein, 1),
        'configured' => $configured,
    ];
}

function balance_status(?float $balance): ?string
{
    if ($balance === null) {
        return null;
    }
    if ($balance < -BALANCE_THRESHOLD_KCAL) {
        return 'deficit';
    }
    if ($balance > BALANCE_THRESHOLD_KCAL) {
        return 'surplus';
    }
    return 'balanced';
}

/**
 * 今日热量平衡快照（dashboard.php 与 guide.php 共用，返回结构与口径保持一致）。
 * 今日有饮食明细用明细合计，否则用饮食画像基线估算；都没有则 intake 为 null。
 */
function nutrition_snapshot(PDO $pdo, int $uid, ?int $dailyExpenditure): array
{
    $today = date('Y-m-d');
    $todayStart = $today . ' 00:00:00';
    $tomorrowStart = date('Y-m-d', strtotime('+1 day')) . ' 00:00:00';

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS cnt, COALESCE(SUM(kcal), 0) AS kcal, COALESCE(SUM(protein_g), 0) AS protein
         FROM meals WHERE user_id = ? AND eaten_at >= ? AND eaten_at < ?'
    );
    $stmt->execute([$uid, $todayStart, $tomorrowStart]);
    $mealRow = $stmt->fetch() ?: ['cnt' => 0, 'kcal' => 0, 'protein' => 0];
    $recordedCount = (int)$mealRow['cnt'];

    $dietProfile = diet_profile_fetch($pdo, $uid);

    if ($recordedCount > 0) {
        $intakeKcal = (int)$mealRow['kcal'];
        $intakeProtein = round((float)$mealRow['protein'], 1);
        $intakeSource = 'recorded';
    } elseif ($dietProfile['configured']) {
        $intakeKcal = (int)$dietProfile['baseline_kcal'];
        $intakeProtein = (float)$dietProfile['baseline_protein_g'];
        $intakeSource = 'estimated';
    } else {
        $intakeKcal = null;
        $intakeProtein = null;
        $intakeSource = 'none';
    }

    $balanceKcal = ($intakeKcal !== null && $dailyExpenditure !== null) ? $intakeKcal - $dailyExpenditure : null;

    return [
        'intake_kcal' => $intakeKcal,
        'intake_source' => $intakeSource,
        'protein_g' => $intakeProtein,
        'baseline_kcal' => $dietProfile['configured'] ? (int)$dietProfile['baseline_kcal'] : null,
        'balance_kcal' => $balanceKcal,
        'balance_status' => balance_status($balanceKcal === null ? null : (float)$balanceKcal),
        'recorded_meals_today' => $recordedCount,
    ];
}

function diet_normalize_datetime($value): string
{
    if ($value === null || $value === '') {
        return date('Y-m-d H:i:s');
    }
    $s = str_replace('T', ' ', trim((string)$value));
    if (strlen($s) === 16) {
        $s .= ':00';
    }
    $dt = DateTime::createFromFormat('Y-m-d H:i:s', $s);
    if ($dt === false || $dt->format('Y-m-d H:i:s') !== $s) {
        json_out(['error' => '时间格式不正确'], 422);
    }
    return $s;
}

const AI_DIET_UNLOCK_DAYS = 7;

/**
 * 个人饮食画像解锁进度：累计至少 7 个不同日期有 AI 饮食记录即解锁。
 * 返回 ['ai_days' => int, 'required_days' => int, 'unlocked' => bool]。
 */
function ai_diet_progress(PDO $pdo, int $uid): array
{
    $stmt = $pdo->prepare(
        "SELECT COUNT(DISTINCT DATE(eaten_at)) FROM meals WHERE user_id = ? AND source = 'ai'"
    );
    $stmt->execute([$uid]);
    $days = (int)$stmt->fetchColumn();
    return [
        'ai_days' => $days,
        'required_days' => AI_DIET_UNLOCK_DAYS,
        'unlocked' => $days >= AI_DIET_UNLOCK_DAYS,
    ];
}
