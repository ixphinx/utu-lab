<template>
  <div>
    <!-- Login / Registro -->
    <div v-if="!token" class="panel" style="max-width:420px;margin:40px auto">
      <h2>{{ modo === 'login' ? 'Portal del alumno' : 'Crear tu cuenta' }}</h2>
      <p class="sub">{{ modo === 'login'
        ? 'Ingresá con tu usuario (o creá una cuenta abajo).'
        : 'Registrate y empezá a subir tu proyecto. Tu usuario te identifica en la galería pública.' }}</p>

      <template v-if="modo === 'register'">
        <label>Nombre completo</label>
        <input v-model="regForm.name" placeholder="María Pérez" />
      </template>
      <label>Usuario</label>
      <input v-model="formUser" @keyup.enter="modo === 'login' ? doLogin() : doRegister()" placeholder="tu.usuario" />
      <label>Contraseña</label>
      <input v-model="formPass" type="password" @keyup.enter="modo === 'login' ? doLogin() : doRegister()" />

      <button class="btn" @click="modo === 'login' ? doLogin() : doRegister()" :disabled="loading">
        {{ modo === 'login' ? 'Ingresar' : 'Registrarme' }}
      </button>
      <button class="btn sec" @click="modo = modo === 'login' ? 'register' : 'login'; msg = ''">
        {{ modo === 'login' ? '¿No tenés cuenta? Crear usuario' : 'Ya tengo cuenta' }}
      </button>
      <p v-if="msg" class="msg err">{{ msg }}</p>
    </div>

    <template v-else>
      <h1>Hola, {{ me?.name || 'alumno' }}</h1>
      <p class="sub">Acá subís tu código y lo ponemos a correr en el servidor del curso.</p>

      <!-- Sin proyecto todavía / re-subir -->
      <div class="panel">
        <h2>1 · Subir tu proyecto (ZIP o RAR)</h2>
        <p class="sub" style="margin-bottom:8px">
          Comprimí tu <b>proyecto completo (frontend + backend)</b> en un <b>.zip</b> o <b>.rar</b>.
          Dentro debe haber un <code>utu.json</code> con
          <code>{"runtime": "php|node", "db": "none|postgres|mongo", "nombre": "..."}</code>.
          Tenés <b>10 GB</b> de espacio en total.
          👉 Seguí el <router-link to="/guia">instructivo paso a paso</router-link> para preparar tu carpeta sin errores.
        </p>
        <input type="file" accept=".zip,.rar" ref="fileInput" />
        <button class="btn" @click="upload" :disabled="loading">{{ project ? 'Reemplazar código' : 'Subir' }}</button>
        <p v-if="sizeInfo" class="msg ok">{{ sizeInfo }}</p>
      </div>

      <!-- Estado del proyecto -->
      <div v-if="project" class="panel">
        <h2>2 · Tu proyecto: {{ project.name || project.slug }}</h2>
        <p>
          Estado: <span class="badge" :class="statusClass(project.status)">{{ project.status }}</span>
          <template v-if="project.port"> · Puerto asignado: <b>{{ project.port }}</b></template>
        </p>
        <p v-if="project.status === 'running'" class="proj-url" style="margin-top:10px">
          URL: <a :href="projectUrl" target="_blank">{{ projectUrl }}</a>
        </p>
        <div class="btn-row">
          <button class="btn" @click="act('deploy')" :disabled="loading">🚀 Deploy</button>
          <button class="btn sec" @click="act('stop')" :disabled="loading || project.status !== 'running'">Detener</button>
          <button class="btn sec" @click="act('start')" :disabled="loading || project.status !== 'stopped'">Iniciar</button>
          <button class="btn sec" @click="loadLogs" :disabled="loading">Ver logs</button>
        </div>
        <p v-if="msg" class="msg" :class="{ err: isErr, ok: !isErr }">{{ msg }}</p>
        <pre v-if="deployLog || containerLog" class="log">--- LOG DE DEPLOY ---
{{ deployLog }}
--- LOG DEL CONTENEDOR ---
{{ containerLog }}</pre>
      </div>
    </template>
  </div>
</template>

<script setup>
import { ref, computed, onMounted } from 'vue'
import { api, getToken, setToken, setRole } from '../api.js'
import { projectPublicUrl } from '../publicUrl.js'
import { useRouter } from 'vue-router'
import { inject } from 'vue'

const role = inject('role')
const router = useRouter()
const token = ref(getToken())
const me = ref(null)
const project = ref(null)
const modo = ref('login')
const loginForm = ref({ username: '', password: '' })
const regForm = ref({ name: '', username: '', password: '' })
const msg = ref('')
const isErr = ref(false)
const loading = ref(false)
const fileInput = ref(null)
const deployLog = ref('')
const containerLog = ref('')
const sizeInfo = ref('')

const formUser = computed({
  get: () => modo.value === 'login' ? loginForm.value.username : regForm.value.username,
  set: v => { (modo.value === 'login' ? loginForm.value : regForm.value).username = v },
})
const formPass = computed({
  get: () => modo.value === 'login' ? loginForm.value.password : regForm.value.password,
  set: v => { (modo.value === 'login' ? loginForm.value : regForm.value).password = v },
})

const projectUrl = computed(() =>
  project.value?.port ? projectPublicUrl(project.value.port) : '')

function statusClass(s) { return s === 'running' ? 'ok' : s === 'stopped' ? 'stopped' : s === 'error' ? 'error' : '' }

function say(t, err = false) { msg.value = t; isErr.value = err }

async function doLogin() {
  loading.value = true; msg.value = ''
  try {
    const data = await api('/login', { method: 'POST', body: loginForm.value })
    setToken(data.token); setRole(data.role); role.value = data.role
    token.value = data.token
    if (data.role === 'admin') { router.push('/admin'); return }
    me.value = { name: data.name }
    await loadProject()
  } catch (e) { say(e.message, true) }
  finally { loading.value = false }
}

async function doRegister() {
  loading.value = true; msg.value = ''
  try {
    const data = await api('/register', { method: 'POST', body: regForm.value })
    setToken(data.token); setRole(data.role); role.value = data.role
    token.value = data.token
    me.value = { name: data.name }
    await loadProject()
  } catch (e) { say(e.message, true) }
  finally { loading.value = false }
}

async function loadProject() {
  try {
    const data = await api('/project')
    project.value = data.project
  } catch (e) { say(e.message, true) }
}

async function upload() {
  const f = fileInput.value?.files?.[0]
  if (!f) { say('Elegí un archivo .zip o .rar primero', true); return }
  loading.value = true; msg.value = ''; sizeInfo.value = ''
  try {
    const form = new FormData()
    form.append('zip', f)
    const data = await api('/project/upload', { method: 'POST', form })
    const usedMB = (data.size_bytes / 1024 / 1024).toFixed(1)
    const quotaGB = (data.quota_bytes / 1024 / 1024 / 1024).toFixed(0)
    sizeInfo.value = `Espacio usado: ${usedMB} MB de ${quotaGB} GB`
    say('Código subido ✔ Ahora hacé clic en Deploy.')
    await loadProject()
  } catch (e) { say(e.message, true) }
  finally { loading.value = false }
}

async function act(action) {
  loading.value = true; msg.value = ''
  try {
    const data = await api(`/project/${action}`, { method: 'POST' })
    if (action === 'deploy') {
      deployLog.value = data.log || ''
      say(data.ok ? `Deploy OK ✔ Puerto ${data.port}` : 'El deploy falló — mirá el log', !data.ok)
    } else {
      say(action === 'stop' ? 'Proyecto detenido' : 'Proyecto iniciado')
    }
    await loadProject()
  } catch (e) { say(e.message, true) }
  finally { loading.value = false }
}

async function loadLogs() {
  try {
    const data = await api('/project/logs')
    deployLog.value = data.deploy_log
    containerLog.value = data.container_log
  } catch (e) { say(e.message, true) }
}

onMounted(async () => {
  if (!token.value) return
  try {
    const data = await api('/me')
    if (data.role === 'admin') { router.push('/admin'); return }
    me.value = data.user
    await loadProject()
  } catch { setToken(null); setRole(null); token.value = null }
})
</script>
