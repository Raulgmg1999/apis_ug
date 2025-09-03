<?php
// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../config/session_config.php';
session_start();
require_once '../config/database.php';
require_once 'includes/permisos.php';

// Verificar si el usuario está logueado y es administrador
if (!isset($_SESSION['usuario_id']) || $_SESSION['usuario_tipo'] != 'admin') {
    header('Location: ../login.php');
    exit();
}

// Aplicar validaciones de seguridad de sesión
validar_sesion_segura();

$admin_id = $_SESSION['usuario_id'];
$admin_nombre = $_SESSION['admin_nombre'] ?? 'Administrador';

// Verificar que solo los superadministradores puedan acceder
if (!esSuperAdmin($conn, $admin_id)) {
    header('Location: index.php?error=sin_permisos');
    exit();
}

$mensaje = '';
$error = '';

// Procesar acciones AJAX
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'activar_administrador') {
        $admin_target_id = intval($_POST['admin_id']);
        
        $stmt = $conn->prepare("UPDATE administradores SET activo = 1 WHERE id = ?");
        $stmt->bind_param("i", $admin_target_id);
        
        if ($stmt->execute()) {
            $_SESSION['mensaje'] = "Administrador activado correctamente";
            $_SESSION['mensaje_tipo'] = "success";
        } else {
            $_SESSION['mensaje'] = "Error al activar administrador";
            $_SESSION['mensaje_tipo'] = "danger";
        }
        
        header('Location: gestion_administradores.php');
        exit();
    }
    
    if ($action === 'desactivar_administrador') {
        $admin_target_id = intval($_POST['admin_id']);
        
        $stmt = $conn->prepare("UPDATE administradores SET activo = 0 WHERE id = ?");
        $stmt->bind_param("i", $admin_target_id);
        
        if ($stmt->execute()) {
            $_SESSION['mensaje'] = "Administrador desactivado correctamente";
            $_SESSION['mensaje_tipo'] = "warning";
        } else {
            $_SESSION['mensaje'] = "Error al desactivar administrador";
            $_SESSION['mensaje_tipo'] = "danger";
        }
        
        header('Location: gestion_administradores.php');
        exit();
    }
    
    if ($action === 'eliminar_administrador') {
        $admin_target_id = intval($_POST['admin_id']);
        
        // Verificar que no se esté intentando eliminar a sí mismo
        if ($admin_target_id == $admin_id) {
            $_SESSION['mensaje'] = "No puedes eliminarte a ti mismo";
            $_SESSION['mensaje_tipo'] = "danger";
            header('Location: gestion_administradores.php');
            exit();
        }
        
        // Verificar que no se esté eliminando al último superadministrador
        $stmt = $conn->prepare("SELECT COUNT(*) as total FROM administradores WHERE nivel = 'superadmin' AND activo = 1");
        $stmt->execute();
        $result = $stmt->get_result();
        $total_superadmins = $result->fetch_assoc()['total'];
        
        $stmt = $conn->prepare("SELECT nivel FROM administradores WHERE id = ?");
        $stmt->bind_param("i", $admin_target_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $admin_target = $result->fetch_assoc();
        
        if ($admin_target['nivel'] === 'superadmin' && $total_superadmins <= 1) {
            $_SESSION['mensaje'] = "No se puede eliminar el último superadministrador del sistema";
            $_SESSION['mensaje_tipo'] = "danger";
            header('Location: gestion_administradores.php');
            exit();
        }
        
        try {
            $conn->begin_transaction();
            
            // Registrar la eliminación en el log antes de eliminar
            $stmt = $conn->prepare("INSERT INTO log_administradores (admin_id, accion, modulo, detalles) VALUES (?, 'eliminar_administrador', 'administradores', ?)");
            $detalles = json_encode(['admin_eliminado_id' => $admin_target_id, 'eliminado_por' => $admin_id]);
            $stmt->bind_param("is", $admin_id, $detalles);
            $stmt->execute();
            
            // Eliminar el administrador (las relaciones CASCADE y SET NULL se encargarán del resto)
            $stmt = $conn->prepare("DELETE FROM administradores WHERE id = ?");
            $stmt->bind_param("i", $admin_target_id);
            
            if ($stmt->execute()) {
                $conn->commit();
                $_SESSION['mensaje'] = "Administrador eliminado correctamente. Todas las relaciones han sido actualizadas automáticamente.";
                $_SESSION['mensaje_tipo'] = "success";
            } else {
                $conn->rollback();
                $_SESSION['mensaje'] = "Error al eliminar el administrador";
                $_SESSION['mensaje_tipo'] = "danger";
            }
        } catch (Exception $e) {
            $conn->rollback();
            $_SESSION['mensaje'] = "Error al eliminar administrador: " . $e->getMessage();
            $_SESSION['mensaje_tipo'] = "danger";
        }
        
        header('Location: gestion_administradores.php');
        exit();
    }
    
    if ($action === 'obtener_permisos_admin') {
        $admin_id = intval($_POST['usuario_id']);
        
        // Obtener permisos asignados
        $stmt = $conn->prepare("
            SELECT p.id, p.nombre, p.descripcion, p.modulo,
                   CASE WHEN ap.id IS NOT NULL AND ap.activo = 1 THEN 1 ELSE 0 END as asignado
            FROM permisos p
            LEFT JOIN admin_permisos ap ON p.id = ap.permiso_id AND ap.admin_id = ? AND ap.activo = 1
            WHERE p.activo = 1
            ORDER BY p.modulo, p.nombre
        ");
        $stmt->bind_param("i", $admin_id);
        $stmt->execute();
        $result = $stmt->get_result();
        $permisos = $result->fetch_all(MYSQLI_ASSOC);
        
        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'permisos' => $permisos]);
        exit();
    }
    
    if ($action === 'guardar_permisos_admin') {
        $target_admin_id = intval($_POST['usuario_id']);
        $permisos_seleccionados = $_POST['permisos'] ?? [];
        
        try {
            $conn->begin_transaction();
            
            // Desactivar todos los permisos actuales
            $stmt = $conn->prepare("UPDATE admin_permisos SET activo = 0 WHERE admin_id = ?");
            $stmt->bind_param("i", $target_admin_id);
            $stmt->execute();
            
            // Asignar nuevos permisos
            foreach ($permisos_seleccionados as $permiso_id) {
                $permiso_id = intval($permiso_id);
                
                // Verificar si ya existe el registro
                $stmt = $conn->prepare("SELECT id FROM admin_permisos WHERE admin_id = ? AND permiso_id = ?");
                $stmt->bind_param("ii", $target_admin_id, $permiso_id);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    // Reactivar permiso existente
                    $stmt = $conn->prepare("UPDATE admin_permisos SET activo = 1, fecha_asignacion = NOW() WHERE admin_id = ? AND permiso_id = ?");
                    $stmt->bind_param("ii", $target_admin_id, $permiso_id);
                    $stmt->execute();
                } else {
                    // Insertar nuevo permiso
                    $stmt = $conn->prepare("INSERT INTO admin_permisos (admin_id, permiso_id, otorgado_por, activo, fecha_asignacion) VALUES (?, ?, ?, 1, NOW())");
                    $stmt->bind_param("iii", $target_admin_id, $permiso_id, $admin_id);
                    $stmt->execute();
                }
            }
            
            $conn->commit();
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'message' => 'Permisos actualizados correctamente']);
            exit();
            
        } catch (Exception $e) {
            $conn->rollback();
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Error al actualizar permisos: ' . $e->getMessage()]);
            exit();
        }
    }
}

// Obtener administradores activos
$stmt = $conn->prepare("
    SELECT a.id, a.nombre, a.email, a.nivel, a.fecha_registro as fecha_creacion,
           a.ultimo_acceso, a.activo, ui.nombre as nombre_usuario, ui.apellidos
    FROM administradores a
    LEFT JOIN usuarios_internos ui ON a.usuario_interno_id = ui.id
    WHERE a.activo = 1
    ORDER BY a.nivel DESC, a.nombre ASC
");
$stmt->execute();
$administradores = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Obtener administradores pendientes de activación
$stmt = $conn->prepare("
    SELECT a.id, a.nombre, a.email, a.nivel, a.fecha_registro as fecha_creacion,
           a.ultimo_acceso, a.activo, ui.nombre as nombre_usuario, ui.apellidos
    FROM administradores a
    LEFT JOIN usuarios_internos ui ON a.usuario_interno_id = ui.id
    WHERE a.activo = 0
    ORDER BY a.fecha_registro DESC
");
$stmt->execute();
$administradores_pendientes = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Obtener permisos disponibles
$stmt = $conn->prepare("SELECT * FROM permisos WHERE activo = 1 ORDER BY modulo, nombre");
$stmt->execute();
$permisos_disponibles = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

// Obtener permisos asignados por administrador
$permisos_por_admin = [];
foreach ($administradores as $admin) {
    $stmt = $conn->prepare("
        SELECT p.nombre, p.descripcion, p.modulo
        FROM admin_permisos ap
        JOIN permisos p ON ap.permiso_id = p.id
        WHERE ap.admin_id = ? AND ap.activo = 1
        ORDER BY p.modulo, p.nombre
    ");
    $stmt->bind_param("i", $admin['id']);
    $stmt->execute();
    $permisos_por_admin[$admin['id']] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestión de Administradores - Ecosistema VIDA UG</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <!-- Estilos unificados del panel de administración -->
    <link rel="stylesheet" href="includes/admin_styles.css">
    <style>
        /* Estilos específicos para gestión de administradores */

        .table {
            margin-bottom: 0;
            background-color: white;
        }

        .table th {
            background-color: var(--ug-light-blue);
            color: var(--ug-blue);
            font-weight: 600;
            border: none;
            padding: 15px;
        }

        .table td {
            padding: 15px;
            vertical-align: middle;
            border-color: var(--border-color);
            background-color: white;
        }

        .table-hover tbody tr:hover {
            background-color: var(--ug-light-blue);
            transition: background-color 0.2s;
        }

        .badge {
            font-size: 0.75rem;
            padding: 6px 12px;
            border-radius: 20px;
        }

        .badge-superadmin {
            background-color: var(--danger-color);
            color: white;
        }

        .badge-admin {
            background-color: var(--info-color);
            color: white;
        }

        .badge-permiso {
            background-color: var(--ug-blue);
            color: white;
            margin: 2px;
            font-size: 0.7rem;
        }

        /* Estilos específicos para botones y modales en gestión de administradores */

        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: var(--ug-blue);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 10px;
        }

        /* Estilos específicos para contenedores de permisos */
        .permisos-container {
            max-height: 400px;
            overflow-y: auto;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            padding: 15px;
            background-color: #f8f9fa;
        }

        .permiso-group {
            border: 1px solid var(--border-color);
            border-radius: 8px;
            margin-bottom: 15px;
            padding: 15px;
            background-color: white;
        }

        .permiso-group h6 {
            color: var(--ug-blue);
            font-weight: 600;
            margin-bottom: 10px;
            text-transform: uppercase;
            font-size: 0.9rem;
        }

        /* Mejoras específicas para formularios y controles */
        .form-check {
            margin-bottom: 8px;
        }

        .form-check-label {
            font-size: 0.9rem;
            color: var(--text-dark);
        }

        /* Mejoras específicas para tablas */
        .table-responsive {
            border-radius: 10px;
            overflow: hidden;
            background-color: white;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }

        .text-truncate {
            max-width: 200px;
        }

        /* Responsive específico para gestión de administradores */
        @media (max-width: 768px) {
            .table-responsive {
                font-size: 0.875rem;
            }
            
            .permisos-container {
                max-height: 250px;
            }
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark sticky-top">
        <div class="container-fluid">
            <a class="navbar-brand" href="../index.php">Ecosistema <span>VIDA UG</span> | Admin</a>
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
                            <i class="fas fa-sign-out-alt"></i> Cerrar Sesión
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
                    <h1 class="h2"><i class="fas fa-user-shield me-2"></i> Gestión de Administradores</h1>
                </div>
                
                <!-- Tabla de Administradores -->
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-users-cog me-2"></i> Usuarios Administrativos</h5>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Administrador</th>
                                        <th>Correo Electrónico</th>
                                        <th>Nivel de Privilegio</th>
                                        <th>Fecha de Registro</th>
                                        <th>Permisos Asignados</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($administradores as $admin): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <div class="user-avatar">
                                                    <?php echo strtoupper(substr($admin['nombre'] ?? 'A', 0, 1)); ?>
                                                </div>
                                                <div>
                                                    <strong><?php echo htmlspecialchars($admin['nombre']); ?></strong>
                                                </div>
                                            </div>
                                        </td>
                                        <td><?php echo htmlspecialchars($admin['email']); ?></td>
                                        <td>
                                            <?php if ($admin['nivel'] === 'superadmin'): ?>
                                            <span class="badge badge-superadmin">Super Admin</span>
                                            <?php else: ?>
                                            <span class="badge badge-admin">Admin</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo date('d/m/Y H:i', strtotime($admin['fecha_creacion'])); ?></td>
                                        <td>
                                            <div class="permisos-preview">
                                                <?php 
                                                $permisos = $permisos_por_admin[$admin['id']] ?? [];
                                                $count = 0;
                                                foreach ($permisos as $permiso): 
                                                    if ($count < 3):
                                                ?>
                                                <span class="badge badge-permiso"><?php echo htmlspecialchars($permiso['nombre']); ?></span>
                                                <?php 
                                                    $count++;
                                                    endif;
                                                endforeach; 
                                                if (count($permisos) > 3):
                                                ?>
                                                <span class="badge bg-secondary">+<?php echo count($permisos) - 3; ?> más</span>
                                                <?php endif; ?>
                                                <?php if (empty($permisos)): ?>
                                                <span class="text-muted">Sin permisos específicos</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                        <td>
                                            <div class="btn-group" role="group">
                                                <button type="button" class="btn btn-primary btn-sm" onclick="abrirModalPermisos(<?php echo $admin['id']; ?>, '<?php echo htmlspecialchars($admin['nombre']); ?>')">
                                                    <i class="fas fa-key me-1"></i> Gestionar Permisos
                                                </button>
                                                <?php if ($admin['id'] != $admin_id): // No permitir auto-eliminación ?>
                                                <button type="button" class="btn btn-danger btn-sm" onclick="confirmarEliminacion(<?php echo $admin['id']; ?>, '<?php echo htmlspecialchars($admin['nombre']); ?>')">
                                                    <i class="fas fa-trash me-1"></i> Eliminar
                                                </button>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                
                <!-- Sección de Administradores Pendientes de Activación -->
                <?php if (!empty($administradores_pendientes)): ?>
                <div class="card mt-4">
                    <div class="card-header">
                        <h5 class="mb-0"><i class="fas fa-clock me-2"></i> Administradores Pendientes de Activación</h5>
                    </div>
                    <div class="card-body p-0">
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Administrador</th>
                                        <th>Correo Electrónico</th>
                                        <th>Nivel Asignado</th>
                                        <th>Fecha de Registro</th>
                                        <th>Estado</th>
                                        <th>Acciones</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($administradores_pendientes as $admin_pendiente): ?>
                                    <tr>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <div class="user-avatar">
                                                    <?php echo strtoupper(substr($admin_pendiente['nombre'] ?? 'A', 0, 1)); ?>
                                                </div>
                                                <div>
                                                    <strong><?php echo htmlspecialchars($admin_pendiente['nombre']); ?></strong>
                                                    <?php if ($admin_pendiente['nombre_usuario']): ?>
                                                    <br><small class="text-muted">Usuario: <?php echo htmlspecialchars($admin_pendiente['nombre_usuario'] . ' ' . $admin_pendiente['apellidos']); ?></small>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </td>
                                        <td><?php echo htmlspecialchars($admin_pendiente['email']); ?></td>
                                        <td>
                                            <?php if ($admin_pendiente['nivel'] === 'superadmin'): ?>
                                            <span class="badge badge-superadmin">Super Admin</span>
                                            <?php else: ?>
                                            <span class="badge badge-admin">Admin</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo date('d/m/Y H:i', strtotime($admin_pendiente['fecha_creacion'])); ?></td>
                                        <td>
                                            <span class="badge bg-warning text-dark">Pendiente de Activación</span>
                                        </td>
                                        <td>
                                            <form method="POST" style="display: inline-block;">
                                                <input type="hidden" name="action" value="activar_administrador">
                                                <input type="hidden" name="admin_id" value="<?php echo $admin_pendiente['id']; ?>">
                                                <button type="submit" class="btn btn-success btn-sm" onclick="return confirm('¿Está seguro de activar este administrador?')">
                                                    <i class="fas fa-check me-1"></i> Activar
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
                
                <!-- Mostrar mensajes de sesión -->
                <?php if (isset($_SESSION['mensaje'])): ?>
                <div class="alert alert-<?php echo $_SESSION['mensaje_tipo']; ?> alert-dismissible fade show mt-3" role="alert">
                    <i class="fas fa-info-circle me-2"></i> <?php echo $_SESSION['mensaje']; ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
                <?php 
                unset($_SESSION['mensaje']);
                unset($_SESSION['mensaje_tipo']);
                endif; ?>
            </main>
        </div>
    </div>

    <!-- Modal para gestionar permisos -->
    <div class="modal fade" id="permisosModal" tabindex="-1" aria-labelledby="permisosModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="permisosModalLabel">
                        <i class="fas fa-key me-2"></i> Gestionar Permisos de <span id="nombreAdmin"></span>
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="permisosContent">
                        <div class="text-center">
                            <div class="spinner-border text-primary" role="status">
                                <span class="visually-hidden">Cargando...</span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-primary" onclick="guardarPermisos()">Guardar Cambios</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let usuarioActualId = null;

        function abrirModalPermisos(usuarioId, nombreAdmin) {
            usuarioActualId = usuarioId;
            document.getElementById('nombreAdmin').textContent = nombreAdmin;
            
            // Mostrar modal
            const modal = new bootstrap.Modal(document.getElementById('permisosModal'));
            modal.show();
            
            // Cargar permisos
            cargarPermisosAsignados(usuarioId);
        }

        function cargarPermisosAsignados(usuarioId) {
            const formData = new FormData();
            formData.append('action', 'obtener_permisos_admin');
            formData.append('usuario_id', usuarioId);
            
            fetch('gestion_administradores.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    mostrarPermisos(data.permisos);
                } else {
                    document.getElementById('permisosContent').innerHTML = '<div class="alert alert-danger">Error al cargar permisos</div>';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                document.getElementById('permisosContent').innerHTML = '<div class="alert alert-danger">Error de conexión</div>';
            });
        }

        function mostrarPermisos(permisos) {
            // Mapeo de módulos a nombres amigables
            const nombresModulos = {
                'usuarios': 'Usuarios',
                'administradores': 'Gestión de Administradores', 
                'reservaciones': 'Reservaciones',
                'reportes': 'Reportes'
            };
            
            // Orden específico de los módulos
            const ordenModulos = ['usuarios', 'administradores', 'reservaciones', 'reportes'];
            
            const permisosPorModulo = {};
            
            permisos.forEach(permiso => {
                if (!permisosPorModulo[permiso.modulo]) {
                    permisosPorModulo[permiso.modulo] = [];
                }
                permisosPorModulo[permiso.modulo].push(permiso);
            });
            
            let html = '<div class="permisos-container">';
            html += '<div class="alert alert-info mb-3">';
            html += '<i class="fas fa-info-circle me-2"></i>';
            html += '<strong>Sistema de Permisos Simplificado:</strong> Seleccione los módulos a los que este administrador tendrá acceso.';
            html += '</div>';
            
            // Mostrar módulos en el orden específico
            ordenModulos.forEach(modulo => {
                if (permisosPorModulo[modulo]) {
                    html += `<div class="permiso-group mb-4 p-3 border rounded">`;
                    html += `<h6 class="text-primary mb-3"><i class="fas fa-${getIconoModulo(modulo)} me-2"></i>${nombresModulos[modulo]}</h6>`;
                    
                    permisosPorModulo[modulo].forEach(permiso => {
                        html += `
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" value="${permiso.id}" id="permiso_${permiso.id}" ${permiso.asignado ? 'checked' : ''}>
                                <label class="form-check-label" for="permiso_${permiso.id}">
                                    <strong>${permiso.descripcion}</strong>
                                </label>
                            </div>
                        `;
                    });
                    
                    html += '</div>';
                }
            });
            
            html += '</div>';
            document.getElementById('permisosContent').innerHTML = html;
        }
        
        function getIconoModulo(modulo) {
            const iconos = {
                'usuarios': 'users',
                'administradores': 'user-shield',
                'reservaciones': 'calendar-check',
                'reportes': 'chart-bar'
            };
            return iconos[modulo] || 'circle';
        }

        function guardarPermisos() {
            if (!usuarioActualId) return;
            
            const checkboxes = document.querySelectorAll('#permisosContent input[type="checkbox"]:checked');
            const permisosSeleccionados = Array.from(checkboxes).map(cb => cb.value);
            
            const formData = new FormData();
            formData.append('action', 'guardar_permisos_admin');
            formData.append('usuario_id', usuarioActualId);
            permisosSeleccionados.forEach(permiso => {
                formData.append('permisos[]', permiso);
            });
            
            fetch('gestion_administradores.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Cerrar modal
                    const modal = bootstrap.Modal.getInstance(document.getElementById('permisosModal'));
                    modal.hide();
                    
                    // Mostrar mensaje de éxito
                    const alertDiv = document.createElement('div');
                    alertDiv.className = 'alert alert-success alert-dismissible fade show mt-3';
                    alertDiv.innerHTML = `
                        <i class="fas fa-check-circle me-2"></i> ${data.message}
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    `;
                    document.querySelector('main').insertBefore(alertDiv, document.querySelector('main').firstChild);
                    
                    // Recargar página después de 2 segundos
                    setTimeout(() => {
                        location.reload();
                    }, 2000);
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('Error de conexión');
            });
        }
        
        function confirmarEliminacion(adminId, nombreAdmin) {
            if (confirm(`¿Está seguro de que desea eliminar al administrador "${nombreAdmin}"?\n\nEsta acción no se puede deshacer y eliminará:\n- El registro del administrador\n- Todos sus permisos asignados\n- Su historial de actividades\n\n¿Desea continuar?`)) {
                // Crear formulario para enviar la eliminación
                const form = document.createElement('form');
                form.method = 'POST';
                form.style.display = 'none';
                
                const actionInput = document.createElement('input');
                actionInput.type = 'hidden';
                actionInput.name = 'action';
                actionInput.value = 'eliminar_administrador';
                
                const adminIdInput = document.createElement('input');
                adminIdInput.type = 'hidden';
                adminIdInput.name = 'admin_id';
                adminIdInput.value = adminId;
                
                form.appendChild(actionInput);
                form.appendChild(adminIdInput);
                document.body.appendChild(form);
                
                form.submit();
            }
        }
    </script>
</body>
</html>