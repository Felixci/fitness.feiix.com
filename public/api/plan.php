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

    $weekStart = week_start_date($nowTs);
    $weekEnd = date('Y-m-d', strtotime($weekStart . ' +6 day'));
    $weekPlans = plan_fetch_map($pdo, $uid, $weekStart, $weekEnd);
    $usedPlans = [];
    foreach ($weekPlans as $date => $value) {
        $usedPlans[$value] = $date;
    }

    return [
        'today' => ['date' => $today, 'plan' => $todayPlan, 'completed' => $todayCompleted],
        'tomorrow' => ['date' => $tomorrow, 'plan' => plan_fetch_for_date($pdo, $uid, $tomorrow)],
        'options' => PLAN_VALUES,
        'week' => plan_week_progress($pdo, $uid, $nowTs, $weekPlans),
        'used_plans' => (object)$usedPlans,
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
        $toSet = [];
        foreach ($plans as $item) {
            if (!is_array($item)) {
                continue;
            }
            $date = trim((string)($item['date'] ?? ''));
            $dt = DateTime::createFromFormat('Y-m-d', $date);
            if ($dt === false || $dt->format('Y-m-d') !== $date) {
                $pdo->rollBack();
                json_out(['error' => '日期格式应为 YYYY-MM-DD'], 422);
            }
            $value = $item['plan'] ?? null;
            if ($value === '' || $value === null) {
                $delete->execute([$uid, $date]);
                continue;
            }
            if (!isset(PLAN_VALUES[$value])) {
                $pdo->rollBack();
                json_out(['error' => '计划部位不合法'], 422);
            }
            $toSet[] = [$date, (string)$value];
        }

        // 每周每个选项只能选一次（同一自然周 周一~周日）
        $seenInRequest = [];
        $checkStmt = $pdo->prepare(
            'SELECT plan_date FROM workout_plans
             WHERE user_id = ? AND plan_value = ? AND plan_date BETWEEN ? AND ? AND plan_date <> ?'
        );
        foreach ($toSet as [$date, $value]) {
            $weekStart = week_start_date(strtotime($date));
            $weekEnd = date('Y-m-d', strtotime($weekStart . ' +6 day'));
            if (isset($seenInRequest[$weekStart . '|' . $value])) {
                $pdo->rollBack();
                json_out(['error' => '同一周内每个选项只能选一次'], 422);
            }
            $seenInRequest[$weekStart . '|' . $value] = true;
            $checkStmt->execute([$uid, $value, $weekStart, $weekEnd, $date]);
            $otherDate = $checkStmt->fetchColumn();
            if ($otherDate) {
                $pdo->rollBack();
                json_out(['error' => '该选项本周已安排在 ' . $otherDate . '，每周每个选项只能选一次'], 422);
            }
        }

        foreach ($toSet as [$date, $value]) {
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
