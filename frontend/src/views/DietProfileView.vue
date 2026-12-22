<script setup>
import { ref, reactive, computed, onMounted } from 'vue'
import http from '../api/http'

const SLOT_ORDER = ['breakfast', 'lunch', 'dinner', 'snack']
const SLOT_LABELS = { breakfast: '早餐', lunch: '午餐', dinner: '晚餐', snack: '加餐' }

const REFERENCES = [
  {
    title: 'Self-monitoring in weight loss: a systematic review of the literature',
    source: 'Journal of the American Dietetic Association, 2011',
    url: 'https://doi.org/10.1016/j.jada.2010.10.008',
    note: '系统综述：饮食、运动与体重等自我监测行为与更好的减重效果相关。',
  },
  {
    title: 'The Effect of Adherence to Dietary Tracking on Weight Loss: Using HLM to Model Weight Loss over Time',
    source: 'Journal of Diabetes Research, 2017',
    url: 'https://doi.org/10.1155/2017/6951495',
    note: '饮食记录越规律、持续，长期减重效果通常越好。',
  },
  {
    title: 'Image-assisted dietary assessment: a systematic review of the evidence',
    source: 'Journal of the Academy of Nutrition and Dietetics, 2015',
    url: 'https://doi.org/10.1016/j.jand.2014.09.015',
    note: '辅助/图像饮食评估的准确性存在差异，需要用户确认与校正（因此 AI 结果必须可编辑确认后再保存）。',
  },
  {
    title: 'Healthy diet — Fact sheet',
    source: 'World Health Organization',
    url: 'https://www.who.int/news-room/fact-sheets/detail/healthy-diet',
    note: 'AI 建议参考的健康饮食要点：蔬果≥400 g/天、膳食纤维约 25 g、盐＜5 g、游离糖＜总能量 10% 等。',
  },
  {
    title:
      'A systematic review, meta-analysis and meta-regression of the effect of protein supplementation on resistance training-induced gains in muscle mass and strength in healthy adults',
    source: 'British Journal of Sports Medicine, 2018',
    url: 'https://doi.org/10.1136/bjsports-2017-097608',
    note: '有规律抗阻训练的人群，蛋白质约 1.6 g/kg/天可作为参考。',
  },
]

const loading = ref(true)
const error = ref('')
const message = ref('')
const saving = ref(false)
const generating = ref(false)
const genError = ref('')
const configured = ref(false)
const aiResult = ref(null)

const progress = reactive({ unlocked: false, ai_days: 0, required_days: 7 })
const slots = ref(
  SLOT_ORDER.map((slot) => ({ slot, label: SLOT_LABELS[slot], name: '', kcal: 0, protein_g: 0 }))
)

const progressPct = computed(() => {
  const req = progress.required_days || 7
  return Math.min(100, Math.round((progress.ai_days / req) * 100))
})

const baselineKcal = computed(() => slots.value.reduce((sum, s) => sum + (Number(s.kcal) || 0), 0))
const baselineProtein = computed(
  () => Math.round(slots.value.reduce((sum, s) => sum + (Number(s.protein_g) || 0), 0) * 10) / 10
)

function applyData(data) {
  progress.unlocked = !!data.unlocked
  progress.ai_days = Number(data.ai_days) || 0
  progress.required_days = Number(data.required_days) || 7
  const profile = data.profile || {}
  configured.value = !!profile.configured
  const list = Array.isArray(profile.slots) && profile.slots.length
    ? profile.slots
    : SLOT_ORDER.map((slot) => ({ slot, label: SLOT_LABELS[slot], name: '', kcal: 0, protein_g: 0 }))
  const bySlot = new Map(list.map((s) => [s.slot, s]))
  slots.value = SLOT_ORDER.map((slot) => {
    const s = bySlot.get(slot) || {}
    return {
      slot,
      label: s.label || SLOT_LABELS[slot],
      name: s.name || '',
      kcal: Number(s.kcal) || 0,
      protein_g: Number(s.protein_g) || 0,
    }
  })
}

async function load() {
  loading.value = true
  error.value = ''
  try {
    const { data } = await http.get('/api/diet-profile.php')
    applyData(data)
  } catch (e) {
    error.value = e?.response?.data?.error || '加载失败，请刷新重试'
  } finally {
    loading.value = false
  }
}

async function generateProfile() {
  genError.value = ''
  message.value = ''
  generating.value = true
  try {
    const { data } = await http.post('/api/ai-profile.php', {}, { timeout: 45000 })
    aiResult.value = data
  } catch (e) {
    genError.value = e?.response?.data?.error || 'AI 生成失败，请稍后重试'
  } finally {
    generating.value = false
  }
}

function applyAiSlots() {
  if (!aiResult.value?.slots) return
  const map = new Map(aiResult.value.slots.map((s) => [s.slot, s]))
  slots.value = slots.value.map((s) => {
    const a = map.get(s.slot)
    return a
      ? { ...s, name: a.name || '', kcal: Number(a.kcal) || 0, protein_g: Number(a.protein_g) || 0 }
      : s
  })
  message.value = '已填入 AI 建议，可修改后点击保存画像'
}

async function save() {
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
    applyData(data)
    message.value = '个人画像已保存'
  } catch (e) {
    error.value = e?.response?.data?.error || '保存失败，请重试'
  } finally {
    saving.value = false
  }
}

onMounted(load)
</script>

<template>
  <div class="diet-profile">
    <header class="page-header">
      <router-link class="back" :to="{ name: 'diet' }">← 饮食历史</router-link>
      <h1>个人饮食画像</h1>
    </header>

    <p v-if="loading" class="hint">加载中…</p>
    <p v-else-if="error && !slots.length" class="hint error">{{ error }}</p>

    <template v-else>
      <!-- 未解锁 -->
      <template v-if="!progress.unlocked">
        <section class="hero locked">
          <p class="hero-label">解锁进度</p>
          <p class="progress-num">
            {{ progress.ai_days }}<span> / {{ progress.required_days }} 天</span>
          </p>
          <div class="progress-bar">
            <div class="progress-fill" :style="{ width: progressPct + '%' }"></div>
          </div>
          <p class="hero-note">
            累计至少 {{ progress.required_days }} 个不同日期有 AI 饮食记录即可解锁个人画像（不必连续；每天至少 1 条确认保存的记录）。
          </p>
          <div class="hero-actions">
            <router-link class="primary-btn link-btn" :to="{ name: 'diet-ai' }">去 AI 记录饮食 →</router-link>
            <router-link class="ghost-btn link-btn" :to="{ name: 'diet' }">查看饮食历史</router-link>
          </div>
        </section>

        <div class="locked-grid">
          <section class="card">
            <p class="card-title">如何解锁</p>
            <ol class="steps">
              <li>在<router-link :to="{ name: 'diet-ai' }">AI 饮食面板</router-link>描述一餐（如“早餐两个鸡蛋、一杯豆浆”），确认并保存。</li>
              <li>每个有 AI 记录的自然日计 1 天，不同日期累计满 {{ progress.required_days }} 天自动解锁。</li>
              <li>解锁后可由 AI 结合这 {{ progress.required_days }} 天记录生成每日餐次基线，也可自行修改保存。</li>
            </ol>
            <p class="note">
              为什么先记录满 {{ progress.required_days }} 天：规律记录饮食本身就是有效的自我监测行为，也能减少单天估算波动对画像的影响（见文献依据）。{{ progress.required_days }} 天是本应用设定的门槛，不是医学阈值。
            </p>
          </section>

          <section class="card">
            <p class="card-title">文献依据</p>
            <ol class="refs">
              <li v-for="r in REFERENCES" :key="r.url" class="ref-item">
                <a class="ref-link" :href="r.url" target="_blank" rel="noopener noreferrer">{{ r.title }} ↗</a>
                <p class="ref-source">{{ r.source }}</p>
                <p class="ref-note">{{ r.note }}</p>
              </li>
            </ol>
            <p class="disclaimer">以上内容用于健康科普与产品设计参考，不构成医疗建议。</p>
          </section>
        </div>
      </template>

      <!-- 已解锁 -->
      <template v-else>
        <section class="hero unlocked">
          <p class="hero-label">个人画像</p>
          <p class="hero-value">已解锁</p>
          <p class="hero-note">
            已累计 {{ progress.ai_days }} 天 AI 饮食记录。可以先用 AI 基于最近 {{ progress.required_days }} 天记录生成画像建议，再在下方修改并保存。
          </p>
        </section>

        <section class="card">
          <p class="card-title">AI 生成画像建议</p>
          <p class="text">
            读取最近 {{ progress.required_days }} 个有 AI 饮食记录的日期，总结你的饮食模式，并给出 4 餐次的每日基线建议。生成结果仅供参考，可修改后再保存。
          </p>
          <p v-if="genError" class="error">{{ genError }}</p>
          <button class="primary-btn" type="button" :disabled="generating" @click="generateProfile">
            {{ generating ? 'AI 正在分析…' : aiResult ? '重新生成画像建议' : 'AI 生成画像建议' }}
          </button>

          <div v-if="aiResult" class="ai-result">
            <p class="ai-summary">{{ aiResult.summary }}</p>
            <ul v-if="aiResult.suggestions?.length" class="tips">
              <li v-for="t in aiResult.suggestions" :key="t">{{ t }}</li>
            </ul>
            <p class="note">{{ aiResult.note }}</p>
            <button class="ghost-btn full-btn" type="button" @click="applyAiSlots">将建议填入下方画像</button>
          </div>
        </section>

        <section class="card">
          <p class="card-title">个人饮食画像（每日基线）</p>
          <div class="slot-list">
            <div v-for="s in slots" :key="s.slot" class="slot-row">
              <div class="slot-label">{{ s.label }}</div>
              <label class="field name-field">
                <span>代表食物</span>
                <input v-model="s.name" type="text" maxlength="64" placeholder="如 鸡蛋 + 豆浆" />
              </label>
              <div class="num-fields">
                <label class="field">
                  <span>热量 kcal</span>
                  <input v-model.number="s.kcal" type="number" min="0" max="5000" step="1" />
                </label>
                <label class="field">
                  <span>蛋白质 g</span>
                  <input v-model.number="s.protein_g" type="number" min="0" max="300" step="0.1" />
                </label>
              </div>
            </div>
          </div>

          <div class="totals">
            <div>
              <span>每日基线热量</span>
              <strong>{{ baselineKcal }} kcal</strong>
            </div>
            <div>
              <span>每日基线蛋白质</span>
              <strong>{{ baselineProtein }} g</strong>
            </div>
          </div>

          <p v-if="error" class="error">{{ error }}</p>
          <p v-if="message" class="success">{{ message }}</p>
          <button class="primary-btn" type="button" :disabled="saving" @click="save">
            {{ saving ? '保存中…' : '保存画像' }}
          </button>
          <p class="note">
            画像用于当天没有饮食记录时在首页/统计中按基线估算摄入，也作为日常饮食参考；当天有 AI 饮食记录时始终以实际记录为准。
          </p>
        </section>

        <section class="card">
          <p class="card-title">文献依据</p>
          <ol class="refs">
            <li v-for="r in REFERENCES" :key="r.url" class="ref-item">
              <a class="ref-link" :href="r.url" target="_blank" rel="noopener noreferrer">{{ r.title }} ↗</a>
              <p class="ref-source">{{ r.source }}</p>
              <p class="ref-note">{{ r.note }}</p>
            </li>
          </ol>
          <p class="disclaimer">以上内容用于健康科普与产品设计参考，不构成医疗建议。</p>
        </section>
      </template>
    </template>
  </div>
</template>

<style scoped>
.diet-profile {
  max-width: 640px;
  margin: 0 auto;
  padding: 24px 16px 48px;
  font-family: inherit;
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
  line-height: 1.6;
}

.hint.error {
  color: var(--danger);
}

.hero {
  border: 1px solid var(--card-border);
  border-radius: 18px;
  padding: 22px;
  margin-bottom: 16px;
}

.hero.locked {
  background:
    radial-gradient(420px 200px at 0% 0%, rgba(160, 124, 245, 0.14), transparent 65%),
    var(--card);
}

.hero.unlocked {
  background:
    radial-gradient(420px 200px at 100% 0%, rgba(87, 214, 176, 0.14), transparent 65%),
    var(--card);
}

.hero-label {
  margin: 0;
  font-size: 12px;
  letter-spacing: 1.2px;
  color: var(--muted);
}

.progress-num {
  margin: 6px 0 12px;
  font-size: 32px;
  font-weight: 700;
  line-height: 1.1;
  font-variant-numeric: tabular-nums;
}

.progress-num span {
  font-size: 16px;
  font-weight: 500;
  color: var(--muted);
  margin-left: 4px;
}

.progress-bar {
  height: 8px;
  border-radius: 999px;
  background: var(--bg-soft);
  overflow: hidden;
  margin-bottom: 12px;
}

.progress-fill {
  height: 100%;
  border-radius: 999px;
  background: linear-gradient(90deg, var(--pink), var(--purple));
  transition: width 0.3s ease;
}

.hero-value {
  margin: 6px 0 0;
  font-size: 28px;
  font-weight: 700;
  color: var(--teal);
}

.hero-note {
  margin: 0;
  font-size: 13px;
  line-height: 1.7;
  color: var(--muted);
}

.hero-actions {
  display: grid;
  grid-template-columns: 1.15fr 0.85fr;
  gap: 10px;
  margin-top: 16px;
}

.hero-actions .primary-btn,
.hero-actions .ghost-btn {
  width: 100%;
  min-width: 0;
  height: 46px;
  margin-top: 0;
  padding: 0 10px;
  display: flex;
  align-items: center;
  justify-content: center;
  box-sizing: border-box;
  font-size: 14px;
  white-space: nowrap;
  border-radius: 12px;
}

.hero-actions .primary-btn {
  color: #fff;
}

.hero-actions .ghost-btn {
  color: var(--text);
  background: var(--bg-soft);
  border: 1px solid var(--card-border);
}

.locked-grid {
  display: flex;
  flex-direction: column;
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

.text {
  margin: 0 0 12px;
  font-size: 14px;
  line-height: 1.7;
}

.note {
  margin: 10px 0 0;
  font-size: 12px;
  line-height: 1.7;
  color: var(--muted);
}

.steps {
  margin: 0;
  padding-left: 20px;
  display: flex;
  flex-direction: column;
  gap: 8px;
  font-size: 14px;
  line-height: 1.7;
}

.steps a {
  color: var(--pink);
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
  margin-top: 4px;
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

.full-btn {
  width: 100%;
  margin-top: 12px;
}

.ai-result {
  margin-top: 14px;
  background: var(--bg-soft);
  border: 1px solid var(--card-border);
  border-radius: 12px;
  padding: 14px;
}

.ai-summary {
  margin: 0;
  font-size: 14px;
  line-height: 1.75;
}

.tips {
  margin: 10px 0 0;
  padding: 0;
  list-style: none;
  display: flex;
  flex-direction: column;
  gap: 7px;
}

.tips li {
  position: relative;
  padding-left: 14px;
  font-size: 13px;
  line-height: 1.65;
  color: var(--text);
}

.tips li::before {
  content: '';
  position: absolute;
  left: 0;
  top: 8px;
  width: 5px;
  height: 5px;
  border-radius: 50%;
  background: var(--teal);
}

.slot-list {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.slot-row {
  background: var(--bg-soft);
  border-radius: 12px;
  padding: 12px;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.slot-label {
  font-size: 13px;
  font-weight: 600;
}

.field {
  display: flex;
  flex-direction: column;
  gap: 5px;
  min-width: 0;
}

.field > span {
  font-size: 12px;
  color: var(--muted);
}

.field input {
  background-color: var(--card);
  border: 1px solid var(--card-border);
  border-radius: 10px;
  padding: 0 10px;
  height: 42px;
  box-sizing: border-box;
  color: var(--text);
  font-size: 16px;
  line-height: 1.2;
  outline: none;
  width: 100%;
  min-width: 0;
  -webkit-appearance: none;
  appearance: none;
}

.field input:focus {
  border-color: var(--pink);
}

.num-fields {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
}

.totals {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 10px;
  margin: 14px 0;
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
  font-size: 16px;
  font-variant-numeric: tabular-nums;
}

.error {
  margin: 10px 0;
  color: var(--danger);
  font-size: 13px;
  line-height: 1.6;
}

.success {
  margin: 10px 0;
  color: var(--teal);
  font-size: 13px;
}

.refs {
  margin: 0;
  padding-left: 20px;
  display: flex;
  flex-direction: column;
  gap: 14px;
}

.ref-item {
  font-size: 13px;
  line-height: 1.6;
}

.ref-link {
  color: var(--teal);
  text-decoration: none;
  word-break: break-word;
}

.ref-link:hover {
  text-decoration: underline;
}

.ref-source {
  margin: 3px 0 0;
  color: var(--muted);
  font-size: 12px;
}

.ref-note {
  margin: 3px 0 0;
  color: var(--muted);
  font-size: 12px;
  line-height: 1.6;
}

.disclaimer {
  margin: 16px 0 0;
  padding-top: 12px;
  border-top: 1px solid var(--card-border);
  font-size: 12px;
  line-height: 1.7;
  color: var(--muted);
}

@media (min-width: 900px) {
  .diet-profile {
    max-width: 960px;
    padding: 36px 32px 64px;
  }

  .page-header h1 {
    font-size: 22px;
  }

  .hero {
    padding: 26px 28px;
  }

  .card {
    padding: 24px;
  }

  .locked-grid {
    display: grid;
    grid-template-columns: minmax(0, 0.9fr) minmax(0, 1.1fr);
    gap: 16px;
    align-items: start;
  }

  .locked-grid .card {
    margin-bottom: 0;
  }

  .slot-row {
    padding: 14px;
  }
}
</style>
