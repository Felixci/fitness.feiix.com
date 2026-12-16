<script setup>
import { ref, onMounted } from 'vue'
import http from '../api/http'

const history = ref([])
const loading = ref(true)
const error = ref('')

const INTENSITY_LABELS = { low: '低', medium: '中', high: '高' }

async function loadHistory() {
  const { data } = await http.get('/api/workouts.php')
  history.value = data.workouts || []
}

async function removeWorkout(id) {
  if (!window.confirm('删除这条训练记录？（对应 XP 也会回退）')) return
  try {
    await http.delete(`/api/workouts.php?id=${id}`)
    await loadHistory()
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

onMounted(async () => {
  try {
    await loadHistory()
  } catch (e) {
    error.value = e?.response?.data?.error || '加载失败，请刷新重试'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="train">
    <header class="page-header">
      <router-link class="back" :to="{ name: 'dashboard' }">← 返回</router-link>
      <h1>训练历史</h1>
      <router-link class="record-link" :to="{ name: 'dashboard' }">去打卡 →</router-link>
    </header>

    <p v-if="loading" class="hint">加载中…</p>
    <p v-else-if="error && !history.length" class="hint error">{{ error }}</p>

    <section v-else class="card">
      <p v-if="!history.length" class="hint">还没有训练记录，回首页顶部「打卡 · 记录训练」记一条吧。</p>
      <ul v-else class="history">
        <li v-for="w in history" :key="w.id" class="history-item">
          <div class="h-main">
            <span class="h-type" :class="w.type">{{ w.type === 'strength' ? '力量' : w.type === 'cardio' ? '有氧' : '专注' }}</span>
            <span class="h-title">{{ historyTitle(w) }}</span>
          </div>
          <div class="h-meta">
            {{ fmtTime(w.performed_at) }} · {{ w.kcal }} kcal · +{{ w.xp_awarded }} XP
            <span v-if="w.in_window"> · 时段内</span>
          </div>
          <button class="del" type="button" @click="removeWorkout(w.id)">删除</button>
        </li>
      </ul>
      <p v-if="error" class="hint error">{{ error }}</p>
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

.record-link {
  margin-left: auto;
  color: var(--muted);
  font-size: 13px;
  text-decoration: none;
}

.record-link:hover {
  color: var(--text);
}

.hint {
  color: var(--muted);
  font-size: 13px;
  line-height: 1.6;
}

.hint.error {
  color: var(--danger);
}

.card {
  background: var(--card);
  border: 1px solid var(--card-border);
  border-radius: var(--radius);
  padding: 20px;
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
  align-items: center;
  gap: 8px;
  padding-right: 44px;
}

.h-type {
  font-size: 11px;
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
  font-size: 14px;
  font-weight: 500;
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
}
</style>
