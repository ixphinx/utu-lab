// Servidor sin dependencias (no hace falta npm install).
// La plataforma define PORT (siempre 3000 dentro del contenedor).
// Si el proyecto pide db: "postgres" en utu.json, llegan estas variables:
//   DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS
// Si pide db: "mongo":  MONGO_URI, MONGO_DB
const http = require('http')

const PORT = process.env.PORT || 3000

http.createServer((req, res) => {
  if (req.url === '/api/hola') {
    res.writeHead(200, { 'Content-Type': 'application/json; charset=utf-8' })
    return res.end(JSON.stringify({
      mensaje: '¡Hola desde Node!',
      hora: new Date().toLocaleTimeString(),
      node: process.version,
      db: process.env.DB_HOST ? `postgres → ${process.env.DB_NAME}` : (process.env.MONGO_URI ? 'mongo' : 'sin DB'),
    }))
  }
  // Frontend mínimo: cualquier otra ruta sirve esta página
  res.writeHead(200, { 'Content-Type': 'text/html; charset=utf-8' })
  res.end(`<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><title>Demo Node</title></head>
<body style="font-family:sans-serif;max-width:560px;margin:60px auto">
  <h1>Demo Node</h1>
  <button onclick="fetch('/api/hola').then(r=>r.json()).then(d=>out.textContent=JSON.stringify(d,null,2))">Llamar al backend</button>
  <pre id="out" style="background:#f0f0f0;padding:14px;border-radius:8px;margin-top:14px">…</pre>
</body></html>`)
}).listen(PORT, () => console.log('Escuchando en puerto ' + PORT))
