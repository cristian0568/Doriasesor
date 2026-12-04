<?php
require_once __DIR__ . '/../config/db.php';

$pdo = getPDO();

$sql = "
    SELECT c.id AS cita_id, m.nombre AS materia, h.fecha,
           TIME_FORMAT(h.hora_inicio, '%H:%i') AS hora_inicio, h.lugar,
           al.nombre AS alumno_nombre, al.telegram_chat_id AS alumno_chat,
           ase.nombre AS asesor_nombre, ase.telegram_chat_id AS asesor_chat
    FROM citas c
    JOIN horarios h ON c.horario_id = h.id
    JOIN materias m ON h.materia_id = m.id
    JOIN usuarios al ON c.alumno_id = al.id
    JOIN usuarios ase ON h.asesor_id = ase.id
    WHERE c.estado = 'Pendiente'
      AND c.recordatorio_enviado = 0
      AND TIMESTAMP(h.fecha, h.hora_inicio) BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 35 MINUTE)
";

$citas = $pdo->query($sql)->fetchAll();

foreach ($citas as $c) {
    if ($c['alumno_chat']) {
        enviarTelegram(
            (int)$c['alumno_chat'],
            "⏰ <b>Recordatorio de asesoría (en 30 min)</b>\nMateria: {$c['materia']}\nAsesor: {$c['asesor_nombre']}\nHora: {$c['hora_inicio']}\nLugar: {$c['lugar']}"
        );
    }
    if ($c['asesor_chat']) {
        enviarTelegram(
            (int)$c['asesor_chat'],
            "⏰ <b>Recordatorio de asesoría (en 30 min)</b>\nMateria: {$c['materia']}\nAlumno: {$c['alumno_nombre']}\nHora: {$c['hora_inicio']}\nLugar: {$c['lugar']}"
        );
    }
    $pdo->prepare("UPDATE citas SET recordatorio_enviado = 1 WHERE id = ?")->execute([$c['cita_id']]);
}

echo "Recordatorios procesados: " . count($citas) . "\n";
