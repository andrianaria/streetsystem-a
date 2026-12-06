<?php
// php/api_common.php
header('Content-Type: application/json; charset=utf-8');

// Optional: CORS (sesuaikan domain admin kamu)
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = [
    // '',
    // 'http://localhost:3000',
];
if ($origin && in_array($origin, $allowed, true)) {
    header("Access-Control-Allow-Origin: $origin");
    header("Access-Control-Allow-Credentials: true");
    header("Vary: Origin");
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    header("Access-Control-Allow-Methods: GET,POST,PUT,DELETE,OPTIONS");
    header("Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With");
    exit;
}

function json_ok($data = []) {
    echo json_encode(array_merge(['ok' => true], $data));
    exit;
}
function json_err($message, $code = 400, $extra = []) {
    http_response_code($code);
    echo json_encode(array_merge(['ok' => false, 'message' => $message], $extra));
    exit;
}

// Basic POST body parser (works with form-urlencoded + JSON)
function req($key, $default = null) {
    if (isset($_POST[$key])) return $_POST[$key];
    $raw = file_get_contents('php://input');
    if ($raw) {
        $j = json_decode($raw, true);
        if (is_array($j) && array_key_exists($key, $j)) return $j[$key];
    }
    return $default;
}

function require_login() {
    // Sesuaikan dengan sistem login kamu.
    // Banyak legacy PHP pakai session user_id / user object.
    if (session_status() !== PHP_SESSION_ACTIVE) session_start();

    // Contoh: kalau kamu simpan user di $_SESSION['user']
    if (!isset($_SESSION['user']) || !isset($_SESSION['user']['id'])) {
        json_err('Unauthorized', 401);
    }
}
