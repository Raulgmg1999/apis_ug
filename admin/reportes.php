<?php
// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../config/session_config.php';
session_start();
require_once '../config/database.php';
require_once 'includes/permisos.php';

// Verificar si el usuario está logueado como administrador
if (!isset($_SESSION['usuario_id']) || $_SESSION['usuario_tipo'] != 'admin') {
    header('Location: ../login.php');
    exit;
}

// Aplicar validaciones de seguridad de sesión
validar_sesion_segura();

// Verificar permisos para ver reportes
$admin_id = $_SESSION['usuario_id'];

// Verificar si tiene permisos para ver reportes usando MySQLi
$stmt = $conn->prepare("
    SELECT COUNT(*) FROM admin_permisos ap 
    JOIN permisos p ON ap.permiso_id = p.id 
    WHERE ap.admin_id = ? AND p.nombre = 'ver_reportes' AND ap.activo = 1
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

// Obtener contadores para el sidebar
$stmt = $conn->prepare("SELECT COUNT(*) as total FROM usuarios_internos WHERE estado = 'pendiente_aprobacion'");
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$num_pendientes_internos = $row['total'];
$stmt = $conn->prepare("SELECT COUNT(*) as total FROM usuarios_externos WHERE estado = 'pendiente_aprobacion'");
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$num_pendientes_externos = $row['total'];
$num_pendientes = $num_pendientes_internos + $num_pendientes_externos;

// Estadísticas de usuarios por tipo
$usuarios_por_tipo = [
    'institucional' => 0,
    'externo' => 0
];
$stmt = $conn->prepare("SELECT COUNT(*) as total FROM usuarios_internos");
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$usuarios_por_tipo['institucional'] = $row['total'];
$stmt = $conn->prepare("SELECT COUNT(*) as total FROM usuarios_externos");
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$usuarios_por_tipo['externo'] = $row['total'];

// Estadísticas de usuarios por estado
$usuarios_por_estado = [];
$estados = ['pendiente_verificacion', 'pendiente_aprobacion', 'activo', 'rechazado'];
foreach ($estados as $estado) {
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM usuarios_internos WHERE estado = ?");
    $stmt->bind_param("s", $estado);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $usuarios_por_estado[$estado] = $row['total'];
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM usuarios_externos WHERE estado = ?");
    $stmt->bind_param("s", $estado);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $usuarios_por_estado[$estado] += $row['total'];
}

// Registros por mes (últimos 12 meses)
$registros_por_mes = [];
$meses_labels = [];
$registros_data = [];
for ($i = 11; $i >= 0; $i--) {
    $mes = date('Y-m', strtotime("-{$i} months"));
    $nombre_mes = date('M Y', strtotime("-{$i} months"));
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM usuarios_internos WHERE DATE_FORMAT(fecha_registro, '%Y-%m') = ?");
    $stmt->bind_param("s", $mes);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $total_internos = $row['total'];
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM usuarios_externos WHERE DATE_FORMAT(fecha_registro, '%Y-%m') = ?");
    $stmt->bind_param("s", $mes);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $total_externos = $row['total'];
    $meses_labels[] = $nombre_mes;
    $registros_data[] = $total_internos + $total_externos;
}
$meses_labels_json = json_encode($meses_labels);
$registros_data_json = json_encode($registros_data);
$usuarios_tipo_json = json_encode(array_values($usuarios_por_tipo));
$usuarios_tipo_labels_json = json_encode(array_keys($usuarios_por_tipo));
$usuarios_estado_json = json_encode(array_values($usuarios_por_estado));
$usuarios_estado_labels_json = json_encode(array_keys($usuarios_por_estado));

// Procesar filtros de fecha si existen
$fecha_inicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : date('Y-m-d', strtotime('-30 days'));
$fecha_fin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : date('Y-m-d');

// Obtener datos filtrados por fecha
if (isset($_GET['filtrar'])) {
    // Usuarios registrados en el período seleccionado
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM usuarios_internos WHERE fecha_registro BETWEEN ? AND ?");
    $stmt->bind_param("ss", $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $usuarios_periodo_internos = $row['total'];
    $stmt = $conn->prepare("SELECT COUNT(*) as total FROM usuarios_externos WHERE fecha_registro BETWEEN ? AND ?");
    $stmt->bind_param("ss", $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $result = $stmt->get_result();
    $row = $result->fetch_assoc();
    $usuarios_periodo_externos = $row['total'];
    $usuarios_periodo = $usuarios_periodo_internos + $usuarios_periodo_externos;
    
    // Usuarios por tipo en el período seleccionado
    // Para usuarios internos, usar la columna 'rol' y agrupar como 'institucional'
    $stmt = $conn->prepare("SELECT 'institucional' as tipo, COUNT(*) as total FROM usuarios_internos WHERE fecha_registro BETWEEN ? AND ?");
    $stmt->bind_param("ss", $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $result = $stmt->get_result();
    $usuarios_tipo_periodo_internos = [];
    if ($row = $result->fetch_assoc()) {
        $usuarios_tipo_periodo_internos['institucional'] = $row['total'];
    }
    
    // Para usuarios externos, agrupar como 'externo'
    $stmt = $conn->prepare("SELECT 'externo' as tipo, COUNT(*) as total FROM usuarios_externos WHERE fecha_registro BETWEEN ? AND ?");
    $stmt->bind_param("ss", $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $result = $stmt->get_result();
    $usuarios_tipo_periodo_externos = [];
    if ($row = $result->fetch_assoc()) {
        $usuarios_tipo_periodo_externos['externo'] = $row['total'];
    }
    $usuarios_tipo_periodo = array_merge($usuarios_tipo_periodo_internos, $usuarios_tipo_periodo_externos);
    
    // Usuarios por estado en el período seleccionado
    $stmt = $conn->prepare("SELECT estado, COUNT(*) as total FROM usuarios_internos WHERE fecha_registro BETWEEN ? AND ? GROUP BY estado");
    $stmt->bind_param("ss", $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $result = $stmt->get_result();
    $usuarios_estado_periodo_internos = [];
    while ($row = $result->fetch_assoc()) {
        $usuarios_estado_periodo_internos[$row['estado']] = $row['total'];
    }
    $stmt = $conn->prepare("SELECT estado, COUNT(*) as total FROM usuarios_externos WHERE fecha_registro BETWEEN ? AND ? GROUP BY estado");
    $stmt->bind_param("ss", $fecha_inicio, $fecha_fin);
    $stmt->execute();
    $result = $stmt->get_result();
    $usuarios_estado_periodo_externos = [];
    while ($row = $result->fetch_assoc()) {
        $usuarios_estado_periodo_externos[$row['estado']] = $row['total'];
    }
    $usuarios_estado_periodo = array_merge($usuarios_estado_periodo_internos, $usuarios_estado_periodo_externos);
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reportes - Panel de Administración - Ecosistema VIDA UG</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Estilos unificados del panel de administración -->
    <link rel="stylesheet" href="includes/admin_styles.css">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <style>
        /* Estilos específicos para reportes */
        .chart-container {
            position: relative;
            height: 300px;
            margin-bottom: 20px;
            background-color: white;
            border-radius: 10px;
            padding: 15px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        
        .date-filter {
            background-color: white;
            border-radius: 10px;
            padding: 20px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        
        .card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        }
        
        /* Estilos para botones de exportación e impresión */
        .btn-toolbar .btn-group .btn {
            transition: all 0.3s ease;
        }
        
        .btn-toolbar .btn-group .btn:hover {
            transform: translateY(-1px);
            box-shadow: 0 2px 8px rgba(0,0,0,0.15);
        }
        
        .dropdown-menu {
            border: none;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            border-radius: 8px;
        }
        
        .dropdown-item:hover {
            background-color: #f8f9fa;
            transform: translateX(2px);
        }
        
        /* Estilos para notificaciones */
        .notification {
            position: fixed;
            top: 20px;
            right: 20px;
            z-index: 9999;
            min-width: 300px;
            max-width: 400px;
            padding: 15px 20px;
            border-radius: 8px;
            color: white;
            font-weight: 500;
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            animation: slideInRight 0.3s ease-out;
        }
        
        .notification.success {
            background: linear-gradient(135deg, #28a745, #20c997);
        }
        
        .notification.info {
            background: linear-gradient(135deg, #17a2b8, #007bff);
        }
        
        .notification.warning {
            background: linear-gradient(135deg, #ffc107, #fd7e14);
        }
        
        .notification.danger {
            background: linear-gradient(135deg, #dc3545, #e83e8c);
        }
        
        @keyframes slideInRight {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
        
        /* Estilos para impresión */
        @media print {
            .navbar, .btn-toolbar, .no-print {
                display: none !important;
            }
            
            .content {
                margin: 0 !important;
                padding: 0 !important;
            }
            
            .card {
                break-inside: avoid;
                margin-bottom: 20px;
            }
            
            .chart-container {
                break-inside: avoid;
            }
        }
    </style>
</head>
<body>
    <!-- Barra de navegación -->
    <nav class="navbar navbar-expand-lg navbar-dark sticky-top">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php">
                Ecosistema <span>VIDA UG</span> | Admin
            </a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="#" data-bs-toggle="modal" data-bs-target="#profileModal">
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
            <!-- Sidebar unificado -->
            <?php include 'includes/sidebar.php'; ?>
            
            <!-- Contenido principal -->
            <main class="col-lg-10 content">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2"><i class="fas fa-chart-bar me-2"></i> Reportes y Estadísticas</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <div class="btn-group me-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnImprimir">Imprimir</button>
                        </div>
                    </div>
                </div>
                
                <!-- Filtros -->
                <div class="card mb-4">
                    <h5 class="mb-3">Filtrar por fecha</h5>
                    <form action="" method="GET" class="row g-3">
                        <div class="col-md-4">
                            <label for="fecha_inicio" class="form-label">Fecha inicio</label>
                            <input type="date" class="form-control" id="fecha_inicio" name="fecha_inicio" value="<?php echo $fecha_inicio; ?>">
                        </div>
                        <div class="col-md-4">
                            <label for="fecha_fin" class="form-label">Fecha fin</label>
                            <input type="date" class="form-control" id="fecha_fin" name="fecha_fin" value="<?php echo $fecha_fin; ?>">
                        </div>
                        <div class="col-md-4 d-flex align-items-end">
                            <button type="submit" name="filtrar" class="btn btn-primary">
                                <i class="fas fa-filter"></i> Filtrar
                            </button>
                        </div>
                    </form>
                </div>
                
                <!-- Estadísticas generales -->
                <div class="row mb-4">
                    <div class="col-md-3 mb-4">
                        <div class="card h-100">
                            <div class="card-body stat-card">
                                <i class="fas fa-users"></i>
                                <div class="stat-value"><?php echo array_sum($usuarios_por_estado); ?></div>
                                <div class="stat-label">Total de Usuarios</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-4">
                        <div class="card h-100">
                            <div class="card-body stat-card">
                                <i class="fas fa-user-check"></i>
                                <div class="stat-value"><?php echo isset($usuarios_por_estado['activo']) ? $usuarios_por_estado['activo'] : 0; ?></div>
                                <div class="stat-label">Usuarios Activos</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-4">
                        <div class="card h-100">
                            <div class="card-body stat-card">
                                <i class="fas fa-user-clock"></i>
                                <div class="stat-value"><?php echo isset($usuarios_por_estado['pendiente_aprobacion']) ? $usuarios_por_estado['pendiente_aprobacion'] : 0; ?></div>
                                <div class="stat-label">Usuarios Pendientes</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-3 mb-4">
                        <div class="card h-100">
                            <div class="card-body stat-card">
                                <i class="fas fa-user-times"></i>
                                <div class="stat-value"><?php echo isset($usuarios_por_estado['rechazado']) ? $usuarios_por_estado['rechazado'] : 0; ?></div>
                                <div class="stat-label">Usuarios Rechazados</div>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Gráficos -->
                <div class="row">
                    <!-- Gráfico de tendencia de registros -->
                    <div class="col-md-8 mb-4">
                        <div class="card h-100">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="fas fa-chart-line me-2"></i> Tendencia de Registros (Últimos 12 meses)</h5>
                            </div>
                            <div class="card-body chart-container">
                                <canvas id="registrosTendencia"></canvas>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Gráfico de distribución por tipo -->
                    <div class="col-md-4 mb-4">
                        <div class="card h-100">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="fas fa-users me-2"></i> Usuarios por Tipo</h5>
                            </div>
                            <div class="card-body chart-container">
                                <canvas id="usuariosTipo"></canvas>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Gráfico de distribución por estado -->
                    <div class="col-md-6 mb-4">
                        <div class="card h-100">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="fas fa-user-tag me-2"></i> Usuarios por Estado</h5>
                            </div>
                            <div class="card-body chart-container">
                                <canvas id="usuariosEstado"></canvas>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Estadísticas del período filtrado -->
                    <div class="col-md-6 mb-4">
                        <div class="card h-100">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="fas fa-calendar-alt me-2"></i> Estadísticas del Período Seleccionado</h5>
                            </div>
                            <div class="card-body">
                                <?php if (isset($_GET['filtrar'])): ?>
                                    <div class="row text-center">
                                        <div class="col-md-4 mb-3">
                                            <div class="p-3 bg-light rounded">
                                                <h3><?php echo $usuarios_periodo; ?></h3>
                                                <p class="mb-0">Usuarios registrados</p>
                                            </div>
                                        </div>
                                        <div class="col-md-4 mb-3">
                                            <div class="p-3 bg-light rounded">
                                                <h3><?php echo isset($usuarios_tipo_periodo['institucional']) ? $usuarios_tipo_periodo['institucional'] : 0; ?></h3>
                                                <p class="mb-0">Institucionales</p>
                                            </div>
                                        </div>
                                        <div class="col-md-4 mb-3">
                                            <div class="p-3 bg-light rounded">
                                                <h3><?php echo isset($usuarios_tipo_periodo['externo']) ? $usuarios_tipo_periodo['externo'] : 0; ?></h3>
                                                <p class="mb-0">Externos</p>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="row text-center mt-3">
                                        <div class="col-md-4 mb-3">
                                            <div class="p-3 bg-light rounded">
                                                <h3><?php echo isset($usuarios_estado_periodo['activo']) ? $usuarios_estado_periodo['activo'] : 0; ?></h3>
                                                <p class="mb-0">Activos</p>
                                            </div>
                                        </div>
                                        <div class="col-md-4 mb-3">
                                            <div class="p-3 bg-light rounded">
                                                <h3><?php echo isset($usuarios_estado_periodo['pendiente_aprobacion']) ? $usuarios_estado_periodo['pendiente_aprobacion'] : 0; ?></h3>
                                                <p class="mb-0">Pendientes</p>
                                            </div>
                                        </div>
                                        <div class="col-md-4 mb-3">
                                            <div class="p-3 bg-light rounded">
                                                <h3><?php echo isset($usuarios_estado_periodo['rechazado']) ? $usuarios_estado_periodo['rechazado'] : 0; ?></h3>
                                                <p class="mb-0">Rechazados</p>
                                            </div>
                                        </div>
                                    </div>
                                <?php else: ?>
                                    <div class="alert alert-info">
                                        <i class="fas fa-info-circle"></i> Utiliza el filtro de fechas para ver estadísticas de un período específico.
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>
    
    <!-- Modal de Perfil -->
    <div class="modal fade" id="profileModal" tabindex="-1" aria-labelledby="profileModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="profileModalLabel">
                        <i class="fas fa-user-circle me-2"></i>Perfil de Administrador
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-3">
                        <i class="fas fa-user-circle fa-4x text-primary mb-3"></i>
                        <h5><?php echo htmlspecialchars($admin_nombre); ?></h5>
                        <p class="text-muted"><?php echo htmlspecialchars($admin_email); ?></p>
                        <?php if ($es_superadmin): ?>
                            <span class="badge bg-danger">Superadministrador</span>
                        <?php else: ?>
                            <span class="badge bg-primary">Administrador</span>
                        <?php endif; ?>
                    </div>
                    
                    <div class="row">
                        <div class="col-md-6">
                            <strong>Último acceso:</strong>
                        </div>
                        <div class="col-md-6">
                            <?php echo date('d/m/Y H:i', strtotime($admin_ultimo_acceso)); ?>
                        </div>
                    </div>
                    
                    <hr>
                    
                    <div class="d-grid gap-2">
                        <a href="logout.php" class="btn btn-danger">
                            <i class="fas fa-sign-out-alt me-2"></i>Cerrar Sesión
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" defer></script>
    
    <!-- Scripts para los gráficos -->
    <script>
        // Sistema de notificaciones
        window.showNotification = function(title, message, type = 'info') {
            // Crear elemento de notificación
            const notification = document.createElement('div');
            notification.className = `notification ${type}`;
            notification.innerHTML = `
                <div style="display: flex; align-items: center; justify-content: space-between;">
                    <div>
                        <div style="font-weight: bold; margin-bottom: 5px;">${title}</div>
                        <div style="font-size: 14px; opacity: 0.9;">${message}</div>
                    </div>
                    <button onclick="this.parentElement.parentElement.remove()" style="background: none; border: none; color: white; font-size: 18px; cursor: pointer; margin-left: 15px;">&times;</button>
                </div>
            `;
            
            // Agregar al DOM
            document.body.appendChild(notification);
            
            // Auto-remover después de 5 segundos
            setTimeout(() => {
                if (notification.parentElement) {
                    notification.remove();
                }
            }, 5000);
        };
        
        // Configuración de colores
        const colors = {
            primary: '#006064',
            secondary: '#00838f',
            accent: '#4fb3bf',
            light: '#e0f7fa',
            dark: '#002f33',
            success: '#28a745',
            warning: '#ffc107',
            danger: '#dc3545'
        };
        
        // Gráfico de tendencia de registros
        const ctxTendencia = document.getElementById('registrosTendencia').getContext('2d');
        new Chart(ctxTendencia, {
            type: 'line',
            data: {
                labels: <?php echo $meses_labels_json; ?>,
                datasets: [{
                    label: 'Nuevos registros',
                    data: <?php echo $registros_data_json; ?>,
                    backgroundColor: colors.light,
                    borderColor: colors.primary,
                    borderWidth: 2,
                    tension: 0.3,
                    pointBackgroundColor: colors.primary
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'top',
                    },
                    title: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0
                        }
                    }
                }
            }
        });
        
        // Gráfico de usuarios por tipo
        const ctxTipo = document.getElementById('usuariosTipo').getContext('2d');
        new Chart(ctxTipo, {
            type: 'doughnut',
            data: {
                labels: <?php echo $usuarios_tipo_labels_json; ?>,
                datasets: [{
                    data: <?php echo $usuarios_tipo_json; ?>,
                    backgroundColor: [colors.primary, colors.accent],
                    borderColor: '#fff',
                    borderWidth: 2
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        position: 'bottom',
                    }
                }
            }
        });
        
        // Gráfico de usuarios por estado
        const ctxEstado = document.getElementById('usuariosEstado').getContext('2d');
        new Chart(ctxEstado, {
            type: 'bar',
            data: {
                labels: <?php echo $usuarios_estado_labels_json; ?>,
                datasets: [{
                    label: 'Usuarios',
                    data: <?php echo $usuarios_estado_json; ?>,
                    backgroundColor: [
                        colors.success,
                        colors.warning,
                        colors.danger
                    ],
                    borderWidth: 0
                }]
            },
            options: {
                responsive: true,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true,
                        ticks: {
                            precision: 0
                        }
                    }
                }
            }
        });
        

        
        // Funcionalidad para el botón Imprimir
        const btnImprimir = document.getElementById('btnImprimir');
        if (btnImprimir) {
            btnImprimir.addEventListener('click', function() {
                // Mostrar notificación antes de imprimir
                if (window.showNotification) {
                    window.showNotification('Preparando Impresión', 'Se abrirá el diálogo de impresión en breve...', 'info');
                }
                
                // Pequeño retraso para que se muestre la notificación antes de imprimir
                setTimeout(function() {
                    window.print();
                }, 1000);
            });
        }
        

    </script>
    <script>
    // Eliminamos el evento unload que cerraba la sesión al navegar entre páginas
    // window.addEventListener('unload', function() {
    //     if (navigator.sendBeacon) {
    //         navigator.sendBeacon('logout.php', new URLSearchParams({ 'accion': 'cerrar_sesion' }));
    //     } else {
    //         var xhr = new XMLHttpRequest();
    //         xhr.open('POST', 'logout.php', false);
    //         xhr.setRequestHeader('Content-Type', 'application/x-www-form-urlencoded');
    //         xhr.send('accion=cerrar_sesion');
    //     }
    // });
    </script>
</body>
</html>