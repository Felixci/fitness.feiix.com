-- 阶段 1b：训练记录字段 + 自定义动作表
-- 在 fitness_feiix_com 库中执行

ALTER TABLE workouts
  ADD COLUMN muscle_group VARCHAR(16) NULL AFTER exercise,
  ADD COLUMN sets SMALLINT UNSIGNED NULL AFTER muscle_group,
  ADD COLUMN reps SMALLINT UNSIGNED NULL AFTER sets,
  ADD COLUMN weight_kg DECIMAL(6,1) NULL AFTER reps,
  ADD COLUMN intensity ENUM('low','medium','high') NULL AFTER weight_kg,
  ADD COLUMN xp_awarded INT UNSIGNED NOT NULL DEFAULT 0 AFTER kcal;

CREATE TABLE IF NOT EXISTS exercises (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id       INT UNSIGNED NOT NULL,
  name          VARCHAR(64) NOT NULL,
  type          ENUM('strength','cardio','focus') NOT NULL,
  muscle_group  VARCHAR(16) NULL,
  is_bodyweight TINYINT(1) NOT NULL DEFAULT 0,
  is_compound   TINYINT(1) NOT NULL DEFAULT 0,
  met           DECIMAL(4,1) NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_exercises_user (user_id),
  CONSTRAINT fk_exercises_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
