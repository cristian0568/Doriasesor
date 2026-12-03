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
$userId = $_SESSION['user']['id'];
$rol = $_SESSION['user']['rol'] ?? 'Alumno';

$prefijos = [
    'Alumno'        => 'UP-ALU-',
    'Asesor'        => 'UP-ASE-',
    'Administrador' => 'UP-ADM-'
];
$prefijoRol = $prefijos[$rol] ?? 'UP-USR-';

function generarCodigoPorRol(PDO $pdo, int $userId, string $prefijo): string {
    $codigo = $prefijo . random_int(1000, 9999);
    $stmt = $pdo->prepare("UPDATE usuarios SET codigo_vinculacion = ?, codigo_expira = DATE_ADD(NOW(), INTERVAL 10 MINUTE) WHERE id = ?");
    $stmt->execute([$codigo, $userId]);
    return $codigo;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $codigo = generarCodigoPorRol($pdo, $userId, $prefijoRol);
    echo json_encode(['codigo' => $codigo, 'rol' => $rol]);
    exit;
}

$stmt = $pdo->prepare("SELECT telegram_chat_id, codigo_vinculacion FROM usuarios WHERE id = ?");
$stmt->execute([$userId]);
$row = $stmt->fetch();

if (!empty($row['telegram_chat_id'])) {
    $_SESSION['user']['telegram_chat_id'] = $row['telegram_chat_id'];
}

$codigoActual = $row['codigo_vinculacion'] ?? '';

if ($codigoActual === '' || !str_starts_with($codigoActual, $prefijoRol)) {
    $codigoActual = generarCodigoPorRol($pdo, $userId, $prefijoRol);
}

echo json_encode([
    'vinculado' => !empty($row['telegram_chat_id']),
    'codigo'    => $codigoActual,
    'rol'       => $rol
]);