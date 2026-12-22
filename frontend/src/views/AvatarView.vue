<script setup>
import { ref, reactive, computed, watch, onMounted, onBeforeUnmount } from 'vue'
import { useRouter } from 'vue-router'
import http from '../api/http'
import { auth } from '../stores/auth'

const router = useRouter()

/* ================= 页面加载门控：数据齐了再一次性渲染，避免先出头像再出记录 ================= */
const loading = ref(true)

/* ================= 记录训练（独立接口 /api/checkin.php） ================= */
const tab = ref('strength')
const exercises = ref([])
const muscleGroups = ref({})
const profile = ref(null)
// 服务端返回的摘要：各肌群/高强度有氧最近训练时间 + 各类型按日已得 XP（替代原 100 条历史）
const recovery = ref({ strength: {}, cardio_high: null })
const xpByTypeDate = ref({ strength: {}, cardio: {}, focus: {} })
const formError = ref('')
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
      const loadFactor = weight.value > 0 ? Math.max(0.5, Math.min(2.0, w / (0.6 * weight.value))) : 1
      kcal = Math.round(sets * reps * kcalPerRep(pct) * (ex.is_compound ? 1.1 : 0.9) * loadFactor)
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
  const netMet = Math.max(0, met - 1)
  const kcal = weight.value > 0 ? Math.round(((netMet * 3.5 * weight.value) / 200) * minutes) : 0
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
    const lastAt = recovery.value.strength?.[ex.muscle_group]
    if (!lastAt) return { multiplier: 1, hours: null, same_session: false }
    const h = hoursSince(lastAt)
    if (h < 3) return { multiplier: 1, hours: h, same_session: true }
    const multiplier = h < 24 ? 0.5 : h < 48 ? 0.75 : 1
    return { multiplier, hours: h, same_session: false }
  }
  if (tab.value === 'cardio' && form.intensity === 'high') {
    const lastAt = recovery.value.cardio_high
    if (!lastAt) return { multiplier: 1, hours: null, same_session: false }
    const h = hoursSince(lastAt)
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
  const used = Number(xpByTypeDate.value?.[tab.value]?.[today]) || 0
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

async function refreshCheckinData() {
  const { data } = await http.get('/api/checkin.php')
  exercises.value = data.exercises || []
  muscleGroups.value = data.muscle_groups || {}
  profile.value = data.profile || null
  recovery.value = data.recovery || { strength: {}, cardio_high: null }
  xpByTypeDate.value = data.xp_by_type_date || { strength: {}, cardio: {}, focus: {} }
  ensureSelection()
}

async function submit() {
  formError.value = ''
  result.value = null
  if (!form.exercise_key) {
    formError.value = '请选择动作'
    return
  }
  submitting.value = true
  try {
    const body = { exercise_key: form.exercise_key, action: 'record' }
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
    const { data } = await http.post('/api/checkin.php', body)
    result.value = data
    await refreshCheckinData()
  } catch (e) {
    formError.value = e?.response?.data?.error || '记录失败，请检查输入'
  } finally {
    submitting.value = false
  }
}

async function addCustom() {
  formError.value = ''
  if (!customForm.name.trim()) {
    formError.value = '请填写动作名称'
    return
  }
  try {
    const body = { action: 'exercise', type: tab.value, name: customForm.name.trim() }
    if (tab.value === 'strength') {
      body.muscle_group = customForm.muscle_group
      body.is_compound = customForm.is_compound
      body.is_bodyweight = customForm.is_bodyweight
    } else if (customForm.met !== '') {
      body.met = Number(customForm.met)
    }
    const { data } = await http.post('/api/checkin.php', body)
    exercises.value.push(data.exercise)
    if (tab.value === 'strength') form.muscle_group = customForm.muscle_group
    form.exercise_key = data.exercise.key
    showCustom.value = false
    customForm.name = ''
    customForm.met = ''
    customForm.is_compound = false
    customForm.is_bodyweight = false
  } catch (e) {
    formError.value = e?.response?.data?.error || '添加失败'
  }
}

function exerciseLabel(ex) {
  if (ex.type !== 'strength') return ex.name
  const tags = []
  tags.push(ex.is_compound ? '复合' : '专项')
  if (ex.is_bodyweight) tags.push('自重')
  if (ex.custom) tags.push('自定义')
  return `${ex.name}（${tags.join('·')}）`
}

/* ================= 头像（独立接口 /api/avatar.php） ================= */
const fileInput = ref(null)
const selectedFile = ref(null)
const previewUrl = ref('')
const uploading = ref(false)
const avatarMessage = ref('')
const avatarError = ref('')

const avatarUrl = computed(() => auth.user?.avatar || '')
const userInitial = computed(() => {
  const name = String(auth.user?.username || '健')
  return name.slice(0, 1).toUpperCase()
})

function clearPreview() {
  if (previewUrl.value) {
    URL.revokeObjectURL(previewUrl.value)
    previewUrl.value = ''
  }
}

function pickFile() {
  avatarError.value = ''
  avatarMessage.value = ''
  fileInput.value?.click()
}

function onFileChange(event) {
  avatarError.value = ''
  avatarMessage.value = ''
  const file = event.target.files?.[0]
  if (!file) return
  if (!/^image\/(jpeg|png|webp|gif)$/.test(file.type)) {
    avatarError.value = '仅支持 JPG / PNG / WebP / GIF 图片'
    selectedFile.value = null
    clearPreview()
    event.target.value = ''
    return
  }
  if (file.size > 2 * 1024 * 1024) {
    avatarError.value = '图片太大，最大 2MB'
    selectedFile.value = null
    clearPreview()
    event.target.value = ''
    return
  }
  clearPreview()
  selectedFile.value = file
  previewUrl.value = URL.createObjectURL(file)
}

async function uploadAvatar() {
  if (!selectedFile.value) return
  avatarError.value = ''
  avatarMessage.value = ''
  uploading.value = true
  try {
    const fd = new FormData()
    fd.append('avatar', selectedFile.value)
    const { data } = await http.post('/api/avatar.php', fd, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
    if (auth.user) auth.user.avatar = data.avatar
    selectedFile.value = null
    clearPreview()
    if (fileInput.value) fileInput.value.value = ''
    avatarMessage.value = '头像已更新'
  } catch (e) {
    avatarError.value = e?.response?.data?.error || '上传失败，请重试'
  } finally {
    uploading.value = false
  }
}

async function resetAvatar() {
  if (!auth.user?.avatar || uploading.value) return
  if (!window.confirm('恢复为默认头像？')) return
  avatarError.value = ''
  avatarMessage.value = ''
  uploading.value = true
  try {
    await http.delete('/api/avatar.php')
    if (auth.user) auth.user.avatar = null
    selectedFile.value = null
    clearPreview()
    avatarMessage.value = '已恢复默认头像'
  } catch (e) {
    avatarError.value = e?.response?.data?.error || '操作失败，请重试'
  } finally {
    uploading.value = false
  }
}

onMounted(async () => {
  window.scrollTo(0, 0)
  try {
    await refreshCheckinData()
  } catch (e) {
    formError.value = e?.response?.data?.error || '加载失败，请刷新重试'
  } finally {
    loading.value = false
  }
})

onBeforeUnmount(clearPreview)
</script>

<template>
  <div class="avatar-page">
    <header class="page-header">
      <button class="back" type="button" @click="router.push({ name: 'dashboard' })">← 返回</button>
      <div class="header-links">
        <router-link class="body-link" :to="{ name: 'body' }">身体数据 →</router-link>
        <router-link class="body-link" :to="{ name: 'diet-ai' }">AI 饮食 →</router-link>
      </div>
    </header>

    <p v-if="loading" class="hint">加载中…</p>

    <template v-else>
      <section class="card">
        <p class="card-title">记录训练</p>

        <div class="tabs">
          <button :class="['tab', { active: tab === 'strength' }]" type="button" @click="tab = 'strength'">力量</button>
          <button :class="['tab', { active: tab === 'cardio' }]" type="button" @click="tab = 'cardio'">有氧</button>
          <button :class="['tab', { active: tab === 'focus' }]" type="button" @click="tab = 'focus'">专注</button>
        </div>

        <template v-if="tab === 'strength'">
          <label class="field full">
            <span>肌群</span>
            <select v-model="form.muscle_group">
              <option v-for="(label, key) in muscleGroups" :key="key" :value="key">{{ label }}</option>
            </select>
          </label>
          <label class="field full">
            <span>动作</span>
            <select v-model="form.exercise_key">
              <option v-for="ex in currentList" :key="ex.key" :value="ex.key">
                {{ exerciseLabel(ex) }}
              </option>
            </select>
          </label>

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
        <p class="note">今日该属性已得 {{ 120 - dailyRemaining }} / 120 XP。消耗为估算值。</p>

        <p v-if="formError" class="error">{{ formError }}</p>
        <button class="submit" type="button" :disabled="submitting" @click="submit">
          {{ submitting ? '记录中…' : '记录训练' }}
        </button>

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

        <div class="custom-box">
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
        </div>
      </section>

      <section class="card avatar-card">
        <p class="card-title">头像</p>
        <div class="avatar-preview">
          <span class="avatar-fallback">{{ userInitial }}</span>
          <img v-if="previewUrl || avatarUrl" :src="previewUrl || avatarUrl" alt="头像" />
        </div>
        <p class="username">{{ auth.user?.username || '' }}</p>

        <input
          ref="fileInput"
          class="file-input"
          type="file"
          accept="image/jpeg,image/png,image/webp,image/gif"
          @change="onFileChange"
        />

        <p class="hint">支持上传自己的图片或截图作为头像：JPG / PNG / WebP / GIF，最大 2MB。</p>

        <p v-if="avatarError" class="error">{{ avatarError }}</p>
        <p v-if="avatarMessage" class="success">{{ avatarMessage }}</p>

        <div class="actions">
          <button class="btn primary" type="button" :disabled="uploading" @click="pickFile">
            {{ previewUrl ? '重新选择' : '选择图片' }}
          </button>
          <button
            v-if="selectedFile"
            class="btn primary"
            type="button"
            :disabled="uploading"
            @click="uploadAvatar"
          >
            {{ uploading ? '上传中…' : '保存头像' }}
          </button>
        </div>
        <button
          v-if="avatarUrl"
          class="btn ghost reset"
          type="button"
          :disabled="uploading"
          @click="resetAvatar"
        >
          恢复默认头像
        </button>
      </section>
    </template>
  </div>
</template>

<style scoped>
.avatar-page {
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

.back {
  background: none;
  border: none;
  color: var(--muted);
  font-size: 13px;
  cursor: pointer;
  padding: 0;
}

.back:hover {
  color: var(--text);
}

.header-links {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-shrink: 0;
}

.body-link {
  color: var(--pink);
  font-size: 13px;
  text-decoration: none;
  padding: 6px 10px;
  border: 1px solid var(--card-border);
  border-radius: 10px;
  background: var(--card);
  white-space: nowrap;
}

.body-link:hover {
  border-color: rgba(255, 255, 255, 0.18);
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

.hint {
  color: var(--muted);
  font-size: 13px;
  line-height: 1.6;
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

.success {
  margin: 10px 0 0;
  font-size: 13px;
  color: var(--teal);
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
  margin-top: 16px;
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

.custom-box {
  margin-top: 18px;
  border-top: 1px solid var(--card-border);
  padding-top: 14px;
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

.avatar-card {
  text-align: center;
}

.avatar-preview {
  position: relative;
  width: 112px;
  height: 112px;
  margin: 0 auto;
  border-radius: 50%;
  overflow: hidden;
  background: linear-gradient(135deg, #ef7aa8, #a07cf5);
  color: #fff;
  font-size: 40px;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
}

.avatar-fallback {
  position: absolute;
  inset: 0;
  display: flex;
  align-items: center;
  justify-content: center;
}

.avatar-preview img {
  position: absolute;
  inset: 0;
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.username {
  margin: 14px 0 0;
  font-size: 15px;
  color: var(--text);
}

.file-input {
  display: none;
}

.actions {
  display: flex;
  gap: 10px;
  margin-top: 20px;
}

.btn {
  flex: 1;
  padding: 11px 14px;
  border-radius: 12px;
  font-size: 14px;
  cursor: pointer;
  border: 1px solid transparent;
}

.btn:disabled {
  opacity: 0.6;
  cursor: default;
}

.btn.primary {
  background: linear-gradient(90deg, #ef7aa8, #a07cf5);
  color: #fff;
  font-weight: 600;
}

.btn.ghost {
  background: var(--bg-soft);
  border-color: var(--card-border);
  color: var(--muted);
}

.btn.reset {
  width: 100%;
  margin-top: 10px;
}

@media (min-width: 900px) {
  .avatar-page {
    max-width: 640px;
    padding: 36px 24px 64px;
  }
}
</style>
