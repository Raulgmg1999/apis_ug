<?php
/**
 * API para obtener detalles de una reservación
 * 
 * Este archivo devuelve los detalles de una reservación específica en formato JSON
 * para ser mostrados en el modal de detalles.
 */

// Iniciar sesión y conectar a la base de datos
// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../config/session_config.php';
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/database.php';

// Verificar si el usuario está logueado y es administrador
if (!isset($_SESSION['usuario_id']) || !isset($_SESSION['usuario_tipo']) || $_SESSION['usuario_tipo'] != 'admin') {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'No autorizado']);
    exit;
}

// Obtener ID de la reservación
$id = isset($_GET['id']) ? intval($_GET['id']) : 0;

// Validar ID
if ($id <= 0) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'ID de reservación inválido']);
    exit;
}

// Preparar consulta SQL
$sql = "SELECT r.*, e.nombre as espacio_nombre, e.ubicacion as espacio_ubicacion, e.capacidad as espacio_capacidad
        FROM reservaciones r 
        JOIN espacios e ON r.espacio_id = e.id 
        WHERE r.id = ?";

$stmt = $conn->prepare($sql);
$stmt->bind_param("i", $id);
$stmt->execute();
$result = $stmt->get_result();

// Verificar si se encontró la reservación
if ($result && $result->num_rows > 0) {
    $reservacion = $result->fetch_assoc();
    
    // Formatear fechas para mejor visualización
    $fecha_inicio = new DateTime($reservacion['fecha_inicio']);
    $fecha_fin = new DateTime($reservacion['fecha_fin']);
    
    // Preparar respuesta
    $response = [
        'success' => true,
        'reservacion' => [
            'id' => $reservacion['id'],
            'nombre_espacio' => $reservacion['espacio_nombre'],
            'ubicacion' => $reservacion['espacio_ubicacion'],
            'capacidad' => $reservacion['espacio_capacidad'],
            'nombre' => $reservacion['nombre'],
            'apellidos' => $reservacion['apellidos'],
            'correo' => $reservacion['email'],
            'telefono' => $reservacion['telefono'],
            'objetivo' => $reservacion['objetivo'],
            'num_asistentes' => $reservacion['num_asistentes'],
            'fecha_inicio' => $fecha_inicio->format('Y-m-d'),
            'fecha_fin' => $fecha_fin->format('Y-m-d'),
            'hora_inicio' => $fecha_inicio->format('H:i:s'),
            'hora_fin' => $fecha_fin->format('H:i:s'),
            'estado' => $reservacion['estado'],
            'motivo_rechazo' => $reservacion['motivo_rechazo'],
            'motivo_cancelacion' => isset($reservacion['motivo_cancelacion']) ? $reservacion['motivo_cancelacion'] : null,
            'fecha_solicitud' => (new DateTime($reservacion['fecha_solicitud']))->format('d/m/Y H:i')
        ]
    ];
} else {
    // No se encontró la reservación
    $response = [
        'success' => false,
        'message' => 'No se encontró la reservación'
    ];
}

// Devolver respuesta en formato JSON
header('Content-Type: application/json');
echo json_encode($response);
?>