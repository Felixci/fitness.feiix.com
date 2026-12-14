# 方案

## 目标
一个「GTA6 手机健身 App」风格的健身记录平台：记录训练、属性成长、饮食与热量平衡。

## 核心机制（去游戏化）
- 三大属性：力量（strength）、有氧（cardio）、专注（focus），各 1~4 级。
- 健身时段：用户自设每日窗口（默认 18:00–22:00），时段内训练才计入经验。
- 专注力只升不降；力量/有氧长期不练可掉级。
- 热量平衡 = 摄入 −（基础代谢 + 训练消耗）→ 赤字/平衡/过剩。
- 体型 = 肌肉等级 + 体脂等级组合。

## 数据表
users / profiles / attributes / workouts / meals / body_metrics / daily_summary

## 接口（阶段 0）
- POST /api/auth/register.php
- POST /api/auth/login.php
- POST /api/auth/logout.php
- GET  /api/auth/me.php

## 安全
- 密码 `password_hash()`，SQL 全部 PDO 预处理。
- Session cookie：HttpOnly + Secure + SameSite=Lax。
- 密钥放 `.env`（仓库根目录，不在 public 内，无法被 Web 访问）。

## 阶段
- 0 骨架+登录（当前）
- 1 仪表盘 + 训练记录
- 2 饮食 + 热量平衡 + 体重
- 3 图表 / 打卡 streak / PWA
