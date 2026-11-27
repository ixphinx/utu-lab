/**
 * URL pública de un proyecto de alumno.
 * - Acceso local o por IP con puerto (localhost:8080, 192.168.x.x:8080): el
 *   proyecto sigue viviendo en su puerto propio → http://host:8201
 * - Acceso por túnel público (utulab.loca.lt, sin puerto): el túnel solo
 *   expone el 8080, así que cada proyecto tiene su propio subdominio
 *   <label>-<puerto>.<resto-del-dominio> (lo levanta scripts/tunnels.mjs) →
 *   https://utulab-8201.loca.lt
 */
export function projectPublicUrl(port) {
  const h = location.hostname
  const isIp = /^(\d{1,3}\.){3}\d{1,3}$/.test(h) || h === 'localhost'
  if (isIp || location.port) return `${location.protocol}//${h}:${port}`
  const [first, ...rest] = h.split('.')
  return `${location.protocol}//${first}-${port}.${rest.join('.')}`
}
