import { defineConfig } from 'vite'
import vue from '@vitejs/plugin-vue'
import { fileURLToPath, URL } from 'node:url'

export default defineConfig({
  plugins: [vue()],
  resolve: {
    alias: {
      '@': fileURLToPath(new URL('./src', import.meta.url)),
    },
  },
  build: {
    // 直接输出到站点根目录 public/，与 api/ 共存
    outDir: '../public',
    emptyOutDir: false,
    assetsDir: 'assets',
  },
})
