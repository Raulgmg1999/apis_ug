<?php
/**
 * Configuración de conexión a la base de datos
 * Ecosistema VIDA UG - Universidad de Guanajuato
 */

// Configuración de la base de datos
$host = 'localhost';
$usuario = 'root';
$clave = '';
$bd = 'ecosistema_vida_ug';

// Crear conexión
$conn = new mysqli($host, $usuario, $clave, $bd);

// Verificar conexión
if ($conn->connect_error) {
    error_log("Error de conexión a la base de datos: " . $conn->connect_error);
    die("Error de conexión: " . $conn->connect_error);
}

// Establecer conjunto de caracteres UTF-8MB4 para compatibilidad completa
$conn->set_charset("utf8mb4");

// Crear conexión PDO para compatibilidad con el nuevo sistema de permisos
try {
    $dsn = "mysql:host=$host;dbname=$bd;charset=utf8mb4";
    $pdo = new PDO($dsn, $usuario, $clave, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false
    ]);
} catch (PDOException $e) {
    error_log("Error de conexión PDO: " . $e->getMessage());
    die("Error de conexión PDO: " . $e->getMessage());
}

// Nota: La base de datos debe estar previamente creada.
// Para crear la estructura inicial, usar el archivo SQL correspondiente.
?>