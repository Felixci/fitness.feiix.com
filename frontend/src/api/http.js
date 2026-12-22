// 轻量请求封装（原生 fetch）：保持与原先 axios 一致的返回结构 { data }
// 与错误结构 { response: { status, data } }，同时保留 15 秒超时与同源 cookie。
const TIMEOUT_MS = 15000

function buildError(message, status, data) {
  const err = new Error(message)
  if (status !== undefined) {
    err.response = { status, data }
  }
  return err
}

async function request(method, url, body, config = {}) {
  const headers = { Accept: 'application/json', ...(config.headers || {}) }
  const init = {
    method,
    credentials: 'same-origin',
    headers,
  }
  if (body !== undefined && body !== null) {
    if (typeof FormData !== 'undefined' && body instanceof FormData) {
      // 不手动设置 Content-Type，交给浏览器生成 multipart boundary
      init.body = body
      for (const key of Object.keys(headers)) {
        if (key.toLowerCase() === 'content-type') delete headers[key]
      }
    } else {
      const hasContentType = Object.keys(headers).some((k) => k.toLowerCase() === 'content-type')
      if (!hasContentType) headers['Content-Type'] = 'application/json'
      init.body = JSON.stringify(body)
    }
  }

  const controller = new AbortController()
  const timeoutMs = Number(config.timeout) > 0 ? Number(config.timeout) : TIMEOUT_MS
  const timer = setTimeout(() => controller.abort(), timeoutMs)
  init.signal = controller.signal

  let res
  try {
    res = await fetch(url, init)
  } catch (e) {
    clearTimeout(timer)
    if (e && e.name === 'AbortError') {
      throw buildError('请求超时，请重试')
    }
    throw buildError('网络错误，请检查网络后重试')
  }

  try {
    const text = await res.text()
    let data = null
    if (text) {
      try {
        data = JSON.parse(text)
      } catch {
        data = text
      }
    }
    if (!res.ok) {
      const msg = (data && typeof data === 'object' && data.error) || `请求失败（${res.status}）`
      throw buildError(msg, res.status, data)
    }
    return { data, status: res.status }
  } finally {
    clearTimeout(timer)
  }
}

const http = {
  get(url, config) {
    return request('GET', url, undefined, config)
  },
  post(url, body, config) {
    return request('POST', url, body, config)
  },
  put(url, body, config) {
    return request('PUT', url, body, config)
  },
  delete(url, config) {
    return request('DELETE', url, undefined, config)
  },
}

export default http
