<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';
require __DIR__ . '/lib/plan.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

settle_weekly_penalties($pdo, $uid);

function plan_response(PDO $pdo, int $uid): array
{
    $nowTs = time();
    $today = date('Y-m-d', $nowTs);
    $tomorrow = date('Y-m-d', strtotime('+1 day', $nowTs));
    $todayPlan = plan_fetch_for_date($pdo, $uid, $today);
    $todayCompleted = plan_day_done($pdo, $uid, $today, $todayPlan);
    return [
        'today' => ['date' => $today, 'plan' => $todayPlan, 'completed' => $todayCompleted],
        'tomorrow' => ['date' => $tomorrow, 'plan' => plan_fetch_for_date($pdo, $uid, $tomorrow)],
        'options' => PLAN_VALUES,
        'week' => plan_week_progress($pdo, $uid, $nowTs),
        'muscle_status' => plan_muscle_status($pdo, $uid, $nowTs),
    ];
}

if ($method === 'GET') {
    json_out(plan_response($pdo, $uid));
}

if ($method === 'PUT') {
    $in = json_input();
    $plans = $in['plans'] ?? null;
    if (!is_array($plans)) {
        json_out(['error' => '缺少计划数据'], 422);
    }

    $upsert = $pdo->prepare(
        'INSERT INTO workout_plans (user_id, plan_date, plan_value) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE plan_value = VALUES(plan_value)'
    );
    $delete = $pdo->prepare('DELETE FROM workout_plans WHERE user_id = ? AND plan_date = ?');

    $pdo->beginTransaction();
    try {
        foreach ($plans as $item) {
            if (!is_array($item)) {
                continue;
            }
            $date = trim((string)($item['date'] ?? ''));
            $dt = DateTime::createFromFormat('Y-m-d', $date);
            if ($dt === false || $dt->format('Y-m-d') !== $date) {
                json_out(['error' => '日期格式应为 YYYY-MM-DD'], 422);
            }
            $value = $item['plan'] ?? null;
            if ($value === '' || $value === null) {
                $delete->execute([$uid, $date]);
                continue;
            }
            if (!isset(PLAN_VALUES[$value])) {
                json_out(['error' => '计划部位不合法'], 422);
            }
            $upsert->execute([$uid, $date, $value]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    json_out(plan_response($pdo, $uid));
}

json_out(['error' => 'Method Not Allowed'], 405);
