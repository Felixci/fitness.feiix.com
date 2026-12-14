-- 如果你的库已经导入过旧版 schema.sql，执行本文件补充新字段
ALTER TABLE profiles
  ADD COLUMN activity_level ENUM('sedentary','light','moderate','high','extreme') NOT NULL DEFAULT 'sedentary' AFTER workout_end,
  ADD COLUMN strict_mode TINYINT(1) NOT NULL DEFAULT 0 AFTER activity_level;
