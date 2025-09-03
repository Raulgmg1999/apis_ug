<?php
// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../config/session_config.php';
// Iniciar sesión
session_start();

// Verificar si el usuario ha iniciado sesión y es administrador
if (!isset($_SESSION['usuario_id']) || !isset($_SESSION['usuario_tipo']) || $_SESSION['usuario_tipo'] != 'admin') {
    header('Location: ../login.php');
    exit();
}

// Verificar que se haya enviado el formulario por POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: reservaciones.php');
    exit();
}

// Verificar que se haya enviado el ID de la reservación
if (!isset($_POST['id_reservacion']) || empty($_POST['id_reservacion'])) {
    $_SESSION['error'] = 'ID de reservación no válido';
    header('Location: reservaciones.php');
    exit();
}

// Incluir archivo de conexión a la base de datos
require_once '../config/database.php';

// Obtener el ID de la reservación
$id_reservacion = $_POST['id_reservacion'];

// Verificar que la reservación exista y esté pendiente
$sql = "SELECT * FROM reservaciones WHERE id = ? AND estado = 'pendiente'";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $id_reservacion);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error'] = 'La reservación no existe o no está pendiente';
    header('Location: reservaciones.php');
    exit();
}

// Obtener datos de la reservación
$reservacion = $result->fetch_assoc();
$usuario_interno_id = $reservacion['usuario_interno_id'];
$usuario_externo_id = $reservacion['usuario_externo_id'];
$usuario_tipo = $reservacion['usuario_tipo'];
$espacio_id = $reservacion['espacio_id'];
$fecha_inicio = $reservacion['fecha_inicio'];
$fecha_fin = $reservacion['fecha_fin'];

// Verificar que no haya otra reservación aprobada para el mismo espacio y horario
$sql = "SELECT * FROM reservaciones 
        WHERE espacio_id = ? 
        AND estado = 'aprobada' 
        AND id != ? 
        AND (
            (fecha_inicio <= ? AND fecha_fin > ?) OR
            (fecha_inicio < ? AND fecha_fin >= ?) OR
            (fecha_inicio >= ? AND fecha_fin <= ?)
        )";
$stmt = $conn->prepare($sql);
$stmt->bind_param('iissssss', $espacio_id, $id_reservacion, $fecha_fin, $fecha_inicio, $fecha_fin, $fecha_inicio, $fecha_inicio, $fecha_fin);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $_SESSION['error'] = 'Ya existe una reservación aprobada para este espacio y horario';
    header('Location: reservaciones.php');
    exit();
}

// Actualizar el estado de la reservación a 'aprobada'
$sql = "UPDATE reservaciones SET estado = 'aprobada' WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $id_reservacion);

if ($stmt->execute()) {
    // Crear notificación para el usuario
    $sql = "SELECT nombre FROM espacios WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $espacio_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $espacio = $result->fetch_assoc();
    
    $fecha_formateada = (new DateTime($fecha_inicio))->format('d/m/Y');
    $mensaje = "Tu reservación para {$espacio['nombre']} el día {$fecha_formateada} ha sido aprobada.";
    $fecha_actual = date('Y-m-d H:i:s');
    
    // Determinar a qué usuario enviar la notificación según el tipo
    $id_usuario = ($usuario_tipo == 'institucional') ? $usuario_interno_id : $usuario_externo_id;
    
    $sql = "INSERT INTO notificaciones (" . ($usuario_tipo == 'institucional' ? 'usuario_interno_id' : 'usuario_externo_id') . ", tipo, mensaje, leido, fecha_creacion) VALUES (?, 'sistema', ?, 0, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('iss', $id_usuario, $mensaje, $fecha_actual);
    $stmt->execute();
    
    $_SESSION['success'] = 'Reservación aprobada correctamente';
} else {
    $_SESSION['error'] = 'Error al aprobar la reservación: ' . $conn->error;
}

// Redireccionar a la página de reservaciones
header('Location: reservaciones.php');
exit();
?>