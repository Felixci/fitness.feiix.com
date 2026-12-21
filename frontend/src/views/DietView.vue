<script setup>
import { ref, reactive, computed, onMounted, onUnmounted } from 'vue'
import { useRoute } from 'vue-router'
import http from '../api/http'

const route = useRoute()
const isDesktop = ref(false)
let mediaQuery = null

function updateDesktop() {
  isDesktop.value = mediaQuery ? mediaQuery.matches : false
}

const isManage = computed(() => route.name === 'diet-manage')
const showBalance = computed(() => isDesktop.value || !isManage.value)
const showManage = computed(() => isDesktop.value || isManage.value)
const backTarget = computed(() => (isManage.value ? { name: 'diet' } : { name: 'dashboard' }))
const pageTitle = computed(() => (isManage.value ? '饮食记录与画像' : '饮食'))

const SLOT_LABELS = { breakfast: '早餐', lunch: '午餐', dinner: '晚餐', snack: '加餐' }

const PRESETS = {
  home: {
    breakfast: { name: '豆浆鸡蛋包子', kcal: 400, protein_g: 20 },
    lunch: { name: '米饭鸡胸青菜', kcal: 700, protein_g: 45 },
    dinner: { name: '面条牛肉', kcal: 650, protein_g: 35 },
    snack: { name: '牛奶水果', kcal: 150, protein_g: 8 },
  },
  takeout: {
    breakfast: { name: '包子/三明治', kcal: 350, protein_g: 15 },
    lunch: { name: '外卖盖饭/快餐', kcal: 850, protein_g: 40 },
    dinner: { name: '外卖/炒菜', kcal: 800, protein_g: 40 },
    snack: { name: '饮料/零食', kcal: 200, protein_g: 5 },
  },
  light: {
    breakfast: { name: '燕麦酸奶', kcal: 300, protein_g: 18 },
    lunch: { name: '轻食沙拉', kcal: 550, protein_g: 40 },
    dinner: { name: '鸡胸鱼+蔬菜', kcal: 450, protein_g: 38 },
    snack: { name: '水果', kcal: 100, protein_g: 2 },
  },
}

const slots = ref([])
const meals = ref([])
const tdee = ref(null)
const loading = ref(true)
const error = ref('')
const message = ref('')
const saving = ref(false)

const mealForm = reactive({ name: '', kcal: '', protein_g: '', slot: '' })

function localDateStr(d = new Date()) {
  const m = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')
  return `${d.getFullYear()}-${m}-${day}`
}

const today = localDateStr()

const todayMeals = computed(() =>
  meals.value.filter((m) => String(m.eaten_at).slice(0, 10) === today)
)

const recordedKcal = computed(() => todayMeals.value.reduce((s, m) => s + (Number(m.kcal) || 0), 0))
const recordedProtein = computed(
  () => Math.round(todayMeals.value.reduce((s, m) => s + (Number(m.protein_g) || 0), 0) * 10) / 10
)

const baselineKcal = computed(() => slots.value.reduce((s, x) => s + (Number(x.kcal) || 0), 0))
const baselineProtein = computed(
  () => Math.round(slots.value.reduce((s, x) => s + (Number(x.protein_g) || 0), 0) * 10) / 10
)

const configured = computed(() =>
  slots.value.some((s) => (Number(s.kcal) || 0) > 0 || String(s.name || '').trim() !== '')
)

const effective = computed(() => {
  if (todayMeals.value.length > 0) {
    return { kcal: recordedKcal.value, protein: recordedProtein.value, source: 'recorded' }
  }
  if (configured.value) {
    return { kcal: baselineKcal.value, protein: baselineProtein.value, source: 'estimated' }
  }
  return { kcal: null, protein: null, source: 'none' }
})

const balance = computed(() =>
  effective.value.kcal !== null && tdee.value !== null ? effective.value.kcal - tdee.value : null
)

const balanceStatus = computed(() => {
  if (balance.value === null) return null
  if (balance.value < -200) return 'deficit'
  if (balance.value > 200) return 'surplus'
  return 'balanced'
})

const balanceLabel = computed(
  () =>
    ({
      deficit: '赤字 · 体重倾向下降',
      balanced: '平衡 · 体重稳定',
      surplus: '过剩 · 体重倾向上升',
    }[balanceStatus.value] || '')
)

const balanceColor = computed(
  () =>
    ({
      deficit: 'var(--teal)',
      balanced: 'var(--text)',
      surplus: '#f0b45a',
    }[balanceStatus.value] || 'var(--text)')
)

const sourceLabel = computed(
  () =>
    ({
      recorded: '已记录',
      estimated: '按画像估算',
    }[effective.value.source] || '')
)

const loggedSlots = computed(
  () => new Set(todayMeals.value.map((m) => m.slot).filter(Boolean))
)

const missingProfileSlots = computed(() =>
  slots.value.filter(
    (s) =>
      ((Number(s.kcal) || 0) > 0 || String(s.name || '').trim() !== '') &&
      !loggedSlots.value.has(s.slot)
  )
)

const partial = computed(
  () => todayMeals.value.length > 0 && missingProfileSlots.value.length > 0
)

const baselineDiff = computed(() =>
  tdee.value !== null ? baselineKcal.value - tdee.value : null
)

async function loadAll() {
  const [dpRes, mealsRes, profRes] = await Promise.all([
    http.get('/api/diet-profile.php'),
    http.get('/api/meals.php'),
    http.get('/api/profile.php'),
  ])
  slots.value = (dpRes.data.profile?.slots || []).map((s) => ({ ...s }))
  meals.value = mealsRes.data.meals || []
  tdee.value = profRes.data.metrics?.tdee_kcal ?? null
}

async function postMeal(payload) {
  const { data } = await http.post('/api/meals.php', payload)
  meals.value.unshift(data.meal)
}

async function logTodayFromProfile() {
  error.value = ''
  message.value = ''
  const items = slots.value.filter(
    (s) => (Number(s.kcal) || 0) > 0 || String(s.name || '').trim() !== ''
  )
  if (!items.length) {
    error.value = '请先设置饮食画像'
    return
  }
  try {
    for (const s of items) {
      await postMeal({
        name: String(s.name || '').trim() || s.label,
        kcal: Number(s.kcal) || 0,
        protein_g: Number(s.protein_g) || 0,
        slot: s.slot,
      })
    }
    message.value = '已按画像记录今天'
  } catch (e) {
    error.value = e?.response?.data?.error || '记录失败'
  }
}

async function fillMissing() {
  error.value = ''
  message.value = ''
  try {
    for (const s of missingProfileSlots.value) {
      await postMeal({
        name: String(s.name || '').trim() || s.label,
        kcal: Number(s.kcal) || 0,
        protein_g: Number(s.protein_g) || 0,
        slot: s.slot,
      })
    }
    message.value = '已补齐其余餐次'
  } catch (e) {
    error.value = e?.response?.data?.error || '补齐失败'
  }
}

async function addMeal() {
  error.value = ''
  message.value = ''
  if (!String(mealForm.name).trim()) {
    error.value = '请填写食物名称'
    return
  }
  try {
    await postMeal({
      name: String(mealForm.name).trim(),
      kcal: Number(mealForm.kcal) || 0,
      protein_g: Number(mealForm.protein_g) || 0,
      slot: mealForm.slot || null,
    })
    mealForm.name = ''
    mealForm.kcal = ''
    mealForm.protein_g = ''
    mealForm.slot = ''
    message.value = '已添加'
  } catch (e) {
    error.value = e?.response?.data?.error || '添加失败'
  }
}

async function removeMeal(id) {
  if (!window.confirm('删除这条饮食记录？')) return
  error.value = ''
  try {
    await http.delete(`/api/meals.php?id=${id}`)
    meals.value = meals.value.filter((m) => m.id !== id)
  } catch (e) {
    error.value = e?.response?.data?.error || '删除失败'
  }
}

async function saveProfile() {
  error.value = ''
  message.value = ''
  saving.value = true
  try {
    const payload = {
      slots: slots.value.map((s) => ({
        slot: s.slot,
        name: String(s.name || '').trim(),
        kcal: Number(s.kcal) || 0,
        protein_g: Number(s.protein_g) || 0,
      })),
    }
    const { data } = await http.put('/api/diet-profile.php', payload)
    slots.value = (data.profile?.slots || []).map((s) => ({ ...s }))
    message.value = '饮食画像已保存'
  } catch (e) {
    error.value = e?.response?.data?.error || '保存失败'
  } finally {
    saving.value = false
  }
}

function applyPreset(key) {
  const preset = PRESETS[key]
  slots.value.forEach((s) => {
    const p = preset[s.slot]
    if (p) {
      s.name = p.name
      s.kcal = p.kcal
      s.protein_g = p.protein_g
    }
  })
  message.value = '已填入模板，记得点「保存画像」'
}

function generateFromTDEE() {
  error.value = ''
  if (!tdee.value) {
    error.value = '请先在资料中完善身高体重，才能计算 TDEE'
    return
  }
  const ratios = { breakfast: 0.25, lunch: 0.35, dinner: 0.3, snack: 0.1 }
  slots.value.forEach((s) => {
    s.kcal = Math.round(tdee.value * ratios[s.slot])
    if (!String(s.name || '').trim()) {
      s.name = s.label
    }
  })
  message.value = '已按 TDEE 生成，记得点「保存画像」'
}

onMounted(async () => {
  mediaQuery = window.matchMedia('(min-width: 900px)')
  updateDesktop()
  mediaQuery.addEventListener('change', updateDesktop)
  try {
    await loadAll()
  } catch (e) {
    error.value = e?.response?.data?.error || '加载失败，请刷新重试'
  } finally {
    loading.value = false
  }
})

onUnmounted(() => {
  if (mediaQuery) {
    mediaQuery.removeEventListener('change', updateDesktop)
  }
})
</script>

<template>
  <div class="diet">
    <header class="page-header">
      <router-link class="back" :to="backTarget">← 返回</router-link>
      <h1>{{ pageTitle }}</h1>
    </header>

    <p v-if="loading" class="hint">加载中…</p>

    <template v-else>
      <p v-if="error" class="error">{{ error }}</p>
      <p v-if="message" class="success">{{ message }}</p>

      <div class="diet-layout">
        <div class="left-col">
          <section v-if="showBalance" class="card">
            <p class="card-title">今日热量平衡</p>

          <div class="balance-grid">
            <div class="b-item">
              <span>今日摄入</span>
              <strong v-if="effective.kcal !== null">{{ effective.kcal }} kcal</strong>
              <strong v-else>—</strong>
              <em v-if="sourceLabel">{{ sourceLabel }}</em>
            </div>
            <div class="b-item">
              <span>每日消耗 (TDEE)</span>
              <strong>{{ tdee ?? '—' }} kcal</strong>
              <em>按资料估算</em>
            </div>
            <div class="b-item full">
              <span>热量平衡</span>
              <strong v-if="balance !== null" :style="{ color: balanceColor }">
                {{ balance > 0 ? '+' : '' }}{{ balance }} kcal
              </strong>
              <strong v-else>—</strong>
              <em v-if="balanceLabel">{{ balanceLabel }}</em>
            </div>
          </div>

          <p v-if="effective.source === 'none'" class="note">
            还没有设置饮食画像。在右侧设置「典型一天」，系统会按它估算每日摄入；不设也可以只记具体饮食。
          </p>
          <p v-else-if="effective.protein !== null" class="note">
            蛋白质约 {{ effective.protein }} g（参考：1.6–2.2 g/kg ≈ 100–139 g/天）
          </p>

          <div class="actions-row">
            <button
              class="btn primary"
              type="button"
              :disabled="!configured"
              @click="logTodayFromProfile"
            >
              按画像记录今天
            </button>
          </div>

          <div v-if="partial" class="partial">
            <p>今日只记录了部分餐次（{{ loggedSlots.size }} 个餐次），当前按明细合计计算。</p>
            <button class="btn ghost-btn" type="button" @click="fillMissing">按画像补齐其余餐</button>
          </div>
          </section>

          <router-link
            v-if="!isDesktop && !isManage"
            class="manage-entry"
            :to="{ name: 'diet-manage' }"
          >
            <span>饮食记录与画像</span>
            <span class="entry-arrow">›</span>
          </router-link>

          <section v-if="showManage" class="card">
            <p class="card-title">今日记录</p>
          <p v-if="!todayMeals.length" class="hint">
            今天还没有明细记录；当前{{ configured ? '按画像估算' : '无摄入数据' }}。
          </p>
          <ul v-else class="meal-list">
            <li v-for="m in todayMeals" :key="m.id" class="meal-item">
              <div>
                <span class="meal-slot">{{ SLOT_LABELS[m.slot] || '未分餐' }}</span>
                <span class="meal-name">{{ m.name }}</span>
              </div>
              <div class="meal-meta">
                {{ m.kcal }} kcal<template v-if="m.protein_g"> · {{ m.protein_g }} g 蛋白</template>
                · {{ String(m.eaten_at).slice(11, 16) }}
              </div>
              <button class="del" type="button" @click="removeMeal(m.id)">删除</button>
            </li>
          </ul>

          <div class="add-meal">
            <div class="row">
              <label class="field">
                <span>食物名称</span>
                <input v-model="mealForm.name" type="text" maxlength="64" placeholder="如 鸡胸肉 150g" />
              </label>
              <label class="field">
                <span>餐次（可选）</span>
                <select v-model="mealForm.slot">
                  <option value="">未分餐</option>
                  <option value="breakfast">早餐</option>
                  <option value="lunch">午餐</option>
                  <option value="dinner">晚餐</option>
                  <option value="snack">加餐</option>
                </select>
              </label>
            </div>
            <div class="row">
              <label class="field">
                <span>热量 (kcal)</span>
                <input v-model="mealForm.kcal" type="number" min="0" max="5000" placeholder="如 250" />
              </label>
              <label class="field">
                <span>蛋白质 (g，可选)</span>
                <input v-model="mealForm.protein_g" type="number" min="0" max="300" step="0.1" placeholder="如 30" />
              </label>
            </div>
            <button class="btn primary" type="button" @click="addMeal">添加一笔</button>
          </div>
        </section>
      </div>

      <div v-if="showManage" class="right-col">
        <section class="card">
          <p class="card-title">我的饮食画像（典型一天）</p>
          <p class="hint">
            正常一天不记录时，系统按这里的合计估算摄入。想精确记录某天时，再在左侧添加。
          </p>

          <div class="slot-list">
            <div v-for="s in slots" :key="s.slot" class="slot-row">
              <span class="slot-label">{{ s.label }}</span>
              <input class="slot-name" v-model="s.name" type="text" maxlength="64" placeholder="大概吃什么" />
              <input class="slot-kcal" v-model="s.kcal" type="number" min="0" max="5000" placeholder="kcal" />
              <input class="slot-protein" v-model="s.protein_g" type="number" min="0" max="300" step="0.1" placeholder="蛋白g" />
            </div>
          </div>

          <div class="sum-line">
            <span>基线合计：<strong>{{ baselineKcal }} kcal</strong></span>
            <span>蛋白 {{ baselineProtein }} g</span>
          </div>
          <p v-if="tdee !== null" class="note">
            对比每日消耗 {{ tdee }} kcal：
            <template v-if="baselineKcal === 0">尚未填写</template>
            <template v-else>
              {{ baselineDiff > 0 ? '+' : '' }}{{ baselineDiff }} kcal（{{
                baselineDiff < -200 ? '赤字' : baselineDiff > 200 ? '过剩' : '平衡'
              }}）
            </template>
          </p>

          <div class="preset-row">
            <button class="btn ghost-btn" type="button" @click="applyPreset('home')">家常吃</button>
            <button class="btn ghost-btn" type="button" @click="applyPreset('takeout')">外卖为主</button>
            <button class="btn ghost-btn" type="button" @click="applyPreset('light')">轻食少油</button>
            <button class="btn ghost-btn" type="button" @click="generateFromTDEE">按 TDEE 生成</button>
          </div>

          <button class="btn primary" type="button" :disabled="saving" @click="saveProfile">
            {{ saving ? '保存中…' : '保存画像' }}
          </button>
        </section>
      </div>
      </div>
    </template>
  </div>
</template>

<style scoped>
.diet {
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

.balance-grid {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
}

.b-item {
  background: var(--bg-soft);
  border-radius: 12px;
  padding: 12px 14px;
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.b-item.full {
  grid-column: 1 / -1;
}

.b-item span {
  font-size: 12px;
  color: var(--muted);
}

.b-item strong {
  font-size: 18px;
}

.b-item em {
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

.actions-row {
  margin-top: 14px;
}

.btn {
  border: 0;
  border-radius: 12px;
  padding: 12px 16px;
  font-size: 14px;
  font-weight: 600;
  cursor: pointer;
}

.btn.primary {
  width: 100%;
  color: #fff;
  background: linear-gradient(135deg, var(--pink), var(--purple));
}

.btn.primary:disabled {
  opacity: 0.5;
  cursor: default;
}

.btn.ghost-btn {
  background: var(--bg-soft);
  border: 1px solid var(--card-border);
  color: var(--text);
  font-weight: 500;
  padding: 9px 12px;
  font-size: 13px;
}

.partial {
  margin-top: 14px;
  background: rgba(240, 180, 90, 0.08);
  border: 1px solid rgba(240, 180, 90, 0.4);
  border-radius: 12px;
  padding: 12px 14px;
  font-size: 13px;
}

.partial p {
  margin: 0 0 10px;
  color: #f0b45a;
  line-height: 1.5;
}

.manage-entry {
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

.manage-entry:hover {
  border-color: rgba(255, 255, 255, 0.18);
}

.entry-arrow {
  color: var(--muted);
  font-size: 18px;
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

.meal-list {
  list-style: none;
  margin: 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.meal-item {
  position: relative;
  background: var(--bg-soft);
  border-radius: 12px;
  padding: 12px 14px;
  padding-right: 48px;
}

.meal-slot {
  font-size: 11px;
  color: var(--teal);
  margin-right: 8px;
}

.meal-name {
  font-size: 14px;
  font-weight: 500;
}

.meal-meta {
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

.add-meal {
  margin-top: 18px;
  padding-top: 16px;
  border-top: 1px solid var(--card-border);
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

.field select {
  padding-right: 30px;
  line-height: 44px;
  background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 8'%3E%3Cpath d='M1 1.5l5 5 5-5' fill='none' stroke='%238b8b99' stroke-width='1.6' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
  background-repeat: no-repeat;
  background-position: right 11px center;
  background-size: 11px 7px;
  text-overflow: ellipsis;
}

.field input:focus,
.field select:focus {
  border-color: var(--pink);
}

.slot-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-top: 14px;
}

.slot-row {
  display: grid;
  grid-template-columns: 44px 1fr 1fr;
  grid-template-areas:
    'label name name'
    'label kcal protein';
  gap: 8px;
  align-items: center;
}

.slot-label {
  grid-area: label;
  font-size: 13px;
  color: var(--muted);
}

.slot-name {
  grid-area: name;
}

.slot-kcal {
  grid-area: kcal;
}

.slot-protein {
  grid-area: protein;
}

.slot-row input {
  background: var(--bg-soft);
  border: 1px solid var(--card-border);
  border-radius: 10px;
  padding: 9px 10px;
  color: var(--text);
  font-size: 16px;
  outline: none;
  width: 100%;
  min-width: 0;
}

.slot-row input:focus {
  border-color: var(--pink);
}

.sum-line {
  display: flex;
  justify-content: space-between;
  margin-top: 14px;
  font-size: 13px;
  color: var(--muted);
}

.sum-line strong {
  color: var(--text);
}

.preset-row {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin: 14px 0;
}

@media (min-width: 900px) {
  .diet {
    max-width: 1040px;
    padding: 40px 32px 64px;
  }

  .diet-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.05fr) minmax(0, 0.95fr);
    gap: 24px;
    align-items: start;
  }

  .slot-row {
    grid-template-columns: 44px 1fr 74px 74px;
    grid-template-areas: 'label name kcal protein';
  }
}
</style>
