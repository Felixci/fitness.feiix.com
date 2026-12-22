<script setup>
import { ref, computed, onMounted } from 'vue'
import http from '../api/http'

const SLOT_ORDER = ['breakfast', 'lunch', 'dinner', 'snack']
const SLOT_LABELS = { breakfast: '早餐', lunch: '午餐', dinner: '晚餐', snack: '加餐' }
const WEEKDAYS = ['一', '二', '三', '四', '五', '六', '日']
const STATUS_COLORS = { deficit: '#57d6b0', balanced: '#a07cf5', surplus: '#f0b45a', neutral: '#3a3a4a' }

function localDateStr(d = new Date()) {
  const m = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')
  return `${d.getFullYear()}-${m}-${day}`
}

function currentMonthStr() {
  const d = new Date()
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
}

const todayStr = localDateStr()
const month = ref(currentMonthStr())
const days = ref({})
const baseKcal = ref(null)
const progress = ref(null)
const loading = ref(true)
const error = ref('')
const detailError = ref('')
const selectedDate = ref('')

const isCurrentMonth = computed(() => month.value === currentMonthStr())
const monthLabel = computed(() => {
  const [y, m] = month.value.split('-').map(Number)
  return `${y}年${m}月`
})

async function loadMonth() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await http.get(`/api/meals.php?month=${month.value}`)
    days.value = data.days || {}
    const base = data.base_expenditure_kcal !== undefined ? data.base_expenditure_kcal : data.tdee_kcal
    baseKcal.value = base === undefined ? null : base
    if (selectedDate.value && !days.value[selectedDate.value]) {
      selectedDate.value = ''
    }
  } catch (e) {
    error.value = e?.response?.data?.error || '加载失败，请刷新重试'
  } finally {
    loading.value = false
  }
}

async function loadProgress() {
  try {
    const { data } = await http.get('/api/diet-profile.php')
    progress.value = {
      unlocked: !!data.unlocked,
      ai_days: Number(data.ai_days) || 0,
      required_days: Number(data.required_days) || 7,
    }
  } catch {
    progress.value = null
  }
}

function shiftMonth(delta) {
  const [y, m] = month.value.split('-').map(Number)
  const d = new Date(y, m - 1 + delta, 1)
  month.value = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
  selectedDate.value = ''
  detailError.value = ''
  loadMonth()
}

function backToCurrentMonth() {
  if (isCurrentMonth.value) return
  month.value = currentMonthStr()
  selectedDate.value = ''
  detailError.value = ''
  loadMonth()
}

function balanceOf(kcal, tdee) {
  if (kcal === null || kcal === undefined) return null
  if (tdee === null || tdee === undefined) return null
  const diff = kcal - tdee
  if (diff < -200) return { status: 'deficit', label: '赤字', diff }
  if (diff > 200) return { status: 'surplus', label: '过剩', diff }
  return { status: 'balanced', label: '平衡', diff }
}

function dayStyle(cell) {
  if (!cell.info) return {}
  const status = balanceOf(cell.info.kcal, cell.info.tdee_kcal)?.status || 'neutral'
  return { background: STATUS_COLORS[status] || STATUS_COLORS.neutral }
}

const calendarCells = computed(() => {
  const [y, m] = month.value.split('-').map(Number)
  const firstWeekday = (new Date(y, m - 1, 1).getDay() + 6) % 7 // 周一 = 0
  const totalDays = new Date(y, m, 0).getDate()
  const cells = []
  for (let i = 0; i < firstWeekday; i++) {
    cells.push({ key: `blank-${i}`, blank: true })
  }
  for (let d = 1; d <= totalDays; d++) {
    const date = `${month.value}-${String(d).padStart(2, '0')}`
    const info = days.value[date] || null
    cells.push({
      key: date,
      blank: false,
      day: d,
      date,
      info,
      isToday: date === todayStr,
      isFuture: date > todayStr,
    })
  }
  return cells
})

function selectDay(cell) {
  if (cell.blank || cell.isFuture || !cell.info) return
  selectedDate.value = selectedDate.value === cell.date ? '' : cell.date
  detailError.value = ''
}

const selectedDay = computed(() =>
  selectedDate.value ? days.value[selectedDate.value] || null : null
)

const selectedDateLabel = computed(() => {
  if (!selectedDate.value) return ''
  const [y, m, d] = selectedDate.value.split('-').map(Number)
  const wd = ['周日', '周一', '周二', '周三', '周四', '周五', '周六'][
    new Date(y, m - 1, d).getDay()
  ]
  return `${y}年${String(m).padStart(2, '0')}-${String(d).padStart(2, '0')} ${wd}`
})

const selectedBalance = computed(() =>
  selectedDay.value ? balanceOf(selectedDay.value.kcal, selectedDay.value.tdee_kcal) : null
)

const selectedGroups = computed(() => {
  const day = selectedDay.value
  if (!day) return []
  const groups = []
  for (const key of SLOT_ORDER) {
    const items = day.meals.filter((m) => m.slot === key)
    if (items.length) groups.push({ key, label: SLOT_LABELS[key], items })
  }
  const other = day.meals.filter((m) => !SLOT_ORDER.includes(m.slot))
  if (other.length) groups.push({ key: 'other', label: '其他', items: other })
  return groups
})

async function removeMeal(id) {
  if (!window.confirm('删除这条饮食记录？删除后当天热量汇总会相应减少。')) return
  detailError.value = ''
  try {
    await http.delete(`/api/meals.php?id=${id}`)
    await Promise.all([loadMonth(), loadProgress()])
  } catch (e) {
    detailError.value = e?.response?.data?.error || '删除失败，请重试'
  }
}

function fmtTime(value) {
  return String(value || '').slice(11, 16)
}

onMounted(() => {
  loadMonth()
  loadProgress()
})
</script>

<template>
  <div class="diet-history">
    <header class="page-header">
      <router-link class="back" :to="{ name: 'dashboard' }">← 返回</router-link>
      <h1>饮食历史</h1>
    </header>

    <div class="top-actions">
      <router-link class="action-btn primary" :to="{ name: 'diet-ai' }">AI 记录饮食 →</router-link>
      <router-link class="action-btn" :to="{ name: 'diet-profile' }">
        个人画像
        <span v-if="progress" class="progress-badge">
          {{ progress.unlocked ? '已解锁' : `${progress.ai_days}/${progress.required_days} 天` }}
        </span>
      </router-link>
    </div>

    <section class="card calendar-card">
      <div class="month-nav">
        <button class="nav-btn" type="button" aria-label="上个月" @click="shiftMonth(-1)">‹</button>
        <div class="month-title">
          <strong>{{ monthLabel }}</strong>
          <button v-if="!isCurrentMonth" class="today-btn" type="button" @click="backToCurrentMonth">
            回到本月
          </button>
        </div>
        <button class="nav-btn" type="button" aria-label="下个月" @click="shiftMonth(1)">›</button>
      </div>

      <div class="week-head">
        <span v-for="w in WEEKDAYS" :key="w">{{ w }}</span>
      </div>

      <p v-if="loading" class="hint">加载中…</p>
      <div v-else class="calendar-grid">
        <template v-for="cell in calendarCells" :key="cell.key">
          <div v-if="cell.blank" class="day-cell blank"></div>
          <button
            v-else
            type="button"
            :class="[
              'day-cell',
              {
                today: cell.isToday,
                future: cell.isFuture,
                recorded: !!cell.info,
                selected: selectedDate === cell.date,
              },
            ]"
            :disabled="cell.isFuture || !cell.info"
            @click="selectDay(cell)"
          >
            <span class="day-num" :style="dayStyle(cell)">{{ cell.day }}</span>
          </button>
        </template>
      </div>

      <p v-if="!loading && !error && !Object.keys(days).length" class="hint empty">
        本月暂无饮食记录。
      </p>

      <div class="legend">
        <span class="legend-item">
          <i class="legend-dot" :style="{ background: STATUS_COLORS.deficit }"></i>赤字
        </span>
        <span class="legend-item">
          <i class="legend-dot" :style="{ background: STATUS_COLORS.balanced }"></i>平衡
        </span>
        <span class="legend-item">
          <i class="legend-dot" :style="{ background: STATUS_COLORS.surplus }"></i>过剩
        </span>
        <span class="legend-tip">
          颜色 = 当日已记录摄入相对当日总消耗（基础 + 运动，±200 kcal 内为平衡）；仅显示已记录日期，点击查看当天明细
        </span>
      </div>

      <p v-if="error" class="hint error">{{ error }}</p>
    </section>

    <section v-if="selectedDay" class="card detail-card">
      <div class="detail-head">
        <p class="card-title">{{ selectedDateLabel }} · 饮食明细</p>
        <span v-if="selectedBalance" :class="['status-badge', selectedBalance.status]">
          {{ selectedBalance.label }}
        </span>
      </div>

      <div class="summary-row">
        <div class="summary-item">
          <span>摄入</span>
          <strong>{{ selectedDay.kcal }} kcal</strong>
        </div>
        <div class="summary-item">
          <span>蛋白质</span>
          <strong>{{ selectedDay.protein_g }} g</strong>
        </div>
        <div class="summary-item">
          <span>当日总消耗</span>
          <strong>{{ selectedDay.tdee_kcal !== null && selectedDay.tdee_kcal !== undefined ? selectedDay.tdee_kcal + ' kcal' : '—' }}</strong>
          <small v-if="baseKcal !== null" class="summary-sub">
            基础 {{ baseKcal }} + 运动 {{ selectedDay.exercise_kcal || 0 }}
          </small>
        </div>
      </div>

      <div v-for="g in selectedGroups" :key="g.key" class="slot-group">
        <p class="slot-label">{{ g.label }}</p>
        <ul class="meal-list">
          <li v-for="m in g.items" :key="m.id" class="meal-item">
            <div class="meal-main">
              <div class="meal-title">
                <span class="meal-name">{{ m.name }}</span>
                <span v-if="m.portion" class="meal-portion">{{ m.portion }}</span>
                <span :class="['source-badge', m.source]">{{ m.source === 'ai' ? 'AI' : '手动' }}</span>
              </div>
              <div class="meal-meta">
                {{ fmtTime(m.eaten_at) }} · {{ m.kcal }} kcal · 蛋白质 {{ m.protein_g }} g
              </div>
            </div>
            <button class="del" type="button" @click="removeMeal(m.id)">删除</button>
          </li>
        </ul>
      </div>

      <p v-if="detailError" class="hint error">{{ detailError }}</p>
    </section>
  </div>
</template>

<style scoped>
.diet-history {
  max-width: 640px;
  margin: 0 auto;
  padding: 24px 16px 48px;
}

.page-header {
  display: flex;
  align-items: center;
  gap: 14px;
  margin-bottom: 16px;
}

.back {
  color: var(--muted);
  text-decoration: none;
  font-size: 14px;
}

.page-header h1 {
  margin: 0;
  font-size: 19px;
}

.top-actions {
  display: flex;
  gap: 10px;
  margin-bottom: 16px;
}

.action-btn {
  flex: 1;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 6px;
  min-height: 44px;
  padding: 8px 12px;
  box-sizing: border-box;
  border-radius: 12px;
  border: 1px solid var(--card-border);
  background: var(--card);
  color: var(--text);
  font-size: 14px;
  text-decoration: none;
  white-space: nowrap;
}

.action-btn:hover {
  border-color: rgba(255, 255, 255, 0.2);
}

.action-btn.primary {
  border-color: transparent;
  color: #fff;
  font-weight: 600;
  background: linear-gradient(135deg, var(--pink), var(--purple));
}

.progress-badge {
  font-size: 11px;
  color: var(--teal);
  border: 1px solid rgba(87, 214, 176, 0.4);
  background: rgba(87, 214, 176, 0.08);
  border-radius: 999px;
  padding: 1px 7px;
}

.hint {
  color: var(--muted);
  font-size: 13px;
  line-height: 1.6;
}

.hint.error {
  color: var(--danger);
}

.hint.empty {
  margin: 12px 0 0;
  text-align: center;
}

.card {
  background: var(--card);
  border: 1px solid var(--card-border);
  border-radius: var(--radius);
  padding: 20px;
}

.calendar-card {
  padding: 16px;
}

.detail-card {
  margin-top: 16px;
}

.card-title {
  margin: 0 0 14px;
  font-size: 13px;
  color: var(--muted);
  letter-spacing: 1px;
}

.month-nav {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 8px;
  margin-bottom: 14px;
}

.nav-btn {
  width: 36px;
  height: 36px;
  border-radius: 10px;
  border: 1px solid var(--card-border);
  background: var(--bg-soft);
  color: var(--text);
  font-size: 20px;
  line-height: 1;
  cursor: pointer;
}

.nav-btn:active {
  transform: scale(0.96);
}

.month-title {
  display: flex;
  align-items: center;
  gap: 10px;
}

.month-title strong {
  font-size: 16px;
}

.today-btn {
  background: none;
  border: 1px solid var(--card-border);
  border-radius: 8px;
  color: var(--pink);
  font-size: 12px;
  padding: 4px 8px;
  cursor: pointer;
  font-family: inherit;
}

.week-head {
  display: grid;
  grid-template-columns: repeat(7, 1fr);
  text-align: center;
  font-size: 12px;
  color: var(--muted);
  margin-bottom: 8px;
}

.calendar-grid {
  display: grid;
  grid-template-columns: repeat(7, 1fr);
  gap: 6px;
}

.day-cell {
  aspect-ratio: 1 / 1;
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 2px;
  border-radius: 12px;
  border: 1px solid transparent;
  background: var(--bg-soft);
  color: var(--text);
  font-family: inherit;
  cursor: pointer;
}

.day-cell.blank {
  background: transparent;
  cursor: default;
}

.day-cell:disabled {
  cursor: default;
}

.day-cell.future {
  opacity: 0.35;
}

.day-cell.recorded {
  background: transparent;
}

.day-cell.today {
  border-color: var(--pink);
}

.day-cell.selected {
  box-shadow: 0 0 0 2px rgba(255, 255, 255, 0.35);
}

.day-num {
  width: 100%;
  height: 100%;
  border-radius: 9px;
  display: flex;
  align-items: center;
  justify-content: center;
  font-size: 14px;
  font-weight: 600;
  color: #fff;
  text-shadow: 0 1px 2px rgba(0, 0, 0, 0.25);
}

.day-cell:not(.recorded) .day-num {
  color: var(--muted);
  font-weight: 500;
  text-shadow: none;
}

.legend {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 10px;
  margin-top: 14px;
  font-size: 12px;
  color: var(--muted);
}

.legend-item {
  display: inline-flex;
  align-items: center;
  gap: 5px;
}

.legend-dot {
  width: 9px;
  height: 9px;
  border-radius: 50%;
  display: inline-block;
}

.legend-tip {
  flex-basis: 100%;
  font-size: 11px;
  line-height: 1.6;
}

.detail-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-bottom: 12px;
}

.detail-head .card-title {
  margin: 0;
}

.status-badge {
  font-size: 11px;
  border-radius: 999px;
  padding: 3px 9px;
  border: 1px solid var(--card-border);
  color: var(--muted);
  white-space: nowrap;
}

.status-badge.deficit {
  color: var(--teal);
  border-color: rgba(87, 214, 176, 0.45);
  background: rgba(87, 214, 176, 0.08);
}

.status-badge.balanced {
  color: #b79bff;
  border-color: rgba(160, 124, 245, 0.45);
  background: rgba(160, 124, 245, 0.08);
}

.status-badge.surplus {
  color: #f0b45a;
  border-color: rgba(240, 180, 90, 0.45);
  background: rgba(240, 180, 90, 0.08);
}

.summary-row {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 10px;
  margin-bottom: 16px;
}

.summary-item {
  background: var(--bg-soft);
  border: 1px solid var(--card-border);
  border-radius: 12px;
  padding: 10px 12px;
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.summary-item span {
  font-size: 11px;
  color: var(--muted);
}

.summary-item strong {
  font-size: 14px;
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
}

.summary-sub {
  font-size: 10px;
  line-height: 1.4;
  color: var(--muted);
}

.slot-group {
  margin-bottom: 14px;
}

.slot-group:last-of-type {
  margin-bottom: 0;
}

.slot-label {
  margin: 0 0 8px;
  font-size: 12px;
  color: var(--muted);
  letter-spacing: 1px;
}

.meal-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.meal-item {
  position: relative;
  background: var(--bg-soft);
  border-radius: 12px;
  padding: 12px 14px;
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 10px;
}

.meal-main {
  min-width: 0;
}

.meal-title {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
}

.meal-name {
  font-size: 14px;
  font-weight: 600;
}

.meal-portion {
  font-size: 12px;
  color: var(--muted);
}

.source-badge {
  font-size: 10px;
  border-radius: 6px;
  padding: 1px 6px;
  border: 1px solid var(--card-border);
  color: var(--muted);
}

.source-badge.ai {
  color: var(--pink);
  border-color: rgba(239, 122, 168, 0.4);
}

.meal-meta {
  margin-top: 5px;
  font-size: 12px;
  color: var(--muted);
  line-height: 1.5;
}

.del {
  flex-shrink: 0;
  background: none;
  border: 0;
  color: var(--muted);
  font-size: 12px;
  cursor: pointer;
  padding: 2px 0;
}

.del:hover {
  color: var(--danger);
}

@media (min-width: 900px) {
  .diet-history {
    max-width: 1040px;
    padding: 36px 32px 64px;
  }

  .page-header h1 {
    font-size: 22px;
  }

  .calendar-card {
    padding: 20px;
  }

  .calendar-grid {
    gap: 8px;
  }

  .day-cell {
    max-width: 84px;
    justify-self: center;
    width: 100%;
  }

  .top-actions {
    max-width: 520px;
  }

  .card {
    padding: 24px;
  }
}
</style>
