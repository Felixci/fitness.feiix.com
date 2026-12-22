<script setup>
import { ref, computed, watch, onMounted, onUnmounted } from 'vue'
import http from '../api/http'
import { auth } from '../stores/auth'
import LineChart from '../components/LineChart.vue'
import BarChart from '../components/BarChart.vue'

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

const levelText = { low: '低', medium: '中', high: '高' }
const fatLevelText = { low: '低', medium: '中', high: '高' }
const userInitial = computed(() => {
  const name = String(auth.user?.username || data.value?.user?.username || '健')
  return name.slice(0, 1).toUpperCase()
})
const avatarUrl = computed(() => auth.user?.avatar || data.value?.user?.avatar || '')

const stats = computed(() => {
  if (!data.value) return []
  return data.value.attributes.map((a) => ({
    ...a,
    ...meta[a.type],
  }))
})

const metrics = computed(() => data.value?.metrics || null)
const bodyType = computed(() => data.value?.body_type || null)
const today = computed(() => data.value?.today || { count: 0, minutes: 0, kcal: 0, in_window: false })
const streak = computed(() => data.value?.streak || { current: 0, last_date: null })
const nutrition = computed(() => data.value?.nutrition || null)
const workoutWindow = computed(() => data.value?.workout_window || null)
const energy = computed(() => data.value?.energy || null)

// ===== 桌面端专用：近 7 天统计图表（手机端不请求、不渲染） =====
const isDesktop = ref(false)
let desktopMediaQuery = null
const statsData = ref(null)
const statsLoading = ref(false)
const statsLoaded = ref(false)
const statsError = ref('')
const statsMode = ref('weight')
const statSeries = computed(() => statsData.value?.series || [])
const statLabels = computed(() => statSeries.value.map((s) => s.date))
const statWeightValues = computed(() => statSeries.value.map((s) => s.weight_kg))
const statKcalValues = computed(() => statSeries.value.map((s) => s.training_kcal))
const statSummary = computed(() => statsData.value?.summary || {})

async function loadDesktopStats() {
  if (statsLoading.value || statsLoaded.value) return
  statsLoading.value = true
  statsError.value = ''
  try {
    const res = await http.get('/api/stats.php?days=7')
    statsData.value = res.data
    statsLoaded.value = true
  } catch (e) {
    statsError.value = e?.response?.data?.error || '统计加载失败'
  } finally {
    statsLoading.value = false
  }
}

function updateDesktop() {
  isDesktop.value = desktopMediaQuery ? desktopMediaQuery.matches : false
  if (isDesktop.value) loadDesktopStats()
}

// 服务端时间锚点：用服务端 now_ts + 本地经过时间，避免客户端时钟/时区偏差
const clockAnchor = ref(null)
const tick = ref(0)
let tickTimer = null
let boundaryTimer = null
let refreshTimer = null
let refreshing = false

const EXCITED_SECONDS = 4 * 3600
const DYNAMIC_STATUSES = ['ongoing', 'charging']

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
    // 时段结束未完成：4 小时内显示「已错过」，之后向下一非休息工作日时段开始充能
    const missChargeStart = w.end_ts + EXCITED_SECONDS
    if (now <= missChargeStart) {
      return { ...w, status: 'missed', progress: 0, completed: false }
    }
    const nextStart = w.next_start_ts ? Number(w.next_start_ts) : null
    if (nextStart && nextStart > missChargeStart) {
      if (now < nextStart) {
        const pct = ((now - missChargeStart) / (nextStart - missChargeStart)) * 100
        return {
          ...w,
          status: 'charging',
          progress: Math.round(Math.max(0, Math.min(100, pct)) * 100) / 100,
          completed: false,
        }
      }
      return { ...w, status: 'waiting', progress: 0, completed: false }
    }
    return { ...w, status: 'missed', progress: 0, completed: false }
  }
  return w
})

function windowIconColor(w, color) {
  if (w.status === 'completed') return color
  return 'var(--muted)'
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

function currentServerNow() {
  const anchor = clockAnchor.value
  return anchor ? anchor.now + (Date.now() - anchor.local) / 1000 : Date.now() / 1000
}

function clearLiveTimers() {
  if (tickTimer) {
    clearInterval(tickTimer)
    tickTimer = null
  }
  if (boundaryTimer) {
    clearTimeout(boundaryTimer)
    boundaryTimer = null
  }
}

// 定时器按状态调度：仅动态状态（开放中/充能中）每秒刷新；静态状态只在下一个
// 状态边界触发一次重算或静默同步；页面不可见时全部暂停，避免后台轮询消耗服务器。
function scheduleTicker() {
  clearLiveTimers()
  if (document.visibilityState === 'hidden') return
  const w = liveWindow.value
  if (!w) return

  if (DYNAMIC_STATUSES.includes(w.status)) {
    tickTimer = setInterval(() => {
      tick.value++
    }, 1000)
    return
  }

  const now = currentServerNow()
  let at = null
  let needRefresh = false
  if (w.status === 'completed' && w.done_at_ts) {
    at = Number(w.done_at_ts) + EXCITED_SECONDS
  } else if (w.status === 'missed' && w.end_ts) {
    // 已错过 4 小时后进入充能
    at = Number(w.end_ts) + EXCITED_SECONDS
  } else if (w.status === 'waiting') {
    if (w.next_start_ts && (w.day_completed || !w.start_ts || now >= Number(w.start_ts))) {
      at = Number(w.next_start_ts)
      needRefresh = true
    } else if (w.start_ts) {
      at = Number(w.start_ts)
    }
  }

  if (at === null) {
    if (w.status === 'rest_done' || w.status === 'missed' || w.status === 'waiting') {
      // 跨天/跨周末切换交给本地 0 点后的静默同步
      const midnight = new Date()
      midnight.setHours(24, 0, 0, 0)
      boundaryTimer = setTimeout(() => {
        if (document.visibilityState !== 'hidden') {
          loadDashboard(true).then(scheduleTicker)
        }
      }, midnight.getTime() - Date.now() + 1000)
    }
    return
  }

  const delayMs = Math.max(1000, (at - now) * 1000 + 50)
  boundaryTimer = setTimeout(() => {
    if (needRefresh) {
      loadDashboard(true).then(scheduleTicker)
    } else {
      tick.value++
      scheduleTicker()
    }
  }, delayMs)
}

function handleVisibility() {
  if (document.visibilityState === 'visible') {
    loadDashboard(true).then(scheduleTicker)
  } else {
    scheduleTicker()
  }
}

watch(
  () => liveWindow.value?.status,
  () => scheduleTicker()
)

onMounted(async () => {
  desktopMediaQuery = window.matchMedia('(min-width: 900px)')
  updateDesktop()
  desktopMediaQuery.addEventListener('change', updateDesktop)
  await loadDashboard(false)
  scheduleTicker()
  refreshTimer = setInterval(() => {
    if (document.visibilityState === 'hidden') return
    loadDashboard(true)
  }, 60000)
  document.addEventListener('visibilitychange', handleVisibility)
})

onUnmounted(() => {
  clearLiveTimers()
  if (refreshTimer) clearInterval(refreshTimer)
  if (desktopMediaQuery) desktopMediaQuery.removeEventListener('change', updateDesktop)
  document.removeEventListener('visibilitychange', handleVisibility)
})
</script>

<template>
  <div class="dash">
    <header class="dash-header">
      <div class="who">
        <h1>{{ auth.user?.username || data?.user?.username || '健身者' }}</h1>
        <p class="hello">
          {{ data?.status || '待训练' }}<template v-if="streak.current > 0"> · 连续打卡 {{ streak.current }} 天</template>
        </p>
      </div>
      <router-link class="avatar" :to="{ name: 'avatar' }" aria-label="头像">
        <span class="avatar-fallback">{{ userInitial }}</span>
        <img v-if="avatarUrl" :src="avatarUrl" alt="头像" />
      </router-link>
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
                      :stroke="s.color"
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
                  <span class="window-right">
                    <span class="window-status" v-if="liveWindow.status === 'completed'" :style="{ color: s.color }">
                      已完成
                    </span>
                    <span class="window-status" v-else-if="liveWindow.status === 'rest_done'">休息日</span>
                    <span class="window-status" v-else-if="liveWindow.status === 'missed'">已错过</span>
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
                        width="18"
                        height="18"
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
                  </span>
                </div>
                <div class="window-bar">
                  <div
                    class="window-fill"
                    :class="{
                      'flow-right':
                        liveWindow.status === 'charging' || liveWindow.status === 'waiting',
                      'flow-left': liveWindow.status === 'ongoing',
                    }"
                    :style="{
                      width: liveWindow.progress + '%',
                      backgroundColor: s.color,
                    }"
                  ></div>
                </div>
              </div>
            </router-link>
          </div>
        </section>

        <section class="section">
          <h2 class="section-title">身体 &amp; 营养</h2>
          <div class="info-grid">
            <router-link class="info-card info-link" :to="{ name: 'guide-body' }">
              <div class="info-main">
                <p class="info-label">运动型</p>
                <p class="info-value">
                  {{ bodyType?.label || '待完善资料' }}
                  <span v-if="bodyType?.label" class="sub">
                    （肌肉{{ levelText[bodyType.muscle_level] }} · 体脂{{ fatLevelText[bodyType.fat_level] }}）
                  </span>
                </p>
              </div>
            </router-link>
            <router-link class="info-card info-link" :to="{ name: 'guide-energy' }">
              <div class="info-main">
                <p class="info-label">热量平衡</p>
                <p v-if="!nutrition || nutrition.intake_source === 'none'" class="info-value">尚未记录今日饮食</p>
                <template v-else-if="nutrition.balance_kcal !== null">
                  <p class="info-value">
                    {{ balanceLabel }} · 摄入 {{ nutrition.intake_kcal }} / 消耗 {{ energy?.total_kcal ?? metrics?.tdee_kcal }} kcal
                  </p>
                  <p class="info-sub">来源：{{ intakeSourceLabel }}</p>
                  <p v-if="energy && energy.base_kcal !== null" class="info-sub">
                    今日消耗 = 基础 {{ energy.base_kcal }} + 运动 {{ energy.exercise_kcal }} kcal
                  </p>
                </template>
                <p v-else class="info-value">—</p>
              </div>
            </router-link>
          </div>
        </section>
      </div>

      <aside class="desktop-extra">
        <section class="section">
          <h2 class="section-title">进阶数据</h2>
          <div class="metrics metrics-adv">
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
              <span class="metric-label">今日总消耗</span>
              <span class="metric-value">{{ fmt(energy?.total_kcal ?? metrics?.tdee_kcal, ' kcal') }}</span>
              <span v-if="energy && energy.base_kcal !== null" class="metric-sub">
                基础 {{ energy.base_kcal }} + 运动 {{ energy.exercise_kcal }}
              </span>
            </div>
          </div>
        </section>

        <section class="section">
          <h2 class="section-title">今日概览</h2>
          <div class="metrics metrics-today">
            <div class="metric">
              <span class="metric-label">训练</span>
              <span class="metric-value">{{ today.count }} 次 · {{ today.minutes }} 分钟</span>
            </div>
            <div class="metric">
              <span class="metric-label">运动消耗</span>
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

        <section v-if="isDesktop" class="section desktop-stats">
          <div class="section-head">
            <h2 class="section-title">近 7 天统计</h2>
            <router-link class="section-link" :to="{ name: 'stats' }">全部统计 →</router-link>
          </div>
          <div class="chart-card">
            <div class="chart-head">
              <div class="chart-tabs">
                <button
                  :class="['chart-tab', { active: statsMode === 'weight' }]"
                  type="button"
                  @click="statsMode = 'weight'"
                >
                  体重
                </button>
                <button
                  :class="['chart-tab', { active: statsMode === 'kcal' }]"
                  type="button"
                  @click="statsMode = 'kcal'"
                >
                  训练消耗
                </button>
              </div>
              <span
                v-if="statsMode === 'weight' && statSummary.weight_change !== null && statSummary.weight_change !== undefined"
                class="chart-meta"
              >
                较 7 天前 {{ statSummary.weight_change > 0 ? '+' : '' }}{{ statSummary.weight_change }} kg
              </span>
              <span v-else-if="statsMode === 'kcal'" class="chart-meta">
                {{ statSummary.workouts || 0 }} 次 · {{ statSummary.training_kcal || 0 }} kcal
              </span>
            </div>
            <p v-if="statsError" class="chart-hint error">{{ statsError }}</p>
            <p v-else-if="!statsLoaded" class="chart-hint">加载中…</p>
            <LineChart
              v-else-if="statsMode === 'weight'"
              :values="statWeightValues"
              :labels="statLabels"
              color="#ef7aa8"
              unit="kg"
            />
            <BarChart
              v-else
              :values="statKcalValues"
              :labels="statLabels"
              positive-color="#a07cf5"
              negative-color="#a07cf5"
            />
          </div>
        </section>
      </aside>
    </div>

    <nav class="bottom-nav" aria-label="主导航">
      <router-link class="ghost" :to="{ name: 'train' }">
        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <rect x="2" y="9" width="3" height="6" rx="1" />
          <rect x="6" y="6.5" width="3" height="11" rx="1" />
          <rect x="15" y="6.5" width="3" height="11" rx="1" />
          <rect x="19" y="9" width="3" height="6" rx="1" />
          <path d="M9 12h6" />
        </svg>
        训练
      </router-link>
      <router-link class="ghost" :to="{ name: 'diet' }">
        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M3 11h18" />
          <path d="M5 11a7 7 0 0 0 14 0" />
          <path d="M8 21h8" />
          <path d="M9 7c0-1.2.8-1.6.8-3M13.2 7c0-1.2.8-1.6.8-3" />
        </svg>
        饮食
      </router-link>
      <router-link class="ghost" :to="{ name: 'stats' }">
        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <path d="M3 20h18" />
          <path d="M6.5 20v-6" />
          <path d="M12 20V6" />
          <path d="M17.5 20V11" />
        </svg>
        统计
      </router-link>
      <router-link class="ghost" :to="{ name: 'profile' }">
        <svg class="nav-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <circle cx="12" cy="8" r="4" />
          <path d="M4 21a8 8 0 0 1 16 0" />
        </svg>
        资料
      </router-link>
    </nav>
  </div>
</template>

<style scoped>
.dash {
  max-width: 600px;
  margin: 0 auto;
  padding: 24px 16px 48px;
}

.dash-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 22px;
}

.who {
  min-width: 0;
}

.hello {
  margin: 4px 0 0;
  color: var(--teal);
  font-size: 13px;
}

.dash-header h1 {
  margin: 0;
  font-size: 22px;
  line-height: 1.2;
}

.avatar {
  position: relative;
  width: 44px;
  height: 44px;
  flex-shrink: 0;
  border-radius: 50%;
  overflow: hidden;
  background: linear-gradient(135deg, #ef7aa8, #a07cf5);
  color: #fff;
  font-size: 18px;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
  text-decoration: none;
  border: none;
  box-shadow: none;
  padding: 0;
  cursor: pointer;
}

.avatar-fallback {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
}

.avatar img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.avatar:active {
  transform: scale(0.96);
}

/* 底部选项栏（原按钮样式） */
.bottom-nav {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
  margin-top: 28px;
}

.ghost {
  background: var(--card);
  border: 1px solid var(--card-border);
  color: var(--muted);
  padding: 9px 16px;
  border-radius: 10px;
  font-size: 13px;
  cursor: pointer;
  text-decoration: none;
  flex: 1;
  text-align: center;
}

.ghost:hover {
  color: var(--text);
}

.nav-icon {
  display: none;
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

.window-right {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  min-height: 18px;
}

.window-status {
  font-size: 12px;
  color: var(--muted);
  line-height: 1;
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
  position: relative;
  height: 100%;
  border-radius: 999px;
  transition: width 1s linear;
  background-color: currentColor;
  overflow: hidden;
}

/* 有动画状态：同色系方向脉冲（柔和高光缓慢流过，无条纹） */
.window-fill.flow-right::after,
.window-fill.flow-left::after {
  content: '';
  position: absolute;
  top: 0;
  bottom: 0;
  left: 0;
  width: 55%;
  border-radius: 999px;
  background: linear-gradient(
    90deg,
    rgba(255, 255, 255, 0) 0%,
    rgba(255, 255, 255, 0.3) 50%,
    rgba(255, 255, 255, 0) 100%
  );
  pointer-events: none;
}

.window-fill.flow-right::after {
  animation: pulse-right 3s ease-in-out infinite;
}

.window-fill.flow-left::after {
  animation: pulse-left 3s ease-in-out infinite;
}

@keyframes pulse-right {
  from {
    transform: translateX(-110%);
  }
  to {
    transform: translateX(185%);
  }
}

@keyframes pulse-left {
  from {
    transform: translateX(185%);
  }
  to {
    transform: translateX(-110%);
  }
}

@media (prefers-reduced-motion: reduce) {
  .window-fill,
  .window-fill::after {
    animation: none !important;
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

.info-link {
  display: flex;
  align-items: center;
  text-decoration: none;
  color: inherit;
  cursor: pointer;
  transition: border-color 0.2s ease;
}

.info-link:hover {
  border-color: rgba(255, 255, 255, 0.18);
}

.info-main {
  min-width: 0;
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

.metric-sub {
  font-size: 11px;
  color: var(--muted);
  line-height: 1.4;
}

@media (max-width: 430px) {
  .dash-header h1 {
    font-size: 20px;
  }
}

@media (min-width: 900px) {
  .dash {
    max-width: 1360px;
    padding: 36px 40px 56px;
  }

  .dash-header {
    margin-bottom: 26px;
    padding-bottom: 20px;
    border-bottom: 1px solid rgba(255, 255, 255, 0.06);
  }

  .dash-header h1 {
    font-size: 26px;
  }

  .hello {
    margin-top: 6px;
    font-size: 14px;
  }

  .avatar {
    width: 48px;
    height: 48px;
    font-size: 19px;
  }

  .layout {
    display: grid;
    grid-template-columns: minmax(0, 1.12fr) minmax(0, 0.88fr);
    gap: 32px;
    align-items: stretch;
  }

  .desktop-extra {
    display: flex;
    flex-direction: column;
  }

  /* 左右两栏等高：左栏把多余高度均匀分给三张属性卡，底部与右栏对齐不留空 */
  .main-col {
    display: flex;
    flex-direction: column;
  }

  .main-col > .section {
    display: flex;
    flex-direction: column;
  }

  .main-col > .section:first-child {
    flex: 1 1 auto;
  }

  .main-col .stats {
    flex: 1 1 auto;
  }

  .main-col .stat-card {
    flex: 1 1 auto;
    justify-content: center;
  }

  .main-col .section:first-child .stat-card {
    min-height: 150px;
  }

  .desktop-stats {
    flex: 1 1 auto;
    display: flex;
    flex-direction: column;
  }

  .desktop-stats .chart-card {
    flex: 1 1 auto;
    display: flex;
    flex-direction: column;
    justify-content: center;
  }

  .section {
    margin-bottom: 24px;
  }

  .section-title {
    font-size: 12px;
    letter-spacing: 1.5px;
  }

  .stat-card {
    padding: 24px 28px;
    border-radius: 18px;
    background: linear-gradient(180deg, rgba(255, 255, 255, 0.02), transparent 45%), var(--card);
    transition: border-color 0.2s ease;
  }

  .stat-card:hover {
    border-color: rgba(255, 255, 255, 0.22);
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

  .info-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
  }

  .info-grid .info-card {
    margin-bottom: 0;
    min-height: 80px;
    padding: 18px 20px;
    border-radius: 14px;
    background: linear-gradient(180deg, rgba(255, 255, 255, 0.02), transparent 45%), var(--card);
    display: flex;
    flex-direction: column;
    justify-content: center;
  }

  .info-grid .info-link {
    flex-direction: row;
    align-items: center;
  }

  .metrics-adv {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 12px;
  }

  .metrics-adv .metric {
    padding: 14px 16px;
    border-radius: 14px;
  }

  .metrics-adv .metric:last-child:nth-child(odd) {
    grid-column: 1 / -1;
    flex-direction: row;
    align-items: center;
    justify-content: space-between;
  }

  .metrics-today {
    grid-template-columns: repeat(3, minmax(0, 1fr));
    gap: 12px;
  }

  .metrics-today .metric {
    padding: 14px 16px;
    border-radius: 14px;
  }

  .metric-value {
    font-variant-numeric: tabular-nums;
  }

  .section-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    margin-bottom: 12px;
  }

  .section-head .section-title {
    margin: 0;
  }

  .section-link {
    color: var(--muted);
    font-size: 12px;
    text-decoration: none;
  }

  .section-link:hover {
    color: var(--text);
  }

  .chart-card {
    background: var(--card);
    border: 1px solid var(--card-border);
    border-radius: 16px;
    padding: 16px 18px 14px;
  }

  .chart-head {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 8px;
  }

  .chart-tabs {
    display: inline-flex;
    gap: 2px;
    padding: 3px;
    border-radius: 9px;
    background: var(--bg-soft);
  }

  .chart-tab {
    border: 0;
    background: none;
    color: var(--muted);
    font-family: inherit;
    font-size: 12px;
    padding: 4px 10px;
    border-radius: 7px;
    cursor: pointer;
  }

  .chart-tab.active {
    background: var(--card-border);
    color: var(--text);
  }

  .chart-meta {
    font-size: 12px;
    color: var(--muted);
    white-space: nowrap;
  }

  .chart-hint {
    margin: 48px 0;
    text-align: center;
    font-size: 13px;
    color: var(--muted);
  }

  .chart-hint.error {
    color: var(--danger);
  }

  .bottom-nav {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 12px;
    margin-top: 28px;
  }

  .ghost {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    padding: 13px 16px;
    border-radius: 14px;
    font-size: 14px;
    background: var(--card);
    transition: border-color 0.2s ease, background 0.2s ease;
  }

  .ghost:hover {
    color: var(--text);
    border-color: rgba(255, 255, 255, 0.2);
    background: var(--bg-soft);
  }

  .nav-icon {
    display: inline-block;
    width: 17px;
    height: 17px;
    flex-shrink: 0;
  }
}
</style>
