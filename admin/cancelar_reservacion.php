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
if (!isset($_POST['id_reservacion']) || empty($_POST['id_reservacion']) || !isset($_POST['motivo_cancelacion']) || empty($_POST['motivo_cancelacion'])) {
    $_SESSION['error'] = 'Datos incompletos. Se requiere ID de reservación y motivo de cancelación';
    header('Location: reservaciones.php');
    exit();
}

// Incluir archivo de conexión a la base de datos
require_once '../config/database.php';

// Obtener los datos del formulario
$id_reservacion = $_POST['id_reservacion'];
$motivo_cancelacion = $_POST['motivo_cancelacion'];

// Verificar que la reservación exista y esté aprobada
$sql = "SELECT * FROM reservaciones WHERE id = ? AND estado = 'aprobada'";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $id_reservacion);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error'] = 'La reservación no existe o no está aprobada';
    header('Location: reservaciones.php');
    exit();
}

// Obtener datos de la reservación
$reservacion = $result->fetch_assoc();
$id_usuario = $reservacion['id_usuario'];
$id_espacio = $reservacion['id_espacio'];
$fecha_inicio = $reservacion['fecha_inicio'];

// Actualizar el estado de la reservación a 'cancelada' y guardar el motivo
$sql = "UPDATE reservaciones SET estado = 'cancelada', motivo_cancelacion = ? WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param('si', $motivo_cancelacion, $id_reservacion);

if ($stmt->execute()) {
    // Crear notificación para el usuario
    $sql = "SELECT nombre FROM espacios WHERE id = ?";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('i', $id_espacio);
    $stmt->execute();
    $result = $stmt->get_result();
    $espacio = $result->fetch_assoc();
    
    $mensaje = "Tu reservación aprobada para {$espacio['nombre']} el día {$fecha_inicio} ha sido cancelada por un administrador. Motivo: {$motivo_cancelacion}";
    $fecha_actual = date('Y-m-d H:i:s');
    
    $sql = "INSERT INTO notificaciones (id_usuario, mensaje, fecha, leida) VALUES (?, ?, ?, 0)";
    $stmt = $conn->prepare($sql);
    $stmt->bind_param('iss', $id_usuario, $mensaje, $fecha_actual);
    $stmt->execute();
    
    $_SESSION['success'] = 'Reservación cancelada correctamente';
} else {
    $_SESSION['error'] = 'Error al cancelar la reservación: ' . $conn->error;
}

// Redireccionar a la página de reservaciones
header('Location: reservaciones.php');
exit();
?>