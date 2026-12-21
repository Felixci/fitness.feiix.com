-- 性能优化补丁：为 workouts 补充复合索引（不改变表结构与业务数据）
-- 说明：MySQL 5.7 不支持 ADD INDEX IF NOT EXISTS，只需执行一次；重复执行会提示 Duplicate key name，可忽略。
-- 服务查询：
--   idx_workouts_user_type_time           -> 按属性类型取最近训练时间、今日 XP、属性页按类型聚合
--   idx_workouts_user_type_muscle_time    -> 力量恢复（同肌群 48h）、今日计划部位完成判定、肌群最近训练时间
-- 可选（默认不加，正常数据量下收益有限）：
--   ALTER TABLE workouts ADD INDEX idx_workouts_user_type_intensity_time (user_id, type, intensity, performed_at);
ALTER TABLE workouts
  ADD INDEX idx_workouts_user_type_time (user_id, type, performed_at),
  ADD INDEX idx_workouts_user_type_muscle_time (user_id, type, muscle_group, performed_at);
