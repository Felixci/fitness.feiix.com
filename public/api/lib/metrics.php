<?php
declare(strict_types=1);

/**
 * 科学计算工具。
 * BMR/TDEE：Mifflin-St Jeor (1990) + 活动系数(PAL)
 * 体脂率：Deurenberg et al. (1991)，适用成人 > 15 岁
 */

const ACTIVITY_FACTORS = [
    'sedentary' => 1.2,
    'light' => 1.375,
    'moderate' => 1.55,
    'high' => 1.725,
    'extreme' => 1.9,
];

function calc_age(?int $birthYear): ?int
{
    if (!$birthYear) {
        return null;
    }
    return (int)date('Y') - $birthYear;
}

function calc_bmi(float $weightKg, float $heightCm): ?float
{
    if ($weightKg <= 0 || $heightCm <= 0) {
        return null;
    }
    $m = $heightCm / 100;
    return $weightKg / ($m * $m);
}

function calc_bmr(float $weightKg, float $heightCm, int $age, string $gender): ?float
{
    $base = 10 * $weightKg + 6.25 * $heightCm - 5 * $age;
    if ($gender === 'male') {
        return $base + 5;
    }
    if ($gender === 'female') {
        return $base - 161;
    }
    return null;
}

function calc_tdee(?float $bmr, string $activityLevel): ?float
{
    if ($bmr === null || !isset(ACTIVITY_FACTORS[$activityLevel])) {
        return null;
    }
    return $bmr * ACTIVITY_FACTORS[$activityLevel];
}

function calc_body_fat(float $bmi, int $age, string $gender): ?float
{
    if ($age <= 15 || !in_array($gender, ['male', 'female'], true)) {
        return null;
    }
    $sex = $gender === 'male' ? 1 : 0;
    return 1.20 * $bmi + 0.23 * $age - 10.8 * $sex - 5.4;
}

function fat_level(?float $bodyFatPct, string $gender): ?string
{
    if ($bodyFatPct === null) {
        return null;
    }
    if ($gender === 'male') {
        return $bodyFatPct <= 17 ? 'low' : ($bodyFatPct <= 24 ? 'medium' : 'high');
    }
    if ($gender === 'female') {
        return $bodyFatPct <= 24 ? 'low' : ($bodyFatPct <= 31 ? 'medium' : 'high');
    }
    return null;
}

/**
 * 由 profiles 行计算派生指标。
 * $measuredBodyFat：最近实测体脂率（可选）；有则优先于 Deurenberg 估算值。
 */
function build_metrics(array $profile, ?float $measuredBodyFat = null): array
{
    $age = calc_age(isset($profile['birth_year']) ? (int)$profile['birth_year'] : null);
    $height = isset($profile['height_cm']) ? (float)$profile['height_cm'] : 0.0;
    $weight = isset($profile['weight_kg']) ? (float)$profile['weight_kg'] : 0.0;
    $gender = $profile['gender'] ?? 'other';

    $bmi = calc_bmi($weight, $height);
    $estimatedBodyFat = ($bmi !== null && $age !== null) ? calc_body_fat($bmi, $age, $gender) : null;

    if ($measuredBodyFat !== null) {
        $bodyFat = $measuredBodyFat;
        $bodyFatSource = 'measured';
    } else {
        $bodyFat = $estimatedBodyFat;
        $bodyFatSource = $estimatedBodyFat === null ? null : 'estimated';
    }

    $bmr = ($age !== null && $height > 0 && $weight > 0)
        ? calc_bmr($weight, $height, $age, $gender)
        : null;
    $tdee = calc_tdee($bmr, $profile['activity_level'] ?? 'sedentary');

    return [
        'age' => $age,
        'weight_kg' => $weight > 0 ? round($weight, 1) : null,
        'bmi' => $bmi === null ? null : round($bmi, 1),
        'body_fat_pct' => $bodyFat === null ? null : round($bodyFat, 1),
        'body_fat_estimated' => $estimatedBodyFat === null ? null : round($estimatedBodyFat, 1),
        'body_fat_source' => $bodyFatSource,
        'bmr_kcal' => $bmr === null ? null : (int)round($bmr),
        'tdee_kcal' => $tdee === null ? null : (int)round($tdee),
        'fat_level' => fat_level($bodyFat, $gender),
    ];
}
