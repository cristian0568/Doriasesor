<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['rol'] !== 'Administrador') {
    http_response_code(403);
    echo json_encode(['error' => 'Acceso exclusivo para Administrador.']);
    exit;
}

$pdo = getPDO();
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $inicio = $_GET['inicio'] ?? '2025-01-01';
    $fin    = $_GET['fin'] ?? '2027-12-31';

    $stmt = $pdo->prepare("
        SELECT m.nombre AS materia, u.nombre AS asesor,
               COUNT(c.id) AS total_citas,
               SUM(CASE WHEN c.estado = 'Atendida' THEN 1 ELSE 0 END) AS atendidas
        FROM horarios h
        JOIN materias m ON h.materia_id = m.id
        JOIN usuarios u ON h.asesor_id = u.id
        LEFT JOIN citas c ON c.horario_id = h.id
        WHERE h.fecha BETWEEN ? AND ?
        GROUP BY m.id, u.id
        ORDER BY total_citas DESC
    ");
    $stmt->execute([$inicio, $fin]);

    $materias = $pdo->query("SELECT * FROM materias ORDER BY nombre")->fetchAll();

    $usuarios = $pdo->query("
        SELECT u.id, u.nombre, u.correo, u.rol, u.carrera,
               GROUP_CONCAT(CONCAT(m.clave, ' - ', m.nombre) SEPARATOR ', ') AS materias_asignadas
        FROM usuarios u
        LEFT JOIN asesor_materia am ON u.id = am.asesor_id
        LEFT JOIN materias m ON am.materia_id = m.id
        WHERE u.rol IN ('Alumno', 'Asesor')
        GROUP BY u.id
        ORDER BY u.rol DESC, u.nombre ASC
    ")->fetchAll();

    echo json_encode([
        'reporte'  => $stmt->fetchAll(),
        'materias' => $materias,
        'usuarios' => $usuarios
    ]);
    exit;
}

if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $accion = $data['accion'] ?? '';

    if ($accion === 'crear_materia') {
        $clave  = strtoupper(trim($data['clave'] ?? ''));
        $nombre = trim($data['nombre'] ?? '');

        if (!$clave || !$nombre) {
            http_response_code(400);
            echo json_encode(['error' => 'Clave y nombre son obligatorios.']);
            exit;
        }
        $ins = $pdo->prepare("INSERT INTO materias (clave, nombre) VALUES (?, ?)");
        $ins->execute([$clave, $nombre]);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($accion === 'crear_cuenta') {
        $nombre    = trim($data['nombre'] ?? '');
        $correo    = trim(strtolower($data['correo'] ?? ''));
        $rol       = $data['rol'] ?? '';
        $carrera   = trim($data['carrera'] ?? '');
        $password  = $data['password'] ?? '';
        $materiaId = (int)($data['materia_id'] ?? 0);

        if (!$nombre || !$correo || !$password || !in_array($rol, ['Alumno', 'Asesor'], true)) {
            http_response_code(400);
            echo json_encode(['error' => 'Todos los campos obligatorios deben completarse.']);
            exit;
        }
        if ($rol === 'Asesor' && !$materiaId) {
            http_response_code(400);
            echo json_encode(['error' => 'Debes asignar al menos una materia al Asesor.']);
            exit;
        }

        $existe = $pdo->prepare("SELECT COUNT(*) FROM usuarios WHERE correo = ?");
        $existe->execute([$correo]);
        if ($existe->fetchColumn() > 0) {
            http_response_code(409);
            echo json_encode(['error' => 'Ya existe una cuenta registrada con ese correo institucional.']);
            exit;
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        $ins = $pdo->prepare("INSERT INTO usuarios (nombre, correo, password_hash, rol, carrera) VALUES (?, ?, ?, ?, ?)");
        $ins->execute([$nombre, $correo, $hash, $rol, $carrera]);
        $nuevoId = (int)$pdo->lastInsertId();

        if ($rol === 'Asesor' && $materiaId > 0) {
            $pdo->prepare("INSERT INTO asesor_materia (asesor_id, materia_id) VALUES (?, ?)")->execute([$nuevoId, $materiaId]);
        }

        echo json_encode(['ok' => true, 'mensaje' => "Cuenta de {$rol} creada correctamente."]);
        exit;
    }
}