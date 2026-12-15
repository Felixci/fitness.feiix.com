<?php
declare(strict_types=1);

/**
 * 最近一次实测体脂率（默认只认 30 天内的记录）。
 */
function latest_measured_body_fat(PDO $pdo, int $uid, int $days = 30): ?float
{
    $since = date('Y-m-d', strtotime('-' . $days . ' days'));
    $stmt = $pdo->prepare(
        'SELECT body_fat_pct FROM body_metrics
         WHERE user_id = ? AND body_fat_pct IS NOT NULL AND measured_at >= ?
         ORDER BY measured_at DESC, id DESC LIMIT 1'
    );
    $stmt->execute([$uid, $since]);
    $value = $stmt->fetchColumn();
    return ($value === false || $value === null) ? null : (float)$value;
}

/**
 * 把 profiles.weight_kg 同步为 body_metrics 里最新一条记录的体重。
 * 没有记录时不做任何修改。
 */
function sync_profile_weight(PDO $pdo, int $uid): void
{
    $stmt = $pdo->prepare(
        'SELECT weight_kg FROM body_metrics
         WHERE user_id = ?
         ORDER BY measured_at DESC, id DESC LIMIT 1'
    );
    $stmt->execute([$uid]);
    $value = $stmt->fetchColumn();
    if ($value === false || $value === null) {
        return;
    }
    $pdo->prepare('UPDATE profiles SET weight_kg = ? WHERE user_id = ?')
        ->execute([(float)$value, $uid]);
}
