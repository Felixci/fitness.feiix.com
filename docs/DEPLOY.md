# 部署说明

## 1. 导入数据库
- 宝塔 → 数据库 → 找到 `fitness_feiix_com` → 点「管理」（phpMyAdmin，使用 `fitness_feiix_com` 账号登录）。
- 导入仓库里的 `db/schema.sql`。

## 2. 配置 .env
在服务器站点目录 `/www/wwwroot/fitness.feiix.com/` 下创建 `.env`：

```
DB_HOST=localhost
DB_PORT=3306
DB_NAME=fitness_feiix_com
DB_USER=fitness_feiix_com
DB_PASS=你的数据库密码

# AI 饮食识别（阶段 E1 起；不开 AI 功能可保持 AI_ENABLED=0）
AI_ENABLED=1
AI_BASE_URL=https://api.deepseek.com
AI_API_KEY=你的DeepSeek_API_Key
AI_MODEL=deepseek-flash
AI_MODEL_VISION=deepseek-flash
AI_TIMEOUT=25
AI_DAILY_LIMIT_USER=30
AI_DAILY_LIMIT_GLOBAL=200
```

> `.env` 在仓库根目录，**不在 public 内**，不会被 Web 访问，也不会提交到 Git。

## 3. 构建前端（本地）
```bash
cd frontend
rm -rf ../public/assets
npm run build      # 生成到 public/
cd ..
find public -name "*.php" -exec php -l {} \;
```

## 4. 提交并推送
```bash
git add -A
git commit -m "更新说明"
git push origin main
```

## 5. 宝塔拉取
网站 → fitness.feiix.com → Git管理 → 部署（拉取 main）。

## 6. 站点设置
1. **PHP 版本**：选 8.2（会自动把 `include enable-php-00.conf` 改成 `enable-php-82.conf`）。
2. **运行目录**：网站目录 → 运行目录 → 选 `public`（站点根变为 `.../fitness.feiix.com/public`）。

## 7. Nginx 追加规则
在站点配置文件 `server { }` 内加入 SPA 回退：

```nginx
location / {
    try_files $uri $uri/ /index.html;
}
```

保存（宝塔自动 `nginx -t`）。

## 8. 验证
- 打开 `https://fitness.feiix.com/` → 出现登录页。
- 注册并登录 → 进入首页（真实数据）。
- 刷新页面仍是登录态（session 生效）。
- `https://fitness.feiix.com/.env` → 404。

## 9. PWA / Nginx 最终规则
站点配置文件 `server { }` 内应有：

```nginx
location / {
    try_files $uri $uri/ /index.html;
}

location = /sw.js {
    add_header Cache-Control "no-cache";
}

# v1.2.0 建议追加：带内容 hash 的构建产物长缓存
location /assets/ {
    expires 1y;
    add_header Cache-Control "public, immutable";
    access_log off;
}

# 入口页每次校验，配合 SW 网络优先拿到新版本
location = /index.html {
    add_header Cache-Control "no-cache";
}

location /icons/ {
    expires 30d;
    access_log off;
}

# 头像文件名随机，上传后即为新地址，可长缓存
location /uploads/avatars/ {
    expires 30d;
    access_log off;
}
```

> 注意：Nginx 的 `location` 中一旦写了 `add_header`，就不会继承 `server` 块里的 `add_header`（如宝塔自带的安全头）。保存前确认站点原有安全头仍在，必要时在对应 location 内重新写上。
>
> 并确认站点原有安全规则已拒绝 `.git`、`.env`、`*.sql` 访问（见宝塔站点配置中的敏感文件/敏感目录规则）。

## 10. 数据库增量迁移（已有库升级时）
新建库直接导入 `db/schema.sql` 即可；若从旧版本升级，按顺序执行未执行过的文件：
- `db/migrations/001_profile_metrics.sql`
- `db/migrations/002_workouts_exercises.sql`
- `db/migrations/003_diet.sql`
- `db/migrations/004_workout_schedule.sql`
- `db/migrations/005_workout_plans.sql`
- `db/migrations/006_avatar.sql`（users 表 avatar 字段；上传头像前需执行）
- `db/migrations/007_perf_indexes.sql`（v1.2.0 优化补丁：workouts 复合索引，提升查询性能；执行一次即可）
- `db/migrations/008_ai_diet.sql`（阶段 E1：meals 增加 portion / source 字段，新增 ai_usage 每日额度表；执行一次即可）
- `db/migrations/009_non_exercise_activity.sql`（阶段 F：日常活动水平改为日常非运动活动三档，旧用户统一回退为久坐办公 1.4；执行一次即可）

> 上传头像目录 `public/uploads/avatars` 需可写：`chown -R www:www /www/wwwroot/fitness.feiix.com/public/uploads`

## 11. PWA 安装
- iPhone Safari：分享 → 添加到主屏幕（如遇键盘不弹出，删除图标→清除网站数据→重新添加，或重启手机）。iOS 会缓存主屏图标，**图标更新后需删除旧图标并重新添加到主屏幕**才会显示新图标。
- Android Chrome：菜单 → 安装应用 / 添加到主屏幕。

## 12. 性能相关配置建议（v1.2.0）
- **Nginx gzip**：确认 `gzip on;` 且 `gzip_types` 包含 `text/css`、`application/javascript`、`application/json`、`image/svg+xml`（宝塔默认通常已包含 CSS/JS/JSON）。
- **HTTP/2**：宝塔 → 网站 → 设置 → SSL，确认开启 HTTP/2。
- **OPcache**：宝塔 → 软件商店 → PHP 8.2 → 设置 → OPcache，确认已开启；`validate_timestamps` 保持默认 2 秒即可（Git 拉取后自动生效，无需重启 PHP）。
- **PHP-FPM / MySQL 内存（2C2G）**：在宝塔「监控」查看当前内存占用后再调整。参考值：PHP-FPM `pm.max_children` 5–10；MySQL `innodb_buffer_pool_size` 256M 左右。修改后需重启对应服务。
