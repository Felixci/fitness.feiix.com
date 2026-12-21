<script setup>
import { ref, computed, onMounted } from 'vue'
import http from '../api/http'

const loading = ref(true)
const error = ref('')
const data = ref(null)

const MUSCLE_LABELS = { low: '低', medium: '中', high: '高' }
const FAT_LABELS = { low: '低', medium: '中', high: '高' }

const STAGES = [
  {
    key: 'low-low',
    muscle: 'low',
    fat: 'low',
    name: '偏瘦',
    direction: '增肌增重',
    summary: '热量小幅盈余 + 全身抗阻训练，优先增加肌肉与体重。',
    tips: [
      '每周 2–3 次全身抗阻训练，覆盖胸、背、腿、肩、手臂与核心，循序渐进增加重量或次数。',
      '每日摄入比维持热量高约 200–300 kcal，蛋白质约 1.6 g/kg 体重/天，少量多餐更容易吃够。',
      '有氧保持每周约 150 分钟中等强度即可，避免过量有氧消耗热量、影响恢复。',
      '优先保证睡眠与恢复；每 2–4 周按体重趋势（而不是单日数字）微调饮食。',
    ],
  },
  {
    key: 'low-medium',
    muscle: 'low',
    fat: 'medium',
    name: '匀称偏软',
    direction: '增肌为主，轻度控脂',
    summary: '以抗阻增肌为主，配合规律有氧与饮食质量，暂不需要严格节食。',
    tips: [
      '每周 2–3 次全身抗阻训练，逐步提高训练量，这是改善「偏软」最直接的方式。',
      '蛋白质约 1.6 g/kg 体重/天；热量先维持或小幅盈余约 100–200 kcal。',
      '每周 150–300 分钟中等强度有氧（快走、骑行等），帮助改善心肺与体脂。',
      '减少含糖饮料与高油零食，主食优先全谷物，蔬果每天至少 400 g。',
    ],
  },
  {
    key: 'low-high',
    muscle: 'low',
    fat: 'high',
    name: '超重',
    direction: '减脂优先，抗阻保肌',
    summary: '先以温和热量赤字减脂，同时用抗阻训练与足够蛋白尽量保住肌肉。',
    tips: [
      '每日热量缺口约 300–500 kcal，目标体重下降速度约 0.25–0.5 kg/周，避免极低热量节食。',
      '每周 2–3 次抗阻训练 + 每周 150–300 分钟中等强度有氧，减脂尽量以脂肪为主。',
      '蛋白质约 1.6 g/kg 体重/天；在较大热量缺口加高强度训练时，可提高到 2.0–2.4 g/kg。',
      '关注 2–4 周体重与腰围趋势；平台期先检查记录准确性，再小幅调整 100–200 kcal。',
    ],
  },
  {
    key: 'medium-low',
    muscle: 'medium',
    fat: 'low',
    name: '精瘦',
    direction: '渐进增肌，提升力量',
    summary: '以渐进超负荷提升力量与肌肉量，热量维持到小幅盈余即可。',
    tips: [
      '每周 3 次左右渐进抗阻训练，优先复合动作，记录重量与次数来保证渐进超负荷。',
      '蛋白质约 1.6 g/kg 体重/天，热量维持或小幅盈余约 200 kcal。',
      '每周约 150 分钟中等强度有氧维持心肺，不必过量。',
      '保证 7–9 小时睡眠与训练间隔，恢复不足会限制增肌与力量进步。',
    ],
  },
  {
    key: 'medium-medium',
    muscle: 'medium',
    fat: 'medium',
    name: '匀称',
    direction: '保持与提升',
    summary: '保持现有肌肉与体脂水平，重点提升训练表现、饮食质量与长期习惯。',
    tips: [
      '每周 2–3 次抗阻训练 + 每周 150–300 分钟中等强度有氧。',
      '蛋白质约 1.6 g/kg；蔬果每天≥400 g、膳食纤维约 25 g、盐＜5 g、游离糖＜总能量 10%。',
      '训练上逐步增加重量、次数或组数，避免长期原地踏步。',
      '每 3–6 个月复测体重、腰围或体脂，关注长期趋势而非短期波动。',
    ],
  },
  {
    key: 'medium-high',
    muscle: 'medium',
    fat: 'high',
    name: '微胖',
    direction: '温和减脂，维持肌肉',
    summary: '在保持训练的前提下温和减脂，优先减掉多余脂肪而不是肌肉。',
    tips: [
      '每日热量缺口约 300–500 kcal，优先减少含糖饮料、油炸零食与外卖份量。',
      '每周 2–3 次抗阻训练 + 每周 150–300 分钟中等强度有氧。',
      '蛋白质约 1.6 g/kg 体重/天，有助于在减脂期保留肌肉。',
      '目标体重下降约 0.25–0.5 kg/周；遇到平台先观察 2–4 周趋势再调整。',
    ],
  },
  {
    key: 'high-low',
    muscle: 'high',
    fat: 'low',
    name: '精壮',
    direction: '保持与进阶',
    summary: '低体脂、较高肌肉量，重点是长期维持、恢复与训练进阶。',
    tips: [
      '保持周期化的抗阻训练与渐进超负荷，合理安排减量周避免过度疲劳。',
      '蛋白质约 1.6 g/kg 体重/天即可，不需要长期大幅热量盈余。',
      '每周 150–300 分钟中等强度有氧维持心肺与代谢健康。',
      '关注睡眠、压力与恢复状态；定期体检了解血压、血脂等指标。',
    ],
  },
  {
    key: 'high-medium',
    muscle: 'high',
    fat: 'medium',
    name: '健壮',
    direction: '保持与健康管理',
    summary: '肌肉基础好，维持力量的同时均衡饮食与有氧，兼顾健康指标。',
    tips: [
      '继续每周 2–3 次抗阻训练与规律有氧，避免训练中断导致肌肉与力量流失。',
      '保持蛋白质与膳食质量：蔬果充足、少加工食品、控制盐与游离糖。',
      '关注腰围、血压、血脂与血糖等健康指标，而不只看体重。',
      '避免体重短期大起大落，稳定习惯比短期极端方案更有效。',
    ],
  },
  {
    key: 'high-high',
    muscle: 'high',
    fat: 'high',
    name: '壮硕',
    direction: '减脂保肌',
    summary: '在保留肌肉的前提下温和减脂，改善体脂水平与代谢健康。',
    tips: [
      '每日热量缺口约 300–500 kcal，减重速度控制在约 0.25–0.5 kg/周。',
      '继续每周 2–3 次抗阻训练，蛋白质约 1.6–2.4 g/kg 体重/天，尽量保住肌肉。',
      '增加快走、单车等低冲击有氧至每周 150–300 分钟，保护关节同时增加消耗。',
      '如合并高血压、高血糖或关节问题，请在医生或营养师指导下制定方案。',
    ],
  },
]

const REFERENCES = [
  {
    id: 1,
    title: 'WHO guidelines on physical activity and sedentary behaviour (2020)',
    source: 'World Health Organization',
    url: 'https://www.who.int/publications/i/item/9789240015128',
    note: '成人每周应进行 150–300 分钟中等强度（或等量高强度）身体活动，并每周至少 2 天进行肌肉强化活动。',
  },
  {
    id: 2,
    title:
      'Muscle-strengthening activities are associated with lower risk and mortality in major non-communicable diseases: a systematic review and meta-analysis of cohort studies',
    source: 'British Journal of Sports Medicine, 2022',
    url: 'https://doi.org/10.1136/bjsports-2021-105061',
    note: '汇总 16 项前瞻性队列研究：肌肉强化活动与全因死亡及心血管病、糖尿病等风险降低约 10–17% 相关。',
  },
  {
    id: 3,
    title:
      'A systematic review, meta-analysis and meta-regression of the effect of protein supplementation on resistance training-induced gains in muscle mass and strength in healthy adults',
    source: 'British Journal of Sports Medicine, 2018',
    url: 'https://doi.org/10.1136/bjsports-2017-097608',
    note: '抗阻训练配合蛋白摄入可增加肌肉量与力量，超过约 1.6 g/kg/天后再增加带来的额外收益有限。',
  },
  {
    id: 4,
    title:
      'Higher compared with lower dietary protein during an energy deficit combined with intense exercise promotes greater lean mass gain and fat mass loss: a randomized trial',
    source: 'American Journal of Clinical Nutrition, 2016',
    url: 'https://doi.org/10.3945/ajcn.115.119339',
    note: '热量赤字结合高强度训练时，高蛋白组（2.4 g/kg/天）相较低蛋白组保留更多瘦体重并减掉更多脂肪。',
  },
  {
    id: 5,
    title: 'Healthy percentage body fat ranges: an approach for developing guidelines based on body mass index',
    source: 'American Journal of Clinical Nutrition, 2000',
    url: 'https://doi.org/10.1093/ajcn/72.3.694',
    note: '基于大样本四室模型/DXA 数据提出健康体脂率参考范围，体脂水平与健康风险相关。',
  },
  {
    id: 6,
    title: 'Body mass index as a measure of body fatness: age- and sex-specific prediction formulas',
    source: 'British Journal of Nutrition, 1991',
    url: 'https://doi.org/10.1079/BJN19910073',
    note: '本应用在没有实测体脂时，使用 Deurenberg 公式由 BMI、年龄和性别估算体脂率（误差约 ±4%）。',
  },
  {
    id: 7,
    title: 'Obesity and overweight — Fact sheet',
    source: 'World Health Organization',
    url: 'https://www.who.int/news-room/fact-sheets/detail/obesity-and-overweight',
    note: 'BMI 是人群层面的粗略指标，不能区分肌肉与脂肪，也不反映脂肪分布。',
  },
]

const currentStage = computed(() => {
  const bt = data.value?.body_type
  if (!bt || !bt.muscle_level || !bt.fat_level) return null
  return STAGES.find((s) => s.muscle === bt.muscle_level && s.fat === bt.fat_level) || null
})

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
      <h1>运动型 · 身体构成</h1>
    </header>

    <p v-if="loading" class="hint">加载中…</p>
    <p v-else-if="error" class="hint error">{{ error }}</p>

    <template v-else-if="data">
      <section class="hero">
        <div class="hero-main">
          <p class="hero-label">当前运动型</p>
          <p class="hero-value">{{ data.body_type.label || '待完善资料' }}</p>
          <div v-if="data.body_type.label" class="hero-tags">
            <span class="tag">肌肉水平 {{ MUSCLE_LABELS[data.body_type.muscle_level] }}</span>
            <span class="tag">体脂水平 {{ FAT_LABELS[data.body_type.fat_level] }}</span>
          </div>
          <p v-else class="hero-note">
            先在
            <router-link :to="{ name: 'profile' }">个人资料</router-link>
            填写性别、出生年、身高、体重后，即可看到你的阶段建议。
          </p>
        </div>
        <div class="hero-metrics">
          <div class="hm-item">
            <span>BMI</span>
            <strong>{{ fmt(data.metrics.bmi) }}</strong>
          </div>
          <div class="hm-item">
            <span>
              体脂率{{
                data.metrics.body_fat_source === 'measured'
                  ? '·实测'
                  : data.metrics.body_fat_source === 'estimated'
                    ? '·估算'
                    : ''
              }}
            </span>
            <strong>{{ fmt(data.metrics.body_fat_pct, '%') }}</strong>
          </div>
          <div class="hm-item">
            <span>体重</span>
            <strong>{{ fmt(data.metrics.weight_kg, ' kg') }}</strong>
          </div>
        </div>
      </section>

      <section class="card">
        <p class="card-title">如何判定</p>
        <p class="text">
          这里不只看 BMI：BMI 只是人群层面的粗略指标，无法区分肌肉与脂肪，也不反映脂肪分布。本页综合两个维度判断运动型：
          <strong>肌肉水平</strong>（由力量训练进展分为低 / 中 / 高）与
          <strong>体脂水平</strong>（优先使用最近 30 天实测体脂率；没有实测时由 BMI、年龄、性别按 Deurenberg
          公式估算）。
        </p>
      </section>

      <section v-if="currentStage" class="card current-card">
        <div class="stage-head">
          <div>
            <p class="card-title">当前阶段建议</p>
            <p class="stage-name">
              {{ currentStage.name }}
              <span class="stage-dir">{{ currentStage.direction }}</span>
            </p>
          </div>
          <span class="badge">当前</span>
        </div>
        <p class="text">{{ currentStage.summary }}</p>
        <ul class="tips">
          <li v-for="t in currentStage.tips" :key="t">{{ t }}</li>
        </ul>
      </section>

      <section class="card">
        <p class="card-title">不同阶段的建议</p>
        <div class="stage-grid">
          <div
            v-for="s in STAGES"
            :key="s.key"
            :class="['stage-card', { active: currentStage && s.key === currentStage.key }]"
          >
            <div class="stage-card-head">
              <strong>{{ s.name }}</strong>
              <span class="stage-dir">{{ s.direction }}</span>
            </div>
            <p class="stage-summary">{{ s.summary }}</p>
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
          以上内容基于公开健康研究整理，用于健康科普与训练参考，不构成医疗建议；如有慢性病、受伤或特殊健康状况，请先咨询医生或注册营养师。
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
    radial-gradient(420px 200px at 0% 0%, rgba(239, 122, 168, 0.16), transparent 65%),
    var(--card);
  border: 1px solid var(--card-border);
  border-radius: 18px;
  padding: 22px;
  margin-bottom: 16px;
}

.hero-value {
  margin: 6px 0 0;
  font-size: 30px;
  font-weight: 700;
  line-height: 1.2;
}

.hero-label {
  margin: 0;
  font-size: 12px;
  letter-spacing: 1.2px;
  color: var(--muted);
}

.hero-tags {
  display: flex;
  flex-wrap: wrap;
  gap: 8px;
  margin-top: 12px;
}

.tag {
  font-size: 12px;
  color: var(--text);
  background: var(--bg-soft);
  border: 1px solid var(--card-border);
  border-radius: 999px;
  padding: 4px 10px;
}

.hero-note {
  margin: 10px 0 0;
  font-size: 13px;
  color: var(--muted);
  line-height: 1.6;
}

.hero-note a {
  color: var(--pink);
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
  font-size: 16px;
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

.current-card {
  border-color: rgba(239, 122, 168, 0.4);
}

.stage-head {
  display: flex;
  align-items: flex-start;
  justify-content: space-between;
  gap: 12px;
}

.stage-name {
  margin: 0 0 8px;
  font-size: 18px;
  font-weight: 700;
}

.stage-dir {
  font-size: 12px;
  font-weight: 500;
  color: var(--pink);
  margin-left: 6px;
}

.badge {
  flex-shrink: 0;
  font-size: 11px;
  color: var(--pink);
  border: 1px solid rgba(239, 122, 168, 0.5);
  border-radius: 999px;
  padding: 3px 9px;
  background: rgba(239, 122, 168, 0.08);
}

.tips {
  margin: 12px 0 0;
  padding: 0;
  list-style: none;
  display: flex;
  flex-direction: column;
  gap: 9px;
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
  background: var(--pink);
}

.stage-grid {
  display: grid;
  grid-template-columns: 1fr;
  gap: 10px;
}

.stage-card {
  background: var(--bg-soft);
  border: 1px solid transparent;
  border-radius: 12px;
  padding: 12px 14px;
}

.stage-card.active {
  border-color: rgba(239, 122, 168, 0.45);
  background: rgba(239, 122, 168, 0.07);
}

.stage-card-head {
  display: flex;
  align-items: baseline;
  gap: 6px;
}

.stage-card-head strong {
  font-size: 14px;
}

.stage-card-head .stage-dir {
  margin-left: 0;
}

.stage-summary {
  margin: 6px 0 0;
  font-size: 13px;
  line-height: 1.65;
  color: var(--muted);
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

  .stage-grid {
    grid-template-columns: repeat(3, minmax(0, 1fr));
  }

  .card {
    padding: 24px;
  }
}
</style>
