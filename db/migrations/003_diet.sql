-- 阶段 2a：轻量饮食画像 + 餐次字段
ALTER TABLE meals
  ADD COLUMN slot ENUM('breakfast','lunch','dinner','snack') NULL AFTER name;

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
