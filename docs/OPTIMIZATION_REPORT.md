# 项目优化报告（收尾审查）

- 审查日期：2026-12-22
- 代码基线：`main` = `f59fc7b`（最近版本标签 `v2.4.1`，其后 E2 / F1–F5 尚未结算版本）
- 审查范围：`frontend/src` 全部页面/组件/样式、`public/api` 全部接口与库、`db/schema.sql` 与 `001–009` 迁移、`public/sw.js` / 构建产物、`docs`、`.github`、`.env.example`
- 结论原则：**功能架构与交互保持不变**，优先清理冗余与文档/版本漂移，其次处理一致性隐患与低风险性能/维护性优化。
- 当前状态：**R1 已随 `v2.5.1` 完成**（schema 索引同步、死函数清理、旧接口标注、CI 触发、文档更新、版本结算）；R2 待决事项见第三节/`BACKLOG.md`，R3 可维护性重构未排期。

---

## 一、总体结论

1. 架构本身健康：Vue 3 按路由懒加载 + 原生 PHP 8 JSON API + MySQL，首屏 JS gzip 约 40.8KB，无重框架/额外常驻服务；后端热点 SQL 已在前几轮优化过（索引、时间范围、session 锁释放），当前没有明显的性能瓶颈。
2. 当前最需要收尾的不是性能，而是：
   - **文档、CHANGELOG、版本号滞后于代码**（E2、F1–F5 已上线但未记账）；
   - **`db/schema.sql` 与迁移不同步**（缺 007 的复合索引，新库部署会少性能索引）；
   - **少量迭代遗留的死接口/死函数/重复代码**；
   - **历史数据口径混用**（旧有氧总消耗 vs 新净消耗、旧活动系数）需要写清并决定是否统一；
   - **前端重复样式与超大页面文件**（不影响当前运行，但影响后续维护）。
3. 建议按 R1（文档/结构清理）→ R2（一致性/安全）→ R3（可维护性重构）分批处理，不改业务规则。

---

## 二、冗余 / 过期文件与代码（建议优先清理）

### 2.1 后端未使用接口与函数

| 对象 | 现状 | 建议 |
|---|---|---|
| `public/api/exercises.php` | 前端无任何调用；新增自定义动作已走 `checkin.php` 的 `action=exercise`，逻辑与 `checkin.php` 重复 | 确认无外部调用后删除，或保留但标注 deprecated |
| `public/api/workouts.php` 的 `GET`（无 `month` 参数）与 `POST` | 前端训练日历只用 `?month=` 与 `DELETE`；头像页用 `checkin.php`。`POST` 与 `checkin.php` 共用 `record_workout()`，仅剩兼容价值 | 保留可作为外部 API 兼容；若确定无外部客户端，可精简并在文档中说明 |
| `public/api/meals.php` 的 `GET`（无 `month`）与 `POST` | 前端饮食历史只用 `?month=` 与 `DELETE`；手动记录 UI 已移除，旧 `POST` 仅兼容 | 同上：保留兼容或标注 deprecated |
| `lib/metrics.php` 的 `calc_tdee()` | 已无调用（全部改用 `calc_base_expenditure()`），仅为兼容别名 | 可删除或保留注释说明；建议删除避免误用 |
| `lib/schedule.php` 的 `find_training_date()` | 无调用 | 删除 |
| `lib/plan.php` 的 `date_has_strength_muscle()` | 无调用（实际用的是 `_in_window` 版本） | 删除 |
| `checkin.php` 的 `checkin_add_exercise()` 与 `exercises.php` 的 POST 逻辑 | 两份相同的自定义动作校验/入库逻辑 | 与 2.1 第一条一起处理，收敛到 `lib/training.php` 统一函数 |

### 2.2 数据库结构漂移

- **`db/schema.sql` 缺少迁移 007 的两个性能索引**：
  - `idx_workouts_user_type_time (user_id, type, performed_at)`
  - `idx_workouts_user_type_muscle_time (user_id, type, muscle_group, performed_at)`
  - 老库执行过 007 不受影响，但**新库只导入 `schema.sql` 会缺少索引**。建议把两个索引补进 `schema.sql` 的 `workouts` 表定义。
- 已核对：`meals.portion/source`、`ai_usage` 表、`profiles.activity_level` 三档枚举在 `schema.sql` 中已同步（008/009）。
- 可选索引：`ai_diet_progress()` 使用 `COUNT(DISTINCT DATE(eaten_at)) WHERE user_id=? AND source='ai'`，数据量大了可在迁移 010 加 `(user_id, source, eaten_at)` 复合索引，目前个人规模不必要。

### 2.3 文档 / 版本滞后的地方

| 文件 | 过时内容 | 建议更新 |
|---|---|---|
| `README.md` | 当前版本仍写 v2.4.1；功能列表仍描述旧「饮食模板/一键按画像记录/明细添加删除」与「训练历史列表」；目录说明迁移 `001–007`；首页/时段条/热量口径仍是旧文案 | 更新版本号、功能描述、迁移 `001–009`、AI/历史日历/新热量口径 |
| `CHANGELOG.md` | 最新只有 v2.4.1（E1）；E2（拍照识别）、F1–F5（热量新口径、界面调整、返回按钮修复）未记账 | 补充条目并结算版本（如 v2.5.0，由你定） |
| `docs/DESIGN.md` | 多处旧口径：10.4 衰减保护期写「力量 14 天 / 有氧 7 天」（代码是 28 天 / 14 天）；3.4/10.2 仍写 `TDEE = BMR × 活动系数`、`TDEE 已含运动`；10.6 仍写「3 套模板、一键记录、部分补齐」；10.9/10.11 仍是旧饮食/时段描述；缺 E2、F1–F5 章节 | 按模块更新规则与页面说明，补 E2/热量新口径/返回按钮等 |
| `docs/BACKLOG.md` | 仍写旧 TDEE/饮食描述；已完成项与未排期项混杂；缺当前待决问题（见第三节） | 清理已完成项，补充新发现事项 |
| `docs/PLAN.md` | 最初立项方案，已被 DESIGN 取代 | 保留作历史或标注「历史文档」 |
| `.github/workflows/ci.yml` | 只监听 `pull_request`，而当前流程是直接推 `main`，CI 实际不会运行 | 增加 `push: branches: [main]` 或改为本地脚本执行 PHP lint + 构建校验 |
| `frontend/package.json` | version 仍 `2.4.1` | 结算新版本时同步（`npm version x.y.z --no-git-tag-version`） |

### 2.4 静态产物与忽略文件

- `public/assets` 当前 32 个文件、约 377KB，已确认只保留当前构建产物，`index.html` 引用的是当前 hash，无过期产物堆积。
- `public/uploads/.gitignore` 正确忽略上传头像；`.env` 未被跟踪；`.gitignore` 无需调整。
- `frontend/node_modules` 已忽略；无临时构建目录残留。

---

## 三、正确性与一致性隐患（不改功能，建议确认）

1. **历史数据的新旧口径混用**
   - 阶段 F 之前保存的有氧/专注 kcal 是总消耗（MET 公式），之后新记录改为净消耗（MET−1）；旧的 F 之前力量记录还在使用旧 kcal（尚未加负荷系数前的记录更旧）。
   - 统计页历史每日总消耗 = 当日基础消耗 + 存储的 `workouts.kcal`，因此旧日期中旧有氧记录会略偏高（约 10–20%）。
   - 建议：在 CHANGELOG/DESIGN 中写明“新口径仅对新记录生效，历史不追溯”；如需更严谨，可在迁移脚本中按旧记录重新估算（不建议，收益小且需推断旧 MET）。
   - 迁移 009 会把老用户活动水平重置为默认 1.4，需在 CHANGELOG 提醒用户重新选择——部署说明已写，但用户文档（README）未写。

2. **AI 画像解锁可能因删除记录而回锁**
   - `ai_diet_progress()` 实时按 `source='ai'` 的不同日期计数；若已解锁用户删除历史 AI 饮食记录导致不足 7 天，`unlocked` 会变回 false，但 `diet_profile_meals` 中已保存的画像仍存在（GET 仍返回旧画像，PUT 会被 403）。
   - 建议二选一：① 口径明确为“动态解锁”，在画像页说明删除记录会影响解锁；② 加一个 `profile_unlocked_at`（或首次解锁标记）保持已解锁状态。需产品确认；当前行为不会丢数据，但可能让人困惑。

3. **饮食日历与统计页的历史体重口径不同**
   - `stats.php` 按每天最新的身体数据体重逐日计算基础消耗；`meals.php?month` 用当前资料体重 + 当天运动 kcal 计算每天总消耗。体重变化较大时两页同一天的数字可能略有差异。
   - 建议：月历如需完全一致，可按当天历史体重计算；否则在文档说明月历为“当前资料基础 + 当日运动”的展示口径。

4. **AI 额度与失败处理**
   - `ai_consume_quota()` 在调用模型前扣额度：模型超时/返回异常也会消耗当日次数（≤30/天）。属于成本保护的保守策略，建议在提示文案说明，或失败时回退 1 次（需额外事务逻辑）。
   - 模型 JSON 解析失败目前直接返回错误，没有自动重试一次；可选改进。
   - 全局 200 次日额度用 `SUM(count)` 检查，高并发下存在理论竞态（个人/小圈子可忽略）。

5. **头像上传**
   - 目前只校验 `getimagesize` 类型和 2MB 大小，原图直接保存并展示；未做重新编码/尺寸压缩，也未处理 EXIF 旋转（手机竖拍照片可能出现方向不对）。
   - 建议：前端上传前压缩（或 PHP GD 生成 512px 缩略图/重编码），可同时解决流量、存储与 EXIF 问题（涉及行为变化，需确认）。

6. **安全与运维（既有 BACKLOG 项）**
   - 注册仍公开、登录无失败限流、密码至少 6 位；建议后续加登录限流/注册开关/邀请码（BACKLOG 已有）。
   - AI Key 只存 `.env`，接口不返回、日志不落 Key，已符合要求；生产 `.env` 需确认 `AI_ENABLED=1` 与 `AI_MODEL_VISION`。
   - Nginx 静态缓存头、gzip、HTTP/2、OPcache、PHP-FPM 等配置在 `docs/DEPLOY.md` 第 9/12 节，需确认线上已按建议配置（未在仓库内体现，无法从代码验证）。
   - `.env` 每次请求都会读取解析（`env_load`），文件很小，无需优化；如追求极致可在部署层用 OPcache preload，但不必要。
   - PWA `maximum-scale=1.0, user-scalable=no` 是为禁用缩放有意加的，但会牺牲无障碍放大能力，属产品取舍，已知即可。

---

## 四、性能优化建议（低风险、架构不变）

1. **后端**
   - 已完成的关键优化保持：复合索引 007、日期条件改范围、周结算短路、session 读后立即释放锁、合并 `last_workout_map`、计划周进度聚合、月历按月查询、AI 接口轻量。
   - 剩余可选项（收益很小）：
     - 删除/收敛 2.1 中的死代码，减少文件加载与维护噪音；
     - `ai_diet_progress` 如需长期使用可加 `(user_id, source, eaten_at)` 索引；
     - `stats.php` 按 90 天循环计算 BMR/TDEE 在 PHP 内完成，属于常数级开销，无需改动；
     - 接口统一返回 `Cache-Control: no-store`、首页 60s 静默同步与后台暂停定时器已实现，无需再调。
2. **前端**
   - 首屏入口 JS gzip 约 40.8KB，路由按页懒加载（每页 chunk 约 1.5–5.8KB gzip），CSS 按页拆分；不需要引入新构建插件。
   - 可选的小优化：
     - 从子页面返回首页时先展示缓存数据再后台刷新，避免 `loading` 闪一下（当前每次回首页重新请求）；
     - 非首页路由 chunk 在空闲/点击前预取（收益有限，移动网络下建议谨慎）；
     - 把各页面重复的 `.field input/select`、`.page-header/.back` 抽成全局样式类或公共组件，可减少重复 CSS 与维护成本（见第五节）。
   - 桌面端近 7 天统计仅在 ≥900px 请求 `/api/stats.php?days=7`，手机端不请求，保持现状。
3. **静态资源**
   - 按 `docs/DEPLOY.md` 确认 Nginx `/assets/` 长缓存 immutable、`/index.html` no-cache、`/sw.js` no-cache、`/uploads/avatars/` 与 `/icons/` 缓存；gzip/SVG 类型、HTTP/2、OPcache、PHP-FPM/MySQL 内存按 2C2G 建议核对。
   - `public/icons` 20KB、`public/assets` 377KB，体积已很小。

---

## 五、代码结构与可维护性（建议择机做，不影响功能）

1. **统一页面头部组件**：当前 12 个页面各自复制 `.page-header/.back` 样式；本轮只统一了身体数据页与 AI 饮食页的返回逻辑/样式，其余页面仍是 13px/14px、margin 14/16/20px 混用，`←` 文本箭头跨系统渲染略有差异。建议后续抽 `PageHeader` 组件（支持右侧插槽、统一返回逻辑 `history.state.back` + fallback），一次统一全部页面（约 1 个前端提交，不影响业务）。
2. **表单控件样式去重**：`.field input/select` 目前在 `ProfileView / AvatarView / BodyView / AttributeView / LoginView / AiDietView / DietProfileView` 中重复定义；建议抽到 `main.css` 的通用 `.field` 样式或公共组件，避免以后改样式漏改。
3. **拆分超大页面文件**：
   - `DashboardView.vue`（约 1300 行）：可拆出桌面端趋势图表卡、底部导航、属性卡、时段条计时逻辑（composable）；
   - `AvatarView.vue`（约 970 行）：可拆训练表单、头像编辑；
   - `AiDietView.vue`（约 970 行）：可拆输入表单、结果编辑列表、照片压缩逻辑（`utils/image.js`）。
   均为纯重构，建议在功能冻结窗口做。
4. **重复常量与文案**：餐次顺序/标签 `SLOT_ORDER / SLOT_LABELS` 在 `AiDietView`、`DietHistoryView`、`DietProfileView` 各写一份，且有 `DietProfileView` 内联 `SLOT_ORDER`，建议集中到 `src/constants/diet.js`；健康科普的参考文献列表也可抽公共数据文件。
5. **无自动化测试**：目前只有 PHP 语法检查与前端构建；建议至少保留一份手动的公式/回归清单（本报告第七节），或加一个轻量 PHP 脚本校验 `metrics/training` 纯函数（基础消耗、有氧净消耗、负荷系数），防止后续改规则回归。

---

## 六、建议执行顺序（收尾版）

### R1：文档与清理（低风险，建议先做）
1. 更新 `README.md`、`CHANGELOG.md`（补 E2、F1–F5）、`docs/DESIGN.md`（修正旧规则文案、补新章节）、`docs/BACKLOG.md`。
2. 同步 `db/schema.sql` 补 007 的两个索引；确认线上已执行 008/009。
3. 清理死代码：`calc_tdee`、`find_training_date`、`date_has_strength_muscle`；确认后下线 `exercises.php` 与 `workouts.php`/`meals.php` 的旧兼容分支（或加 deprecated 注释）。
4. 更新 `.github/workflows/ci.yml` 触发条件（加 `push main`）或改为本地校验命令。
5. 结算版本（如 v2.5.0）+ tag，`frontend/package.json` 同步。

### R2：一致性与安全确认（需要你拍板）
1. AI 解锁是否改为“解锁后永久保留”（当前删除记录可能回锁）。
2. 历史 kcal 新旧口径是否保持不追溯（建议保持，仅在文档写明）。
3. 头像是否增加压缩/EXIF 处理（建议做，但属行为变化）。
4. 登录限流、注册开关是否排期（安全项，非本次收尾必须）。

### R3：可维护性重构（可选，功能不变）
1. 抽 `PageHeader` 组件统一全部页面返回按钮与头部间距。
2. 抽公共表单样式与餐次常量。
3. 拆分 `DashboardView / AvatarView / AiDietView` 大文件。
4. 增加公式纯函数校验脚本。

---

## 七、最终回归检查清单（建议每次发布前过一遍）

- 登录 / 注册 / 退出 / 刷新保持登录态。
- 首页：时段条 6 状态、热量平衡 = 今日摄入 −（基础消耗 + 今日运动）、今日总消耗分解、桌面端近 7 天统计。
- 头像页：记录力量/有氧/专注（力量负荷系数、有氧净 MET−1）、AI 饮食快捷入口、身体数据快捷入口；两子页返回回到头像页。
- AI 饮食：文字/拍照识别、可编辑保存、额度提示、不保存原图；饮食历史月历按当日总消耗着色、当天明细删除。
- 个人画像：未满 7 天锁定、满 7 天解锁、AI 生成建议与保存、文献链接可打开。
- 今日计划与周红线、跨周结算、连续打卡、属性详情/更多页折叠、训练历史月历。
- 饮食/身体/统计/资料页数据联动；部署后迁移 008/009 已执行；PWA 更新后旧资源清理正常。
