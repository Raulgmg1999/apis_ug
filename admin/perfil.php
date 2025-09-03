<?php
// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../config/session_config.php';
session_start();
require_once '../config/database.php';

// Verificar si el usuario está logueado como administrador
if (!isset($_SESSION['usuario_id']) || $_SESSION['usuario_tipo'] != 'admin') {
    header('Location: ../login.php');
    exit;
}

// Aplicar validaciones de seguridad de sesión
validar_sesion_segura();

// Obtener información del administrador
$admin_id = $_SESSION['usuario_id'];
$admin_nombre = $_SESSION['usuario_nombre'];
$admin_nivel = $_SESSION['usuario_nivel'];

// Procesar formulario de actualización
$mensaje = '';
$tipo_mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['actualizar_perfil'])) {
    // Obtener y sanitizar datos
    $nombre = isset($_POST['nombre']) ? htmlspecialchars(trim($_POST['nombre']), ENT_QUOTES, 'UTF-8') : '';
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    
    // Validar datos
    $errores = [];
    
    if (empty($nombre)) {
        $errores[] = "El nombre es obligatorio";
    }
    
    if (empty($email)) {
        $errores[] = "El correo electrónico es obligatorio";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errores[] = "El formato del correo electrónico no es válido";
    }
    
    // Verificar si el email ya existe (excluyendo el usuario actual)
    $stmt = $conn->prepare("SELECT id FROM administradores WHERE email = ? AND id != ?");
    $stmt->bind_param("si", $email, $admin_id);
    $stmt->execute();
    $resultado = $stmt->get_result();
    
    if ($resultado->num_rows > 0) {
        $errores[] = "El correo electrónico ya está registrado por otro administrador";
    }
    
    // Si no hay errores, actualizar perfil
    if (empty($errores)) {
        $stmt = $conn->prepare("UPDATE administradores SET nombre = ?, email = ? WHERE id = ?");
        $stmt->bind_param("ssi", $nombre, $email, $admin_id);
        
        if ($stmt->execute()) {
            // Actualizar datos de sesión
            $_SESSION['usuario_nombre'] = $nombre;
            $_SESSION['usuario_email'] = $email;
            
            $mensaje = "Perfil actualizado correctamente";
            $tipo_mensaje = "success";
            
            // Actualizar variables locales
            $admin_nombre = $nombre;
        } else {
            $mensaje = "Error al actualizar el perfil: " . $conn->error;
            $tipo_mensaje = "danger";
        }
    } else {
        $mensaje = implode("<br>", $errores);
        $tipo_mensaje = "danger";
    }
}

// Obtener datos actuales del administrador
$stmt = $conn->prepare("SELECT nombre, email, nivel FROM administradores WHERE id = ?");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$resultado = $stmt->get_result();

if ($resultado->num_rows > 0) {
    $admin_data = $resultado->fetch_assoc();
} else {
    // Si no se encuentra el administrador, redirigir al login
    header('Location: logout.php');
    exit;
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mi Perfil - Panel de Administración - Ecosistema VIDA UG</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- Estilos unificados del panel de administración -->
    <link rel="stylesheet" href="includes/admin_styles.css">
    <style>
        /* Estilos específicos para perfil */
        .profile-section {
            text-align: center;
            margin-bottom: 2rem;
        }

        .profile-avatar {
            width: 120px;
            height: 120px;
            background-color: var(--ug-blue);
            color: white;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            margin: 0 auto 1rem;
            box-shadow: 0 4px 10px rgba(0, 0, 0, 0.1);
        }

        .profile-name {
            font-size: 1.5rem;
            font-weight: 600;
            color: var(--ug-blue);
            margin-bottom: 0.5rem;
        }

        .profile-role {
            color: #6c757d;
            font-size: 1rem;
            margin-bottom: 1rem;
        }

        /* Animaciones específicas */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .card {
            animation: fadeIn 0.5s ease-out;
        }
    </style>
</head>
<body>
    <!-- Barra de navegación superior -->
    <nav class="navbar navbar-expand-lg navbar-dark sticky-top">
        <div class="container-fluid">
            <a class="navbar-brand" href="../index.php">Ecosistema <span>VIDA UG</span> | Admin</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <div class="d-flex align-items-center">
                                <div class="user-avatar">
                                    <?php echo strtoupper(substr($admin_nombre, 0, 1)); ?>
                                </div>
                                <span class="d-none d-lg-inline"><?php echo $admin_nombre; ?></span>
                            </div>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                            <li><a class="dropdown-item active" href="perfil.php"><i class="fas fa-user me-2"></i> Mi Perfil</a></li>
                            <li><a class="dropdown-item" href="cambiar-password.php"><i class="fas fa-key me-2"></i> Cambiar Contraseña</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="logout.php"><i class="fas fa-sign-out-alt me-2"></i> Cerrar Sesión</a></li>
                        </ul>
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
            <div class="col-lg-10 content p-4">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2 class="mb-0"><i class="fas fa-user me-2 text-primary"></i>Mi Perfil</h2>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-user-circle me-2"></i>Información Personal</h5>
                    </div>
                    <div class="card-body">
                        <div class="profile-section">
                            <div class="profile-avatar">
                                <?php echo strtoupper(substr($admin_nombre, 0, 1)); ?>
                            </div>
                            <h3 class="profile-name"><?php echo htmlspecialchars($admin_nombre); ?></h3>
                            <p class="profile-role">Administrador <?php echo ucfirst($admin_nivel); ?></p>
                        </div>

                        <?php if (!empty($mensaje)): ?>
                            <?php echo mostrarAlerta($mensaje, $tipo_mensaje ?: 'info'); ?>
                        <?php endif; ?>
                        
                        <form method="POST" action="">
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label for="nombre" class="form-label">Nombre completo</label>
                                    <input type="text" class="form-control" id="nombre" name="nombre" value="<?php echo htmlspecialchars($admin_data['nombre']); ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="email" class="form-label">Correo electrónico</label>
                                    <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($admin_data['email']); ?>" required>
                                </div>
                            </div>
                            
                            <div class="text-end">
                                <button type="submit" name="actualizar_perfil" class="btn btn-primary">
                                    <i class="fas fa-save me-2"></i>Actualizar Perfil
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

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
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" defer></script>
</body>
</html>