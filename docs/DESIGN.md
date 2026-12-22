# fitness.feiix.com 整体设计方案

## 1. 产品定位

个人健身记录平台，参考 GTA6 手机健身 App 的仪表盘观感，但**以运动科学机制为基础，其次才叠加游戏化**。

目标：能记录训练与饮食、自动计算体脂与每日消耗、按真实停训规律维护属性等级。

## 2. 功能地图

底部 4 个入口：

| 模块 | 内容 |
|---|---|
| 首页 | 三大属性、今日训练时段、体型、热量平衡 |
| 训练 | 记录训练（项目 + 重量 + 时长）、历史 |
| 饮食 | 记录饮食、热量汇总 |
| 我的 | 个人资料、训练设置、退出 |

### 2.1 首页
- 手机端：只保留简洁内容（昵称与状态、三大属性卡、体型、热量平衡），便于快速查看进度。
- 电脑端：加宽为两栏，右侧增加「进阶数据」（年龄、BMI、体脂率、体脂等级、BMR、今日总消耗、今日概览、近 7 天统计图表）。
- 用户卡：昵称、状态（活跃 / 待训练 / 久未训练）
- 属性卡：力量 / 有氧 / 专注，等级 1–4，环形 XP 进度
- 今日时段：推荐时段进度、打卡状态
- 身体与营养：体型（肌肉 × 体脂）、热量平衡（摄入 − 今日总消耗）
- 今日概览：训练分钟、摄入、运动消耗

### 2.2 训练
- 类型：力量 / 有氧 / 专注
- 输入：项目、重量(kg)、时长
- 自动估算净运动消耗、判定是否在推荐时段
- 提交后结算 XP、可能升级
- 训练历史 `/train` 为月历视图，按属性着色，点击日期查看明细与删除

### 2.3 饮食
- AI 饮食面板（`/diet/ai`）：文字描述 / 拍照识别 → 可编辑条目 → 确认保存到今日饮食（DeepSeek）
- 饮食历史（`/diet`）：月历展示每日摄入，按相对当日总消耗着色，点击看明细与删除
- 个人饮食画像（`/diet/profile`）：累计 7 个不同日期 AI 饮食记录解锁；可由 AI 基于最近 7 天生成 4 餐次基线建议；无记录日沿用画像基线估算
- 今日摄入汇总 + 热量平衡

### 2.4 我的 / 资料
- 性别、出生年、身高、体重、日常非运动活动水平（三档）
- 推荐时段、严格模式开关（隐藏保留）
- 自动显示：年龄、BMI、体脂率、BMR、每日基础消耗、体脂等级

## 3. 核心机制（科学优先）

### 3.1 属性与等级
- 三大属性各 1–4 级，按累计 XP 升级。
- XP 来源：训练时长 × 强度系数。

### 3.2 停训衰减（依据 detraining 研究）
| 属性 | 保护期 | 之后 |
|---|---|---|
| 力量 | 28 天 | 超出后每周 −10% 有效 XP，上限 40% |
| 有氧 | 14 天 | 超出后每周 −10% 有效 XP，上限 40% |
| 专注 | 永不衰减（设计选择） | — |

依据：力量在停训 4 周内基本保住、8–12 周才显著下降；有氧（VO2max）主要在停训 2–4 周下降；专注不衰减为设计选择，无停训衰退证据，但不代表"练专注一定提升专注"。

### 3.3 训练时段（游戏化部分）
- **标准模式**：任意时间训练都计入；推荐时段仅作提醒；时段内训练 +20% XP 标注为游戏化奖励，非生理优势。
- **严格模式（可选，默认关）**：每周至少 3 天在推荐时段内完成训练；未达标该周力量/有氧有效 XP 各 −5%（专注豁免）。界面标注为游戏化惩罚。

依据：没有可靠证据表明固定钟点训练长期效果更好；坚持与周总量更重要。

### 3.4 热量与体脂（公式）
- BMR（Mifflin-St Jeor）：男 `10w+6.25h−5a+5`；女 `10w+6.25h−5a−161`
- 非运动基础消耗 = BMR × 日常非运动活动系数（久坐办公 1.4 / 日常走动较多 1.5 / 体力工作 1.6；参考 FAO/WHO/UNU 2004 PAL 范围）
- 今日总消耗 = 非运动基础消耗 + 今日运动净消耗（有氧/专注 `(MET−1)×3.5×体重÷200×分钟`；力量/自重按动作估算）
- 体脂率（Deurenberg，成人）：`1.20×BMI + 0.23×年龄 − 10.8×性别 − 5.4`
- 热量平衡 = 今日摄入 − 今日总消耗；±200 kcal 内为平衡
- 体型 = 肌肉等级 × 体脂等级

体脂经 BMI 估算，误差约 ±4%；BMR/活动系数个体误差约 ±10%，界面注明仅供参考。

## 4. 数据模型

| 表 | 主要字段 |
|---|---|
| users | id, username, password_hash, created_at |
| profiles | user_id, gender, birth_year, height_cm, weight_kg, activity_level, workout_start/end, strict_mode |
| attributes | user_id, type(strength/cardio/focus), level, xp |
| workouts | user_id, type, exercise, weight_kg, minutes, kcal, in_window, performed_at |
| meals | user_id, name, slot, kcal, protein_g, portion, source(manual/ai), eaten_at |
| body_metrics | user_id, weight_kg, body_fat_pct, measured_at |
| daily_summary | user_id, date, intake_kcal, burn_kcal, balance_kcal, checked_in |
| ai_usage | user_id, usage_date, count（AI 每日额度计数） |

## 5. 接口

已实现：
- POST /api/auth/register.php
- POST /api/auth/login.php
- POST /api/auth/logout.php
- GET  /api/auth/me.php
- GET/PUT /api/profile.php
- GET  /api/dashboard.php
- GET/POST /api/exercises.php
- GET/POST/DELETE /api/workouts.php
- GET/PUT /api/diet-profile.php
- GET/POST/DELETE /api/meals.php
- GET/POST/DELETE /api/body-metrics.php
- GET /api/stats.php
- GET /api/attribute.php

## 6. 前端

- Vue 3 + Vite，构建产物输出到 `public/`
- vue-router history 模式，Nginx 兜底 index.html
- axios 同源请求，session cookie 认证
- 暗色卡片主题，移动优先

## 7. 部署架构

```
浏览器 → Nginx(宝塔) → 静态 public/ + PHP-FPM 8.2 → MySQL 5.7
```

- 站点根：`/www/wwwroot/fitness.feiix.com`
- 运行目录：`public`
- 代码：宝塔 Git 部署拉取 main
- `.env`：仓库根目录，public 之外，不可 Web 访问
- 前端在本地构建后提交 `public/`，服务器不装 Node

## 8. 安全

- 密码 `password_hash`；SQL 全 PDO 预处理
- session cookie：HttpOnly + Secure + SameSite=Lax
- `.git`、`.env`、`*.sql` 等由 Nginx 拒绝
- 数据库独立库、独立账号
- 服务器 PHP 需保持最新补丁

## 9. 路线图

| 阶段 | 内容 | 状态 |
|---|---|---|
| 0 | 骨架、登录注册、个人资料 | ✅ 已完成 |
| 1a | 首页真实数据、桌面端进阶面板 | ✅ 已完成 |
| 1b | 训练记录 + 动作库 + XP 结算 | ✅ 已完成 |
| 2a | 轻量饮食画像 + 热量平衡 | ✅ 已完成 |
| 2b | 体重/体脂记录 + 体型刷新 | ✅ 已完成 |
| 3a | 趋势统计 + SVG 图表 | ✅ 已完成 |
| 3b | 连续打卡 streak + 属性详情页 | ✅ 已完成 |
| 3c | PWA（manifest / SW / 图标） | ✅ 已完成 |
| 4a | 同课恢复窗口 + 力量卡冷却条 | ✅ 已完成 |
| 4b | 统计页精简 + 严格模式开关隐藏 | ✅ 已完成 |
| 4c | 移动端适配（白边/键盘/偏移） | ✅ 已完成 |
| 4d | 全量回归 + 文档收尾 | ✅ 已完成 |
| 5 | GTA 风卡片 + 健身时段条 + 导航/饮食/详情改版 | ✅ 已完成 |
| 6 | 每日重点部位计划 + 周红线 4/5 扣分 | ✅ 已完成 |

> 暂缓：严格模式完整逻辑（资料页开关已隐藏，字段与接口保留）。

## 10. 附录：力量训练规则与默认动作库

### 10.1 等级与 XP
- 等级阈值（累计 XP）：Lv2 **300** / Lv3 **800** / Lv4 **1500**。
- 力量 XP = 总容量 ÷ 100，单次上限 80，每日每属性上限 120。
  - 总容量 = 组数 × 每组次数 × 负荷。
  - 负荷 = 重量(kg)；自重动作按 体重 × 0.6 折算。
- 有氧/专注 XP = 时长(分钟) × 强度系数（低 0.8 / 中 1.0 / 高 1.3）。

### 10.2 力量卡路里估算（无需时长）
- 重量口径：统一按**总重量**记录（杠铃含杆 + 两侧杠铃片之和；哑铃为双手合计）。
- 估算 1RM（Epley）= 重量 × (1 + 次数 ÷ 30)
- 相对强度 = 重量 ÷ 估算 1RM
- 每次消耗按 Scott 等曲线查表：37%→0.42、46%→0.54、56%→0.70、70%→0.98、80%→1.42、90%→1.82 kcal/次（区间线性插值）
- 相对强度 `pct = 重量 ÷ 1RM × 100 = 100 ÷ (1 + 次数/30)` 只由次数决定，因此增加**负荷系数**让重量影响消耗：
  - 负荷系数 = clamp(重量 ÷ (0.6 × 体重), 0.5, 2.0)；未填体重时取 1.0
- 卡路里 = 组数 × 次数 × 每次消耗 × 动作系数（复合 ×1.1，孤立 ×0.9）× 负荷系数
- 自重动作按约 9 kcal/组估算
- v1.3.0 起生效；历史已保存的 kcal 不追溯重算（统计中旧记录保留旧口径）

### 10.3 恢复
- 力量（按肌群）：同一肌群 <24h → XP ×50%；24–48h → ×75%；≥48h → 100%。不同肌群不受影响。
- 同一肌群 3 小时内连续记录视为同一训练课，不触发恢复折扣（前端预览与后端结算一致）。
- 有氧：低/中强度无冷却（可每天）；高强度 <24h → ×50%，24–48h → ×75%，≥48h → 100%。
- 专注：无冷却。
- 卡路里照常记录，只有 XP 打折。

### 10.4 停训衰减
- 力量 28 天保护期、有氧 14 天，之后每周 −10%，上限 40%；专注永不衰减。

### 10.5 默认动作库（用户可自定义扩展）

| 肌群 | 动作 | 类型 | 难度 |
|---|---|---|---|
| 胸 | 蝴蝶机 | 专项 | 简单 |
| 胸 | 卧推 | 复合 | 中 |
| 胸 | 上斜哑铃卧推 | 复合（推荐补充） | 中 |
| 肩 | 反向蝴蝶机 | 专项 | 简单 |
| 肩 | 史密斯机肩推 | 复合 | 中 |
| 肩 | 哑铃侧平举 | 专项（推荐补充） | 简单 |
| 背 | 高位下拉 | 复合 | 简单 |
| 背 | 划船 | 复合 | 简单 |
| 背 | 直臂下压 | 专项（推荐补充） | 简单 |
| 腿 | 腿弯举 | 专项 | 简单 |
| 腿 | 深蹲 | 复合 | 中 |
| 腿 | 罗马尼亚硬拉 | 复合（推荐补充） | 中 |
| 手臂 | 哑铃弯举 | 专项 | 简单 |
| 手臂 | 三头下压 | 专项 | 简单 |
| 手臂 | 锤式弯举 | 专项（推荐补充） | 简单 |
| 核心 | 平板支撑 | 专项 | 简单 |
| 核心 | 卷腹 | 专项 | 简单 |
| 核心 | 侧平板 | 专项（推荐补充） | 简单 |

默认有氧（9）：跑步机、健身车、椭圆机、划船机、户外跑步、骑行、游泳、跳绳、沙袋/拳击。
默认专注（6）：篮球、羽毛球、瑜伽、冥想、钓鱼、射击练习。

自定义动作：填写名称 + 所属肌群，存入个人动作库。

### 10.6 饮食（阶段 2a → E1/E2 已重构）
- 手动记录面板（模板、按 TDEE 生成、一键记录、补齐、手动添加）已在 v2.4.1 移除；记录入口为 AI 饮食面板（文字 E1 / 拍照 E2），结果可编辑确认后保存，source='ai'，不保存原图。
- 饮食历史 `/diet`：月历展示已记录摄入，按每日总消耗（基础 + 当天运动）着色（赤字/平衡/过剩），点击查看当天明细与删除。
- 个人饮食画像 `/diet/profile`：累计 ≥7 个不同自然日有 AI 饮食记录解锁（服务端校验）；解锁后可 AI 生成 4 餐次基线建议并编辑保存。
- 每日摄入：当天有明细 → 明细合计；否则画像已配置 → 画像基线估算；都没有 → 未记录。
- 热量平衡 = 今日摄入 − 今日总消耗；±200 内平衡，低于 −200 赤字，高于 +200 过剩。

### 10.7 身体数据（阶段 2b）
- `body_metrics` 记录体重/体脂（同一天覆盖更新）；最新体重同步到 `profiles.weight_kg`，联动 BMI / BMR / 每日基础消耗 / 体型 / 热量平衡。
- 体脂率优先用最近 30 天内的实测值，否则用 Deurenberg 估算；返回 `body_fat_source`（measured / estimated）。
- 删除最新记录后，体重回退到剩余最新记录；全部删除则保留资料里最后一次值。
- 首页今日概览训练显示「N 次 · X 分钟」（力量不记时长）。

### 10.8 趋势统计（阶段 3a）
- `GET /api/stats.php?days=7|30|90` 返回逐日序列：体重/体脂、摄入（明细/画像估算）、每日基础消耗与运动消耗、每日总消耗、热量平衡、训练次数/分钟/消耗/XP，以及区间汇总；默认 7 天。
- 前端 `/stats` 手写 SVG 图表：体重折线图、每日训练消耗柱状图；7/30/90 天切换。（热量平衡柱状图已按反馈移除，汇总卡保留。）
- 无数据库改动，均为只读查询。

### 10.9 打卡与属性详情（阶段 3b）
- 连续打卡 streak：标准口径「当天有任意训练即打卡」；今天已打卡从今天往前数，否则从昨天往前数，断档归零；首页头部显示「连续打卡 N 天」。
- 属性详情页 `/attr/:type`：科普文案、等级与进度、衰减/保护期信息、累计统计（次数/消耗/XP/负重容量或时长）、推荐动作、最近 10 条记录。首页属性卡可点击进入。
- 严格模式惩罚暂不实现（BACKLOG）。
- 恢复冷却（48h/同课窗口）仅保留在后台 XP 结算，不再用卡片进度条显示；卡片改为「健身时段」条（见 10.11）。

### 10.10 PWA（阶段 3c）
- `public/manifest.json`：standalone、主题/背景 #0d0d10、192/512 图标。
- `public/sw.js`：缓存静态壳（含 index.html、manifest、图标），页面导航网络优先失败回退缓存；静态资源 cache-first；`/api/` 请求不缓存；旧缓存 activate 时清理。
- `public/icons/`：icon-192.png、icon-512.png、apple-touch-icon.png（180）。
- `index.html` 增加 manifest、apple-touch-icon、theme-color、apple-mobile-web-app 元信息；`main.js` 在生产环境注册 Service Worker。
- 建议 Nginx 对 `/sw.js` 返回 `Cache-Control: no-cache`，确保更新及时生效。

### 10.11 GTA 风属性卡与健身时段（阶段 5）
- 首页属性卡：大卡片、环形贴右、无箭头；力量卡内嵌「健身时段」小框：左文字 + 右线框符号（未完成沙漏 SVG / 当天已训练打勾 SVG），下方进度条始终属性粉色、无文字；有氧/专注不显示。
- 训练日与时段：`profiles.workout_days`（1=周一…7=周日，默认 `1,2,3,4,5`）、`workout_start/end` 默认 `09:00–09:50`；力量详情页「健身时段」卡片通过 `/api/schedule.php` 读写。
- 进度条口径（GTA 风格）：条只表示**当前开放时段的剩余时间**。
  - 周一~周五时段开放中（未完成）：`ongoing`，progress = 剩余时间 ÷ 时段长度（开始 100% → 结束 0%）
  - 当天在时段内完成计划：`completed`，满条 + ✓（保持到当天结束）
  - 时段外（开始前/结束后）：`cooldown`，progress 0%
  - 周六/周日：`rest`，progress 0%
- 时段内训练 XP ×1.2 奖励保留；时段开始/结束可在力量详情页自定义。

### 10.12 训练计划与周红线（阶段 6）
- `workout_plans`：每天单选一个重点部位（胸/肩/背/腿）或「休息」，可在力量详情页「健身时段」卡片里设置今日/明日计划。
- 每日打勾（GTA 风格，必须在健身时段内完成）：仅周一~周五训练日；有计划且非休息 → 当天**时段内**有该部位力量训练才算完成（练其他部位或时段外训练不算计划完成/打勾，但照常记录、涨 XP）；计划休息 → 不打勾不要求；无计划 → 当天时段内任意训练兜底打勾。
- 周红线：周一~周五需完成 ≥4 天（最多休 1 个工作日），周末不要求；本周进度显示在力量详情页。
- 未达标扣分：每周一结算上一周，每少 1 天扣力量 XP 5%（完成 3 天 −5%、2 天 −10%、1 天 −15%、0 天 −20%，上限 20%）；该周工作日完全没设置计划则豁免；`weekly_penalties` 记录已结算周保证幂等。
- 恢复提示：选明日计划时，若该肌群 48h 内练过，提示恢复中。
- 健身时段条：训练日固定周一~周五（不再使用 `profiles.workout_days`），完成判定改为按今日计划。
- 迁移：`005_workout_plans.sql`。

### 10.13 v1.3.0 时段条补充规则
- 时段结束未完成：结束后 **4 小时内**显示「已错过」（空条 + 哭脸 + 灰字）；超过 4 小时后进入**充能**：起点 = 时段结束 + 4h，终点 = 下一个非休息工作日的时段开始，进度线性推进（向右脉冲 + 沙漏，无状态文字）。
- 跨 0 点 / 周末 / 休息日连续延续：次日前若上一有效训练日「完成」→ 充能起点 = 完成时间 + 4h；上一有效训练日「未完成」→ 起点 = 该日时段结束 + 4h；仅在没有前序有效训练日时退回当天 0:00 起算。周末与计划休息日仍优先显示「休息日」。
- 力量 kcal 加入负荷系数（见 10.2），有氧/专注 kcal 与强度无关（强度只影响 XP）。

### 10.14 v1.3.0 界面与体验
- 移动端禁止双指缩放 / 双击放大（viewport `user-scalable=no` + `touch-action: pan-y` + `gesturestart`/多指 `touchmove` 拦截）；仅触屏设备隐藏滚动条。
- 统计页默认近 7 天；`GET /api/stats.php` 缺省与非法 days 均回退 7。
- 身体数据入口移至头像页顶部右侧「身体数据 →」按钮；个人资料页不再提供入口；`/body` 页面与 `body-metrics.php` 等接口不变。
- 属性「更多」页最近记录按日期折叠（接口仍为最近 10 条；默认展开最新一天，标题显示当日条数与 kcal/XP 合计）。
- 训练历史 `/train` 改为月历：周一~周日；颜色 = 当天记录的属性类型（力量 `#ef7aa8` / 有氧 `#57d6b0` / 专注 `#a07cf5`），同日多属性按等分比例分割色；点击有记录日期显示当天明细并可删除（XP 回退）；`GET /api/workouts.php?month=YYYY-MM` 返回该月按日分组（types/count/kcal/xp/workouts），无参数保持原 100 条列表。

### 10.15 v1.4.0 桌面端界面与健康科普
- 桌面端首页（≥900px）：右栏新增「近 7 天统计」卡片（体重折线 / 训练消耗柱状切换，数据来自 `/api/stats.php?days=7`，仅桌面端请求）；进阶数据奇数卡最后一项跨两列；今日概览 3 列；身体 & 营养双列；左右栏等高对齐（多余高度分给属性卡）；底部导航 4 列带图标（手机端隐藏图标、布局不变）。
- 首页「运动型」「热量平衡」卡片可点击，进入 `/guide/body-type`、`/guide/energy-balance`（卡片不显示箭头）：分别给出当前状态、判定/计算说明、分阶段建议与真实英文文献链接（WHO / Lancet / BJSM / AJCN 等 DOI 或官方页面，含要点说明及非医疗建议声明）。
- 新增 `GET /api/guide.php`：返回 `body_type`、`nutrition`、`metrics` 子集，口径与 dashboard 一致；`nutrition_snapshot()` 抽取到 `lib/diet.php` 供两者共用。

### 10.16 v2.4.1 AI 饮食（阶段 E1，DeepSeek 文字版）
- 数据库迁移 008：`meals` 增加 `portion`（份量说明）与 `source`（`manual`/`ai`）；新增 `ai_usage(user_id, usage_date, count)` 每日额度表。
- AI 适配层 `lib/ai.php`：DeepSeek OpenAI 兼容 Chat Completions，`response_format=json_object`、temperature 0.2、max_tokens 800/1000；Key 与模型配置仅从服务器 `.env` 读取（`AI_ENABLED/AI_BASE_URL/AI_API_KEY/AI_MODEL/AI_TIMEOUT/AI_DAILY_LIMIT_USER=30/AI_DAILY_LIMIT_GLOBAL=200`）；输出经过服务端清洗（名称≤40、份量≤40、kcal 0–3000、protein 0–200、最多 15 条；画像固定 4 餐次、kcal 0–2000、protein 0–150），合计由服务端重算。
- 接口：
  - `POST /api/ai-meal.php`：`action=estimate` 文字估算（不写库，扣额度）；`action=save` 批量写入今日饮食（`source='ai'`，写当天时间，不保存原图）。
  - `GET /api/meals.php?month=YYYY-MM`：返回 `{month, tdee_kcal, days}`，days 按日含 kcal/protein_g/meals（含 portion/source）；无参数与旧 POST/DELETE 兼容。
  - `GET /api/diet-profile.php`：额外返回 `ai_days / required_days(7) / unlocked`；`PUT` 未解锁返回 403。
  - `POST /api/ai-profile.php`：已解锁时读取最近 7 个 AI 记录日汇总，生成 `summary / slots(4 餐次) / suggestions`，仅返回建议不直接入库。
- 页面：
  - `/diet`（DietHistoryView）：饮食历史月历，有记录日期按摄入相对 TDEE 着色（赤字 `#57d6b0` / 平衡 `#a07cf5` / 过剩 `#f0b45a`），点击看当天按餐次明细与汇总，可删除单条；顶部入口「AI 记录饮食」「个人画像（进度 X/7）」；旧 DietView 手动记录面板移除，`/diet/manage` 重定向 `/diet`。
  - `/diet/ai`（AiDietView）：文字描述 / 示例、补充说明、餐次（按时间默认）、估算→可编辑条目→确认保存。
  - `/diet/profile`（DietProfileView）：未解锁进度与文献依据；解锁后 AI 生成画像建议 + 4 餐次编辑保存。
- 头像页顶部返回行右侧并列「身体数据 →」「AI 饮食 →」。
- 解锁口径：累计 ≥7 个不同自然日有 `source='ai'` 饮食记录（不要求连续）；AI 面板只写当天。无记录日的首页/统计仍沿用画像基线估算（保持原口径）。
- 文献依据：Burke 2011（自我监测）、Ingels 2017（记录依从性）、Gemming 2015（图像饮食评估需人工确认）、WHO 健康饮食、Morton 2018（蛋白 1.6 g/kg/天）。
- E2（DeepSeek Vision 拍照，不保存原图）与 E3（食物成分表换算、个人常用库、条码）后续进行。

### 10.17 v2.5.1 收尾补充（E2 / F / R1）
- 阶段 E2（AI 拍照）：`/api/ai-meal.php` estimate 支持 `image`（base64 data URL，≤1.5MB，校验真实类型与 16–4096px 尺寸）；`AI_MODEL_VISION` 默认同 `AI_MODEL`；前端压缩到最长边 768px JPEG 0.75，仅用于本次识别不落盘；结果仍走可编辑确认后保存。
- 阶段 F（热量新口径）：`metrics.php` 的 `ACTIVITY_FACTORS` 为 `sedentary=1.4 / light=1.5 / moderate=1.6`（日常非运动活动三档），`build_metrics` 输出 `base_expenditure_kcal`（`tdee_kcal` 保留兼容别名=基础消耗）；`training.php` 的 `cardio_kcal` 改为 `(MET−1)` 净消耗；新增 `workout_kcal_between / workout_kcal_by_date`。dashboard/guide 返回 `energy{base_kcal, exercise_kcal, total_kcal}`；stats 每日总消耗=当日基础+当日 workouts.kcal；meals 月历按日返回 `exercise_kcal / tdee_kcal`。迁移 009 将 profiles.activity_level 收窄为三档枚举并把旧用户重置为 `sedentary`。
- 科学依据：Mifflin 1990（BMR）、FAO/WHO/UNU 2004（PAL 1.40–1.69 等）、Ainsworth 2011 Compendium（1 MET≈静息，净消耗扣 1 MET）、Hall 2011/2012（能量平衡动态与组成）；能量平衡页列出 10 篇文献链接。
- 阶段 R1 收尾：`schema.sql` 补齐迁移 007 两个复合索引；清理未使用函数 `calc_tdee/find_training_date/date_has_strength_muscle`；`exercises.php`、`workouts.php`（旧 GET/POST）、`meals.php`（旧 GET/POST）标注兼容保留（已废弃）；CI 增加 `push main`；新增 `docs/OPTIMIZATION_REPORT.md` 汇总后续优化建议。
- 待决事项见 `docs/OPTIMIZATION_REPORT.md` 与 `docs/BACKLOG.md`：AI 解锁是否永久保留、头像压缩/EXIF、登录限流/注册策略、测试与组件抽取等。
