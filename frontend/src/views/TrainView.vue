<script setup>
import { ref, computed, onMounted } from 'vue'
import http from '../api/http'

const TYPE_META = {
  strength: { label: '力量' },
  cardio: { label: '有氧' },
  focus: { label: '专注' },
}
const TYPE_COLORS = { strength: '#ef7aa8', cardio: '#57d6b0', focus: '#a07cf5' }
const WEEKDAYS = ['一', '二', '三', '四', '五', '六', '日']
const INTENSITY_LABELS = { low: '低', medium: '中', high: '高' }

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
const loading = ref(true)
const error = ref('')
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
    const { data } = await http.get(`/api/workouts.php?month=${month.value}`)
    days.value = data.days || {}
    if (selectedDate.value && !days.value[selectedDate.value]) {
      selectedDate.value = ''
    }
  } catch (e) {
    error.value = e?.response?.data?.error || '加载失败，请刷新重试'
  } finally {
    loading.value = false
  }
}

function shiftMonth(delta) {
  const [y, m] = month.value.split('-').map(Number)
  const d = new Date(y, m - 1 + delta, 1)
  month.value = `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}`
  selectedDate.value = ''
  loadMonth()
}

function backToCurrentMonth() {
  if (isCurrentMonth.value) return
  month.value = currentMonthStr()
  selectedDate.value = ''
  loadMonth()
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
      types: info?.types || [],
      isToday: date === todayStr,
      isFuture: date > todayStr,
    })
  }
  return cells
})

// 单属性：纯色；多种属性：按等分比例分割色（2 种各半、3 种各 1/3）
function dayStyle(cell) {
  const types = cell.types || []
  if (!types.length) return {}
  const colors = types.map((t) => TYPE_COLORS[t]).filter(Boolean)
  if (!colors.length) return {}
  if (colors.length === 1) return { background: colors[0] }
  const step = 100 / colors.length
  const stops = colors
    .map((c, i) => `${c} ${(i * step).toFixed(2)}% ${((i + 1) * step).toFixed(2)}%`)
    .join(', ')
  return { background: `linear-gradient(90deg, ${stops})` }
}

function selectDay(cell) {
  if (cell.blank || cell.isFuture || !cell.info) return
  selectedDate.value = selectedDate.value === cell.date ? '' : cell.date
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

async function removeWorkout(id) {
  if (!window.confirm('删除这条训练记录？（对应 XP 也会回退）')) return
  error.value = ''
  try {
    await http.delete(`/api/workouts.php?id=${id}`)
    await loadMonth()
  } catch (e) {
    error.value = e?.response?.data?.error || '删除失败'
  }
}

function historyTitle(w) {
  if (w.type === 'strength') {
    const parts = [`${w.sets}组×${w.reps}次`]
    if (w.weight_kg) parts.push(`${w.weight_kg}kg`)
    return `${w.exercise} · ${parts.join(' · ')}`
  }
  const parts = [`${w.minutes}分钟`, INTENSITY_LABELS[w.intensity] || '']
  return `${w.exercise} · ${parts.filter(Boolean).join(' · ')}`
}

function fmtTime(value) {
  return String(value || '').slice(0, 16)
}

onMounted(loadMonth)
</script>

<template>
  <div class="train">
    <header class="page-header">
      <router-link class="back" :to="{ name: 'dashboard' }">← 返回</router-link>
      <h1>训练历史</h1>
    </header>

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
                trained: cell.types.length > 0,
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

      <p v-if="!loading && !error && !Object.keys(days).length" class="hint empty">本月暂无训练记录。</p>

      <div class="legend">
        <span v-for="(meta, key) in TYPE_META" :key="key" class="legend-item">
          <i class="legend-dot" :style="{ background: TYPE_COLORS[key] }"></i>{{ meta.label }}
        </span>
        <span class="legend-tip">同一天多种记录按比例分色，点击有记录的日期查看明细</span>
      </div>

      <p v-if="error" class="hint error">{{ error }}</p>
    </section>

    <section v-if="selectedDay" class="card detail-card">
      <p class="card-title">{{ selectedDateLabel }} · 训练明细</p>
      <ul class="history">
        <li v-for="w in selectedDay.workouts" :key="w.id" class="history-item">
          <div class="h-main">
            <span class="h-type" :class="w.type">{{ TYPE_META[w.type]?.label || w.type }}</span>
            <span class="h-title">{{ historyTitle(w) }}</span>
          </div>
          <div class="h-meta">
            {{ fmtTime(w.performed_at) }} · {{ w.kcal }} kcal · +{{ w.xp_awarded }} XP
            <span v-if="w.in_window"> · 时段内</span>
          </div>
          <button class="del" type="button" @click="removeWorkout(w.id)">删除</button>
        </li>
      </ul>
    </section>
  </div>
</template>

<style scoped>
.train {
  max-width: 640px;
  margin: 0 auto;
  padding: 24px 20px 48px;
}

.page-header {
  display: flex;
  align-items: center;
  gap: 14px;
  margin-bottom: 20px;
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

.day-cell.trained {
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

.day-cell:not(.trained) .day-num {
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
}

.history {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.history-item {
  position: relative;
  background: var(--bg-soft);
  border-radius: 12px;
  padding: 12px 14px;
}

.h-main {
  display: flex;
  align-items: flex-start;
  gap: 8px;
  padding-right: 44px;
}

.h-type {
  flex-shrink: 0;
  white-space: nowrap;
  font-size: 11px;
  line-height: 1.5;
  padding: 2px 7px;
  border-radius: 6px;
  background: var(--card-border);
  color: var(--text);
}

.h-type.strength {
  color: var(--pink);
}

.h-type.cardio {
  color: var(--teal);
}

.h-type.focus {
  color: var(--purple);
}

.h-title {
  min-width: 0;
  font-size: 14px;
  font-weight: 500;
  line-height: 1.45;
}

.h-meta {
  margin-top: 6px;
  font-size: 12px;
  color: var(--muted);
}

.del {
  position: absolute;
  top: 10px;
  right: 10px;
  background: none;
  border: 0;
  color: var(--muted);
  font-size: 12px;
  cursor: pointer;
}

.del:hover {
  color: var(--danger);
}

@media (min-width: 900px) {
  .train {
    max-width: 1040px;
    padding: 40px 32px 64px;
  }

  .card {
    padding: 24px;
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
}
</style>
