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

const WEEKDAYS = [
  { v: 1, label: '一' },
  { v: 2, label: '二' },
  { v: 3, label: '三' },
  { v: 4, label: '四' },
  { v: 5, label: '五' },
  { v: 6, label: '六' },
  { v: 7, label: '日' },
]

const scheduleForm = reactive({
  workout_start: '09:00',
  workout_end: '09:50',
  workout_days: [1, 2, 3, 4, 5],
})
const scheduleSaving = ref(false)
const scheduleMessage = ref('')
const scheduleError = ref('')

function applySchedule(schedule) {
  if (!schedule) return
  scheduleForm.workout_start = schedule.workout_start || '09:00'
  scheduleForm.workout_end = schedule.workout_end || '09:50'
  scheduleForm.workout_days =
    Array.isArray(schedule.workout_days) && schedule.workout_days.length
      ? schedule.workout_days.map(Number)
      : [1, 2, 3, 4, 5]
}

function toggleDay(v) {
  const idx = scheduleForm.workout_days.indexOf(v)
  if (idx >= 0) {
    if (scheduleForm.workout_days.length <= 1) return
    scheduleForm.workout_days.splice(idx, 1)
  } else {
    scheduleForm.workout_days.push(v)
    scheduleForm.workout_days.sort((a, b) => a - b)
  }
}

async function saveSchedule() {
  scheduleError.value = ''
  scheduleMessage.value = ''
  scheduleSaving.value = true
  try {
    const { data } = await http.put('/api/schedule.php', {
      workout_start: scheduleForm.workout_start,
      workout_end: scheduleForm.workout_end,
      workout_days: scheduleForm.workout_days,
    })
    applySchedule(data.schedule)
    scheduleMessage.value = '已保存'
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
    }
    const results = await Promise.all(reqs)
    data.value = results[0].data
    if (results[1]) {
      applySchedule(results[1].data.schedule)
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
          <div class="days-row">
            <span class="days-label">训练日</span>
            <div class="day-chips">
              <button
                v-for="d in WEEKDAYS"
                :key="d.v"
                type="button"
                :class="['day-chip', { active: scheduleForm.workout_days.includes(d.v) }]"
                @click="toggleDay(d.v)"
              >
                {{ d.label }}
              </button>
            </div>
          </div>
          <p class="note">
            默认周一至周五；工作日每周可休 1 天（≥4 天达标），周末不要求。时段内训练 XP ×1.2。
          </p>
          <p v-if="scheduleError" class="error">{{ scheduleError }}</p>
          <p v-if="scheduleMessage" class="success">{{ scheduleMessage }}</p>
          <button class="save-btn" type="button" :disabled="scheduleSaving" @click="saveSchedule">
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
  background: var(--bg-soft);
  border: 1px solid var(--card-border);
  border-radius: 10px;
  padding: 11px 12px;
  color: var(--text);
  font-size: 16px;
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

.days-row {
  display: flex;
  flex-direction: column;
  gap: 8px;
  margin-bottom: 12px;
}

.days-label {
  font-size: 12px;
  color: var(--muted);
}

.day-chips {
  display: grid;
  grid-template-columns: repeat(7, 1fr);
  gap: 6px;
  width: 100%;
}

.day-chip {
  width: 100%;
  aspect-ratio: 1;
  border-radius: 50%;
  border: 1px solid var(--card-border);
  background: var(--bg-soft);
  color: var(--muted);
  font-size: 13px;
  line-height: 1;
  padding: 0;
  cursor: pointer;
}

.day-chip.active {
  background: linear-gradient(135deg, var(--pink), var(--purple));
  border-color: transparent;
  color: #fff;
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
