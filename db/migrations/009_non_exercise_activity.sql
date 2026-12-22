-- 阶段 F：日常活动水平改为「日常非运动活动（不含锻炼）」三档
-- 旧用户统一回退到默认「久坐办公」(1.4)，部署后可在个人资料页重新选择
UPDATE profiles SET activity_level = 'sedentary';
ALTER TABLE profiles
  MODIFY COLUMN activity_level ENUM('sedentary','light','moderate') NOT NULL DEFAULT 'sedentary';
