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

// Verificar que se hayan enviado los datos necesarios
if (!isset($_POST['id_reservacion']) || empty($_POST['id_reservacion']) || !isset($_POST['motivo_rechazo']) || empty($_POST['motivo_rechazo'])) {
    $_SESSION['error'] = 'Datos incompletos. Se requiere ID de reservación y motivo de rechazo';
    header('Location: reservaciones.php');
    exit();
}

// Incluir archivo de conexión a la base de datos
require_once '../config/database.php';

// Obtener los datos del formulario
$id_reservacion = $_POST['id_reservacion'];
$motivo_rechazo = $_POST['motivo_rechazo'];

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

// Actualizar el estado de la reservación a 'rechazada' y guardar el motivo
$sql = "UPDATE reservaciones SET estado = 'rechazada', motivo_rechazo = ? WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param('si', $motivo_rechazo, $id_reservacion);

if ($stmt->execute()) {
    // Crear notificación para el usuario
    $sql = "SELECT nombre FROM espacios WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $espacio_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $espacio = $result->fetch_assoc();
    
    $fecha_formateada = (new DateTime($fecha_inicio))->format('d/m/Y');
    $mensaje = "Tu reservación para {$espacio['nombre']} el día {$fecha_formateada} ha sido rechazada. Motivo: {$motivo_rechazo}";
    $fecha_actual = date('Y-m-d H:i:s');
    
    // Determinar a qué usuario enviar la notificación según el tipo
    $id_usuario = ($usuario_tipo == 'institucional') ? $usuario_interno_id : $usuario_externo_id;
    
    $sql = "INSERT INTO notificaciones (" . ($usuario_tipo == 'institucional' ? 'usuario_interno_id' : 'usuario_externo_id') . ", tipo, mensaje, leido, fecha_creacion) VALUES (?, 'sistema', ?, 0, ?)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('iss', $id_usuario, $mensaje, $fecha_actual);
    $stmt->execute();
    
    $_SESSION['success'] = 'Reservación rechazada correctamente';
} else {
    $_SESSION['error'] = 'Error al rechazar la reservación: ' . $conn->error;
}

// Redireccionar a la página de reservaciones
header('Location: reservaciones.php');
exit();
?>