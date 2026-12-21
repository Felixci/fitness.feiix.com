<script setup>
import { ref, computed } from 'vue'
import { useRouter } from 'vue-router'
import { login, register } from '../stores/auth'

const router = useRouter()
const mode = ref('login')
const username = ref('')
const password = ref('')
const loading = ref(false)
const error = ref('')

const isRegister = computed(() => mode.value === 'register')

function switchMode(next) {
  mode.value = next
  error.value = ''
}

async function submit() {
  error.value = ''
  if (!username.value.trim() || !password.value) {
    error.value = '请填写用户名和密码'
    return
  }
  loading.value = true
  try {
    if (isRegister.value) {
      await register(username.value.trim(), password.value)
    } else {
      await login(username.value.trim(), password.value)
    }
    router.push({ name: 'dashboard' })
  } catch (e) {
    error.value = e?.response?.data?.error || '请求失败，请稍后再试'
  } finally {
    loading.value = false
  }
}
</script>

<template>
  <div class="auth-page">
    <div class="auth-card">
      <header class="brand">
        <div class="brand-mark">FIT</div>
        <h1>Fitness</h1>
        <p class="subtitle">健身 · 记录 · 成长</p>
      </header>

      <div class="tabs">
        <button :class="['tab', { active: mode === 'login' }]" type="button" @click="switchMode('login')">
          登录
        </button>
        <button :class="['tab', { active: mode === 'register' }]" type="button" @click="switchMode('register')">
          注册
        </button>
      </div>

      <form class="form" @submit.prevent="submit">
        <label class="field">
          <span>用户名</span>
          <input
            v-model="username"
            type="text"
            autocomplete="username"
            placeholder="3-20 位字母、数字或下划线"
            maxlength="20"
          />
        </label>

        <label class="field">
          <span>密码</span>
          <input
            v-model="password"
            type="password"
            :autocomplete="isRegister ? 'new-password' : 'current-password'"
            placeholder="至少 6 位"
          />
        </label>

        <p v-if="error" class="error">{{ error }}</p>

        <button class="submit" type="submit" :disabled="loading">
          {{ loading ? '处理中…' : isRegister ? '创建账号' : '登录' }}
        </button>
      </form>
    </div>
  </div>
</template>

<style scoped>
.auth-page {
  min-height: 100vh;
  min-height: 100dvh;
  display: flex;
  padding: 24px;
}

.auth-card {
  margin: auto;
  width: 100%;
  max-width: 420px;
  background: var(--card);
  border: 1px solid var(--card-border);
  border-radius: 24px;
  padding: 32px 28px;
  box-shadow: 0 30px 80px rgba(0, 0, 0, 0.45);
}

.brand {
  text-align: center;
  margin-bottom: 24px;
}

.brand-mark {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  width: 56px;
  height: 56px;
  border-radius: 18px;
  background: linear-gradient(135deg, var(--pink), var(--purple));
  color: #fff;
  font-weight: 800;
  letter-spacing: 1px;
  margin-bottom: 12px;
}

.brand h1 {
  margin: 0;
  font-size: 24px;
  letter-spacing: 0.5px;
}

.subtitle {
  margin: 6px 0 0;
  color: var(--muted);
  font-size: 13px;
}

.tabs {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 8px;
  background: var(--bg-soft);
  padding: 6px;
  border-radius: 12px;
  margin-bottom: 24px;
}

.tab {
  border: 0;
  background: transparent;
  color: var(--muted);
  padding: 10px;
  border-radius: 9px;
  font-size: 14px;
  cursor: pointer;
  transition: all 0.2s ease;
}

.tab.active {
  background: var(--card-border);
  color: var(--text);
}

.form {
  display: flex;
  flex-direction: column;
  gap: 16px;
}

.field {
  display: flex;
  flex-direction: column;
  gap: 8px;
}

.field span {
  font-size: 13px;
  color: var(--muted);
}

.field input {
  background-color: var(--bg-soft);
  border: 1px solid var(--card-border);
  border-radius: 12px;
  padding: 0 14px;
  height: 46px;
  box-sizing: border-box;
  color: var(--text);
  font-size: 16px;
  line-height: 1.2;
  outline: none;
  width: 100%;
  -webkit-appearance: none;
  appearance: none;
  transition: border-color 0.2s ease;
}

.field input:focus {
  border-color: var(--pink);
}

.error {
  margin: 0;
  color: var(--danger);
  font-size: 13px;
}

.submit {
  margin-top: 4px;
  border: 0;
  border-radius: 12px;
  padding: 14px;
  font-size: 16px;
  font-weight: 600;
  color: #fff;
  background: linear-gradient(135deg, var(--pink), var(--purple));
  cursor: pointer;
  transition: opacity 0.2s ease;
}

.submit:disabled {
  opacity: 0.6;
  cursor: default;
}
</style>
