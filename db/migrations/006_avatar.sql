-- 用户自定义头像（相对 public 的路径，例如 /uploads/avatars/u1_xxx.png）
ALTER TABLE users
  ADD COLUMN avatar VARCHAR(255) NULL AFTER password_hash;
