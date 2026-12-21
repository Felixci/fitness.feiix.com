<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import http from '../api/http'

const route = useRoute()
const router = useRouter()
const type = computed(() => String(route.params.type || ''))

const META = {
  strength: {
    name: '力量',
    color: '#ef7aa8',
    icon: '♥',
    desc: '抗阻训练（如深蹲、卧推、引体向上）能提升最大力量与肌肉量，并改善骨密度和基础代谢。建议每周至少 2 次，覆盖主要肌群。训练后补充蛋白质并保证睡眠。',
  },
  cardio: {
    name: '有氧',
    color: '#57d6b0',
    icon: '⚡',
    desc: '中等强度有氧（快走、跑步机、骑行、游泳）能提升心肺耐力。世界卫生组织建议每周 150–300 分钟中等强度有氧。开始阶段可循序渐进增加时长。',
  },
  focus: {
    name: '专注',
    color: '#a07cf5',
    icon: '◎',
    desc: '需要集中注意力的活动（篮球、羽毛球、冥想、射击练习）有助于专注习惯的培养与放松。专注力不因停训而下降（设计选择）。',
  },
}

const meta = computed(() => META[type.value] || META.strength)
const data = ref(null)
const loading = ref(true)
const error = ref('')

const attr = computed(() => data.value?.attribute || null)
const stats = computed(() => data.value?.stats || {})

const PLAN_ORDER = ['chest', 'shoulder', 'back', 'legs', 'rest']

const scheduleForm = reactive({
  workout_start: '09:00',
  workout_end: '09:50',
})
const planForm = reactive({
  today: null,
})
const planDates = reactive({ today: '' })
const planOptions = ref({ chest: '胸', shoulder: '肩', back: '背', legs: '腿', rest: '休息' })
const planWeek = ref(null)
const usedPlans = ref({})
const todayCompleted = ref(false)
const scheduleSaving = ref(false)
const scheduleMessage = ref('')
const scheduleError = ref('')
const scheduleInvalid = computed(
  () =>
    !!scheduleForm.workout_start &&
    !!scheduleForm.workout_end &&
    scheduleForm.workout_end <= scheduleForm.workout_start
)

function applySchedule(schedule) {
  if (!schedule) return
  scheduleForm.workout_start = schedule.workout_start || '09:00'
  scheduleForm.workout_end = schedule.workout_end || '09:50'
}

function applyPlan(data) {
  if (!data) return
  planForm.today = data.today?.plan ?? null
  planDates.today = data.today?.date || ''
  todayCompleted.value = !!data.today?.completed
  if (data.options) planOptions.value = data.options
  planWeek.value = data.week || null
  usedPlans.value = data.used_plans || {}
}

function usedElsewhere(value) {
  const date = usedPlans.value[value]
  return !!date && date !== planDates.today
}

function togglePlan(value) {
  if (usedElsewhere(value)) return
  planForm.today = planForm.today === value ? null : value
}

async function saveSchedule() {
  scheduleError.value = ''
  scheduleMessage.value = ''
  if (scheduleInvalid.value) {
    scheduleError.value = '结束时间必须晚于开始时间'
    return
  }
  scheduleSaving.value = true
  try {
    const [schedRes, planRes] = await Promise.all([
      http.put('/api/schedule.php', {
        workout_start: scheduleForm.workout_start,
        workout_end: scheduleForm.workout_end,
      }),
      http.put('/api/plan.php', {
        plans: [{ date: planDates.today, plan: planForm.today }],
      }),
    ])
    applySchedule(schedRes.data.schedule)
    applyPlan(planRes.data)
    scheduleMessage.value = '已保存'
    router.push({ name: 'dashboard' })
  } catch (e) {
    scheduleError.value = e?.response?.data?.error || '保存失败'
  } finally {
    scheduleSaving.value = false
  }
}

function fmtNum(n) {
  if (n === null || n === undefined) return '—'
  return Number(n).toLocaleString('zh-CN')
}

function fmtTime(v) {
  return String(v || '').slice(0, 16)
}

onMounted(async () => {
  if (!META[type.value]) {
    router.replace({ name: 'dashboard' })
    return
  }
  try {
    const reqs = [http.get(`/api/attribute.php?type=${type.value}`)]
    if (type.value === 'strength') {
      reqs.push(http.get('/api/schedule.php'))
      reqs.push(http.get('/api/plan.php'))
    }
    const results = await Promise.all(reqs)
    data.value = results[0].data
    if (results[1]) {
      applySchedule(results[1].data.schedule)
    }
    if (results[2]) {
      applyPlan(results[2].data)
    }
  } catch (e) {
    error.value = e?.response?.data?.error || '加载失败，请刷新重试'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="attr-page">
    <header class="page-header">
      <router-link class="back" :to="{ name: 'dashboard' }">← 返回</router-link>
      <h1>
        <span class="head-icon" :style="{ color: meta.color }">{{ meta.icon }}</span>
        {{ meta.name }}
      </h1>
    </header>

    <p v-if="loading" class="hint">加载中…</p>
    <p v-else-if="error" class="hint error">{{ error }}</p>

    <div v-else-if="data" class="attr-layout">
      <div class="left-col">
        <section class="card">
          <p class="desc">{{ meta.desc }}</p>
        </section>

        <section class="card">
          <p class="card-title">成长进度</p>
          <div class="level-row">
            <div>
              <p class="level-big" :style="{ color: meta.color }">等级 {{ attr.level }} / 4</p>
              <p class="level-sub">
                {{ attr.effective_xp }} / {{ attr.next_threshold !== null ? attr.next_threshold : 'MAX' }} 有效 XP
              </p>
            </div>
            <div class="level-pct">{{ attr.progress }}%</div>
          </div>
          <div class="progress">
            <div
              class="progress-fill"
              :style="{ width: attr.progress + '%', background: meta.color }"
            ></div>
          </div>

          <p v-if="attr.decay_pct > 0" class="warn">
            停训衰减中：有效 XP −{{ attr.decay_pct }}%（{{ attr.xp }} → {{ attr.effective_xp }}）
          </p>
          <p v-else-if="data.grace_days === null" class="note">专注力不因停训而衰减。</p>
          <p v-else class="note">
            保护期 {{ data.grace_days }} 天；超出后每周 −10%，上限 40%。
          </p>
          <p class="note">
            最近一次：{{ data.last_workout_at ? fmtTime(data.last_workout_at) : '还没有记录' }}
          </p>
        </section>
      </div>

      <div class="right-col">
        <section v-if="type === 'strength'" class="card">
          <p class="card-title">健身时段</p>
          <div class="row">
            <label class="field">
              <span>开始</span>
              <input v-model="scheduleForm.workout_start" type="time" />
            </label>
            <label class="field">
              <span>结束</span>
              <input v-model="scheduleForm.workout_end" type="time" />
            </label>
          </div>
          <div class="plan-row">
            <span class="plan-label">今日计划</span>
            <div class="plan-chips">
              <button
                v-for="val in PLAN_ORDER"
                :key="val"
                type="button"
                :class="[
                  'plan-chip',
                  {
                    active: planForm.today === val,
                    done: todayCompleted && planForm.today === val,
                    used: usedElsewhere(val),
                  },
                ]"
                :disabled="usedElsewhere(val)"
                @click="togglePlan(val)"
              >
                {{ planOptions[val] }}
                <span v-if="todayCompleted && planForm.today === val" class="chip-check">✓</span>
              </button>
            </div>
          </div>

          <div v-if="planWeek" class="week-box">
            <div class="week-head">
              <span>本周工作日</span>
              <strong :class="{ low: planWeek.completed_count < planWeek.target }">
                {{ planWeek.completed_count }} / {{ planWeek.target }}
              </strong>
            </div>
            <div class="week-days">
              <div
                v-for="d in planWeek.days"
                :key="d.date"
                :class="['week-day', { done: d.completed, today: d.is_today }]"
              >
                <span class="wd-label">{{ d.label }}</span>
                <span class="wd-mark">
                  {{ d.completed ? '✓' : d.is_rest ? '休' : d.plan ? planOptions[d.plan] : '·' }}
                </span>
              </div>
            </div>
          </div>

          <p class="note">
            须在健身时段内完成今日计划部位的力量训练才打勾（时段内 XP ×1.2）。工作日每周需完成
            ≥4 天（最多休 1 天），周末不要求。未达标每周一结算：每少 1 天力量 XP −5%（上限
            20%）。
          </p>
          <p v-if="scheduleError || scheduleInvalid" class="error">
            {{ scheduleError || '结束时间必须晚于开始时间' }}
          </p>
          <p v-else-if="scheduleMessage" class="success">{{ scheduleMessage }}</p>
          <button
            class="save-btn"
            type="button"
            :disabled="scheduleSaving || scheduleInvalid"
            @click="saveSchedule"
          >
            {{ scheduleSaving ? '保存中…' : '保存时段' }}
          </button>
        </section>

        <section class="card">
          <p class="card-title">累计统计</p>
          <div class="stats-grid">
            <div class="stat">
              <span>训练次数</span>
              <strong>{{ stats.workouts }} 次</strong>
            </div>
            <div class="stat">
              <span>累计消耗</span>
              <strong>{{ fmtNum(stats.kcal) }} kcal</strong>
            </div>
            <div class="stat">
              <span>累计 XP</span>
              <strong>+{{ stats.xp }}</strong>
            </div>
            <div v-if="type === 'strength'" class="stat">
              <span>累计容量（负重）</span>
              <strong>{{ fmtNum(Math.round(stats.volume || 0)) }} kg</strong>
            </div>
            <div v-else class="stat">
              <span>累计时长</span>
              <strong>{{ stats.minutes }} 分钟</strong>
            </div>
          </div>
        </section>

        <router-link class="more-entry" :to="{ name: 'attr-more', params: { type } }">
          <span>推荐动作与最近记录</span>
          <span class="entry-arrow">›</span>
        </router-link>
      </div>
    </div>
  </div>
</template>

<style scoped>
.attr-page {
  max-width: 560px;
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
  display: flex;
  align-items: center;
  gap: 8px;
}

.head-icon {
  font-size: 18px;
}

.hint {
  color: var(--muted);
  font-size: 13px;
}

.hint.error {
  color: var(--danger);
}

.card {
  background: var(--card);
  border: 1px solid var(--card-border);
  border-radius: var(--radius);
  padding: 20px;
  margin-bottom: 16px;
}

.card-title {
  margin: 0 0 14px;
  font-size: 13px;
  color: var(--muted);
  letter-spacing: 1px;
}

.desc {
  margin: 0;
  font-size: 14px;
  line-height: 1.8;
  color: var(--text);
}

.level-row {
  display: flex;
  justify-content: space-between;
  align-items: flex-end;
}

.level-big {
  margin: 0;
  font-size: 20px;
  font-weight: 700;
}

.level-sub {
  margin: 6px 0 0;
  font-size: 12px;
  color: var(--muted);
}

.level-pct {
  font-size: 20px;
  font-weight: 700;
}

.progress {
  margin-top: 14px;
  height: 10px;
  border-radius: 999px;
  background: var(--bg-soft);
  overflow: hidden;
}

.progress-fill {
  height: 100%;
  border-radius: 999px;
  transition: width 0.3s ease;
}

.warn {
  margin: 12px 0 0;
  font-size: 12px;
  color: #f0b45a;
}

.note {
  margin: 10px 0 0;
  font-size: 12px;
  color: var(--muted);
  line-height: 1.5;
}

.stats-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}

.row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
  margin-bottom: 14px;
}

.field {
  display: flex;
  flex-direction: column;
  gap: 7px;
  min-width: 0;
}

.field span {
  font-size: 12px;
  color: var(--muted);
}

.field input {
  background-color: var(--bg-soft);
  border: 1px solid var(--card-border);
  border-radius: 10px;
  padding: 0 12px;
  height: 46px;
  box-sizing: border-box;
  color: var(--text);
  font-size: 16px;
  line-height: 1.2;
  outline: none;
  width: 100%;
  min-width: 0;
  -webkit-appearance: none;
  appearance: none;
  display: block;
}

.field input:focus {
  border-color: var(--pink);
}

.plan-row {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin-bottom: 12px;
}

.plan-label {
  font-size: 12px;
  color: var(--muted);
}

.plan-chips {
  display: grid;
  grid-template-columns: repeat(5, 1fr);
  gap: 8px;
}

.plan-chip {
  width: 100%;
  min-width: 0;
  padding: 9px 4px;
  border-radius: 10px;
  border: 1px solid var(--card-border);
  background: var(--bg-soft);
  color: var(--muted);
  font-size: 13px;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  gap: 3px;
  cursor: pointer;
}

.plan-chip.active {
  background: linear-gradient(135deg, var(--pink), var(--purple));
  border-color: transparent;
  color: #fff;
  font-weight: 600;
}

.plan-chip.done {
  box-shadow: 0 0 0 1px var(--teal) inset;
}

.plan-chip.used {
  opacity: 0.75;
  border-color: rgba(87, 214, 176, 0.55);
  color: var(--teal);
  cursor: not-allowed;
}

.chip-check {
  font-size: 12px;
}

.week-box {
  background: var(--bg-soft);
  border-radius: 12px;
  padding: 12px 14px;
  margin-bottom: 12px;
}

.week-head {
  display: flex;
  justify-content: space-between;
  align-items: center;
  font-size: 12px;
  color: var(--muted);
  margin-bottom: 10px;
}

.week-head strong {
  font-size: 14px;
  color: var(--text);
}

.week-head strong.low {
  color: #f0b45a;
}

.week-days {
  display: grid;
  grid-template-columns: repeat(5, 1fr);
  gap: 8px;
}

.week-day {
  display: flex;
  flex-direction: column;
  align-items: center;
  gap: 4px;
  padding: 8px 0;
  border-radius: 10px;
  background: rgba(255, 255, 255, 0.02);
  border: 1px solid transparent;
  font-size: 12px;
  color: var(--muted);
}

.week-day.today {
  border-color: var(--card-border);
}

.week-day.done {
  color: var(--teal);
}

.wd-label {
  font-size: 11px;
  color: var(--muted);
}

.wd-mark {
  font-size: 14px;
  font-weight: 600;
}

.save-btn {
  margin-top: 12px;
  width: 100%;
  border: 0;
  border-radius: 12px;
  padding: 13px;
  font-size: 15px;
  font-weight: 600;
  color: #fff;
  background: linear-gradient(135deg, var(--pink), var(--purple));
  cursor: pointer;
}

.save-btn:disabled {
  opacity: 0.6;
  cursor: default;
}

.error {
  margin: 10px 0 0;
  color: var(--danger);
  font-size: 13px;
}

.success {
  margin: 10px 0 0;
  color: var(--teal);
  font-size: 13px;
}

.more-entry {
  display: flex;
  align-items: center;
  justify-content: space-between;
  background: var(--card);
  border: 1px solid var(--card-border);
  border-radius: var(--radius);
  padding: 16px 20px;
  margin-bottom: 16px;
  color: var(--text);
  text-decoration: none;
  font-size: 15px;
  font-weight: 500;
}

.more-entry:hover {
  border-color: rgba(255, 255, 255, 0.18);
}

.entry-arrow {
  color: var(--muted);
  font-size: 18px;
}

.stat {
  background: var(--bg-soft);
  border-radius: 12px;
  padding: 12px 14px;
  display: flex;
  flex-direction: column;
  gap: 5px;
  min-width: 0;
}

.stat span {
  font-size: 12px;
  color: var(--muted);
}

.stat strong {
  font-size: 16px;
}

.ex-group {
  margin-bottom: 14px;
}

.ex-group:last-child {
  margin-bottom: 0;
}

.ex-group-title {
  margin: 0 0 8px;
  font-size: 12px;
  color: var(--muted);
}

.ex-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
}

.ex-item {
  display: inline-flex;
  align-items: center;
  gap: 6px;
  background: var(--bg-soft);
  border-radius: 10px;
  padding: 8px 11px;
  font-size: 13px;
}

.ex-tag {
  font-size: 10px;
  color: var(--muted);
  border: 1px solid var(--card-border);
  border-radius: 6px;
  padding: 1px 5px;
}

.his-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.his-item {
  background: var(--bg-soft);
  border-radius: 12px;
  padding: 12px 14px;
}

.his-title {
  font-size: 14px;
  font-weight: 500;
}

.his-meta {
  margin-top: 6px;
  font-size: 12px;
  color: var(--muted);
}

@media (min-width: 900px) {
  .attr-page {
    max-width: 1040px;
    padding: 40px 32px 64px;
  }

  .attr-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.05fr) minmax(0, 0.95fr);
    gap: 24px;
    align-items: start;
  }
}
</style>
