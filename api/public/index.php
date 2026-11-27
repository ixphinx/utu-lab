<?php
/**
 * UTU Lab — API de la plataforma
 * Punto único de entrada: Apache reenvía /api/* acá con ?route=/...
 */
header('Content-Type: application/json; charset=utf-8');
set_time_limit(900);

$ROUTE  = '/' . trim($_GET['route'] ?? '', '/');
$ROUTE  = preg_replace('#/+#', '/', $ROUTE);
$METHOD = $_SERVER['REQUEST_METHOD'];

/* ---------------- utilidades ---------------- */

function out($data, int $code = 200): void {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function bodyIn(): array {
    $d = json_decode(file_get_contents('php://input'), true);
    return is_array($d) ? $d : [];
}

function db(): PDO {
    static $pdo = null;
    if ($pdo) return $pdo;
    $host = getenv('PGHOST') ?: 'postgres';
    $dbn  = getenv('PGDATABASE') ?: 'utulab';
    $usr  = getenv('PGUSER') ?: 'postgres';
    $pwd  = getenv('PGPASSWORD') ?: 'utupass';
    $last = null;
    for ($i = 0; $i < 25; $i++) { // postgres tarda unos segundos en el primer arranque
        try {
            $pdo = new PDO("pgsql:host=$host;port=5432;dbname=$dbn", $usr, $pwd, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            return $pdo;
        } catch (Throwable $e) { $last = $e; sleep(2); }
    }
    out(['error' => 'DB de la plataforma no disponible: ' . ($last ? $last->getMessage() : '')], 500);
    exit;
}

function initDb(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    $p = db();
    $p->exec("CREATE TABLE IF NOT EXISTS students (
        id SERIAL PRIMARY KEY,
        name TEXT NOT NULL,
        username TEXT UNIQUE NOT NULL,
        password_hash TEXT NOT NULL,
        created_at TIMESTAMPTZ DEFAULT now())");
    $p->exec("CREATE TABLE IF NOT EXISTS admins (
        id SERIAL PRIMARY KEY,
        username TEXT UNIQUE NOT NULL,
        password_hash TEXT NOT NULL)");
    $p->exec("CREATE TABLE IF NOT EXISTS sessions (
        token TEXT PRIMARY KEY,
        role TEXT NOT NULL,          -- 'student' | 'admin'
        ref_id INT NOT NULL,
        created_at TIMESTAMPTZ DEFAULT now())");
    $p->exec("CREATE TABLE IF NOT EXISTS projects (
        id SERIAL PRIMARY KEY,
        student_id INT UNIQUE NOT NULL REFERENCES students(id) ON DELETE CASCADE,
        slug TEXT UNIQUE NOT NULL,
        name TEXT NOT NULL DEFAULT '',
        runtime TEXT NOT NULL DEFAULT 'php',   -- 'php' | 'node'
        db_type TEXT NOT NULL DEFAULT 'none',  -- 'none' | 'postgres' | 'mongo'
        port INT,
        status TEXT NOT NULL DEFAULT 'empty',  -- empty | uploaded | running | stopped | error
        deploy_log TEXT NOT NULL DEFAULT '',
        created_at TIMESTAMPTZ DEFAULT now(),
        updated_at TIMESTAMPTZ DEFAULT now())");
    if ((int)$p->query("SELECT count(*) FROM admins")->fetchColumn() === 0) {
        $st = $p->prepare("INSERT INTO admins(username, password_hash) VALUES ('admin', ?)");
        $st->execute([password_hash(getenv('ADMIN_PASSWORD') ?: 'admin123', PASSWORD_DEFAULT)]);
    }
}
initDb();

/* ---------------- auth ---------------- */

function auth(): ?array {
    $h = $_SERVER['HTTP_AUTHORIZATION']
      ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
      ?? (function_exists('apache_request_headers') ? (apache_request_headers()['Authorization'] ?? '') : '');
    if (!preg_match('/Bearer\s+(\S+)/', $h, $m)) return null;
    $st = db()->prepare("SELECT * FROM sessions WHERE token = ? AND created_at > now() - interval '30 days'");
    $st->execute([$m[1]]);
    return $st->fetch() ?: null;
}
function needAuth(): array { $a = auth(); if (!$a) out(['error' => 'No autenticado'], 401); return $a; }
function needStudent(): array { $a = needAuth(); if ($a['role'] !== 'student') out(['error' => 'Solo alumnos'], 403); return $a; }
function needAdmin(): array { $a = needAuth(); if ($a['role'] !== 'admin') out(['error' => 'Solo admin'], 403); return $a; }

/* ---------------- docker / storage ---------------- */

function docker(string $args): string {
    return trim((string)shell_exec("docker $args 2>&1"));
}

function storageDir(): string { return '/var/www/storage'; }
function hostStorage(): string { return rtrim(getenv('STORAGE_HOST_PATH') ?: '', '/'); }

function slugify(string $s): string {
    $s = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
    $s = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '-', $s));
    return trim($s, '-') ?: 'proy';
}

function rrmdir(string $dir): void {
    if (!is_dir($dir)) return;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($dir);
}

function projectOf(int $studentId): ?array {
    $st = db()->prepare("SELECT * FROM projects WHERE student_id = ?");
    $st->execute([$studentId]);
    return $st->fetch() ?: null;
}

function dirSize(string $dir): int {
    $total = 0;
    if (!is_dir($dir)) return 0;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)) as $f) {
        if ($f->isFile()) $total += $f->getSize();
    }
    return $total;
}

const USER_QUOTA = 10 * 1024 * 1024 * 1024; // 10 GB por alumno
const MAX_UPLOAD = 2048 * 1024 * 1024;      // 2 GB por subida (HTTP)

function allocPort(): int {
    return (int)db()->query("SELECT COALESCE(MAX(port), 8200) + 1 FROM projects")->fetchColumn();
}

function containerState(string $cname): string {
    $s = docker("inspect -f {{.State.Status}} $cname");
    return str_contains($s, 'No such object') ? 'missing' : $s;
}

/* ---------------- deploy ---------------- */

function provisionPostgres(int $pid): array {
    $u = "stu$pid"; $dbn = "stu_$pid"; $pw = bin2hex(random_bytes(8));
    docker("exec utu-postgres psql -U postgres -c \"DROP DATABASE IF EXISTS $dbn\"");
    docker("exec utu-postgres psql -U postgres -c \"DROP ROLE IF EXISTS $u\"");
    docker("exec utu-postgres psql -U postgres -c \"CREATE ROLE $u LOGIN PASSWORD '$pw'\"");
    docker("exec utu-postgres psql -U postgres -c \"CREATE DATABASE $dbn OWNER $u\"");
    return ['DB_HOST' => 'utu-postgres', 'DB_PORT' => '5432', 'DB_NAME' => $dbn, 'DB_USER' => $u, 'DB_PASS' => $pw];
}

function provisionMongo(int $pid): array {
    $u = "stu$pid"; $dbn = "stu_$pid"; $pw = bin2hex(random_bytes(8));
    $ru = getenv('MONGO_ROOT_USER') ?: 'root';
    $rp = getenv('MONGO_ROOT_PASSWORD') ?: 'utupass';
    $js = "db.getSiblingDB('$dbn').dropUser('$u'); db.getSiblingDB('$dbn').createUser({user:'$u',pwd:'$pw',roles:[{role:'readWrite',db:'$dbn'}]})";
    docker("exec utu-mongo mongosh -u $ru -p $rp --authenticationDatabase admin --quiet --eval \"$js\"");
    return ['MONGO_URI' => "mongodb://$u:$pw@utu-mongo:27017/$dbn", 'MONGO_DB' => $dbn];
}

function deploy(array $a): void {
    if ($a['role'] === 'admin' && isset($_GET['id'])) {
        $st = db()->prepare("SELECT * FROM projects WHERE id = ?");
        $st->execute([(int)$_GET['id']]);
        $p = $st->fetch();
    } else {
        $a['role'] === 'student' ? null : out(['error' => 'id requerido'], 400);
        $p = projectOf($a['ref_id']);
    }
    if (!$p) out(['error' => 'No hay proyecto. Subí primero un ZIP.'], 400);

    $pid = (int)$p['id'];
    $src = storageDir() . "/projects/$pid/src";
    if (!is_dir($src)) out(['error' => 'No hay código subido'], 400);

    $log = [];
    $manifest = [];
    if (file_exists("$src/utu.json")) {
        $manifest = json_decode(file_get_contents("$src/utu.json"), true) ?: [];
    }
    $runtime = $manifest['runtime'] ?? (file_exists("$src/package.json") ? 'node' : 'php');
    if (!in_array($runtime, ['php', 'node'], true)) out(['error' => "runtime inválido: $runtime (usar php|node)"], 400);
    $dbType = $manifest['db'] ?? 'none';
    if (!in_array($dbType, ['none', 'postgres', 'mongo'], true)) out(['error' => "db inválida: $dbType (usar none|postgres|mongo)"], 400);
    $name  = trim($manifest['nombre'] ?? '') ?: ($p['name'] ?: 'Proyecto de ' . $p['slug']);
    $port  = $p['port'] ?: allocPort();
    $cname = "utu-proy-$pid";

    docker("rm -f $cname"); // si existía, afuera

    // Base de datos bajo demanda: se crea una DB por alumno con sus credenciales
    $env = [];
    if ($dbType === 'postgres') { $env = provisionPostgres($pid); $log[] = 'DB Postgres: ' . $env['DB_NAME']; }
    if ($dbType === 'mongo')    { $env = provisionMongo($pid);    $log[] = 'DB Mongo: '   . $env['MONGO_DB']; }

    $envArgs = '';
    foreach ($env as $k => $v) $envArgs .= " -e $k=\"$v\"";

    $hostSrc = hostStorage() . "/projects/$pid/src";
    if ($runtime === 'php') {
        // Convención: la raíz del ZIP es el document root (index.html + .php donde quieras)
        $cmd = "docker run -d --name $cname --network utu-net -p $port:80 $envArgs " .
               "-v \"$hostSrc:/var/www/html\" php:8.2-apache";
    } else {
        // Convención: package.json con script "start", escuchar en puerto PORT (3000)
        $envArgs .= ' -e PORT=3000';
        $cmd = "docker run -d --name $cname --network utu-net -p $port:3000 -w /app $envArgs " .
               "-v \"$hostSrc:/app\" node:20-alpine sh -c 'npm install --omit=dev --no-audit --no-fund && npm start'";
    }
    $log[] = "\$ " . preg_replace('/PASSWORD .[^\']+./', 'PASSWORD ***', $cmd);
    $out = docker(substr($cmd, 7));
    $log[] = $out;

    $state = containerState($cname);
    $status = $state === 'running' ? 'running' : 'error';
    if ($status === 'error') $log[] = "Logs del contenedor:\n" . docker("logs --tail 60 $cname");

    $st = db()->prepare("UPDATE projects SET name=?, runtime=?, db_type=?, port=?, status=?, deploy_log=?, updated_at=now() WHERE id=?");
    $st->execute([$name, $runtime, $dbType, $port, $status, implode("\n", $log), $pid]);

    out(['ok' => $status === 'running', 'status' => $status, 'port' => $port, 'log' => implode("\n", $log)]);
}

/* ---------------- rutas ---------------- */

switch (true) {

/* --- login alumno o admin --- */
case $METHOD === 'POST' && $ROUTE === '/login':
    $b = bodyIn();
    $u = trim($b['username'] ?? ''); $pw = $b['password'] ?? '';
    foreach (['admins' => 'admin', 'students' => 'student'] as $table => $role) {
        $st = db()->prepare("SELECT * FROM $table WHERE username = ?");
        $st->execute([$u]);
        if ($r = $st->fetch()) {
            if (!password_verify($pw, $r['password_hash'])) out(['error' => 'Contraseña incorrecta'], 401);
            $token = bin2hex(random_bytes(24));
            $st = db()->prepare("INSERT INTO sessions(token, role, ref_id) VALUES (?, ?, ?)");
            $st->execute([$token, $role, $r['id']]);
            out(['token' => $token, 'role' => $role, 'name' => $r['name'] ?? $r['username'], 'username' => $r['username']]);
        }
    }
    out(['error' => 'Usuario no encontrado'], 401);

/* --- registro público de alumnos --- */
case $METHOD === 'POST' && $ROUTE === '/register':
    $b = bodyIn();
    $name = trim($b['name'] ?? '');
    $u = trim($b['username'] ?? '');
    $pw = $b['password'] ?? '';
    if (mb_strlen($name) < 3) out(['error' => 'Ingresá tu nombre completo'], 400);
    if (!preg_match('/^[a-zA-Z0-9._-]{3,30}$/', $u)) out(['error' => 'El usuario debe tener 3-30 caracteres (letras, números, . _ -)'], 400);
    if (strlen($pw) < 4) out(['error' => 'La contraseña debe tener al menos 4 caracteres'], 400);
    $st = db()->prepare("SELECT 1 FROM students WHERE username = ? UNION SELECT 1 FROM admins WHERE username = ?");
    $st->execute([$u, $u]);
    if ($st->fetch()) out(['error' => 'Ese usuario ya está en uso, elegí otro'], 409);
    $st = db()->prepare("INSERT INTO students(name, username, password_hash) VALUES (?,?,?) RETURNING id");
    $st->execute([$name, $u, password_hash($pw, PASSWORD_DEFAULT)]);
    $sid = (int)$st->fetchColumn();
    $token = bin2hex(random_bytes(24));
    $st = db()->prepare("INSERT INTO sessions(token, role, ref_id) VALUES (?, 'student', ?)");
    $st->execute([$token, $sid]);
    out(['token' => $token, 'role' => 'student', 'name' => $name, 'username' => $u]);

/* --- galería pública --- */
case $METHOD === 'GET' && $ROUTE === '/public/projects':
    $rows = db()->query("SELECT s.name AS student, s.username, p.name AS project, p.slug, p.runtime, p.db_type, p.status, p.port, p.updated_at
                         FROM projects p JOIN students s ON s.id = p.student_id
                         ORDER BY s.name")->fetchAll();
    out(['projects' => $rows]);

/* --- info de sesión --- */
case $METHOD === 'GET' && $ROUTE === '/me':
    $a = needAuth();
    if ($a['role'] === 'student') {
        $st = db()->prepare("SELECT id, name, username FROM students WHERE id = ?");
    } else {
        $st = db()->prepare("SELECT id, username, username AS name FROM admins WHERE id = ?");
    }
    $st->execute([$a['ref_id']]);
    out(['role' => $a['role'], 'user' => $st->fetch()]);

/* --- proyecto propio del alumno --- */
case $METHOD === 'GET' && $ROUTE === '/project':
    $a = needStudent();
    out(['project' => projectOf($a['ref_id'])]);

/* --- subir ZIP o RAR --- */
case $METHOD === 'POST' && $ROUTE === '/project/upload':
    $a = needStudent();
    if (empty($_FILES['zip']) || $_FILES['zip']['error'] !== UPLOAD_ERR_OK) {
        $code = $_FILES['zip']['error'] ?? -1;
        $why = $code === UPLOAD_ERR_INI_SIZE || $code === UPLOAD_ERR_FORM_SIZE ? ' (¿más de 2 GB?)' : '';
        out(['error' => 'Falta el archivo o falló la subida' . $why], 400);
    }
    $fname = $_FILES['zip']['name'];
    $ext = strtolower(pathinfo($fname, PATHINFO_EXTENSION));
    if (!in_array($ext, ['zip', 'rar'], true)) out(['error' => 'El archivo debe ser .zip o .rar'], 400);

    $st = db()->prepare("SELECT * FROM students WHERE id = ?");
    $st->execute([$a['ref_id']]);
    $student = $st->fetch();
    $p = projectOf($a['ref_id']);
    if (!$p) {
        $slug = slugify($student['username']);
        $st = db()->prepare("INSERT INTO projects(student_id, slug, status) VALUES (?, ?, 'uploaded') RETURNING *");
        $st->execute([$a['ref_id'], $slug]);
        $p = $st->fetch();
    }
    $pid = (int)$p['id'];
    $dest = storageDir() . "/projects/$pid";
    rrmdir($dest);
    mkdir("$dest/tmp", 0775, true);

    $root = null; $single = true;
    if ($ext === 'zip') {
        // ZIP: extracción manual (normaliza '\' de compresores Windows, filtra path traversal)
        $zip = new ZipArchive();
        if ($zip->open($_FILES['zip']['tmp_name']) !== true) out(['error' => 'ZIP inválido'], 400);
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entryName = str_replace('\\', '/', $zip->getNameIndex($i));
            if ($entryName === '' || str_contains($entryName, '../') || str_starts_with($entryName, '/')) continue;
            if (str_ends_with($entryName, '/')) { @mkdir("$dest/tmp/$entryName", 0775, true); continue; }
            @mkdir(dirname("$dest/tmp/$entryName"), 0775, true);
            $in = $zip->getStream($zip->getNameIndex($i));
            $fh = fopen("$dest/tmp/$entryName", 'wb');
            stream_copy_to_stream($in, $fh);
            fclose($in); fclose($fh);
            $first = explode('/', $entryName)[0];
            if ($root === null) $root = $first;
            elseif ($first !== $root) $single = false;
        }
        $zip->close();
    } else {
        // RAR: bsdtar (libarchive) soporta RAR y RAR5
        $tmpArchive = storageDir() . "/tmp-" . bin2hex(random_bytes(6)) . ".rar";
        if (!move_uploaded_file($_FILES['zip']['tmp_name'], $tmpArchive))
            out(['error' => 'No se pudo guardar el archivo temporal'], 500);
        $o = shell_exec('bsdtar -xf ' . escapeshellarg($tmpArchive) . ' -C ' . escapeshellarg("$dest/tmp") . ' 2>&1');
        @unlink($tmpArchive);
        if (!is_dir("$dest/tmp") || count(array_diff(scandir("$dest/tmp"), ['.','..'])) === 0)
            out(['error' => 'RAR inválido o no soportado: ' . trim((string)$o)], 400);
        // detectar raíz única desde el filesystem
        foreach (array_diff(scandir("$dest/tmp"), ['.','..']) as $f) {
            if ($root === null) $root = $f;
            else { $single = false; break; }
        }
    }

    // Si el archivo trae una única carpeta raíz, usamos su contenido (común al comprimir una carpeta)
    mkdir("$dest/src", 0775, true);
    if ($single && $root && is_dir("$dest/tmp/$root")) {
        rename("$dest/tmp/$root", "$dest/src-mv");
        rrmdir("$dest/tmp");
        rename("$dest/src-mv", "$dest/src");
    } else {
        foreach (array_diff(scandir("$dest/tmp"), ['.','..']) as $f) {
            rename("$dest/tmp/$f", "$dest/src/$f");
        }
        rrmdir("$dest/tmp");
    }

    // Cuota por alumno: 10 GB totales en disco
    $size = dirSize("$dest/src");
    if ($size > USER_QUOTA) {
        rrmdir("$dest/src");
        out(['error' => 'Superaste tu cuota de 10 GB. Achicá el proyecto (ej: no subas node_modules, videos pesados, builds).'], 413);
    }

    $manifest = file_exists("$dest/src/utu.json") ? (json_decode(file_get_contents("$dest/src/utu.json"), true) ?: []) : [];
    $name = trim($manifest['nombre'] ?? '') ?: $p['name'];
    $st = db()->prepare("UPDATE projects SET name=?, status='uploaded', updated_at=now() WHERE id=?");
    $st->execute([$name, $pid]);
    out(['ok' => true, 'project_id' => $pid, 'size_bytes' => $size, 'quota_bytes' => USER_QUOTA, 'message' => 'Código recibido. Ya podés hacer deploy.']);

/* --- deploy / start / stop --- */
case $METHOD === 'POST' && $ROUTE === '/project/deploy':
    deploy(needAuth());
    break;

case $METHOD === 'POST' && $ROUTE === '/project/start':
    $a = needAuth();
    $p = $a['role'] === 'student' ? projectOf($a['ref_id']) : null;
    if (isset($_GET['id']) && $a['role'] === 'admin') {
        $st = db()->prepare("SELECT * FROM projects WHERE id=?"); $st->execute([(int)$_GET['id']]); $p = $st->fetch();
    }
    if (!$p) out(['error' => 'Sin proyecto'], 404);
    docker("start utu-proy-{$p['id']}");
    $st = db()->prepare("UPDATE projects SET status='running', updated_at=now() WHERE id=?");
    $st->execute([$p['id']]);
    out(['ok' => true]);

case $METHOD === 'POST' && $ROUTE === '/project/stop':
    $a = needAuth();
    $p = $a['role'] === 'student' ? projectOf($a['ref_id']) : null;
    if (isset($_GET['id']) && $a['role'] === 'admin') {
        $st = db()->prepare("SELECT * FROM projects WHERE id=?"); $st->execute([(int)$_GET['id']]); $p = $st->fetch();
    }
    if (!$p) out(['error' => 'Sin proyecto'], 404);
    docker("stop utu-proy-{$p['id']}");
    $st = db()->prepare("UPDATE projects SET status='stopped', updated_at=now() WHERE id=?");
    $st->execute([$p['id']]);
    out(['ok' => true]);

/* --- logs --- */
case $METHOD === 'GET' && $ROUTE === '/project/logs':
    $a = needAuth();
    $p = $a['role'] === 'student' ? projectOf($a['ref_id']) : null;
    if (isset($_GET['id']) && $a['role'] === 'admin') {
        $st = db()->prepare("SELECT * FROM projects WHERE id=?"); $st->execute([(int)$_GET['id']]); $p = $st->fetch();
    }
    if (!$p) out(['error' => 'Sin proyecto'], 404);
    $live = docker("logs --tail 200 utu-proy-{$p['id']}");
    out(['deploy_log' => $p['deploy_log'], 'container_log' => $live, 'status' => $p['status'], 'port' => $p['port']]);

/* --- admin: alumnos --- */
case $METHOD === 'GET' && $ROUTE === '/admin/students':
    needAdmin();
    $rows = db()->query("SELECT s.id, s.name, s.username, s.created_at,
                                p.id AS project_id, p.name AS project, p.runtime, p.status, p.port, p.updated_at AS deployed_at
                         FROM students s LEFT JOIN projects p ON p.student_id = s.id
                         ORDER BY s.name")->fetchAll();
    out(['students' => $rows]);

case $METHOD === 'POST' && $ROUTE === '/admin/students':
    needAdmin();
    $b = bodyIn();
    $name = trim($b['name'] ?? ''); $u = trim($b['username'] ?? ''); $pw = $b['password'] ?? '';
    if (!$name || !$u || strlen($pw) < 4) out(['error' => 'Nombre, usuario y contraseña (mín. 4) son obligatorios'], 400);
    try {
        $st = db()->prepare("INSERT INTO students(name, username, password_hash) VALUES (?,?,?)");
        $st->execute([$name, $u, password_hash($pw, PASSWORD_DEFAULT)]);
    } catch (Throwable $e) {
        out(['error' => 'El usuario ya existe'], 409);
    }
    out(['ok' => true]);

case $METHOD === 'POST' && preg_match('#^/admin/students/(\d+)/reset$#', $ROUTE, $mm):
    needAdmin();
    $b = bodyIn();
    $pw = $b['password'] ?? '';
    if (strlen($pw) < 4) out(['error' => 'Contraseña muy corta'], 400);
    $st = db()->prepare("UPDATE students SET password_hash=? WHERE id=?");
    $st->execute([password_hash($pw, PASSWORD_DEFAULT), (int)$mm[1]]);
    out(['ok' => true]);

case $METHOD === 'DELETE' && preg_match('#^/admin/students/(\d+)$#', $ROUTE, $mm):
    needAdmin();
    $st = db()->prepare("SELECT id FROM projects WHERE student_id=?");
    $st->execute([(int)$mm[1]]);
    if ($p = $st->fetch()) docker("rm -f utu-proy-{$p['id']}");
    $st = db()->prepare("DELETE FROM students WHERE id=?");
    $st->execute([(int)$mm[1]]);
    out(['ok' => true]);

default:
    out(['error' => 'Ruta no encontrada', 'route' => $ROUTE, 'method' => $METHOD], 404);
}
