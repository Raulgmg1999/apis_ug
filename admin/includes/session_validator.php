<?php
/**
 * Validador de sesiones mejorado para el panel de administración
 * Maneja errores de conexión y evita redirecciones innecesarias
 */

/**
 * Valida la sesión del administrador de forma robusta
 * @param mysqli $conn Conexión a la base de datos
 * @return bool True si la sesión es válida, false en caso contrario
 */
function validarSesionAdmin($conn = null) {
    // Verificar que la sesión esté iniciada
    if (session_status() !== PHP_SESSION_ACTIVE) {
        return false;
    }
    
    // Verificar variables básicas de sesión
    if (!isset($_SESSION['usuario_id']) || 
        !isset($_SESSION['usuario_tipo']) || 
        !isset($_SESSION['admin_id']) ||
        $_SESSION['usuario_tipo'] !== 'admin') {
        return false;
    }
    
    // Si no hay conexión a la base de datos, asumir que la sesión es válida
    // para evitar cierres inesperados por problemas de conectividad
    if ($conn === null || $conn->connect_error) {
        error_log("[SESSION VALIDATOR] Conexión DB no disponible, manteniendo sesión");
        return true;
    }
    
    // Verificar que el administrador existe y está activo
    try {
        $stmt = $conn->prepare("SELECT id, activo FROM administradores WHERE id = ? LIMIT 1");
        if (!$stmt) {
            error_log("[SESSION VALIDATOR] Error preparando consulta: " . $conn->error);
            return true; // Mantener sesión si hay error de DB
        }
        
        $stmt->bind_param("i", $_SESSION['admin_id']);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows === 0) {
            error_log("[SESSION VALIDATOR] Administrador no encontrado: " . $_SESSION['admin_id']);
            return false;
        }
        
        $admin = $result->fetch_assoc();
        if ($admin['activo'] != 1) {
            error_log("[SESSION VALIDATOR] Administrador desactivado: " . $_SESSION['admin_id']);
            return false;
        }
        
        return true;
        
    } catch (Exception $e) {
        error_log("[SESSION VALIDATOR] Error validando sesión: " . $e->getMessage());
        return true; // Mantener sesión si hay error
    }
}

/**
 * Redirige al login si la sesión no es válida
 * @param mysqli $conn Conexión a la base de datos
 * @param string $mensaje_error Mensaje de error opcional
 */
function validarSesionORedireccionar($conn = null, $mensaje_error = 'sesion_invalida') {
    if (!validarSesionAdmin($conn)) {
        // Limpiar sesión
        session_unset();
        session_destroy();
        
        // Determinar la ruta correcta al login
        $login_path = '../index.php';
        if (strpos($_SERVER['REQUEST_URI'], '/admin/') === false) {
            $login_path = 'index.php';
        }
        
        header("Location: {$login_path}?error={$mensaje_error}");
        exit;
    }
}

/**
 * Actualiza la última actividad del administrador
 * @param mysqli $conn Conexión a la base de datos
 */
function actualizarUltimaActividad($conn) {
    if ($conn === null || $conn->connect_error || !isset($_SESSION['admin_id'])) {
        return;
    }
    
    try {
        $stmt = $conn->prepare("UPDATE administradores SET ultimo_acceso = NOW() WHERE id = ?");
        if ($stmt) {
            $stmt->bind_param("i", $_SESSION['admin_id']);
            $stmt->execute();
        }
    } catch (Exception $e) {
        error_log("[SESSION VALIDATOR] Error actualizando última actividad: " . $e->getMessage());
    }
}
?>