<?php
// api/progreso.php - Manejo del progreso del juego
require_once '../config.php';
error_log("Headers recibidos: " . print_r(getallheaders(), true));
error_log("Token extraído: " . getAuthToken());
setCorsHeaders();

$method = $_SERVER['REQUEST_METHOD'];
$userId = requireAuth();

// ==================== OBTENER PROGRESO ====================
if ($method === 'GET') {
    try {
        $conn = getDBConnection();
        
        // Obtener progreso
        $stmt = $conn->prepare(
            "SELECT * FROM progreso WHERE usuario_id = ?"
        );
        $stmt->execute([$userId]);
        $progreso = $stmt->fetch();
        
        if (!$progreso) {
            sendJSON(['error' => 'Progreso no encontrado'], 404);
        }
        
        // Obtener colaboraciones
        $stmt = $conn->prepare(
            "SELECT artista_nombre, categoria, bonus, fecha 
             FROM colaboraciones 
             WHERE usuario_id = ? 
             ORDER BY fecha DESC"
        );
        $stmt->execute([$userId]);
        $colaboraciones = $stmt->fetchAll();
        
        // Obtener nombre de la banda
        $stmt = $conn->prepare(
            "SELECT nombre_banda FROM usuarios WHERE id = ?"
        );
        $stmt->execute([$userId]);
        $usuario = $stmt->fetch();
        
        sendJSON([
            'success' => true,
            'progreso' => $progreso,
            'colaboraciones' => $colaboraciones,
            'nombre_banda' => $usuario['nombre_banda']
        ]);
        
    } catch (PDOException $e) {
        error_log("Error al obtener progreso: " . $e->getMessage());
        sendJSON(['error' => 'Error al obtener progreso'], 500);
    }
}

// ==================== GUARDAR PROGRESO ====================
else if ($method === 'POST') {
    $data = getRequestBody();
    
    // Validar y sanitizar datos
    $dinero = isset($data['dinero']) ? floatval($data['dinero']) : 0;
    $dinero_total = isset($data['dinero_total']) ? floatval($data['dinero_total']) : 0;
    $nivel = isset($data['nivel']) ? intval($data['nivel']) : 1;
    $experiencia = isset($data['experiencia']) ? intval($data['experiencia']) : 0;
    $fama = isset($data['fama']) ? intval($data['fama']) : 0;
    
    $mejora_guitarra = isset($data['mejora_guitarra']) ? intval($data['mejora_guitarra']) : 0;
    $mejora_acordeon = isset($data['mejora_acordeon']) ? intval($data['mejora_acordeon']) : 0;
    $mejora_bajo = isset($data['mejora_bajo']) ? intval($data['mejora_bajo']) : 0;
    $mejora_bateria = isset($data['mejora_bateria']) ? intval($data['mejora_bateria']) : 0;
    $mejora_teclado = isset($data['mejora_teclado']) ? intval($data['mejora_teclado']) : 0;
    $mejora_musicos = isset($data['mejora_musicos']) ? intval($data['mejora_musicos']) : 0;
    $mejora_transporte = isset($data['mejora_transporte']) ? intval($data['mejora_transporte']) : 0;
    
    // Validaciones básicas
    if ($dinero < 0 || $dinero_total < 0 || $nivel < 1) {
        sendJSON(['error' => 'Datos inválidos'], 400);
    }
    
    // Rate limiting para evitar spam
    if (!checkRateLimit('guardar_' . $userId, 30, 60)) {
        sendJSON(['error' => 'Demasiadas peticiones. Espera un momento.'], 429);
    }
    
    try {
        $conn = getDBConnection();
        
        // Verificar si existe el progreso
        $stmt = $conn->prepare("SELECT id FROM progreso WHERE usuario_id = ?");
        $stmt->execute([$userId]);
        
        if (!$stmt->fetch()) {
            // Crear progreso si no existe
            $stmt = $conn->prepare("INSERT INTO progreso (usuario_id) VALUES (?)");
            $stmt->execute([$userId]);
        }
        
        // Actualizar progreso
        $stmt = $conn->prepare(
            "UPDATE progreso SET 
                dinero = ?,
                dinero_total = ?,
                nivel = ?,
                experiencia = ?,
                fama = ?,
                mejora_guitarra = ?,
                mejora_acordeon = ?,
                mejora_bajo = ?,
                mejora_bateria = ?,
                mejora_teclado = ?,
                mejora_musicos = ?,
                mejora_transporte = ?,
                ultima_actualizacion = NOW()
            WHERE usuario_id = ?"
        );
        
        $stmt->execute([
            $dinero, $dinero_total, $nivel, $experiencia, $fama,
            $mejora_guitarra, $mejora_acordeon, $mejora_bajo,
            $mejora_bateria, $mejora_teclado, $mejora_musicos,
            $mejora_transporte, $userId
        ]);
        
        sendJSON([
            'success' => true,
            'message' => 'Progreso guardado correctamente'
        ]);
        
    } catch (PDOException $e) {
        error_log("Error al guardar progreso: " . $e->getMessage());
        sendJSON(['error' => 'Error al guardar progreso'], 500);
    }
}

else {
    sendJSON(['error' => 'Método no permitido'], 405);
}
?>
