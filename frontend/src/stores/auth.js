import { reactive } from 'vue'
import http from '../api/http'

export const auth = reactive({
  user: null,
  ready: false,
})

export async function loadMe() {
  try {
    const { data } = await http.get('/api/auth/me.php')
    auth.user = data.user
  } catch {
    auth.user = null
  } finally {
    auth.ready = true
  }
}

export async function login(username, password) {
  const { data } = await http.post('/api/auth/login.php', { username, password })
  auth.user = data.user
  return data.user
}

export async function register(username, password) {
  const { data } = await http.post('/api/auth/register.php', { username, password })
  auth.user = data.user
  return data.user
}

export async function logout() {
  try {
    await http.post('/api/auth/logout.php')
  } finally {
    auth.user = null
  }
}
