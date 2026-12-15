<script setup>
import { ref, computed, onMounted } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import http from '../api/http'

const route = useRoute()
const router = useRouter()
const type = computed(() => String(route.params.type || ''))

const META = {
  strength: { name: '力量', color: '#ef7aa8', icon: '♥' },
  cardio: { name: '有氧', color: '#57d6b0', icon: '⚡' },
  focus: { name: '专注', color: '#a07cf5', icon: '◎' },
}

const meta = computed(() => META[type.value] || META.strength)
const data = ref(null)
const loading = ref(true)
const error = ref('')

const exercises = computed(() => data.value?.exercises || [])
const recent = computed(() => data.value?.recent || [])
const muscleGroups = computed(() => data.value?.muscle_groups || {})

const groupedExercises = computed(() => {
  if (type.value !== 'strength') return []
  return Object.keys(muscleGroups.value)
    .map((key) => ({
      key,
      label: muscleGroups.value[key],
      items: exercises.value.filter((e) => e.muscle_group === key),
    }))
    .filter((g) => g.items.length)
})

function fmtTime(v) {
  return String(v || '').slice(0, 16)
}

function historyTitle(w) {
  if (type.value === 'strength') {
    const parts = [`${w.sets}组×${w.reps}次`]
    if (w.weight_kg) parts.push(`${w.weight_kg}kg`)
    return `${w.exercise} · ${parts.join(' · ')}`
  }
  const map = { low: '低', medium: '中', high: '高' }
  return `${w.exercise} · ${w.minutes}分钟 · ${map[w.intensity] || ''}`
}

onMounted(async () => {
  if (!META[type.value]) {
    router.replace({ name: 'dashboard' })
    return
  }
  try {
    const res = await http.get(`/api/attribute.php?type=${type.value}`)
    data.value = res.data
  } catch (e) {
    error.value = e?.response?.data?.error || '加载失败，请刷新重试'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="attr-more">
    <header class="page-header">
      <router-link class="back" :to="{ name: 'attr', params: { type } }">← 返回</router-link>
      <h1>
        <span class="head-icon" :style="{ color: meta.color }">{{ meta.icon }}</span>
        {{ meta.name }} · 更多
      </h1>
    </header>

    <p v-if="loading" class="hint">加载中…</p>
    <p v-else-if="error" class="hint error">{{ error }}</p>

    <div v-else-if="data" class="more-layout">
      <section class="card">
        <p class="card-title">推荐动作</p>
        <template v-if="type === 'strength'">
          <div v-for="g in groupedExercises" :key="g.key" class="ex-group">
            <p class="ex-group-title">{{ g.label }}</p>
            <ul class="ex-list">
              <li v-for="e in g.items" :key="e.key" class="ex-item">
                <span class="ex-name">{{ e.name }}</span>
                <span class="ex-tag">{{ e.is_compound ? '复合' : '专项' }}</span>
                <span v-if="e.is_bodyweight" class="ex-tag">自重</span>
              </li>
            </ul>
          </div>
        </template>
        <ul v-else class="ex-list">
          <li v-for="e in exercises" :key="e.key" class="ex-item">
            <span class="ex-name">{{ e.name }}</span>
            <span class="ex-tag">MET {{ e.met }}</span>
          </li>
        </ul>
      </section>

      <section class="card">
        <p class="card-title">最近记录</p>
        <p v-if="!recent.length" class="hint">还没有该属性的训练记录。</p>
        <ul v-else class="his-list">
          <li v-for="w in recent" :key="w.id" class="his-item">
            <div class="his-title">{{ historyTitle(w) }}</div>
            <div class="his-meta">
              {{ fmtTime(w.performed_at) }} · {{ w.kcal }} kcal · +{{ w.xp_awarded }} XP
            </div>
          </li>
        </ul>
      </section>
    </div>
  </div>
</template>

<style scoped>
.attr-more {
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
  .attr-more {
    max-width: 1040px;
    padding: 40px 32px 64px;
  }

  .more-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.05fr) minmax(0, 0.95fr);
    gap: 24px;
    align-items: start;
  }
}
</style>
