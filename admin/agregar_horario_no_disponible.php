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
if (!isset($_POST['id_espacio']) || empty($_POST['id_espacio']) || 
    !isset($_POST['fecha_inicio']) || empty($_POST['fecha_inicio']) || 
    !isset($_POST['hora_inicio']) || empty($_POST['hora_inicio']) || 
    !isset($_POST['fecha_fin']) || empty($_POST['fecha_fin']) || 
    !isset($_POST['hora_fin']) || empty($_POST['hora_fin']) || 
    !isset($_POST['motivo']) || empty($_POST['motivo'])) {
    
    $_SESSION['error'] = 'Todos los campos son obligatorios';
    header('Location: reservaciones.php');
    exit();
}

// Incluir archivo de conexión a la base de datos
require_once '../config/database.php';

// Obtener los datos del formulario
$id_espacio = $_POST['id_espacio'];
$fecha_inicio = $_POST['fecha_inicio'];
$hora_inicio = $_POST['hora_inicio'];
$fecha_fin = $_POST['fecha_fin'];
$hora_fin = $_POST['hora_fin'];
$motivo = $_POST['motivo'];

// Validar fechas y horas
$fecha_hora_inicio = new DateTime($fecha_inicio . ' ' . $hora_inicio);
$fecha_hora_fin = new DateTime($fecha_fin . ' ' . $hora_fin);
$ahora = new DateTime();

// Validar que las horas no sean iguales cuando es la misma fecha
if ($fecha_inicio === $fecha_fin && $hora_inicio === $hora_fin) {
    $_SESSION['error'] = 'La hora de inicio y la hora de fin no pueden ser iguales. Debe seleccionar un rango de tiempo válido.';
    header('Location: reservaciones.php');
    exit();
}

if ($fecha_hora_inicio >= $fecha_hora_fin) {
    $_SESSION['error'] = 'La fecha y hora de inicio debe ser anterior a la fecha y hora de fin';
    header('Location: reservaciones.php');
    exit();
}

if ($fecha_hora_inicio < $ahora) {
    $_SESSION['error'] = 'No se pueden agregar horarios no disponibles en fechas pasadas';
    header('Location: reservaciones.php');
    exit();
}

// Verificar que no haya reservaciones aprobadas para ese horario
$fecha_inicio_completa = $fecha_inicio . ' ' . $hora_inicio . ':00';
$fecha_fin_completa = $fecha_fin . ' ' . $hora_fin . ':00';

$sql = "SELECT * FROM reservaciones 
        WHERE espacio_id = ? 
        AND estado = 'aprobada' 
        AND (
            (fecha_inicio <= ? AND fecha_fin > ?) OR
            (fecha_inicio < ? AND fecha_fin >= ?) OR
            (fecha_inicio >= ? AND fecha_fin <= ?)
        )";
$stmt = $conn->prepare($sql);
$stmt->bind_param('issssss', $id_espacio, $fecha_fin_completa, $fecha_inicio_completa, $fecha_fin_completa, $fecha_inicio_completa, $fecha_inicio_completa, $fecha_fin_completa);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows > 0) {
    $_SESSION['error'] = 'Ya existen reservaciones aprobadas para este espacio y horario';
    header('Location: reservaciones.php');
    exit();
}

// Insertar el horario no disponible
$fecha_actual = date('Y-m-d H:i:s');
$sql = "INSERT INTO horarios_no_disponibles (espacio_id, fecha_inicio, fecha_fin, motivo, fecha_creacion) 
        VALUES (?, ?, ?, ?, ?)";
$stmt = $conn->prepare($sql);
$stmt->bind_param('issss', $id_espacio, $fecha_inicio_completa, $fecha_fin_completa, $motivo, $fecha_actual);

if ($stmt->execute()) {
    $_SESSION['success'] = 'Horario no disponible agregado correctamente';
} else {
    $_SESSION['error'] = 'Error al agregar el horario no disponible: ' . $conn->error;
}

// Redireccionar a la página de reservaciones
header('Location: reservaciones.php');
exit();
?>