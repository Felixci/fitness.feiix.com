<?php
declare(strict_types=1);

require __DIR__ . '/../lib/bootstrap.php';

require_method('POST');

$in = json_input();
$username = trim((string)($in['username'] ?? ''));
$password = (string)($in['password'] ?? '');

if ($username === '' || $password === '') {
    json_out(['error' => '请输入用户名和密码'], 422);
}

$stmt = db()->prepare('SELECT id, username, password_hash FROM users WHERE username = ?');
$stmt->execute([$username]);
$user = $stmt->fetch();

if (!$user || !password_verify($password, $user['password_hash'])) {
    json_out(['error' => '用户名或密码错误'], 401);
}

start_session();
session_regenerate_id(true);
$_SESSION['uid'] = (int)$user['id'];

json_out(['user' => ['id' => (int)$user['id'], 'username' => $user['username']]]);
