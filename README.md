# fitness.feiix.com

> 当前版本：**v0.1.0（测试版）** · 更新记录见 [CHANGELOG.md](CHANGELOG.md) · 开发流程见 [docs/WORKFLOW.md](docs/WORKFLOW.md)

对标 GTA6 手机健身 App 的健身记录平台：记录训练、属性成长（力量/有氧/专注）、饮食与热量平衡、身体数据与统计趋势，支持 PWA 添加到主屏幕。

## 技术栈

| 层 | 技术 |
|---|---|
| 前端 | Vue 3 + Vite（构建产物提交到 `public/`） |
| 后端 | 原生 PHP 8 JSON API（`public/api/`） |
| 数据库 | MySQL 5.7+（独立库 `fitness_feiix_com`） |
| 部署 | 宝塔 + Nginx + PHP-FPM，Git 拉取 `main` |

## 功能

- **账号**：注册 / 登录 / 退出（PHP session）
- **个人资料**：性别、出生年、身高、体重、活动水平、推荐时段；自动算 BMI、体脂率（Deurenberg）、BMR（Mifflin-St Jeor）、TDEE
- **首页**：力量 / 有氧 / 专注三属性等级与进度、连续打卡、体型、热量平衡；力量卡显示恢复冷却条（⏳ + 进度条）；桌面端显示进阶数据与今日概览
- **训练**：力量（肌群 / 动作 / 组数 / 次数 / 重量，不记时长）、有氧 / 专注（时长 + 强度）；XP 结算、按肌群恢复（48h）、同一节课 3h 窗口、时段 ×1.2、每日上限 120；33 个默认动作 + 自定义动作；历史 / 删除
- **饮食**：4 餐次饮食画像、3 套模板、按 TDEE 生成、一键按画像记录今天、部分补齐、明细添加/删除、热量平衡（±200）
- **身体数据**：体重 / 体脂历史、同日覆盖、最近 30 天实测体脂优先、联动 BMI/BMR/TDEE/体型
- **统计**：7 / 30 / 90 天汇总卡、体重折线图、每日训练消耗柱状图（手写 SVG）
- **属性详情**：科普文案、等级进度、衰减提示、累计统计、推荐动作、最近记录
- **PWA**：manifest、Service Worker（缓存静态壳，API 不缓存）、主屏幕图标

## 目录结构

```
.
├── frontend/          # Vue 3 源码
├── public/            # 站点根目录（宝塔「运行目录」指向这里）
│   ├── index.html     # 构建产物
│   ├── assets/        # 构建产物
│   ├── api/           # PHP 接口
│   ├── icons/         # PWA 图标
│   ├── manifest.json
│   └── sw.js
├── db/
│   ├── schema.sql     # 完整数据库结构
│   └── migrations/    # 增量迁移 001–003
├── docs/              # 设计、部署、待办
└── .env.example
```

## 本地开发

```bash
cd frontend
npm install
npm run dev
```

> 本地没有 PHP 时，`/api` 请求会失败；接口联调请部署到服务器或本地另起 PHP。
> 本地 PHP 8.2 语法检查：`find public -name "*.php" -exec php -l {} \;`

## 构建

```bash
cd frontend
rm -rf ../public/assets
npm run build        # 输出到 ../public
```

## 部署

见 [docs/DEPLOY.md](docs/DEPLOY.md)。

## 进度

- [x] 阶段 0：骨架 + 注册/登录 + 个人资料
- [x] 阶段 1：首页真实数据 + 训练记录 + XP 结算
- [x] 阶段 2：轻量饮食 + 热量平衡 + 身体数据
- [x] 阶段 3：统计图表 + 连续打卡 + 属性详情 + PWA
- [x] 阶段 4：统一清 BACKLOG + 移动端适配

## 已知限制

- **严格模式**（每周 ≥3 天时段内训练，未达标力量/有氧 −5%）：逻辑暂未实现，资料页开关已隐藏，字段与接口保留。
- **iPhone 主屏幕 PWA 键盘**：iOS 18+ WebKit bug（#279904），如遇键盘不弹出可删除主屏图标并重装/重启手机；Safari 标签页正常。
- 体脂率由公式估算误差约 ±4%；力量卡路里为估算值（普通组可能偏高）。
