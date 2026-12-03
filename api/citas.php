<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user']) || $_SESSION['user']['rol'] !== 'Alumno') {
    http_response_code(403);
    echo json_encode(['error' => 'Acceso exclusivo para alumnos.']);
    exit;
}

$pdo = getPDO();
$alumno = $_SESSION['user'];
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'POST') {
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $horarioId = (int)($data['horario_id'] ?? 0);
    $tema = trim($data['tema'] ?? '');

    if (strlen($tema) < 5) {
        http_response_code(400);
        echo json_encode(['error' => 'RN-02: Debes especificar el tema a tratar (mínimo 5 caracteres).']);
        exit;
    }

    $stmt = $pdo->prepare("
        SELECT h.*, m.nombre AS materia_nombre, u.telegram_chat_id AS asesor_chat, u.nombre AS asesor_nombre
        FROM horarios h
        JOIN materias m ON h.materia_id = m.id
        JOIN usuarios u ON h.asesor_id = u.id
        WHERE h.id = ? AND h.estado = 'Activo'
    ");
    $stmt->execute([$horarioId]);
    $horario = $stmt->fetch();

    if (!$horario) {
        http_response_code(404);
        echo json_encode(['error' => 'El horario seleccionado no existe o fue cancelado.']);
        exit;
    }

    $inicioTs = strtotime($horario['fecha'] . ' ' . $horario['hora_inicio']);
    if (($inicioTs - time()) < 7200) {
        http_response_code(400);
        echo json_encode(['error' => 'RN-03: Las reservas deben realizarse con al menos 2 horas de anticipación.']);
        exit;
    }

    $cntCitas = $pdo->prepare("SELECT COUNT(*) FROM citas WHERE alumno_id = ? AND estado = 'Pendiente'");
    $cntCitas->execute([$alumno['id']]);
    if ($cntCitas->fetchColumn() >= 3) {
        http_response_code(400);
        echo json_encode(['error' => 'RN-04: Ya cuentas con el máximo de 3 citas pendientes activas.']);
        exit;
    }

    $dup = $pdo->prepare("SELECT COUNT(*) FROM citas WHERE horario_id = ? AND alumno_id = ? AND estado = 'Pendiente'");
    $dup->execute([$horarioId, $alumno['id']]);
    if ($dup->fetchColumn() > 0) {
        http_response_code(400);
        echo json_encode(['error' => 'Ya tienes una reserva activa en este mismo horario.']);
        exit;
    }

    $ocupados = $pdo->prepare("SELECT COUNT(*) FROM citas WHERE horario_id = ? AND estado = 'Pendiente'");
    $ocupados->execute([$horarioId]);
    if ($ocupados->fetchColumn() >= $horario['cupo_maximo']) {
        http_response_code(409);
        echo json_encode(['error' => 'RN-01: El cupo para este horario ya está lleno.']);
        exit;
    }

    $ins = $pdo->prepare("INSERT INTO citas (horario_id, alumno_id, tema) VALUES (?, ?, ?)");
    $ins->execute([$horarioId, $alumno['id'], $tema]);

    if (!empty($horario['asesor_chat'])) {
        enviarTelegram(
            (int)$horario['asesor_chat'],
            "📅 <b>Nueva asesoría reservada</b>\nAlumno: {$alumno['nombre']}\nMateria: {$horario['materia_nombre']}\nFecha: {$horario['fecha']} ({$horario['hora_inicio']})\nTema: " . htmlspecialchars($tema)
        );
    }

    echo json_encode(['ok' => true]);
    exit;
}

if ($method === 'DELETE') {
    $citaId = (int)($_GET['id'] ?? 0);

    $stmt = $pdo->prepare("
        SELECT c.*, h.fecha, h.hora_inicio, m.nombre AS materia_nombre, u.telegram_chat_id AS asesor_chat
        FROM citas c
        JOIN horarios h ON c.horario_id = h.id
        JOIN materias m ON h.materia_id = m.id
        JOIN usuarios u ON h.asesor_id = u.id
        WHERE c.id = ? AND c.alumno_id = ? AND c.estado = 'Pendiente'
    ");
    $stmt->execute([$citaId, $alumno['id']]);
    $cita = $stmt->fetch();

    if (!$cita) {
        http_response_code(404);
        echo json_encode(['error' => 'Cita no encontrada o ya procesada.']);
        exit;
    }

    $inicioTs = strtotime($cita['fecha'] . ' ' . $cita['hora_inicio']);
    if (($inicioTs - time()) < 3600) {
        http_response_code(400);
        echo json_encode(['error' => 'RN-05: Solo puedes cancelar con al menos 1 hora de anticipación.']);
        exit;
    }

    $pdo->prepare("UPDATE citas SET estado = 'Cancelada' WHERE id = ?")->execute([$citaId]);

    if (!empty($cita['asesor_chat'])) {
        enviarTelegram(
            (int)$cita['asesor_chat'],
            "❌ <b>Cita cancelada por el alumno</b>\nAlumno: {$alumno['nombre']}\nMateria: {$cita['materia_nombre']}\nFecha: {$cita['fecha']} ({$cita['hora_inicio']})"
        );
    }

    echo json_encode(['ok' => true]);
    exit;
}