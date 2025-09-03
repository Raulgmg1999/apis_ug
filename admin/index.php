<?php
/**
 * Panel de Administración - Ecosistema VIDA UG
 * 
 * Sistema de administración con seguridad avanzada de sesiones
 */

// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../config/session_config.php';
session_start();
require_once '../config/database.php';
require_once '../functions/email.php';
require_once 'includes/permisos.php';

// Aplicar validaciones de seguridad de sesión si el usuario está logueado
if (isset($_SESSION['usuario_id']) && isset($_SESSION['usuario_tipo']) && $_SESSION['usuario_tipo'] == 'admin') {
    validar_sesion_segura();
}

$admin_nombre = 'Administrador';
$admin_id = 0;
$admin_nivel = 1;
$num_pendientes = 0;
$total_usuarios = 0;
$usuarios_por_estado = [];
$usuarios_activos = [];
$usuarios_pendientes = [];
$mostrar_login = false;
$error_login = '';
$mensaje = '';
$error = '';

// Manejar mensajes de error desde parámetros GET
if (isset($_GET['error'])) {
    switch ($_GET['error']) {
        case 'sin_permisos':
            $error = 'No tienes permisos para acceder a esa sección.';
            break;
        default:
            $error = 'Ha ocurrido un error.';
    }
}

if (!isset($_SESSION['usuario_id']) || !isset($_SESSION['usuario_tipo']) || $_SESSION['usuario_tipo'] != 'admin') {
    if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['email']) && isset($_POST['password']) && !empty($_POST['email']) && !empty($_POST['password'])) {
        $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
        $password = $_POST['password'];
        
        // Validar formato de email
        if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $stmt = $conn->prepare("SELECT id, nombre, email, password, nivel, activo FROM administradores WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $resultado = $stmt->get_result();
            
            if ($resultado->num_rows > 0) {
                $admin = $resultado->fetch_assoc();
                
                // Verificar si la cuenta está activa
                if ($admin['activo'] != 1) {
                    $error_login = "Cuenta de administrador desactivada";
                    $mostrar_login = true;
                } elseif (password_verify($password, $admin['password'])) {
                    $_SESSION['usuario_id'] = $admin['id'];
                    $_SESSION['usuario_nombre'] = $admin['nombre'];
                    $_SESSION['usuario_email'] = $admin['email'];
                    $_SESSION['usuario_tipo'] = 'admin';
                    $_SESSION['usuario_nivel'] = $admin['nivel'];
                    
                    $fecha_actual = date('Y-m-d H:i:s');
                    $stmt = $conn->prepare("UPDATE administradores SET ultimo_acceso = ? WHERE id = ?");
                    $stmt->bind_param("si", $fecha_actual, $admin['id']);
                    $stmt->execute();
                    
                    // Configurar variables de sesión adicionales
                    $_SESSION['admin_id'] = $admin['id'];
                    $_SESSION['admin_nombre'] = $admin['nombre'];
                    $_SESSION['admin_email'] = $admin['email'];
                    $_SESSION['admin_nivel'] = $admin['nivel'];
                    
                    header("Location: index.php");
                    exit;
                } else {
                    $error_login = "Credenciales incorrectas";
                    $mostrar_login = true;
                }
            } else {
                $error_login = "Credenciales incorrectas";
                $mostrar_login = true;
            }
        } else {
            $error_login = "Formato de email inválido";
            $mostrar_login = true;
        }
    } else {
        $mostrar_login = true;
        if ($_SERVER['REQUEST_METHOD'] == 'POST') {
            $error_login = "Debe ingresar correo y contraseña";
        }
    }
} else {
    $admin_id = $_SESSION['usuario_id'];
    $_SESSION['admin_id'] = $admin_id; // Asegurar consistencia
    
    // Asegurar que todas las variables de sesión de admin estén configuradas
    if (!isset($_SESSION['admin_nombre']) && isset($_SESSION['usuario_nombre'])) {
        $_SESSION['admin_nombre'] = $_SESSION['usuario_nombre'];
    }
    if (!isset($_SESSION['admin_email']) && isset($_SESSION['usuario_email'])) {
        $_SESSION['admin_email'] = $_SESSION['usuario_email'];
    }
    if (!isset($_SESSION['admin_nivel']) && isset($_SESSION['usuario_nivel'])) {
        $_SESSION['admin_nivel'] = $_SESSION['usuario_nivel'];
    }
    
    $admin_nombre = isset($_SESSION['usuario_nombre']) ? $_SESSION['usuario_nombre'] : 'Administrador';
    $admin_nivel = isset($_SESSION['usuario_nivel']) ? $_SESSION['usuario_nivel'] : 1;
    
    if (isset($_GET['action'])) {
        $action = $_GET['action'];
        
        if ($action == 'aprobar' && isset($_GET['id']) && isset($_GET['tipo'])) {
            $usuario_id = $_GET['id'];
            $tipo_usuario = $_GET['tipo'];
            
            $usuario = null;
            $tabla = ($tipo_usuario == 'institucional') ? 'usuarios_internos' : 'usuarios_externos';
            
            $stmt = $conn->prepare("SELECT nombre, apellidos, email FROM $tabla WHERE id = ?");
            $stmt->bind_param("i", $usuario_id);
            $stmt->execute();
            $usuario = $stmt->get_result()->fetch_assoc();
            
            if ($usuario) {
                $stmt = $conn->prepare("UPDATE $tabla SET estado = 'activo' WHERE id = ?");
                $stmt->bind_param("i", $usuario_id);
            
                if ($stmt->execute()) {
                    enviarCorreoAprobacion($usuario['nombre'], $usuario['email']);
                    
                    $mensaje_notificacion = "Tu cuenta ha sido aprobada. Ya puedes acceder a todos los recursos de la plataforma.";
                    $fecha_actual = date('Y-m-d H:i:s');
                    
                    if ($tipo_usuario == 'institucional') {
                        $stmt = $conn->prepare("INSERT INTO notificaciones (usuario_interno_id, admin_id, tipo, mensaje, fecha_creacion) VALUES (?, ?, 'aprobacion', ?, ?)");
                    } else {
                        $stmt = $conn->prepare("INSERT INTO notificaciones (usuario_externo_id, admin_id, tipo, mensaje, fecha_creacion) VALUES (?, ?, 'aprobacion', ?, ?)");
                    }
                    $stmt->bind_param("iiss", $usuario_id, $admin_id, $mensaje_notificacion, $fecha_actual);
                    $stmt->execute();
                    
                    $mensaje = "Usuario aprobado correctamente. Se ha enviado un correo de notificación.";
                } else {
                    $error = "Error al aprobar usuario: " . $stmt->error;
                }
            } else {
                $error = "Usuario no encontrado.";
            }
        }
        
        // Acción: Rechazar solicitud de usuario
        // Cambia el estado del usuario a 'rechazado' y envía notificaciones con el motivo
        if ($action == 'rechazar' && isset($_GET['id']) && isset($_GET['tipo']) && isset($_POST['motivo_rechazo'])) {
            $usuario_id = $_GET['id']; // ID del usuario a rechazar
            $tipo_usuario = $_GET['tipo']; // Tipo de usuario (institucional o externo)
            $motivo = isset($_POST['motivo_rechazo']) ? htmlspecialchars(trim($_POST['motivo_rechazo']), ENT_QUOTES, 'UTF-8') : '';
            
            $usuario = null;
            $tabla = ($tipo_usuario == 'institucional') ? 'usuarios_internos' : 'usuarios_externos';
            
            // Obtener información del usuario para las notificaciones
            $stmt = $conn->prepare("SELECT nombre, apellidos, email FROM $tabla WHERE id = ?");
            $stmt->bind_param("i", $usuario_id);
            $stmt->execute();
            $usuario = $stmt->get_result()->fetch_assoc();
            
            if ($usuario) {
                // Actualizar estado del usuario a 'rechazado' en la base de datos
                $stmt = $conn->prepare("UPDATE $tabla SET estado = 'rechazado' WHERE id = ?");
                $stmt->bind_param("i", $usuario_id);
            
                if ($stmt->execute()) {
                    // Enviar correo electrónico de notificación al usuario con el motivo del rechazo
                    enviarCorreoRechazo($usuario['nombre'], $usuario['email'], $motivo);
                    
                    // Crear notificación interna en el sistema para el usuario
                    $mensaje_notificacion = "Tu solicitud de cuenta ha sido rechazada. Motivo: $motivo";
                    $fecha_actual = date('Y-m-d H:i:s');
                    
                    // Guardar la notificación en la base de datos
                    if ($tipo_usuario == 'institucional') {
                        $stmt = $conn->prepare("INSERT INTO notificaciones (usuario_interno_id, admin_id, tipo, mensaje, fecha_creacion) VALUES (?, ?, 'rechazo', ?, ?)");
                    } else {
                        $stmt = $conn->prepare("INSERT INTO notificaciones (usuario_externo_id, admin_id, tipo, mensaje, fecha_creacion) VALUES (?, ?, 'rechazo', ?, ?)");
                    }
                    $stmt->bind_param("iiss", $usuario_id, $admin_id, $mensaje_notificacion, $fecha_actual);
                    $stmt->execute();
                    
                    $mensaje = "Usuario rechazado correctamente. Se ha enviado un correo de notificación.";
                } else {
                    $error = "Error al rechazar usuario: " . $stmt->error;
                }
            } else {
                $error = "Usuario no encontrado.";
            }
        }
    }
    
    // Obtener lista de usuarios pendientes de aprobación para mostrar en el dashboard
    // Ordenados por fecha de registro (más recientes primero)
    try {
        // Usuarios internos pendientes
        $stmt = $conn->prepare("SELECT id, nombre, apellidos, email, 'institucional' AS tipo, fecha_registro FROM usuarios_internos WHERE estado = 'pendiente_aprobacion' ORDER BY fecha_registro DESC");
        $stmt->execute();
        $result = $stmt->get_result();
        $usuarios_pendientes_internos = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();
        // Usuarios externos pendientes
        $stmt = $conn->prepare("SELECT id, nombre, apellidos, email, 'externo' AS tipo, fecha_registro FROM usuarios_externos WHERE estado = 'pendiente_aprobacion' ORDER BY fecha_registro DESC");
        $stmt->execute();
        $result = $stmt->get_result();
        $usuarios_pendientes_externos = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();
        // Unificar
        $usuarios_pendientes = array_merge($usuarios_pendientes_internos, $usuarios_pendientes_externos);
        $num_pendientes = count($usuarios_pendientes);
    } catch (Exception $e) {
        $error = "Error al obtener usuarios pendientes: " . $e->getMessage();
        $usuarios_pendientes = [];
    }
    
    // Código de gestión de permisos eliminado
        


    // Obtener lista de usuarios activos para mostrar en el dashboard
    // Limitado a los 10 más recientes para no sobrecargar la página
    try {
        // Usuarios internos activos
        $stmt = $conn->prepare("SELECT id, nombre, apellidos, email, 'institucional' AS tipo, fecha_registro FROM usuarios_internos WHERE estado = 'activo' ORDER BY fecha_registro DESC LIMIT 10");
        $stmt->execute();
        $result = $stmt->get_result();
        $usuarios_activos_internos = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();
        // Usuarios externos activos
        $stmt = $conn->prepare("SELECT id, nombre, apellidos, email, 'externo' AS tipo, fecha_registro FROM usuarios_externos WHERE estado = 'activo' ORDER BY fecha_registro DESC LIMIT 10");
        $stmt->execute();
        $result = $stmt->get_result();
        $usuarios_activos_externos = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();
        // Unificar y ordenar por fecha de registro descendente
        $usuarios_activos = array_merge($usuarios_activos_internos, $usuarios_activos_externos);
        
        // Ordenar por fecha de registro (más recientes primero)
        usort($usuarios_activos, function($a, $b) {
            return strtotime($b['fecha_registro']) - strtotime($a['fecha_registro']);
        });
        
        // Limitar a los 10 más recientes
        $usuarios_activos = array_slice($usuarios_activos, 0, 10);
    } catch (Exception $e) {
        $error = "Error al obtener usuarios activos: " . $e->getMessage();
        $usuarios_activos = [];
    }
    
    // Obtener estadísticas de usuarios agrupadas por estado para los contadores del dashboard
    // Esta consulta devuelve el conteo de usuarios en cada estado (activo, pendiente, rechazado, etc.)
    try {
        // Estadísticas para usuarios internos
        $stmt = $conn->prepare("SELECT COUNT(*) as total, estado FROM usuarios_internos GROUP BY estado");
        $stmt->execute();
        $result = $stmt->get_result();
        $estadisticas_internos = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();
        
        // Estadísticas para usuarios externos
        $stmt = $conn->prepare("SELECT COUNT(*) as total, estado FROM usuarios_externos GROUP BY estado");
        $stmt->execute();
        $result = $stmt->get_result();
        $estadisticas_externos = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();
    } catch (Exception $e) {
        $error = "Error al obtener estadísticas: " . $e->getMessage();
        $estadisticas_internos = [];
        $estadisticas_externos = [];
    }
    
    // Inicializar contadores
    $total_usuarios = 0;
    $usuarios_por_estado = [];
    
    // Procesar estadísticas de usuarios internos
    foreach ($estadisticas_internos as $stat) {
        $total_usuarios += $stat['total'];
        if (isset($usuarios_por_estado[$stat['estado']])) {
            $usuarios_por_estado[$stat['estado']] += $stat['total'];
        } else {
            $usuarios_por_estado[$stat['estado']] = $stat['total'];
        }
    }
    
    // Procesar estadísticas de usuarios externos
    foreach ($estadisticas_externos as $stat) {
        $total_usuarios += $stat['total'];
        if (isset($usuarios_por_estado[$stat['estado']])) {
            $usuarios_por_estado[$stat['estado']] += $stat['total'];
        } else {
            $usuarios_por_estado[$stat['estado']] = $stat['total'];
        }
    }
    
    // DEBUG: Mostrar información de depuración si se solicita
    if (isset($_GET['debug']) && $_GET['debug'] == '1') {
        echo "<div style='background: #f0f0f0; padding: 20px; margin: 20px; border: 1px solid #ccc;'>";
        echo "<h3>Información de Depuración</h3>";
        echo "<p><strong>Usuarios pendientes internos:</strong> " . count($usuarios_pendientes_internos) . "</p>";
        echo "<p><strong>Usuarios pendientes externos:</strong> " . count($usuarios_pendientes_externos) . "</p>";
        echo "<p><strong>Total usuarios pendientes:</strong> " . count($usuarios_pendientes) . "</p>";
        echo "<p><strong>Usuarios activos internos:</strong> " . count($usuarios_activos_internos) . "</p>";
        echo "<p><strong>Usuarios activos externos:</strong> " . count($usuarios_activos_externos) . "</p>";
        echo "<p><strong>Total usuarios activos:</strong> " . count($usuarios_activos) . "</p>";
        echo "<p><strong>Total usuarios:</strong> " . $total_usuarios . "</p>";
        echo "<p><strong>Usuarios por estado:</strong> " . print_r($usuarios_por_estado, true) . "</p>";
        if (!empty($error)) {
            echo "<p style='color: red;'><strong>Error:</strong> " . $error . "</p>";
        }
        echo "</div>";
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Panel de Administración - Ecosistema VIDA UG</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome para iconos -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Estilos unificados del panel de administración -->
    <link rel="stylesheet" href="includes/admin_styles.css">
    <!-- jQuery -->
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <style>
        /* Estilos específicos para la página de inicio */
        .login-container {
            max-width: 400px;
            margin: 100px auto;
        }
        
        /* Estilos para el toast de notificación */
        .toast-container {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 1050;
        }
        
        .toast {
            background-color: var(--ug-blue);
            color: white;
        }
        
        /* Mejoras específicas para métricas */
        .metrics-section {
            margin-bottom: 30px;
        }
        
        .metrics-title {
            color: var(--ug-blue);
            font-weight: 600;
            margin-bottom: 20px;
            font-size: 1.3rem;
        }
        
        .stat-card {
            background: linear-gradient(135deg, var(--white) 0%, #f8f9fa 100%);
            border: 1px solid var(--border-color);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }
        
        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        
        .stat-icon {
            font-size: 2rem;
        }
        
        .stat-value {
            font-size: 2.5rem;
            font-weight: 700;
            margin: 10px 0;
        }
        
        .stat-label {
            font-weight: 600;
            color: #495057;
            margin-bottom: 5px;
        }
        
        .stat-description {
            color: #6c757d;
        }
    </style>
</head>
<body>
    <?php if (isset($mostrar_login) && $mostrar_login): ?>
    <!-- Formulario de login para administradores -->
    <div class="container login-container">
        <div class="card">
            <div class="card-header">
                <h4 class="mb-0">Acceso Administrativo</h4>
            </div>
            <div class="card-body p-4">
                <?php if (isset($error_login)): ?>
                <div class="alert alert-danger" role="alert">
                    <?php echo $error_login; ?>
                </div>
                <?php endif; ?>
                
                <form action="index.php" method="POST">
                    <div class="mb-3">
                        <label for="email" class="form-label">Correo Electrónico</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                            <input type="email" class="form-control" id="email" name="email">
                        </div>
                        <small class="form-text text-muted">Solo el administrador autorizado puede acceder</small>
                    </div>
                    
                    <div class="mb-4">
                        <label for="password" class="form-label">Contraseña</label>
                        <div class="input-group">
                            <span class="input-group-text"><i class="fas fa-lock"></i></span>
                            <input type="password" class="form-control" id="password" name="password" required>
                            <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                                <i class="fas fa-eye"></i>
                            </button>
                        </div>
                    </div>
                    
                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-primary btn-lg">Iniciar Sesión</button>
                        <a href="../index.php" class="btn btn-outline-secondary">Volver al Inicio</a>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php else: ?>
    <!-- Panel de administración -->
    <nav class="navbar navbar-expand-lg navbar-dark sticky-top">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php">Ecosistema <span>VIDA UG</span> | Admin</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
<li class="nav-item"><a class="nav-link" href="../modules/bolsa_trabajo/admin.php">Gestión</a></li>                        <a class="nav-link" href="#" data-bs-toggle="modal" data-bs-target="#profileModal">
                            <i class="fas fa-user-circle me-1"></i> <?php echo htmlspecialchars($admin_nombre); ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="logout.php">
                            <i class="fas fa-sign-out-alt me-1"></i> Cerrar Sesión
                        </a>
                    </li>
                </ul>
            </div>
        </div>
    </nav>
    
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar / Menú lateral unificado -->
            <?php include 'includes/sidebar.php'; ?>
            
            <!-- Contenido principal -->
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 content">
                <?php if (!empty($mensaje)): ?>
                <div class="alert alert-success alert-dismissible fade show mt-3" role="alert">
                    <i class="fas fa-check-circle me-2"></i> <?php echo $mensaje; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                <?php endif; ?>
                
                <?php if (!empty($error)): ?>
                <div class="alert alert-danger alert-dismissible fade show mt-3" role="alert">
                    <i class="fas fa-exclamation-circle me-2"></i> <?php echo $error; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                <?php endif; ?>
                
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2"><i class="fas fa-tachometer-alt me-2"></i> Panel de Control</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <div class="btn-group me-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnExportar">Exportar</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnImprimir">Imprimir</button>
                        </div>
                        <div class="dropdown">
                            <button type="button" class="btn btn-sm btn-outline-secondary dropdown-toggle" id="dropdownFiltroFecha" data-bs-toggle="dropdown" aria-expanded="false">
                                <i class="fas fa-calendar me-1"></i> <span id="textoFiltroFecha">Esta semana</span>
                            </button>
                            <ul class="dropdown-menu" aria-labelledby="dropdownFiltroFecha">
                                <li><a class="dropdown-item filtro-fecha" href="#" data-periodo="hoy">Hoy</a></li>
                                <li><a class="dropdown-item filtro-fecha" href="#" data-periodo="esta-semana">Esta semana</a></li>
                                <li><a class="dropdown-item filtro-fecha" href="#" data-periodo="este-mes">Este mes</a></li>
                                <li><a class="dropdown-item filtro-fecha" href="#" data-periodo="este-año">Este año</a></li>
                                <li><hr class="dropdown-divider"></li>
                                <li><a class="dropdown-item filtro-fecha" href="#" data-periodo="todo">Todo el tiempo</a></li>
                            </ul>
                        </div>
                    </div>
                </div>
                
                <!-- Sección de Métricas -->
                <div class="metrics-section">
                    <h2 class="metrics-title">
                        <i class="fas fa-chart-bar me-2"></i>
                        Panel de Control - Métricas del Sistema
                    </h2>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <div class="card stat-card h-100">
                                <div class="card-body text-center">
                                    <div class="stat-icon mb-3">
                                        <i class="fas fa-users text-primary"></i>
                                    </div>
                                    <div class="stat-value text-primary"><?php echo $total_usuarios; ?></div>
                                    <div class="stat-label">Usuarios Totales</div>
                                    <div class="stat-description mt-2">
                                        <small class="text-muted">Registrados en el sistema</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stat-card h-100">
                                <div class="card-body text-center">
                                    <div class="stat-icon mb-3">
                                        <i class="fas fa-user-check text-success"></i>
                                    </div>
                                    <div class="stat-value text-success"><?php echo isset($usuarios_por_estado['activo']) ? $usuarios_por_estado['activo'] : 0; ?></div>
                                    <div class="stat-label">Usuarios Activos</div>
                                    <div class="stat-description mt-2">
                                        <small class="text-muted">Cuentas aprobadas</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stat-card h-100">
                                <div class="card-body text-center">
                                    <div class="stat-icon mb-3">
                                        <i class="fas fa-user-clock text-warning"></i>
                                    </div>
                                    <div class="stat-value text-warning"><?php echo isset($usuarios_por_estado['pendiente_aprobacion']) ? $usuarios_por_estado['pendiente_aprobacion'] : 0; ?></div>
                                    <div class="stat-label">Solicitudes Pendientes</div>
                                    <div class="stat-description mt-2">
                                        <small class="text-muted">Requieren revisión</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="card stat-card h-100">
                                <div class="card-body text-center">
                                    <div class="stat-icon mb-3">
                                        <i class="fas fa-user-times text-danger"></i>
                                    </div>
                                    <div class="stat-value text-danger"><?php echo isset($usuarios_por_estado['rechazado']) ? $usuarios_por_estado['rechazado'] : 0; ?></div>
                                    <div class="stat-label">Solicitudes Rechazadas</div>
                                    <div class="stat-description mt-2">
                                        <small class="text-muted">No aprobadas</small>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Solicitudes pendientes -->
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-user-clock me-2"></i> Solicitudes Pendientes de Aprobación</h5>
                    </div>
                    <div class="card-body">
                        <?php if (count($usuarios_pendientes) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Usuario</th>
                                        <th>Correo</th>
                                        <th>Tipo</th>
                                        <th>Fecha de Registro</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($usuarios_pendientes as $usuario): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <div class="user-avatar">
                                                    <?php echo substr($usuario['nombre'], 0, 1); ?>
                                                </div>
                                                <?php echo htmlspecialchars($usuario['nombre'] . ' ' . $usuario['apellidos']); ?>
                                            </div>
                                        </td>
                                        <td><?php echo htmlspecialchars($usuario['email']); ?></td>
                                        <td>
                                            <?php if ($usuario['tipo'] == 'institucional'): ?>
                                            <span class="badge badge-institucional">Institucional</span>
                                            <?php else: ?>
                                            <span class="badge badge-externo">Externo</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo date('d/m/Y H:i', strtotime($usuario['fecha_registro'])); ?></td>
                                        <td>
                                            <div class="btn-group">
                                                <a href="index.php?action=aprobar&id=<?php echo $usuario['id']; ?>&tipo=<?php echo $usuario['tipo']; ?>" class="btn btn-sm btn-success" title="Aprobar">
                                                    <i class="fas fa-check"></i>
                                                </a>
                                                <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#rechazarModal<?php echo $usuario['id']; ?>" title="Rechazar">
                                                    <i class="fas fa-times"></i>
                                                </button>
                                                <a href="ver_usuario.php?id=<?php echo $usuario['id']; ?>&tipo=<?php echo $usuario['tipo']; ?>" class="btn btn-sm btn-primary" title="Ver detalles">
                                                    <i class="fas fa-eye"></i>
                                                </a>
                                            </div>
                                            
                                            <!-- Modal para rechazar usuario -->
                                            <div class="modal fade" id="rechazarModal<?php echo $usuario['id']; ?>" tabindex="-1" aria-labelledby="rechazarModalLabel<?php echo $usuario['id']; ?>" aria-hidden="true">
                                                <div class="modal-dialog">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title" id="rechazarModalLabel<?php echo $usuario['id']; ?>">Rechazar Solicitud</h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                        </div>
                                                        <form action="index.php?action=rechazar&id=<?php echo $usuario['id']; ?>&tipo=<?php echo $usuario['tipo']; ?>" method="POST">
                                                            <div class="modal-body">
                                                                <p>Está a punto de rechazar la solicitud de <strong><?php echo htmlspecialchars($usuario['nombre'] . ' ' . $usuario['apellidos']); ?></strong>.</p>
                                                                <div class="mb-3">
                                                                    <label for="motivo_rechazo" class="form-label">Motivo del rechazo:</label>
                                                                    <textarea class="form-control" id="motivo_rechazo" name="motivo_rechazo" rows="3" required></textarea>
                                                                    <small class="form-text text-muted">Este motivo será enviado al usuario por correo electrónico.</small>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                                                                <button type="submit" class="btn btn-danger">Confirmar Rechazo</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php else: ?>
                        <div class="alert alert-info mb-0">
                            <i class="fas fa-info-circle me-2"></i> No hay solicitudes pendientes de aprobación.
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Usuarios recientes -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-users me-2"></i> Usuarios Recientes</h5>
                    </div>
                    <div class="card-body">
                        <?php if (count($usuarios_activos) > 0): ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Usuario</th>
                                        <th>Correo</th>
                                        <th>Tipo</th>
                                        <th>Fecha de Registro</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($usuarios_activos as $usuario): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <div class="user-avatar">
                                                    <?php echo substr($usuario['nombre'], 0, 1); ?>
                                                </div>
                                                <?php echo htmlspecialchars($usuario['nombre'] . ' ' . $usuario['apellidos']); ?>
                                            </div>
                                        </td>
                                        <td><?php echo htmlspecialchars($usuario['email']); ?></td>
                                        <td>
                                            <?php if ($usuario['tipo'] == 'institucional'): ?>
                                            <span class="badge badge-institucional">Institucional</span>
                                            <?php else: ?>
                                            <span class="badge badge-externo">Externo</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo date('d/m/Y H:i', strtotime($usuario['fecha_registro'])); ?></td>
                                        <td>
                                            <a href="ver_usuario.php?id=<?php echo $usuario['id']; ?>&tipo=<?php echo $usuario['tipo']; ?>" class="btn btn-sm btn-primary" title="Ver detalles">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <?php else: ?>
                        <div class="alert alert-info mb-0">
                            <i class="fas fa-info-circle me-2"></i> No hay usuarios activos en el sistema.
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                


            </main>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Contenedor para los mensajes toast -->
    <div class="toast-container">
        <div class="toast" role="alert" aria-live="assertive" aria-atomic="true" id="notificationToast" data-bs-delay="3000">
            <div class="toast-header">
                <strong class="me-auto" id="toastTitle">Notificación</strong>
                <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
            <div class="toast-body" id="toastMessage">
                Acción completada con éxito.
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" defer></script>
    
    <!-- Scripts personalizados -->
    <script>
        // Toggle para mostrar/ocultar contraseña
        document.addEventListener('DOMContentLoaded', function() {
            const togglePassword = document.getElementById('togglePassword');
            if (togglePassword) {
                const password = document.getElementById('password');
                
                togglePassword.addEventListener('click', function() {
                    const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
                    password.setAttribute('type', type);
                    
                    // Cambiar el icono
                    this.querySelector('i').classList.toggle('fa-eye');
                    this.querySelector('i').classList.toggle('fa-eye-slash');
                });
            }

            // Inicializar el toast
            const toastElement = document.getElementById('notificationToast');
            if (toastElement) {
                const toast = new bootstrap.Toast(toastElement);
                
                // Función para mostrar notificaciones
                window.showNotification = function(title, message) {
                    const toastTitle = document.getElementById('toastTitle');
                    const toastMessage = document.getElementById('toastMessage');
                    
                    if (toastTitle && toastMessage) {
                        toastTitle.textContent = title;
                        toastMessage.textContent = message;
                        toast.show();
                    }
                };
            }
            
            // Funcionalidad para el botón Exportar
            const btnExportar = document.getElementById('btnExportar');
            if (btnExportar) {
                btnExportar.addEventListener('click', function() {
                    // Crear un objeto para almacenar los datos
                    const datosExportar = {
                        usuarios_totales: <?php echo $total_usuarios; ?>,
                        usuarios_activos: <?php echo isset($usuarios_por_estado['activo']) ? $usuarios_por_estado['activo'] : 0; ?>,
                        solicitudes_pendientes: <?php echo isset($usuarios_por_estado['pendiente_aprobacion']) ? $usuarios_por_estado['pendiente_aprobacion'] : 0; ?>,
                        solicitudes_rechazadas: <?php echo isset($usuarios_por_estado['rechazado']) ? $usuarios_por_estado['rechazado'] : 0; ?>
                    };
                    
                    // Convertir a CSV
                    let csvContent = 'data:text/csv;charset=utf-8,\uFEFF';
                    csvContent += 'Métrica,Valor\n';
                    for (const [key, value] of Object.entries(datosExportar)) {
                        const formattedKey = key.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
                        csvContent += formattedKey + ',' + value + '\n';
                    }
                    
                    // Crear un enlace para descargar el archivo
                    const encodedUri = encodeURI(csvContent);
                    const link = document.createElement('a');
                    link.setAttribute('href', encodedUri);
                    link.setAttribute('download', 'estadisticas_dashboard_' + new Date().toISOString().split('T')[0] + '.csv');
                    document.body.appendChild(link);
                    
                    // Simular clic en el enlace para iniciar la descarga
                    link.click();
                    document.body.removeChild(link);
                    
                    // Mostrar notificación
                    if (window.showNotification) {
                        window.showNotification('Exportación Exitosa', 'Los datos han sido exportados correctamente en formato CSV.');
                    }
                });
            }
            
            // Funcionalidad para el botón Imprimir
            const btnImprimir = document.getElementById('btnImprimir');
            if (btnImprimir) {
                btnImprimir.addEventListener('click', function() {
                    // Mostrar notificación antes de imprimir
                    if (window.showNotification) {
                        window.showNotification('Preparando Impresión', 'Se abrirá el diálogo de impresión en breve...');
                    }
                    
                    // Pequeño retraso para que se muestre la notificación antes de imprimir
                    setTimeout(function() {
                        window.print();
                    }, 1000);
                });
            }
            
            // Funcionalidad para el filtro de fecha
            const filtrosFecha = document.querySelectorAll('.filtro-fecha');
            const textoFiltroFecha = document.getElementById('textoFiltroFecha');
            
            if (filtrosFecha.length > 0 && textoFiltroFecha) {
                filtrosFecha.forEach(function(filtro) {
                    filtro.addEventListener('click', function(e) {
                        e.preventDefault();
                        const periodo = this.getAttribute('data-periodo');
                        textoFiltroFecha.textContent = this.textContent;
                        
                        // Aquí implementaríamos la lógica para filtrar los datos según el período seleccionado
                        // Por ahora solo actualizamos el texto del botón
                        console.log('Filtro seleccionado:', periodo);
                        
                        // Ejemplo de cómo podríamos implementar el filtrado
                        filtrarDatosPorPeriodo(periodo);
                        
                        // Mostrar notificación
                        if (window.showNotification) {
                            window.showNotification('Filtro Aplicado', 'Los datos han sido filtrados para: ' + this.textContent);
                        }
                    });
                });
            }
            
            // Función para filtrar datos por período
        function filtrarDatosPorPeriodo(periodo) {
            // Esta función simularía el filtrado de datos según el período seleccionado
            // En una implementación real, aquí haríamos una petición AJAX al servidor
            // o filtraríamos los datos ya cargados en la página
            
            // Por ahora solo mostramos un mensaje en la consola
            switch(periodo) {
                case 'hoy':
                    console.log('Filtrando datos para hoy');
                    break;
                case 'esta-semana':
                    console.log('Filtrando datos para esta semana');
                    break;
                case 'este-mes':
                    console.log('Filtrando datos para este mes');
                    break;
                case 'este-año':
                    console.log('Filtrando datos para este año');
                    break;
                case 'todo':
                    console.log('Mostrando todos los datos');
                    break;
                default:
                    console.log('Período no reconocido');
            }
            
            // Aquí iría el código para actualizar las estadísticas y tablas según el filtro
        }
        
        // Mejorar la experiencia del usuario con los botones de acciones
        const botonesAcciones = document.querySelectorAll('a[href*="ver_usuario.php"]');
        botonesAcciones.forEach(function(boton) {
            boton.addEventListener('click', function(e) {
                // Agregar indicador visual de carga
                const icono = this.querySelector('i');
                if (icono) {
                    icono.classList.remove('fa-eye');
                    icono.classList.add('fa-spinner', 'fa-spin');
                }
                
                // Mostrar notificación
                if (window.showNotification) {
                    window.showNotification('Cargando', 'Abriendo detalles del usuario...');
                }
                
                // Permitir que la navegación continúe normalmente
                // El indicador se restablecerá cuando se cargue la nueva página
            });
        });
        });
    </script>
    <script>
    // ========== SISTEMA DE SEGURIDAD DE SESIONES PARA ADMINISTRADORES ==========
    <?php if (isset($_SESSION['usuario_id']) && $_SESSION['usuario_tipo'] == 'admin'): ?>
    // Cargar el sistema de seguridad de sesiones
    // Solo inicializar el sistema de seguridad si hay una sesión activa
    <?php if (isset($_SESSION['admin_id']) && isset($_SESSION['admin_usuario'])): ?>
    const adminSessionScript = document.createElement('script');
    adminSessionScript.src = '../js/session_security.js';
    adminSessionScript.onload = function() {
        // Inicializar el sistema de seguridad para administradores
        const sessionSecurity = new SessionSecurity({
            validateUrl: '../functions/validate_session.php',
            heartbeatUrl: '../functions/session_heartbeat.php',
            logoutUrl: 'logout.php',
            validateInterval: 60000, // 1 minuto
            heartbeatInterval: 300000, // 5 minutos
            enableBeforeUnload: true,
            enableVisibilityChange: true,
            debug: true // Habilitado para diagnóstico
        });
        
        sessionSecurity.init();
        
        // Log de inicialización
        console.log('[SESSION] Sistema de seguridad de sesiones inicializado en Panel Admin');
        
        // Configurar eventos específicos para administradores
        sessionSecurity.onSessionExpired = function() {
            alert('Tu sesión de administrador ha expirado por seguridad. Serás redirigido al login.');
            window.location.href = '../login.php?mensaje=admin_session_expired';
        };
        
        sessionSecurity.onSessionInvalid = function() {
            alert('Tu sesión de administrador no es válida. Por favor, inicia sesión nuevamente.');
            window.location.href = '../login.php?mensaje=admin_session_invalid';
        };
    };
    document.head.appendChild(adminSessionScript);
    <?php else: ?>
    // No hay sesión activa - no inicializar sistema de seguridad
    console.log('[SESSION] No hay sesión activa - sistema de seguridad no inicializado');
    <?php endif; ?>
    <?php endif; ?>
    </script>
</body>
</html>