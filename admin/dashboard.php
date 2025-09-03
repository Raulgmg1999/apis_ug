<?php
// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../config/session_config.php';
session_start();
require_once '../config/database.php';
require_once 'includes/permisos.php';
require_once 'includes/session_validator.php';

// Aplicar validación de sesión segura (sin validaciones estrictas)
validar_sesion_segura();

// Validar sesión de administrador de forma robusta
validarSesionORedireccionar($conn, 'acceso_denegado');

$admin_id = $_SESSION['usuario_id'];
$admin_nombre = isset($_SESSION['admin_nombre']) ? $_SESSION['admin_nombre'] : 'Administrador';

// Obtener información del administrador con manejo seguro de nulos
$stmt = $conn->prepare("SELECT nombre, email, nivel FROM administradores WHERE id = ?");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$result = $stmt->get_result();
$admin_info = $result->fetch_assoc();

// Validar que se obtuvo información del administrador
if (!$admin_info) {
    $admin_info = [
        'nombre' => $admin_nombre,
        'email' => 'admin@ugto.mx',
        'nivel' => 'admin'
    ];
}

// Obtener permisos del administrador con manejo seguro
$permisos_admin = obtenerPermisosAdmin($conn, $admin_id);
if (!is_array($permisos_admin)) {
    $permisos_admin = [];
}

$es_superadmin = esSuperAdmin($conn, $admin_id);

// Obtener estadísticas básicas con manejo seguro de errores
$stats = [];

// Total de usuarios (si tiene permisos)
if (tienePermiso($conn, $admin_id, 'gestionar_usuarios') || $es_superadmin) {
    try {
        $stmt = $conn->prepare("
            SELECT 
                (SELECT COUNT(*) FROM usuarios_internos WHERE estado = 'activo') + 
                (SELECT COUNT(*) FROM usuarios_externos WHERE estado = 'activo') as total_usuarios,
                (SELECT COUNT(*) FROM usuarios_internos WHERE estado = 'pendiente_aprobacion') + 
                (SELECT COUNT(*) FROM usuarios_externos WHERE estado = 'pendiente_aprobacion') as usuarios_pendientes
        ");
        $stmt->execute();
        $result = $stmt->get_result();
        $user_stats = $result->fetch_assoc();
        
        if ($user_stats) {
            $stats['usuarios'] = [
                'total_usuarios' => (int)($user_stats['total_usuarios'] ?? 0),
                'usuarios_pendientes' => (int)($user_stats['usuarios_pendientes'] ?? 0)
            ];
        }
    } catch (Exception $e) {
        $stats['usuarios'] = ['total_usuarios' => 0, 'usuarios_pendientes' => 0];
    }
}

// Total de reservaciones (si tiene permisos)
if (tienePermiso($conn, $admin_id, 'gestionar_reservaciones') || $es_superadmin) {
    try {
        $stmt = $conn->prepare("
            SELECT 
                COUNT(*) as total_reservaciones,
                SUM(CASE WHEN estado = 'pendiente' THEN 1 ELSE 0 END) as reservaciones_pendientes,
                SUM(CASE WHEN estado = 'aprobada' THEN 1 ELSE 0 END) as reservaciones_aprobadas
            FROM reservaciones
        ");
        $stmt->execute();
        $result = $stmt->get_result();
        $reservation_stats = $result->fetch_assoc();
        
        if ($reservation_stats) {
            $stats['reservaciones'] = [
                'total_reservaciones' => (int)($reservation_stats['total_reservaciones'] ?? 0),
                'reservaciones_pendientes' => (int)($reservation_stats['reservaciones_pendientes'] ?? 0),
                'reservaciones_aprobadas' => (int)($reservation_stats['reservaciones_aprobadas'] ?? 0)
            ];
        }
    } catch (Exception $e) {
        $stats['reservaciones'] = ['total_reservaciones' => 0, 'reservaciones_pendientes' => 0, 'reservaciones_aprobadas' => 0];
    }
}

// Mensajes
$mensaje = '';
$error = '';

if (isset($_GET['error'])) {
    switch ($_GET['error']) {
        case 'sin_permisos':
            $error = 'No tienes permisos para acceder a esa sección.';
            break;
        default:
            $error = 'Ha ocurrido un error.';
    }
}

if (isset($_GET['mensaje'])) {
    $mensaje = htmlspecialchars($_GET['mensaje']);
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - Ecosistema VIDA UG</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --ug-blue: #003057;
            --ug-gold: #F2A900;
        }
        
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .navbar {
            background-color: var(--ug-blue);
            box-shadow: 0 2px 4px rgba(0,0,0,.1);
        }
        
        .navbar-brand {
            font-weight: bold;
            color: white !important;
        }
        
        .navbar-brand span {
            color: var(--ug-gold);
        }
        
        .sidebar {
            background-color: white;
            min-height: calc(100vh - 56px);
            box-shadow: 2px 0 5px rgba(0,0,0,.1);
            padding: 0;
        }
        
        .sidebar-link {
            display: block;
            padding: 15px 20px;
            color: #333;
            text-decoration: none;
            border-bottom: 1px solid #eee;
            transition: all 0.3s;
        }
        
        .sidebar-link:hover {
            background-color: #f8f9fa;
            color: var(--ug-blue);
            text-decoration: none;
        }
        
        .sidebar-link.active {
            background-color: var(--ug-blue);
            color: white;
        }
        
        .sidebar-link i {
            width: 20px;
            margin-right: 10px;
        }
        
        .content {
            padding: 30px;
        }
        
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
            transition: transform 0.3s;
            margin-bottom: 20px;
        }
        
        .card:hover {
            transform: translateY(-5px);
        }
        
        .card-header {
            background-color: var(--ug-blue);
            color: white;
            border-radius: 10px 10px 0 0 !important;
            padding: 15px;
        }
        
        .card-body {
            padding: 25px;
        }
        
        .btn-primary {
            background-color: var(--ug-blue);
            border-color: var(--ug-blue);
        }
        
        .btn-primary:hover {
            background-color: #002040;
            border-color: #002040;
        }
        
        .btn-outline-primary {
            color: var(--ug-blue);
            border-color: var(--ug-blue);
        }
        
        .btn-outline-primary:hover {
            background-color: var(--ug-blue);
            color: white;
        }
        .feature-icon {
            font-size: 2.5rem;
            color: var(--ug-gold);
            margin-bottom: 15px;
        }
        .stat-icon {
            font-size: 3rem;
            color: var(--ug-gold);
            margin-bottom: 15px;
        }
        .stat-card {
            text-align: center;
        }
        .stat-card i {
            font-size: 2.5rem;
            color: var(--ug-gold);
            margin-bottom: 15px;
        }
        footer {
            background: linear-gradient(rgba(0, 0, 0, 0.5), rgba(0, 0, 0, 0.5)), url('../img/Material  nuevo sistema/Portadas y botones/Pie de página.png');
            background-size: cover;
            background-position: center;
            color: white;
            padding: 20px 0;
            margin-top: 50px;
            text-shadow: 1px 1px 3px rgba(0, 0, 0, 0.7);
            width: 100%;
            max-width: 100%;
            margin-left: 0;
            margin-right: 0;
            box-sizing: border-box;
        }
        footer .container {
            width: 100%;
            max-width: 100%;
            padding-left: 0;
            padding-right: 0;
        }
        .alert {
            border-radius: 10px;
        }
        .permission-badge {
            font-size: 0.75rem;
            margin: 2px;
        }
        .admin-nav {
            background-color: var(--ug-blue);
            padding: 10px 0;
        }
        .admin-nav .nav-link {
            color: rgba(255,255,255,0.8);
            transition: color 0.3s;
        }
        .admin-nav .nav-link:hover {
            color: white;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="../index.php">Ecosistema <span>VIDA UG</span></a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="#">
                            <i class="fas fa-user"></i> <?php echo htmlspecialchars($admin_info['nombre'] ?? 'Administrador'); ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="logout.php">
                            <i class="fas fa-sign-out-alt"></i> Cerrar sesión
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar unificado -->
            <?php include 'includes/sidebar.php'; ?>
            
            <!-- Contenido principal -->
            <div class="col-lg-10 content">
                <?php if (!empty($mensaje)): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i><?php echo $mensaje; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>
                
                <?php if (!empty($error)): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle me-2"></i><?php echo $error; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>
                
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h1 class="h3">Dashboard Administrativo</h1>
                    <div class="text-muted">
                        <small>
                            <i class="fas fa-user me-1"></i>
                            <?php echo htmlspecialchars($admin_info['nombre'] ?? 'Administrador'); ?>
                            <span class="mx-2">|</span>
                            <i class="fas fa-shield-alt me-1"></i>
                            <?php echo $es_superadmin ? 'Super Administrador' : 'Administrador'; ?>
                            <span class="mx-2">|</span>
                            <i class="fas fa-clock me-1"></i>
                            <?php echo date('d/m/Y H:i'); ?>
                        </small>
                    </div>
                </div>
                    
    <!-- Estadísticas -->
                <div class="row">
                <?php if (isset($stats['usuarios'])): ?>
                <div class="col-md-4 mb-4">
                    <div class="card h-100 text-center">
                        <div class="card-body">
                            <div class="mb-3">
                                <i class="fas fa-users fa-3x text-primary"></i>
                            </div>
                            <h5 class="card-title">Usuarios Registrados</h5>
                            <h2 class="text-primary mb-3"><?php echo $stats['usuarios']['total_usuarios']; ?></h2>
                            <p class="card-text">Total de usuarios en el sistema del Ecosistema VIDA UG</p>
                            <?php if ($stats['usuarios']['usuarios_pendientes'] > 0): ?>
                                <small class="text-warning d-block mb-2">
                                    <i class="fas fa-clock me-1"></i>
                                    <?php echo $stats['usuarios']['usuarios_pendientes']; ?> pendientes de aprobación
                                </small>
                            <?php endif; ?>
                            <?php if (tienePermiso($conn, $admin_id, 'gestionar_usuarios') || $es_superadmin): ?>
                            <a href="usuarios.php" class="btn btn-primary">Gestionar</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <?php if (isset($stats['reservaciones'])): ?>
                <div class="col-md-4 mb-4">
                    <div class="card h-100 text-center">
                        <div class="card-body">
                            <div class="mb-3">
                                <i class="fas fa-calendar-check fa-3x text-success"></i>
                            </div>
                            <h5 class="card-title">Reservaciones</h5>
                            <h2 class="text-success mb-3"><?php echo $stats['reservaciones']['total_reservaciones']; ?></h2>
                            <p class="card-text">Total de reservaciones realizadas en el sistema</p>
                            <small class="text-success d-block mb-2">
                                <i class="fas fa-check me-1"></i>
                                <?php echo $stats['reservaciones']['reservaciones_aprobadas']; ?> aprobadas
                            </small>
                            <?php if (tienePermiso($conn, $admin_id, 'gestionar_reservaciones') || $es_superadmin): ?>
                            <a href="reservaciones.php" class="btn btn-success">Ver Todas</a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <div class="col-md-4 mb-4">
                    <div class="card h-100 text-center">
                        <div class="card-body">
                            <div class="mb-3">
                                <i class="fas fa-shield-alt fa-3x text-warning"></i>
                            </div>
                            <h5 class="card-title">Permisos Asignados</h5>
                            <h2 class="text-warning mb-3"><?php echo count($permisos_admin); ?></h2>
                            <p class="card-text">Permisos administrativos activos para tu cuenta</p>
                            <?php if ($es_superadmin): ?>
                                <small class="text-warning d-block mb-2">
                                    <i class="fas fa-crown me-1"></i>Acceso total como Super Administrador
                                </small>
                            <?php endif; ?>
                            <a href="#permisos" class="btn btn-warning">Ver Detalles</a>
                        </div>
                    </div>
                </div>
                
                <!-- Permisos del usuario -->
                <div class="card mt-4">
                <div class="card-header">
                    <h5 class="mb-0">
                        <i class="fas fa-key me-2"></i>
                        Tus Permisos
                    </h5>
                </div>
                <div class="card-body">
                    <?php if ($es_superadmin): ?>
                        <div class="alert alert-warning">
                            <i class="fas fa-crown me-2"></i>
                            <strong>Super Administrador:</strong> Tienes acceso completo a todas las funcionalidades del sistema.
                        </div>
                    <?php elseif (count($permisos_admin) > 0): ?>
                        <div class="row">
                            <?php 
                            $permisos_por_modulo = [];
                            foreach ($permisos_admin as $permiso) {
                                $permisos_por_modulo[$permiso['modulo']][] = $permiso;
                            }
                            ?>
                            <?php foreach ($permisos_por_modulo as $modulo => $permisos_modulo): ?>
                                <div class="col-md-6 col-lg-4 mb-3">
                                    <h6 class="text-primary">
                                        <i class="fas fa-folder me-1"></i>
                                        <?php echo ucfirst($modulo); ?>
                                    </h6>
                                    <?php foreach ($permisos_modulo as $permiso): ?>
                                        <span class="badge bg-success permission-badge">
                                            <?php echo htmlspecialchars($permiso['nombre']); ?>
                                        </span>
                                    <?php endforeach; ?>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php else: ?>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            No tienes permisos específicos asignados. Contacta al super administrador para obtener acceso.
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" defer></script>
</body>
</html>