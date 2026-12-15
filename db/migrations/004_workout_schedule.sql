-- 阶段 5：训练日设置（1=周一 … 7=周日）+ 默认时段改为 09:00–09:50
ALTER TABLE profiles
  MODIFY COLUMN workout_start TIME NOT NULL DEFAULT '09:00:00',
  MODIFY COLUMN workout_end TIME NOT NULL DEFAULT '09:50:00',
  ADD COLUMN workout_days VARCHAR(20) NOT NULL DEFAULT '1,2,3,4,5' AFTER workout_end;
