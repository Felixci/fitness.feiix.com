<script setup>
import { computed } from 'vue'

const props = defineProps({
  values: { type: Array, default: () => [] },
  labels: { type: Array, default: () => [] },
  positiveColor: { type: String, default: '#ef7aa8' },
  negativeColor: { type: String, default: '#57d6b0' },
  unit: { type: String, default: '' },
})

const W = 600
const H = 220
const PAD = { left: 46, right: 14, top: 14, bottom: 28 }
const innerW = W - PAD.left - PAD.right
const innerH = H - PAD.top - PAD.bottom

function toNum(raw) {
  if (raw === null || raw === undefined || raw === '' || Number.isNaN(Number(raw))) return null
  return Number(raw)
}

const nums = computed(() => props.values.map(toNum))
const valid = computed(() => nums.value.filter((v) => v !== null))
const hasData = computed(() => valid.value.length > 0)

const bounds = computed(() => {
  if (!hasData.value) return { min: -1, max: 1 }
  let min = Math.min(0, ...valid.value)
  let max = Math.max(0, ...valid.value)
  if (min === max) max = min + 1
  const span = max - min
  if (max > 0) max += span * 0.05
  if (min < 0) min -= span * 0.05
  return { min, max }
})

function yFor(v) {
  const { min, max } = bounds.value
  return PAD.top + innerH - ((v - min) / (max - min)) * innerH
}

const zeroY = computed(() => yFor(0))

const bars = computed(() => {
  const n = nums.value.length
  if (!n) return []
  const slot = innerW / n
  const barW = Math.max(1.5, slot * 0.62)
  const out = []
  nums.value.forEach((v, i) => {
    if (v === null) return
    const cx = PAD.left + (i + 0.5) * slot
    const yv = yFor(v)
    out.push({
      x: cx - barW / 2,
      y: Math.min(yv, zeroY.value),
      w: barW,
      h: Math.max(1, Math.abs(yv - zeroY.value)),
      color: v >= 0 ? props.positiveColor : props.negativeColor,
    })
  })
  return out
})

const yTicks = computed(() => {
  const { min, max } = bounds.value
  return [max, (min + max) / 2, min].map((v) => ({
    value: Math.round(v),
    y: yFor(v),
  }))
})

const xLabels = computed(() => {
  const n = nums.value.length
  if (!n) return []
  const idxs = n === 1 ? [0] : [0, Math.floor((n - 1) / 2), n - 1]
  return idxs.map((i) => {
    const slot = innerW / n
    const cx = PAD.left + (i + 0.5) * slot
    return {
      x: cx,
      anchor: n === 1 ? 'middle' : i === 0 ? 'start' : i === n - 1 ? 'end' : 'middle',
      text: (props.labels[i] || '').slice(5),
    }
  })
})
</script>

<template>
  <svg :viewBox="`0 0 ${W} ${H}`" class="chart">
    <g v-for="(t, i) in yTicks" :key="i">
      <line :x1="PAD.left" :x2="W - PAD.right" :y1="t.y" :y2="t.y" stroke="rgba(255,255,255,0.06)" />
      <text x="4" :y="t.y + 3" fill="#8b8b99" font-size="10">{{ t.value }}{{ unit }}</text>
    </g>

    <template v-if="hasData">
      <line
        :x1="PAD.left"
        :x2="W - PAD.right"
        :y1="zeroY"
        :y2="zeroY"
        stroke="rgba(255,255,255,0.18)"
      />
      <rect
        v-for="(b, bi) in bars"
        :key="bi"
        :x="b.x"
        :y="b.y"
        :width="b.w"
        :height="b.h"
        :fill="b.color"
        rx="1.2"
      />
      <text
        v-for="(l, li) in xLabels"
        :key="li"
        :x="l.x"
        :y="H - 8"
        :text-anchor="l.anchor"
        fill="#8b8b99"
        font-size="10"
      >
        {{ l.text }}
      </text>
    </template>

    <text v-else x="300" y="112" text-anchor="middle" fill="#8b8b99" font-size="13">暂无数据</text>
  </svg>
</template>

<style scoped>
.chart {
  width: 100%;
  height: auto;
  display: block;
}
</style>
