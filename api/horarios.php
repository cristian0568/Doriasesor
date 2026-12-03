<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config/db.php';

if (!isset($_SESSION['user'])) {
    http_response_code(401);
    echo json_encode(['error' => 'No autenticado']);
    exit;
}

$pdo = getPDO();
$user = $_SESSION['user'];
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $tipo = $_GET['tipo'] ?? 'alumno';

    if ($tipo === 'alumno') {
        $sql = "
            SELECT h.id, m.nombre AS subject, u.nombre AS teacher, h.fecha AS date,
                   TIME_FORMAT(h.hora_inicio, '%H:%i') AS start,
                   TIME_FORMAT(h.hora_fin, '%H:%i') AS end,
                   h.modalidad AS mode, h.lugar AS place, h.cupo_maximo,
                   (h.cupo_maximo - (SELECT COUNT(*) FROM citas c WHERE c.horario_id = h.id AND c.estado = 'Pendiente')) AS libres
            FROM horarios h
            JOIN materias m ON h.materia_id = m.id
            JOIN usuarios u ON h.asesor_id = u.id
            WHERE h.estado = 'Activo' AND h.fecha >= CURDATE()
            ORDER BY h.fecha ASC, h.hora_inicio ASC
        ";
        echo json_encode($pdo->query($sql)->fetchAll());
        exit;
    }

    if ($tipo === 'mis_citas') {
        $stmt = $pdo->prepare("
            SELECT c.id, m.nombre AS materia, u.nombre AS asesor, h.fecha,
                   TIME_FORMAT(h.hora_inicio, '%H:%i') AS hora_inicio,
                   TIME_FORMAT(h.hora_fin, '%H:%i') AS hora_fin,
                   h.modalidad, h.lugar, c.tema, c.estado
            FROM citas c
            JOIN horarios h ON c.horario_id = h.id
            JOIN materias m ON h.materia_id = m.id
            JOIN usuarios u ON h.asesor_id = u.id
            WHERE c.alumno_id = ?
            ORDER BY h.fecha DESC, h.hora_inicio DESC
        ");
        $stmt->execute([$user['id']]);
        echo json_encode($stmt->fetchAll());
        exit;
    }

    if ($tipo === 'agenda_asesor' && $user['rol'] === 'Asesor') {
        $stmt = $pdo->prepare("
            SELECT h.id AS horario_id, m.nombre AS materia, h.fecha,
                   TIME_FORMAT(h.hora_inicio, '%H:%i') AS inicio,
                   TIME_FORMAT(h.hora_fin, '%H:%i') AS fin,
                   h.modalidad, h.lugar, h.estado AS horario_estado,
                   c.id AS cita_id, al.nombre AS alumno, c.tema, c.estado, c.observaciones
            FROM horarios h
            JOIN materias m ON h.materia_id = m.id
            LEFT JOIN citas c ON c.horario_id = h.id AND c.estado != 'Cancelada'
            LEFT JOIN usuarios al ON c.alumno_id = al.id
            WHERE h.asesor_id = ? AND h.estado = 'Activo'
            ORDER BY h.fecha ASC, h.hora_inicio ASC
        ");
        $stmt->execute([$user['id']]);
        $sesiones = $stmt->fetchAll();

        $matStmt = $pdo->prepare("
            SELECT m.id, m.clave, m.nombre
            FROM asesor_materia am
            JOIN materias m ON am.materia_id = m.id
            WHERE am.asesor_id = ?
        ");
        $matStmt->execute([$user['id']]);

        echo json_encode([
            'sesiones' => $sesiones,
            'materias' => $matStmt->fetchAll()
        ]);
        exit;
    }
}

if ($method === 'POST' && $user['rol'] === 'Asesor') {
    $data = json_decode(file_get_contents('php://input'), true) ?? [];
    $accion = $data['accion'] ?? '';

    if ($accion === 'publicar') {
        $materiaId = (int)($data['materia_id'] ?? 0);
        $fecha     = $data['fecha'] ?? '';
        $inicio    = $data['hora_inicio'] ?? '';
        $fin       = $data['hora_fin'] ?? '';
        $modalidad = $data['modalidad'] ?? 'Presencial';
        $lugar     = trim($data['lugar'] ?? '');
        $cupo      = max(1, (int)($data['cupo_maximo'] ?? 1));

        if (!$materiaId || !$fecha || !$inicio || !$fin || !$lugar) {
            http_response_code(400);
            echo json_encode(['error' => 'Todos los campos del horario son obligatorios.']);
            exit;
        }
        if ($fin <= $inicio) {
            http_response_code(400);
            echo json_encode(['error' => 'La hora de fin debe ser mayor a la hora de inicio.']);
            exit;
        }

        $solape = $pdo->prepare("
            SELECT COUNT(*) FROM horarios
            WHERE asesor_id = ? AND fecha = ? AND estado = 'Activo'
              AND (? < hora_fin AND ? > hora_inicio)
        ");
        $solape->execute([$user['id'], $fecha, $inicio, $fin]);
        if ($solape->fetchColumn() > 0) {
            http_response_code(409);
            echo json_encode(['error' => 'RN-06: El horario se traslapa con otro bloque ya publicado en esa fecha.']);
            exit;
        }

        $ins = $pdo->prepare("
            INSERT INTO horarios (asesor_id, materia_id, fecha, hora_inicio, hora_fin, modalidad, lugar, cupo_maximo)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $ins->execute([$user['id'], $materiaId, $fecha, $inicio, $fin, $modalidad, $lugar, $cupo]);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($accion === 'asistencia') {
        $citaId = (int)$data['cita_id'];
        $estado = $data['estado'];
        $obs    = trim($data['observaciones'] ?? '');

        $upd = $pdo->prepare("UPDATE citas SET estado = ?, observaciones = ? WHERE id = ?");
        $upd->execute([$estado, $obs, $citaId]);
        echo json_encode(['ok' => true]);
        exit;
    }

    if ($accion === 'cancelar_horario') {
        $horarioId = (int)$data['horario_id'];

        $stmt = $pdo->prepare("
            SELECT c.id, u.telegram_chat_id, m.nombre AS materia, h.fecha, TIME_FORMAT(h.hora_inicio, '%H:%i') AS inicio
            FROM citas c
            JOIN usuarios u ON c.alumno_id = u.id
            JOIN horarios h ON c.horario_id = h.id
            JOIN materias m ON h.materia_id = m.id
            WHERE h.id = ? AND c.estado = 'Pendiente'
        ");
        $stmt->execute([$horarioId]);
        $afectados = $stmt->fetchAll();

        $pdo->prepare("UPDATE horarios SET estado = 'Cancelado' WHERE id = ? AND asesor_id = ?")->execute([$horarioId, $user['id']]);
        $pdo->prepare("UPDATE citas SET estado = 'Cancelada' WHERE horario_id = ? AND estado = 'Pendiente'")->execute([$horarioId]);

        foreach ($afectados as $af) {
            if ($af['telegram_chat_id']) {
                enviarTelegram(
                    (int)$af['telegram_chat_id'],
                    "⚠️ <b>Aviso de Doriasesor</b>\nTu asesoría de <b>{$af['materia']}</b> del <b>{$af['fecha']}</b> a las <b>{$af['inicio']}</b> fue cancelada por el docente."
                );
            }
        }
        echo json_encode(['ok' => true]);
        exit;
    }
}