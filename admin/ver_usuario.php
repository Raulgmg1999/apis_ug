<?php
// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../config/session_config.php';
session_start();
require_once '../config/database.php';

// Verificar si el usuario está autenticado como administrador
if (!isset($_SESSION['usuario_id']) || $_SESSION['usuario_tipo'] != 'admin') {
    header('Location: ../login.php');
    exit();
}

// Aplicar validaciones de seguridad de sesión
validar_sesion_segura();

// Verificar parámetros
if (!isset($_GET['id']) || !isset($_GET['tipo'])) {
    header('Location: index.php');
    exit();
}

$usuario_id = (int)$_GET['id'];
$tipo_usuario = $_GET['tipo'];

// Validar tipo de usuario
if (!in_array($tipo_usuario, ['institucional', 'externo'])) {
    header('Location: index.php');
    exit();
}

// Obtener información del usuario según su tipo
$usuario = null;
if ($tipo_usuario === 'institucional') {
    $stmt = $conn->prepare("SELECT * FROM usuarios_internos WHERE id = ?");
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $usuario = $result->fetch_assoc();
} else {
    $stmt = $conn->prepare("SELECT * FROM usuarios_externos WHERE id = ?");
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $result = $stmt->get_result();
    $usuario = $result->fetch_assoc();
}

// Si no se encuentra el usuario, redirigir
if (!$usuario) {
    header('Location: index.php');
    exit();
}

// Obtener reservaciones del usuario
$reservaciones = [];
if ($tipo_usuario === 'institucional') {
    $stmt = $conn->prepare("
        SELECT r.*, e.nombre as espacio_nombre, e.ubicacion 
        FROM reservaciones r 
        JOIN espacios e ON r.espacio_id = e.id 
        WHERE r.usuario_interno_id = ? 
        ORDER BY r.fecha_inicio DESC
    ");
    $stmt->bind_param("i", $usuario_id);
} else {
    $stmt = $conn->prepare("
        SELECT r.*, e.nombre as espacio_nombre, e.ubicacion 
        FROM reservaciones r 
        JOIN espacios e ON r.espacio_id = e.id 
        WHERE r.usuario_externo_id = ? 
        ORDER BY r.fecha_inicio DESC
    ");
    $stmt->bind_param("i", $usuario_id);
}
$stmt->execute();
$result = $stmt->get_result();
while ($row = $result->fetch_assoc()) {
    $reservaciones[] = $row;
}

// Obtener contadores para la barra lateral
$stmt = $conn->prepare("SELECT COUNT(*) as total FROM usuarios_internos WHERE estado = 'pendiente_aprobacion'");
$stmt->execute();
$pendientes_institucionales = $stmt->get_result()->fetch_assoc()['total'];

$stmt = $conn->prepare("SELECT COUNT(*) as total FROM usuarios_externos WHERE estado = 'pendiente_aprobacion'");
$stmt->execute();
$pendientes_externos = $stmt->get_result()->fetch_assoc()['total'];

$total_pendientes = $pendientes_institucionales + $pendientes_externos;
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ver Usuario - Panel de Administración</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --ug-blue: #003366;
            --ug-light-blue: #0066cc;
            --ug-gold: #ffcc00;
            --ug-dark-gold: #e6b800;
        }
        
        body {
            background-color: #f8f9fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .navbar {
            background: linear-gradient(135deg, var(--ug-blue) 0%, var(--ug-light-blue) 100%);
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .navbar-brand {
            font-weight: bold;
            color: white !important;
        }
        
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
        }
        
        .sidebar .nav-link:hover {
            background-color: #f8f9fa;
            color: var(--ug-blue);
            transform: translateX(5px);
        }
        
        .sidebar .nav-link.active {
            background-color: var(--ug-blue);
            color: white;
        }
        
        .main-content {
            padding: 20px;
        }
        
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        
        .card-header {
            background: linear-gradient(135deg, var(--ug-blue) 0%, var(--ug-light-blue) 100%);
            color: white;
            border-radius: 10px 10px 0 0 !important;
            padding: 15px 20px;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--ug-blue) 0%, var(--ug-light-blue) 100%);
            border: none;
            border-radius: 5px;
            transition: all 0.3s ease;
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(0,0,0,0.2);
        }
        
        .badge {
            font-size: 0.8em;
            padding: 5px 10px;
        }
        
        .badge-institucional {
            background-color: var(--ug-blue);
            color: white;
        }
        
        .badge-externo {
            background-color: var(--ug-gold);
            color: #333;
        }
        
        .user-avatar {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--ug-blue) 0%, var(--ug-light-blue) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 24px;
            font-weight: bold;
            margin-right: 15px;
        }
        
        .info-item {
            padding: 10px 0;
            border-bottom: 1px solid #eee;
        }
        
        .info-item:last-child {
            border-bottom: none;
        }
        
        .info-label {
            font-weight: 600;
            color: #666;
            margin-bottom: 5px;
        }
        
        .info-value {
            color: #333;
        }
        
        .status-badge {
            padding: 5px 15px;
            border-radius: 20px;
            font-size: 0.85em;
            font-weight: 500;
        }
        
        .status-activo {
            background-color: #d4edda;
            color: #155724;
        }
        
        .status-pendiente {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .status-rechazado {
            background-color: #f8d7da;
            color: #721c24;
        }
        
        .reservacion-card {
            border-left: 4px solid var(--ug-blue);
            margin-bottom: 15px;
        }
        
        .reservacion-estado {
            font-size: 0.9em;
            padding: 3px 8px;
            border-radius: 12px;
        }
        
        .estado-confirmada {
            background-color: #d4edda;
            color: #155724;
        }
        
        .estado-pendiente {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .estado-cancelada {
            background-color: #f8d7da;
            color: #721c24;
        }
    </style>
</head>
<body>
    <!-- Barra de navegación superior -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="../index.php">
                <i class="fas fa-university me-2"></i>
                Panel de Administración - UG
            </a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="logout.php">
                    <i class="fas fa-sign-out-alt me-1"></i> Cerrar Sesión
                </a>
            </div>
        </div>
    </nav>

    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar unificado -->
            <?php include 'includes/sidebar.php'; ?>

            <!-- Contenido principal -->
            <main class="col-md-9 ms-sm-auto col-lg-10 main-content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">
                        <i class="fas fa-user me-2"></i> Detalles del Usuario
                    </h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <a href="../index.php" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left me-1"></i> Volver al Dashboard
                        </a>
                    </div>
                </div>

                <!-- Información del usuario -->
                <div class="row">
                    <div class="col-lg-8">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">
                                    <i class="fas fa-user-circle me-2"></i> Información Personal
                                </h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-3 text-center">
                                        <div class="user-avatar mx-auto">
                                            <?php echo substr($usuario['nombre'], 0, 1); ?>
                                        </div>
                                    </div>
                                    <div class="col-md-9">
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="info-item">
                                                    <div class="info-label">Nombre Completo</div>
                                                    <div class="info-value"><?php echo htmlspecialchars($usuario['nombre'] . ' ' . $usuario['apellidos']); ?></div>
                                                </div>
                                                <div class="info-item">
                                                    <div class="info-label">Correo Electrónico</div>
                                                    <div class="info-value"><?php echo htmlspecialchars($usuario['email']); ?></div>
                                                </div>
                                                <div class="info-item">
                                                    <div class="info-label">Teléfono</div>
                                                    <div class="info-value"><?php echo htmlspecialchars($usuario['telefono'] ?? 'No especificado'); ?></div>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="info-item">
                                                    <div class="info-label">Tipo de Usuario</div>
                                                    <div class="info-value">
                                                        <?php if ($tipo_usuario === 'institucional'): ?>
                                                        <span class="badge badge-institucional">Institucional</span>
                                                        <?php else: ?>
                                                        <span class="badge badge-externo">Externo</span>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                                <div class="info-item">
                                                    <div class="info-label">Estado</div>
                                                    <div class="info-value">
                                                        <span class="status-badge status-<?php echo $usuario['estado']; ?>">
                                                            <?php 
                                                            switch($usuario['estado']) {
                                                                case 'activo':
                                                                    echo 'Activo';
                                                                    break;
                                                                case 'pendiente_aprobacion':
                                                                    echo 'Pendiente de Aprobación';
                                                                    break;
                                                                case 'rechazado':
                                                                    echo 'Rechazado';
                                                                    break;
                                                                default:
                                                                    echo ucfirst($usuario['estado']);
                                                            }
                                                            ?>
                                                        </span>
                                                    </div>
                                                </div>
                                                <div class="info-item">
                                                    <div class="info-label">Fecha de Registro</div>
                                                    <div class="info-value"><?php echo date('d/m/Y H:i', strtotime($usuario['fecha_registro'])); ?></div>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Información específica según el tipo -->
                        <?php if ($tipo_usuario === 'institucional'): ?>
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">
                                    <i class="fas fa-university me-2"></i> Información Institucional
                                </h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="info-item">
                                            <div class="info-label">NUA</div>
                                            <div class="info-value"><?php echo htmlspecialchars($usuario['nua'] ?? 'No especificado'); ?></div>
                                        </div>
                                        <div class="info-item">
                                            <div class="info-label">Campus</div>
                                            <div class="info-value"><?php echo htmlspecialchars($usuario['campus'] ?? 'No especificado'); ?></div>
                                        </div>
                                        <div class="info-item">
                                            <div class="info-label">División</div>
                                            <div class="info-value"><?php echo htmlspecialchars($usuario['division'] ?? 'No especificada'); ?></div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="info-item">
                                            <div class="info-label">CURP</div>
                                            <div class="info-value"><?php echo htmlspecialchars($usuario['curp'] ?? 'No especificado'); ?></div>
                                        </div>
                                        <div class="info-item">
                                            <div class="info-label">Correo Personal</div>
                                            <div class="info-value"><?php echo htmlspecialchars($usuario['correo_personal'] ?? 'No especificado'); ?></div>
                                        </div>
                                        <div class="info-item">
                                            <div class="info-label">Rol</div>
                                            <div class="info-value"><?php echo htmlspecialchars($usuario['rol'] ?? 'No especificado'); ?></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php else: ?>
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">
                                    <i class="fas fa-user-friends me-2"></i> Información Externa
                                </h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="info-item">
                                            <div class="info-label">Domicilio</div>
                                            <div class="info-value"><?php echo htmlspecialchars($usuario['domicilio'] ?? 'No especificado'); ?></div>
                                        </div>
                                        <div class="info-item">
                                            <div class="info-label">Teléfono</div>
                                            <div class="info-value"><?php echo htmlspecialchars($usuario['telefono'] ?? 'No especificado'); ?></div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="info-item">
                                            <div class="info-label">Motivo</div>
                                            <div class="info-value"><?php echo htmlspecialchars($usuario['motivo'] ?? 'No especificado'); ?></div>
                                        </div>
                                        <div class="info-item">
                                            <div class="info-label">Token de Verificación</div>
                                            <div class="info-value"><?php echo htmlspecialchars($usuario['token_verificacion'] ?? 'No especificado'); ?></div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>

                    <!-- Panel lateral con acciones -->
                    <div class="col-lg-4">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">
                                    <i class="fas fa-tools me-2"></i> Acciones
                                </h5>
                            </div>
                            <div class="card-body">
                                <?php if ($usuario['estado'] === 'pendiente_aprobacion'): ?>
                                <div class="d-grid gap-2 mb-3">
                                    <a href="index.php?action=aprobar&id=<?php echo $usuario['id']; ?>&tipo=<?php echo $tipo_usuario; ?>" 
                                       class="btn btn-success" 
                                       onclick="return confirm('¿Está seguro de aprobar este usuario?')">
                                        <i class="fas fa-check me-1"></i> Aprobar Usuario
                                    </a>
                                    <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#rechazarModal">
                                        <i class="fas fa-times me-1"></i> Rechazar Usuario
                                    </button>
                                </div>
                                <?php endif; ?>
                                
                                <div class="d-grid gap-2">
                                    <a href="mailto:<?php echo htmlspecialchars($usuario['email']); ?>" class="btn btn-outline-primary">
                                        <i class="fas fa-envelope me-1"></i> Enviar Correo
                                    </a>
                                    <button class="btn btn-outline-info" onclick="window.print()">
                                        <i class="fas fa-print me-1"></i> Imprimir Información
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Estadísticas rápidas -->
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">
                                    <i class="fas fa-chart-pie me-2"></i> Estadísticas
                                </h5>
                            </div>
                            <div class="card-body">
                                <div class="info-item">
                                    <div class="info-label">Total de Reservaciones</div>
                                    <div class="info-value">
                                        <span class="badge bg-primary"><?php echo count($reservaciones); ?></span>
                                    </div>
                                </div>
                                <div class="info-item">
                                    <div class="info-label">Última Actividad</div>
                                    <div class="info-value">
                                        <?php 
                                        if (count($reservaciones) > 0) {
                                            echo date('d/m/Y', strtotime($reservaciones[0]['fecha_inicio']));
                                        } else {
                                            echo 'Sin actividad';
                                        }
                                        ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Historial de reservaciones -->
                <div class="card mt-4">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-calendar-alt me-2"></i> Historial de Reservaciones
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if (count($reservaciones) > 0): ?>
                        <div class="row">
                            <?php foreach ($reservaciones as $reservacion): ?>
                            <div class="col-md-6 col-lg-4 mb-3">
                                <div class="card reservacion-card">
                                    <div class="card-body">
                                        <h6 class="card-title"><?php echo htmlspecialchars($reservacion['espacio_nombre']); ?></h6>
                                        <p class="card-text">
                                            <small class="text-muted">
                                                <i class="fas fa-map-marker-alt me-1"></i>
                                                <?php echo htmlspecialchars($reservacion['ubicacion']); ?>
                                            </small>
                                        </p>
                                        <p class="card-text">
                                            <i class="fas fa-calendar me-1"></i>
                                            <?php echo date('d/m/Y', strtotime($reservacion['fecha_inicio'])); ?>
                                        </p>
                                        <p class="card-text">
                                            <i class="fas fa-clock me-1"></i>
                                            <?php echo date('H:i', strtotime($reservacion['fecha_inicio'])); ?> - 
                                            <?php echo date('H:i', strtotime($reservacion['fecha_fin'])); ?>
                                        </p>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <span class="reservacion-estado estado-<?php echo $reservacion['estado']; ?>">
                                                <?php echo ucfirst($reservacion['estado']); ?>
                                            </span>
                                            <a href="get_reservacion.php?id=<?php echo $reservacion['id']; ?>" 
                                               class="btn btn-sm btn-outline-primary" 
                                               title="Ver detalles">
                                                <i class="fas fa-eye"></i>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php else: ?>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            Este usuario no tiene reservaciones registradas.
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <!-- Modal para rechazar usuario -->
    <?php if ($usuario['estado'] === 'pendiente_aprobacion'): ?>
    <div class="modal fade" id="rechazarModal" tabindex="-1" aria-labelledby="rechazarModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="rechazarModalLabel">Rechazar Usuario</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form action="index.php?action=rechazar&id=<?php echo $usuario['id']; ?>&tipo=<?php echo $tipo_usuario; ?>" method="POST">
                    <div class="modal-body">
                        <p>Está a punto de rechazar al usuario <strong><?php echo htmlspecialchars($usuario['nombre'] . ' ' . $usuario['apellidos']); ?></strong>.</p>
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
    <?php endif; ?>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>