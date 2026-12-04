<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';

$user = require_user();
$pdo = get_pdo();
$action = $_GET['action'] ?? '';

function extract_exacta(string $rawLugar): array {
    $horaExacta = null;
    $lugarLimpio = $rawLugar;
    if (preg_match('/\[HORA_EXACTA=(\d{2}:\d{2}(?::\d{2})?)\]\s*/', $rawLugar, $m)) {
        $horaExacta = strlen($m[1]) === 5 ? $m[1] . ':00' : $m[1];
        $lugarLimpio = trim(str_replace($m[0], '', $rawLugar));
    }
    return [$lugarLimpio !== '' ? $lugarLimpio : 'Cubículo de Asesorías', $horaExacta];
}

if ($action === 'catalogo') {
    $materias = $pdo->query('SELECT id, clave, nombre FROM materias ORDER BY nombre ASC')->fetchAll();
    json_out(['ok' => true, 'materias' => $materias]);
}

if ($action === 'listar') {
    $rol = strtolower((string)$user['rol']);
    if ($rol === 'asesor') {
        $stmt = $pdo->prepare(
            'SELECT c.id, c.fecha, c.hora_inicio, c.hora_fin, c.lugar, c.tema, c.estado,
                    m.nombre AS materia_nombre,
                    al.nombre AS alumno_nombre, al.matricula AS alumno_matricula
             FROM citas c
             INNER JOIN materias m ON m.id = c.materia_id
             INNER JOIN usuarios al ON al.id = c.alumno_id
             WHERE c.asesor_id = ?
             ORDER BY c.fecha DESC, c.hora_inicio ASC'
        );
        $stmt->execute([(int)$user['id']]);
    } else {
        $stmt = $pdo->prepare(
            'SELECT c.id, c.fecha, c.hora_inicio, c.hora_fin, c.lugar, c.tema, c.estado,
                    m.nombre AS materia_nombre,
                    as_u.nombre AS asesor_nombre
             FROM citas c
             INNER JOIN materias m ON m.id = c.materia_id
             INNER JOIN usuarios as_u ON as_u.id = c.asesor_id
             WHERE c.alumno_id = ?
             ORDER BY c.fecha DESC, c.hora_inicio ASC'
        );
        $stmt->execute([(int)$user['id']]);
    }

    json_out(['ok' => true, 'citas' => $stmt->fetchAll()]);
}

if ($action === 'agendar') {
    $raw = json_decode(file_get_contents('php://input'), true) ?: [];
    $materiaId = (int)($raw['materia_id'] ?? 0);
    $horarioId = (int)($raw['horario_id'] ?? 0);
    $fecha = trim((string)($raw['fecha'] ?? ''));
    $tema = trim((string)($raw['tema'] ?? ''));

    if ($materiaId <= 0 || $horarioId <= 0 || $fecha === '' || $tema === '') {
        json_out(['ok' => false, 'error' => 'Completa la fecha y el tema de la asesoría.']);
    }

    $stmt = $pdo->prepare('SELECT id, asesor_id, dia_semana, hora_inicio, hora_fin, lugar FROM horarios WHERE id = ? AND activo = 1');
    $stmt->execute([$horarioId]);
    $h = $stmt->fetch();
    if (!$h) {
        json_out(['ok' => false, 'error' => 'El bloque de horario ya no está disponible.']);
    }

    $dt = DateTime::createFromFormat('Y-m-d', $fecha);
    if (!$dt || $dt->format('Y-m-d') !== $fecha) {
        json_out(['ok' => false, 'error' => 'Fecha inválida.']);
    }

    $diaFecha = (int)$dt->format('N'); // 1=Lunes..7=Domingo
    if ($diaFecha !== (int)$h['dia_semana']) {
        $dias = ['', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
        $esperado = $dias[(int)$h['dia_semana']] ?? 'el día indicado';
        json_out(['ok' => false, 'error' => "La fecha elegida debe caer en {$esperado}."]);
    }

    [$lugarLimpio, $horaExacta] = extract_exacta((string)$h['lugar']);
    $horaIniCita = $horaExacta ?: (string)$h['hora_inicio'];
    $horaFinCita = (string)$h['hora_fin'];

    $ins = $pdo->prepare(
        'INSERT INTO citas (alumno_id, asesor_id, materia_id, horario_id, fecha, hora_inicio, hora_fin, lugar, tema, estado)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $ins->execute([
        (int)$user['id'],
        (int)$h['asesor_id'],
        $materiaId,
        $horarioId,
        $fecha,
        $horaIniCita,
        $horaFinCita,
        $lugarLimpio,
        $tema,
        'pendiente'
    ]);

    $uStmt = $pdo->prepare('SELECT telegram_chat_id FROM usuarios WHERE id = ?');
    $uStmt->execute([(int)$h['asesor_id']]);
    $asesorChat = $uStmt->fetchColumn();
    if ($asesorChat) {
        telegram_send_message(
            (string)$asesorChat,
            "📩 <b>Nueva solicitud de asesoría</b>\nAlumno: <b>{$user['nombre']}</b>\nFecha: {$fecha} (" . substr($horaIniCita, 0, 5) . ")\nTema: {$tema}"
        );
    }

    json_out(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
}

if ($action === 'cambiar_estado') {
    $raw = json_decode(file_get_contents('php://input'), true) ?: [];
    $id = (int)($raw['id'] ?? 0);
    $estado = strtolower(trim((string)($raw['estado'] ?? '')));

    $permitidos = ['pendiente', 'confirmada', 'rechazada', 'cancelada', 'completada'];
    if ($id <= 0 || !in_array($estado, $permitidos, true)) {
        json_out(['ok' => false, 'error' => 'Solicitud o estado no válido.']);
    }

    $cStmt = $pdo->prepare('SELECT * FROM citas WHERE id = ? LIMIT 1');
    $cStmt->execute([$id]);
    $cita = $cStmt->fetch();
    if (!$cita) {
        json_out(['ok' => false, 'error' => 'Cita no encontrada.']);
    }

    $upd = $pdo->prepare('UPDATE citas SET estado = ? WHERE id = ?');
    $upd->execute([$estado, $id]);

    $targetId = (int)$cita['alumno_id'];
    if ($estado === 'cancelada' && (int)$user['id'] === (int)$cita['alumno_id']) {
        $targetId = (int)$cita['asesor_id'];
    }

    $tStmt = $pdo->prepare('SELECT telegram_chat_id FROM usuarios WHERE id = ?');
    $tStmt->execute([$targetId]);
    $chatId = $tStmt->fetchColumn();
    if ($chatId) {
        telegram_send_message(
            (string)$chatId,
            "🔔 <b>Actualización de cita</b>\nFecha: {$cita['fecha']}\nEstado: <b>{$estado}</b>"
        );
    }

    json_out(['ok' => true]);
}

json_out(['ok' => false, 'error' => 'Acción no válida'], 400);
