<?php
// api/colaboraciones.php - Manejo de colaboraciones con artistas
require_once '../config.php';

setCorsHeaders();

$method = $_SERVER['REQUEST_METHOD'];
$userId = requireAuth();

// ==================== OBTENER COLABORACIONES ====================
if ($method === 'GET') {
    try {
        $conn = getDBConnection();
        
        $stmt = $conn->prepare(
            "SELECT 
                id,
                artista_nombre,
                categoria,
                bonus,
                DATE_FORMAT(fecha, '%d/%m/%Y %H:%i') as fecha_formateada
             FROM colaboraciones 
             WHERE usuario_id = ? 
             ORDER BY fecha DESC"
        );
        $stmt->execute([$userId]);
        $colaboraciones = $stmt->fetchAll();
        
        sendJSON([
            'success' => true,
            'colaboraciones' => $colaboraciones,
            'total' => count($colaboraciones)
        ]);
        
    } catch (PDOException $e) {
        error_log("Error al obtener colaboraciones: " . $e->getMessage());
        sendJSON(['error' => 'Error al obtener colaboraciones'], 500);
    }
}

// ==================== REGISTRAR COLABORACIÓN ====================
else if ($method === 'POST') {
    $data = getRequestBody();
    
    $artista_nombre = isset($data['artista_nombre']) ? sanitize($data['artista_nombre']) : '';
    $categoria = isset($data['categoria']) ? sanitize($data['categoria']) : '';
    $bonus = isset($data['bonus']) ? floatval($data['bonus']) : 0;
    
    // Validaciones
    if (empty($artista_nombre) || empty($categoria)) {
        sendJSON(['error' => 'Datos incompletos'], 400);
    }
    
    $categorias_validas = ['norteno', 'banda', 'corridos', 'solistas'];
    if (!in_array($categoria, $categorias_validas)) {
        sendJSON(['error' => 'Categoría inválida'], 400);
    }
    
    if ($bonus <= 0) {
        sendJSON(['error' => 'Bonus inválido'], 400);
    }
    
    try {
        $conn = getDBConnection();
        
        // Verificar si ya existe esta colaboración
        $stmt = $conn->prepare(
            "SELECT id FROM colaboraciones WHERE usuario_id = ? AND artista_nombre = ?"
        );
        $stmt->execute([$userId, $artista_nombre]);
        
        if ($stmt->fetch()) {
            sendJSON(['error' => 'Ya colaboraste con este artista'], 400);
        }
        
        // Registrar colaboración
        $stmt = $conn->prepare(
            "INSERT INTO colaboraciones (usuario_id, artista_nombre, categoria, bonus) 
             VALUES (?, ?, ?, ?)"
        );
        $stmt->execute([$userId, $artista_nombre, $categoria, $bonus]);
        
        $colaboracionId = $conn->lastInsertId();
        
        // Actualizar dinero del usuario
        $stmt = $conn->prepare(
            "UPDATE progreso SET 
                dinero = dinero + ?,
                dinero_total = dinero_total + ?
             WHERE usuario_id = ?"
        );
        $stmt->execute([$bonus, $bonus, $userId]);
        
        sendJSON([
            'success' => true,
            'message' => 'Colaboración registrada',
            'colaboracion_id' => $colaboracionId,
            'bonus' => $bonus
        ], 201);
        
    } catch (PDOException $e) {
        error_log("Error al registrar colaboración: " . $e->getMessage());
        sendJSON(['error' => 'Error al registrar colaboración'], 500);
    }
}

// ==================== ELIMINAR COLABORACIÓN (opcional) ====================
else if ($method === 'DELETE') {
    $colaboracionId = isset($_GET['id']) ? intval($_GET['id']) : 0;
    
    if ($colaboracionId <= 0) {
        sendJSON(['error' => 'ID inválido'], 400);
    }
    
    try {
        $conn = getDBConnection();
        
        // Verificar que la colaboración pertenece al usuario
        $stmt = $conn->prepare(
            "SELECT id FROM colaboraciones WHERE id = ? AND usuario_id = ?"
        );
        $stmt->execute([$colaboracionId, $userId]);
        
        if (!$stmt->fetch()) {
            sendJSON(['error' => 'Colaboración no encontrada'], 404);
        }
        
        // Eliminar colaboración
        $stmt = $conn->prepare("DELETE FROM colaboraciones WHERE id = ?");
        $stmt->execute([$colaboracionId]);
        
        sendJSON([
            'success' => true,
            'message' => 'Colaboración eliminada'
        ]);
        
    } catch (PDOException $e) {
        error_log("Error al eliminar colaboración: " . $e->getMessage());
        sendJSON(['error' => 'Error al eliminar colaboración'], 500);
    }
}

else {
    sendJSON(['error' => 'Método no permitido'], 405);
}
?>
