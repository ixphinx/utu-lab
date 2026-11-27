/**
 * UTU Lab — túneles públicos (localtunnel)
 *
 * Levanta:
 *   - https://utulab.loca.lt        → plataforma (galería/portal/API, :8080)
 *   - https://utulab-<puerto>.loca.lt → cada proyecto de alumno en estado "running"
 *
 * Re-escanea los proyectos cada 60s: los projetos nuevos consiguen su túnel
 * solos y los que se detienen pierden el suyo.
 *
 * Uso:   node scripts/tunnels.mjs
 * Env:   TUNNEL_SUBDOMAIN=utulab   (prefijo de los subdominios)
 *        PLATFORM_URL=http://localhost:8080
 *
 * ⚠️ Los subdominios de loca.lt son "primero en llegar, primero servido": si
 * este proceso se cae, otro podría tomar el nombre. Los visitantes ven una vez
 * la página localtunnel que pide la IP pública del host.
 */
import { spawn } from 'node:child_process'

const BASE = process.env.PLATFORM_URL || 'http://localhost:8080'
const SUB = process.env.TUNNEL_SUBDOMAIN || 'utulab'
const RESCAN_MS = 60_000

const tunnels = new Map() // port -> child process

function startTunnel(port, subdomain) {
  const cmd = process.platform === 'win32' ? 'npx.cmd' : 'npx'
  const child = spawn(cmd, ['-y', 'localtunnel', '--port', String(port), '--subdomain', subdomain],
    process.platform === 'win32' ? { shell: true } : {})
  let announced = false
  child.stdout.on('data', d => {
    const m = String(d).match(/your url is: (\S+)/)
    if (m && !announced) {
      announced = true
      console.log(`[túnel] :${port} → ${m[1]}${m[1].includes(subdomain) ? '' : '  ⚠️ (subdominio ocupado, asignó otro)'}`)
    }
  })
  child.stderr.on('data', d => process.stderr.write(`[túnel :${port}] ${d}`))
  child.on('exit', code => {
    console.log(`[túnel] :${port} se cerró (code ${code})`)
    tunnels.delete(port)
  })
  tunnels.set(port, child)
  return child
}

function stopTunnel(port) {
  const child = tunnels.get(port)
  tunnels.delete(port)
  if (!child) return
  if (process.platform === 'win32') spawn('taskkill', ['/pid', String(child.pid), '/T', '/F'])
  else child.kill()
}

async function sync() {
  // Plataforma
  if (!tunnels.has(8080)) startTunnel(8080, SUB)
  // Proyectos running
  let ports = []
  try {
    const r = await fetch(`${BASE}/api/public/projects`)
    const d = await r.json()
    ports = d.projects.filter(p => p.status === 'running' && p.port).map(p => p.port)
  } catch (e) {
    console.error(`[sync] no pude leer ${BASE}: ${e.message}`)
    return
  }
  for (const port of ports) if (!tunnels.has(port)) startTunnel(port, `${SUB}-${port}`)
  for (const [port] of tunnels) {
    if (port !== 8080 && !ports.includes(port)) {
      console.log(`[túnel] :${port} ya no está running, lo bajo`)
      stopTunnel(port)
    }
  }
}

console.log(`UTU Lab túneles — plataforma: ${BASE}, prefijo: ${SUB}`)
await sync()
setInterval(sync, RESCAN_MS)
process.on('SIGINT', () => { for (const port of [...tunnels.keys()]) stopTunnel(port); process.exit(0) })
