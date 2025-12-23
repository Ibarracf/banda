<?php
// api/auth.php - Manejo de autenticación
require_once '../config.php';

setCorsHeaders();

$method = $_SERVER['REQUEST_METHOD'];
$action = isset($_GET['action']) ? $_GET['action'] : '';

// ==================== REGISTRO ====================
if ($method === 'POST' && $action === 'registro') {
    $data = getRequestBody();
    
    $nombre_banda = isset($data['nombre_banda']) ? sanitize($data['nombre_banda']) : '';
    $email = isset($data['email']) ? sanitize($data['email']) : '';
    $password = isset($data['password']) ? $data['password'] : '';
    
    // Validaciones
    if (empty($nombre_banda) || empty($email) || empty($password)) {
        sendJSON(['error' => 'Todos los campos son requeridos'], 400);
    }
    
    if (!isValidEmail($email)) {
        sendJSON(['error' => 'Email inválido'], 400);
    }
    
    if (strlen($password) < 6) {
        sendJSON(['error' => 'La contraseña debe tener al menos 6 caracteres'], 400);
    }
    
    if (strlen($nombre_banda) > 100) {
        sendJSON(['error' => 'El nombre de la banda es muy largo'], 400);
    }
    
    // Rate limiting
    if (!checkRateLimit('registro_' . $_SERVER['REMOTE_ADDR'], 3, 3600)) {
        sendJSON(['error' => 'Demasiados intentos. Intenta más tarde.'], 429);
    }
    
    try {
        $conn = getDBConnection();
        
        // Verificar si el email ya existe
        $stmt = $conn->prepare("SELECT id FROM usuarios WHERE email = ?");
        $stmt->execute([$email]);
        
        if ($stmt->fetch()) {
            sendJSON(['error' => 'El email ya está registrado'], 400);
        }
        
        // Hash de la contraseña
        $passwordHash = password_hash($password, PASSWORD_BCRYPT);
        
        // Insertar usuario
        $stmt = $conn->prepare(
            "INSERT INTO usuarios (nombre_banda, email, password_hash) VALUES (?, ?, ?)"
        );
        $stmt->execute([$nombre_banda, $email, $passwordHash]);
        
        $userId = $conn->lastInsertId();
        
        // Crear progreso inicial (el trigger lo hace automáticamente)
        
        // Generar token
        $token = generateJWT($userId);
        
        sendJSON([
            'success' => true,
            'token' => $token,
            'usuario' => [
                'id' => $userId,
                'nombre_banda' => $nombre_banda,
                'email' => $email
            ]
        ], 201);
        
    } catch (PDOException $e) {
        error_log("Error en registro: " . $e->getMessage());
        sendJSON(['error' => 'Error al registrar usuario'], 500);
    }
}

// ==================== LOGIN ====================
else if ($method === 'POST' && $action === 'login') {
    $data = getRequestBody();
    
    $email = isset($data['email']) ? sanitize($data['email']) : '';
    $password = isset($data['password']) ? $data['password'] : '';
    
    // Validaciones
    if (empty($email) || empty($password)) {
        sendJSON(['error' => 'Email y contraseña son requeridos'], 400);
    }
    
    if (!isValidEmail($email)) {
        sendJSON(['error' => 'Email inválido'], 400);
    }
    
    // Rate limiting
    if (!checkRateLimit('login_' . $email, 5, 300)) {
        sendJSON(['error' => 'Demasiados intentos. Intenta en 5 minutos.'], 429);
    }
    
    try {
        $conn = getDBConnection();
        
        $stmt = $conn->prepare(
            "SELECT id, nombre_banda, email, password_hash FROM usuarios WHERE email = ?"
        );
        $stmt->execute([$email]);
        $usuario = $stmt->fetch();
        
        if (!$usuario) {
            sendJSON(['error' => 'Credenciales inválidas'], 401);
        }
        
        // Verificar contraseña
        if (!password_verify($password, $usuario['password_hash'])) {
            sendJSON(['error' => 'Credenciales inválidas'], 401);
        }
        
        // Actualizar último acceso
        $stmt = $conn->prepare("UPDATE usuarios SET ultimo_acceso = NOW() WHERE id = ?");
        $stmt->execute([$usuario['id']]);
        
        // Generar token
        $token = generateJWT($usuario['id']);
        
        sendJSON([
            'success' => true,
            'token' => $token,
            'usuario' => [
                'id' => $usuario['id'],
                'nombre_banda' => $usuario['nombre_banda'],
                'email' => $usuario['email']
            ]
        ]);
        
    } catch (PDOException $e) {
        error_log("Error en login: " . $e->getMessage());
        sendJSON(['error' => 'Error al iniciar sesión'], 500);
    }
}

// ==================== VERIFICAR TOKEN ====================
else if ($method === 'GET' && $action === 'verificar') {
    $userId = requireAuth();
    
    try {
        $conn = getDBConnection();
        
        $stmt = $conn->prepare(
            "SELECT id, nombre_banda, email FROM usuarios WHERE id = ?"
        );
        $stmt->execute([$userId]);
        $usuario = $stmt->fetch();
        
        if (!$usuario) {
            sendJSON(['error' => 'Usuario no encontrado'], 404);
        }
        
        sendJSON([
            'success' => true,
            'usuario' => $usuario
        ]);
        
    } catch (PDOException $e) {
        error_log("Error al verificar token: " . $e->getMessage());
        sendJSON(['error' => 'Error al verificar token'], 500);
    }
}

else {
    sendJSON(['error' => 'Método no permitido'], 405);
}
?>
