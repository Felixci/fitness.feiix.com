<script setup>
import { ref, computed, onBeforeUnmount } from 'vue'
import { useRouter } from 'vue-router'
import http from '../api/http'
import { auth } from '../stores/auth'

const router = useRouter()
const fileInput = ref(null)
const selectedFile = ref(null)
const previewUrl = ref('')
const uploading = ref(false)
const message = ref('')
const error = ref('')

const avatarUrl = computed(() => auth.user?.avatar || '')
const userInitial = computed(() => {
  const name = String(auth.user?.username || '健')
  return name.slice(0, 1).toUpperCase()
})

function clearPreview() {
  if (previewUrl.value) {
    URL.revokeObjectURL(previewUrl.value)
    previewUrl.value = ''
  }
}

function pickFile() {
  error.value = ''
  message.value = ''
  fileInput.value?.click()
}

function onFileChange(event) {
  error.value = ''
  message.value = ''
  const file = event.target.files?.[0]
  if (!file) return
  if (!/^image\/(jpeg|png|webp|gif)$/.test(file.type)) {
    error.value = '仅支持 JPG / PNG / WebP / GIF 图片'
    selectedFile.value = null
    clearPreview()
    event.target.value = ''
    return
  }
  if (file.size > 2 * 1024 * 1024) {
    error.value = '图片太大，最大 2MB'
    selectedFile.value = null
    clearPreview()
    event.target.value = ''
    return
  }
  clearPreview()
  selectedFile.value = file
  previewUrl.value = URL.createObjectURL(file)
}

async function uploadAvatar() {
  if (!selectedFile.value) return
  error.value = ''
  message.value = ''
  uploading.value = true
  try {
    const fd = new FormData()
    fd.append('avatar', selectedFile.value)
    const { data } = await http.post('/api/avatar.php', fd, {
      headers: { 'Content-Type': 'multipart/form-data' },
    })
    if (auth.user) auth.user.avatar = data.avatar
    selectedFile.value = null
    clearPreview()
    if (fileInput.value) fileInput.value.value = ''
    message.value = '头像已更新'
  } catch (e) {
    error.value = e?.response?.data?.error || '上传失败，请重试'
  } finally {
    uploading.value = false
  }
}

async function resetAvatar() {
  if (!auth.user?.avatar || uploading.value) return
  if (!window.confirm('恢复为默认头像？')) return
  error.value = ''
  message.value = ''
  uploading.value = true
  try {
    await http.delete('/api/avatar.php')
    if (auth.user) auth.user.avatar = null
    selectedFile.value = null
    clearPreview()
    message.value = '已恢复默认头像'
  } catch (e) {
    error.value = e?.response?.data?.error || '操作失败，请重试'
  } finally {
    uploading.value = false
  }
}

onBeforeUnmount(clearPreview)
</script>

<template>
  <div class="avatar-page">
    <header class="page-header">
      <button class="back" type="button" @click="router.push({ name: 'dashboard' })">← 返回</button>
      <h1>头像</h1>
    </header>

    <section class="card">
      <div class="avatar-preview">
        <img v-if="previewUrl || avatarUrl" :src="previewUrl || avatarUrl" alt="头像" />
        <span v-else>{{ userInitial }}</span>
      </div>
      <p class="username">{{ auth.user?.username || '' }}</p>

      <input
        ref="fileInput"
        class="file-input"
        type="file"
        accept="image/jpeg,image/png,image/webp,image/gif"
        @change="onFileChange"
      />

      <p class="hint">支持上传自己的图片或截图作为头像：JPG / PNG / WebP / GIF，最大 2MB。</p>

      <p v-if="error" class="error">{{ error }}</p>
      <p v-if="message" class="success">{{ message }}</p>

      <div class="actions">
        <button class="btn primary" type="button" :disabled="uploading" @click="pickFile">
          {{ previewUrl ? '重新选择' : '选择图片' }}
        </button>
        <button
          v-if="selectedFile"
          class="btn primary"
          type="button"
          :disabled="uploading"
          @click="uploadAvatar"
        >
          {{ uploading ? '上传中…' : '保存头像' }}
        </button>
      </div>
      <button
        v-if="avatarUrl"
        class="btn ghost reset"
        type="button"
        :disabled="uploading"
        @click="resetAvatar"
      >
        恢复默认头像
      </button>
    </section>
  </div>
</template>

<style scoped>
.avatar-page {
  max-width: 460px;
  margin: 0 auto;
  padding: 28px 20px 48px;
}

.page-header {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 22px;
}

.back {
  background: none;
  border: none;
  color: var(--muted);
  font-size: 13px;
  cursor: pointer;
  padding: 0;
}

.back:hover {
  color: var(--text);
}

.page-header h1 {
  margin: 0;
  font-size: 22px;
}

.card {
  background: var(--card);
  border: 1px solid var(--card-border);
  border-radius: var(--radius);
  padding: 28px 22px;
  text-align: center;
}

.avatar-preview {
  width: 112px;
  height: 112px;
  margin: 0 auto;
  border-radius: 50%;
  overflow: hidden;
  background: linear-gradient(135deg, #ef7aa8, #a07cf5);
  color: #fff;
  font-size: 40px;
  font-weight: 700;
  display: flex;
  align-items: center;
  justify-content: center;
  border: 2px solid rgba(255, 255, 255, 0.14);
}

.avatar-preview img {
  width: 100%;
  height: 100%;
  object-fit: cover;
  display: block;
}

.username {
  margin: 14px 0 0;
  font-size: 15px;
  color: var(--text);
}

.file-input {
  display: none;
}

.hint {
  margin: 16px 0 0;
  font-size: 12px;
  color: var(--muted);
  line-height: 1.6;
}

.error {
  margin: 12px 0 0;
  font-size: 13px;
  color: var(--danger);
}

.success {
  margin: 12px 0 0;
  font-size: 13px;
  color: var(--teal);
}

.actions {
  display: flex;
  gap: 10px;
  margin-top: 20px;
}

.btn {
  flex: 1;
  padding: 11px 14px;
  border-radius: 12px;
  font-size: 14px;
  cursor: pointer;
  border: 1px solid transparent;
}

.btn:disabled {
  opacity: 0.6;
  cursor: default;
}

.btn.primary {
  background: linear-gradient(90deg, #ef7aa8, #a07cf5);
  color: #fff;
  font-weight: 600;
}

.btn.ghost {
  background: var(--bg-soft);
  border-color: var(--card-border);
  color: var(--muted);
}

.btn.reset {
  width: 100%;
  margin-top: 10px;
}
</style>
