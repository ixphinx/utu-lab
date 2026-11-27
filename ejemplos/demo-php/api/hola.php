<?php
// Endpoint de ejemplo. Para usar Postgres:
//   $pdo = new PDO('pgsql:host='.getenv('DB_HOST').';dbname='.getenv('DB_NAME'), getenv('DB_USER'), getenv('DB_PASS'));
header('Content-Type: application/json; charset=utf-8');
echo json_encode([
    'mensaje' => '¡Hola desde PHP!',
    'hora'    => date('H:i:s'),
    'php'     => PHP_VERSION,
]);
