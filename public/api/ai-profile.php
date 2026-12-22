<?php
declare(strict_types=1);

/**
 * 个人饮食画像 AI 生成接口（阶段 E1）。
 * POST：要求累计满 7 天 AI 饮食记录（已解锁）；读取最近 7 个有 AI 记录的日期汇总，
 * 调用模型生成 4 餐次画像建议与饮食模式总结；只返回建议，不直接改库（由用户确认后 PUT 保存）。
 */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/diet.php';
require __DIR__ . '/lib/ai.php';

require_method('POST');

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

$progress = ai_diet_progress($pdo, $uid);
if (!$progress['unlocked']) {
    json_out(array_merge(
        ['error' => '累计记录满 ' . $progress['required_days'] . ' 天 AI 饮食数据后可解锁个人画像'],
        $progress
    ), 403);
}

$cfg = ai_config();
if (!$cfg['enabled'] || $cfg['api_key'] === '') {
    json_out(['error' => 'AI 服务尚未配置，请联系管理员在服务器 .env 中填写 AI 配置'], 503);
}

$stmt = $pdo->prepare(
    "SELECT DISTINCT DATE(eaten_at) AS d FROM meals
     WHERE user_id = ? AND source = 'ai'
     ORDER BY d DESC LIMIT " . (int)$progress['required_days']
);
$stmt->execute([$uid]);
$dates = array_column($stmt->fetchAll(), 'd');
if (count($dates) < (int)$progress['required_days']) {
    json_out(array_merge(
        ['error' => '累计记录满 ' . $progress['required_days'] . ' 天 AI 饮食数据后可解锁个人画像'],
        $progress
    ), 403);
}
sort($dates);
$start = $dates[0] . ' 00:00:00';
$end = date('Y-m-d', strtotime(end($dates) . ' +1 day')) . ' 00:00:00';

$stmt = $pdo->prepare(
    "SELECT DATE(eaten_at) AS d, slot, name, portion, kcal, protein_g
     FROM meals
     WHERE user_id = ? AND source = 'ai' AND eaten_at >= ? AND eaten_at < ?
     ORDER BY eaten_at ASC, id ASC"
);
$stmt->execute([$uid, $start, $end]);
$daySlots = [];
foreach ($stmt->fetchAll() as $r) {
    $d = (string)$r['d'];
    $slotLabel = $r['slot'] !== null && isset(DIET_SLOTS[$r['slot']]) ? DIET_SLOTS[$r['slot']] : '其他';
    $desc = (string)$r['name'];
    if ($r['portion'] !== null && $r['portion'] !== '') {
        $desc .= '（' . $r['portion'] . '）';
    }
    $desc .= ' ' . (int)$r['kcal'] . 'kcal/蛋白' . (float)$r['protein_g'] . 'g';
    $daySlots[$d][$slotLabel][] = $desc;
}
$lines = [];
foreach ($dates as $d) {
    $parts = [];
    foreach (($daySlots[$d] ?? []) as $slotLabel => $items) {
        $parts[] = $slotLabel . ' ' . implode('、', $items);
    }
    $line = $d . '：' . implode('；', $parts);
    $len = function_exists('mb_strlen') ? mb_strlen($line) : strlen($line);
    if ($len > 900) {
        $line = (function_exists('mb_substr') ? mb_substr($line, 0, 900) : substr($line, 0, 900)) . '…';
    }
    $lines[] = $line;
}

$quota = ai_consume_quota($pdo, $uid);
if (!$quota['allowed']) {
    if ($quota['scope'] === 'user') {
        json_out(['error' => '今日 AI 次数已用完（每人每天 ' . $cfg['daily_limit_user'] . ' 次）'], 429);
    }
    json_out(['error' => '今日 AI 服务次数已用完，请明天再试'], 429);
}

try {
    $result = ai_generate_diet_profile($lines);
} catch (Throwable $e) {
    error_log('[ai-profile] ' . $e->getMessage());
    json_out(['error' => $e->getMessage()], 502);
}

$result['ai_days'] = $progress['ai_days'];
$result['required_days'] = $progress['required_days'];
$result['note'] = 'AI 生成的饮食画像建议仅供参考，可修改后再保存；不构成医疗建议。';
json_out($result);
