import { createRouter, createWebHistory } from 'vue-router'
import Gallery from './views/Gallery.vue'
import Portal from './views/Portal.vue'
import Admin from './views/Admin.vue'
import Guia from './views/Guia.vue'

export const router = createRouter({
  history: createWebHistory(),
  routes: [
    { path: '/', component: Gallery },
    { path: '/portal', component: Portal },
    { path: '/guia', component: Guia },
    { path: '/admin', component: Admin },
  ],
})
