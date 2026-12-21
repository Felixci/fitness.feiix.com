/* Fitness PWA Service Worker：缓存静态壳，API 不缓存 */
const CACHE_NAME = 'fitness-shell-v6'
const SHELL_URLS = [
  '/',
  '/index.html',
  '/manifest.json',
  '/icons/icon-192.png',
  '/icons/icon-512.png',
  '/icons/apple-touch-icon.png',
]

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches
      .open(CACHE_NAME)
      .then((cache) => cache.addAll(SHELL_URLS))
      .then(() => self.skipWaiting())
  )
})

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches
      .keys()
      .then((keys) =>
        Promise.all(keys.filter((key) => key !== CACHE_NAME).map((key) => caches.delete(key)))
      )
      .then(() => self.clients.claim())
  )
})

// 入口页缓存更新：检测到新版本时清理 /assets/ 中不再被入口页引用的旧构建产物，
// 避免多次发版后旧的带 hash 文件长期堆积在缓存里。
async function updateCachedIndex(indexResponse) {
  try {
    const cache = await caches.open(CACHE_NAME)
    const prev = await cache.match('/index.html')
    const prevText = prev ? await prev.text() : ''
    const nextText = await indexResponse.clone().text()
    await cache.put('/index.html', indexResponse)
    if (prevText && prevText !== nextText) {
      const keep = new Set()
      const re = /\/assets\/[^"'\s>]+/g
      let m
      while ((m = re.exec(nextText))) keep.add(m[0])
      const keys = await cache.keys()
      await Promise.all(
        keys.map((req) => {
          const path = new URL(req.url).pathname
          if (path.startsWith('/assets/') && !keep.has(path)) return cache.delete(req)
          return undefined
        })
      )
    }
  } catch (e) {
    // 缓存维护失败不影响页面返回
  }
}

self.addEventListener('fetch', (event) => {
  const request = event.request
  if (request.method !== 'GET') return

  const url = new URL(request.url)
  if (url.origin !== self.location.origin) return
  // 接口请求不缓存，始终走网络
  if (url.pathname.startsWith('/api/')) return

  if (request.mode === 'navigate') {
    event.respondWith(
      fetch(request)
        .then((response) => {
          updateCachedIndex(response.clone())
          return response
        })
        .catch(() => caches.match('/index.html'))
    )
    return
  }

  event.respondWith(
    caches.match(request).then((cached) => {
      if (cached) return cached
      return fetch(request).then((response) => {
        if (response && response.status === 200 && response.type === 'basic') {
          const copy = response.clone()
          caches.open(CACHE_NAME).then((cache) => cache.put(request, copy))
        }
        return response
      })
    })
  )
})
