<template>
  <div class="gallery-space">
    <canvas ref="canvasRef" class="space-canvas"></canvas>

    <div class="space-content">
      <section class="panel-space hero">
        <h1 class="hero-title">🚀 UTU Lab</h1>
        <p class="hero-sub">Los proyectos del curso despegan acá.<br>Cada cohete es un alumno — hacé scroll para lanzarlos.</p>
        <div class="chev">▼</div>
      </section>

      <p v-if="error" class="msg err" style="text-align:center">{{ error }}</p>
      <section v-if="!projects.length && !error" class="panel-space">
        <div class="mission-card"><h2>Todavía no despegó nadie</h2><p>¡Sé el primero en subir tu proyecto desde el portal!</p></div>
      </section>

      <section v-for="(p, i) in projects" :key="p.username" class="panel-space mission" :data-idx="i">
        <div class="mission-card" :class="{ grounded: p.status !== 'running' }" @click="open(p)">
          <span class="tag">Misión #{{ i + 1 }}</span>
          <h2>{{ p.student }}</h2>
          <p class="proj">{{ p.project || 'Proyecto sin nombre' }}</p>
          <div class="badges">
            <span class="badge">{{ p.runtime }}</span>
            <span v-if="p.db_type !== 'none'" class="badge">{{ p.db_type }}</span>
            <span class="badge" :class="statusClass(p.status)">{{ statusLabel(p.status) }}</span>
          </div>
          <p class="cta">{{ p.status === 'running' ? '🛰️ Clic para abrir el proyecto' : '⏳ Aún no despegó' }}</p>
        </div>
      </section>

      <section class="panel-space end" v-if="projects.length">
        <p class="end-text">🪐 Fin del lanzamiento — más misiones pronto</p>
      </section>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted, onUnmounted, nextTick } from 'vue'
import gsap from 'gsap'
import { ScrollTrigger } from 'gsap/ScrollTrigger'
import { api } from '../api.js'
import { projectPublicUrl } from '../publicUrl.js'
import { SpaceScene } from '../scene/space.js'

gsap.registerPlugin(ScrollTrigger)

const projects = ref([])
const error = ref('')
const canvasRef = ref(null)
let scene = null
let timer = null
let lastCount = -1

async function load() {
  try {
    const data = await api('/public/projects')
    const countChanged = data.projects.length !== lastCount
    projects.value = data.projects
    if (countChanged) {
      lastCount = data.projects.length
      await nextTick()
      rebuildScene()
    }
  } catch (e) { error.value = e.message }
}

function rebuildScene() {
  ScrollTrigger.getAll().forEach(t => t.kill())
  scene?.dispose()
  scene = new SpaceScene(canvasRef.value, Math.max(projects.value.length, 1))
  projects.value.forEach((p, i) => {
    const el = document.querySelector(`.mission[data-idx="${i}"]`)
    if (!el) return
    gsap.fromTo(el.querySelector('.mission-card'),
      { opacity: 0, y: 60 },
      {
        opacity: 1, y: 0, duration: 1,
        scrollTrigger: { trigger: el, start: 'top 75%' },
      })
    ScrollTrigger.create({
      trigger: el,
      start: 'top bottom',
      end: 'bottom top',
      scrub: true,
      onUpdate: self => scene?.setProgress(i, Math.min(self.progress * 1.4, 1)),
    })
  })
  ScrollTrigger.refresh()
}

function open(p) {
  if (p.status !== 'running') return
  window.open(projectPublicUrl(p.port), '_blank')
}
function statusClass(s) { return s === 'running' ? 'ok' : s === 'stopped' ? 'stopped' : s === 'error' ? 'error' : '' }
function statusLabel(s) {
  return { running: 'en órbita', stopped: 'detenido', error: 'falla', uploaded: 'en plataforma', empty: 'sin código' }[s] || s
}

onMounted(async () => {
  await load()
  timer = setInterval(load, 15000) // si cambia la cantidad de alumnos se reconstruye la escena
})

onUnmounted(() => {
  clearInterval(timer)
  ScrollTrigger.getAll().forEach(t => t.kill())
  scene?.dispose()
})
</script>
