import * as THREE from 'three'

function makeGlowTexture(rgba) {
  const c = document.createElement('canvas')
  c.width = c.height = 64
  const ctx = c.getContext('2d')
  const g = ctx.createRadialGradient(32, 32, 0, 32, 32, 32)
  g.addColorStop(0, rgba)
  g.addColorStop(1, 'rgba(0,0,0,0)')
  ctx.fillStyle = g
  ctx.fillRect(0, 0, 64, 64)
  return new THREE.CanvasTexture(c)
}

/* Sistema de partículas simple (fuego o humo). Fade por color: con blending
   aditivo el negro es invisible, con normal se acerca al fondo. */
class Particles {
  constructor(scene, { count, tex, size, baseColor, blending, decay, driftY }) {
    this.count = count
    this.decay = decay
    this.drift = driftY
    this.pos = new Float32Array(count * 3)
    this.vel = new Float32Array(count * 3)
    this.col = new Float32Array(count * 3)
    this.life = new Float32Array(count)
    this.baseColor = baseColor
    for (let i = 0; i < count; i++) this.pos[i * 3 + 1] = -999
    const geo = new THREE.BufferGeometry()
    geo.setAttribute('position', new THREE.BufferAttribute(this.pos, 3))
    geo.setAttribute('color', new THREE.BufferAttribute(this.col, 3))
    this.points = new THREE.Points(geo, new THREE.PointsMaterial({
      map: tex, transparent: true, depthWrite: false, blending,
      size, vertexColors: true, sizeAttenuation: true,
    }))
    this.points.frustumCulled = false
    scene.add(this.points)
    this.cursor = 0
  }

  emit(x, y, z, n, spread, speedDown) {
    for (let k = 0; k < n; k++) {
      const i = this.cursor = (this.cursor + 1) % this.count
      const a = Math.random() * Math.PI * 2
      const r = Math.random() * spread
      this.pos[i * 3] = x + Math.cos(a) * r
      this.pos[i * 3 + 1] = y
      this.pos[i * 3 + 2] = z + Math.sin(a) * r
      this.vel[i * 3] = (Math.random() - 0.5) * 0.06
      this.vel[i * 3 + 1] = -speedDown * (0.5 + Math.random() * 0.9)
      this.vel[i * 3 + 2] = (Math.random() - 0.5) * 0.06
      this.life[i] = 1
    }
  }

  update(dt) {
    for (let i = 0; i < this.count; i++) {
      if (this.life[i] <= 0) continue
      this.life[i] -= this.decay * dt
      if (this.life[i] <= 0) { this.pos[i * 3 + 1] = -999; this.col.fill(0, i * 3, i * 3 + 3); continue }
      this.pos[i * 3] += this.vel[i * 3] * dt * 10
      this.pos[i * 3 + 1] += (this.vel[i * 3 + 1] * 10 + this.drift) * dt
      this.pos[i * 3 + 2] += this.vel[i * 3 + 2] * dt * 10
      const c = this.baseColor, f = this.life[i]
      this.col[i * 3] = c[0] * f; this.col[i * 3 + 1] = c[1] * f; this.col[i * 3 + 2] = c[2] * f
    }
    this.points.geometry.attributes.position.needsUpdate = true
    this.points.geometry.attributes.color.needsUpdate = true
  }
}

function buildRocket() {
  const g = new THREE.Group()
  const white = new THREE.MeshStandardMaterial({ color: 0xe8ecf3, roughness: 0.35, metalness: 0.35 })
  const red = new THREE.MeshStandardMaterial({ color: 0xe23b3b, roughness: 0.45 })

  const body = new THREE.Mesh(new THREE.CylinderGeometry(0.35, 0.45, 2, 20), white)
  body.position.y = 1.6
  const nose = new THREE.Mesh(new THREE.ConeGeometry(0.35, 0.9, 20), red)
  nose.position.y = 3.05
  const win = new THREE.Mesh(new THREE.SphereGeometry(0.17, 14, 14),
    new THREE.MeshStandardMaterial({ color: 0x66ccff, emissive: 0x1155aa, emissiveIntensity: 0.8 }))
  win.position.set(0, 2.1, 0.4)
  g.add(body, nose, win)

  for (let i = 0; i < 3; i++) {
    const a = (i / 3) * Math.PI * 2
    const fin = new THREE.Mesh(new THREE.BoxGeometry(0.08, 0.75, 0.55), red)
    fin.position.set(Math.sin(a) * 0.44, 0.45, Math.cos(a) * 0.44)
    fin.rotation.y = a
    g.add(fin)
  }

  const flame = new THREE.Mesh(new THREE.ConeGeometry(0.32, 1.4, 16),
    new THREE.MeshBasicMaterial({ color: 0xffaa33, transparent: true, opacity: 0.9, blending: THREE.AdditiveBlending, depthWrite: false }))
  flame.rotation.x = Math.PI // punta hacia abajo
  flame.position.y = 0.1
  flame.scale.set(1, 0.01, 1)
  g.add(flame)

  const light = new THREE.PointLight(0xff7733, 0, 14)
  light.position.y = 0.2
  g.add(light)

  return { group: g, flame, light }
}

export class SpaceScene {
  constructor(canvas, rocketCount) {
    this.canvas = canvas
    this.renderer = new THREE.WebGLRenderer({ canvas, antialias: true })
    this.renderer.setPixelRatio(Math.min(devicePixelRatio, 2))
    this.renderer.setSize(innerWidth, innerHeight)

    this.scene = new THREE.Scene()
    this.scene.background = new THREE.Color(0x05070f)
    this.scene.fog = new THREE.FogExp2(0x05070f, 0.011)

    this.camera = new THREE.PerspectiveCamera(60, innerWidth / innerHeight, 0.1, 500)
    this.baseCamY = 5
    this.camera.position.set(0, this.baseCamY, 24)
    this.lookCur = new THREE.Vector3(0, 8, -14)

    this.scene.add(new THREE.AmbientLight(0x445577, 0.9))
    const dl = new THREE.DirectionalLight(0xffffff, 1.4)
    dl.position.set(6, 14, 10)
    this.scene.add(dl)

    // Campo de estrellas
    const starTex = makeGlowTexture('rgba(255,255,255,1)')
    const starCount = 2200
    const sp = new Float32Array(starCount * 3)
    for (let i = 0; i < starCount; i++) {
      const r = 70 + Math.random() * 160
      const t = Math.random() * Math.PI * 2
      const ph = Math.acos(2 * Math.random() - 1)
      sp[i * 3] = r * Math.sin(ph) * Math.cos(t)
      sp[i * 3 + 1] = Math.abs(r * Math.cos(ph)) * 0.9 - 10 // más densas arriba del horizonte
      sp[i * 3 + 2] = r * Math.sin(ph) * Math.sin(t) - 40
    }
    const sg = new THREE.BufferGeometry()
    sg.setAttribute('position', new THREE.BufferAttribute(sp, 3))
    this.stars = new THREE.Points(sg, new THREE.PointsMaterial({
      map: starTex, size: 1.15, transparent: true, depthWrite: false,
      blending: THREE.AdditiveBlending, color: 0xcdd9ff, opacity: 0.9,
    }))
    this.scene.add(this.stars)

    // Geometrías simples en el centro ("el monumento")
    this.center = new THREE.Group()
    const ico = new THREE.Mesh(new THREE.IcosahedronGeometry(3.2, 1),
      new THREE.MeshStandardMaterial({ color: 0x4f8cff, wireframe: true, emissive: 0x16305e }))
    const knot = new THREE.Mesh(new THREE.TorusKnotGeometry(1.5, 0.45, 90, 12),
      new THREE.MeshStandardMaterial({ color: 0xff5ec4, roughness: 0.3, metalness: 0.5, emissive: 0x3a1030 }))
    this.center.add(ico, knot)
    this.center.position.set(0, 12, -18)
    this.scene.add(this.center)

    // Piso / plataforma
    this.scene.add(new THREE.GridHelper(90, 45, 0x1f3050, 0x111c33))

    // Cohetes: uno por alumno
    const fireTex = makeGlowTexture('rgba(255,255,255,1)')
    this.fire = new Particles(this.scene, {
      count: 800, tex: fireTex, size: 0.55, baseColor: [1, 0.55, 0.12],
      blending: THREE.AdditiveBlending, decay: 2.6, driftY: 0,
    })
    this.smoke = new Particles(this.scene, {
      count: 500, tex: fireTex, size: 1.5, baseColor: [0.45, 0.45, 0.5],
      blending: THREE.NormalBlending, decay: 0.5, driftY: 0.9,
    })

    this.rockets = []
    const spread = 8
    const mid = (rocketCount - 1) / 2
    for (let i = 0; i < rocketCount; i++) {
      const r = buildRocket()
      const x = (i - mid) * spread - 3 // corrido a la izquierda: las tarjetas van a la derecha
      const z = -4
      r.group.position.set(x, 0, z)
      const pad = new THREE.Mesh(new THREE.CircleGeometry(1.1, 28),
        new THREE.MeshStandardMaterial({ color: 0x1a2233, emissive: 0x0a1430 }))
      pad.rotation.x = -Math.PI / 2
      pad.position.set(x, 0.01, z)
      this.scene.add(pad, r.group)
      this.rockets.push({ ...r, x, z, target: 0, lastY: 0, extra: 0, departed: false })
    }

    this.maxHeight = 42
    this.clock = new THREE.Clock()
    this._raf = null
    this._onResize = () => {
      this.camera.aspect = innerWidth / innerHeight
      this.camera.updateProjectionMatrix()
      this.renderer.setSize(innerWidth, innerHeight)
    }
    addEventListener('resize', this._onResize)
    this._loop = this._loop.bind(this)
    this._raf = requestAnimationFrame(this._loop)
  }

  setProgress(i, v) {
    if (this.rockets[i]) this.rockets[i].target = v
  }

  _loop() {
    this._raf = requestAnimationFrame(this._loop)
    const dt = Math.min(this.clock.getDelta(), 0.05)
    const t = this.clock.elapsedTime

    this.stars.rotation.y += dt * 0.005
    this.center.rotation.y += dt * 0.35
    this.center.children[1].rotation.x += dt * 0.7

    // Un cohete completado "despega del todo" cuando el siguiente empieza a
    // subir en serio: gana un empuje extra (reversible, atado al scroll) y
    // sale de pantalla. A partir de ahí la cámara lo ignora.
    let later = 0
    for (let i = this.rockets.length - 1; i >= 0; i--) {
      const r = this.rockets[i]
      r.departed = r.target > 0.995 && later > 0.3
      r.extra = r.departed ? Math.min((later - 0.3) / 0.35, 1) * 55 : 0
      if (r.target > later) later = r.target
    }

    let best = null
    for (const r of this.rockets) {
      const y = r.target * this.maxHeight + r.extra
      const speed = Math.abs(y - r.lastY) / Math.max(dt, 0.001)
      r.lastY = y
      r.group.position.y = y

      const intensity = speed > 0.05 && y > 0.3 ? Math.min(0.25 + speed * 1.6, 1) : 0
      r.flame.scale.y = Math.max(0.01, intensity * (1.4 + Math.random() * 0.5))
      r.light.intensity = intensity * 8
      r.group.rotation.z = Math.sin(t * 3) * 0.02 * intensity

      if (intensity > 0.1) {
        const nx = r.x, ny = y + 0.05, nz = r.z
        this.fire.emit(nx, ny, nz, 4 + Math.round(intensity * 10), 0.32, 0.5 + intensity * 1.2)
        this.smoke.emit(nx, ny - 0.4, nz, 2, 0.3, 0.25)
      }
      if (r.target > 0.02 && !r.departed && (!best || y > best.y)) best = { r, y }
    }

    this.fire.update(dt)
    this.smoke.update(dt)

    // La cámara sigue al cohete que más alto va
    const camTargetY = this.baseCamY + (best ? best.y * 0.82 : 0)
    this.camera.position.y += (camTargetY - this.camera.position.y) * 0.06
    const want = new THREE.Vector3(0, 8 + (best ? best.y * 0.75 : 0), -14)
    if (best && best.r.target < 0.98) {
      want.set(best.r.x, best.y + 1.5, best.r.z)
    }
    this.lookCur.lerp(want, 0.05)
    this.camera.lookAt(this.lookCur)

    this.renderer.render(this.scene, this.camera)
  }

  dispose() {
    cancelAnimationFrame(this._raf)
    removeEventListener('resize', this._onResize)
    this.renderer.dispose()
  }
}
