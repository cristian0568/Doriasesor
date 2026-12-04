<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';

$user = require_user();
if (strtolower((string)$user['rol']) !== 'admin') {
    json_out(['ok' => false, 'error' => 'Acceso restringido a administradores'], 403);
}

$pdo = get_pdo();
$action = $_GET['action'] ?? 'dashboard';

if ($action === 'dashboard') {
    $usuarios = $pdo->query(
        'SELECT id, rol, nombre, correo, matricula, activo, telegram_chat_id FROM usuarios ORDER BY id DESC'
    )->fetchAll();

    $materias = $pdo->query('SELECT id, clave, nombre FROM materias ORDER BY nombre ASC')->fetchAll();

    $asignaciones = $pdo->query(
        'SELECT am.id, u.nombre AS asesor, m.nombre AS materia
         FROM asesor_materias am
         INNER JOIN usuarios u ON u.id = am.asesor_id
         INNER JOIN materias m ON m.id = am.materia_id
         ORDER BY u.nombre ASC, m.nombre ASC'
    )->fetchAll();

    json_out([
        'ok' => true,
        'usuarios' => $usuarios,
        'materias' => $materias,
        'asignaciones' => $asignaciones
    ]);
}

if ($action === 'crear_usuario') {
    $raw = json_decode(file_get_contents('php://input'), true) ?: [];
    $rol = strtolower(trim((string)($raw['rol'] ?? 'alumno')));
    $nombre = trim((string)($raw['nombre'] ?? ''));
    $correo = strtolower(trim((string)($raw['correo'] ?? '')));
    $matricula = trim((string)($raw['matricula'] ?? ''));
    $password = (string)($raw['password'] ?? '123456');

    if (!in_array($rol, ['alumno', 'asesor', 'admin'], true) || $nombre === '' || $correo === '') {
        json_out(['ok' => false, 'error' => 'Completa rol, nombre y correo institucional.']);
    }

    $hash = password_hash($password !== '' ? $password : '123456', PASSWORD_BCRYPT);
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO usuarios (rol, nombre, correo, matricula, password_hash, activo) VALUES (?, ?, ?, ?, ?, 1)'
        );
        $stmt->execute([$rol, $nombre, $correo, $matricula !== '' ? $matricula : null, $hash]);
        json_out(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
    } catch (PDOException $e) {
        json_out(['ok' => false, 'error' => 'Ese correo ya está registrado.']);
    }
}

if ($action === 'toggle_usuario') {
    $raw = json_decode(file_get_contents('php://input'), true) ?: [];
    $id = (int)($raw['id'] ?? 0);
    if ($id <= 0 || $id === (int)$user['id']) {
        json_out(['ok' => false, 'error' => 'No puedes modificar tu propia cuenta aquí.']);
    }
    $pdo->prepare('UPDATE usuarios SET activo = IF(activo = 1, 0, 1) WHERE id = ?')->execute([$id]);
    json_out(['ok' => true]);
}

if ($action === 'crear_materia') {
    $raw = json_decode(file_get_contents('php://input'), true) ?: [];
    $clave = trim((string)($raw['clave'] ?? ''));
    $nombre = trim((string)($raw['nombre'] ?? ''));
    if ($nombre === '') {
        json_out(['ok' => false, 'error' => 'El nombre de la materia es obligatorio.']);
    }
    $stmt = $pdo->prepare('INSERT INTO materias (clave, nombre) VALUES (?, ?)');
    $stmt->execute([$clave, $nombre]);
    json_out(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
}

if ($action === 'asignar_materia') {
    $raw = json_decode(file_get_contents('php://input'), true) ?: [];
    $asesorId = (int)($raw['asesor_id'] ?? 0);
    $materiaId = (int)($raw['materia_id'] ?? 0);
    if ($asesorId <= 0 || $materiaId <= 0) {
        json_out(['ok' => false, 'error' => 'Selecciona asesor y materia.']);
    }
    $stmt = $pdo->prepare('INSERT IGNORE INTO asesor_materias (asesor_id, materia_id) VALUES (?, ?)');
    $stmt->execute([$asesorId, $materiaId]);
    json_out(['ok' => true]);
}

if ($action === 'quitar_asignacion') {
    $raw = json_decode(file_get_contents('php://input'), true) ?: [];
    $id = (int)($raw['id'] ?? 0);
    $pdo->prepare('DELETE FROM asesor_materias WHERE id = ?')->execute([$id]);
    json_out(['ok' => true]);
}

json_out(['ok' => false, 'error' => 'Acción no válida'], 400);
