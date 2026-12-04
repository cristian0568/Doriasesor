<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';

$user = require_user();
$pdo = get_pdo();
$action = $_GET['action'] ?? 'estado';

$stmt = $pdo->prepare(
    'SELECT id, rol, telegram_chat_id, telegram_username, telegram_codigo, telegram_expira
     FROM usuarios WHERE id = ? LIMIT 1'
);
$stmt->execute([(int)$user['id']]);
$row = $stmt->fetch();

if (!$row) {
    json_out(['ok' => false, 'error' => 'Usuario no encontrado'], 404);
}

if ($action === 'desvincular') {
    $upd = $pdo->prepare('UPDATE usuarios SET telegram_chat_id = NULL, telegram_username = NULL WHERE id = ?');
    $upd->execute([(int)$user['id']]);
    json_out(['ok' => true, 'vinculado' => false]);
}

if ($action === 'generar') {
    $rol = strtolower((string)$row['rol']);
    $prefix = $rol === 'asesor' ? 'UP-ASE-' : ($rol === 'admin' ? 'UP-ADM-' : 'UP-ALU-');
    $code = $prefix . strtoupper(bin2hex(random_bytes(3)));
    $expira = (new DateTime('+10 minutes'))->format('Y-m-d H:i:s');

    $upd = $pdo->prepare('UPDATE usuarios SET telegram_codigo = ?, telegram_expira = ? WHERE id = ?');
    $upd->execute([$code, $expira, (int)$user['id']]);

    json_out([
        'ok' => true,
        'vinculado' => !empty($row['telegram_chat_id']),
        'username' => $row['telegram_username'] ?? '',
        'codigo' => $code,
        'expira' => $expira
    ]);
}

$codigoVigente = null;
if (!empty($row['telegram_codigo']) && !empty($row['telegram_expira']) && $row['telegram_expira'] > date('Y-m-d H:i:s')) {
    $codigoVigente = (string)$row['telegram_codigo'];
}

json_out([
    'ok' => true,
    'vinculado' => !empty($row['telegram_chat_id']),
    'username' => $row['telegram_username'] ?? '',
    'codigo' => $codigoVigente
]);
