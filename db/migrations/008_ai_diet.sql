-- 阶段 E1：AI 饮食记录与个人画像解锁
-- 说明：MySQL 5.7 不支持 ADD COLUMN IF NOT EXISTS，只需执行一次；重复执行会提示 Duplicate column，可忽略。
ALTER TABLE meals
  ADD COLUMN portion VARCHAR(64) NULL AFTER protein_g,
  ADD COLUMN source VARCHAR(16) NOT NULL DEFAULT 'manual' AFTER portion;

-- AI 每日调用额度（每用户每日计数）
CREATE TABLE IF NOT EXISTS ai_usage (
  user_id    INT UNSIGNED NOT NULL,
  usage_date DATE NOT NULL,
  count      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, usage_date),
  CONSTRAINT fk_ai_usage_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
