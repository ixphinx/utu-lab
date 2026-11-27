<template>
  <div>
    <header class="top">
      <div class="brand">UTU <span>Lab</span></div>
      <nav>
        <router-link to="/">Galería</router-link>
        <router-link to="/guia">📦 Guía de subida</router-link>
        <router-link v-if="!role" to="/portal">Portal del alumno</router-link>
        <router-link v-if="role === 'student'" to="/portal">Mi proyecto</router-link>
        <router-link v-if="role === 'admin'" to="/admin">Administración</router-link>
        <button v-if="role" @click="logout">Salir</button>
      </nav>
    </header>
    <main>
      <router-view />
    </main>
  </div>
</template>

<script setup>
import { ref, provide } from 'vue'
import { useRouter } from 'vue-router'
import { getRole, setToken, setRole } from './api.js'

const role = ref(getRole())
provide('role', role)
const router = useRouter()

function logout() {
  setToken(null); setRole(null)
  role.value = null
  router.push('/')
}
</script>
