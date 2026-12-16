<script setup>
import { useRouter } from 'vue-router'
import WorkoutRecorder from '../components/WorkoutRecorder.vue'
import AvatarEditor from '../components/AvatarEditor.vue'

const router = useRouter()
</script>

<template>
  <div class="avatar-page">
    <header class="page-header">
      <button class="back" type="button" @click="router.push({ name: 'dashboard' })">← 返回</button>
      <h1>打卡</h1>
      <router-link class="history-link" :to="{ name: 'train' }">训练历史 →</router-link>
    </header>

    <section class="card">
      <p class="card-title">记录训练</p>
      <WorkoutRecorder />
    </section>

    <section class="card">
      <AvatarEditor />
    </section>
  </div>
</template>

<style scoped>
.avatar-page {
  max-width: 560px;
  margin: 0 auto;
  padding: 24px 20px 48px;
}

.page-header {
  display: flex;
  align-items: center;
  gap: 12px;
  margin-bottom: 20px;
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
  font-size: 20px;
}

.history-link {
  margin-left: auto;
  color: var(--muted);
  font-size: 13px;
  text-decoration: none;
}

.history-link:hover {
  color: var(--text);
}

.card {
  background: var(--card);
  border: 1px solid var(--card-border);
  border-radius: var(--radius);
  padding: 20px;
  margin-bottom: 16px;
}

.card-title {
  margin: 0 0 14px;
  font-size: 13px;
  color: var(--muted);
  letter-spacing: 1px;
}

@media (min-width: 900px) {
  .avatar-page {
    max-width: 640px;
    padding: 36px 24px 64px;
  }
}
</style>
