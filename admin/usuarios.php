<?php
// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../config/session_config.php';
session_start();
require_once '../config/database.php';
require_once '../functions/email.php';
require_once '../functions/validation.php';
require_once 'includes/permisos.php';
require_once 'includes/session_validator.php';

// Aplicar validación de sesión segura (sin validaciones estrictas)
validar_sesion_segura();

// Validar sesión de administrador de forma robusta
validarSesionORedireccionar($conn, 'acceso_denegado');

// Verificar permisos para gestionar usuarios (con manejo de errores)
$admin_id = $_SESSION['admin_id'];

// Verificar si tiene permisos para gestionar usuarios usando MySQLi
$stmt = $conn->prepare("
    SELECT COUNT(*) FROM admin_permisos ap 
    JOIN permisos p ON ap.permiso_id = p.id 
    WHERE ap.admin_id = ? AND p.nombre = 'gestionar_usuarios' AND ap.activo = 1
");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$result = $stmt->get_result();
$tiene_permisos = $result->fetch_row()[0] > 0;

// Verificar si es superadministrador
$stmt = $conn->prepare("SELECT nivel FROM administradores WHERE id = ?");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$result = $stmt->get_result();
$admin_data = $result->fetch_assoc();
$es_superadmin = $admin_data && $admin_data['nivel'] === 'superadmin';

if (!$tiene_permisos && !$es_superadmin) {
    header('Location: index.php?error=sin_permisos');
    exit;
}

// Obtener información del administrador
$admin_id = $_SESSION['usuario_id'];
$admin_nombre = $_SESSION['usuario_nombre'];
$admin_nivel = $_SESSION['usuario_nivel'];

// Procesar acciones
if (isset($_GET['action'])) {
    $action = $_GET['action'];
    $usuario_id = isset($_GET['id']) ? intval($_GET['id']) : 0;
    $tipo_usuario = isset($_GET['tipo']) ? $_GET['tipo'] : '';
    // Si no viene el tipo, buscarlo en ambas tablas
    if (!$tipo_usuario && $usuario_id > 0) {
        $stmt = $conn->prepare("SELECT id FROM usuarios_internos WHERE id = ?");
        $stmt->bind_param("i", $usuario_id);
        $stmt->execute();
        $result = $stmt->get_result();
        if ($result && $result->num_rows > 0) {
            $tipo_usuario = 'institucional';
        } else {
            $stmt = $conn->prepare("SELECT id FROM usuarios_externos WHERE id = ?");
            $stmt->bind_param("i", $usuario_id);
            $stmt->execute();
            $result = $stmt->get_result();
            if ($result && $result->num_rows > 0) {
                $tipo_usuario = 'externo';
            }
        }
    }
    // Aprobar usuario
    if ($action === 'aprobar' && $usuario_id > 0) {
        if ($tipo_usuario == 'institucional') {
            $stmt = $conn->prepare("SELECT nombre, apellidos, email, rol, password FROM usuarios_internos WHERE id = ?");
            $stmt->bind_param("i", $usuario_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $usuario = $result->fetch_assoc();
            if ($usuario) {
                $stmt = $conn->prepare("UPDATE usuarios_internos SET estado = 'activo' WHERE id = ?");
                $stmt->bind_param("i", $usuario_id);
                if ($stmt->execute()) {
                    // Si el usuario es administrativo, crear registro en tabla administradores
                    if ($usuario['rol'] == 'administrativo') {
                        // Verificar si ya existe un registro de administrador para este usuario
                        $stmt_check = $conn->prepare("SELECT id FROM administradores WHERE usuario_interno_id = ?");
                        $stmt_check->bind_param("i", $usuario_id);
                        $stmt_check->execute();
                        $result_check = $stmt_check->get_result();
                        
                        if ($result_check->num_rows == 0) {
                            // Solo crear el registro si no existe
                            $nombre_completo = trim($usuario['nombre'] . ' ' . $usuario['apellidos']);
                            // Copiar la contraseña del usuario interno al administrador
                            $stmt_admin = $conn->prepare("INSERT INTO administradores (usuario_interno_id, nombre, email, password, nivel, activo, fecha_registro, fecha_creacion) VALUES (?, ?, ?, ?, 'admin', 1, NOW(), NOW())");
                            $stmt_admin->bind_param("isss", $usuario_id, $nombre_completo, $usuario['email'], $usuario['password']);
                            if (!$stmt_admin->execute()) {
                                $_SESSION['mensaje'] = "Error al crear registro de administrador: " . $stmt_admin->error;
                                $_SESSION['mensaje_tipo'] = "danger";
                                header('Location: usuarios.php');
                                exit;
                            }
                        } else {
                            // Si ya existe, solo activar el usuario
                            $stmt_update = $conn->prepare("UPDATE administradores SET activo = 1 WHERE usuario_interno_id = ?");
                            $stmt_update->bind_param("i", $usuario_id);
                            $stmt_update->execute();
                        }
                    }
                    enviarCorreoAprobacion($usuario['nombre'], $usuario['email']);
                    $_SESSION['mensaje'] = "Usuario aprobado correctamente";
                    $_SESSION['mensaje_tipo'] = "success";
                } else {
                    $_SESSION['mensaje'] = "Error al aprobar el usuario";
                    $_SESSION['mensaje_tipo'] = "danger";
                }
            }
        } else if ($tipo_usuario == 'externo') {
            $stmt = $conn->prepare("SELECT nombre, email FROM usuarios_externos WHERE id = ?");
            $stmt->bind_param("i", $usuario_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $usuario = $result->fetch_assoc();
            if ($usuario) {
                $stmt = $conn->prepare("UPDATE usuarios_externos SET estado = 'activo' WHERE id = ?");
                $stmt->bind_param("i", $usuario_id);
                if ($stmt->execute()) {
                    enviarCorreoAprobacion($usuario['nombre'], $usuario['email']);
                    $_SESSION['mensaje'] = "Usuario aprobado correctamente";
                    $_SESSION['mensaje_tipo'] = "success";
                } else {
                    $_SESSION['mensaje'] = "Error al aprobar el usuario";
                    $_SESSION['mensaje_tipo'] = "danger";
                }
            }
        }
        header('Location: usuarios.php');
        exit;
    }
    // Rechazar usuario
    if ($action === 'rechazar' && $usuario_id > 0 && isset($_POST['motivo'])) {
        $motivo = trim($_POST['motivo']);
        if (empty($motivo)) {
            $_SESSION['mensaje'] = "Debe proporcionar un motivo para rechazar al usuario";
            $_SESSION['mensaje_tipo'] = "danger";
            header('Location: usuarios.php');
            exit;
        }
        if ($tipo_usuario == 'institucional') {
            $stmt = $conn->prepare("SELECT nombre, email FROM usuarios_internos WHERE id = ?");
            $stmt->bind_param("i", $usuario_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $usuario = $result->fetch_assoc();
            if ($usuario) {
                $stmt = $conn->prepare("UPDATE usuarios_internos SET estado = 'rechazado', motivo = ? WHERE id = ?");
                $stmt->bind_param("si", $motivo, $usuario_id);
                if ($stmt->execute()) {
                    enviarCorreoRechazo($usuario['nombre'], $usuario['email'], $motivo);
                    $_SESSION['mensaje'] = "Usuario rechazado correctamente";
                    $_SESSION['mensaje_tipo'] = "success";
                } else {
                    $_SESSION['mensaje'] = "Error al rechazar el usuario";
                    $_SESSION['mensaje_tipo'] = "danger";
                }
            }
        } else if ($tipo_usuario == 'externo') {
            $stmt = $conn->prepare("SELECT nombre, email FROM usuarios_externos WHERE id = ?");
            $stmt->bind_param("i", $usuario_id);
            $stmt->execute();
            $result = $stmt->get_result();
            $usuario = $result->fetch_assoc();
            if ($usuario) {
                $stmt = $conn->prepare("UPDATE usuarios_externos SET estado = 'rechazado', motivo = ? WHERE id = ?");
                $stmt->bind_param("si", $motivo, $usuario_id);
                if ($stmt->execute()) {
                    enviarCorreoRechazo($usuario['nombre'], $usuario['email'], $motivo);
                    $_SESSION['mensaje'] = "Usuario rechazado correctamente";
                    $_SESSION['mensaje_tipo'] = "success";
                } else {
                    $_SESSION['mensaje'] = "Error al rechazar el usuario";
                    $_SESSION['mensaje_tipo'] = "danger";
                }
            }
        }
        header('Location: usuarios.php');
        exit;
    }
    // Deshabilitar usuario
    if ($action === 'deshabilitar' && $usuario_id > 0) {
        if ($tipo_usuario == 'institucional') {
            $stmt = $conn->prepare("UPDATE usuarios_internos SET estado = 'deshabilitado' WHERE id = ?");
            $stmt->bind_param("i", $usuario_id);
            if ($stmt->execute()) {
                $_SESSION['mensaje'] = "Usuario deshabilitado correctamente";
                $_SESSION['mensaje_tipo'] = "warning";
            } else {
                $_SESSION['mensaje'] = "Error al deshabilitar el usuario";
                $_SESSION['mensaje_tipo'] = "danger";
            }
        } else if ($tipo_usuario == 'externo') {
            $stmt = $conn->prepare("UPDATE usuarios_externos SET estado = 'deshabilitado' WHERE id = ?");
            $stmt->bind_param("i", $usuario_id);
            if ($stmt->execute()) {
                $_SESSION['mensaje'] = "Usuario deshabilitado correctamente";
                $_SESSION['mensaje_tipo'] = "warning";
            } else {
                $_SESSION['mensaje'] = "Error al deshabilitar el usuario";
                $_SESSION['mensaje_tipo'] = "danger";
            }
        }
        header('Location: usuarios.php');
        exit;
    }
    // Habilitar usuario
    if ($action === 'habilitar' && $usuario_id > 0) {
        if ($tipo_usuario == 'institucional') {
            $stmt = $conn->prepare("UPDATE usuarios_internos SET estado = 'activo' WHERE id = ?");
            $stmt->bind_param("i", $usuario_id);
            if ($stmt->execute()) {
                $_SESSION['mensaje'] = "Usuario habilitado correctamente";
                $_SESSION['mensaje_tipo'] = "success";
            } else {
                $_SESSION['mensaje'] = "Error al habilitar el usuario";
                $_SESSION['mensaje_tipo'] = "danger";
            }
        } else if ($tipo_usuario == 'externo') {
            $stmt = $conn->prepare("UPDATE usuarios_externos SET estado = 'activo' WHERE id = ?");
            $stmt->bind_param("i", $usuario_id);
            if ($stmt->execute()) {
                $_SESSION['mensaje'] = "Usuario habilitado correctamente";
                $_SESSION['mensaje_tipo'] = "success";
            } else {
                $_SESSION['mensaje'] = "Error al habilitar el usuario";
                $_SESSION['mensaje_tipo'] = "danger";
            }
        }
        header('Location: usuarios.php');
        exit;
    }
    // Eliminar usuario
    if ($action === 'eliminar' && $usuario_id > 0) {
        try {
            $conn->begin_transaction();
            
            if ($tipo_usuario == 'institucional') {
                // Verificar si el usuario es administrador antes de eliminar
                $stmt_check_admin = $conn->prepare("SELECT id, nivel FROM administradores WHERE usuario_interno_id = ? AND activo = 1");
                $stmt_check_admin->bind_param("i", $usuario_id);
                $stmt_check_admin->execute();
                $admin_result = $stmt_check_admin->get_result();
                $es_administrador = $admin_result->num_rows > 0;
                $admin_data = $es_administrador ? $admin_result->fetch_assoc() : null;
                
                // Si es superadmin, verificar que no sea el último
                if ($es_administrador && $admin_data['nivel'] === 'superadmin') {
                    $stmt_count_superadmins = $conn->prepare("SELECT COUNT(*) as total FROM administradores WHERE nivel = 'superadmin' AND activo = 1");
                    $stmt_count_superadmins->execute();
                    $count_result = $stmt_count_superadmins->get_result();
                    $total_superadmins = $count_result->fetch_assoc()['total'];
                    
                    if ($total_superadmins <= 1) {
                        $_SESSION['mensaje'] = "No se puede eliminar el último superadministrador del sistema";
                        $_SESSION['mensaje_tipo'] = "danger";
                        $conn->rollback();
                        header('Location: usuarios.php');
                        exit;
                    }
                }
                
                // Registrar la eliminación en el log si es administrador
                if ($es_administrador) {
                    $stmt_log = $conn->prepare("INSERT INTO log_administradores (admin_id, accion, modulo, detalles) VALUES (?, 'eliminar_usuario_administrador', 'usuarios', ?)");
                    $detalles = json_encode(['usuario_eliminado_id' => $usuario_id, 'admin_eliminado_id' => $admin_data['id'], 'eliminado_por' => $admin_id]);
                    $stmt_log->bind_param("is", $admin_id, $detalles);
                    $stmt_log->execute();
                }
                
                // Eliminar usuario interno (las relaciones CASCADE se encargarán del resto)
                $stmt = $conn->prepare("DELETE FROM usuarios_internos WHERE id = ?");
                $stmt->bind_param("i", $usuario_id);
                
                if ($stmt->execute()) {
                    $conn->commit();
                    if ($es_administrador) {
                        $_SESSION['mensaje'] = "Usuario y administrador eliminados correctamente. Todas las relaciones han sido actualizadas automáticamente.";
                    } else {
                        $_SESSION['mensaje'] = "Usuario eliminado correctamente";
                    }
                    $_SESSION['mensaje_tipo'] = "success";
                } else {
                    $conn->rollback();
                    $_SESSION['mensaje'] = "Error al eliminar el usuario";
                    $_SESSION['mensaje_tipo'] = "danger";
                }
                
            } else if ($tipo_usuario == 'externo') {
                // Para usuarios externos, simplemente eliminar
                $stmt = $conn->prepare("DELETE FROM usuarios_externos WHERE id = ?");
                $stmt->bind_param("i", $usuario_id);
                
                if ($stmt->execute()) {
                    $conn->commit();
                    $_SESSION['mensaje'] = "Usuario eliminado correctamente";
                    $_SESSION['mensaje_tipo'] = "success";
                } else {
                    $conn->rollback();
                    $_SESSION['mensaje'] = "Error al eliminar el usuario";
                    $_SESSION['mensaje_tipo'] = "danger";
                }
            }
            
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['mensaje'] = "Error al eliminar usuario: " . $e->getMessage();
            $_SESSION['mensaje_tipo'] = "danger";
        }
        
        header('Location: usuarios.php');
        exit;
    }
}



// Filtros
$filtro_tipo = isset($_GET['tipo']) ? htmlspecialchars($_GET['tipo'], ENT_QUOTES, 'UTF-8') : '';
$filtro_estado = isset($_GET['estado']) ? htmlspecialchars($_GET['estado'], ENT_QUOTES, 'UTF-8') : '';
$filtro_rol = isset($_GET['rol']) ? htmlspecialchars($_GET['rol'], ENT_QUOTES, 'UTF-8') : '';

// Inicializar arrays de usuarios
$usuarios_internos = [];
$usuarios_externos = [];

// Preparar filtro de búsqueda
$busqueda = isset($_GET['busqueda']) ? trim($_GET['busqueda']) : '';

// Obtener usuarios internos con estados ENUM correctos
if (empty($filtro_tipo) || $filtro_tipo === 'institucional') {
    $sql_internos = "SELECT id, nombre, apellidos, email, rol, 'institucional' AS tipo, estado, fecha_registro FROM usuarios_internos WHERE estado IN ('pendiente_verificacion', 'pendiente_aprobacion', 'activo', 'rechazado', 'deshabilitado')";
    $where_internos = [];
    $params_internos = [];
    $types_internos = "";
    
    if (!empty($filtro_estado)) {
        $where_internos[] = "estado = ?";
        $params_internos[] = $filtro_estado;
        $types_internos .= "s";
    }
    if (!empty($filtro_rol)) {
        $where_internos[] = "rol = ?";
        $params_internos[] = $filtro_rol;
        $types_internos .= "s";
    }
    
    // Agregar filtro de búsqueda por nombre completo o correo
    if (!empty($busqueda)) {
        $where_internos[] = "(CONCAT(nombre, ' ', apellidos) LIKE ? OR email LIKE ?)";
        $params_internos[] = "%$busqueda%";
        $params_internos[] = "%$busqueda%";
        $types_internos .= "ss";
    }
    
    if (!empty($where_internos)) {
        $sql_internos .= " AND " . implode(" AND ", $where_internos);
    }
    $sql_internos .= " ORDER BY fecha_registro DESC";
    $stmt_internos = $conn->prepare($sql_internos);
    if (!empty($params_internos)) {
        $stmt_internos->bind_param($types_internos, ...$params_internos);
    }
    $stmt_internos->execute();
    $result_internos = $stmt_internos->get_result();
    $usuarios_internos = $result_internos->fetch_all(MYSQLI_ASSOC);
}

// Obtener usuarios externos con estados ENUM correctos
if (empty($filtro_tipo) || $filtro_tipo === 'externo') {
    // Los usuarios externos no tienen rol, así que si se filtra por rol, no incluir externos
    if (empty($filtro_rol)) {
        $sql_externos = "SELECT id, nombre, apellidos, email, NULL as rol, 'externo' AS tipo, estado, fecha_registro FROM usuarios_externos WHERE estado IN ('pendiente_verificacion', 'pendiente_aprobacion', 'activo', 'rechazado', 'deshabilitado')";
        $where_externos = [];
        $params_externos = [];
        $types_externos = "";
        
        if (!empty($filtro_estado)) {
            $where_externos[] = "estado = ?";
            $params_externos[] = $filtro_estado;
            $types_externos .= "s";
        }
        
        // Agregar filtro de búsqueda por nombre completo o correo
        if (!empty($busqueda)) {
            $where_externos[] = "(CONCAT(nombre, ' ', apellidos) LIKE ? OR email LIKE ?)";
            $params_externos[] = "%$busqueda%";
            $params_externos[] = "%$busqueda%";
            $types_externos .= "ss";
        }
        
        if (!empty($where_externos)) {
            $sql_externos .= " AND " . implode(" AND ", $where_externos);
        }
        $sql_externos .= " ORDER BY fecha_registro DESC";
        $stmt_externos = $conn->prepare($sql_externos);
        if (!empty($params_externos)) {
            $stmt_externos->bind_param($types_externos, ...$params_externos);
        }
        $stmt_externos->execute();
        $result_externos = $stmt_externos->get_result();
        $usuarios_externos = $result_externos->fetch_all(MYSQLI_ASSOC);
    }
}

// Unificar ambos tipos de usuarios para mostrar en la tabla
$usuarios = array_merge($usuarios_internos, $usuarios_externos);

// Obtener contadores para el sidebar
$stmt_count_internos = $conn->prepare("SELECT COUNT(*) as total FROM usuarios_internos WHERE estado = 'pendiente_aprobacion'");
$stmt_count_internos->execute();
$result_count_internos = $stmt_count_internos->get_result();
$count_internos = $result_count_internos->fetch_assoc()['total'];

$stmt_count_externos = $conn->prepare("SELECT COUNT(*) as total FROM usuarios_externos WHERE estado = 'pendiente_aprobacion'");
$stmt_count_externos->execute();
$result_count_externos = $stmt_count_externos->get_result();
$count_externos = $result_count_externos->fetch_assoc()['total'];

$num_pendientes = $count_internos + $count_externos;


?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Usuarios - Ecosistema VIDA UG</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Estilos unificados del panel de administración -->
    <link rel="stylesheet" href="includes/admin_styles.css">
    <style>
        /* Estilos específicos para gestión de usuarios */
        .filter-card {
            background-color: white;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .table-responsive {
            background-color: white;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        /* Responsive específico para usuarios */
        @media (max-width: 768px) {
            .table-responsive {
                font-size: 0.875rem;
            }
        }
        
        /* Corrección definitiva para el parpadeo del modal */
        .modal {
            transition: none !important;
        }
        
        .modal.fade {
            transition: none !important;
        }
        
        .modal-backdrop {
            transition: none !important;
        }
        
        /* Prevenir múltiples clics y estabilizar botones */
        .btn-group .btn {
            transition: all 0.2s ease;
        }
        
        .btn-group .btn:disabled {
            opacity: 0.6;
            pointer-events: none;
        }
        
        /* Estabilizar la visualización del modal */
        .modal-dialog {
            margin: 1.75rem auto;
            transform: none !important;
            transition: none !important;
        }
        
        /* Mejorar la visualización de botones de acción */
        .btn-outline-primary {
            border-width: 1px;
            transition: all 0.2s ease;
        }
        
        .btn-outline-primary:hover {
            transform: none;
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
                            <i class="fas fa-user"></i> <?php echo htmlspecialchars($admin_nombre); ?>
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
                <?php if (!empty($_SESSION['mensaje'])): ?>
                    <?php echo mostrarAlerta($_SESSION['mensaje'], $_SESSION['mensaje_tipo'] ?? 'info'); ?>
                    <?php unset($_SESSION['mensaje'], $_SESSION['mensaje_tipo']); ?>
                <?php endif; ?>
                
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h1 class="h3">Gestión de Usuarios</h1>
                </div>
                
                <!-- Filtros -->
                <div class="filter-card">
                    <form action="" method="GET" class="row g-3">
                        <div class="col-md-3">
                            <label for="tipo" class="form-label">Tipo de Usuario</label>
                            <select name="tipo" id="tipo" class="form-select">
                                <option value="">Todos</option>
                                <option value="institucional" <?php echo $filtro_tipo === 'institucional' ? 'selected' : ''; ?>>Institucional</option>
                                <option value="externo" <?php echo $filtro_tipo === 'externo' ? 'selected' : ''; ?>>Externo</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="rol" class="form-label">Rol</label>
                            <select name="rol" id="rol" class="form-select">
                                <option value="">Todos los roles</option>
                                <option value="docente" <?php echo $filtro_rol === 'docente' ? 'selected' : ''; ?>>Docente</option>
                                <option value="estudiante" <?php echo $filtro_rol === 'estudiante' ? 'selected' : ''; ?>>Estudiante</option>
                                <option value="administrativo" <?php echo $filtro_rol === 'administrativo' ? 'selected' : ''; ?>>Administrativo</option>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label for="estado" class="form-label">Estado</label>
                            <select name="estado" id="estado" class="form-select">
                                <option value="">Todos</option>
                                <option value="pendiente_aprobacion" <?php echo $filtro_estado === 'pendiente_aprobacion' ? 'selected' : ''; ?>>Pendiente de Aprobación</option>
                                <option value="activo" <?php echo $filtro_estado === 'activo' ? 'selected' : ''; ?>>Activo</option>
                                <option value="rechazado" <?php echo $filtro_estado === 'rechazado' ? 'selected' : ''; ?>>Rechazado</option>
                            </select>
                        </div>
                        <div class="col-md-3 d-flex align-items-end">
                            <button type="submit" class="btn btn-primary me-2"><i class="fas fa-filter"></i> Filtrar</button>
                            <a href="usuarios.php" class="btn btn-outline-secondary"><i class="fas fa-sync-alt"></i> Limpiar</a>
                        </div>
                    </form>
                </div>
                
                <!-- Formulario de búsqueda -->
                <div class="row mb-4">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="fas fa-search me-2"></i>Buscar Usuarios</h5>
                            </div>
                            <div class="card-body">
                                <form method="GET" action="" class="row g-3">
                                    <!-- Mantener filtros existentes -->
                                    <?php if (!empty($filtro_tipo)): ?>
                                    <input type="hidden" name="tipo" value="<?php echo htmlspecialchars($filtro_tipo); ?>">
                                    <?php endif; ?>
                                    <?php if (!empty($filtro_rol)): ?>
                                    <input type="hidden" name="rol" value="<?php echo htmlspecialchars($filtro_rol); ?>">
                                    <?php endif; ?>
                                    <?php if (!empty($filtro_estado)): ?>
                                    <input type="hidden" name="estado" value="<?php echo htmlspecialchars($filtro_estado); ?>">
                                    <?php endif; ?>
                                    
                                    <div class="col-md-8">
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="fas fa-search"></i></span>
                                            <input type="text" class="form-control" name="busqueda" id="busqueda" 
                                                   placeholder="Buscar por nombre completo o correo electrónico..." 
                                                   value="<?php echo isset($_GET['busqueda']) ? htmlspecialchars($_GET['busqueda']) : ''; ?>">
                                        </div>
                                        <small class="form-text text-muted mt-1">
                                            <i class="fas fa-info-circle me-1"></i>
                                            Busque por nombre completo (ej: "Juan Pérez") o correo electrónico (ej: "juan@ejemplo.com")
                                        </small>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="d-grid gap-2 d-md-flex">
                                            <button type="submit" class="btn btn-primary flex-fill">
                                                <i class="fas fa-search me-1"></i>Buscar
                                            </button>
                                            <?php if (isset($_GET['busqueda']) && !empty($_GET['busqueda'])): ?>
                                            <a href="usuarios.php<?php echo !empty($filtro_tipo) || !empty($filtro_rol) || !empty($filtro_estado) ? '?' . http_build_query(array_filter(['tipo' => $filtro_tipo, 'rol' => $filtro_rol, 'estado' => $filtro_estado])) : ''; ?>" class="btn btn-outline-secondary">
                                                <i class="fas fa-times me-1"></i>Limpiar
                                            </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </form>
                                <?php if (isset($_GET['busqueda']) && !empty($_GET['busqueda'])): ?>
                                <div class="mt-3">
                                    <div class="alert alert-info mb-0">
                                        <i class="fas fa-search me-2"></i>
                                        Mostrando resultados para: <strong>"<?php echo htmlspecialchars($_GET['busqueda']); ?>"</strong>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Tabla de usuarios -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">Gestión de Usuarios</h5>
                    </div>
                    <div class="card-body p-4">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>ID</th>
                                        <th>Nombre</th>
                                        <th>Email</th>
                                        <th>Tipo</th>
                                        <th>Rol</th>
                                        <th>Estado</th>
                                        <th>Fecha de Registro</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (empty($usuarios)): ?>
                                    <tr>
                                        <td colspan="8" class="text-center">No se encontraron usuarios</td>
                                    </tr>
                                    <?php else: ?>
                                    <?php foreach ($usuarios as $usuario): ?>
                                    <?php 
                                        // Crear un identificador único que combine tipo e ID para evitar conflictos
                                        $usuario_unique_id = $usuario['tipo'] . '_' . $usuario['id'];
                                    ?>
                                    <tr>
                                        <td><?php echo $usuario['id']; ?></td>
                                        <td><?php echo htmlspecialchars($usuario['nombre'] . ' ' . $usuario['apellidos']); ?></td>
                                        <td><?php echo htmlspecialchars($usuario['email']); ?></td>
                                        <td>
                                            <span class="badge <?php echo $usuario['tipo'] === 'institucional' ? 'badge-institutional' : 'badge-external'; ?>">
                                                <?php echo ucfirst($usuario['tipo']); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php 
                                            // Mejorar la lógica de visualización del rol
                                            if ($usuario['tipo'] === 'externo') {
                                                echo '<span class="text-muted">N/A</span>';
                                            } elseif (!empty($usuario['rol']) && trim($usuario['rol']) !== '') {
                                                echo '<span class="badge bg-info">' . ucfirst(htmlspecialchars($usuario['rol'])) . '</span>';
                                            } else {
                                                // Usuario interno sin rol asignado - esto debería ser corregido
                                                echo '<span class="badge bg-warning text-dark">Sin Rol</span>';
                                            }
                                            ?>
                                        </td>
                                        <td>
                                            <?php 
                                            $badge_class = '';
                                            $estado_texto = '';
                                            
                                            switch ($usuario['estado']) {
                                                case 'pendiente_aprobacion':
                                                    $badge_class = 'badge-pending';
                                                    $estado_texto = 'Pendiente';
                                                    break;
                                                case 'activo':
                                                    $badge_class = 'badge-active';
                                                    $estado_texto = 'Activo';
                                                    break;
                                                case 'rechazado':
                                                    $badge_class = 'badge-rejected';
                                                    $estado_texto = 'Rechazado';
                                                    break;
                                                case 'deshabilitado':
                                                    $badge_class = 'bg-secondary';
                                                    $estado_texto = 'Deshabilitado';
                                                    break;
                                                default:
                                                    $badge_class = 'bg-secondary';
                                                    $estado_texto = ucfirst($usuario['estado']);
                                            }
                                            ?>
                                            <span class="badge <?php echo $badge_class; ?>">
                                                <?php echo $estado_texto; ?>
                                            </span>
                                        </td>
                                        <td><?php echo date('d/m/Y H:i', strtotime($usuario['fecha_registro'])); ?></td>
                                        <td>
                                            <div class="btn-group">
                                                <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#detalleModal<?php echo $usuario_unique_id; ?>">
                                                    <i class="fas fa-eye"></i>
                                                </button>
                                                
                                                <?php if ($usuario['estado'] !== 'activo'): ?>
                                                <a href="usuarios.php?action=aprobar&id=<?php echo $usuario['id']; ?>&tipo=<?php echo $usuario['tipo']; ?>" class="btn btn-sm btn-primary me-1" onclick="return confirmarAccion('aprobar', '<?php echo htmlspecialchars($usuario['nombre'] . ' ' . $usuario['apellidos'], ENT_QUOTES); ?>')">
                                                    <i class="fas fa-check"></i> Aprobar
                                                </a>
                                                <?php endif; ?>
                                                <?php if ($usuario['estado'] !== 'rechazado'): ?>
                                                <button type="button" class="btn btn-sm btn-gold" onclick="mostrarFormularioRechazo(<?php echo $usuario['id']; ?>, '<?php echo $usuario['tipo']; ?>', '<?php echo htmlspecialchars($usuario['nombre'] . ' ' . $usuario['apellidos'], ENT_QUOTES); ?>')">
                                                    <i class="fas fa-times"></i> Rechazar
                                                </button>
                                                <?php endif; ?>
                                                <?php if ($usuario['estado'] !== 'deshabilitado'): ?>
                                                <a href="usuarios.php?action=deshabilitar&id=<?php echo $usuario['id']; ?>&tipo=<?php echo $usuario['tipo']; ?>" class="btn btn-sm btn-warning" onclick="return confirmarAccion('deshabilitar', '<?php echo htmlspecialchars($usuario['nombre'] . ' ' . $usuario['apellidos'], ENT_QUOTES); ?>')">
                                                    <i class="fas fa-user-slash"></i> Deshabilitar
                                                </a>
                                                <?php endif; ?>
                                                <?php if ($usuario['estado'] === 'deshabilitado'): ?>
                                                <a href="usuarios.php?action=habilitar&id=<?php echo $usuario['id']; ?>&tipo=<?php echo $usuario['tipo']; ?>" class="btn btn-sm btn-success" onclick="return confirmarAccion('habilitar', '<?php echo htmlspecialchars($usuario['nombre'] . ' ' . $usuario['apellidos'], ENT_QUOTES); ?>')">
                                                    <i class="fas fa-user-check"></i> Habilitar
                                                </a>
                                                <?php endif; ?>
                                                <a href="usuarios.php?action=eliminar&id=<?php echo $usuario['id']; ?>&tipo=<?php echo $usuario['tipo']; ?>" class="btn btn-sm btn-danger" onclick="return confirmarAccion('eliminar', '<?php echo htmlspecialchars($usuario['nombre'] . ' ' . $usuario['apellidos'], ENT_QUOTES); ?>')">
                                                    <i class="fas fa-trash"></i> Eliminar
                                                </a>
                                            </div>
                                            
                                            <!-- Modal de Detalles -->
                                            <div class="modal fade" id="detalleModal<?php echo $usuario_unique_id; ?>" tabindex="-1" aria-labelledby="detalleModalLabel<?php echo $usuario_unique_id; ?>" aria-hidden="true">
                                                <div class="modal-dialog">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title" id="detalleModalLabel<?php echo $usuario_unique_id; ?>">Detalles del Usuario</h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                        </div>
                                                        <div class="modal-body">
                                                            <div class="mb-3">
                                                                <h6>Información Personal</h6>
                                                                <p><strong>Nombre:</strong> <?php echo htmlspecialchars($usuario['nombre'] . ' ' . $usuario['apellidos']); ?></p>
                                                                <p><strong>Email:</strong> <?php echo htmlspecialchars($usuario['email']); ?></p>
                                                                <p><strong>Tipo de Usuario:</strong> <?php echo ucfirst($usuario['tipo']); ?></p>
                                                                <p><strong>Estado:</strong> <?php echo $estado_texto; ?></p>
                                                                <p><strong>Fecha de Registro:</strong> <?php echo date('d/m/Y H:i', strtotime($usuario['fecha_registro'])); ?></p>
                                                            </div>
                                                            
                                                            <?php if ($usuario['estado'] === 'rechazado' && isset($usuario['motivo'])): ?>
                                                            <div class="alert alert-danger">
                                                                <h6>Motivo de Rechazo:</h6>
                                                                <p><?php echo htmlspecialchars($usuario['motivo']); ?></p>
                                                            </div>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="modal-footer">
                                                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                            

                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>







    <!-- Modal para Rechazar Usuario -->
    <div class="modal fade" id="modalRechazo" tabindex="-1" aria-labelledby="modalRechazoLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title" id="modalRechazoLabel">
                        <i class="fas fa-user-times me-2"></i>Rechazar Usuario
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <strong>Usuario a rechazar:</strong> <span id="nombreUsuarioRechazo"></span>
                    </div>
                    <div class="mb-3">
                        <label for="motivoRechazo" class="form-label">
                            <strong>Motivo del rechazo:</strong>
                            <small class="text-muted">(Este motivo será enviado al usuario por correo electrónico)</small>
                        </label>
                        <textarea class="form-control" id="motivoRechazo" rows="4" 
                                placeholder="Ingrese el motivo detallado del rechazo..." required></textarea>
                    </div>
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        El usuario será notificado automáticamente por correo electrónico.
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        <i class="fas fa-times me-2"></i>Cancelar
                    </button>
                    <button type="button" class="btn btn-danger" onclick="confirmarRechazo()">
                        <i class="fas fa-user-times me-2"></i>Rechazar Usuario
                    </button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" defer></script>
    <script>
        // Sistema de alertas unificado para gestión de usuarios
        document.addEventListener('DOMContentLoaded', function() {
            console.log('Inicializando sistema de alertas para gestión de usuarios...');
            
            // Variables para control de clics
            let isProcessing = false;
            
            // Función para prevenir múltiples clics
            function preventMultipleClicks(element, duration = 2000) {
                if (isProcessing) return false;
                
                isProcessing = true;
                element.style.opacity = '0.6';
                element.style.pointerEvents = 'none';
                
                setTimeout(() => {
                    isProcessing = false;
                    element.style.opacity = '1';
                    element.style.pointerEvents = 'auto';
                }, duration);
                
                return true;
            }
            
            // Manejar eventos de modales solo para detalles (mantener funcionalidad existente)
            const modalButtons = document.querySelectorAll('button[data-bs-toggle="modal"]');
            modalButtons.forEach(function(button) {
                button.addEventListener('click', function(e) {
                    if (!preventMultipleClicks(this, 800)) {
                        e.preventDefault();
                        return false;
                    }
                    
                    const targetModal = this.getAttribute('data-bs-target');
                    const modalElement = document.querySelector(targetModal);
                    
                    if (modalElement) {
                        setTimeout(() => {
                            const modal = new bootstrap.Modal(modalElement, {
                                backdrop: 'static',
                                keyboard: true,
                                focus: true
                            });
                            modal.show();
                        }, 50);
                        e.preventDefault();
                    }
                });
            });
            
            console.log('Sistema de alertas inicializado correctamente.');
        });
        
        // Función para confirmar acciones con alertas consistentes
        function confirmarAccion(accion, nombreUsuario) {
            let mensaje = '';
            let titulo = '';
            
            switch(accion) {
                case 'aprobar':
                    titulo = 'Confirmar Aprobación';
                    mensaje = `¿Está seguro de que desea aprobar al usuario "${nombreUsuario}"?\n\nEsta acción activará la cuenta del usuario y le permitirá acceder al sistema.`;
                    break;
                case 'deshabilitar':
                    titulo = 'Confirmar Deshabilitación';
                    mensaje = `¿Está seguro de que desea deshabilitar al usuario "${nombreUsuario}"?\n\nEl usuario no podrá acceder al sistema hasta que sea reactivado.`;
                    break;
                case 'habilitar':
                    titulo = 'Confirmar Habilitación';
                    mensaje = `¿Está seguro de que desea habilitar al usuario "${nombreUsuario}"?\n\nEl usuario podrá acceder nuevamente al sistema.`;
                    break;
                case 'eliminar':
                    titulo = 'Confirmar Eliminación';
                    mensaje = `¿Está seguro de que desea eliminar al usuario "${nombreUsuario}"?\n\n⚠️ ADVERTENCIA: Esta acción NO se puede deshacer.\nTodos los datos del usuario serán eliminados permanentemente.`;
                    break;
                default:
                    return confirm('¿Está seguro de realizar esta acción?');
            }
            
            return confirm(mensaje);
        }
        
        // Función para mostrar formulario de rechazo con prompt
        let currentUserId, currentTipoUsuario, currentNombreUsuario;
        
        function mostrarFormularioRechazo(usuarioId, tipoUsuario, nombreUsuario) {
            currentUserId = usuarioId;
            currentTipoUsuario = tipoUsuario;
            currentNombreUsuario = nombreUsuario;
            
            document.getElementById('nombreUsuarioRechazo').textContent = nombreUsuario;
            document.getElementById('motivoRechazo').value = '';
            
            const modal = new bootstrap.Modal(document.getElementById('modalRechazo'));
            modal.show();
            
            return false;
        }
        
        function confirmarRechazo() {
            const motivo = document.getElementById('motivoRechazo').value.trim();
            
            if (motivo === '') {
                alert('Error: Debe proporcionar un motivo para rechazar al usuario.');
                return false;
            }
            
            // Crear formulario dinámico para enviar los datos
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = `usuarios.php?action=rechazar&id=${currentUserId}&tipo=${currentTipoUsuario}`;
            
            const motivoInput = document.createElement('input');
            motivoInput.type = 'hidden';
            motivoInput.name = 'motivo';
            motivoInput.value = motivo;
            
            form.appendChild(motivoInput);
            document.body.appendChild(form);
            form.submit();
        }
    </script>
</body>
</html>