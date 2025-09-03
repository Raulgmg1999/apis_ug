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

// Verificar que se haya enviado el ID del horario no disponible
if (!isset($_POST['id_horario']) || empty($_POST['id_horario'])) {
    $_SESSION['error'] = 'ID de horario no disponible no válido';
    header('Location: reservaciones.php');
    exit();
}

// Incluir archivo de conexión a la base de datos
require_once '../config/database.php';

// Obtener el ID del horario no disponible
$id_horario = $_POST['id_horario'];

// Verificar que el horario no disponible exista
$sql = "SELECT * FROM horarios_no_disponibles WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $id_horario);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    $_SESSION['error'] = 'El horario no disponible no existe';
    header('Location: reservaciones.php');
    exit();
}

// Eliminar el horario no disponible
$sql = "DELETE FROM horarios_no_disponibles WHERE id = ?";
$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $id_horario);

if ($stmt->execute()) {
    $_SESSION['success'] = 'Horario no disponible eliminado correctamente';
} else {
    $_SESSION['error'] = 'Error al eliminar el horario no disponible: ' . $conn->error;
}

// Redireccionar a la página de reservaciones
header('Location: reservaciones.php');
exit();
?>