<?php
declare(strict_types=1);

/**
 * AI 饮食识别接口（E1 文字描述）。
 * POST action=estimate : 调用 DeepSeek 估算食物条目（消耗每日额度，不写库）
 * POST action=save     : 用户确认后的条目批量写入今日饮食（source='ai'，用于画像解锁统计）
 */

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/diet.php';
require __DIR__ . '/lib/ai.php';

require_method('POST');

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();

$in = json_input();
$action = (string)($in['action'] ?? 'estimate');

if ($action === 'estimate') {
    $cfg = ai_config();
    if (!$cfg['enabled'] || $cfg['api_key'] === '') {
        json_out(['error' => 'AI 服务尚未配置，请联系管理员在服务器 .env 中填写 AI 配置'], 503);
    }

    $text = trim((string)($in['text'] ?? ''));
    if ($text !== '' && ai_text_length($text) > 200) {
        json_out(['error' => '文字描述最多 200 个字'], 422);
    }
    $hint = isset($in['hint']) ? trim((string)$in['hint']) : '';
    if ($hint !== '' && ai_text_length($hint) > 80) {
        json_out(['error' => '补充说明最多 80 个字'], 422);
    }

    // 食物照片（E2）：只接受 base64 data URL，解码后校验大小/真实图片类型；不落盘、不保存
    $imageDataUrl = null;
    $imageRaw = isset($in['image']) ? trim((string)$in['image']) : '';
    if ($imageRaw !== '') {
        if (!preg_match('#^data:image/(jpeg|png|webp|gif);base64,([A-Za-z0-9+/=\s]+)$#', $imageRaw, $m)) {
            json_out(['error' => '图片格式不支持，请使用 JPG / PNG / WebP / GIF'], 422);
        }
        $base64 = preg_replace('/\s+/', '', $m[2]);
        $binary = base64_decode($base64, true);
        if ($binary === false || $binary === '') {
            json_out(['error' => '图片数据无效，请重新选择'], 422);
        }
        if (strlen($binary) > 1536 * 1024) {
            json_out(['error' => '图片过大，请重新选择（压缩后需小于 1.5MB）'], 422);
        }
        $info = @getimagesizefromstring($binary);
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];
        if (!$info || !in_array($info['mime'] ?? '', $allowedMimes, true)) {
            json_out(['error' => '图片内容无效，请使用 JPG / PNG / WebP / GIF'], 422);
        }
        $w = (int)($info[0] ?? 0);
        $h = (int)($info[1] ?? 0);
        if ($w < 16 || $h < 16 || $w > 4096 || $h > 4096) {
            json_out(['error' => '图片尺寸不合适，请重新选择'], 422);
        }
        $imageDataUrl = 'data:image/' . $m[1] . ';base64,' . $base64;
    }

    if ($text === '' && $imageDataUrl === null) {
        json_out(['error' => '请用文字描述或上传食物照片'], 422);
    }

    $quota = ai_consume_quota($pdo, $uid);
    if (!$quota['allowed']) {
        if ($quota['scope'] === 'user') {
            json_out(['error' => '今日 AI 识别次数已用完（每人每天 ' . $cfg['daily_limit_user'] . ' 次）'], 429);
        }
        json_out(['error' => '今日 AI 服务次数已用完，请明天再试'], 429);
    }

    try {
        $items = ai_estimate_meal_items($text, $hint === '' ? null : $hint, $imageDataUrl);
    } catch (Throwable $e) {
        error_log('[ai-meal] ' . $e->getMessage());
        json_out(['error' => $e->getMessage()], 502);
    }
    if (!$items) {
        json_out(['error' => $imageDataUrl !== null ? '照片中没有识别到食物，请换一张更清晰的照片或补充文字说明' : '没有识别到食物，请换一种描述再试'], 422);
    }

    $totalKcal = 0;
    $totalProtein = 0.0;
    foreach ($items as $item) {
        $totalKcal += $item['kcal'];
        $totalProtein += $item['protein_g'];
    }

    json_out([
        'items' => $items,
        'total_kcal' => $totalKcal,
        'total_protein_g' => round($totalProtein, 1),
        'note' => 'AI 估算结果仅供参考，份量与烹饪用油会造成偏差，请确认或修改后再保存。',
    ]);
}

if ($action === 'save') {
    $slot = (string)($in['slot'] ?? '');
    if (!isset(DIET_SLOTS[$slot])) {
        json_out(['error' => '请选择餐次'], 422);
    }
    $items = ai_sanitize_items($in['items'] ?? null);
    if (!$items) {
        json_out(['error' => '请至少保留一条有效的食物记录'], 422);
    }

    $now = date('Y-m-d H:i:s');
    $saved = [];
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO meals (user_id, name, slot, kcal, protein_g, portion, source, eaten_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        foreach ($items as $item) {
            $portion = $item['portion'] === '' ? null : $item['portion'];
            $stmt->execute([$uid, $item['name'], $slot, $item['kcal'], $item['protein_g'], $portion, 'ai', $now]);
            $saved[] = [
                'id' => (int)$pdo->lastInsertId(),
                'name' => $item['name'],
                'portion' => $portion,
                'slot' => $slot,
                'kcal' => $item['kcal'],
                'protein_g' => $item['protein_g'],
                'eaten_at' => $now,
                'source' => 'ai',
            ];
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    json_out([
        'saved' => count($saved),
        'items' => $saved,
        'date' => date('Y-m-d'),
    ]);
}

json_out(['error' => '不支持的操作'], 422);
