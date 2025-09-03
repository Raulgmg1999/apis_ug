<?php
// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../config/session_config.php';
session_start();
require_once '../config/database.php';

// Verificar que el usuario esté autenticado y sea administrador
if (!isset($_SESSION['usuario_id']) || !isset($_SESSION['usuario_tipo']) || 
    $_SESSION['usuario_tipo'] !== 'admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Acceso denegado']);
    exit;
}

try {
    // Construir la consulta base
    $sql = "SELECT h.*, e.nombre as espacio_nombre 
            FROM horarios_disponibles h 
            INNER JOIN espacios e ON h.espacio_id = e.id 
            WHERE 1=1";
    
    $params = [];
    $types = "";
    
    // Filtrar por espacio si se especifica
    if (isset($_GET['espacio_id']) && !empty($_GET['espacio_id'])) {
        $sql .= " AND h.espacio_id = ?";
        $params[] = $_GET['espacio_id'];
        $types .= "i";
    }
    
    // Filtrar por estado activo si se especifica
    if (isset($_GET['activo']) && $_GET['activo'] !== '') {
        $sql .= " AND h.activo = ?";
        $params[] = (int)$_GET['activo'];
        $types .= "i";
    }
    
    // Ordenar por espacio y hora
    $sql .= " ORDER BY e.nombre, h.hora_inicio";
    
    // Preparar y ejecutar la consulta
    $stmt = $conn->prepare($sql);
    
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    
    $stmt->execute();
    $result = $stmt->get_result();
    
    $horarios = [];
    while ($row = $result->fetch_assoc()) {
        $horarios[] = $row;
    }
    
    // Devolver respuesta JSON
    header('Content-Type: application/json');
    echo json_encode([
        'success' => true,
        'horarios' => $horarios,
        'total' => count($horarios)
    ]);
    
} catch (Exception $e) {
    error_log("Error en get_horarios_disponibles.php: " . $e->getMessage());
    
    header('Content-Type: application/json');
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Error interno del servidor',
        'error' => $e->getMessage()
    ]);
}

$conn->close();
?>