# 开发流程

> **当前生效流程（2026-12-16 起）：直接在 `main` 上提交、推送，宝塔拉取 `main` 部署。**
> GitHub Flow（分支 + PR + Squash merge）暂时停用，原因见文末「流程变更记录」，日后需要时再启用。

## 日常步骤（当前流程）

```bash
# 1. 确认在最新 main
git switch main
git pull

# 2. 开发、构建、提交
cd frontend
rm -rf ../public/assets
npm run build
cd ..
find public -name "*.php" -exec php -l {} \;

git add -A
git commit -m "说明"

# 3. 直接推送 main
git push origin main
```

推到 GitHub 后：

1. 宝塔 → 网站 → `fitness.feiix.com` → Git管理 → 部署（拉取 `main`）
2. 如果本次有新的 `db/migrations/*.sql`，先在 phpMyAdmin 执行迁移，再刷新页面
3. 刷新线上页面验证

## 规则

- 仍保持小步提交，每次提交说明清楚改了什么
- 不做 force push；需要撤销已推送的提交用 `git revert <提交号>`
- `public/` 构建产物随提交一起推送（服务器不构建）
- 提交前自检：`php -l` 全通过、`npm run build` 成功、桌面/手机验证
- `.env`、密钥、数据库密码不进仓库
- 开发中发现的 bug 先记入 `docs/BACKLOG.md`，后期统一处理

## 版本与发布

- 版本号格式 `v0.x.y`（测试阶段）
- 递增规则：
  - **小改动 / 修 bug** → 末位 +1（如 v0.1.1、v0.1.2）
  - **较大功能阶段** → 中位 +1（如 v0.2.0、v0.3.0）
- 更新 `CHANGELOG.md` 并打标签（网络不好时可以先只改 CHANGELOG，tag 稍后补）：

```bash
git tag -a v0.1.1 -m "说明"
git push origin v0.1.1
```

---

## 流程变更记录

### 2026-12-16：暂停 GitHub Flow，恢复直接推 `main`

- **之前**：所有改动走 `feature/xxx`、`fix/xxx`、`ui/xxx` 分支 → 推送 → GitHub 网页开 PR → 等 CI → Squash and merge → 删分支。
- **为什么改回**：GitHub 网络不稳定，网页开 PR / 等 CI / 合并步骤多、不方便；当前开发节奏需要快速迭代和快速上线优化。
- **现在**：直接本地切到 `main` → 提交 → `git push origin main` → 宝塔拉取部署。
- **保留的内容**：`.github/workflows/ci.yml`、`.github/pull_request_template.md`、版本递增规则、`CHANGELOG.md`、`docs/BACKLOG.md` 规定都保留，不影响当前使用。
- **以后如何再启用**：遇到多人协作、需要 review 或想保护 `main` 时，按下面「GitHub Flow（可选，未来启用）」执行即可。

## GitHub Flow（可选，未来启用）

- `main` 只通过 PR 合并；功能分支 `feature/xxx`、`fix/xxx`、`ui/xxx`，合并后删除
- 推分支后在 GitHub 网页点 **Compare & pull request** → 等 CI（`.github/workflows/ci.yml`：PHP 语法 + 前端构建）变绿 → **Squash and merge** → **Delete branch**
- 本地清理：`git switch main` / `git pull` / `git branch -d <分支名>`
- main 分支保护：Settings → Branches（或 Rulesets）→ 要求通过 PR、禁止 force push
- 不需要安装 gh CLI，全程网页操作即可
