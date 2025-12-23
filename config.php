<?php
// config.php - Configuración de la base de datos

// Configuración de la base de datos
define('DB_HOST', 'db5019255473.hosting-data.io');
define('DB_USER', 'dbu1135052');
define('DB_PASS', 'Revolusion01.');
define('DB_NAME', 'dbs15103994');

// Secreto para JWT (genera uno seguro)
define('JWT_SECRET', 'tu_secreto_super_seguro_cambiar_en_produccion');

// Configuración de CORS
define('ALLOWED_ORIGINS', 'https://prestamoshermosillo.mx/Banda/,http://localhost');

// Configuración de sesión
ini_set('session.cookie_httponly', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_secure', 1); // Cambiar a 0 si no usas HTTPS en desarrollo

// Zona horaria
date_default_timezone_set('America/Hermosillo');

// Mostrar errores (cambiar a 0 en producción)
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Función para conectar a la base de datos
function getDBConnection() {
    try {
        $conn = new PDO(
            "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4",
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false
            ]
        );
        return $conn;
    } catch(PDOException $e) {
        http_response_code(500);
        echo json_encode(['error' => 'Error de conexión a la base de datos']);
        exit();
    }
}

// Configurar headers CORS
function setCorsHeaders() {
    $origin = isset($_SERVER['HTTP_ORIGIN']) ? $_SERVER['HTTP_ORIGIN'] : '';
    $allowedOrigins = explode(',', ALLOWED_ORIGINS);
    
    if (in_array($origin, $allowedOrigins) || in_array('*', $allowedOrigins)) {
        header("Access-Control-Allow-Origin: $origin");
    }
    
    header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
    header("Access-Control-Allow-Headers: Content-Type, Authorization");
    header("Access-Control-Allow-Credentials: true");
    header("Content-Type: application/json; charset=UTF-8");
    
    // Responder a preflight requests
    if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
        http_response_code(200);
        exit();
    }
}

// Función para enviar respuesta JSON
function sendJSON($data, $code = 200) {
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit();
}

// Función para obtener el cuerpo de la petición
function getRequestBody() {
    return json_decode(file_get_contents('php://input'), true);
}
// Función para generar JWT
function generateJWT($userId) {
    $header = json_encode(['typ' => 'JWT', 'alg' => 'HS256']);
    $payload = json_encode([
        'userId' => $userId,  // ¡Importante! usar 'userId' no 'usuario_id'
        'exp' => time() + (7 * 24 * 60 * 60) // 7 días
    ]);
    
    $base64UrlHeader = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($header));
    $base64UrlPayload = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($payload));
    
    $signature = hash_hmac('sha256', $base64UrlHeader . "." . $base64UrlPayload, JWT_SECRET, true);
    $base64UrlSignature = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($signature));
    
    return $base64UrlHeader . "." . $base64UrlPayload . "." . $base64UrlSignature;
}

// Función para verificar JWT
function verifyJWT($token) {
    if (!$token) {
        error_log("JWT: No token provided");
        return false;
    }
    
    $tokenParts = explode('.', $token);
    if (count($tokenParts) !== 3) {
        error_log("JWT: Invalid token format");
        return false;
    }
    
    list($header, $payload, $signature) = $tokenParts;
    
    $validSignature = str_replace(['+', '/', '='], ['-', '_', ''], 
        base64_encode(hash_hmac('sha256', $header . "." . $payload, JWT_SECRET, true)));
    
    if ($signature !== $validSignature) {
        error_log("JWT: Invalid signature");
        return false;
    }
    
    $payloadData = json_decode(base64_decode(str_replace(['-', '_'], ['+', '/'], $payload)), true);
    
    if (!$payloadData) {
        error_log("JWT: Invalid payload");
        return false;
    }
    
    if (!isset($payloadData['exp']) || $payloadData['exp'] < time()) {
        error_log("JWT: Token expired");
        return false;
    }
    
    if (!isset($payloadData['userId'])) {
        error_log("JWT: No userId in token");
        return false;
    }
    
    error_log("JWT: Token valid for userId: " . $payloadData['userId']);
    return $payloadData['userId'];
}

// Función para obtener el token del header
function getAuthToken() {
    // Intentar obtener de múltiples fuentes
    $authHeader = null;
    
    if (function_exists('getallheaders')) {
        $headers = array_change_key_case(getallheaders(), CASE_LOWER);
        if (isset($headers['authorization'])) {
            $authHeader = $headers['authorization'];
        }
    }
    
    if (!$authHeader && isset($_SERVER['HTTP_AUTHORIZATION'])) {
        $authHeader = $_SERVER['HTTP_AUTHORIZATION'];
    }
    
    if (!$authHeader && isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
        $authHeader = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
    }
    
    if (!$authHeader) {
        error_log("Auth: No authorization header found");
        return null;
    }
    
    if (preg_match('/Bearer\s+(.*)$/i', $authHeader, $matches)) {
        error_log("Auth: Token extracted: " . substr($matches[1], 0, 20) . "...");
        return $matches[1];
    }
    
    error_log("Auth: Bearer token not found in header");
    return null;
}

// Función para requerir autenticación
function requireAuth() {
    $token = getAuthToken();
    $userId = verifyJWT($token);
    
    if (!$userId) {
        sendJSON(['error' => 'No autorizado'], 401);
    }
    
    return $userId;
}

// Función para sanitizar entrada
function sanitize($data) {
    if (is_array($data)) {
        return array_map('sanitize', $data);
    }
    return htmlspecialchars(strip_tags(trim($data)), ENT_QUOTES, 'UTF-8');
}

// Función para validar email
function isValidEmail($email) {
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

// Función de rate limiting simple
function checkRateLimit($identifier, $maxAttempts = 5, $timeWindow = 300) {
    session_start();
    
    $key = 'rate_limit_' . md5($identifier);
    $now = time();
    
    if (!isset($_SESSION[$key])) {
        $_SESSION[$key] = ['count' => 1, 'start' => $now];
        return true;
    }
    
    $data = $_SESSION[$key];
    
    if ($now - $data['start'] > $timeWindow) {
        $_SESSION[$key] = ['count' => 1, 'start' => $now];
        return true;
    }
    
    if ($data['count'] >= $maxAttempts) {
        return false;
    }
    
    $_SESSION[$key]['count']++;
    return true;
}
?>