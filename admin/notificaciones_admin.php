<?php
/**
 * Notificaciones para Administradores - Ecosistema VIDA UG
 * 
 * Este archivo muestra todas las notificaciones dirigidas a los administradores
 * del sistema, incluyendo nuevas reservaciones y eventos del sistema.
 *
 * @author Ecosistema VIDA UG
 * @version 1.0
 * @package Sistema de Reservaciones
 */

// Iniciar sesión y conectar a la base de datos
// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../config/session_config.php';
session_start();
require_once '../config/database.php';

// Verificar si el usuario está logueado como administrador
if (!isset($_SESSION['usuario_id']) || !isset($_SESSION['usuario_tipo']) || $_SESSION['usuario_tipo'] != 'admin') {
    header('Location: ../login.php');
    exit();
}

// Aplicar validaciones de seguridad de sesión
validar_sesion_segura();

$admin_id = $_SESSION['usuario_id'];
$admin_nombre = isset($_SESSION['usuario_nombre']) ? $_SESSION['usuario_nombre'] : 'Administrador';

// Marcar todas las notificaciones como leídas
if (isset($_POST['marcar_leidas'])) {
    $stmt = $conn->prepare("UPDATE notificaciones SET leido = 1 WHERE admin_id = ?");
    $stmt->bind_param("i", $admin_id);
    $stmt->execute();
    header('Location: notificaciones_admin.php');
    exit();
}

// Obtener todas las notificaciones del administrador
$stmt = $conn->prepare("SELECT id, tipo, mensaje, fecha_creacion, leido FROM notificaciones WHERE admin_id = ? ORDER BY fecha_creacion DESC");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$result = $stmt->get_result();
$todas_notificaciones = $result->fetch_all(MYSQLI_ASSOC);

// Contar notificaciones no leídas
$num_no_leidas = 0;
foreach ($todas_notificaciones as $notif) {
    if (!$notif['leido']) {
        $num_no_leidas++;
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notificaciones - Administración Ecosistema VIDA UG</title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    
    <style>
        :root {
            --ug-blue: #003366;
            --ug-light-blue: #0066cc;
            --ug-gold: #ffcc00;
            --ug-gray: #f8f9fa;
        }
        
        body {
            background-color: var(--ug-gray);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .navbar {
            background: linear-gradient(135deg, var(--ug-blue) 0%, var(--ug-light-blue) 100%);
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }
        
        .navbar-brand span {
            color: var(--ug-gold);
            font-weight: bold;
        }
        
        .notification-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            margin-bottom: 1rem;
            transition: all 0.3s ease;
            border-left: 4px solid var(--ug-blue);
        }
        
        .notification-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }
        
        .notification-card.unread {
            border-left-color: #dc3545;
            background: linear-gradient(135deg, #fff 0%, #fff8f8 100%);
        }
        
        .notification-header {
            padding: 1.5rem;
            border-bottom: 1px solid #f0f0f0;
        }
        
        .notification-body {
            padding: 1.5rem;
        }
        
        .notification-type {
            display: inline-block;
            padding: 0.25rem 0.75rem;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            text-transform: uppercase;
        }
        
        .type-sistema {
            background-color: #d1ecf1;
            color: #0c5460;
        }
        
        .type-reservacion {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .notification-date {
            color: #6c757d;
            font-size: 0.9rem;
        }
        
        .notification-message {
            color: #495057;
            line-height: 1.6;
        }
        
        .back-btn {
            background: linear-gradient(45deg, var(--ug-blue), var(--ug-light-blue));
            border: none;
            color: white;
            padding: 0.75rem 2rem;
            border-radius: 25px;
            font-weight: 600;
            transition: all 0.3s ease;
            text-decoration: none;
            display: inline-block;
        }
        
        .back-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
            color: white;
            text-decoration: none;
        }
        
        .header-card {
            background: white;
            border-radius: 15px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            padding: 2rem;
            margin-bottom: 2rem;
        }
        
        .no-notifications {
            text-align: center;
            padding: 3rem;
            color: #6c757d;
        }
        
        .no-notifications i {
            font-size: 4rem;
            margin-bottom: 1rem;
            opacity: 0.5;
        }
    </style>
</head>
<body>
    <!-- Barra de navegación -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="../index.php">Ecosistema <span>VIDA UG</span> | Admin</a>
            <div class="navbar-nav ms-auto">
                <a class="nav-link" href="../index.php">
                    <i class="fas fa-arrow-left me-1"></i> Volver al Panel
                </a>
            </div>
        </div>
    </nav>
    
    <div class="container mt-4">
        <!-- Encabezado -->
        <div class="header-card">
            <div class="row align-items-center">
                <div class="col-md-8">
                    <h1 class="mb-3">
                        <i class="fas fa-bell text-primary me-3"></i>
                        Notificaciones del Sistema
                    </h1>
                    <p class="text-muted mb-0">
                        Historial completo de notificaciones para <?php echo htmlspecialchars($admin_nombre); ?>
                    </p>
                </div>
                <div class="col-md-4 text-md-end">
                    <?php if ($num_no_leidas > 0): ?>
                    <form method="POST" class="d-inline">
                        <button type="submit" name="marcar_leidas" class="btn btn-outline-primary">
                            <i class="fas fa-check-double me-2"></i>
                            Marcar todas como leídas
                        </button>
                    </form>
                    <?php endif; ?>
                    <a href="reservaciones.php" class="back-btn ms-2">
                        <i class="fas fa-calendar-check me-2"></i>
                        Ir a Reservaciones
                    </a>
                </div>
            </div>
        </div>
        
        <!-- Estadísticas -->
        <div class="row mb-4">
            <div class="col-md-4">
                <div class="card text-center">
                    <div class="card-body">
                        <h3 class="text-primary"><?php echo count($todas_notificaciones); ?></h3>
                        <p class="text-muted mb-0">Total de Notificaciones</p>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card text-center">
                    <div class="card-body">
                        <h3 class="text-danger"><?php echo $num_no_leidas; ?></h3>
                        <p class="text-muted mb-0">No Leídas</p>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card text-center">
                    <div class="card-body">
                        <h3 class="text-success"><?php echo count($todas_notificaciones) - $num_no_leidas; ?></h3>
                        <p class="text-muted mb-0">Leídas</p>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Lista de notificaciones -->
        <?php if (empty($todas_notificaciones)): ?>
            <div class="notification-card">
                <div class="no-notifications">
                    <i class="fas fa-bell-slash"></i>
                    <h4>No hay notificaciones</h4>
                    <p>Aún no has recibido ninguna notificación en el sistema.</p>
                </div>
            </div>
        <?php else: ?>
            <?php foreach ($todas_notificaciones as $notification): ?>
                <div class="notification-card <?php echo !$notification['leido'] ? 'unread' : ''; ?>">
                    <div class="notification-header">
                        <div class="d-flex justify-content-between align-items-center">
                            <span class="notification-type type-<?php echo $notification['tipo']; ?>">
                                <?php 
                                switch($notification['tipo']) {
                                    case 'sistema':
                                        echo '<i class="fas fa-cog me-1"></i>Sistema';
                                        break;
                                    case 'reservacion':
                                        echo '<i class="fas fa-calendar me-1"></i>Reservación';
                                        break;
                                    default:
                                        echo '<i class="fas fa-info-circle me-1"></i>' . ucfirst($notification['tipo']);
                                }
                                ?>
                            </span>
                            <div class="d-flex align-items-center">
                                <span class="notification-date me-2">
                                    <i class="fas fa-clock me-1"></i>
                                    <?php echo date('d/m/Y H:i', strtotime($notification['fecha_creacion'])); ?>
                                </span>
                                <?php if (!$notification['leido']): ?>
                                <span class="badge bg-danger">Nueva</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="notification-body">
                        <div class="notification-message">
                            <?php echo nl2br(htmlspecialchars($notification['mensaje'])); ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
        
        <!-- Botón para volver -->
        <div class="text-center mt-4 mb-5">
            <a href="reservaciones.php" class="back-btn">
                <i class="fas fa-arrow-left me-2"></i>
                Volver a Reservaciones
            </a>
        </div>
    </div>
    
    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>