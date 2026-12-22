<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import { useRouter } from 'vue-router'
import http from '../api/http'

const router = useRouter()

function localDateStr(d = new Date()) {
  const m = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')
  return `${d.getFullYear()}-${m}-${day}`
}

const today = localDateStr()

const records = ref([])
const metrics = ref(null)
const loading = ref(true)
const error = ref('')
const message = ref('')
const saving = ref(false)

const form = reactive({
  weight_kg: '',
  body_fat_pct: '',
  measured_at: today,
})

const latest = computed(() => records.value[0] || null)
const previous = computed(() => records.value[1] || null)
const delta = computed(() => {
  if (!latest.value || !previous.value) return null
  return Math.round((latest.value.weight_kg - previous.value.weight_kg) * 10) / 10
})

const fatSourceLabel = computed(() => {
  const s = metrics.value?.body_fat_source
  if (s === 'measured') return '实测'
  if (s === 'estimated') return '公式估算'
  return ''
})

function fmt(value, suffix = '') {
  return value === null || value === undefined ? '—' : value + suffix
}

function sign(n) {
  return n > 0 ? `+${n}` : `${n}`
}

function recordDelta(index) {
  const cur = records.value[index]
  const older = records.value[index + 1]
  if (!cur || !older) return null
  return Math.round((cur.weight_kg - older.weight_kg) * 10) / 10
}

async function loadAll() {
  const [recRes, profRes] = await Promise.all([
    http.get('/api/body-metrics.php'),
    http.get('/api/profile.php'),
  ])
  records.value = recRes.data.records || []
  metrics.value = profRes.data.metrics || null

  if (latest.value) {
    form.weight_kg = latest.value.weight_kg
  } else if (metrics.value?.weight_kg) {
    form.weight_kg = metrics.value.weight_kg
  }

  const lastWithBf = records.value.find((r) => r.body_fat_pct !== null && r.body_fat_pct !== undefined)
  if (lastWithBf) {
    form.body_fat_pct = lastWithBf.body_fat_pct
  }
}

async function submit() {
  error.value = ''
  message.value = ''
  if (form.weight_kg === '' || form.weight_kg === null) {
    error.value = '请填写体重'
    return
  }
  saving.value = true
  try {
    const payload = {
      weight_kg: Number(form.weight_kg),
      measured_at: form.measured_at || today,
    }
    if (form.body_fat_pct !== '' && form.body_fat_pct !== null) {
      payload.body_fat_pct = Number(form.body_fat_pct)
    } else {
      payload.body_fat_pct = null
    }
    await http.post('/api/body-metrics.php', payload)
    message.value = '已保存'
    await loadAll()
  } catch (e) {
    error.value = e?.response?.data?.error || '保存失败，请检查输入'
  } finally {
    saving.value = false
  }
}

async function remove(id) {
  if (!window.confirm('删除这条身体数据记录？')) return
  error.value = ''
  message.value = ''
  try {
    await http.delete(`/api/body-metrics.php?id=${id}`)
    message.value = '已删除'
    await loadAll()
  } catch (e) {
    error.value = e?.response?.data?.error || '删除失败'
  }
}

onMounted(async () => {
  try {
    await loadAll()
  } catch (e) {
    error.value = e?.response?.data?.error || '加载失败，请刷新重试'
  } finally {
    loading.value = false
  }
})

function goBack() {
  if (window.history.state && window.history.state.back) {
    router.back()
  } else {
    router.push({ name: 'dashboard' })
  }
}
</script>

<template>
  <div class="body-page">
    <header class="page-header">
      <button class="back" type="button" @click="goBack">← 返回</button>
      <h1>身体数据</h1>
    </header>

    <p v-if="loading" class="hint">加载中…</p>

    <div v-else class="body-layout">
      <div class="left-col">
        <section class="card">
          <p class="card-title">当前状态</p>
          <div class="metrics">
            <div class="metric">
              <span>体重</span>
              <strong>{{ fmt(metrics?.weight_kg, ' kg') }}</strong>
              <em v-if="delta !== null">较上次 {{ sign(delta) }} kg</em>
            </div>
            <div class="metric">
              <span>体脂率</span>
              <strong>{{ fmt(metrics?.body_fat_pct, '%') }}</strong>
              <em v-if="fatSourceLabel">{{ fatSourceLabel }}</em>
            </div>
            <div class="metric">
              <span>BMI</span>
              <strong>{{ fmt(metrics?.bmi) }}</strong>
            </div>
            <div class="metric">
              <span>基础代谢</span>
              <strong>{{ fmt(metrics?.bmr_kcal, ' kcal') }}</strong>
            </div>
            <div class="metric full">
              <span>每日基础消耗</span>
              <strong>{{ fmt(metrics?.base_expenditure_kcal ?? metrics?.tdee_kcal, ' kcal') }}</strong>
            </div>
          </div>
          <p class="note">
            最近 30 天内如有实测体脂率，优先用实测值；否则用 Deurenberg 公式估算（误差约 ±4%）。每日基础消耗不含运动，首页与统计会加上当天运动消耗。
          </p>
        </section>

        <section class="card">
          <p class="card-title">记录一次</p>
          <div class="row">
            <label class="field">
              <span>体重 (kg)</span>
              <input v-model="form.weight_kg" type="number" min="30" max="300" step="0.1" placeholder="如 63" />
            </label>
            <label class="field">
              <span>体脂率 (%，可选)</span>
              <input v-model="form.body_fat_pct" type="number" min="3" max="60" step="0.1" placeholder="如 15" />
            </label>
          </div>
          <label class="field">
            <span>测量日期</span>
            <input v-model="form.measured_at" type="date" :max="today" />
          </label>
          <p class="note">同一天重复提交会更新当天记录，不会产生重复。</p>
          <p v-if="error" class="error">{{ error }}</p>
          <p v-if="message" class="success">{{ message }}</p>
          <button class="submit" type="button" :disabled="saving" @click="submit">
            {{ saving ? '保存中…' : '保存记录' }}
          </button>
        </section>
      </div>

      <div class="right-col">
        <section class="card">
          <p class="card-title">历史记录</p>
          <p v-if="!records.length" class="hint">还没有记录。</p>
          <ul v-else class="record-list">
            <li v-for="(r, i) in records" :key="r.id" class="record-item">
              <div class="r-main">
                <span class="r-date">{{ r.measured_at }}</span>
                <strong>{{ r.weight_kg }} kg</strong>
                <span v-if="r.body_fat_pct !== null && r.body_fat_pct !== undefined" class="r-bf">
                  体脂 {{ r.body_fat_pct }}%
                </span>
              </div>
              <div class="r-meta">
                <template v-if="recordDelta(i) !== null">较前次 {{ sign(recordDelta(i)) }} kg</template>
              </div>
              <button class="del" type="button" @click="remove(r.id)">删除</button>
            </li>
          </ul>
        </section>
      </div>
    </div>
  </div>
</template>

<style scoped>
.body-page {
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
  display: inline-flex;
  align-items: center;
  min-height: 28px;
  padding: 0;
  margin: 0;
  background: none;
  border: 0;
  color: var(--muted);
  font-family: inherit;
  font-size: 14px;
  line-height: 1.2;
  text-decoration: none;
  cursor: pointer;
}

.back:hover {
  color: var(--text);
}

.page-header h1 {
  margin: 0;
  font-size: 19px;
}

.hint {
  color: var(--muted);
  font-size: 13px;
  line-height: 1.5;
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
  gap: 4px;
}

.metric.full {
  grid-column: 1 / -1;
}

.metric span {
  font-size: 12px;
  color: var(--muted);
}

.metric strong {
  font-size: 18px;
}

.metric em {
  font-style: normal;
  font-size: 11px;
  color: var(--muted);
}

.note {
  margin: 12px 0 0;
  font-size: 12px;
  color: var(--muted);
  line-height: 1.5;
}

.row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
  margin-bottom: 12px;
}

.field {
  display: flex;
  flex-direction: column;
  gap: 7px;
  margin-bottom: 12px;
  min-width: 0;
}

.row > * {
  min-width: 0;
}

.row .field {
  margin-bottom: 0;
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
  -webkit-appearance: none;
  appearance: none;
}

.field input:focus {
  border-color: var(--pink);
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

.submit {
  margin-top: 16px;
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

.submit:disabled {
  opacity: 0.6;
  cursor: default;
}

.record-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.record-item {
  position: relative;
  background: var(--bg-soft);
  border-radius: 12px;
  padding: 12px 14px;
  padding-right: 48px;
}

.r-main {
  display: flex;
  align-items: baseline;
  gap: 10px;
  flex-wrap: wrap;
}

.r-date {
  font-size: 12px;
  color: var(--muted);
}

.r-main strong {
  font-size: 15px;
}

.r-bf {
  font-size: 12px;
  color: var(--teal);
}

.r-meta {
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
  .body-page {
    max-width: 1040px;
    padding: 40px 32px 64px;
  }

  .body-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.05fr) minmax(0, 0.95fr);
    gap: 24px;
    align-items: start;
  }
}
</style>
