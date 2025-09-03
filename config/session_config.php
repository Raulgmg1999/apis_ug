<?php
/**
 * Configuración personalizada de sesiones para Ecosistema VIDA UG
 * Este archivo debe incluirse ANTES de session_start() en todos los archivos
 * 
 * CONFIGURACIÓN DE SEGURIDAD MEJORADA:
 * - Sesiones se cierran automáticamente al cerrar el navegador
 * - Tiempo de vida limitado en el servidor
 * - Cookies seguras y protegidas
 */

// CONFIGURACIÓN CRÍTICA: Sesión se cierra al cerrar navegador
ini_set('session.cookie_lifetime', 0); // 0 = se cierra al cerrar navegador
ini_set('session.gc_maxlifetime', 3600); // 1 hora máximo en servidor
ini_set('session.gc_probability', 1);
ini_set('session.gc_divisor', 10); // Limpieza más frecuente para mayor seguridad

// Configurar nombre de sesión único para evitar conflictos
ini_set('session.name', 'ECOSISTEMA_VIDA_UG_SESSION');

// CONFIGURACIÓN DE SEGURIDAD AVANZADA
ini_set('session.cookie_httponly', 1); // Solo accesible via HTTP (previene XSS)
ini_set('session.cookie_secure', 0); // Cambiar a 1 si se usa HTTPS
ini_set('session.use_strict_mode', 1); // Modo estricto
ini_set('session.cookie_samesite', 'Strict'); // Protección CSRF
ini_set('session.use_only_cookies', 1); // Solo usar cookies, no URL
ini_set('session.use_trans_sid', 0); // Deshabilitar ID de sesión en URL

// Configurar directorio de sesiones si es necesario
$session_path = sys_get_temp_dir() . '/ecosistema_vida_sessions';
if (!is_dir($session_path)) {
    mkdir($session_path, 0755, true);
}
ini_set('session.save_path', $session_path);

/**
 * Función para validar y regenerar sesión por seguridad
 * Debe llamarse después de session_start() en archivos críticos
 */
function validar_sesion_segura() {
    // Regenerar ID de sesión cada 30 minutos para mayor seguridad
    if (!isset($_SESSION['ultima_regeneracion'])) {
        $_SESSION['ultima_regeneracion'] = time();
        session_regenerate_id(true);
    } elseif (time() - $_SESSION['ultima_regeneracion'] > 1800) { // 30 minutos
        $_SESSION['ultima_regeneracion'] = time();
        session_regenerate_id(true);
    }
    
    // Validar IP del usuario para prevenir secuestro de sesión (DESHABILITADO temporalmente)
    // NOTA: La validación de IP puede causar problemas en redes corporativas/universitarias
    // donde las IPs pueden cambiar frecuentemente debido a balanceadores de carga
    if (!isset($_SESSION['ip_usuario'])) {
        $_SESSION['ip_usuario'] = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    }
    // Validación de IP deshabilitada para evitar cierres de sesión inesperados
    // en entornos con múltiples proxies o balanceadores de carga
    
    // Validar User-Agent de forma menos estricta (DESHABILITADO temporalmente)
    // NOTA: La validación de User-Agent puede causar problemas con actualizaciones
    // automáticas del navegador o extensiones que modifican el User-Agent
    if (!isset($_SESSION['user_agent'])) {
        $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
    }
    // Validación de User-Agent deshabilitada para evitar cierres de sesión inesperados
    // debido a actualizaciones automáticas del navegador o extensiones
}

/**
 * Función para destruir sesión de forma segura
 */
function destruir_sesion_segura() {
    // Limpiar todas las variables de sesión
    $_SESSION = array();
    
    // Eliminar cookie de sesión
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000,
            $params["path"], $params["domain"],
            $params["secure"], $params["httponly"]
        );
    }
    
    // Destruir sesión
    session_destroy();
}

// Log de configuración para debugging
error_log("[SESION CONFIG] Configuración de seguridad aplicada - MaxLifetime: " . ini_get('session.gc_maxlifetime') . 
          ", CookieLifetime: " . ini_get('session.cookie_lifetime') . 
          ", SavePath: " . ini_get('session.save_path') . 
          ", SameSite: " . ini_get('session.cookie_samesite'));
?>