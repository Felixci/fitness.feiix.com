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
