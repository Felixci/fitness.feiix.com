<script setup>
import { reactive, ref, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import http from '../api/http'
import { logout } from '../stores/auth'

const router = useRouter()

const WEEKDAYS = [
  { v: 1, label: '一' },
  { v: 2, label: '二' },
  { v: 3, label: '三' },
  { v: 4, label: '四' },
  { v: 5, label: '五' },
  { v: 6, label: '六' },
  { v: 7, label: '日' },
]

const form = reactive({
  gender: 'male',
  birth_year: '',
  height_cm: '',
  weight_kg: '',
  activity_level: 'sedentary',
  workout_start: '09:00',
  workout_end: '09:50',
  workout_days: [1, 2, 3, 4, 5],
  strict_mode: false,
})

const metrics = ref(null)
const username = ref('')
const loading = ref(true)
const saving = ref(false)
const message = ref('')
const error = ref('')

const activities = [
  { value: 'sedentary', label: '久坐（几乎不运动）' },
  { value: 'light', label: '轻度（每周 1–3 天）' },
  { value: 'moderate', label: '中度（每周 3–5 天）' },
  { value: 'high', label: '高度（每周 6–7 天）' },
  { value: 'extreme', label: '极高（体力劳动 / 一日两练）' },
]

const fatLevelText = {
  low: '低',
  medium: '中',
  high: '高',
}

function apply(data) {
  username.value = data.user?.username || ''
  const p = data.profile || {}
  form.gender = p.gender || 'male'
  form.birth_year = p.birth_year ?? ''
  form.height_cm = p.height_cm ?? ''
  form.weight_kg = p.weight_kg ?? ''
  form.activity_level = p.activity_level || 'sedentary'
  form.workout_start = p.workout_start || '09:00'
  form.workout_end = p.workout_end || '09:50'
  form.workout_days = Array.isArray(p.workout_days) && p.workout_days.length
    ? p.workout_days.map(Number)
    : [1, 2, 3, 4, 5]
  form.strict_mode = !!p.strict_mode
  metrics.value = data.metrics || null
}

function toggleDay(v) {
  const idx = form.workout_days.indexOf(v)
  if (idx >= 0) {
    if (form.workout_days.length <= 1) return
    form.workout_days.splice(idx, 1)
  } else {
    form.workout_days.push(v)
    form.workout_days.sort((a, b) => a - b)
  }
}

async function doLogout() {
  if (!window.confirm('确定退出登录？')) return
  await logout()
  router.push({ name: 'login' })
}

onMounted(async () => {
  try {
    const { data } = await http.get('/api/profile.php')
    apply(data)
  } catch (e) {
    error.value = e?.response?.data?.error || '读取资料失败'
  } finally {
    loading.value = false
  }
})

async function save() {
  message.value = ''
  error.value = ''
  saving.value = true
  try {
    const { data } = await http.put('/api/profile.php', {
      gender: form.gender,
      birth_year: Number(form.birth_year),
      height_cm: Number(form.height_cm),
      weight_kg: Number(form.weight_kg),
      activity_level: form.activity_level,
      workout_start: form.workout_start,
      workout_end: form.workout_end,
      workout_days: form.workout_days,
      strict_mode: form.strict_mode,
    })
    apply(data)
    message.value = '已保存'
  } catch (e) {
    error.value = e?.response?.data?.error || '保存失败，请检查输入'
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <div class="profile">
    <header class="page-header">
      <router-link class="back" :to="{ name: 'dashboard' }">← 返回</router-link>
      <h1>个人资料</h1>
    </header>

    <p v-if="loading" class="hint">加载中…</p>

    <template v-else>
      <section class="card">
        <p class="card-title">基础信息</p>

        <div class="row">
          <label class="field">
            <span>昵称</span>
            <input :value="username" type="text" readonly />
          </label>
          <label class="field">
            <span>性别</span>
            <select v-model="form.gender">
              <option value="male">男</option>
              <option value="female">女</option>
            </select>
          </label>
        </div>

        <div class="row">
          <label class="field">
            <span>出生年份</span>
            <input v-model="form.birth_year" type="number" min="1900" max="2026" placeholder="如 1995" />
          </label>
          <label class="field">
            <span>身高 (cm)</span>
            <input v-model="form.height_cm" type="number" min="100" max="250" step="0.1" placeholder="如 175" />
          </label>
        </div>

        <div class="row">
          <label class="field">
            <span>体重 (kg)</span>
            <input v-model="form.weight_kg" type="number" min="30" max="300" step="0.1" placeholder="如 70" />
          </label>
          <label class="field">
            <span>日常活动水平</span>
            <select v-model="form.activity_level">
              <option v-for="a in activities" :key="a.value" :value="a.value">{{ a.label }}</option>
            </select>
          </label>
        </div>
        <router-link class="body-link" :to="{ name: 'body' }">→ 记录体重 / 查看身体数据</router-link>
      </section>

      <section class="card">
        <p class="card-title">估算结果（自动计算）</p>
        <div v-if="metrics" class="metrics">
          <div class="metric">
            <span class="metric-label">年龄</span>
            <span class="metric-value">{{ metrics.age ?? '—' }}</span>
          </div>
          <div class="metric">
            <span class="metric-label">BMI</span>
            <span class="metric-value">{{ metrics.bmi ?? '—' }}</span>
          </div>
          <div class="metric">
            <span class="metric-label">体脂率{{ metrics.body_fat_source === 'measured' ? '（实测）' : '（估算）' }}</span>
            <span class="metric-value">{{ metrics.body_fat_pct !== null ? metrics.body_fat_pct + '%' : '—' }}</span>
          </div>
          <div class="metric">
            <span class="metric-label">体脂等级</span>
            <span class="metric-value">{{ metrics.fat_level ? fatLevelText[metrics.fat_level] : '—' }}</span>
          </div>
          <div class="metric">
            <span class="metric-label">基础代谢</span>
            <span class="metric-value">{{ metrics.bmr_kcal ? metrics.bmr_kcal + ' kcal' : '—' }}</span>
          </div>
          <div class="metric">
            <span class="metric-label">每日消耗</span>
            <span class="metric-value">{{ metrics.tdee_kcal ? metrics.tdee_kcal + ' kcal' : '—' }}</span>
          </div>
        </div>
        <p class="note">
          {{
            metrics && metrics.body_fat_source === 'measured'
              ? '体脂率来自最近 30 天内的实测记录。'
              : '体脂率由 Deurenberg 公式按 BMI、年龄、性别估算，误差约 ±4%，仅供参考。'
          }}
        </p>
      </section>

      <section class="card">
        <p class="card-title">训练设置</p>
        <div class="row">
          <label class="field">
            <span>推荐时段开始</span>
            <input v-model="form.workout_start" type="time" />
          </label>
          <label class="field">
            <span>推荐时段结束</span>
            <input v-model="form.workout_end" type="time" />
          </label>
        </div>
        <div class="days-row">
          <span class="days-label">训练日</span>
          <div class="day-chips">
            <button
              v-for="d in WEEKDAYS"
              :key="d.v"
              type="button"
              :class="['day-chip', { active: form.workout_days.includes(d.v) }]"
              @click="toggleDay(d.v)"
            >
              {{ d.label }}
            </button>
          </div>
        </div>
        <p class="note">
          默认周一至周五；工作日每周可休 1 天（≥4 天达标），周末不要求。时段内训练 XP ×1.2。
        </p>
      </section>

      <p v-if="error" class="error">{{ error }}</p>
      <p v-if="message" class="success">{{ message }}</p>

      <button class="save" type="button" :disabled="saving" @click="save">
        {{ saving ? '保存中…' : '保存' }}
      </button>
      <button class="logout-btn" type="button" @click="doLogout">退出登录</button>
    </template>
  </div>
</template>

<style scoped>
.profile {
  max-width: 520px;
  margin: 0 auto;
  padding: 24px 20px 48px;
}

.page-header {
  display: flex;
  align-items: center;
  gap: 14px;
  margin-bottom: 22px;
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
}

.card {
  background: var(--card);
  border: 1px solid var(--card-border);
  border-radius: var(--radius);
  padding: 20px;
  margin-bottom: 16px;
}

.card-title {
  margin: 0 0 16px;
  font-size: 13px;
  color: var(--muted);
  letter-spacing: 1px;
}

.row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 14px;
  margin-bottom: 14px;
}

.row:last-child {
  margin-bottom: 0;
}

.field {
  display: flex;
  flex-direction: column;
  gap: 7px;
  min-width: 0;
}

.row > * {
  min-width: 0;
}

.field span {
  font-size: 12px;
  color: var(--muted);
}

.field input,
.field select {
  background: var(--bg-soft);
  border: 1px solid var(--card-border);
  border-radius: 10px;
  padding: 11px 12px;
  color: var(--text);
  font-size: 16px;
  outline: none;
  width: 100%;
}

.field input:focus,
.field select:focus {
  border-color: var(--pink);
}

.field input[readonly] {
  color: var(--muted);
}

.body-link {
  display: inline-block;
  margin-top: 4px;
  color: var(--pink);
  font-size: 13px;
  text-decoration: none;
}

.body-link:hover {
  text-decoration: underline;
}

.metrics {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}

.metric {
  background: var(--bg-soft);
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

.check {
  display: flex;
  gap: 10px;
  align-items: flex-start;
  font-size: 13px;
  color: var(--text);
  line-height: 1.5;
  margin-top: 4px;
}

.check input {
  margin-top: 2px;
  accent-color: var(--pink);
}

.note {
  margin: 12px 0 0;
  font-size: 12px;
  color: var(--muted);
  line-height: 1.5;
}

.error {
  color: var(--danger);
  font-size: 13px;
  margin: 0 0 10px;
}

.success {
  color: var(--teal);
  font-size: 13px;
  margin: 0 0 10px;
}

.save {
  width: 100%;
  border: 0;
  border-radius: 12px;
  padding: 14px;
  font-size: 16px;
  font-weight: 600;
  color: #fff;
  background: linear-gradient(135deg, var(--pink), var(--purple));
  cursor: pointer;
}

.save:disabled {
  opacity: 0.6;
  cursor: default;
}

.days-row {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 12px;
}

.days-label {
  font-size: 12px;
  color: var(--muted);
  flex-shrink: 0;
}

.day-chips {
  display: flex;
  gap: 6px;
  flex-wrap: wrap;
}

.day-chip {
  width: 34px;
  height: 34px;
  border-radius: 50%;
  border: 1px solid var(--card-border);
  background: var(--bg-soft);
  color: var(--muted);
  font-size: 13px;
  cursor: pointer;
}

.day-chip.active {
  background: linear-gradient(135deg, var(--pink), var(--purple));
  border-color: transparent;
  color: #fff;
  font-weight: 600;
}

.logout-btn {
  width: 100%;
  margin-top: 12px;
  border: 1px solid var(--card-border);
  border-radius: 12px;
  padding: 13px;
  font-size: 15px;
  background: transparent;
  color: var(--danger);
  cursor: pointer;
}

.logout-btn:hover {
  border-color: rgba(255, 107, 107, 0.5);
}
</style>
