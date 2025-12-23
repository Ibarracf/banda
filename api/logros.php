<?php
// api/logros.php - Manejo de logros y recompensas
error_reporting(E_ALL);
ini_set('display_errors', 0);

$configPath = dirname(__DIR__) . '/config.php';
if (!file_exists($configPath)) {
    header('Content-Type: application/json');
    header('Access-Control-Allow-Origin: *');
    http_response_code(500);
    echo json_encode(['error' => 'Configuración no encontrada']);
    exit();
}

require_once $configPath;

setCorsHeaders();

$method = $_SERVER['REQUEST_METHOD'];
$action = isset($_GET['action']) ? $_GET['action'] : 'listar';

// ==================== LISTAR TODOS LOS LOGROS ====================
if ($method === 'GET' && $action === 'listar') {
    try {
        $conn = getDBConnection();
        
        $stmt = $conn->query(
            "SELECT 
                id,
                codigo,
                nombre,
                descripcion,
                icono,
                requisito_tipo,
                requisito_valor,
                recompensa_dinero,
                recompensa_fama
             FROM logros 
             WHERE activo = TRUE 
             ORDER BY requisito_valor ASC"
        );
        $logros = $stmt->fetchAll();
        
        sendJSON([
            'success' => true,
            'logros' => $logros,
            'total' => count($logros)
        ]);
        
    } catch (PDOException $e) {
        error_log("Error al obtener logros: " . $e->getMessage());
        sendJSON(['error' => 'Error al obtener logros'], 500);
    }
}

// ==================== MIS LOGROS ====================
else if ($method === 'GET' && $action === 'mis_logros') {
    $userId = requireAuth();
    
    try {
        $conn = getDBConnection();
        
        // Obtener logros obtenidos
        $stmt = $conn->prepare(
            "SELECT 
                l.id,
                l.codigo,
                l.nombre,
                l.descripcion,
                l.icono,
                l.recompensa_dinero,
                l.recompensa_fama,
                DATE_FORMAT(lu.fecha_obtencion, '%d/%m/%Y %H:%i') as fecha_obtencion
             FROM logros_usuarios lu
             INNER JOIN logros l ON lu.logro_id = l.id
             WHERE lu.usuario_id = ?
             ORDER BY lu.fecha_obtencion DESC"
        );
        $stmt->execute([$userId]);
        $logrosObtenidos = $stmt->fetchAll();
        
        // Obtener todos los logros para mostrar progreso
        $stmt = $conn->query(
            "SELECT 
                id,
                codigo,
                nombre,
                descripcion,
                icono,
                requisito_tipo,
                requisito_valor,
                recompensa_dinero,
                recompensa_fama
             FROM logros 
             WHERE activo = TRUE"
        );
        $todosLosLogros = $stmt->fetchAll();
        
        // Marcar cuáles ya tiene el usuario
        $logrosObtenidosIds = array_column($logrosObtenidos, 'id');
        foreach ($todosLosLogros as &$logro) {
            $logro['obtenido'] = in_array($logro['id'], $logrosObtenidosIds);
        }
        
        sendJSON([
            'success' => true,
            'logros_obtenidos' => $logrosObtenidos,
            'todos_logros' => $todosLosLogros,
            'total_obtenidos' => count($logrosObtenidos),
            'total_disponibles' => count($todosLosLogros)
        ]);
        
    } catch (PDOException $e) {
        error_log("Error al obtener mis logros: " . $e->getMessage());
        sendJSON(['error' => 'Error al obtener logros'], 500);
    }
}

// ==================== VERIFICAR Y OTORGAR LOGROS ====================
else if ($method === 'POST' && $action === 'verificar') {
    $userId = requireAuth();
    
    try {
        $conn = getDBConnection();
        $conn->beginTransaction();
        
        // Obtener progreso del usuario
        $stmt = $conn->prepare(
            "SELECT 
                p.*,
                COUNT(DISTINCT c.id) as total_colaboraciones,
                (p.mejora_guitarra + p.mejora_acordeon + p.mejora_bajo + 
                 p.mejora_bateria + p.mejora_teclado + p.mejora_musicos + 
                 p.mejora_transporte) as total_mejoras
             FROM progreso p
             LEFT JOIN colaboraciones c ON p.usuario_id = c.usuario_id
             WHERE p.usuario_id = ?
             GROUP BY p.id"
        );
        $stmt->execute([$userId]);
        $progreso = $stmt->fetch();
        
        if (!$progreso) {
            $conn->rollBack();
            sendJSON(['error' => 'Progreso no encontrado'], 404);
        }
        
        // Obtener logros que ya tiene
        $stmt = $conn->prepare(
            "SELECT logro_id FROM logros_usuarios WHERE usuario_id = ?"
        );
        $stmt->execute([$userId]);
        $logrosObtenidos = array_column($stmt->fetchAll(), 'logro_id');
        
        // Obtener todos los logros disponibles
        $stmt = $conn->query(
            "SELECT * FROM logros WHERE activo = TRUE"
        );
        $logrosDisponibles = $stmt->fetchAll();
        
        $logrosNuevos = [];
        $recompensaTotal = [
            'dinero' => 0,
            'fama' => 0
        ];
        
        // Verificar cada logro
        foreach ($logrosDisponibles as $logro) {
            // Si ya tiene el logro, continuar
            if (in_array($logro['id'], $logrosObtenidos)) {
                continue;
            }
            
            $cumpleRequisito = false;
            
            switch ($logro['requisito_tipo']) {
                case 'dinero':
                    $cumpleRequisito = $progreso['dinero_total'] >= $logro['requisito_valor'];
                    break;
                case 'nivel':
                    $cumpleRequisito = $progreso['nivel'] >= $logro['requisito_valor'];
                    break;
                case 'fama':
                    $cumpleRequisito = $progreso['fama'] >= $logro['requisito_valor'];
                    break;
                case 'colaboraciones':
                    $cumpleRequisito = $progreso['total_colaboraciones'] >= $logro['requisito_valor'];
                    break;
                case 'mejoras':
                    $cumpleRequisito = $progreso['total_mejoras'] >= $logro['requisito_valor'];
                    break;
            }
            
            // Si cumple el requisito, otorgar logro
            if ($cumpleRequisito) {
                // Insertar logro
                $stmt = $conn->prepare(
                    "INSERT INTO logros_usuarios (usuario_id, logro_id) VALUES (?, ?)"
                );
                $stmt->execute([$userId, $logro['id']]);
                
                // Acumular recompensas
                $recompensaTotal['dinero'] += $logro['recompensa_dinero'];
                $recompensaTotal['fama'] += $logro['recompensa_fama'];
                
                $logrosNuevos[] = [
                    'id' => $logro['id'],
                    'codigo' => $logro['codigo'],
                    'nombre' => $logro['nombre'],
                    'descripcion' => $logro['descripcion'],
                    'icono' => $logro['icono'],
                    'recompensa_dinero' => $logro['recompensa_dinero'],
                    'recompensa_fama' => $logro['recompensa_fama']
                ];
            }
        }
        
        // Aplicar recompensas al progreso
        if ($recompensaTotal['dinero'] > 0 || $recompensaTotal['fama'] > 0) {
            $stmt = $conn->prepare(
                "UPDATE progreso SET 
                    dinero = dinero + ?,
                    dinero_total = dinero_total + ?,
                    fama = fama + ?
                 WHERE usuario_id = ?"
            );
            $stmt->execute([
                $recompensaTotal['dinero'],
                $recompensaTotal['dinero'],
                $recompensaTotal['fama'],
                $userId
            ]);
        }
        
        $conn->commit();
        
        sendJSON([
            'success' => true,
            'logros_nuevos' => $logrosNuevos,
            'total_nuevos' => count($logrosNuevos),
            'recompensas' => $recompensaTotal
        ]);
        
    } catch (PDOException $e) {
        if ($conn->inTransaction()) {
            $conn->rollBack();
        }
        error_log("Error al verificar logros: " . $e->getMessage());
        sendJSON(['error' => 'Error al verificar logros'], 500);
    }
}

// ==================== DETALLES DE UN LOGRO ====================
else if ($method === 'GET' && $action === 'detalle') {
    $logroId = isset($_GET['id']) ? intval($_GET['id']) : 0;
    
    if ($logroId <= 0) {
        sendJSON(['error' => 'ID de logro inválido'], 400);
    }
    
    try {
        $conn = getDBConnection();
        
        // Obtener información del logro
        $stmt = $conn->prepare(
            "SELECT * FROM logros WHERE id = ? AND activo = TRUE"
        );
        $stmt->execute([$logroId]);
        $logro = $stmt->fetch();
        
        if (!$logro) {
            sendJSON(['error' => 'Logro no encontrado'], 404);
        }
        
        // Obtener estadísticas: cuántos usuarios lo han obtenido
        $stmt = $conn->prepare(
            "SELECT COUNT(*) as total FROM logros_usuarios WHERE logro_id = ?"
        );
        $stmt->execute([$logroId]);
        $totalObtenido = $stmt->fetch()['total'];
        
        // Total de usuarios activos
        $stmt = $conn->query(
            "SELECT COUNT(*) as total FROM usuarios WHERE activo = TRUE"
        );
        $totalUsuarios = $stmt->fetch()['total'];
        
        $porcentaje = $totalUsuarios > 0 ? round(($totalObtenido / $totalUsuarios) * 100, 2) : 0;
        
        sendJSON([
            'success' => true,
            'logro' => $logro,
            'estadisticas' => [
                'total_obtenido' => (int)$totalObtenido,
                'porcentaje' => $porcentaje
            ]
        ]);
        
    } catch (PDOException $e) {
        error_log("Error al obtener detalle del logro: " . $e->getMessage());
        sendJSON(['error' => 'Error al obtener logro'], 500);
    }
}

else {
    sendJSON(['error' => 'Acción no válida'], 400);
}
?>