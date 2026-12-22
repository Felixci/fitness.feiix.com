-- fitness.feiix.com 数据库结构（MySQL 5.7+）
-- 在 fitness_feiix_com 库中执行

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
  username      VARCHAR(32)  NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  avatar        VARCHAR(255) NULL,
  created_at    DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_users_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS profiles (
  user_id       INT UNSIGNED NOT NULL,
  gender        ENUM('male','female','other') NOT NULL DEFAULT 'other',
  height_cm     DECIMAL(5,1) NULL,
  weight_kg     DECIMAL(5,1) NULL,
  birth_year    SMALLINT UNSIGNED NULL,
  workout_start TIME     NOT NULL DEFAULT '09:00:00',
  workout_end   TIME     NOT NULL DEFAULT '09:50:00',
  workout_days  VARCHAR(20) NOT NULL DEFAULT '1,2,3,4,5',
  activity_level ENUM('sedentary','light','moderate') NOT NULL DEFAULT 'sedentary',
  strict_mode   TINYINT(1) NOT NULL DEFAULT 0,
  updated_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id),
  CONSTRAINT fk_profiles_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS attributes (
  user_id    INT UNSIGNED NOT NULL,
  type       ENUM('strength','cardio','focus') NOT NULL,
  level      TINYINT UNSIGNED NOT NULL DEFAULT 1,
  xp         INT UNSIGNED NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, type),
  CONSTRAINT fk_attributes_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS workouts (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id      INT UNSIGNED NOT NULL,
  type         ENUM('strength','cardio','focus') NOT NULL,
  exercise     VARCHAR(64) NOT NULL,
  muscle_group VARCHAR(16) NULL,
  sets         SMALLINT UNSIGNED NULL,
  reps         SMALLINT UNSIGNED NULL,
  weight_kg    DECIMAL(6,1) NULL,
  intensity    ENUM('low','medium','high') NULL,
  minutes      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  kcal         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  xp_awarded   INT UNSIGNED NOT NULL DEFAULT 0,
  in_window    TINYINT(1) NOT NULL DEFAULT 0,
  performed_at DATETIME NOT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_workouts_user_time (user_id, performed_at),
  KEY idx_workouts_user_type_time (user_id, type, performed_at),
  KEY idx_workouts_user_type_muscle_time (user_id, type, muscle_group, performed_at),
  CONSTRAINT fk_workouts_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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

CREATE TABLE IF NOT EXISTS meals (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  name       VARCHAR(64) NOT NULL,
  slot       ENUM('breakfast','lunch','dinner','snack') NULL,
  kcal       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  protein_g  DECIMAL(5,1) NOT NULL DEFAULT 0,
  portion    VARCHAR(64) NULL,
  source     VARCHAR(16) NOT NULL DEFAULT 'manual',
  eaten_at   DATETIME NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_meals_user_time (user_id, eaten_at),
  CONSTRAINT fk_meals_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS diet_profile_meals (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id    INT UNSIGNED NOT NULL,
  slot       ENUM('breakfast','lunch','dinner','snack') NOT NULL,
  name       VARCHAR(64) NOT NULL DEFAULT '',
  kcal       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  protein_g  DECIMAL(5,1) NOT NULL DEFAULT 0,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uk_diet_profile_user_slot (user_id, slot),
  CONSTRAINT fk_diet_profile_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS body_metrics (
  id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id      INT UNSIGNED NOT NULL,
  weight_kg    DECIMAL(5,1) NOT NULL,
  body_fat_pct DECIMAL(4,1) NULL,
  measured_at  DATE NOT NULL,
  created_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_metrics_user_date (user_id, measured_at),
  CONSTRAINT fk_metrics_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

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

CREATE TABLE IF NOT EXISTS daily_summary (
  user_id      INT UNSIGNED NOT NULL,
  date         DATE NOT NULL,
  intake_kcal  SMALLINT NOT NULL DEFAULT 0,
  burn_kcal    SMALLINT NOT NULL DEFAULT 0,
  balance_kcal SMALLINT NOT NULL DEFAULT 0,
  checked_in   TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, date),
  CONSTRAINT fk_daily_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

CREATE TABLE IF NOT EXISTS ai_usage (
  user_id    INT UNSIGNED NOT NULL,
  usage_date DATE NOT NULL,
  count      SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  PRIMARY KEY (user_id, usage_date),
  CONSTRAINT fk_ai_usage_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
