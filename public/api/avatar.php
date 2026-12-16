<?php
declare(strict_types=1);

require __DIR__ . '/lib/bootstrap.php';

$user = require_login();
$uid = (int)$user['id'];
$pdo = db();
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$publicDir = dirname(__DIR__);
$uploadDir = $publicDir . '/uploads/avatars';
$maxBytes = 2 * 1024 * 1024;

function avatar_remove_file(string $publicDir, ?string $path): void
{
    if (!$path || !str_starts_with($path, '/uploads/avatars/')) {
        return;
    }
    $file = $publicDir . $path;
    if (is_file($file)) {
        @unlink($file);
    }
}

if ($method === 'GET') {
    json_out(['avatar' => $user['avatar'] ?: null]);
}

if ($method === 'POST') {
    if (!isset($_FILES['avatar']) || !is_array($_FILES['avatar'])) {
        json_out(['error' => '请选择头像图片'], 422);
    }
    $file = $_FILES['avatar'];
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        if (($file['error'] ?? 0) === UPLOAD_ERR_INI_SIZE || ($file['error'] ?? 0) === UPLOAD_ERR_FORM_SIZE) {
            json_out(['error' => '图片太大，最大 2MB'], 422);
        }
        json_out(['error' => '上传失败，请重试'], 422);
    }
    if (($file['size'] ?? 0) <= 0 || ($file['size'] ?? 0) > $maxBytes) {
        json_out(['error' => '图片太大，最大 2MB'], 422);
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        json_out(['error' => '上传失败，请重试'], 422);
    }
    $info = @getimagesize($file['tmp_name']);
    $mime = $info['mime'] ?? '';
    $extMap = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];
    if (!isset($extMap[$mime])) {
        json_out(['error' => '仅支持 JPG / PNG / WebP / GIF 图片'], 422);
    }
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        json_out(['error' => '服务器无法保存头像'], 500);
    }
    $filename = 'u' . $uid . '_' . bin2hex(random_bytes(8)) . '.' . $extMap[$mime];
    $target = $uploadDir . '/' . $filename;
    if (!move_uploaded_file($file['tmp_name'], $target)) {
        json_out(['error' => '上传失败，请重试'], 500);
    }
    @chmod($target, 0644);
    $newPath = '/uploads/avatars/' . $filename;
    $oldPath = $user['avatar'] ?: null;
    $pdo->prepare('UPDATE users SET avatar = ? WHERE id = ?')->execute([$newPath, $uid]);
    avatar_remove_file($publicDir, $oldPath);
    json_out(['avatar' => $newPath]);
}

if ($method === 'DELETE') {
    $oldPath = $user['avatar'] ?: null;
    $pdo->prepare('UPDATE users SET avatar = NULL WHERE id = ?')->execute([$uid]);
    avatar_remove_file($publicDir, $oldPath);
    json_out(['avatar' => null]);
}

json_out(['error' => 'Method Not Allowed'], 405);
