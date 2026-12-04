<?php
require_once __DIR__ . '/../config/db.php';

$pdo = getPDO();
$offset = 0;
echo "Doriasesor Bot iniciado (PHP Long Polling)...\n";

while (true) {
    $url = "https://api.telegram.org/bot" . BOT_TOKEN . "/getUpdates?timeout=30&offset=" . $offset;
    $response = @file_get_contents($url);
    if (!$response) {
        sleep(2);
        continue;
    }

    $updates = json_decode($response, true);
    if (empty($updates['result'])) {
        continue;
    }

    foreach ($updates['result'] as $update) {
        $offset = $update['update_id'] + 1;

        if (isset($update['callback_query'])) {
            $cb = $update['callback_query'];
            $chatId = $cb['message']['chat']['id'];
            $data = $cb['data'];
            @file_get_contents("https://api.telegram.org/bot" . BOT_TOKEN . "/answerCallbackQuery?callback_query_id=" . $cb['id']);

            $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE telegram_chat_id = ?");
            $stmt->execute([$chatId]);
            $user = $stmt->fetch();

            if (!$user) {
                enviarTelegram($chatId, "Primero vincula tu cuenta con /vincular CÓDIGO.");
                continue;
            }

            if (str_starts_with($data, 'mat_')) {
                $materiaId = (int)substr($data, 4);
                $stmt = $pdo->prepare("
                    SELECT h.id, h.fecha, TIME_FORMAT(h.hora_inicio, '%H:%i') AS hora_inicio, u.nombre AS asesor,
                           (h.cupo_maximo - (SELECT COUNT(*) FROM citas c WHERE c.horario_id = h.id AND c.estado = 'Pendiente')) AS libres
                    FROM horarios h
                    JOIN usuarios u ON h.asesor_id = u.id
                    WHERE h.materia_id = ? AND h.estado = 'Activo'
                      AND TIMESTAMP(h.fecha, h.hora_inicio) > DATE_ADD(NOW(), INTERVAL 2 HOUR)
                    HAVING libres > 0
                ");
                $stmt->execute([$materiaId]);
                $horarios = $stmt->fetchAll();

                if (!$horarios) {
                    enviarTelegram($chatId, "No hay horarios disponibles con cupo (o con 2 horas de anticipación) para esta materia.");
                    continue;
                }

                $botones = [];
                foreach ($horarios as $h) {
                    $botones[] = [[
                        'text' => "{$h['fecha']} {$h['hora_inicio']} · {$h['asesor']} (Cupo: {$h['libres']})",
                        'callback_data' => "hor_{$h['id']}"
                    ]];
                }
                enviarTelegram($chatId, "Selecciona un horario disponible:", ['inline_keyboard' => $botones]);
            }

            if (str_starts_with($data, 'hor_')) {
                $horarioId = (int)substr($data, 4);
                $upd = $pdo->prepare("UPDATE usuarios SET bot_estado = 'ESPERANDO_TEMA', bot_temp_data = ? WHERE id = ?");
                $upd->execute([json_encode(['horario_id' => $horarioId]), $user['id']]);
                enviarTelegram($chatId, "✍️ Escribe el <b>tema específico</b> que deseas tratar en la asesoría:");
            }

            if (str_starts_with($data, 'can_')) {
                $citaId = (int)substr($data, 4);
                $stmt = $pdo->prepare("
                    SELECT c.id, h.fecha, TIME_FORMAT(h.hora_inicio, '%H:%i') AS hora_inicio, m.nombre AS materia, u.telegram_chat_id AS asesor_chat
                    FROM citas c
                    JOIN horarios h ON c.horario_id = h.id
                    JOIN materias m ON h.materia_id = m.id
                    JOIN usuarios u ON h.asesor_id = u.id
                    WHERE c.id = ? AND c.alumno_id = ? AND c.estado = 'Pendiente'
                ");
                $stmt->execute([$citaId, $user['id']]);
                $cita = $stmt->fetch();

                if ($cita) {
                    $pdo->prepare("UPDATE citas SET estado = 'Cancelada' WHERE id = ?")->execute([$citaId]);
                    enviarTelegram($chatId, "✅ Tu cita de <b>{$cita['materia']}</b> ha sido cancelada.");
                    if ($cita['asesor_chat']) {
                        enviarTelegram((int)$cita['asesor_chat'], "❌ <b>Cita cancelada desde Telegram</b>\nAlumno: {$user['nombre']}\nMateria: {$cita['materia']}\nFecha: {$cita['fecha']} ({$cita['hora_inicio']})");
                    }
                }
            }
            continue;
        }

        if (!isset($update['message']['text'])) {
            continue;
        }

        $chatId = $update['message']['chat']['id'];
        $text = trim($update['message']['text']);

        $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE telegram_chat_id = ?");
        $stmt->execute([$chatId]);
        $user = $stmt->fetch();

        if ($user && $user['bot_estado'] === 'ESPERANDO_TEMA' && !str_starts_with($text, '/')) {
            $temp = json_decode($user['bot_temp_data'], true);
            $horarioId = (int)$temp['horario_id'];

            $cnt = $pdo->prepare("SELECT COUNT(*) FROM citas WHERE alumno_id = ? AND estado = 'Pendiente'");
            $cnt->execute([$user['id']]);
            if ($cnt->fetchColumn() >= 3) {
                $pdo->prepare("UPDATE usuarios SET bot_estado = NULL, bot_temp_data = NULL WHERE id = ?")->execute([$user['id']]);
                enviarTelegram($chatId, "❌ RN-04: Ya tienes 3 citas pendientes activas.");
                continue;
            }

            $ins = $pdo->prepare("INSERT INTO citas (horario_id, alumno_id, tema) VALUES (?, ?, ?)");
            $ins->execute([$horarioId, $user['id'], $text]);

            $clr = $pdo->prepare("UPDATE usuarios SET bot_estado = NULL, bot_temp_data = NULL WHERE id = ?");
            $clr->execute([$user['id']]);

            $info = $pdo->prepare("
                SELECT m.nombre AS materia, h.fecha, TIME_FORMAT(h.hora_inicio, '%H:%i') AS hora_inicio, h.lugar, u.nombre AS asesor, u.telegram_chat_id AS asesor_chat
                FROM horarios h
                JOIN materias m ON h.materia_id = m.id
                JOIN usuarios u ON h.asesor_id = u.id
                WHERE h.id = ?
            ");
            $info->execute([$horarioId]);
            $h = $info->fetch();

            enviarTelegram(
                $chatId,
                "✅ <b>¡Cita confirmada!</b>\nMateria: {$h['materia']}\nAsesor: {$h['asesor']}\nFecha: {$h['fecha']} ({$h['hora_inicio']})\nLugar: {$h['lugar']}\nTema: " . htmlspecialchars($text)
            );

            if ($h && $h['asesor_chat']) {
                enviarTelegram(
                    (int)$h['asesor_chat'],
                    "📅 <b>Nueva cita reservada vía Telegram</b>\nAlumno: {$user['nombre']}\nMateria: {$h['materia']}\nFecha: {$h['fecha']} ({$h['hora_inicio']})\nTema: " . htmlspecialchars($text)
                );
            }
            continue;
        }

        if ($text === '/start' || $text === '/ayuda') {
            $msg = "👋 <b>Bienvenido a Doriasesor</b>\n\n"
                 . "Comandos disponibles:\n"
                 . "/vincular CÓDIGO - Enlaza tu cuenta web\n"
                 . "/materias - Ver materias disponibles\n"
                 . "/reservar - Reservar una asesoría\n"
                 . "/miscitas - Consultar tus citas activas\n"
                 . "/cancelar - Cancelar una cita\n"
                 . "/ayuda - Mostrar este menú";
            enviarTelegram($chatId, $msg);
        } elseif (str_starts_with($text, '/vincular')) {
            if ($user) {
                enviarTelegram($chatId, "Este chat de Telegram ya está vinculado a <b>{$user['nombre']}</b>.");
                continue;
            }
            $partes = explode(' ', $text);
            $codigo = strtoupper(trim($partes[1] ?? ''));

            $stmt = $pdo->prepare("SELECT * FROM usuarios WHERE codigo_vinculacion = ? AND codigo_expira > NOW()");
            $stmt->execute([$codigo]);
            $target = $stmt->fetch();

            if ($target) {
                $upd = $pdo->prepare("UPDATE usuarios SET telegram_chat_id = ?, codigo_vinculacion = NULL, codigo_expira = NULL WHERE id = ?");
                $upd->execute([$chatId, $target['id']]);

                $etiquetaRol = match ($target['rol']) {
                    'Alumno'        => '🎓 Perfil Alumno',
                    'Asesor'        => '👨‍🏫 Perfil Asesor Académico',
                    'Administrador' => '🛡️ Perfil Administrador',
                    default         => $target['rol']
                };

                enviarTelegram(
                    $chatId,
                    "✅ Cuenta vinculada con éxito.\n¡Hola, <b>{$target['nombre']}</b>!\n{$etiquetaRol}"
                );
            } else {
                enviarTelegram($chatId, "❌ Código inválido, expirado o ya utilizado.");
            }
        } elseif ($text === '/materias' || $text === '/reservar') {
            if (!$user) {
                enviarTelegram($chatId, "Debes vincular tu cuenta primero con /vincular CÓDIGO.");
                continue;
            }
            $materias = $pdo->query("SELECT * FROM materias ORDER BY nombre")->fetchAll();
            $botones = [];
            foreach ($materias as $m) {
                $botones[] = [['text' => $m['nombre'], 'callback_data' => "mat_{$m['id']}"]];
            }
            enviarTelegram($chatId, "📚 Selecciona una materia:", ['inline_keyboard' => $botones]);
        } elseif ($text === '/miscitas') {
            if (!$user) {
                enviarTelegram($chatId, "Debes vincular tu cuenta primero.");
                continue;
            }
            if ($user['rol'] === 'Asesor') {
                $stmt = $pdo->prepare("
                    SELECT m.nombre AS materia, h.fecha, TIME_FORMAT(h.hora_inicio, '%H:%i') AS hora_inicio, al.nombre AS alumno, c.tema
                    FROM citas c
                    JOIN horarios h ON c.horario_id = h.id
                    JOIN materias m ON h.materia_id = m.id
                    JOIN usuarios al ON c.alumno_id = al.id
                    WHERE h.asesor_id = ? AND c.estado = 'Pendiente'
                    ORDER BY h.fecha, h.hora_inicio
                ");
                $stmt->execute([$user['id']]);
                $citas = $stmt->fetchAll();
                if (!$citas) {
                    enviarTelegram($chatId, "No tienes asesorías pendientes agendadas.");
                } else {
                    $lista = "📋 <b>Tu agenda de asesorías:</b>\n\n";
                    foreach ($citas as $c) {
                        $lista .= "• <b>{$c['materia']}</b> - {$c['fecha']} {$c['hora_inicio']}\n  Alumno: {$c['alumno']} | Tema: {$c['tema']}\n";
                    }
                    enviarTelegram($chatId, $lista);
                }
            } else {
                $stmt = $pdo->prepare("
                    SELECT c.id, m.nombre AS materia, h.fecha, TIME_FORMAT(h.hora_inicio, '%H:%i') AS hora_inicio, c.tema
                    FROM citas c
                    JOIN horarios h ON c.horario_id = h.id
                    JOIN materias m ON h.materia_id = m.id
                    WHERE c.alumno_id = ? AND c.estado = 'Pendiente'
                ");
                $stmt->execute([$user['id']]);
                $citas = $stmt->fetchAll();

                if (!$citas) {
                    enviarTelegram($chatId, "No tienes citas pendientes.");
                } else {
                    $lista = "📋 <b>Tus citas pendientes:</b>\n\n";
                    foreach ($citas as $c) {
                        $lista .= "• <b>{$c['materia']}</b> - {$c['fecha']} {$c['hora_inicio']}\n  Tema: {$c['tema']}\n";
                    }
                    enviarTelegram($chatId, $lista);
                }
            }
        } elseif ($text === '/cancelar') {
            if (!$user) {
                enviarTelegram($chatId, "Debes vincular tu cuenta primero.");
                continue;
            }
            $stmt = $pdo->prepare("
                SELECT c.id, m.nombre AS materia, h.fecha, TIME_FORMAT(h.hora_inicio, '%H:%i') AS hora_inicio
                FROM citas c
                JOIN horarios h ON c.horario_id = h.id
                JOIN materias m ON h.materia_id = m.id
                WHERE c.alumno_id = ? AND c.estado = 'Pendiente'
                  AND TIMESTAMP(h.fecha, h.hora_inicio) > DATE_ADD(NOW(), INTERVAL 1 HOUR)
            ");
            $stmt->execute([$user['id']]);
            $cancelables = $stmt->fetchAll();

            if (!$cancelables) {
                enviarTelegram($chatId, "No tienes citas elegibles para cancelar (recuerda RN-05: mínimo 1 hora antes).");
            } else {
                $botones = [];
                foreach ($cancelables as $c) {
                    $botones[] = [['text' => "Cancelar {$c['materia']} ({$c['fecha']} {$c['hora_inicio']})", 'callback_data' => "can_{$c['id']}"]];
                }
                enviarTelegram($chatId, "Selecciona la cita a cancelar:", ['inline_keyboard' => $botones]);
            }
        }
    }
}
