<?php
// Componente del menú lateral para el panel de administración
// Este archivo debe ser incluido en todas las páginas del admin para garantizar consistencia

// Verificar que las variables necesarias estén definidas
if (!isset($conn)) {
    require_once '../config/database.php';
}
if (!isset($admin_id)) {
    $admin_id = $_SESSION['usuario_id'] ?? null;
}

// Obtener contadores para notificaciones
$num_pendientes = 0;
if ($conn && $admin_id) {
    try {
        // Contar usuarios pendientes de aprobación
        $stmt = $conn->prepare("SELECT COUNT(*) as total FROM usuarios_internos WHERE estado = 'pendiente_aprobacion'");
        $stmt->execute();
        $pendientes_institucionales = $stmt->get_result()->fetch_assoc()['total'];
        
        $stmt = $conn->prepare("SELECT COUNT(*) as total FROM usuarios_externos WHERE estado = 'pendiente_aprobacion'");
        $stmt->execute();
        $pendientes_externos = $stmt->get_result()->fetch_assoc()['total'];
        
        $num_pendientes = $pendientes_institucionales + $pendientes_externos;
    } catch (Exception $e) {
        // En caso de error, continuar sin notificaciones
        $num_pendientes = 0;
    }
}

// Determinar la página actual para marcar el enlace activo
$current_page = basename($_SERVER['PHP_SELF']);

// Función para determinar si un enlace está activo
function isActive($page, $current) {
    return ($page === $current) ? 'active' : '';
}

// Verificar permisos para los 4 módulos principales
$tiene_permiso_usuarios = true;
$tiene_permiso_administradores = true;
$tiene_permiso_reservaciones = true;
$tiene_permiso_reportes = true;
$es_superadmin = true;

if (function_exists('tienePermiso') && function_exists('esSuperAdmin') && $conn && $admin_id) {
    $es_superadmin = esSuperAdmin($conn, $admin_id);
    
    // Los superadministradores tienen todos los permisos
    if ($es_superadmin) {
        $tiene_permiso_usuarios = true;
        $tiene_permiso_administradores = true;
        $tiene_permiso_reservaciones = true;
        $tiene_permiso_reportes = true;
    } else {
        $tiene_permiso_usuarios = tienePermiso($conn, $admin_id, 'gestionar_usuarios');
        $tiene_permiso_administradores = false; // Solo superadministradores
        $tiene_permiso_reservaciones = tienePermiso($conn, $admin_id, 'gestionar_reservaciones');
        $tiene_permiso_reportes = tienePermiso($conn, $admin_id, 'ver_reportes');
    }
}
?>

<!-- Menú lateral unificado -->
<div class="col-md-3 col-lg-2 d-md-block sidebar collapse">
    <div class="position-sticky pt-3">
        <ul class="nav flex-column">
            <!-- Dashboard - Siempre visible -->
            <li class="nav-item">
                <a class="nav-link sidebar-link <?php echo isActive('index.php', $current_page); ?>" href="index.php">
                    <i class="fas fa-tachometer-alt me-2"></i> Dashboard
                </a>
            </li>
            
            <!-- Usuarios - Visible según permisos -->
            <?php if ($tiene_permiso_usuarios): ?>
            <li class="nav-item">
                <a class="nav-link sidebar-link <?php echo isActive('usuarios.php', $current_page); ?>" href="usuarios.php">
                    <i class="fas fa-users me-2"></i> Usuarios
                    <?php if ($num_pendientes > 0): ?>
                    <span class="badge bg-danger ms-2"><?php echo $num_pendientes; ?></span>
                    <?php endif; ?>
                </a>
            </li>
            <?php endif; ?>
            
            <!-- Gestión de Administradores - Visible según permisos -->
            <?php if ($tiene_permiso_administradores): ?>
            <li class="nav-item">
                <a class="nav-link sidebar-link <?php echo isActive('gestion_administradores.php', $current_page); ?>" href="gestion_administradores.php">
                    <i class="fas fa-user-shield me-2"></i> Gestión de Administradores
                </a>
            </li>
            <?php endif; ?>
            
            <!-- Reservaciones - Visible según permisos -->
            <?php if ($tiene_permiso_reservaciones): ?>
            <li class="nav-item">
                <a class="nav-link sidebar-link <?php echo isActive('reservaciones.php', $current_page); ?>" href="reservaciones.php">
                    <i class="fas fa-calendar-check me-2"></i> Reservaciones
                </a>
            </li>
            <?php endif; ?>
            
            <!-- Reportes - Visible según permisos -->
            <?php if ($tiene_permiso_reportes): ?>
            <li class="nav-item">
                <a class="nav-link sidebar-link <?php echo isActive('reportes.php', $current_page); ?>" href="reportes.php">
                    <i class="fas fa-chart-bar me-2"></i> Reportes
                </a>
            </li>
            <?php endif; ?>
            

        </ul>
    </div>
</div>

<style>
/* Estilos unificados para el sidebar */
.sidebar {
    background: white;
    min-height: calc(100vh - 56px);
    box-shadow: 2px 0 4px rgba(0,0,0,0.1);
    padding: 0;
}

.sidebar .nav-link {
    color: #333;
    padding: 15px 20px;
    border-bottom: 1px solid #eee;
    transition: all 0.3s ease;
    text-decoration: none;
}

.sidebar .nav-link:hover {
    background-color: #f8f9fa;
    color: var(--ug-blue, #003366);
    transform: translateX(5px);
}

.sidebar .nav-link.active {
    background-color: var(--ug-blue, #003366);
    color: white;
    border-left: 4px solid var(--ug-gold, #ffcc00);
}

.sidebar .nav-link i {
    width: 20px;
    text-align: center;
}

.sidebar-link {
    display: flex;
    align-items: center;
    justify-content: space-between;
}

.sidebar-link .badge {
    font-size: 0.75rem;
}

/* Variables CSS para consistencia */
:root {
    --ug-blue: #003366;
    --ug-light-blue: #0066cc;
    --ug-gold: #ffcc00;
    --ug-dark-gold: #e6b800;
}
</style>