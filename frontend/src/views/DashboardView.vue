<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue'
import http from '../api/http'
import { auth } from '../stores/auth'

const data = ref(null)
const loading = ref(true)
const error = ref('')

const meta = {
  strength: { name: '力量', icon: '♥', color: '#ef7aa8' },
  cardio: { name: '有氧', icon: '⚡', color: '#57d6b0' },
  focus: { name: '专注', icon: '◎', color: '#a07cf5' },
}

const RING_R = 31
const RING_C = 2 * Math.PI * RING_R

function ringDashOffset(progress) {
  const p = Math.max(0, Math.min(100, Number(progress) || 0))
  return RING_C * (1 - p / 100)
}

function lighten(hex, ratio = 0.6) {
  const n = parseInt(String(hex).replace('#', ''), 16)
  const r = (n >> 16) & 255
  const g = (n >> 8) & 255
  const b = n & 255
  const mix = (c) => Math.round(c + (255 - c) * ratio)
  return `rgb(${mix(r)}, ${mix(g)}, ${mix(b)})`
}

const prefersReducedMotion = ref(false)

const levelText = { low: '低', medium: '中', high: '高' }
const fatLevelText = { low: '低', medium: '中', high: '高' }

const stats = computed(() => {
  if (!data.value) return []
  return data.value.attributes.map((a) => ({
    ...a,
    ...meta[a.type],
    lightColor: lighten(meta[a.type].color),
  }))
})

const metrics = computed(() => data.value?.metrics || null)
const bodyType = computed(() => data.value?.body_type || null)
const today = computed(() => data.value?.today || { count: 0, minutes: 0, kcal: 0, in_window: false })
const streak = computed(() => data.value?.streak || { current: 0, last_date: null })
const nutrition = computed(() => data.value?.nutrition || null)
const workoutWindow = computed(() => data.value?.workout_window || null)

// 服务端时间锚点：用服务端 now_ts + 本地经过时间，避免客户端时钟/时区偏差
const clockAnchor = ref(null)
const tick = ref(0)
let tickTimer = null
let refreshTimer = null
let refreshing = false

const EXCITED_SECONDS = 4 * 3600
const REST_COLOR = '#57d6b0'
const BROKEN_PIECES = [17, 24, 20, 15]

const liveWindow = computed(() => {
  const w = workoutWindow.value
  if (!w) return null
  tick.value // 每秒触发重算

  // 周末 / 计划休息：绿色满条 + ✓（全天）
  if (w.status === 'rest_done' || w.is_rest_day) {
    return { ...w, status: 'rest_done', progress: 100, completed: false }
  }

  const anchor = clockAnchor.value
  const now = anchor ? anchor.now + (Date.now() - anchor.local) / 1000 : null
  const doneAt = w.done_at_ts ? Number(w.done_at_ts) : null

  // 当天已完成：0–4h 激励期；之后向下一非休息工作日时段开始充能
  if (now !== null && doneAt && w.day_completed) {
    const chargeStart = doneAt + EXCITED_SECONDS
    if (now < chargeStart) {
      return { ...w, status: 'completed', progress: 100, completed: true }
    }
    const nextStart = w.next_start_ts ? Number(w.next_start_ts) : null
    if (nextStart && nextStart > chargeStart) {
      if (now < nextStart) {
        const pct = ((now - chargeStart) / (nextStart - chargeStart)) * 100
        return {
          ...w,
          status: 'charging',
          progress: Math.round(Math.max(0, Math.min(100, pct)) * 100) / 100,
          completed: false,
        }
      }
      return { ...w, status: 'waiting', progress: 0, completed: false }
    }
    return { ...w, status: 'completed', progress: 100, completed: true }
  }

  // 工作日未完成：开始前等待充能 / 时段内递减 / 时段结束哭脸破碎条
  if (now !== null && w.start_ts && w.end_ts && w.end_ts > w.start_ts) {
    if (now < w.start_ts) {
      const origin = w.charge_start_ts ? Number(w.charge_start_ts) : null
      const target = w.next_start_ts ? Number(w.next_start_ts) : Number(w.start_ts)
      let pct = 0
      if (origin && target > origin) {
        pct = ((now - origin) / (target - origin)) * 100
      }
      return {
        ...w,
        status: w.pre_window_charge ? 'charging' : 'waiting',
        progress: Math.round(Math.max(0, Math.min(100, pct)) * 100) / 100,
        completed: false,
      }
    }
    if (now <= w.end_ts) {
      const pct = ((w.end_ts - now) / (w.end_ts - w.start_ts)) * 100
      return {
        ...w,
        status: 'ongoing',
        progress: Math.round(Math.max(0, Math.min(100, pct)) * 100) / 100,
        completed: false,
      }
    }
    return { ...w, status: 'missed', progress: 0, completed: false }
  }
  return w
})

function windowIconColor(w, color) {
  if (w.status === 'rest_done') return REST_COLOR
  if (w.status === 'completed') return color
  return 'var(--muted)'
}

function windowFillColor(w, color) {
  return w.status === 'rest_done' ? REST_COLOR : color
}
const balanceLabel = computed(
  () =>
    ({
      deficit: '赤字',
      balanced: '平衡',
      surplus: '过剩',
    }[nutrition.value?.balance_status] || '')
)
const intakeSourceLabel = computed(
  () =>
    ({
      recorded: '已记录',
      estimated: '按画像估算',
    }[nutrition.value?.intake_source] || '')
)

function fmt(value, suffix = '') {
  return value === null || value === undefined ? '—' : value + suffix
}

async function loadDashboard(silent = false) {
  if (silent && refreshing) return
  refreshing = true
  if (!silent) loading.value = true
  try {
    const res = await http.get('/api/dashboard.php')
    data.value = res.data
    if (res.data?.workout_window?.now_ts) {
      clockAnchor.value = {
        now: Number(res.data.workout_window.now_ts),
        local: Date.now(),
      }
    }
    error.value = ''
  } catch (e) {
    if (!silent) {
      error.value = e?.response?.data?.error || '加载失败，请刷新重试'
    }
  } finally {
    refreshing = false
    if (!silent) loading.value = false
  }
}

function handleVisibility() {
  if (document.visibilityState === 'visible') loadDashboard(true)
}

onMounted(async () => {
  if (window.matchMedia) {
    prefersReducedMotion.value = window.matchMedia('(prefers-reduced-motion: reduce)').matches
  }
  await loadDashboard(false)
  tickTimer = setInterval(() => {
    tick.value++
  }, 1000)
  refreshTimer = setInterval(() => loadDashboard(true), 60000)
  document.addEventListener('visibilitychange', handleVisibility)
})

onUnmounted(() => {
  if (tickTimer) clearInterval(tickTimer)
  if (refreshTimer) clearInterval(refreshTimer)
  document.removeEventListener('visibilitychange', handleVisibility)
})
</script>

<template>
  <div class="dash">
    <header class="dash-header">
      <div>
        <p class="hello">
          {{ data?.status || '待训练' }}<template v-if="streak.current > 0"> · 连续打卡 {{ streak.current }} 天</template>
        </p>
        <h1>{{ auth.user?.username || data?.user?.username || '健身者' }}</h1>
      </div>
      <div class="actions">
        <router-link class="ghost" :to="{ name: 'train' }">训练</router-link>
        <router-link class="ghost" :to="{ name: 'diet' }">饮食</router-link>
        <router-link class="ghost" :to="{ name: 'stats' }">统计</router-link>
        <router-link class="ghost" :to="{ name: 'profile' }">资料</router-link>
      </div>
    </header>

    <p v-if="loading" class="hint">加载中…</p>
    <p v-else-if="error" class="hint error">{{ error }}</p>

    <div v-else class="layout">
      <div class="main-col">
        <section class="section">
          <h2 class="section-title">健身</h2>
          <div class="stats">
            <router-link
              v-for="(s, idx) in stats"
              :key="s.type"
              class="stat-card"
              :to="{ name: 'attr', params: { type: s.type } }"
            >
              <div class="stat-main">
                <div class="stat-info">
                  <span class="stat-name" :style="{ color: s.color }">{{ s.name }}</span>
                  <span class="stat-level">等级 {{ s.level }}/4</span>
                </div>
                <div
                  class="ring"
                  :title="`${s.effective_xp}${s.next_threshold ? ' / ' + s.next_threshold : ' · 满级'} XP`"
                >
                  <svg class="ring-svg" viewBox="0 0 72 72" aria-hidden="true">
                    <defs>
                      <linearGradient
                        :id="`ringGrad-${s.type}`"
                        gradientUnits="userSpaceOnUse"
                        x1="0"
                        y1="0"
                        x2="72"
                        y2="72"
                      >
                        <stop offset="0%" :stop-color="s.color" />
                        <stop offset="50%" :stop-color="s.lightColor" />
                        <stop offset="100%" :stop-color="s.color" />
                        <animateTransform
                          v-if="!prefersReducedMotion"
                          attributeName="gradientTransform"
                          type="rotate"
                          from="0 36 36"
                          to="360 36 36"
                          dur="7s"
                          repeatCount="indefinite"
                        />
                      </linearGradient>
                    </defs>
                    <circle
                      class="ring-track"
                      cx="36"
                      cy="36"
                      :r="RING_R"
                      fill="none"
                      stroke="#2a2a35"
                      stroke-width="6"
                    />
                    <circle
                      class="ring-arc"
                      cx="36"
                      cy="36"
                      :r="RING_R"
                      fill="none"
                      :stroke="`url(#ringGrad-${s.type})`"
                      stroke-width="6"
                      stroke-linecap="round"
                      :stroke-dasharray="RING_C"
                      :stroke-dashoffset="ringDashOffset(s.progress)"
                    />
                  </svg>
                  <div class="ring-inner" :style="{ color: s.color }">{{ s.icon }}</div>
                </div>
              </div>

              <div v-if="s.type === 'strength' && liveWindow" class="window-box">
                <div class="window-head">
                  <span class="window-label">健身时段</span>
                  <span class="window-icon" :style="{ color: windowIconColor(liveWindow, s.color) }">
                    <svg
                      v-if="liveWindow.status === 'completed' || liveWindow.status === 'rest_done'"
                      viewBox="0 0 24 24"
                      width="14"
                      height="14"
                      fill="none"
                      stroke="currentColor"
                      stroke-width="2.4"
                      stroke-linecap="round"
                      stroke-linejoin="round"
                      aria-hidden="true"
                    >
                      <path d="M4 12.5l5 5L20 6.5" />
                    </svg>
                    <svg
                      v-else-if="liveWindow.status === 'missed'"
                      viewBox="0 0 24 24"
                      width="14"
                      height="14"
                      fill="none"
                      stroke="currentColor"
                      stroke-width="1.8"
                      stroke-linecap="round"
                      stroke-linejoin="round"
                      aria-hidden="true"
                    >
                      <circle cx="12" cy="12" r="9" />
                      <path d="M8.5 14.5c1-1.4 2.1-2 3.5-2s2.5.6 3.5 2" />
                      <path d="M8.5 9.5l1.5 1M15.5 9.5L14 10.5" />
                    </svg>
                    <svg
                      v-else
                      viewBox="0 0 24 24"
                      width="14"
                      height="14"
                      fill="none"
                      stroke="currentColor"
                      stroke-width="1.8"
                      stroke-linecap="round"
                      stroke-linejoin="round"
                      aria-hidden="true"
                    >
                      <path d="M6 3h12M6 21h12M7 3c0 5 5 6 5 9s-5 4-5 9M17 3c0 5-5 6-5 9s5 4 5 9" />
                    </svg>
                  </span>
                </div>
                <div class="window-bar" :class="{ broken: liveWindow.status === 'missed' }">
                  <template v-if="liveWindow.status === 'missed'">
                    <span
                      v-for="(w, i) in BROKEN_PIECES"
                      :key="i"
                      class="broken-piece"
                      :style="{ width: w + '%', backgroundColor: s.color }"
                    ></span>
                  </template>
                  <div
                    v-else
                    class="window-fill"
                    :class="{
                      'flow-right':
                        liveWindow.status === 'completed' ||
                        liveWindow.status === 'charging' ||
                        liveWindow.status === 'rest_done' ||
                        liveWindow.status === 'waiting',
                      'flow-left': liveWindow.status === 'ongoing',
                    }"
                    :style="{
                      width: liveWindow.progress + '%',
                      backgroundColor: windowFillColor(liveWindow, s.color),
                    }"
                  ></div>
                </div>
              </div>
            </router-link>
          </div>
        </section>

        <section class="section">
          <h2 class="section-title">身体 &amp; 营养</h2>
          <div class="info-card">
            <p class="info-label">运动型</p>
            <p class="info-value">
              {{ bodyType?.label || '待完善资料' }}
              <span v-if="bodyType?.label" class="sub">
                （肌肉{{ levelText[bodyType.muscle_level] }} · 体脂{{ fatLevelText[bodyType.fat_level] }}）
              </span>
            </p>
          </div>
          <div class="info-card">
            <p class="info-label">热量平衡</p>
            <p v-if="!nutrition || nutrition.intake_source === 'none'" class="info-value">尚未设置饮食画像</p>
            <template v-else-if="nutrition.balance_kcal !== null">
              <p class="info-value">
                {{ balanceLabel }} · 摄入 {{ nutrition.intake_kcal }} / 消耗 {{ metrics?.tdee_kcal }} kcal
              </p>
              <p class="info-sub">来源：{{ intakeSourceLabel }}</p>
            </template>
            <p v-else class="info-value">—</p>
          </div>
        </section>
      </div>

      <aside class="desktop-extra">
        <section class="section">
          <h2 class="section-title">进阶数据</h2>
          <div class="metrics">
            <div class="metric">
              <span class="metric-label">体重</span>
              <span class="metric-value">{{ fmt(metrics?.weight_kg, ' kg') }}</span>
            </div>
            <div class="metric">
              <span class="metric-label">年龄</span>
              <span class="metric-value">{{ fmt(metrics?.age) }}</span>
            </div>
            <div class="metric">
              <span class="metric-label">BMI</span>
              <span class="metric-value">{{ fmt(metrics?.bmi) }}</span>
            </div>
            <div class="metric">
              <span class="metric-label">体脂率{{ metrics?.body_fat_source === 'measured' ? '（实测）' : '' }}</span>
              <span class="metric-value">{{ fmt(metrics?.body_fat_pct, '%') }}</span>
            </div>
            <div class="metric">
              <span class="metric-label">体脂等级</span>
              <span class="metric-value">{{ metrics?.fat_level ? fatLevelText[metrics.fat_level] : '—' }}</span>
            </div>
            <div class="metric">
              <span class="metric-label">基础代谢</span>
              <span class="metric-value">{{ fmt(metrics?.bmr_kcal, ' kcal') }}</span>
            </div>
            <div class="metric">
              <span class="metric-label">每日消耗</span>
              <span class="metric-value">{{ fmt(metrics?.tdee_kcal, ' kcal') }}</span>
            </div>
          </div>
        </section>

        <section class="section">
          <h2 class="section-title">今日概览</h2>
          <div class="metrics">
            <div class="metric">
              <span class="metric-label">训练</span>
              <span class="metric-value">{{ today.count }} 次 · {{ today.minutes }} 分钟</span>
            </div>
            <div class="metric">
              <span class="metric-label">消耗</span>
              <span class="metric-value">{{ today.kcal }} kcal</span>
            </div>
            <div class="metric">
              <span class="metric-label">摄入</span>
              <span class="metric-value">
                {{
                  nutrition && nutrition.intake_kcal !== null
                    ? (nutrition.intake_source === 'estimated' ? '≈ ' : '') + nutrition.intake_kcal + ' kcal'
                    : '—'
                }}
              </span>
            </div>
          </div>
        </section>
      </aside>
    </div>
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
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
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
  flex-wrap: wrap;
  justify-content: flex-end;
  flex: 1;
  min-width: 0;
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

.hint {
  color: var(--muted);
  font-size: 13px;
}

.hint.error {
  color: var(--danger);
}

.layout {
  display: block;
}

.desktop-extra {
  display: none;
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
  flex-direction: column;
  gap: 16px;
  background: var(--card);
  border: 1px solid var(--card-border);
  border-radius: var(--radius);
  padding: 22px;
  text-decoration: none;
  color: inherit;
  cursor: pointer;
}

.stat-main {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
}

.stat-card:hover {
  border-color: rgba(255, 255, 255, 0.18);
}

.window-box {
  background: var(--bg-soft);
  border-radius: 12px;
  padding: 12px 14px 14px;
}

.window-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 10px;
}

.window-label {
  font-size: 13px;
  color: var(--muted);
}

.window-icon {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  line-height: 1;
}

.window-bar {
  height: 10px;
  border-radius: 999px;
  background: #2a2a35;
  overflow: hidden;
}

.window-fill {
  height: 100%;
  border-radius: 999px;
  transition: width 1s linear;
  background-image: repeating-linear-gradient(
    90deg,
    rgba(255, 255, 255, 0.22) 0 8px,
    rgba(255, 255, 255, 0) 8px 16px
  );
  background-size: 16px 100%;
  background-repeat: repeat-x;
}

/* 恢复中（已完成今日训练）：条纹向右流动 */
.window-fill.flow-right {
  animation: flow-right 1.2s linear infinite;
}

/* 健身时段内还没练：条纹向左流动 */
.window-fill.flow-left {
  animation: flow-left 1.2s linear infinite;
}

/* 未完成：破碎的进度条 */
.window-bar.broken {
  display: flex;
  align-items: center;
  gap: 4px;
  background: transparent;
  overflow: visible;
}

.broken-piece {
  display: block;
  height: 10px;
  border-radius: 2px;
  opacity: 0.75;
  clip-path: polygon(0 0, 100% 0, 92% 42%, 100% 100%, 0 100%, 7% 58%);
}

.window-bar.broken .broken-piece:nth-child(even) {
  clip-path: polygon(6% 0, 100% 0, 94% 55%, 100% 100%, 0 100%, 8% 45%);
}

@keyframes flow-right {
  from {
    background-position: 0 0;
  }
  to {
    background-position: 16px 0;
  }
}

@keyframes flow-left {
  from {
    background-position: 0 0;
  }
  to {
    background-position: -16px 0;
  }
}

@media (prefers-reduced-motion: reduce) {
  .window-fill {
    animation: none;
  }
}

.stat-info {
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.stat-name {
  font-size: 18px;
  font-weight: 700;
}

.stat-level {
  font-size: 13px;
  color: var(--muted);
}

.ring {
  position: relative;
  width: 72px;
  height: 72px;
  flex-shrink: 0;
}

.ring-svg {
  width: 100%;
  height: 100%;
  display: block;
  transform: rotate(-90deg);
}

.ring-arc {
  transition: stroke-dashoffset 0.3s ease;
}

.ring-inner {
  position: absolute;
  inset: 0;
  margin: auto;
  width: 54px;
  height: 54px;
  border-radius: 50%;
  background: var(--card);
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 22px;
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

.info-value .sub {
  font-size: 12px;
  color: var(--muted);
}

.info-sub {
  margin: 4px 0 0;
  font-size: 12px;
  color: var(--muted);
}

.metrics {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}

.metric {
  background: var(--card);
  border: 1px solid var(--card-border);
  border-radius: 12px;
  padding: 12px 14px;
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.metric-label {
  font-size: 12px;
  color: var(--muted);
}

.metric-value {
  font-size: 17px;
  font-weight: 600;
}

@media (max-width: 430px) {
  .ghost,
  .logout {
    padding: 7px 10px;
    font-size: 12px;
  }

  .dash-header h1 {
    font-size: 20px;
  }
}

@media (min-width: 900px) {
  .dash {
    max-width: 1040px;
    padding: 40px 32px 64px;
  }

  .layout {
    display: grid;
    grid-template-columns: minmax(0, 1.15fr) minmax(0, 0.85fr);
    gap: 28px;
    align-items: start;
  }

  .desktop-extra {
    display: block;
  }

  .stat-card {
    padding: 26px 28px;
  }

  .stat-name {
    font-size: 20px;
  }

  .ring {
    width: 84px;
    height: 84px;
  }

  .ring-inner {
    width: 62px;
    height: 62px;
    font-size: 26px;
  }
}
</style>
