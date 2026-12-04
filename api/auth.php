<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/db.php';

$action = $_GET['action'] ?? 'status';
$pdo = get_pdo();

if ($action === 'status') {
    $count = (int)$pdo->query('SELECT COUNT(*) FROM usuarios')->fetchColumn();
    if ($count === 0) {
        $adminPass = password_hash('admin1234', PASSWORD_BCRYPT);
        $stmt = $pdo->prepare(
            'INSERT INTO usuarios (rol, nombre, correo, matricula, password_hash, activo) VALUES (?, ?, ?, ?, ?, 1)'
        );
        $stmt->execute(['admin', 'Administrador UPSLP', 'admin@upslp.edu.mx', 'ADM-001', $adminPass]);
        $count = 1;
    }

    json_out([
        'ok' => true,
        'has_users' => $count > 0,
        'logged_in' => !empty($_SESSION['user']),
        'user' => $_SESSION['user'] ?? null
    ]);
}

if ($action === 'login') {
    $raw = json_decode(file_get_contents('php://input'), true) ?: [];
    $correo = strtolower(trim((string)($raw['correo'] ?? '')));
    $password = (string)($raw['password'] ?? '');

    if ($correo === '' || $password === '') {
        json_out(['ok' => false, 'error' => 'Ingresa correo y contraseña.']);
    }

    $stmt = $pdo->prepare(
        'SELECT id, rol, nombre, correo, matricula, password_hash, activo, telegram_chat_id, telegram_username
         FROM usuarios WHERE LOWER(correo) = ? LIMIT 1'
    );
    $stmt->execute([$correo]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, (string)$user['password_hash'])) {
        json_out(['ok' => false, 'error' => 'Credenciales inválidas.']);
    }

    if ((int)$user['activo'] !== 1) {
        json_out(['ok' => false, 'error' => 'Tu cuenta se encuentra inactiva.']);
    }

    unset($user['password_hash']);
    $_SESSION['user'] = $user;

    json_out(['ok' => true, 'user' => $user]);
}

if ($action === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    session_destroy();
    json_out(['ok' => true]);
}

json_out(['ok' => false, 'error' => 'Acción no válida'], 400);
