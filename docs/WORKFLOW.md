# 开发流程（GitHub Flow）

本项目采用 **main + 短期功能分支 + Pull Request（Squash and merge）** 的流程，保证 `main` 时间线干净、始终可部署。

## 分支约定

- `main`：稳定分支，**只通过 PR 合并进入**；宝塔只部署这个分支
- `feature/xxx`：新功能
- `fix/xxx`：修 bug
- `ui/xxx`：界面/体验调整

分支尽量 1–2 天内完成并合并，合并后删除。

## 日常步骤

```bash
# 1. 从最新 main 切分支
git switch main
git pull
git switch -c feature/xxx

# 2. 开发、构建、提交（可多次小步提交）
cd frontend
rm -rf ../public/assets
npm run build
cd ..
find public -name "*.php" -exec php -l {} \;
git add -A
git commit -m "说明"

# 3. 推送分支
git push -u origin feature/xxx
```

## 合并回 main

在 GitHub 上创建 Pull Request → 点 **Squash and merge** → 删除分支。

或者本地：

```bash
git switch main
git pull
git merge --squash feature/xxx
git commit -m "功能说明"
git push origin main
git branch -d feature/xxx
```

> 推荐在 GitHub 网页操作 PR，可以看 diff 和保留记录。

## 部署

1. 合并到 `main` 后
2. 宝塔 → 网站 → fitness.feiix.com → Git管理 → 部署
3. 有新迁移文件 `db/migrations/*.sql` 时先执行迁移再刷新页面

## 规则

- **不在 main 上直接改代码**；不在 main 上做 force push
- 已推送的提交要撤销：用 `git revert <提交号>`
- `public/` 构建产物随分支一起提交（服务器不构建）
- 合并前自检：`php -l` 全通过、`npm run build` 成功、桌面/手机验证
- `.env`、密钥、数据库密码不进仓库

## 版本与发布

- 版本号格式 `v0.x.y`（测试阶段）
- 递增规则：
  - **小改动 / 修 bug** → 末位 +1（如 v0.1.1、v0.1.2）
  - **较大功能阶段** → 中位 +1（如 v0.2.0、v0.3.0）
- 每次合并进 main 后同步更新 `CHANGELOG.md` 并打标签：

```bash
git tag -a v0.1.1 -m "说明"
git push origin v0.1.1
```

## 在 GitHub 网页创建 PR（不需要 gh CLI）

1. 功能分支推送后，打开仓库首页，点顶部 **Compare & pull request**
2. 填写标题/说明 → **Create pull request**
3. 等待 CI（`.github/workflows/ci.yml`：PHP 语法检查 + 前端构建）变绿
4. 点 **Squash and merge** → **Confirm squash and merge**
5. 点 **Delete branch**
6. 本地同步并清理：

```bash
git switch main
git pull
git branch -d feature/xxx
```

> gh CLI 是可选工具，不安装也完全不影响流程。

## 自动检查（GitHub Actions）

- `.github/workflows/ci.yml`：PR 时自动运行 PHP 8.2 语法检查 + 前端 `npm ci && npm run build`
- PR 页面显示检查结果，**通过后再合并**

## 建议开启的 GitHub 设置

- Settings → Branches → 添加分支保护规则（main）：
  - 禁止 force push
  - 要求通过 Pull Request 合并
- （可选）Actions 自动检查 PHP 语法 + 前端构建
