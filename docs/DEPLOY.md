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
```

> `.env` 在仓库根目录，**不在 public 内**，不会被 Web 访问，也不会提交到 Git。

## 3. 构建前端（本地）
```bash
cd frontend
npm install
npm run build      # 生成到 public/
```

## 4. 提交并推送
```bash
git add -A
git commit -m "阶段0：骨架与登录"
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
- 注册一个账号 → 进入仪表盘占位页。
- 刷新页面仍是登录态（session 生效）。
- `https://fitness.feiix.com/.env` → 404。

## 9. PWA（可选 Nginx 规则）
在站点配置文件 `server { }` 内增加，确保 Service Worker 更新及时：
```nginx
location = /sw.js {
    add_header Cache-Control "no-cache";
}
```
