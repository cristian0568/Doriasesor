<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';

$raw = json_decode(file_get_contents('php://input'), true);
if (!is_array($raw) || empty($raw['message'])) {
    http_response_code(200);
    echo 'ok';
    exit;
}

$msg = $raw['message'];
$chatId = (string)($msg['chat']['id'] ?? '');
$username = (string)($msg['from']['username'] ?? '');
$text = trim((string)($msg['text'] ?? ''));

if ($chatId === '') {
    echo 'ok';
    exit;
}

$pdo = get_pdo();

if (preg_match('/^\/vincular(?:@\w+)?\s+([A-Za-z0-9\-]+)$/i', $text, $m)) {
    $code = strtoupper(trim($m[1]));
    $stmt = $pdo->prepare(
        'SELECT id, nombre FROM usuarios WHERE UPPER(telegram_codigo) = ? AND telegram_expira > NOW() LIMIT 1'
    );
    $stmt->execute([$code]);
    $u = $stmt->fetch();

    if (!$u) {
        telegram_send_message($chatId, '⚠️ Código inválido o expirado. Genera uno nuevo en la plataforma web.');
        echo 'ok';
        exit;
    }

    $upd = $pdo->prepare(
        'UPDATE usuarios SET telegram_chat_id = ?, telegram_username = ?, telegram_codigo = NULL, telegram_expira = NULL WHERE id = ?'
    );
    $upd->execute([$chatId, $username, (int)$u['id']]);

    telegram_send_message(
        $chatId,
        "✅ ¡Cuenta vinculada correctamente!\nHola <b>{$u['nombre']}</b>, ahora recibirás tus notificaciones de AsesoríaBot UP aquí."
    );
    echo 'ok';
    exit;
}

telegram_send_message(
    $chatId,
    "👋 Hola, soy <b>AsesoríaBot UP</b>.\nPara vincular tu cuenta, envía el comando:\n<code>/vincular TU-CODIGO</code>"
);
echo 'ok';
