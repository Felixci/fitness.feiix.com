<script setup>
import { computed } from 'vue'

const props = defineProps({
  values: { type: Array, default: () => [] },
  labels: { type: Array, default: () => [] },
  color: { type: String, default: '#ef7aa8' },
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
  if (!hasData.value) return { min: 0, max: 1 }
  let min = Math.min(...valid.value)
  let max = Math.max(...valid.value)
  if (min === max) {
    const d = Math.abs(min) * 0.05 || 1
    min -= d
    max += d
  } else {
    const pad = (max - min) * 0.1
    min -= pad
    max += pad
  }
  return { min, max }
})

function xFor(i) {
  const n = props.values.length
  if (n <= 1) return PAD.left + innerW / 2
  return PAD.left + (i / (n - 1)) * innerW
}

function yFor(v) {
  const { min, max } = bounds.value
  return PAD.top + innerH - ((v - min) / (max - min)) * innerH
}

const segments = computed(() => {
  const segs = []
  let cur = []
  nums.value.forEach((v, i) => {
    if (v === null) {
      if (cur.length > 1) segs.push(cur)
      cur = []
    } else {
      cur.push({ x: xFor(i), y: yFor(v) })
    }
  })
  if (cur.length > 1) segs.push(cur)
  return segs
})

const dots = computed(() => {
  if (nums.value.length > 31) return []
  const arr = []
  nums.value.forEach((v, i) => {
    if (v !== null) arr.push({ x: xFor(i), y: yFor(v) })
  })
  return arr
})

const yTicks = computed(() => {
  const { min, max } = bounds.value
  return [max, (min + max) / 2, min].map((v) => ({
    value: Math.round(v * 10) / 10,
    y: yFor(v),
  }))
})

const xLabels = computed(() => {
  const n = nums.value.length
  if (!n) return []
  const idxs = n === 1 ? [0] : [0, Math.floor((n - 1) / 2), n - 1]
  return idxs.map((i) => ({
    x: xFor(i),
    anchor: n === 1 ? 'middle' : i === 0 ? 'start' : i === n - 1 ? 'end' : 'middle',
    text: (props.labels[i] || '').slice(5),
  }))
})
</script>

<template>
  <svg :viewBox="`0 0 ${W} ${H}`" class="chart">
    <g v-for="(t, i) in yTicks" :key="i">
      <line :x1="PAD.left" :x2="W - PAD.right" :y1="t.y" :y2="t.y" stroke="rgba(255,255,255,0.06)" />
      <text x="4" :y="t.y + 3" fill="#8b8b99" font-size="10">{{ t.value }}{{ unit }}</text>
    </g>

    <template v-if="hasData">
      <polyline
        v-for="(seg, si) in segments"
        :key="si"
        :points="seg.map((p) => `${p.x},${p.y}`).join(' ')"
        fill="none"
        :stroke="color"
        stroke-width="2.5"
        stroke-linejoin="round"
        stroke-linecap="round"
      />
      <circle v-for="(d, di) in dots" :key="di" :cx="d.x" :cy="d.y" r="2.5" :fill="color" />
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
