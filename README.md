# fitness.feiix.com

对标 GTA6 手机健身 App 的健身记录平台：记录训练、属性成长（力量/有氧/专注）、饮食与热量平衡。

## 技术栈

| 层 | 技术 |
|---|---|
| 前端 | Vue 3 + Vite（构建产物提交到 `public/`） |
| 后端 | 原生 PHP 8 JSON API（`public/api/`） |
| 数据库 | MySQL 5.7+（独立库 `fitness_feiix_com`） |
| 部署 | 宝塔 + Nginx + PHP-FPM，Git 拉取 `main` |

## 目录结构

```
.
├── frontend/          # Vue 3 源码
├── public/            # 站点根目录（宝塔「运行目录」指向这里）
│   ├── index.html     # 构建产物
│   ├── assets/        # 构建产物
│   └── api/           # PHP 接口
├── db/schema.sql      # 数据库结构
├── docs/              # 方案与部署说明
└── .env.example
```

## 本地开发

```bash
cd frontend
npm install
npm run dev
```

> 本地没有 PHP 时，`/api` 请求会失败；接口联调请部署到服务器或本地另起 PHP。

## 构建

```bash
cd frontend
npm run build        # 输出到 ../public
```

## 部署

见 [docs/DEPLOY.md](docs/DEPLOY.md)。

## 进度

- [x] 阶段 0：骨架 + 注册/登录
- [ ] 阶段 1：仪表盘 + 训练记录
- [ ] 阶段 2：饮食 + 热量平衡
- [ ] 阶段 3：图表 / 打卡 / PWA
