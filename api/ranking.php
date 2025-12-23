<?php
// api/ranking.php - Ranking global y estadísticas
require_once '../config.php';

setCorsHeaders();

$method = $_SERVER['REQUEST_METHOD'];
$action = isset($_GET['action']) ? $_GET['action'] : 'global';

// ==================== RANKING GLOBAL ====================
if ($method === 'GET' && $action === 'global') {
    $limite = isset($_GET['limite']) ? intval($_GET['limite']) : 100;
    $limite = min($limite, 500); // Máximo 500
    
    try {
        $conn = getDBConnection();
        
        $stmt = $conn->prepare(
            "SELECT 
                u.nombre_banda,
                p.dinero_total,
                p.nivel,
                p.fama,
                COUNT(DISTINCT c.id) as total_colaboraciones,
                DATE_FORMAT(p.ultima_actualizacion, '%d/%m/%Y') as ultima_actualizacion,
                @rank := @rank + 1 as posicion
            FROM progreso p
            INNER JOIN usuarios u ON p.usuario_id = u.id
            LEFT JOIN colaboraciones c ON p.usuario_id = c.usuario_id
            CROSS JOIN (SELECT @rank := 0) r
            GROUP BY u.id, u.nombre_banda, p.dinero_total, p.nivel, p.fama, p.ultima_actualizacion
            ORDER BY p.dinero_total DESC
            LIMIT ?"
        );
        $stmt->execute([$limite]);
        $ranking = $stmt->fetchAll();
        
        sendJSON([
            'success' => true,
            'ranking' => $ranking,
            'total' => count($ranking)
        ]);
        
    } catch (PDOException $e) {
        error_log("Error al obtener ranking: " . $e->getMessage());
        sendJSON(['error' => 'Error al obtener ranking'], 500);
    }
}

// ==================== RANKING POR NIVEL ====================
else if ($method === 'GET' && $action === 'nivel') {
    $limite = isset($_GET['limite']) ? intval($_GET['limite']) : 50;
    $limite = min($limite, 500);
    
    try {
        $conn = getDBConnection();
        
        $stmt = $conn->prepare(
            "SELECT 
                u.nombre_banda,
                p.nivel,
                p.experiencia,
                p.dinero_total,
                p.fama,
                @rank := @rank + 1 as posicion
            FROM progreso p
            INNER JOIN usuarios u ON p.usuario_id = u.id
            CROSS JOIN (SELECT @rank := 0) r
            ORDER BY p.nivel DESC, p.experiencia DESC
            LIMIT ?"
        );
        $stmt->execute([$limite]);
        $ranking = $stmt->fetchAll();
        
        sendJSON([
            'success' => true,
            'ranking' => $ranking,
            'total' => count($ranking)
        ]);
        
    } catch (PDOException $e) {
        error_log("Error al obtener ranking por nivel: " . $e->getMessage());
        sendJSON(['error' => 'Error al obtener ranking'], 500);
    }
}

// ==================== RANKING POR FAMA ====================
else if ($method === 'GET' && $action === 'fama') {
    $limite = isset($_GET['limite']) ? intval($_GET['limite']) : 50;
    $limite = min($limite, 500);
    
    try {
        $conn = getDBConnection();
        
        $stmt = $conn->prepare(
            "SELECT 
                u.nombre_banda,
                p.fama,
                p.nivel,
                COUNT(DISTINCT c.id) as total_colaboraciones,
                @rank := @rank + 1 as posicion
            FROM progreso p
            INNER JOIN usuarios u ON p.usuario_id = u.id
            LEFT JOIN colaboraciones c ON p.usuario_id = c.usuario_id
            CROSS JOIN (SELECT @rank := 0) r
            GROUP BY u.id, u.nombre_banda, p.fama, p.nivel
            ORDER BY p.fama DESC
            LIMIT ?"
        );
        $stmt->execute([$limite]);
        $ranking = $stmt->fetchAll();
        
        sendJSON([
            'success' => true,
            'ranking' => $ranking,
            'total' => count($ranking)
        ]);
        
    } catch (PDOException $e) {
        error_log("Error al obtener ranking por fama: " . $e->getMessage());
        sendJSON(['error' => 'Error al obtener ranking'], 500);
    }
}

// ==================== MI POSICIÓN ====================
else if ($method === 'GET' && $action === 'mi_posicion') {
    $userId = requireAuth();
    
    try {
        $conn = getDBConnection();
        
        // Obtener posición en ranking de dinero
        $stmt = $conn->prepare(
            "SELECT COUNT(*) + 1 as posicion
             FROM progreso
             WHERE dinero_total > (
                 SELECT dinero_total FROM progreso WHERE usuario_id = ?
             )"
        );
        $stmt->execute([$userId]);
        $posicionDinero = $stmt->fetch()['posicion'];
        
        // Obtener posición en ranking de nivel
        $stmt = $conn->prepare(
            "SELECT COUNT(*) + 1 as posicion
             FROM progreso
             WHERE nivel > (SELECT nivel FROM progreso WHERE usuario_id = ?)
             OR (nivel = (SELECT nivel FROM progreso WHERE usuario_id = ?) 
                 AND experiencia > (SELECT experiencia FROM progreso WHERE usuario_id = ?))"
        );
        $stmt->execute([$userId, $userId, $userId]);
        $posicionNivel = $stmt->fetch()['posicion'];
        
        // Obtener mis datos
        $stmt = $conn->prepare(
            "SELECT 
                u.nombre_banda,
                p.dinero_total,
                p.nivel,
                p.fama,
                COUNT(DISTINCT c.id) as total_colaboraciones
             FROM progreso p
             INNER JOIN usuarios u ON p.usuario_id = u.id
             LEFT JOIN colaboraciones c ON p.usuario_id = c.usuario_id
             WHERE u.id = ?
             GROUP BY u.id, u.nombre_banda, p.dinero_total, p.nivel, p.fama"
        );
        $stmt->execute([$userId]);
        $misDatos = $stmt->fetch();
        
        sendJSON([
            'success' => true,
            'posicion_dinero' => $posicionDinero,
            'posicion_nivel' => $posicionNivel,
            'mis_datos' => $misDatos
        ]);
        
    } catch (PDOException $e) {
        error_log("Error al obtener mi posición: " . $e->getMessage());
        sendJSON(['error' => 'Error al obtener posición'], 500);
    }
}

// ==================== ESTADÍSTICAS GENERALES ====================
else if ($method === 'GET' && $action === 'estadisticas') {
    try {
        $conn = getDBConnection();
        
        $stmt = $conn->query(
            "SELECT 
                COUNT(DISTINCT p.usuario_id) as total_jugadores,
                ROUND(AVG(p.nivel), 2) as nivel_promedio,
                MAX(p.dinero_total) as mayor_dinero,
                SUM(p.dinero_total) as dinero_total_generado,
                COUNT(DISTINCT c.id) as total_colaboraciones,
                MAX(p.nivel) as nivel_maximo,
                MAX(p.fama) as fama_maxima,
                (SELECT nombre_banda FROM usuarios u 
                 INNER JOIN progreso p2 ON u.id = p2.usuario_id 
                 ORDER BY p2.dinero_total DESC LIMIT 1) as banda_top,
                (SELECT COUNT(*) FROM usuarios 
                 WHERE DATE(fecha_creacion) = CURDATE()) as jugadores_nuevos_hoy
            FROM progreso p
            LEFT JOIN colaboraciones c ON p.usuario_id = c.usuario_id"
        );
        $stats = $stmt->fetch();
        
        // Top 5 colaboraciones más populares
        $stmt = $conn->query(
            "SELECT 
                artista_nombre,
                COUNT(*) as total_colaboraciones,
                SUM(bonus) as dinero_generado
             FROM colaboraciones
             GROUP BY artista_nombre
             ORDER BY total_colaboraciones DESC
             LIMIT 5"
        );
        $topColaboraciones = $stmt->fetchAll();
        
        sendJSON([
            'success' => true,
            'estadisticas' => $stats,
            'top_colaboraciones' => $topColaboraciones
        ]);
        
    } catch (PDOException $e) {
        error_log("Error al obtener estadísticas: " . $e->getMessage());
        sendJSON(['error' => 'Error al obtener estadísticas'], 500);
    }
}

else {
    sendJSON(['error' => 'Acción no válida'], 400);
}
?>
