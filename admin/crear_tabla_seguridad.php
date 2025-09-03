<?php
/**
 * Script para crear tablas de seguridad - Ecosistema VIDA UG
 * 
 * Este script crea las tablas necesarias para mejorar la seguridad del sistema,
 * incluyendo registro de intentos de login y auditoría.
 *
 * @author Ecosistema VIDA UG
 * @version 1.0
 * @package Sistema de Reservaciones
 */

// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../config/session_config.php';
session_start();
require_once '../config/database.php';

// Verificar si el usuario está logueado como administrador
if (!isset($_SESSION['usuario_id']) || $_SESSION['usuario_tipo'] != 'admin') {
    header('Location: ../login.php');
    exit;
}

$mensaje = '';
$tipo_mensaje = '';

try {
    // Crear tabla para intentos de login fallidos
    $sql_login_attempts = "
        CREATE TABLE IF NOT EXISTS login_attempts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ip_address VARCHAR(45) NOT NULL,
            email VARCHAR(255) NOT NULL,
            attempt_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            user_agent TEXT,
            INDEX idx_ip_time (ip_address, attempt_time),
            INDEX idx_email_time (email, attempt_time)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ";
    
    if ($conn->query($sql_login_attempts)) {
        $mensaje .= "✓ Tabla 'login_attempts' creada correctamente.<br>";
    } else {
        throw new Exception("Error al crear tabla 'login_attempts': " . $conn->error);
    }
    
    // Crear tabla para auditoría de acciones administrativas
    $sql_admin_audit = "
        CREATE TABLE IF NOT EXISTS admin_audit (
            id INT AUTO_INCREMENT PRIMARY KEY,
            admin_id INT NOT NULL,
            action VARCHAR(100) NOT NULL,
            table_affected VARCHAR(50),
            record_id INT,
            old_values JSON,
            new_values JSON,
            ip_address VARCHAR(45),
            user_agent TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (admin_id) REFERENCES administradores(id) ON DELETE CASCADE,
            INDEX idx_admin_action (admin_id, action),
            INDEX idx_created_at (created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ";
    
    if ($conn->query($sql_admin_audit)) {
        $mensaje .= "✓ Tabla 'admin_audit' creada correctamente.<br>";
    } else {
        throw new Exception("Error al crear tabla 'admin_audit': " . $conn->error);
    }
    
    // Agregar campo 'activo' a la tabla administradores si no existe
    $sql_check_activo = "SHOW COLUMNS FROM administradores LIKE 'activo'";
    $result = $conn->query($sql_check_activo);
    
    if ($result->num_rows == 0) {
        $sql_add_activo = "ALTER TABLE administradores ADD COLUMN activo TINYINT(1) DEFAULT 1 AFTER nivel";
        if ($conn->query($sql_add_activo)) {
            $mensaje .= "✓ Campo 'activo' agregado a tabla 'administradores'.<br>";
        } else {
            throw new Exception("Error al agregar campo 'activo': " . $conn->error);
        }
    } else {
        $mensaje .= "✓ Campo 'activo' ya existe en tabla 'administradores'.<br>";
    }
    
    // Crear tabla para configuración de seguridad
    $sql_security_config = "
        CREATE TABLE IF NOT EXISTS security_config (
            id INT AUTO_INCREMENT PRIMARY KEY,
            setting_name VARCHAR(50) UNIQUE NOT NULL,
            setting_value TEXT NOT NULL,
            description TEXT,
            updated_by INT,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (updated_by) REFERENCES administradores(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
    ";
    
    if ($conn->query($sql_security_config)) {
        $mensaje .= "✓ Tabla 'security_config' creada correctamente.<br>";
    } else {
        throw new Exception("Error al crear tabla 'security_config': " . $conn->error);
    }
    
    // Insertar configuraciones de seguridad por defecto
    $default_configs = [
        ['max_login_attempts', '5', 'Máximo número de intentos de login fallidos antes de bloquear IP'],
        ['login_block_time', '15', 'Tiempo de bloqueo en minutos después de exceder intentos'],
        ['session_timeout', '120', 'Tiempo de expiración de sesión en minutos'],
        ['password_min_length', '8', 'Longitud mínima de contraseña'],
        ['require_strong_password', '1', 'Requerir contraseñas fuertes (1=sí, 0=no)'],
        ['enable_2fa', '0', 'Habilitar autenticación de dos factores (1=sí, 0=no)']
    ];
    
    foreach ($default_configs as $config) {
        $stmt = $conn->prepare("INSERT IGNORE INTO security_config (setting_name, setting_value, description) VALUES (?, ?, ?)");
        $stmt->bind_param("sss", $config[0], $config[1], $config[2]);
        $stmt->execute();
    }
    
    $mensaje .= "✓ Configuraciones de seguridad por defecto insertadas.<br>";
    
    // Crear índices adicionales para mejorar rendimiento
    $indices = [
        "CREATE INDEX IF NOT EXISTS idx_reservaciones_estado_fecha ON reservaciones(estado, fecha_inicio)",
        "CREATE INDEX IF NOT EXISTS idx_usuarios_internos_estado ON usuarios_internos(estado)",
        "CREATE INDEX IF NOT EXISTS idx_usuarios_externos_estado ON usuarios_externos(estado)",
        "CREATE INDEX IF NOT EXISTS idx_notificaciones_usuario_leido ON notificaciones(usuario_interno_id, leido)",
        "CREATE INDEX IF NOT EXISTS idx_horarios_disponibles_espacio ON horarios_disponibles(espacio_id, activo)"
    ];
    
    foreach ($indices as $index_sql) {
        if ($conn->query($index_sql)) {
            $mensaje .= "✓ Índice creado correctamente.<br>";
        }
    }
    
    $tipo_mensaje = 'success';
    $mensaje = "<strong>¡Tablas de seguridad creadas exitosamente!</strong><br><br>" . $mensaje;
    $mensaje .= "<br><strong>Recomendaciones:</strong><br>";
    $mensaje .= "• Revisar la configuración de seguridad en el panel de administración<br>";
    $mensaje .= "• Cambiar las contraseñas por defecto<br>";
    $mensaje .= "• Configurar copias de seguridad automáticas<br>";
    $mensaje .= "• Revisar los logs de auditoría regularmente";
    
} catch (Exception $e) {
    $tipo_mensaje = 'danger';
    $mensaje = "Error al crear las tablas de seguridad: " . $e->getMessage();
}

$conn->close();
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Crear Tablas de Seguridad - Ecosistema VIDA UG</title>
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
        }
        .navbar-brand span {
            color: var(--ug-gold);
        }
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
        }
        .card-header {
            background-color: var(--ug-blue);
            color: white;
            border-radius: 10px 10px 0 0;
        }
        .btn-primary {
            background-color: var(--ug-blue);
            border-color: var(--ug-blue);
        }
        .btn-primary:hover {
            background-color: #002045;
            border-color: #002045;
        }
    </style>
</head>
<body>
    <!-- Navbar -->
    <nav class="navbar navbar-expand-lg navbar-dark">
        <div class="container-fluid">
            <a class="navbar-brand" href="index.php">
                <i class="fas fa-leaf me-2"></i>
                Ecosistema <span>VIDA UG</span>
            </a>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-header">
                        <h5 class="mb-0">
                            <i class="fas fa-shield-alt me-2"></i>
                            Creación de Tablas de Seguridad
                        </h5>
                    </div>
                    <div class="card-body">
                        <?php if ($mensaje): ?>
                            <div class="alert alert-<?php echo $tipo_mensaje; ?>" role="alert">
                                <?php echo $mensaje; ?>
                            </div>
                        <?php endif; ?>
                        
                        <div class="text-center mt-4">
                            <a href="index.php" class="btn btn-primary">
                                <i class="fas fa-arrow-left me-2"></i>
                                Volver al Panel de Administración
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>