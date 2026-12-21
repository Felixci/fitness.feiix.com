import { createApp } from 'vue'
import App from './App.vue'
import router from './router'
import './styles/main.css'

createApp(App).use(router).mount('#app')

// 禁止双指缩放 / 双击放大（iOS Safari 会忽略 viewport 的 user-scalable=no）
for (const type of ['gesturestart', 'gesturechange']) {
  document.addEventListener(type, (event) => event.preventDefault())
}
document.addEventListener(
  'touchmove',
  (event) => {
    if (event.touches.length > 1) event.preventDefault()
  },
  { passive: false }
)

// 移动端键盘：输入框聚焦 / 视口变化时，把输入框滚到可见区域
let focusTimer = null
document.addEventListener('focusin', (event) => {
  const el = event.target
  if (!(el instanceof HTMLElement)) return
  if (!el.matches('input, textarea, select')) return
  clearTimeout(focusTimer)
  focusTimer = setTimeout(() => {
    el.scrollIntoView({ block: 'center', behavior: 'smooth' })
  }, 350)
})

if (window.visualViewport) {
  let vvTimer = null
  window.visualViewport.addEventListener('resize', () => {
    clearTimeout(vvTimer)
    vvTimer = setTimeout(() => {
      const el = document.activeElement
      if (el instanceof HTMLElement && el.matches('input, textarea, select')) {
        el.scrollIntoView({ block: 'center', behavior: 'smooth' })
      }
    }, 150)
  })
}

if ('serviceWorker' in navigator && import.meta.env.PROD) {
  window.addEventListener('load', () => {
    navigator.serviceWorker.register('/sw.js').catch(() => {})
  })
}
