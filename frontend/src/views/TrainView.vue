<script setup>
import { ref, reactive, computed, watch, onMounted } from 'vue'
import http from '../api/http'

const tab = ref('strength')
const exercises = ref([])
const muscleGroups = ref({})
const profile = ref(null)
const history = ref([])
const loading = ref(true)
const error = ref('')
const message = ref('')
const submitting = ref(false)
const result = ref(null)

const form = reactive({
  muscle_group: 'chest',
  exercise_key: '',
  sets: 3,
  reps: 10,
  weight_kg: '',
  minutes: 30,
  intensity: 'medium',
})

const showCustom = ref(false)
const customForm = reactive({
  name: '',
  muscle_group: 'chest',
  is_compound: false,
  is_bodyweight: false,
  met: '',
})

const INTENSITY_FACTORS = { low: 0.8, medium: 1.0, high: 1.3 }
const INTENSITY_LABELS = { low: '低', medium: '中', high: '高' }
const KCAL_POINTS = [
  [37, 0.42],
  [46, 0.54],
  [56, 0.7],
  [70, 0.98],
  [80, 1.42],
  [90, 1.82],
]

function kcalPerRep(pct) {
  if (pct <= 37) return 0.42
  if (pct >= 90) return 1.82
  for (let i = 0; i < KCAL_POINTS.length - 1; i++) {
    const [x1, y1] = KCAL_POINTS[i]
    const [x2, y2] = KCAL_POINTS[i + 1]
    if (pct >= x1 && pct <= x2) {
      return y1 + ((pct - x1) / (x2 - x1)) * (y2 - y1)
    }
  }
  return 0.98
}

const weight = computed(() => Number(profile.value?.weight_kg) || 0)

const currentList = computed(() => {
  const all = exercises.value
  if (tab.value === 'strength') {
    return all.filter((e) => e.type === 'strength' && e.muscle_group === form.muscle_group)
  }
  return all.filter((e) => e.type === tab.value)
})

const selectedExercise = computed(
  () => currentList.value.find((e) => e.key === form.exercise_key) || null
)

function ensureSelection() {
  if (!currentList.value.some((e) => e.key === form.exercise_key)) {
    form.exercise_key = currentList.value[0]?.key || ''
  }
}

watch([tab, () => form.muscle_group], ensureSelection)

const strengthPreview = computed(() => {
  const ex = selectedExercise.value
  if (!ex || tab.value !== 'strength') return { kcal: 0, xp: 0, volume: 0 }
  const sets = Math.max(0, Number(form.sets) || 0)
  const reps = Math.max(0, Number(form.reps) || 0)
  const isBw = !!ex.is_bodyweight
  const w = isBw ? 0 : Math.max(0, Number(form.weight_kg) || 0)
  let kcal = 0
  if (sets && reps) {
    if (isBw) {
      kcal = Math.round(sets * 9)
    } else if (w > 0) {
      const pct = 100 / (1 + reps / 30)
      kcal = Math.round(sets * reps * kcalPerRep(pct) * (ex.is_compound ? 1.1 : 0.9))
    }
  }
  const load = isBw ? weight.value * 0.6 : w
  const volume = sets * reps * load
  const xp = volume > 0 ? Math.round(Math.max(4, Math.min(80, volume / 100))) : 0
  return { kcal, xp, volume: Math.round(volume) }
})

const cardioPreview = computed(() => {
  const ex = selectedExercise.value
  if (!ex || tab.value === 'strength') return { kcal: 0, xp: 0 }
  const minutes = Math.max(0, Number(form.minutes) || 0)
  const met = ex.met ?? (tab.value === 'cardio' ? 5 : 2.5)
  const kcal = weight.value > 0 ? Math.round(((met * 3.5 * weight.value) / 200) * minutes) : 0
  const xp = Math.round(minutes * (INTENSITY_FACTORS[form.intensity] ?? 1))
  return { kcal, xp }
})

function hoursSince(value) {
  const t = new Date(String(value).replace(' ', 'T')).getTime()
  if (!Number.isFinite(t)) return 0
  return (Date.now() - t) / 3600000
}

const recoveryInfo = computed(() => {
  if (tab.value === 'strength') {
    const ex = selectedExercise.value
    if (!ex) return { multiplier: 1, hours: null, same_session: false }
    const last = history.value.find(
      (w) => w.type === 'strength' && w.muscle_group === ex.muscle_group
    )
    if (!last) return { multiplier: 1, hours: null, same_session: false }
    const h = hoursSince(last.performed_at)
    if (h < 3) return { multiplier: 1, hours: h, same_session: true }
    const multiplier = h < 24 ? 0.5 : h < 48 ? 0.75 : 1
    return { multiplier, hours: h, same_session: false }
  }
  if (tab.value === 'cardio' && form.intensity === 'high') {
    const last = history.value.find((w) => w.type === 'cardio' && w.intensity === 'high')
    if (!last) return { multiplier: 1, hours: null, same_session: false }
    const h = hoursSince(last.performed_at)
    const multiplier = h < 24 ? 0.5 : h < 48 ? 0.75 : 1
    return { multiplier, hours: h, same_session: false }
  }
  return { multiplier: 1, hours: null, same_session: false }
})

const windowMult = computed(() => {
  const p = profile.value
  if (!p) return 1.0
  const now = new Date()
  const mins = now.getHours() * 60 + now.getMinutes()
  const [sh, sm] = String(p.workout_start || '18:00').split(':').map(Number)
  const [eh, em] = String(p.workout_end || '22:00').split(':').map(Number)
  const s = sh * 60 + sm
  const e = eh * 60 + em
  const inside = s <= e ? mins >= s && mins <= e : mins >= s || mins <= e
  return inside ? 1.2 : 1.0
})

function todayStr() {
  const d = new Date()
  const m = String(d.getMonth() + 1).padStart(2, '0')
  const day = String(d.getDate()).padStart(2, '0')
  return `${d.getFullYear()}-${m}-${day}`
}

const dailyRemaining = computed(() => {
  const today = todayStr()
  const used = history.value
    .filter((w) => w.type === tab.value && String(w.performed_at).slice(0, 10) === today)
    .reduce((sum, w) => sum + (Number(w.xp_awarded) || 0), 0)
  return Math.max(0, 120 - used)
})

const preview = computed(() => {
  const base = tab.value === 'strength' ? strengthPreview.value : cardioPreview.value
  const raw = base.xp * windowMult.value * recoveryInfo.value.multiplier
  const xp = Math.round(Math.min(raw, dailyRemaining.value))
  return {
    kcal: base.kcal,
    baseXp: base.xp,
    xp,
    volume: base.volume ?? null,
  }
})

async function loadHistory() {
  const { data } = await http.get('/api/workouts.php')
  history.value = data.workouts || []
}

async function submit() {
  error.value = ''
  message.value = ''
  result.value = null
  if (!form.exercise_key) {
    error.value = '请选择动作'
    return
  }
  submitting.value = true
  try {
    const body = { exercise_key: form.exercise_key }
    if (tab.value === 'strength') {
      body.sets = Number(form.sets)
      body.reps = Number(form.reps)
      if (!selectedExercise.value?.is_bodyweight) {
        body.weight_kg = Number(form.weight_kg)
      }
    } else {
      body.minutes = Number(form.minutes)
      body.intensity = form.intensity
    }
    const { data } = await http.post('/api/workouts.php', body)
    result.value = data
    message.value = `已记录：${data.workout.exercise} · ${data.workout.kcal} kcal · +${data.result.xp_awarded} XP`
    await loadHistory()
  } catch (e) {
    error.value = e?.response?.data?.error || '记录失败，请检查输入'
  } finally {
    submitting.value = false
  }
}

async function removeWorkout(id) {
  if (!window.confirm('删除这条训练记录？（对应 XP 也会回退）')) return
  try {
    await http.delete(`/api/workouts.php?id=${id}`)
    if (result.value?.workout?.id === id) result.value = null
    await loadHistory()
  } catch (e) {
    error.value = e?.response?.data?.error || '删除失败'
  }
}

async function addCustom() {
  error.value = ''
  if (!customForm.name.trim()) {
    error.value = '请填写动作名称'
    return
  }
  try {
    const body = { type: tab.value, name: customForm.name.trim() }
    if (tab.value === 'strength') {
      body.muscle_group = customForm.muscle_group
      body.is_compound = customForm.is_compound
      body.is_bodyweight = customForm.is_bodyweight
    } else if (customForm.met !== '') {
      body.met = Number(customForm.met)
    }
    const { data } = await http.post('/api/exercises.php', body)
    exercises.value.push(data.exercise)
    if (tab.value === 'strength') form.muscle_group = customForm.muscle_group
    form.exercise_key = data.exercise.key
    showCustom.value = false
    customForm.name = ''
    customForm.met = ''
    customForm.is_compound = false
    customForm.is_bodyweight = false
  } catch (e) {
    error.value = e?.response?.data?.error || '添加失败'
  }
}

function exerciseLabel(ex) {
  if (ex.type !== 'strength') return ex.name
  const tags = []
  tags.push(ex.is_compound ? '复合' : '专项')
  if (ex.is_bodyweight) tags.push('自重')
  return `${ex.name}（${tags.join('·')}）`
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
    const [exRes, profRes, histRes] = await Promise.all([
      http.get('/api/exercises.php'),
      http.get('/api/profile.php'),
      http.get('/api/workouts.php'),
    ])
    exercises.value = exRes.data.exercises || []
    muscleGroups.value = exRes.data.muscle_groups || {}
    profile.value = profRes.data.profile || null
    history.value = histRes.data.workouts || []
    ensureSelection()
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
      <h1>训练记录</h1>
    </header>

    <p v-if="loading" class="hint">加载中…</p>

    <div v-else class="train-layout">
      <div class="left-col">
        <div class="tabs">
          <button :class="['tab', { active: tab === 'strength' }]" type="button" @click="tab = 'strength'">力量</button>
          <button :class="['tab', { active: tab === 'cardio' }]" type="button" @click="tab = 'cardio'">有氧</button>
          <button :class="['tab', { active: tab === 'focus' }]" type="button" @click="tab = 'focus'">专注</button>
        </div>

        <section class="card">
          <template v-if="tab === 'strength'">
            <div class="row">
              <label class="field">
                <span>肌群</span>
                <select v-model="form.muscle_group">
                  <option v-for="(label, key) in muscleGroups" :key="key" :value="key">{{ label }}</option>
                </select>
              </label>
              <label class="field">
                <span>动作</span>
                <select v-model="form.exercise_key">
                  <option v-for="ex in currentList" :key="ex.key" :value="ex.key">
                    {{ exerciseLabel(ex) }}{{ ex.custom ? ' · 自定义' : '' }}
                  </option>
                </select>
              </label>
            </div>

            <div class="row">
              <label class="field">
                <span>组数</span>
                <input v-model="form.sets" type="number" min="1" max="50" />
              </label>
              <label class="field">
                <span>每组次数</span>
                <input v-model="form.reps" type="number" min="1" max="200" />
              </label>
            </div>

            <label v-if="!selectedExercise?.is_bodyweight" class="field full">
              <span>重量 (kg，总重)</span>
              <input v-model="form.weight_kg" type="number" min="0.5" max="500" step="0.5" placeholder="总重量，如 70" />
            </label>
            <p v-if="!selectedExercise?.is_bodyweight" class="note">填总重量：杠铃含杆 + 两侧杠铃片之和；哑铃为双手合计。</p>
            <p v-else class="note">自重动作无需填重量，按体重 × 0.6 计算容量。</p>
          </template>

          <template v-else>
            <label class="field full">
              <span>动作</span>
              <select v-model="form.exercise_key">
                <option v-for="ex in currentList" :key="ex.key" :value="ex.key">
                  {{ ex.name }}{{ ex.custom ? ' · 自定义' : '' }}
                </option>
              </select>
            </label>

            <div class="row">
              <label class="field">
                <span>时长 (分钟)</span>
                <input v-model="form.minutes" type="number" min="1" max="600" />
              </label>
              <label class="field">
                <span>强度</span>
                <select v-model="form.intensity">
                  <option value="low">低（0.8×）</option>
                  <option value="medium">中（1.0×）</option>
                  <option value="high">高（1.3×）</option>
                </select>
              </label>
            </div>
          </template>

          <div class="preview">
            <div class="p-item">
              <span>估算消耗</span>
              <strong>{{ preview.kcal }} kcal</strong>
            </div>
            <div class="p-item">
              <span>预计 XP</span>
              <strong>+{{ preview.xp }}</strong>
            </div>
          </div>
          <p v-if="preview.baseXp !== preview.xp || windowMult > 1 || recoveryInfo.multiplier < 1" class="p-note">
            基础 {{ preview.baseXp }} XP
            <span v-if="windowMult > 1"> · 时段内 ×1.2</span>
            <span v-if="recoveryInfo.multiplier < 1"> · 恢复中 ×{{ recoveryInfo.multiplier }}</span>
          </p>
          <p v-if="recoveryInfo.multiplier < 1" class="warn">
            该肌群恢复中（距上次 {{ Math.round(recoveryInfo.hours) }} 小时），XP 打折；卡路里照常记录。
          </p>
          <p v-else-if="recoveryInfo.same_session" class="note">
            同一次训练课（3 小时内）连续记录，本次不计恢复折扣。
          </p>
          <p class="note">
            今日该属性已得 {{ 120 - dailyRemaining }} / 120 XP。消耗为估算值。
          </p>

          <p v-if="error" class="error">{{ error }}</p>
          <button class="submit" type="button" :disabled="submitting" @click="submit">
            {{ submitting ? '记录中…' : '记录训练' }}
          </button>
        </section>

        <div v-if="result" class="result-card">
          <p class="result-title">+{{ result.result.xp_awarded }} XP</p>
          <p class="result-sub">
            {{ result.workout.exercise }} · {{ result.workout.kcal }} kcal
            <span v-if="result.result.in_window"> · 时段内</span>
          </p>
          <p v-if="result.result.leveled_up" class="levelup">🎉 升级到 Lv{{ result.result.level_after }}</p>
          <p v-if="result.result.recovery_multiplier < 1" class="warn">
            恢复中 ×{{ result.result.recovery_multiplier }}，本次 XP 已打折
          </p>
          <p v-else-if="result.result.same_session" class="result-sub">同一训练课内，不计恢复折扣</p>
        </div>

        <section class="card custom-card">
          <button class="link-btn" type="button" @click="showCustom = !showCustom">
            {{ showCustom ? '收起自定义动作' : '+ 添加自定义动作' }}
          </button>
          <div v-if="showCustom" class="custom-form">
            <label class="field full">
              <span>动作名称</span>
              <input v-model="customForm.name" type="text" maxlength="32" placeholder="如 龙门架夹胸" />
            </label>
            <template v-if="tab === 'strength'">
              <label class="field full">
                <span>肌群</span>
                <select v-model="customForm.muscle_group">
                  <option v-for="(label, key) in muscleGroups" :key="key" :value="key">{{ label }}</option>
                </select>
              </label>
              <div class="checks">
                <label class="check"><input v-model="customForm.is_compound" type="checkbox" /> 复合动作</label>
                <label class="check"><input v-model="customForm.is_bodyweight" type="checkbox" /> 自重动作</label>
              </div>
            </template>
            <label v-else class="field full">
              <span>MET（可留空，默认 {{ tab === 'cardio' ? 5 : 2.5 }}）</span>
              <input v-model="customForm.met" type="number" min="1" max="20" step="0.1" />
            </label>
            <button class="submit small" type="button" @click="addCustom">添加到动作库</button>
          </div>
        </section>
      </div>

      <div class="right-col">
        <section class="card">
          <p class="card-title">训练历史</p>
          <p v-if="!history.length" class="hint">还没有记录，先在上面记一条吧。</p>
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
        </section>
      </div>
    </div>
  </div>
</template>

<style scoped>
.train {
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
}

.tabs {
  display: grid;
  grid-template-columns: 1fr 1fr 1fr;
  gap: 8px;
  background: var(--bg-soft);
  padding: 6px;
  border-radius: 12px;
  margin-bottom: 16px;
}

.tab {
  border: 0;
  background: transparent;
  color: var(--muted);
  padding: 10px;
  border-radius: 9px;
  font-size: 14px;
  cursor: pointer;
}

.tab.active {
  background: var(--card-border);
  color: var(--text);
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

.row {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 14px;
  margin-bottom: 14px;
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

.field.full {
  margin-bottom: 14px;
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

.preview {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 12px;
  margin-top: 6px;
}

.p-item {
  background: var(--bg-soft);
  border-radius: 12px;
  padding: 12px 14px;
  display: flex;
  flex-direction: column;
  gap: 6px;
}

.p-item span {
  font-size: 12px;
  color: var(--muted);
}

.p-item strong {
  font-size: 18px;
}

.p-note {
  margin: 10px 0 0;
  font-size: 12px;
  color: var(--muted);
}

.note {
  margin: 10px 0 0;
  font-size: 12px;
  color: var(--muted);
  line-height: 1.5;
}

.warn {
  margin: 8px 0 0;
  font-size: 12px;
  color: #f0b45a;
  line-height: 1.5;
}

.error {
  margin: 10px 0 0;
  color: var(--danger);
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

.submit.small {
  margin-top: 4px;
  padding: 12px;
  font-size: 14px;
}

.result-card {
  background: rgba(87, 214, 176, 0.08);
  border: 1px solid rgba(87, 214, 176, 0.4);
  border-radius: var(--radius);
  padding: 16px 20px;
  margin-bottom: 16px;
}

.result-title {
  margin: 0;
  font-size: 20px;
  font-weight: 700;
  color: var(--teal);
}

.result-sub {
  margin: 6px 0 0;
  font-size: 13px;
  color: var(--muted);
}

.levelup {
  margin: 8px 0 0;
  font-size: 14px;
  color: var(--pink);
  font-weight: 600;
}

.custom-card {
  padding: 16px 20px;
}

.link-btn {
  background: none;
  border: 0;
  color: var(--muted);
  font-size: 13px;
  cursor: pointer;
  padding: 0;
}

.link-btn:hover {
  color: var(--text);
}

.custom-form {
  margin-top: 14px;
}

.checks {
  display: flex;
  gap: 18px;
  margin-bottom: 14px;
}

.check {
  display: flex;
  align-items: center;
  gap: 8px;
  font-size: 13px;
  color: var(--text);
}

.check input {
  accent-color: var(--pink);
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

  .train-layout {
    display: grid;
    grid-template-columns: minmax(0, 1.05fr) minmax(0, 0.95fr);
    gap: 24px;
    align-items: start;
  }
}
</style>
