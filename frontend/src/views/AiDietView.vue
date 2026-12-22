<script setup>
import { ref, computed, nextTick } from 'vue'
import { useRouter } from 'vue-router'
import http from '../api/http'

const router = useRouter()

const SLOTS = [
  { value: 'breakfast', label: '早餐' },
  { value: 'lunch', label: '午餐' },
  { value: 'dinner', label: '晚餐' },
  { value: 'snack', label: '加餐' },
]

const EXAMPLES = [
  '早餐两个鸡蛋、一杯豆浆、半根油条',
  '午餐一碗米饭、番茄炒蛋、半份红烧肉',
  '晚餐鸡胸肉沙拉配全麦面包，少油',
]

function defaultSlot() {
  const h = new Date().getHours()
  if (h < 10) return 'breakfast'
  if (h < 15) return 'lunch'
  if (h < 21) return 'dinner'
  return 'snack'
}

const text = ref('')
const hint = ref('')
const slot = ref(defaultSlot())
const loading = ref(false)
const saving = ref(false)
const error = ref('')
const result = ref(null)
const items = ref([])
const savedInfo = ref(null)
const savedCardEl = ref(null)

// 食物照片（E2）：前端压缩为最长边 768px 的 JPEG data URL，仅用于本次识别，不保存原图
const MAX_IMAGE_SIDE = 768
const photoInput = ref(null)
const imageDataUrl = ref('')
const imageName = ref('')
const imageProcessing = ref(false)
const imageError = ref('')

const slotLabel = computed(() => SLOTS.find((s) => s.value === slot.value)?.label || '')
const totalKcal = computed(() =>
  items.value.reduce((sum, it) => sum + (Number(it.kcal) || 0), 0)
)
const totalProtein = computed(
  () => Math.round(items.value.reduce((sum, it) => sum + (Number(it.protein_g) || 0), 0) * 10) / 10
)

function confLabel(conf) {
  return { high: '置信度高', medium: '置信度中', low: '置信度低' }[conf] || '置信度中'
}

function pickExample(ex) {
  text.value = ex
  error.value = ''
}

function pickPhoto() {
  imageError.value = ''
  photoInput.value?.click()
}

function compressImage(file) {
  return new Promise((resolve, reject) => {
    if (!/^image\/(jpeg|png|webp|gif)$/.test(file.type)) {
      reject(new Error('仅支持 JPG / PNG / WebP / GIF 图片'))
      return
    }
    if (file.size > 10 * 1024 * 1024) {
      reject(new Error('图片太大，请选择 10MB 以内的照片'))
      return
    }
    const url = URL.createObjectURL(file)
    const img = new Image()
    img.onload = () => {
      try {
        const scale = Math.min(1, MAX_IMAGE_SIDE / Math.max(img.width, img.height))
        const w = Math.max(1, Math.round(img.width * scale))
        const h = Math.max(1, Math.round(img.height * scale))
        const canvas = document.createElement('canvas')
        canvas.width = w
        canvas.height = h
        const ctx = canvas.getContext('2d')
        if (!ctx) throw new Error('canvas')
        ctx.fillStyle = '#ffffff'
        ctx.fillRect(0, 0, w, h)
        ctx.drawImage(img, 0, 0, w, h)
        URL.revokeObjectURL(url)
        resolve(canvas.toDataURL('image/jpeg', 0.75))
      } catch {
        URL.revokeObjectURL(url)
        reject(new Error('图片处理失败，请换一张照片'))
      }
    }
    img.onerror = () => {
      URL.revokeObjectURL(url)
      reject(new Error('无法读取这张图片，请换一张'))
    }
    img.src = url
  })
}

async function onPhotoChange(event) {
  const file = event.target.files && event.target.files[0]
  if (!file) return
  imageError.value = ''
  imageProcessing.value = true
  try {
    const dataUrl = await compressImage(file)
    imageDataUrl.value = dataUrl
    imageName.value = file.name || '食物照片'
    error.value = ''
  } catch (e) {
    imageError.value = e?.message || '图片处理失败，请重试'
    imageDataUrl.value = ''
    imageName.value = ''
  } finally {
    imageProcessing.value = false
    if (event.target) event.target.value = ''
  }
}

function removePhoto() {
  imageDataUrl.value = ''
  imageName.value = ''
  imageError.value = ''
  if (photoInput.value) photoInput.value.value = ''
}

async function estimate() {
  error.value = ''
  savedInfo.value = null
  const desc = text.value.trim()
  if (!desc && !imageDataUrl.value) {
    error.value = '请先描述你吃了什么或上传一张食物照片'
    return
  }
  loading.value = true
  result.value = null
  try {
    const payload = { action: 'estimate', text: desc, hint: hint.value.trim() }
    if (imageDataUrl.value) payload.image = imageDataUrl.value
    const { data } = await http.post('/api/ai-meal.php', payload, { timeout: 45000 })
    result.value = data
    items.value = (data.items || []).map((it) => ({ ...it }))
  } catch (e) {
    error.value = e?.response?.data?.error || 'AI 识别失败，请稍后重试'
  } finally {
    loading.value = false
  }
}

function removeItem(index) {
  items.value.splice(index, 1)
}

async function saveMeal() {
  error.value = ''
  if (!items.value.length) {
    error.value = '请至少保留一条食物记录'
    return
  }
  const cleaned = items.value
    .map((it) => ({
      name: String(it.name || '').trim(),
      portion: String(it.portion || '').trim(),
      kcal: Number(it.kcal) || 0,
      protein_g: Number(it.protein_g) || 0,
      confidence: it.confidence || 'medium',
    }))
    .filter((it) => it.name)
  if (!cleaned.length) {
    error.value = '请填写食物名称'
    return
  }
  saving.value = true
  try {
    const { data } = await http.post(
      '/api/ai-meal.php',
      { action: 'save', slot: slot.value, items: cleaned },
      { timeout: 15000 }
    )
    savedInfo.value = data
    result.value = null
    items.value = []
    text.value = ''
    hint.value = ''
    removePhoto()
    // 结果区域收起后页面高度突然变小，iOS Safari 会停留在旧的滚动位置出现大片空白；
    // 等 DOM 更新后把成功卡片滚动到可视区域，重置到有效滚动范围。
    await nextTick()
    if (savedCardEl.value && typeof savedCardEl.value.scrollIntoView === 'function') {
      savedCardEl.value.scrollIntoView({ behavior: 'smooth', block: 'center' })
    } else {
      window.scrollTo(0, 0)
    }
  } catch (e) {
    error.value = e?.response?.data?.error || '保存失败，请重试'
  } finally {
    saving.value = false
  }
}

async function continueRecording() {
  savedInfo.value = null
  await nextTick()
  window.scrollTo({ top: 0, behavior: 'smooth' })
}

function goBack() {
  if (window.history.length > 1) {
    router.back()
  } else {
    router.push({ name: 'dashboard' })
  }
}
</script>

<template>
  <div class="ai-diet">
    <header class="page-header">
      <button class="back" type="button" @click="goBack">← 返回</button>
      <h1>AI 记录饮食</h1>
    </header>

    <p class="intro">用文字描述或拍一张食物照片，AI 会估算食物、热量和蛋白质；结果可以逐项修改后再保存。当前仅记录今日饮食。</p>

    <section class="card">
      <p class="card-title">描述或拍照这一餐</p>

      <div class="form-group">
        <div class="group-head">
          <span class="group-label">文字描述（可选）</span>
          <span class="char-count">{{ text.length }}/200</span>
        </div>
        <textarea
          v-model="text"
          class="desc"
          rows="3"
          maxlength="200"
          placeholder="例如：一碗米饭、番茄炒蛋、半份红烧肉，少油"
        ></textarea>
        <div class="examples-scroll">
          <span class="examples-label">示例</span>
          <button v-for="ex in EXAMPLES" :key="ex" class="example-chip" type="button" @click="pickExample(ex)">
            {{ ex }}
          </button>
        </div>
      </div>

      <div class="form-group">
        <span class="group-label">食物照片（可选，可与文字一起使用）</span>
        <input
          ref="photoInput"
          class="file-input"
          type="file"
          accept="image/jpeg,image/png,image/webp,image/gif"
          @change="onPhotoChange"
        />
        <div v-if="!imageDataUrl" class="photo-empty">
          <div class="photo-empty-text">
            <p class="photo-empty-title">拍一张食物照片，或只用文字描述</p>
            <p class="photo-hint">支持 JPG / PNG / WebP / GIF，自动压缩到 768px；仅用于本次识别，不保存原图</p>
          </div>
          <button class="photo-btn" type="button" :disabled="imageProcessing || loading" @click="pickPhoto">
            {{ imageProcessing ? '处理中…' : '拍照 / 选图' }}
          </button>
        </div>
        <div v-else class="photo-preview">
          <img :src="imageDataUrl" alt="待识别食物照片" class="photo-img" />
          <div class="photo-info">
            <p class="photo-name">{{ imageName || '已选择照片' }}</p>
            <div class="photo-actions">
              <button class="photo-btn small" type="button" :disabled="loading || imageProcessing" @click="pickPhoto">
                更换照片
              </button>
              <button class="photo-remove" type="button" :disabled="loading" @click="removePhoto">移除</button>
            </div>
          </div>
        </div>
        <p v-if="imageError" class="error photo-error">{{ imageError }}</p>
      </div>

      <div class="form-group">
        <label class="field">
          <span>补充说明（可选，最多 80 字）</span>
          <input v-model="hint" type="text" maxlength="80" placeholder="如：半碗饭、少油、外卖" />
        </label>
        <div class="field slot-field">
          <span>餐次</span>
          <div class="slot-chips">
            <button
              v-for="s in SLOTS"
              :key="s.value"
              type="button"
              :class="['chip', { active: slot === s.value }]"
              @click="slot = s.value"
            >
              {{ s.label }}
            </button>
          </div>
        </div>
      </div>

      <p v-if="error && !result" class="error">{{ error }}</p>
      <button
        class="primary-btn submit-ai"
        type="button"
        :disabled="loading || imageProcessing || (!text.trim() && !imageDataUrl)"
        @click="estimate"
      >
        {{ loading ? 'AI 正在识别…' : 'AI 识别' }}
      </button>
      <p v-if="loading" class="note">识别需要几秒钟，请稍候，不要关闭页面。</p>
      <p class="note">
        AI 估算结果仅供参考，份量与烹饪用油会造成偏差，请确认或修改后再保存；不构成医疗建议。
      </p>
    </section>

    <section v-if="result" class="card result-card">
      <div class="result-head">
        <p class="card-title">估算结果（可修改）</p>
        <span class="slot-badge">{{ slotLabel }}</span>
      </div>

      <p v-if="!items.length" class="hint">所有条目已删除，请重新估算或填写。</p>
      <div v-else class="item-list">
        <div v-for="(it, idx) in items" :key="idx" class="item-row">
          <div class="item-top">
            <input v-model="it.name" class="item-name" type="text" maxlength="40" placeholder="食物名称" />
            <span :class="['conf', it.confidence]">{{ confLabel(it.confidence) }}</span>
            <button class="remove-btn" type="button" aria-label="删除该条" @click="removeItem(idx)">✕</button>
          </div>
          <label class="item-sub">
            <span>份量</span>
            <input v-model="it.portion" type="text" maxlength="40" placeholder="如 1 碗（约150g）" />
          </label>
          <div class="item-nums">
            <label>
              <span>热量 kcal</span>
              <input v-model.number="it.kcal" type="number" min="0" max="3000" step="1" />
            </label>
            <label>
              <span>蛋白质 g</span>
              <input v-model.number="it.protein_g" type="number" min="0" max="200" step="0.1" />
            </label>
          </div>
        </div>
      </div>

      <div class="totals">
        <div>
          <span>合计热量</span>
          <strong>{{ totalKcal }} kcal</strong>
        </div>
        <div>
          <span>合计蛋白质</span>
          <strong>{{ totalProtein }} g</strong>
        </div>
      </div>

      <p class="note">{{ result.note }}</p>
      <p v-if="error" class="error">{{ error }}</p>
      <div class="actions">
        <button class="primary-btn" type="button" :disabled="saving || !items.length" @click="saveMeal">
          {{ saving ? '保存中…' : '确认添加到今日饮食' }}
        </button>
        <button class="ghost-btn" type="button" :disabled="loading || saving" @click="estimate">
          重新估算
        </button>
      </div>
    </section>

    <section v-if="savedInfo" ref="savedCardEl" class="card saved-card">
      <p class="saved-title">已保存 {{ savedInfo.saved }} 条到{{ slotLabel }}</p>
      <p class="note">今日饮食已更新，可在饮食历史中查看或删除。</p>
      <div class="actions">
        <router-link class="primary-btn link-btn" :to="{ name: 'diet' }">查看饮食历史</router-link>
        <button class="ghost-btn" type="button" @click="continueRecording">继续记录</button>
      </div>
    </section>
  </div>
</template>

<style scoped>
.ai-diet {
  max-width: 640px;
  margin: 0 auto;
  padding: 24px 16px 48px;
}

.page-header {
  display: flex;
  align-items: center;
  gap: 14px;
  margin-bottom: 14px;
}

.back {
  background: none;
  border: none;
  color: var(--muted);
  font-size: 14px;
  cursor: pointer;
  padding: 0;
}

.back:hover {
  color: var(--text);
}

.page-header h1 {
  margin: 0;
  font-size: 19px;
}

.intro {
  margin: 0 0 16px;
  font-size: 13px;
  line-height: 1.7;
  color: var(--muted);
}

.card {
  background: var(--card);
  border: 1px solid var(--card-border);
  border-radius: var(--radius);
  padding: 20px;
  margin-bottom: 16px;
}

.card-title {
  margin: 0 0 12px;
  font-size: 13px;
  color: var(--muted);
  letter-spacing: 1px;
}

.desc {
  width: 100%;
  box-sizing: border-box;
  background: var(--bg-soft);
  border: 1px solid var(--card-border);
  border-radius: 12px;
  padding: 12px;
  color: var(--text);
  font-family: inherit;
  font-size: 16px;
  line-height: 1.6;
  resize: vertical;
  outline: none;
}

.desc:focus {
  border-color: var(--pink);
}

.form-group + .form-group {
  margin-top: 16px;
  padding-top: 16px;
  border-top: 1px solid rgba(255, 255, 255, 0.06);
}

.group-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-bottom: 7px;
}

.group-label {
  display: block;
  margin: 0 0 7px;
  font-size: 12px;
  color: var(--muted);
}

.group-head .group-label {
  margin: 0;
}

.char-count {
  font-size: 11px;
  color: var(--muted);
  font-variant-numeric: tabular-nums;
}

.examples-scroll {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-top: 10px;
  overflow-x: auto;
  white-space: nowrap;
  padding-bottom: 2px;
  scrollbar-width: none;
  -ms-overflow-style: none;
}

.examples-scroll::-webkit-scrollbar {
  display: none;
}

.examples-label {
  flex-shrink: 0;
  font-size: 11px;
  color: var(--muted);
}

.example-chip {
  flex: 0 0 auto;
  background: var(--bg-soft);
  border: 1px solid var(--card-border);
  border-radius: 999px;
  color: var(--muted);
  font-family: inherit;
  font-size: 12px;
  padding: 5px 10px;
  cursor: pointer;
  white-space: nowrap;
}

.example-chip:hover {
  color: var(--text);
  border-color: rgba(255, 255, 255, 0.2);
}

.file-input {
  display: none;
}

.photo-empty {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 12px;
  border: 1px dashed var(--card-border);
  border-radius: 12px;
  padding: 12px 14px;
  background: rgba(255, 255, 255, 0.015);
}

.photo-empty-text {
  min-width: 0;
}

.photo-empty-title {
  margin: 0;
  font-size: 13px;
  color: var(--text);
  line-height: 1.5;
}

.photo-btn {
  flex-shrink: 0;
  border: 1px solid var(--card-border);
  background: var(--bg-soft);
  color: var(--text);
  border-radius: 10px;
  padding: 9px 12px;
  font-family: inherit;
  font-size: 13px;
  cursor: pointer;
  white-space: nowrap;
}

.photo-btn:hover {
  border-color: rgba(255, 255, 255, 0.2);
}

.photo-btn:disabled {
  opacity: 0.55;
  cursor: default;
}

.photo-btn.small {
  padding: 7px 12px;
  font-size: 13px;
}

.photo-hint {
  margin: 4px 0 0;
  font-size: 11px;
  line-height: 1.55;
  color: var(--muted);
}

.photo-preview {
  display: flex;
  align-items: center;
  gap: 12px;
  background: var(--bg-soft);
  border: 1px solid var(--card-border);
  border-radius: 12px;
  padding: 10px;
}

.photo-img {
  width: 84px;
  height: 84px;
  object-fit: cover;
  border-radius: 10px;
  flex-shrink: 0;
  display: block;
  background: #000;
}

.photo-info {
  min-width: 0;
  flex: 1;
}

.photo-name {
  margin: 0 0 8px;
  font-size: 13px;
  color: var(--text);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.photo-actions {
  display: flex;
  align-items: center;
  gap: 8px;
  flex-wrap: wrap;
}

.photo-remove {
  background: none;
  border: 0;
  color: var(--muted);
  font-family: inherit;
  font-size: 13px;
  cursor: pointer;
  padding: 6px 4px;
}

.photo-remove:hover {
  color: var(--danger);
}

.photo-error {
  margin: 8px 0 0;
}

.field {
  display: flex;
  flex-direction: column;
  gap: 7px;
  min-width: 0;
}

.slot-field {
  margin-top: 12px;
}

.submit-ai {
  margin-top: 16px;
}

.field > span {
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

.slot-chips {
  display: flex;
  gap: 8px;
  flex-wrap: wrap;
}

.chip {
  flex: 1;
  min-width: 64px;
  border: 1px solid var(--card-border);
  background: var(--bg-soft);
  color: var(--muted);
  border-radius: 10px;
  padding: 9px 8px;
  font-family: inherit;
  font-size: 14px;
  cursor: pointer;
}

.chip.active {
  color: #fff;
  border-color: transparent;
  background: linear-gradient(135deg, var(--pink), var(--purple));
}

.primary-btn {
  width: 100%;
  border: 0;
  border-radius: 12px;
  padding: 13px 16px;
  font-family: inherit;
  font-size: 15px;
  font-weight: 600;
  color: #fff;
  background: linear-gradient(135deg, var(--pink), var(--purple));
  cursor: pointer;
}

.primary-btn:disabled {
  opacity: 0.55;
  cursor: default;
}

.link-btn {
  display: flex;
  align-items: center;
  justify-content: center;
  text-decoration: none;
  box-sizing: border-box;
}

.ghost-btn {
  border: 1px solid var(--card-border);
  background: var(--bg-soft);
  color: var(--text);
  border-radius: 12px;
  padding: 12px 16px;
  font-family: inherit;
  font-size: 14px;
  cursor: pointer;
}

.ghost-btn:disabled {
  opacity: 0.5;
  cursor: default;
}

.error {
  margin: 0 0 10px;
  color: var(--danger);
  font-size: 13px;
  line-height: 1.6;
}

.note {
  margin: 10px 0 0;
  font-size: 12px;
  line-height: 1.6;
  color: var(--muted);
}

.hint {
  margin: 0;
  font-size: 13px;
  color: var(--muted);
}

.result-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 10px;
  margin-bottom: 12px;
}

.result-head .card-title {
  margin: 0;
}

.slot-badge {
  font-size: 12px;
  color: var(--pink);
  border: 1px solid rgba(239, 122, 168, 0.45);
  background: rgba(239, 122, 168, 0.08);
  border-radius: 999px;
  padding: 3px 10px;
}

.item-list {
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.item-row {
  background: var(--bg-soft);
  border: 1px solid var(--card-border);
  border-radius: 12px;
  padding: 12px;
}

.item-top {
  display: flex;
  align-items: center;
  gap: 8px;
}

.item-name {
  flex: 1;
  min-width: 0;
  background: var(--card);
  border: 1px solid var(--card-border);
  border-radius: 8px;
  padding: 9px 10px;
  color: var(--text);
  font-family: inherit;
  font-size: 15px;
  font-weight: 600;
  outline: none;
}

.item-name:focus,
.item-sub input:focus,
.item-nums input:focus {
  border-color: var(--pink);
}

.conf {
  flex-shrink: 0;
  font-size: 11px;
  border-radius: 999px;
  padding: 3px 7px;
  border: 1px solid var(--card-border);
  color: var(--muted);
  white-space: nowrap;
}

.conf.high {
  color: var(--teal);
  border-color: rgba(87, 214, 176, 0.4);
}

.conf.low {
  color: #f0b45a;
  border-color: rgba(240, 180, 90, 0.4);
}

.remove-btn {
  flex-shrink: 0;
  width: 28px;
  height: 28px;
  border-radius: 8px;
  border: 1px solid var(--card-border);
  background: transparent;
  color: var(--muted);
  font-size: 13px;
  cursor: pointer;
}

.remove-btn:hover {
  color: var(--danger);
  border-color: rgba(255, 107, 107, 0.4);
}

.item-sub {
  display: flex;
  align-items: center;
  gap: 8px;
  margin-top: 8px;
  font-size: 12px;
  color: var(--muted);
}

.item-sub span {
  flex-shrink: 0;
  width: 30px;
}

.item-sub input,
.item-nums input {
  background: var(--card);
  border: 1px solid var(--card-border);
  border-radius: 8px;
  padding: 8px 10px;
  color: var(--text);
  font-family: inherit;
  font-size: 14px;
  outline: none;
  width: 100%;
  box-sizing: border-box;
  min-width: 0;
  -webkit-appearance: none;
  appearance: none;
}

.item-nums {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
  margin-top: 8px;
}

.item-nums label {
  display: flex;
  flex-direction: column;
  gap: 4px;
  font-size: 12px;
  color: var(--muted);
}

.totals {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
  margin-top: 14px;
}

.totals div {
  background: var(--bg-soft);
  border: 1px solid var(--card-border);
  border-radius: 12px;
  padding: 10px 12px;
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.totals span {
  font-size: 12px;
  color: var(--muted);
}

.totals strong {
  font-size: 17px;
  font-variant-numeric: tabular-nums;
}

.actions {
  display: flex;
  flex-direction: column;
  gap: 10px;
  margin-top: 14px;
}

.saved-title {
  margin: 0;
  font-size: 16px;
  font-weight: 600;
}

@media (min-width: 900px) {
  .ai-diet {
    max-width: 720px;
    padding: 36px 32px 64px;
  }

  .page-header h1 {
    font-size: 22px;
  }

  .card {
    padding: 24px;
  }

  .actions {
    flex-direction: row;
  }

  .actions .primary-btn {
    flex: 1;
  }

  .actions .ghost-btn {
    flex: 0 0 auto;
  }
}
</style>
