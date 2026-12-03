<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

$pdo = getPDO();
$action = $_GET['action'] ?? '';
$input = json_decode(file_get_contents('php://input'), true) ?? [];

if ($action === 'status') {
    $asesores = (int)$pdo->query("SELECT COUNT(*) FROM usuarios WHERE rol = 'Asesor'")->fetchColumn();
    $alumnos  = (int)$pdo->query("SELECT COUNT(*) FROM usuarios WHERE rol = 'Alumno'")->fetchColumn();
    echo json_encode([
        'asesores' => $asesores,
        'alumnos'  => $alumnos,
        'habilitado_usuarios' => ($asesores + $alumnos) > 0
    ]);
    exit;
}

if ($action === 'login') {
    $correo = trim(strtolower($input['correo'] ?? ''));
    $pass   = $input['password'] ?? '';

    $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE correo = ?");
    $stmt->execute([$correo]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($pass, $user['password_hash'])) {
        http_response_code(401);
        echo json_encode(['error' => 'Correo institucional o contraseña incorrectos.']);
        exit;
    }

    if ($user['rol'] !== 'Administrador') {
        $totalCuentas = (int)$pdo->query("SELECT COUNT(*) FROM usuarios WHERE rol IN ('Alumno', 'Asesor')")->fetchColumn();
        if ($totalCuentas === 0) {
            http_response_code(403);
            echo json_encode(['error' => 'El sistema aún no está habilitado para alumnos o asesores. El Administrador debe dar de alta las cuentas primero.']);
            exit;
        }
    }

    unset($user['password_hash']);
    $_SESSION['user'] = $user;
    echo json_encode($user);
    exit;
}

if ($action === 'logout') {
    session_destroy();
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'me') {
    echo json_encode($_SESSION['user'] ?? null);
    exit;
}