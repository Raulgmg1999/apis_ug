<?php
/**
 * Sistema de verificación de permisos para administradores
 * Ecosistema VIDA UG - Kevin
 */

/**
 * Verifica si un administrador tiene un permiso específico
 * @param mysqli $conn Conexión a la base de datos
 * @param int $admin_id ID del administrador
 * @param string $permiso_nombre Nombre del permiso a verificar
 * @return bool True si tiene el permiso, false en caso contrario
 */
function tienePermiso($conn, $admin_id, $permiso_nombre) {
    try {
        $stmt = $conn->prepare("
            SELECT COUNT(*) FROM admin_permisos ap 
            JOIN permisos p ON ap.permiso_id = p.id 
            WHERE ap.admin_id = ? AND p.nombre = ? AND ap.activo = 1
        ");
        $stmt->bind_param("is", $admin_id, $permiso_nombre);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_row()[0] > 0;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Verifica si un administrador es superadministrador
 * @param mysqli $conn Conexión a la base de datos
 * @param int $admin_id ID del administrador
 * @return bool True si es superadmin, false en caso contrario
 */
function esSuperAdmin($conn, $admin_id) {
    try {
        $stmt = $conn->prepare("SELECT nivel FROM administradores WHERE id = ?");
        $stmt->bind_param("i", $admin_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $admin_data = $result->fetch_assoc();
        return $admin_data && $admin_data['nivel'] === 'superadmin';
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Verifica si un administrador tiene acceso a un módulo específico
 * @param mysqli $conn Conexión a la base de datos
 * @param int $admin_id ID del administrador
 * @param string $modulo Nombre del módulo
 * @return bool True si tiene acceso, false en caso contrario
 */
function tieneAccesoModulo($conn, $admin_id, $modulo) {
    // Los superadministradores tienen acceso a todo
    if (esSuperAdmin($conn, $admin_id)) {
        return true;
    }
    
    try {
        $stmt = $conn->prepare("
            SELECT COUNT(*) FROM admin_permisos ap 
            JOIN permisos p ON ap.permiso_id = p.id 
            WHERE ap.admin_id = ? AND p.modulo = ? AND ap.activo = 1
        ");
        $stmt->bind_param("is", $admin_id, $modulo);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_row()[0] > 0;
    } catch (Exception $e) {
        return false;
    }
}

/**
 * Obtiene todos los permisos de un administrador
 * @param mysqli $conn Conexión a la base de datos
 * @param int $admin_id ID del administrador
 * @return array Array con los permisos del administrador
 */
function obtenerPermisosAdmin($conn, $admin_id) {
    try {
        $stmt = $conn->prepare("
            SELECT p.nombre, p.descripcion, p.modulo 
            FROM admin_permisos ap 
            JOIN permisos p ON ap.permiso_id = p.id 
            WHERE ap.admin_id = ? AND ap.activo = 1
        ");
        $stmt->bind_param("i", $admin_id);
        $stmt->execute();
        $result = $stmt->get_result();
        return $result->fetch_all(MYSQLI_ASSOC);
    } catch (Exception $e) {
        return [];
    }
}

/**
 * Redirige si el administrador no tiene permisos
 * @param mysqli $conn Conexión a la base de datos
 * @param int $admin_id ID del administrador
 * @param string $permiso_requerido Permiso requerido
 * @param string $url_redireccion URL de redirección (por defecto index.php)
 */
function verificarPermisoORedireccionar($conn, $admin_id, $permiso_requerido, $url_redireccion = 'index.php') {
    if (!tienePermiso($conn, $admin_id, $permiso_requerido) && !esSuperAdmin($conn, $admin_id)) {
        header("Location: {$url_redireccion}?error=sin_permisos");
        exit();
    }
}

/**
 * Obtiene los módulos disponibles para un administrador
 * @param mysqli $conn Conexión a la base de datos
 * @param int $admin_id ID del administrador
 * @return array Array con los módulos disponibles
 */
function obtenerModulosDisponibles($conn, $admin_id) {
    // Los superadministradores tienen acceso a todos los módulos
    if (esSuperAdmin($conn, $admin_id)) {
        return ['usuarios', 'administradores', 'reservaciones', 'reportes'];
    }
    
    try {
        $stmt = $conn->prepare("
            SELECT DISTINCT p.modulo 
            FROM admin_permisos ap 
            JOIN permisos p ON ap.permiso_id = p.id 
            WHERE ap.admin_id = ? AND ap.activo = 1
        ");
        $stmt->bind_param("i", $admin_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $modulos = [];
        while ($row = $result->fetch_assoc()) {
            $modulos[] = $row['modulo'];
        }
        return $modulos;
    } catch (Exception $e) {
        return [];
    }
}

/**
 * Genera el menú de navegación basado en los permisos del administrador
 * @param mysqli $conn Conexión a la base de datos
 * @param int $admin_id ID del administrador
 * @param string $pagina_actual Página actual para marcar como activa
 * @return string HTML del menú de navegación
 */
function generarMenuNavegacion($conn, $admin_id, $pagina_actual = '') {
    $modulos_disponibles = obtenerModulosDisponibles($conn, $admin_id);
    $es_superadmin = esSuperAdmin($conn, $admin_id);
    
    $menu_items = [
        'dashboard' => ['url' => 'index.php', 'icono' => 'fas fa-tachometer-alt', 'titulo' => 'Dashboard'],
        'usuarios' => ['url' => 'usuarios.php', 'icono' => 'fas fa-users', 'titulo' => 'Usuarios'],
        'gestion_administradores' => ['url' => 'gestion_administradores.php', 'icono' => 'fas fa-user-shield', 'titulo' => 'Gestión de Administradores', 'solo_superadmin' => true],
        'reservaciones' => ['url' => 'reservaciones.php', 'icono' => 'fas fa-calendar-check', 'titulo' => 'Reservaciones'],
        'reportes' => ['url' => 'reportes.php', 'icono' => 'fas fa-chart-bar', 'titulo' => 'Reportes']
    ];
    
    $html = '';
    
    // Dashboard siempre está disponible
    $activo = ($pagina_actual === 'dashboard' || $pagina_actual === 'index.php') ? 'active' : '';
    $html .= "<li class='nav-item'><a class='sidebar-link {$activo}' href='{$menu_items['dashboard']['url']}'><i class='{$menu_items['dashboard']['icono']}'></i> {$menu_items['dashboard']['titulo']}</a></li>";
    
    // Otros módulos según permisos
    foreach ($modulos_disponibles as $modulo) {
        if (isset($menu_items[$modulo]) && $modulo !== 'dashboard') {
            $activo = ($pagina_actual === $modulo || $pagina_actual === $menu_items[$modulo]['url']) ? 'active' : '';
            $html .= "<li class='nav-item'><a class='sidebar-link {$activo}' href='{$menu_items[$modulo]['url']}'><i class='{$menu_items[$modulo]['icono']}'></i> {$menu_items[$modulo]['titulo']}</a></li>";
        }
    }
    
    // Agregar gestión de administradores solo para superadministradores
    if ($es_superadmin) {
        $activo = ($pagina_actual === 'gestion_administradores' || $pagina_actual === 'gestion_administradores.php') ? 'active' : '';
        $html .= "<li class='nav-item'><a class='sidebar-link {$activo}' href='gestion_administradores.php'><i class='fas fa-user-shield'></i> Gestión de Administradores</a></li>";
    }
    
    return $html;
}

/**
 * Registra una acción de administrador en el log del sistema
 * @param mysqli $conn Conexión a la base de datos
 * @param int $admin_id ID del administrador
 * @param string $accion Descripción de la acción realizada
 * @param string $modulo Módulo donde se realizó la acción
 * @param array $detalles Detalles adicionales de la acción (opcional)
 */
function registrarAccionAdmin($conn, $admin_id, $accion, $modulo, $detalles = []) {
    try {
        $stmt = $conn->prepare("
            INSERT INTO log_administradores (admin_id, accion, modulo, detalles, fecha_accion) 
            VALUES (?, ?, ?, ?, NOW())
        ");
        $detalles_json = json_encode($detalles);
        $stmt->bind_param("isss", $admin_id, $accion, $modulo, $detalles_json);
        $stmt->execute();
    } catch (Exception $e) {
        // Log silencioso, no interrumpir la operación principal
        error_log("Error al registrar acción de administrador: " . $e->getMessage());
    }
}
?>