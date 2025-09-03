<?php
/**
 * API para obtener eventos del calendario de reservaciones
 * 
 * Este archivo devuelve las reservaciones en formato JSON compatible con FullCalendar
 * para mostrar en el calendario del panel de administración.
 */

// Iniciar sesión y conectar a la base de datos
// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../config/session_config.php';
session_start();
require_once '../config/database.php';

// Verificar si el usuario es administrador
if (!isset($_SESSION['usuario_id']) || !isset($_SESSION['usuario_tipo']) || $_SESSION['usuario_tipo'] != 'admin') {
    header('Content-Type: application/json');
    echo json_encode(['error' => 'No autorizado']);
    exit;
}

// Obtener parámetros del calendario
$start = isset($_GET['start']) ? $_GET['start'] : null;
$end = isset($_GET['end']) ? $_GET['end'] : null;
$espacio_id = isset($_GET['espacio_id']) ? intval($_GET['espacio_id']) : null;

// Construir consulta SQL
$sql = "SELECT r.id, r.fecha_inicio, r.fecha_fin, r.estado, r.objetivo, r.num_asistentes,
               e.nombre as espacio_nombre, e.ubicacion,
               CASE 
                   WHEN r.usuario_interno_id IS NOT NULL THEN ui.nombre
                   WHEN r.usuario_externo_id IS NOT NULL THEN ue.nombre
                   ELSE 'Usuario desconocido'
               END as solicitante_nombre,
               CASE 
                   WHEN r.usuario_interno_id IS NOT NULL THEN ui.apellidos
                   WHEN r.usuario_externo_id IS NOT NULL THEN ue.apellidos
                   ELSE ''
               END as solicitante_apellidos
        FROM reservaciones r
        JOIN espacios e ON r.espacio_id = e.id
        LEFT JOIN usuarios_internos ui ON r.usuario_interno_id = ui.id
        LEFT JOIN usuarios_externos ue ON r.usuario_externo_id = ue.id
        WHERE r.estado IN ('pendiente', 'aprobada')";

$params = [];
$types = '';

// Filtrar por fechas si se proporcionan
if ($start && $end) {
    $sql .= " AND r.fecha_inicio >= ? AND r.fecha_fin <= ?";
    $params[] = $start;
    $params[] = $end;
    $types .= 'ss';
}

// Filtrar por espacio si se proporciona
if ($espacio_id) {
    $sql .= " AND r.espacio_id = ?";
    $params[] = $espacio_id;
    $types .= 'i';
}

$sql .= " ORDER BY r.fecha_inicio ASC";

// Preparar y ejecutar consulta
$stmt = $conn->prepare($sql);
if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}
$stmt->execute();
$result = $stmt->get_result();

$eventos = [];

while ($row = $result->fetch_assoc()) {
    // Determinar color según el estado
    $color = '';
    switch ($row['estado']) {
        case 'pendiente':
            $color = '#ffc107'; // Amarillo
            break;
        case 'aprobada':
            $color = '#28a745'; // Verde
            break;
        case 'rechazada':
            $color = '#dc3545'; // Rojo
            break;
        case 'cancelada':
            $color = '#6c757d'; // Gris
            break;
        default:
            $color = '#007bff'; // Azul
    }
    
    // Crear evento para FullCalendar
    $evento = [
        'id' => $row['id'],
        'title' => $row['espacio_nombre'] . ' - ' . $row['solicitante_nombre'] . ' ' . $row['solicitante_apellidos'],
        'start' => $row['fecha_inicio'],
        'end' => $row['fecha_fin'],
        'backgroundColor' => $color,
        'borderColor' => $color,
        'textColor' => '#ffffff',
        'extendedProps' => [
            'espacio' => $row['espacio_nombre'],
            'ubicacion' => $row['ubicacion'],
            'solicitante' => $row['solicitante_nombre'] . ' ' . $row['solicitante_apellidos'],
            'objetivo' => $row['objetivo'],
            'asistentes' => $row['num_asistentes'],
            'estado' => $row['estado'],
            'reservacion_id' => $row['id']
        ]
    ];
    
    $eventos[] = $evento;
}

// Devolver eventos en formato JSON
header('Content-Type: application/json');
echo json_encode($eventos);
?>