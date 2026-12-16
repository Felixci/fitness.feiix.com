import { createRouter, createWebHistory } from 'vue-router'
import { auth, loadMe } from '../stores/auth'
import LoginView from '../views/LoginView.vue'
import DashboardView from '../views/DashboardView.vue'
import ProfileView from '../views/ProfileView.vue'
import TrainView from '../views/TrainView.vue'
import DietView from '../views/DietView.vue'
import BodyView from '../views/BodyView.vue'
import StatsView from '../views/StatsView.vue'
import AttributeView from '../views/AttributeView.vue'
import AttributeMoreView from '../views/AttributeMoreView.vue'
import AvatarView from '../views/AvatarView.vue'

const routes = [
  { path: '/', name: 'dashboard', component: DashboardView, meta: { requiresAuth: true } },
  { path: '/login', name: 'login', component: LoginView },
  { path: '/profile', name: 'profile', component: ProfileView, meta: { requiresAuth: true } },
  { path: '/avatar', name: 'avatar', component: AvatarView, meta: { requiresAuth: true } },
  { path: '/train', name: 'train', component: TrainView, meta: { requiresAuth: true } },
  { path: '/diet', name: 'diet', component: DietView, meta: { requiresAuth: true } },
  { path: '/diet/manage', name: 'diet-manage', component: DietView, meta: { requiresAuth: true } },
  { path: '/body', name: 'body', component: BodyView, meta: { requiresAuth: true } },
  { path: '/stats', name: 'stats', component: StatsView, meta: { requiresAuth: true } },
  { path: '/attr/:type', name: 'attr', component: AttributeView, meta: { requiresAuth: true } },
  { path: '/attr/:type/more', name: 'attr-more', component: AttributeMoreView, meta: { requiresAuth: true } },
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
