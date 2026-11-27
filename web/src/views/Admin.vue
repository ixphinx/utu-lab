<template>
  <div>
    <h1>Administración</h1>
    <p class="sub">Gestión de alumnos y sus proyectos.</p>

    <div class="panel">
      <h2>Alta de alumno</h2>
      <div style="display:grid;grid-template-columns:2fr 1fr 1fr;gap:12px">
        <div><label>Nombre completo</label><input v-model="form.name" /></div>
        <div><label>Usuario</label><input v-model="form.username" /></div>
        <div><label>Contraseña</label><input v-model="form.password" /></div>
      </div>
      <button class="btn" @click="create" :disabled="loading">Crear alumno</button>
      <p v-if="msg" class="msg" :class="{ err: isErr, ok: !isErr }">{{ msg }}</p>
    </div>

    <div class="panel">
      <h2>Alumnos ({{ students.length }})</h2>
      <table>
        <thead>
          <tr><th>Alumno</th><th>Usuario</th><th>Proyecto</th><th>Estado</th><th>URL</th><th>Acciones</th></tr>
        </thead>
        <tbody>
          <tr v-for="s in students" :key="s.id">
            <td>{{ s.name }}</td>
            <td>{{ s.username }}</td>
            <td>{{ s.project || '—' }}</td>
            <td><span v-if="s.status" class="badge" :class="statusClass(s.status)">{{ s.status }}</span><span v-else>—</span></td>
            <td>
              <a v-if="s.status === 'running'" :href="url(s.port)" target="_blank">abrir</a>
              <span v-else>—</span>
            </td>
            <td>
              <div class="btn-row" style="margin:0">
                <button v-if="s.project_id" class="btn sec" style="margin:0;padding:6px 10px;font-size:12px" @click="projAct(s, 'deploy')">Deploy</button>
                <button v-if="s.project_id && s.status === 'running'" class="btn sec" style="margin:0;padding:6px 10px;font-size:12px" @click="projAct(s, 'stop')">Stop</button>
                <button v-if="s.project_id && s.status === 'stopped'" class="btn sec" style="margin:0;padding:6px 10px;font-size:12px" @click="projAct(s, 'start')">Start</button>
                <button class="btn danger" style="margin:0;padding:6px 10px;font-size:12px" @click="remove(s)">Borrar</button>
              </div>
            </td>
          </tr>
        </tbody>
      </table>
      <p v-if="msg2" class="msg" :class="{ err: isErr, ok: !isErr }">{{ msg2 }}</p>
    </div>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue'
import { api, getToken, getRole } from '../api.js'
import { useRouter } from 'vue-router'

const router = useRouter()
const students = ref([])
const form = ref({ name: '', username: '', password: '' })
const msg = ref(''); const msg2 = ref('')
const isErr = ref(false)
const loading = ref(false)

function url(port) { return `${location.protocol}//${location.hostname}:${port}` }
function statusClass(s) { return s === 'running' ? 'ok' : s === 'stopped' ? 'stopped' : s === 'error' ? 'error' : '' }

async function load() {
  try {
    students.value = (await api('/admin/students')).students
  } catch (e) { msg2.value = e.message; isErr.value = true }
}

async function create() {
  loading.value = true; msg.value = ''
  try {
    await api('/admin/students', { method: 'POST', body: form.value })
    msg.value = 'Alumno creado ✔'; isErr.value = false
    form.value = { name: '', username: '', password: '' }
    await load()
  } catch (e) { msg.value = e.message; isErr.value = true }
  finally { loading.value = false }
}

async function projAct(s, action) {
  msg2.value = ''
  try {
    await api(`/project/${action}?id=${s.project_id}`, { method: 'POST' })
    msg2.value = `${action} OK para ${s.name}`; isErr.value = false
    await load()
  } catch (e) { msg2.value = e.message; isErr.value = true }
}

async function remove(s) {
  if (!confirm(`¿Borrar a ${s.name} y su proyecto?`)) return
  try {
    await api(`/admin/students/${s.id}`, { method: 'DELETE' })
    await load()
  } catch (e) { msg2.value = e.message; isErr.value = true }
}

onMounted(() => {
  if (!getToken() || getRole() !== 'admin') { router.push('/portal'); return }
  load()
})
</script>
