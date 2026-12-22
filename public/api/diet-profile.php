<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/diet.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'GET') {
    json_out(array_merge(
        ['profile' => diet_profile_fetch($pdo, $uid)],
        ai_diet_progress($pdo, $uid)
    ));
}

if ($method === 'PUT') {
    // 个人画像解锁门槛：累计至少 7 天 AI 饮食记录（服务端校验）
    $progress = ai_diet_progress($pdo, $uid);
    if (!$progress['unlocked']) {
        json_out(array_merge(
            ['error' => '累计记录满 ' . $progress['required_days'] . ' 天 AI 饮食数据后可解锁个人画像'],
            $progress
        ), 403);
    }

    $in = json_input();
    $slots = $in['slots'] ?? null;
    if (!is_array($slots)) {
        json_out(['error' => '缺少饮食画像数据'], 422);
    }

    $upsert = $pdo->prepare(
        'INSERT INTO diet_profile_meals (user_id, slot, name, kcal, protein_g)
         VALUES (?, ?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE name = VALUES(name), kcal = VALUES(kcal), protein_g = VALUES(protein_g)'
    );
    $delete = $pdo->prepare('DELETE FROM diet_profile_meals WHERE user_id = ? AND slot = ?');

    $pdo->beginTransaction();
    try {
        foreach ($slots as $item) {
            if (!is_array($item)) {
                continue;
            }
            $slot = (string)($item['slot'] ?? '');
            if (!isset(DIET_SLOTS[$slot])) {
                json_out(['error' => '餐次不合法'], 422);
            }
            $name = trim((string)($item['name'] ?? ''));
            $len = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);
            if ($len > 64) {
                json_out(['error' => '餐次名称过长'], 422);
            }
            $kcal = (int)($item['kcal'] ?? 0);
            if ($kcal < 0 || $kcal > 5000) {
                json_out(['error' => '热量需在 0–5000 kcal 之间'], 422);
            }
            $protein = (float)($item['protein_g'] ?? 0);
            if ($protein < 0 || $protein > 300) {
                json_out(['error' => '蛋白质需在 0–300 g 之间'], 422);
            }

            if ($name === '' && $kcal === 0 && $protein <= 0) {
                $delete->execute([$uid, $slot]);
            } else {
                $upsert->execute([$uid, $slot, $name, $kcal, $protein]);
            }
        }
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    json_out(array_merge(
        ['profile' => diet_profile_fetch($pdo, $uid)],
        ai_diet_progress($pdo, $uid)
    ));
}

json_out(['error' => 'Method Not Allowed'], 405);
