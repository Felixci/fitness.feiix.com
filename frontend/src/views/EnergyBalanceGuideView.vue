<script setup>
import { ref, computed, onMounted } from 'vue'
import http from '../api/http'

const loading = ref(true)
const error = ref('')
const data = ref(null)

const STAGES = [
  {
    key: 'deficit',
    label: '赤字',
    tagline: '摄入低于每日消耗',
    summary: '以温和、可持续的热量缺口减脂，同时用抗阻训练与蛋白质尽量保住肌肉。',
    tips: [
      '从每日 300–500 kcal 的温和缺口开始（通常对应每周约 0.25–0.5 kg 的趋势性下降）；体重变化是非线性的，遇到平台期请观察 2–4 周趋势，而不是纠结单日数字。',
      '每周 2–3 次抗阻训练，蛋白质约 1.6 g/kg 体重/天；较大缺口配合高强度训练时可提高到 2.0–2.4 g/kg，以减少瘦体重流失。',
      '避免极低热量节食；保证蔬菜水果每天≥400 g、全谷物与膳食纤维，维持基础营养摄入。',
      '减重后的长期维持更依赖可持续的饮食与运动习惯；短期冲刺后体重容易反弹。',
    ],
  },
  {
    key: 'balanced',
    label: '平衡',
    tagline: '摄入与消耗大致相当',
    summary: '维持当前体重，把重点放在膳食质量、规律活动与训练表现上。',
    tips: [
      '维持当前摄入与活动量，保持体重相对稳定；本应用的「±200 kcal 平衡」只是展示用的区间，并非医学诊断标准。',
      '遵循健康饮食原则：蔬果≥400 g/天、膳食纤维约 25 g/天、盐＜5 g/天、游离糖＜总能量 10%、饱和脂肪＜总能量 10%。',
      '每周至少 150–300 分钟中等强度（或等量高强度）身体活动，并每周≥2 天进行覆盖主要肌群的肌肉强化训练。',
      '如果目标是增肌，可在规律抗阻训练基础上小幅热量盈余（约 200–300 kcal）并保证蛋白质约 1.6 g/kg/天。',
    ],
  },
  {
    key: 'surplus',
    label: '过剩',
    tagline: '摄入高于每日消耗',
    summary: '先确认目标：如果并非刻意增肌，长期能量过剩会以脂肪形式储存，应优先减少盈余。',
    tips: [
      '先排查「隐形热量」：含糖饮料、奶茶、油炸零食、酱料与外卖份量往往是主要来源。',
      '如果目标是增肌：仅在规律抗阻训练的前提下小幅盈余约 200–300 kcal，蛋白质约 1.6 g/kg/天，避免大幅「脏增肌」。',
      '如果目标是控重：减小份量、提高蔬菜与全谷物比例，把每周活动量提高到 150–300 分钟并加入抗阻训练。',
      '固定记录与称重频率（例如每周同一时间 2–3 次），依据 2–4 周趋势调整摄入，不要因单日波动焦虑。',
    ],
  },
]

const REFERENCES = [
  {
    id: 1,
    title: 'Quantification of the effect of energy imbalance on bodyweight',
    source: 'The Lancet, 2011',
    url: 'https://doi.org/10.1016/S0140-6736(11)60812-X',
    note: '建立并验证了人体体重变化的动态模型：同样的热量缺口在不同阶段带来的体重下降速度不同，体重变化呈非线性并伴随代谢适应。',
  },
  {
    id: 2,
    title: 'Energy balance and its components: implications for body weight regulation',
    source: 'American Journal of Clinical Nutrition, 2012',
    url: 'https://doi.org/10.3945/ajcn.112.036350',
    note: '阐述能量摄入与能量消耗各组成部分（基础代谢、食物热效应、身体活动）如何共同影响能量平衡与体重调节。',
  },
  {
    id: 3,
    title: 'Maintenance of lost weight and long-term management of obesity',
    source: 'Medical Clinics of North America, 2018',
    url: 'https://doi.org/10.1016/j.mcna.2017.08.012',
    note: '综述减重后体重反弹的生理、行为与环境因素，指出长期维持需要持续的行为与饮食管理。',
  },
  {
    id: 4,
    title: 'A new predictive equation for resting energy expenditure in healthy individuals',
    source: 'American Journal of Clinical Nutrition, 1990',
    url: 'https://doi.org/10.1093/ajcn/51.2.241',
    note: '本应用使用 Mifflin-St Jeor 公式估算基础代谢率（BMR），再乘日常非运动活动系数得到非运动基础消耗；个体误差大约 ±10%。',
  },
  {
    id: 5,
    title: 'Healthy diet — Fact sheet',
    source: 'World Health Organization',
    url: 'https://www.who.int/news-room/fact-sheets/detail/healthy-diet',
    note: '健康饮食核心原则：蔬果≥400 g/天、膳食纤维约 25 g/天、盐＜5 g/天、游离糖＜10% 能量、脂肪与饱和脂肪上限等。',
  },
  {
    id: 6,
    title: 'WHO guidelines on physical activity and sedentary behaviour (2020)',
    source: 'World Health Organization',
    url: 'https://www.who.int/publications/i/item/9789240015128',
    note: '成人每周 150–300 分钟中等强度（或等量高强度）身体活动，并每周至少 2 天进行肌肉强化活动。',
  },
  {
    id: 7,
    title:
      'Higher compared with lower dietary protein during an energy deficit combined with intense exercise promotes greater lean mass gain and fat mass loss: a randomized trial',
    source: 'American Journal of Clinical Nutrition, 2016',
    url: 'https://doi.org/10.3945/ajcn.115.119339',
    note: '热量赤字结合高强度训练时，高蛋白摄入（2.4 vs 1.2 g/kg/天）保留更多瘦体重并减掉更多脂肪。',
  },
  {
    id: 8,
    title: 'Long-term weight loss maintenance',
    source: 'American Journal of Clinical Nutrition, 2005',
    url: 'https://doi.org/10.1093/ajcn/82.1.222S',
    note: '综述长期维持减重的特征：规律进食早餐、稳定的高身体活动量、规律的自我监测与一致的周末/工作日饮食模式。',
  },
  {
    id: 9,
    title: 'Human energy requirements: Report of a Joint FAO/WHO/UNU Expert Consultation',
    source: 'FAO Food and Nutrition Technical Report Series 1, 2004',
    url: 'https://www.fao.org/4/y5686e/y5686e00.htm',
    note: '成人身体活动水平（PAL）分级：久坐/轻活动生活方式约 1.40–1.69、活跃约 1.70–1.99、高强度约 2.00–2.40；本应用取 1.4 / 1.5 / 1.6 作为非运动基础活动系数。',
  },
  {
    id: 10,
    title: '2011 Compendium of Physical Activities: a second update of codes and MET values',
    source: 'Medicine & Science in Sports & Exercise, 2011',
    url: 'https://doi.org/10.1249/MSS.0b013e31821ece12',
    note: 'MET 值标准：1 MET 约等于静息代谢，所以有氧/专注的运动净消耗按 (MET − 1) 计算，避免与每日基础消耗重复计算。',
  },
]

const nutrition = computed(() => data.value?.nutrition || null)
const metrics = computed(() => data.value?.metrics || null)
const energy = computed(() => data.value?.energy || null)
const statusKey = computed(() => nutrition.value?.balance_status || 'none')

const statusMeta = computed(() => {
  switch (statusKey.value) {
    case 'deficit':
      return {
        label: '赤字',
        color: 'var(--teal)',
        desc: '今日摄入低于每日消耗，能量处于负平衡。',
      }
    case 'surplus':
      return {
        label: '过剩',
        color: '#f0b45a',
        desc: '今日摄入高于每日消耗，能量处于正平衡。',
      }
    case 'balanced':
      return {
        label: '平衡',
        color: 'var(--text)',
        desc: '今日摄入与每日消耗大致相当（±200 kcal 内）。',
      }
    default:
      return {
        label: '待记录',
        color: 'var(--muted)',
        desc: '设置饮食画像或记录今天吃了什么后，即可查看你的热量平衡状态。',
      }
  }
})

const intakeSourceLabel = computed(
  () =>
    ({
      recorded: '今日饮食明细合计',
      estimated: '按饮食画像基线估算',
    })[nutrition.value?.intake_source] || ''
)

const intakeDisplay = computed(() => {
  const n = nutrition.value
  if (!n || n.intake_kcal === null || n.intake_kcal === undefined) return '—'
  return (n.intake_source === 'estimated' ? '≈ ' : '') + n.intake_kcal + ' kcal'
})

const balanceDisplay = computed(() => {
  const n = nutrition.value
  if (!n || n.balance_kcal === null || n.balance_kcal === undefined) return '—'
  const v = n.balance_kcal
  return (v > 0 ? '+' : '') + v + ' kcal'
})

const selectedStage = computed(() =>
  STAGES.find((s) => s.key === statusKey.value) || null
)

function fmt(value, suffix = '') {
  return value === null || value === undefined ? '—' : value + suffix
}

onMounted(async () => {
  try {
    const { data: res } = await http.get('/api/guide.php')
    data.value = res
  } catch (e) {
    error.value = e?.response?.data?.error || '加载失败，请刷新重试'
  } finally {
    loading.value = false
  }
})
</script>

<template>
  <div class="guide">
    <header class="page-header">
      <router-link class="back" :to="{ name: 'dashboard' }">← 返回</router-link>
      <h1>热量平衡 · 能量收支</h1>
    </header>

    <p v-if="loading" class="hint">加载中…</p>
    <p v-else-if="error" class="hint error">{{ error }}</p>

    <template v-else-if="data">
      <section class="hero">
        <div class="hero-main">
          <p class="hero-label">今日热量平衡</p>
          <p class="hero-value" :style="{ color: statusMeta.color }">{{ statusMeta.label }}</p>
          <p class="hero-sub">{{ statusMeta.desc }}</p>
          <p v-if="intakeSourceLabel" class="hero-source">摄入来源：{{ intakeSourceLabel }}</p>
          <p v-if="energy && energy.base_kcal !== null" class="hero-source">
            今日总消耗 = 基础 {{ energy.base_kcal }} + 运动 {{ energy.exercise_kcal }} kcal
          </p>
          <p v-if="statusKey === 'none'" class="hero-note">
            可前往
            <router-link :to="{ name: 'diet' }">饮食页</router-link>
            设置饮食画像或记录今天吃了什么；每日基础消耗需要先在
            <router-link :to="{ name: 'profile' }">个人资料</router-link>
            完善身高、体重、年龄、性别与日常非运动活动。
          </p>
        </div>
        <div class="hero-metrics">
          <div class="hm-item">
            <span>今日摄入</span>
            <strong>{{ intakeDisplay }}</strong>
          </div>
          <div class="hm-item">
            <span>今日总消耗</span>
            <strong>{{ fmt(energy?.total_kcal ?? metrics?.base_expenditure_kcal, ' kcal') }}</strong>
          </div>
          <div class="hm-item">
            <span>差值</span>
            <strong :style="{ color: statusMeta.color }">{{ balanceDisplay }}</strong>
          </div>
        </div>
      </section>

      <section class="card">
        <p class="card-title">如何计算</p>

        <div class="formula-box">
          <p class="formula-line">热量平衡 = 今日摄入 − 今日总消耗</p>
          <p class="formula-line accent">今日总消耗 = 非运动基础消耗 + 今日运动净消耗</p>
        </div>

        <ul class="calc-list">
          <li class="calc-item">
            <div class="calc-head">
              <span class="calc-dot base"></span>
              <strong>非运动基础消耗</strong>
              <span class="calc-expr">BMR × 日常非运动活动系数</span>
            </div>
            <p class="calc-desc">Mifflin-St Jeor 公式估算基础代谢率，再乘以下活动系数（参考 FAO/WHO/UNU 2004）：</p>
            <div class="coef-row">
              <span class="coef-chip">久坐办公 <b>1.4</b></span>
              <span class="coef-chip">日常走动较多 <b>1.5</b></span>
              <span class="coef-chip">体力工作 <b>1.6</b></span>
            </div>
          </li>
          <li class="calc-item">
            <div class="calc-head">
              <span class="calc-dot exercise"></span>
              <strong>今日运动净消耗</strong>
              <span class="calc-expr">当天训练记录估算之和</span>
            </div>
            <p class="calc-desc">有氧/专注按 (MET − 1) 计算，已扣除计入基础消耗的静息部分；力量按动作估算。</p>
          </li>
        </ul>

        <div class="range-row">
          <span class="range-label">差值判定</span>
          <span class="range-chip deficit">＜ −200 赤字</span>
          <span class="range-chip balanced">±200 平衡</span>
          <span class="range-chip surplus">＞ +200 过剩</span>
        </div>

        <p class="calc-note">
          食物热量与运动消耗均为估算值，BMR 公式与活动系数存在约 ±10% 个体误差；以上为应用展示区间，仅供参考，不构成医学诊断，建议关注 2–4 周趋势。
        </p>
      </section>

      <section class="card">
        <p class="card-title">不同阶段的建议</p>
        <div class="stage-list">
          <div
            v-for="s in STAGES"
            :key="s.key"
            :class="['stage-card', { active: selectedStage && s.key === selectedStage.key }]"
          >
            <div class="stage-head">
              <div>
                <p class="stage-name">
                  {{ s.label }}
                  <span class="stage-tag">{{ s.tagline }}</span>
                </p>
              </div>
              <span v-if="selectedStage && s.key === selectedStage.key" class="badge">当前</span>
            </div>
            <p class="text">{{ s.summary }}</p>
            <ul class="tips">
              <li v-for="t in s.tips" :key="t">{{ t }}</li>
            </ul>
          </div>
        </div>
      </section>

      <section class="card">
        <p class="card-title">文献依据</p>
        <ol class="refs">
          <li v-for="r in REFERENCES" :key="r.id" class="ref-item">
            <a class="ref-link" :href="r.url" target="_blank" rel="noopener noreferrer">
              {{ r.title }} ↗
            </a>
            <p class="ref-source">{{ r.source }}</p>
            <p class="ref-note">{{ r.note }}</p>
          </li>
        </ol>
        <p class="disclaimer">
          以上内容基于公开健康研究整理，用于健康科普与饮食参考，不构成医疗建议；如需减重、增重或存在慢性病、进食障碍、孕期等特殊情况，请咨询医生或注册营养师。
        </p>
      </section>
    </template>
  </div>
</template>

<style scoped>
.guide {
  max-width: 640px;
  margin: 0 auto;
  padding: 24px 16px 48px;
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
  background:
    radial-gradient(420px 200px at 100% 0%, rgba(87, 214, 176, 0.14), transparent 65%),
    var(--card);
  border: 1px solid var(--card-border);
  border-radius: 18px;
  padding: 22px;
  margin-bottom: 16px;
}

.hero-label {
  margin: 0;
  font-size: 12px;
  letter-spacing: 1.2px;
  color: var(--muted);
}

.hero-value {
  margin: 6px 0 0;
  font-size: 30px;
  font-weight: 700;
  line-height: 1.2;
}

.hero-sub {
  margin: 8px 0 0;
  font-size: 14px;
  line-height: 1.65;
}

.hero-source {
  margin: 6px 0 0;
  font-size: 12px;
  color: var(--muted);
}

.hero-note {
  margin: 10px 0 0;
  font-size: 13px;
  color: var(--muted);
  line-height: 1.7;
}

.hero-note a {
  color: var(--teal);
}

.hero-metrics {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 10px;
  margin-top: 18px;
}

.hm-item {
  background: rgba(255, 255, 255, 0.03);
  border: 1px solid var(--card-border);
  border-radius: 12px;
  padding: 10px 12px;
  display: flex;
  flex-direction: column;
  gap: 4px;
}

.hm-item span {
  font-size: 11px;
  color: var(--muted);
  white-space: nowrap;
  overflow: hidden;
  text-overflow: ellipsis;
}

.hm-item strong {
  font-size: 15px;
  font-variant-numeric: tabular-nums;
  white-space: nowrap;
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
  margin: 0;
  font-size: 14px;
  line-height: 1.75;
  color: var(--text);
}

.text.muted {
  margin-top: 10px;
  font-size: 13px;
  color: var(--muted);
}

.formula-box {
  background: var(--bg-soft);
  border: 1px solid var(--card-border);
  border-radius: 12px;
  padding: 11px 14px;
  display: flex;
  flex-direction: column;
  gap: 5px;
}

.formula-line {
  margin: 0;
  font-size: 14px;
  line-height: 1.5;
  font-weight: 600;
  color: var(--text);
}

.formula-line.accent {
  color: var(--teal);
}

.calc-list {
  list-style: none;
  margin: 12px 0 0;
  padding: 0;
  display: flex;
  flex-direction: column;
  gap: 10px;
}

.calc-item + .calc-item {
  padding-top: 10px;
  border-top: 1px solid rgba(255, 255, 255, 0.06);
}

.calc-head {
  display: flex;
  align-items: center;
  flex-wrap: wrap;
  gap: 6px;
  font-size: 13px;
  line-height: 1.5;
}

.calc-dot {
  width: 7px;
  height: 7px;
  border-radius: 50%;
  flex-shrink: 0;
}

.calc-dot.base {
  background: var(--purple);
}

.calc-dot.exercise {
  background: var(--pink);
}

.calc-head strong {
  font-size: 13px;
  font-weight: 600;
}

.calc-expr {
  font-size: 12px;
  color: var(--muted);
}

.calc-desc {
  margin: 5px 0 0 13px;
  font-size: 12px;
  line-height: 1.65;
  color: var(--muted);
}

.coef-row {
  display: flex;
  flex-wrap: wrap;
  gap: 6px;
  margin: 8px 0 0 13px;
}

.coef-chip {
  font-size: 12px;
  color: var(--muted);
  background: var(--bg-soft);
  border: 1px solid var(--card-border);
  border-radius: 999px;
  padding: 3px 9px;
  white-space: nowrap;
  line-height: 1.4;
}

.coef-chip b {
  color: var(--text);
  font-weight: 600;
  margin-left: 3px;
}

.range-row {
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  gap: 6px;
  margin-top: 12px;
  padding-top: 12px;
  border-top: 1px solid rgba(255, 255, 255, 0.06);
}

.range-label {
  font-size: 12px;
  color: var(--muted);
  margin-right: 2px;
}

.range-chip {
  font-size: 11px;
  line-height: 1.4;
  border-radius: 999px;
  padding: 3px 8px;
  border: 1px solid var(--card-border);
  white-space: nowrap;
}

.range-chip.deficit {
  color: var(--teal);
  border-color: rgba(87, 214, 176, 0.4);
  background: rgba(87, 214, 176, 0.08);
}

.range-chip.balanced {
  color: #b79bff;
  border-color: rgba(160, 124, 245, 0.4);
  background: rgba(160, 124, 245, 0.08);
}

.range-chip.surplus {
  color: #f0b45a;
  border-color: rgba(240, 180, 90, 0.4);
  background: rgba(240, 180, 90, 0.08);
}

.calc-note {
  margin: 10px 0 0;
  font-size: 11px;
  line-height: 1.65;
  color: var(--muted);
}

.stage-list {
  display: flex;
  flex-direction: column;
  gap: 12px;
}

.stage-card {
  background: var(--bg-soft);
  border: 1px solid transparent;
  border-radius: 14px;
  padding: 16px;
}

.stage-card.active {
  border-color: rgba(87, 214, 176, 0.45);
  background: rgba(87, 214, 176, 0.06);
}

.stage-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
  margin-bottom: 8px;
}

.stage-name {
  margin: 0;
  font-size: 17px;
  font-weight: 700;
}

.stage-tag {
  font-size: 12px;
  font-weight: 500;
  color: var(--teal);
  margin-left: 6px;
}

.badge {
  flex-shrink: 0;
  font-size: 11px;
  color: var(--teal);
  border: 1px solid rgba(87, 214, 176, 0.5);
  border-radius: 999px;
  padding: 3px 9px;
  background: rgba(87, 214, 176, 0.08);
}

.tips {
  margin: 10px 0 0;
  padding: 0;
  list-style: none;
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.tips li {
  position: relative;
  padding-left: 16px;
  font-size: 14px;
  line-height: 1.7;
}

.tips li::before {
  content: '';
  position: absolute;
  left: 0;
  top: 9px;
  width: 6px;
  height: 6px;
  border-radius: 50%;
  background: var(--teal);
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
  .guide {
    max-width: 960px;
    padding: 36px 32px 64px;
  }

  .page-header h1 {
    font-size: 22px;
  }

  .hero {
    display: grid;
    grid-template-columns: minmax(0, 1.1fr) minmax(0, 0.9fr);
    align-items: center;
    gap: 24px;
    padding: 26px 28px;
  }

  .hero-metrics {
    margin-top: 0;
  }

  .card {
    padding: 24px;
  }
}
</style>
