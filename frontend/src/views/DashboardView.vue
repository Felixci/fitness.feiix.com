<script setup>
import { useRouter } from 'vue-router'
import { auth, logout } from '../stores/auth'

const router = useRouter()

const stats = [
  { key: 'strength', name: '力量', icon: '♥', color: '#ef7aa8', level: 1, max: 4 },
  { key: 'cardio', name: '有氧', icon: '⚡', color: '#57d6b0', level: 1, max: 4 },
  { key: 'focus', name: '专注', icon: '◎', color: '#a07cf5', level: 1, max: 4 },
]

async function doLogout() {
  await logout()
  router.push({ name: 'login' })
}
</script>

<template>
  <div class="dash">
    <header class="dash-header">
      <div>
        <p class="hello">健康</p>
        <h1>{{ auth.user?.username || '健身者' }}</h1>
      </div>
      <div class="actions">
        <router-link class="ghost" :to="{ name: 'profile' }">资料</router-link>
        <button class="logout" type="button" @click="doLogout">退出</button>
      </div>
    </header>

    <section class="section">
      <h2 class="section-title">健身</h2>
      <div class="stats">
        <article v-for="s in stats" :key="s.key" class="stat-card">
          <div class="stat-info">
            <span class="stat-name" :style="{ color: s.color }">{{ s.name }}</span>
            <span class="stat-level">等级 {{ s.level }}/{{ s.max }}</span>
          </div>
          <div
            class="ring"
            :style="{
              background: `conic-gradient(${s.color} ${(s.level / s.max) * 100}%, #2a2a35 0)`,
            }"
          >
            <div class="ring-inner" :style="{ color: s.color }">{{ s.icon }}</div>
          </div>
        </article>
      </div>
    </section>

    <section class="section">
      <h2 class="section-title">身体 &amp; 营养</h2>
      <div class="info-card">
        <p class="info-label">运动型</p>
        <p class="info-value">肌肉：低 · 体脂：低</p>
      </div>
      <div class="info-card">
        <p class="info-label">热量平衡</p>
        <p class="info-value">尚未记录</p>
      </div>
    </section>

    <p class="stage-note">阶段 0 骨架已就绪，训练与饮食记录将在下一阶段加入。</p>
  </div>
</template>

<style scoped>
.dash {
  max-width: 520px;
  margin: 0 auto;
  padding: 28px 20px 48px;
}

.dash-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 28px;
}

.hello {
  margin: 0;
  color: var(--teal);
  font-size: 13px;
}

.dash-header h1 {
  margin: 4px 0 0;
  font-size: 22px;
}

.actions {
  display: flex;
  gap: 8px;
}

.ghost,
.logout {
  background: var(--card);
  border: 1px solid var(--card-border);
  color: var(--muted);
  padding: 9px 16px;
  border-radius: 10px;
  font-size: 13px;
  cursor: pointer;
  text-decoration: none;
}

.ghost:hover,
.logout:hover {
  color: var(--text);
}

.section {
  margin-bottom: 26px;
}

.section-title {
  margin: 0 0 12px;
  font-size: 13px;
  font-weight: 500;
  color: var(--muted);
  letter-spacing: 1px;
}

.stats {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.stat-card {
  display: flex;
  align-items: center;
  justify-content: space-between;
  background: var(--card);
  border: 1px solid var(--card-border);
  border-radius: var(--radius);
  padding: 18px 20px;
}

.stat-info {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.stat-name {
  font-size: 16px;
  font-weight: 600;
}

.stat-level {
  font-size: 13px;
  color: var(--muted);
}

.ring {
  width: 58px;
  height: 58px;
  border-radius: 50%;
  display: flex;
  align-items: center;
  justify-content: center;
}

.ring-inner {
  width: 46px;
  height: 46px;
  border-radius: 50%;
  background: var(--card);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 18px;
}

.info-card {
  background: var(--card);
  border: 1px solid var(--card-border);
  border-radius: var(--radius);
  padding: 16px 20px;
  margin-bottom: 12px;
}

.info-label {
  margin: 0 0 6px;
  font-size: 13px;
  color: var(--muted);
}

.info-value {
  margin: 0;
  font-size: 15px;
}

.stage-note {
  margin-top: 32px;
  text-align: center;
  color: var(--muted);
  font-size: 12px;
}
</style>
