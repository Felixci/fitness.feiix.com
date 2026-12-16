<?php
declare(strict_types=1);

require __DIR__ . '/../lib/bootstrap.php';

require_method('POST');

$in = json_input();
$username = trim((string)($in['username'] ?? ''));
$password = (string)($in['password'] ?? '');

if (!preg_match('/^[A-Za-z0-9_]{3,20}$/', $username)) {
    json_out(['error' => '用户名需为 3-20 位字母、数字或下划线'], 422);
}
if (strlen($password) < 6) {
    json_out(['error' => '密码至少 6 位'], 422);
}

$pdo = db();

$stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
$stmt->execute([$username]);
if ($stmt->fetch()) {
    json_out(['error' => '用户名已存在'], 409);
}

$pdo->beginTransaction();
try {
    $stmt = $pdo->prepare('INSERT INTO users (username, password_hash) VALUES (?, ?)');
    $stmt->execute([$username, password_hash($password, PASSWORD_DEFAULT)]);
    $uid = (int)$pdo->lastInsertId();

    $pdo->prepare('INSERT INTO profiles (user_id) VALUES (?)')->execute([$uid]);
    $insAttr = $pdo->prepare('INSERT INTO attributes (user_id, type, level, xp) VALUES (?, ?, 1, 0)');
    foreach (['strength', 'cardio', 'focus'] as $type) {
        $insAttr->execute([$uid, $type]);
    }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    throw $e;
}

start_session();
session_regenerate_id(true);
$_SESSION['uid'] = $uid;

json_out(['user' => ['id' => $uid, 'username' => $username, 'avatar' => null]]);
