<template>
  <div class="guia">
    <h1>📦 Guía paso a paso: subir tu proyecto</h1>
    <p class="sub">
      Seguí estos pasos en orden y tu proyecto queda corriendo en la galería.
      Si algo falla, andá directo a <a href="#errores">Errores comunes</a> al final.
    </p>

    <div class="panel">
      <h2>🧠 Lo más importante (leé esto primero)</h2>
      <p>
        En esta plataforma <b>tu proyecto es UNA carpeta autocontenida</b>: el frontend y el backend
        viven juntos, dentro del mismo servidor, en el mismo puerto. No hay "un lugar para el FE y otro
        para el BE". Por eso:
      </p>
      <ul>
        <li>Tu frontend llama al backend con <b>rutas relativas</b>: <code>fetch('api/hola.php')</code> o <code>fetch('/api/datos')</code>. <b>Nunca</b> pongas <code>http://localhost:3000/...</code> en el fetch.</li>
        <li>No tenés que configurar CORS: todo sale del mismo origen.</li>
        <li>La plataforma <b>no compila tu frontend</b>. Si usás React/Vue/Vite, el <code>npm run build</code> lo hacés en tu PC y subís el resultado ya compilado.</li>
      </ul>
    </div>

    <div class="panel paso">
      <h2><span class="num">1</span> Creá tu cuenta</h2>
      <ol>
        <li>Entrá a <router-link to="/portal">Portal del alumno</router-link>.</li>
        <li>Si no tenés cuenta, tocá <b>«¿No tenés cuenta? Crear usuario»</b>.</li>
        <li>Completá: nombre completo, usuario (3-30 caracteres: letras, números, <code>.</code> <code>_</code> <code>-</code>) y contraseña (mínimo 4 caracteres).</li>
        <li>Quedás logueado automáticamente. Tu usuario te identifica en la galería pública.</li>
      </ol>
    </div>

    <div class="panel paso">
      <h2><span class="num">2</span> Creá el archivo <code>utu.json</code> (obligatorio)</h2>
      <p>Es el "manifiesto" que le dice a la plataforma cómo correr tu proyecto. Va en la <b>raíz</b> de tu carpeta:</p>
      <pre class="log">{
  "nombre": "Mi Proyecto Final",
  "runtime": "php",
  "db": "none"
}</pre>
      <ul>
        <li><code>runtime</code>: <code>"php"</code> o <code>"node"</code> (si no ponés nada y hay un <code>package.json</code>, se asume <code>node</code>).</li>
        <li><code>db</code>: <code>"none"</code>, <code>"postgres"</code> o <code>"mongo"</code>.</li>
        <li><code>nombre</code>: el título que se muestra en la galería.</li>
      </ul>
    </div>

    <div class="panel paso">
      <h2><span class="num">3A</span> Si tu backend es PHP</h2>
      <p>Estructura de la carpeta — la raíz se publica tal cual (es el document root):</p>
      <pre class="log">mi-proyecto/
├── utu.json          ← el manifiesto
├── index.html        ← tu frontend (página principal)
├── estilos.css
├── app.js
└── api/
    └── hola.php      ← tus endpoints .php, donde quieras</pre>
      <ul>
        <li>Todo archivo <code>.php</code> se ejecuta al pedirlo: <code>fetch('api/hola.php')</code> desde tu <code>index.html</code> ya funciona.</li>
        <li>Estáticos (html, css, js, imágenes) se sirven directo.</li>
      </ul>
      <p class="sub">Ejemplo completo listo para copiar: carpeta <code>ejemplos/demo-php</code> del repo.</p>
    </div>

    <div class="panel paso">
      <h2><span class="num">3B</span> Si tu backend es Node</h2>
      <p>Tu servidor Node tiene que hacer <b>dos cosas</b>: atender la API (<code>/api/...</code>) <b>y</b> servir el frontend. Estructura:</p>
      <pre class="log">mi-proyecto/
├── utu.json
├── package.json      ← con script "start"
├── server.js
└── dist/             ← tu frontend YA COMPILADO (si usás Vite/React/Vue)
    ├── index.html
    └── assets/...</pre>
      <ul>
        <li><b><code>package.json</code> necesita un script <code>"start"</code></b>, porque la plataforma arranca con <code>npm install && npm start</code>.</li>
        <li>Escuchá en <code>process.env.PORT</code> (la plataforma lo define; <b>no fijes un puerto a mano</b>).</li>
        <li>Las dependencias van en <code>"dependencies"</code>, <b>no</b> en <code>"devDependencies"</code> (se instala con <code>--omit=dev</code>).</li>
        <li>Si usás Vite/React/Vue: corré <code>npm run build</code> <b>en tu PC</b>, copiá la carpeta <code>dist/</code> al proyecto y servila así en tu server:</li>
      </ul>
      <pre class="log">// Express: API primero, estáticos después
app.use('/api', apiRouter)
app.use(express.static('dist'))
app.get('*', (req, res) => res.sendFile(__dirname + '/dist/index.html'))</pre>
      <p class="sub">Ejemplo mínimo sin dependencias: <code>ejemplos/demo-node</code> del repo.</p>
    </div>

    <div class="panel paso">
      <h2><span class="num">4</span> ¿Necesitás base de datos?</h2>
      <p>Poné <code>"db": "postgres"</code> o <code>"db": "mongo"</code> en el <code>utu.json</code>. Al hacer Deploy, la plataforma <b>crea la DB sola</b> (una exclusiva para vos) y le pasa las credenciales a tu backend por <b>variables de entorno</b>:</p>
      <table>
        <tr><th>DB</th><th>Variables disponibles en tu backend</th></tr>
        <tr><td>Postgres</td><td><code>DB_HOST</code>, <code>DB_PORT</code>, <code>DB_NAME</code>, <code>DB_USER</code>, <code>DB_PASS</code></td></tr>
        <tr><td>Mongo</td><td><code>MONGO_URI</code>, <code>MONGO_DB</code></td></tr>
      </table>
      <ul>
        <li>En Node las leés con <code>process.env.DB_HOST</code>; en PHP con <code>getenv('DB_HOST')</code>.</li>
        <li><b>Nunca escribas credenciales en el código</b>: la plataforma genera unas nuevas en cada deploy.</li>
      </ul>
    </div>

    <div class="panel paso">
      <h2><span class="num">5</span> Comprimí la carpeta</h2>
      <ol>
        <li>Formatos aceptados: <b>.zip</b> (recomendado) o <b>.rar</b>.</li>
        <li>En Windows: seleccioná <b>todo el contenido</b> de tu carpeta (o la carpeta entera) → clic derecho → <b>Enviar a → Carpeta comprimida</b>. Si el ZIP trae una sola carpeta raíz, la plataforma la desenvuelve sola; las dos formas funcionan.</li>
        <li>Máximo <b>2 GB</b> por subida y <b>10 GB</b> de espacio total por alumno.</li>
      </ol>
      <p><b>❌ NO incluyas:</b></p>
      <ul>
        <li><code>node_modules/</code> — ocupa muchísimo y la plataforma lo regenera con <code>npm install</code>.</li>
        <li><code>.git/</code>, videos pesados, archivos de backup, builds viejos.</li>
      </ul>
    </div>

    <div class="panel paso">
      <h2><span class="num">6</span> Subí el archivo</h2>
      <ol>
        <li>En el <router-link to="/portal">Portal</router-link>, sección <b>«1 · Subir tu proyecto»</b>.</li>
        <li>Elegí el <code>.zip</code>/<code>.rar</code> y tocá <b>Subir</b>.</li>
        <li>Cuando termina ves el mensaje <i>«Código recibido»</i> y cuánto espacio usaste.</li>
      </ol>
    </div>

    <div class="panel paso">
      <h2><span class="num">7</span> Hacé el Deploy 🚀</h2>
      <ol>
        <li>Tocá <b>🚀 Deploy</b> en la sección <b>«2 · Tu proyecto»</b>.</li>
        <li>Esperá unos segundos (con Node puede tardar más: instala dependencias).</li>
        <li>Si sale ✔: estado <span class="badge ok">running</span> y puerto asignado (82xx).</li>
        <li>Si falla: el panel muestra el <b>log de deploy</b> y los logs de tu app — leelos, ahí está la causa.</li>
      </ol>
    </div>

    <div class="panel paso">
      <h2><span class="num">8</span> Probá tu proyecto</h2>
      <ol>
        <li>Abrí la <b>URL</b> que aparece en tu portal (<code>http://...:82xx</code>) o tocá tu cohete en la <router-link to="/">galería</router-link>.</li>
        <li>Verificá que el frontend carga y que las llamadas a tu API responden.</li>
        <li>Podés <b>Detener</b> / <b>Iniciar</b> tu proyecto cuando quieras, y <b>Ver logs</b> en vivo si algo no anda.</li>
      </ol>
    </div>

    <div class="panel paso">
      <h2><span class="num">9</span> Para actualizar tu proyecto</h2>
      <ol>
        <li>Hacé los cambios en tu PC (y si hay frontend con bundler, <code>npm run build</code> de nuevo).</li>
        <li>Comprimí el proyecto <b>completo</b> otra vez (la subida <b>reemplaza todo</b> lo anterior — no se fusiona).</li>
        <li>Subí con <b>«Reemplazar código»</b> → <b>🚀 Deploy</b> de nuevo.</li>
      </ol>
    </div>

    <div class="panel" id="errores">
      <h2>🛠️ Errores comunes</h2>
      <table>
        <tr><th>Síntoma</th><th>Causa y solución</th></tr>
        <tr>
          <td><i>«runtime inválido»</i></td>
          <td>El <code>utu.json</code> tiene un valor incorrecto. Solo <code>"php"</code> o <code>"node"</code>.</td>
        </tr>
        <tr>
          <td>Deploy falla y el log muestra <i>«Missing script: start»</i></td>
          <td>Falta el script <code>"start"</code> en tu <code>package.json</code>.</td>
        </tr>
        <tr>
          <td>Deploy falla con <i>«Cannot find module»</i></td>
          <td>Pusiste la dependencia en <code>devDependencies</code> → pasala a <code>dependencies</code>, o la importás pero no la declaraste.</td>
        </tr>
        <tr>
          <td>La página abre pero la API no responde (404)</td>
          <td>Tu servidor solo sirve estáticos. Tiene que atender también las rutas <code>/api/...</code> (paso 3B).</td>
        </tr>
        <tr>
          <td>Error de CORS en la consola del navegador</td>
          <td>Tu frontend está llamando a <code>http://localhost:3000/...</code>. Usá ruta relativa: <code>fetch('/api/...')</code>.</td>
        </tr>
        <tr>
          <td>La página queda cargando / no abre</td>
          <td>Tu server no escucha en <code>process.env.PORT</code>. Sacá el puerto fijo del código.</td>
        </tr>
        <tr>
          <td><i>«Superaste tu cuota de 10 GB»</i> o subida rechazada (más de 2 GB)</td>
          <td>Sacá <code>node_modules</code>, <code>.git</code> y archivos pesados del ZIP.</td>
        </tr>
        <tr>
          <td><i>«ZIP inválido»</i></td>
          <td>El archivo está dañado o no es realmente .zip/.rar. Recomprimí con «Enviar a → Carpeta comprimida».</td>
        </tr>
        <tr>
          <td>Subí bien pero veo el proyecto viejo</td>
          <td>Después de re-subir tenés que hacer <b>Deploy</b> otra vez. Y refrescá la página con Ctrl+F5.</td>
        </tr>
      </table>
    </div>

    <div class="panel">
      <h2>✅ Checklist final antes de subir</h2>
      <ul class="check">
        <li><code>utu.json</code> en la raíz con <code>runtime</code> y <code>db</code> correctos</li>
        <li>PHP: <code>index.html</code> en la raíz</li>
        <li>Node: <code>package.json</code> con <code>"start"</code> + servidor que escucha en <code>process.env.PORT</code> y sirve el FE</li>
        <li>Frontend ya compilado (<code>dist/</code>) si usás bundler</li>
        <li>Sin <code>node_modules</code> ni <code>.git</code> en el ZIP</li>
        <li>Sin credenciales escritas a mano en el código (usar variables de entorno)</li>
        <li>Fetch del FE con rutas relativas, no <code>localhost:3000</code></li>
      </ul>
    </div>
  </div>
</template>

<style scoped>
.guia { max-width: 860px; margin: 0 auto; }
.guia a { color: var(--accent); }
.paso h2 { display: flex; align-items: center; gap: 12px; }
.num {
  display: inline-flex; align-items: center; justify-content: center;
  min-width: 34px; height: 34px; border-radius: 50%;
  background: var(--accent); color: #fff; font-size: 15px; font-weight: 700;
}
.guia ul, .guia ol { margin: 10px 0 0; padding-left: 22px; }
.guia li { margin-bottom: 7px; font-size: 14px; line-height: 1.5; }
.guia p { font-size: 14px; line-height: 1.6; }
.guia code { background: var(--panel2); padding: 1px 6px; border-radius: 5px; font-size: 13px; }
.guia table td:first-child { width: 42%; color: #d8e2f5; }
.check li { list-style: '✅  '; }
</style>
