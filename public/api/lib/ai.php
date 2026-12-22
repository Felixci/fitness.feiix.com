<?php
declare(strict_types=1);

/**
 * AI 饮食识别（DeepSeek / OpenAI 兼容 Chat Completions 接口）。
 * API Key 只从服务器 .env 读取，不返回给前端；错误日志不记录 Key 和原始请求。
 */

function ai_config(): array
{
    $textModel = trim((string)env('AI_MODEL', 'deepseek-flash'));
    return [
        'enabled' => env('AI_ENABLED', '0') === '1',
        'base_url' => rtrim((string)env('AI_BASE_URL', 'https://api.deepseek.com'), '/'),
        'api_key' => trim((string)env('AI_API_KEY', '')),
        'model' => $textModel,
        'model_vision' => trim((string)env('AI_MODEL_VISION', $textModel)),
        'timeout' => max(5, (int)env('AI_TIMEOUT', '25')),
        'daily_limit_user' => max(1, (int)env('AI_DAILY_LIMIT_USER', '30')),
        'daily_limit_global' => max(1, (int)env('AI_DAILY_LIMIT_GLOBAL', '200')),
    ];
}

function ai_text_length(string $s): int
{
    return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s);
}

function ai_clean_text(string $s, int $maxLen): string
{
    $s = trim($s);
    $collapsed = preg_replace('/\s+/u', ' ', $s);
    if ($collapsed !== null) {
        $s = trim($collapsed);
    }
    if (ai_text_length($s) <= $maxLen) {
        return $s;
    }
    return function_exists('mb_substr') ? mb_substr($s, 0, $maxLen) : substr($s, 0, $maxLen);
}

/**
 * 解析模型返回的 JSON 文本（兼容 ```json 围栏或夹杂说明的情况）。
 */
function ai_decode_json_content(string $content): array
{
    $text = trim($content);
    if (preg_match('/^```[a-zA-Z]*\s*(.*?)\s*```$/s', $text, $m)) {
        $text = trim($m[1]);
    }
    $parsed = json_decode($text, true);
    if (is_array($parsed)) {
        return $parsed;
    }
    $start = strpos($content, '{');
    $end = strrpos($content, '}');
    if ($start !== false && $end !== false && $end > $start) {
        $parsed = json_decode(substr($content, $start, $end - $start + 1), true);
        if (is_array($parsed)) {
            return $parsed;
        }
    }
    throw new RuntimeException('AI 返回格式无法解析');
}

/**
 * 调用 Chat Completions 接口并返回解析后的 JSON 数组。
 * $messages 为 OpenAI 兼容消息数组（content 可为字符串或内容块数组）。
 */
function ai_chat_json(array $messages, int $maxTokens = 800, ?string $model = null): array
{
    $cfg = ai_config();
    if (!$cfg['enabled'] || $cfg['api_key'] === '') {
        throw new RuntimeException('AI 服务尚未配置');
    }
    if (!function_exists('curl_init')) {
        throw new RuntimeException('服务器未启用 cURL 扩展');
    }

    $payload = [
        'model' => $model !== null && $model !== '' ? $model : $cfg['model'],
        'messages' => $messages,
        'temperature' => 0.2,
        'max_tokens' => $maxTokens,
        'response_format' => ['type' => 'json_object'],
    ];

    $ch = curl_init($cfg['base_url'] . '/chat/completions');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $cfg['api_key'],
        ],
        CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT => $cfg['timeout'],
    ]);
    $raw = curl_exec($ch);
    $errno = curl_errno($ch);
    $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlError = curl_error($ch);
    curl_close($ch);

    if ($errno !== 0 || $raw === false) {
        error_log('[ai] curl error ' . $errno . ': ' . $curlError);
        throw new RuntimeException($errno === CURLE_OPERATION_TIMEDOUT ? 'AI 请求超时，请稍后重试' : 'AI 服务网络异常，请稍后重试');
    }

    $data = json_decode((string)$raw, true);
    if ($httpCode < 200 || $httpCode >= 300) {
        $msg = is_array($data) && isset($data['error']['message'])
            ? (string)$data['error']['message']
            : ('HTTP ' . $httpCode);
        error_log('[ai] http ' . $httpCode . ': ' . substr($msg, 0, 200));
        throw new RuntimeException('AI 服务暂时不可用，请稍后重试');
    }

    $content = $data['choices'][0]['message']['content'] ?? null;
    if (!is_string($content) || trim($content) === '') {
        throw new RuntimeException('AI 返回内容为空');
    }
    return ai_decode_json_content($content);
}

/**
 * 清洗并规范化模型返回的食物条目，避免异常值入库/展示。
 */
function ai_sanitize_items($raw): array
{
    if (!is_array($raw)) {
        return [];
    }
    $out = [];
    foreach ($raw as $item) {
        if (!is_array($item)) {
            continue;
        }
        $name = ai_clean_text((string)($item['name'] ?? ''), 40);
        if ($name === '') {
            continue;
        }
        if (!isset($item['kcal']) || !is_numeric($item['kcal'])) {
            continue;
        }
        $kcal = (int)round((float)$item['kcal']);
        $kcal = max(0, min(3000, $kcal));
        $protein = isset($item['protein_g']) && is_numeric($item['protein_g'])
            ? round((float)$item['protein_g'], 1)
            : 0.0;
        $protein = max(0.0, min(200.0, $protein));
        $portion = ai_clean_text((string)($item['portion'] ?? ''), 40);
        $confidence = (string)($item['confidence'] ?? 'medium');
        if (!in_array($confidence, ['high', 'medium', 'low'], true)) {
            $confidence = 'medium';
        }
        $out[] = [
            'name' => $name,
            'portion' => $portion,
            'kcal' => $kcal,
            'protein_g' => $protein,
            'confidence' => $confidence,
        ];
        if (count($out) >= 15) {
            break;
        }
    }
    return $out;
}

/**
 * 把一餐文字描述和/或食物照片交给模型拆分为食物条目并估算热量/蛋白质。
 * $imageDataUrl 为 data:image/...;base64,...（E2 拍照识别）；不落盘、不保存。
 * 返回已清洗的 items 数组；失败抛出 RuntimeException（消息可直接展示给用户）。
 */
function ai_estimate_meal_items(string $text, ?string $hint = null, ?string $imageDataUrl = null): array
{
    $system = <<<'PROMPT'
你是一名专业的饮食营养估算助手，熟悉中国常见食物与家常做法。任务：根据用户提供的饮食文字描述和/或食物照片，识别食物条目并估算每条的份量、热量（kcal）和蛋白质（g）。

必须遵守：
1. 只输出一个 JSON 对象，不要 markdown 代码块、不要解释文字。JSON 格式如下：
{"items":[{"name":"食物名称","portion":"常见单位（约X克）","kcal":整数,"protein_g":数字（最多一位小数）,"confidence":"high|medium|low"}]}
2. 中餐混合菜（炒菜、盖饭、面条、汤等）要按家常做法考虑常见用油、糖和酱料。
3. 如果提供了照片：以照片中可见食物为主识别，参考餐具/容器大小估算份量；用户文字作为份量或做法补充；看不清、遮挡或可能不止一份时 confidence 标为 medium 或 low。
4. 如果只有文字描述：按描述拆分食物；没说明份量时按常见一人份估算，confidence 标为 medium 或 low；份量明确时可标 high。
5. 每条 kcal 在 0–3000 之间、protein_g 在 0–200 之间；参考常见食物成分量级（例如熟米饭约 116 kcal/100g、鸡蛋约 144 kcal/100g），不要给出明显离谱的数值；不确定时给保守估计。
6. 不要把描述/照片里没有的食物加进去；最多 15 条；调料/饮料如影响热量也应拆出或计入对应菜品。
7. 食物名称使用简体中文；只做营养估算，不做医疗诊断。
PROMPT;

    if ($imageDataUrl !== null && $imageDataUrl !== '') {
        $userText = '请识别这张饮食照片中的食物，并估算每条的份量、热量和蛋白质。';
        if (trim($text) !== '') {
            $userText .= "\n用户文字描述/补充：" . trim($text);
        }
        if ($hint !== null && trim($hint) !== '') {
            $userText .= "\n补充说明：" . trim($hint);
        }
        $userContent = [
            ['type' => 'text', 'text' => $userText],
            ['type' => 'image_url', 'image_url' => ['url' => $imageDataUrl, 'detail' => 'auto']],
        ];
        $maxTokens = 1000;
        $model = ai_config()['model_vision'];
    } else {
        $userContent = '用户饮食描述：' . trim($text);
        if ($hint !== null && trim($hint) !== '') {
            $userContent .= "\n补充说明：" . trim($hint);
        }
        $maxTokens = 800;
        $model = null;
    }

    $data = ai_chat_json([
        ['role' => 'system', 'content' => $system],
        ['role' => 'user', 'content' => $userContent],
    ], $maxTokens, $model);

    return ai_sanitize_items($data['items'] ?? null);
}

/**
 * 检查并消耗一次 AI 额度（每用户每日 + 全局每日）。
 * 返回 ['allowed' => bool, 'scope' => 'user'|'global'|null]。
 */
function ai_consume_quota(PDO $pdo, int $uid): array
{
    $cfg = ai_config();
    $today = date('Y-m-d');
    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare('SELECT count FROM ai_usage WHERE user_id = ? AND usage_date = ? FOR UPDATE');
        $stmt->execute([$uid, $today]);
        $userCount = $stmt->fetchColumn();
        $userCount = $userCount === false ? 0 : (int)$userCount;
        if ($userCount >= $cfg['daily_limit_user']) {
            $pdo->rollBack();
            return ['allowed' => false, 'scope' => 'user'];
        }

        $stmt = $pdo->prepare('SELECT COALESCE(SUM(count), 0) FROM ai_usage WHERE usage_date = ?');
        $stmt->execute([$today]);
        if ((int)$stmt->fetchColumn() >= $cfg['daily_limit_global']) {
            $pdo->rollBack();
            return ['allowed' => false, 'scope' => 'global'];
        }

        $stmt = $pdo->prepare(
            'INSERT INTO ai_usage (user_id, usage_date, count) VALUES (?, ?, 1)
             ON DUPLICATE KEY UPDATE count = count + 1'
        );
        $stmt->execute([$uid, $today]);
        $pdo->commit();
        return ['allowed' => true, 'scope' => null];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * 清洗模型生成的画像建议（固定返回 4 个餐次槽）。
 */
function ai_sanitize_profile(array $data): array
{
    $summary = ai_clean_text((string)($data['summary'] ?? ''), 300);
    if ($summary === '') {
        $summary = '已根据最近 7 天记录生成画像建议，可结合实际情况调整。';
    }

    $rawSlots = is_array($data['slots'] ?? null) ? $data['slots'] : [];
    $bySlot = [];
    foreach ($rawSlots as $s) {
        if (!is_array($s)) {
            continue;
        }
        $slot = (string)($s['slot'] ?? '');
        if (!isset(DIET_SLOTS[$slot]) || isset($bySlot[$slot])) {
            continue;
        }
        $name = ai_clean_text((string)($s['name'] ?? ''), 64);
        $kcal = isset($s['kcal']) && is_numeric($s['kcal'])
            ? max(0, min(2000, (int)round((float)$s['kcal'])))
            : 0;
        $protein = isset($s['protein_g']) && is_numeric($s['protein_g'])
            ? max(0.0, min(150.0, round((float)$s['protein_g'], 1)))
            : 0.0;
        $bySlot[$slot] = [
            'slot' => $slot,
            'label' => DIET_SLOTS[$slot],
            'name' => $name,
            'kcal' => $kcal,
            'protein_g' => $protein,
        ];
    }

    $slots = [];
    foreach (DIET_SLOTS as $slot => $label) {
        $slots[] = $bySlot[$slot] ?? [
            'slot' => $slot,
            'label' => $label,
            'name' => '',
            'kcal' => 0,
            'protein_g' => 0.0,
        ];
    }

    $suggestions = [];
    $rawTips = is_array($data['suggestions'] ?? null) ? $data['suggestions'] : [];
    foreach ($rawTips as $tip) {
        if (!is_string($tip) && !is_numeric($tip)) {
            continue;
        }
        $t = ai_clean_text((string)$tip, 160);
        if ($t !== '') {
            $suggestions[] = $t;
        }
        if (count($suggestions) >= 5) {
            break;
        }
    }

    return [
        'summary' => $summary,
        'slots' => $slots,
        'suggestions' => $suggestions,
    ];
}

/**
 * 根据最近 7 个有 AI 饮食记录的日期汇总，生成个人饮食画像建议。
 * $dailyLines 为每个日期一段紧凑文本。
 */
function ai_generate_diet_profile(array $dailyLines): array
{
    $system = <<<'PROMPT'
你是一名饮食营养分析助手。用户已累计记录若干天 AI 饮食数据，下面给出最近 7 个有记录的日期的饮食汇总。

任务：总结饮食模式，并给出 4 个餐次的每日基线建议与 2–4 条改善建议。

必须遵守：
1. 只输出一个 JSON 对象，不要 markdown 代码块、不要解释文字。格式：
{"summary":"不超过 120 字的饮食模式总结","slots":[{"slot":"breakfast","name":"餐次代表食物","kcal":整数,"protein_g":数字（最多一位小数）}],"suggestions":["建议1","建议2"]}
2. slots 必须恰好包含 breakfast、lunch、dinner、snack 四个，给出适合该用户的代表性每日基线（结合 7 天习惯，不必照抄某一天）；每个 kcal 在 0–2000 之间、protein_g 在 0–150 之间。
3. suggestions 2–4 条，基于健康饮食证据：蔬菜水果每天约 400 g、膳食纤维约 25 g、盐少于 5 g、游离糖低于总能量 10%、每餐有优质蛋白（有规律训练时可参考约 1.6 g/kg/天）等；结合记录中可能的不足，语气温和具体，不要夸张。
4. 不做医疗诊断，不建议极端节食；只使用简体中文，食物名称简洁。
PROMPT;

    $user = "最近 7 天 AI 饮食记录汇总：\n" . implode("\n", $dailyLines);
    $data = ai_chat_json([
        ['role' => 'system', 'content' => $system],
        ['role' => 'user', 'content' => $user],
    ], 1000);

    return ai_sanitize_profile($data);
}
