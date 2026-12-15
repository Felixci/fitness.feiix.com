-- 阶段 6：训练计划与周红线结算
CREATE TABLE IF NOT EXISTS workout_plans (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  plan_date  DATE NOT NULL,
  plan_value ENUM('chest','shoulder','back','legs','rest') NOT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_plan_user_date (user_id, plan_date),
  CONSTRAINT fk_plan_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS weekly_penalties (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id        INT UNSIGNED NOT NULL,
  week_start     DATE NOT NULL,
  completed_days TINYINT UNSIGNED NOT NULL DEFAULT 0,
  missed_days    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  penalty_pct    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  applied_at     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_weekly_user_week (user_id, week_start),
  CONSTRAINT fk_weekly_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
