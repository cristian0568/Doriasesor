<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';

$user = require_user();
$pdo = get_pdo();
$action = $_GET['action'] ?? '';

function parse_lugar_metadata(string $rawLugar): array {
    $horaExacta = null;
    $lugarLimpio = $rawLugar;

    if (preg_match('/\[HORA_EXACTA=(\d{2}:\d{2}(?::\d{2})?)\]\s*/', $rawLugar, $m)) {
        $horaExacta = strlen($m[1]) === 5 ? $m[1] . ':00' : $m[1];
        $lugarLimpio = trim(str_replace($m[0], '', $rawLugar));
    }

    return [
        'lugar' => $lugarLimpio !== '' ? $lugarLimpio : 'Cubículo de Asesorías',
        'hora_exacta' => $horaExacta
    ];
}

if ($action === 'mis_horarios') {
    $stmt = $pdo->prepare(
        'SELECT id, asesor_id, dia_semana, hora_inicio, hora_fin, lugar, activo
         FROM horarios WHERE asesor_id = ? AND activo = 1
         ORDER BY dia_semana ASC, hora_inicio ASC'
    );
    $stmt->execute([(int)$user['id']]);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$r) {
        $meta = parse_lugar_metadata((string)$r['lugar']);
        $r['lugar'] = $meta['lugar'];
        $r['hora_exacta'] = $meta['hora_exacta'];
    }

    json_out(['ok' => true, 'horarios' => $rows]);
}

if ($action === 'disponibles_por_materia') {
    $materiaId = (int)($_GET['materia_id'] ?? 0);
    if ($materiaId <= 0) {
        json_out(['ok' => true, 'horarios' => []]);
    }

    $stmt = $pdo->prepare(
        'SELECT h.id, h.asesor_id, u.nombre AS asesor_nombre, h.dia_semana, h.hora_inicio, h.hora_fin, h.lugar
         FROM horarios h
         INNER JOIN asesor_materias am ON am.asesor_id = h.asesor_id
         INNER JOIN usuarios u ON u.id = h.asesor_id
         WHERE am.materia_id = ? AND h.activo = 1 AND u.activo = 1
         ORDER BY h.dia_semana ASC, h.hora_inicio ASC'
    );
    $stmt->execute([$materiaId]);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$r) {
        $meta = parse_lugar_metadata((string)$r['lugar']);
        $r['lugar'] = $meta['lugar'];
        $r['hora_exacta'] = $meta['hora_exacta'];
    }

    json_out(['ok' => true, 'horarios' => $rows]);
}

if ($action === 'agregar') {
    $raw = json_decode(file_get_contents('php://input'), true) ?: [];
    $dia = (int)($raw['dia_semana'] ?? 0);
    $ini = trim((string)($raw['hora_inicio'] ?? ''));
    $fin = trim((string)($raw['hora_fin'] ?? ''));
    $exacta = trim((string)($raw['hora_exacta'] ?? ''));
    $lugar = trim((string)($raw['lugar'] ?? 'Cubículo de Asesorías'));

    if ($dia < 1 || $dia > 6 || $ini === '' || $fin === '') {
        json_out(['ok' => false, 'error' => 'Completa el día y el rango de horas.']);
    }

    $iniTime = strlen($ini) === 5 ? $ini . ':00' : $ini;
    $finTime = strlen($fin) === 5 ? $fin . ':00' : $fin;

    if ($finTime <= $iniTime) {
        json_out(['ok' => false, 'error' => 'La hora de fin debe ser mayor que la hora de inicio.']);
    }

    $lugarFinal = $lugar !== '' ? $lugar : 'Cubículo de Asesorías';
    if ($exacta !== '') {
        $exactaTime = strlen($exacta) === 5 ? $exacta . ':00' : $exacta;
        if ($exactaTime < $iniTime || $exactaTime > $finTime) {
            json_out(['ok' => false, 'error' => 'La hora exacta debe estar dentro del rango de inicio y fin.']);
        }
        $lugarFinal = '[HORA_EXACTA=' . substr($exactaTime, 0, 5) . '] ' . $lugarFinal;
    }

    $stmt = $pdo->prepare(
        'INSERT INTO horarios (asesor_id, dia_semana, hora_inicio, hora_fin, lugar, activo) VALUES (?, ?, ?, ?, ?, 1)'
    );
    $stmt->execute([(int)$user['id'], $dia, $iniTime, $finTime, $lugarFinal]);

    json_out(['ok' => true, 'id' => (int)$pdo->lastInsertId()]);
}

if ($action === 'eliminar') {
    $raw = json_decode(file_get_contents('php://input'), true) ?: [];
    $id = (int)($raw['id'] ?? 0);
    if ($id <= 0) {
        json_out(['ok' => false, 'error' => 'ID inválido.']);
    }

    $stmt = $pdo->prepare('DELETE FROM horarios WHERE id = ? AND asesor_id = ?');
    $stmt->execute([$id, (int)$user['id']]);
    json_out(['ok' => true]);
}

json_out(['ok' => false, 'error' => 'Acción no válida'], 400);
