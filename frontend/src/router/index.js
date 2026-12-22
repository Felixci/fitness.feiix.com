import { createRouter, createWebHistory } from 'vue-router'
import { auth, loadMe } from '../stores/auth'

// 路由级懒加载：首屏只下载核心包，其余页面进入时按需加载
const LoginView = () => import('../views/LoginView.vue')
const DashboardView = () => import('../views/DashboardView.vue')
const ProfileView = () => import('../views/ProfileView.vue')
const TrainView = () => import('../views/TrainView.vue')
const DietView = () => import('../views/DietHistoryView.vue')
const BodyView = () => import('../views/BodyView.vue')
const StatsView = () => import('../views/StatsView.vue')
const AttributeView = () => import('../views/AttributeView.vue')
const AttributeMoreView = () => import('../views/AttributeMoreView.vue')
const AvatarView = () => import('../views/AvatarView.vue')
const BodyTypeGuideView = () => import('../views/BodyTypeGuideView.vue')
const EnergyBalanceGuideView = () => import('../views/EnergyBalanceGuideView.vue')
const AiDietView = () => import('../views/AiDietView.vue')
const DietProfileView = () => import('../views/DietProfileView.vue')

const routes = [
  { path: '/', name: 'dashboard', component: DashboardView, meta: { requiresAuth: true } },
  { path: '/login', name: 'login', component: LoginView },
  { path: '/profile', name: 'profile', component: ProfileView, meta: { requiresAuth: true } },
  { path: '/avatar', name: 'avatar', component: AvatarView, meta: { requiresAuth: true } },
  { path: '/train', name: 'train', component: TrainView, meta: { requiresAuth: true } },
  { path: '/diet', name: 'diet', component: DietView, meta: { requiresAuth: true } },
  { path: '/diet/manage', redirect: { name: 'diet' } },
  { path: '/diet/ai', name: 'diet-ai', component: AiDietView, meta: { requiresAuth: true } },
  { path: '/diet/profile', name: 'diet-profile', component: DietProfileView, meta: { requiresAuth: true } },
  { path: '/body', name: 'body', component: BodyView, meta: { requiresAuth: true } },
  { path: '/stats', name: 'stats', component: StatsView, meta: { requiresAuth: true } },
  { path: '/attr/:type', name: 'attr', component: AttributeView, meta: { requiresAuth: true } },
  { path: '/attr/:type/more', name: 'attr-more', component: AttributeMoreView, meta: { requiresAuth: true } },
  { path: '/guide/body-type', name: 'guide-body', component: BodyTypeGuideView, meta: { requiresAuth: true } },
  { path: '/guide/energy-balance', name: 'guide-energy', component: EnergyBalanceGuideView, meta: { requiresAuth: true } },
  { path: '/:pathMatch(.*)*', redirect: '/' },
]

const router = createRouter({
  history: createWebHistory(),
  routes,
  scrollBehavior(to, from, savedPosition) {
    if (savedPosition) return savedPosition
    return { top: 0, left: 0 }
  },
})

router.beforeEach(async (to) => {
  if (!auth.ready) await loadMe()
  if (to.meta.requiresAuth && !auth.user) {
    return { name: 'login' }
  }
  if (to.name === 'login' && auth.user) {
    return { name: 'dashboard' }
  }
})

export default router
