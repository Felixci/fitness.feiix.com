<script setup>
import { ref, computed, onMounted } from 'vue'
import http from '../api/http'
import LineChart from '../components/LineChart.vue'
import BarChart from '../components/BarChart.vue'

const days = ref(30)
const data = ref(null)
const loading = ref(true)
const error = ref('')

const RANGES = [7, 30, 90]

async function load() {
  loading.value = true
  error.value = ''
  try {
    const res = await http.get(`/api/stats.php?days=${days.value}`)
    data.value = res.data
  } catch (e) {
    error.value = e?.response?.data?.error || '加载失败，请刷新重试'
  } finally {
    loading.value = false
  }
}

function setRange(d) {
  if (days.value === d) return
  days.value = d
  load()
}

const series = computed(() => data.value?.series || [])
const labels = computed(() => series.value.map((s) => s.date))
const weightValues = computed(() => series.value.map((s) => s.weight_kg))
const balanceValues = computed(() => series.value.map((s) => s.balance_kcal))
const trainKcalValues = computed(() => series.value.map((s) => s.training_kcal))
const summary = computed(() => data.value?.summary || {})

function fmt(value, suffix = '') {
  return value === null || value === undefined ? '—' : value + suffix
}

function sign(n) {
  if (n === null || n === undefined) return ''
  return n > 0 ? `+${n}` : `${n}`
}

onMounted(load)
</script>

<template>
  <div class="stats">
    <header class="page-header">
      <div class="title-row">
        <router-link class="back" :to="{ name: 'dashboard' }">← 返回</router-link>
        <h1>统计</h1>
      </div>
      <div class="range-tabs">
        <button
          v-for="r in RANGES"
          :key="r"
          :class="['range', { active: days === r }]"
          type="button"
          @click="setRange(r)"
        >
          {{ r }} 天
        </button>
      </div>
    </header>

    <p v-if="loading && !data" class="hint">加载中…</p>
    <p v-else-if="error" class="hint error">{{ error }}</p>

    <template v-else-if="data">
      <div class="summary-grid">
        <div class="summary-card">
          <span>最新体重</span>
          <strong>{{ fmt(summary.weight_latest, ' kg') }}</strong>
          <em v-if="summary.weight_change !== null">较区间起点 {{ sign(summary.weight_change) }} kg</em>
        </div>
        <div class="summary-card">
          <span>平均摄入</span>
          <strong>{{ fmt(summary.avg_intake, ' kcal') }}</strong>
          <em>每日平均</em>
        </div>
        <div class="summary-card">
          <span>平均热量平衡</span>
          <strong>{{ summary.avg_balance !== null ? sign(summary.avg_balance) + ' kcal' : '—' }}</strong>
          <em>摄入 − TDEE</em>
        </div>
        <div class="summary-card">
          <span>训练</span>
          <strong>{{ summary.workouts }} 次 · {{ summary.minutes }} 分钟</strong>
          <em>消耗 {{ summary.training_kcal }} kcal · +{{ summary.xp }} XP · {{ summary.active_days }} 个活跃日</em>
        </div>
      </div>

      <section class="card">
        <div class="card-head">
          <div>
            <p class="card-title">体重变化 (kg)</p>
            <p class="card-sub">按记录日期的体重；没有记录的日子不连线</p>
          </div>
        </div>
        <LineChart :values="weightValues" :labels="labels" color="#ef7aa8" unit="kg" />
      </section>

      <section class="card">
        <div class="card-head">
          <div>
            <p class="card-title">热量平衡 (kcal/天)</p>
            <p class="card-sub">高于 0 为过剩，低于 0 为赤字；±200 内为平衡；无明细的日期按饮食画像估算</p>
          </div>
        </div>
        <BarChart
          :values="balanceValues"
          :labels="labels"
          positive-color="#f0b45a"
          negative-color="#57d6b0"
          unit=""
        />
      </section>

      <section class="card">
        <div class="card-head">
          <div>
            <p class="card-title">每日训练消耗 (kcal)</p>
            <p class="card-sub">期间共 {{ summary.workouts }} 次训练、{{ summary.minutes }} 分钟</p>
          </div>
        </div>
        <BarChart
          :values="trainKcalValues"
          :labels="labels"
          positive-color="#a07cf5"
          negative-color="#a07cf5"
        />
      </section>
    </template>
  </div>
</template>

<style scoped>
.stats {
  max-width: 560px;
  margin: 0 auto;
  padding: 24px 20px 48px;
}

.page-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 20px;
}

.title-row {
  display: flex;
  align-items: center;
  gap: 14px;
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

.range-tabs {
  display: flex;
  gap: 6px;
  background: var(--bg-soft);
  padding: 4px;
  border-radius: 10px;
}

.range {
  border: 0;
  background: transparent;
  color: var(--muted);
  font-size: 12px;
  padding: 7px 10px;
  border-radius: 8px;
  cursor: pointer;
}

.range.active {
  background: var(--card-border);
  color: var(--text);
}

.hint {
  color: var(--muted);
  font-size: 13px;
}

.hint.error {
  color: var(--danger);
}

.summary-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
  margin-bottom: 16px;
}

.summary-card {
  background: var(--card);
  border: 1px solid var(--card-border);
  border-radius: var(--radius);
  padding: 14px 16px;
  display: flex;
  flex-direction: column;
  gap: 5px;
}

.summary-card span {
  font-size: 12px;
  color: var(--muted);
}

.summary-card strong {
  font-size: 17px;
}

.summary-card em {
  font-style: normal;
  font-size: 11px;
  color: var(--muted);
}

.card {
  background: var(--card);
  border: 1px solid var(--card-border);
  border-radius: var(--radius);
  padding: 18px 18px 10px;
  margin-bottom: 16px;
}

.card-head {
  display: flex;
  justify-content: space-between;
  align-items: flex-start;
  margin-bottom: 8px;
}

.card-title {
  margin: 0;
  font-size: 14px;
  font-weight: 600;
}

.card-sub {
  margin: 4px 0 0;
  font-size: 12px;
  color: var(--muted);
}

@media (min-width: 900px) {
  .stats {
    max-width: 980px;
    padding: 40px 32px 64px;
  }

  .summary-grid {
    grid-template-columns: repeat(4, 1fr);
  }
}
</style>
