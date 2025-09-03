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

// Procesar formulario de cambio de contraseña
$mensaje = '';
$tipo_mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cambiar_password'])) {
    // Obtener datos del formulario
    $password_actual = $_POST['password_actual'];
    $password_nueva = $_POST['password_nueva'];
    $password_confirmar = $_POST['password_confirmar'];
    
    // Validar datos
    $errores = [];
    
    if (empty($password_actual)) {
        $errores[] = "La contraseña actual es obligatoria";
    }
    
    if (empty($password_nueva)) {
        $errores[] = "La nueva contraseña es obligatoria";
    } elseif (strlen($password_nueva) < 8) {
        $errores[] = "La nueva contraseña debe tener al menos 8 caracteres";
    } elseif (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[@$!%*?&])[A-Za-z\d@$!%*?&]/', $password_nueva)) {
        $errores[] = "La nueva contraseña debe contener al menos: una minúscula, una mayúscula, un número y un carácter especial";
    } elseif ($password_nueva === $password_actual) {
        $errores[] = "La nueva contraseña debe ser diferente a la actual";
    }
    
    if ($password_nueva !== $password_confirmar) {
        $errores[] = "Las contraseñas no coinciden";
    }
    
    // Si no hay errores, verificar contraseña actual y actualizar
    if (empty($errores)) {
        // Obtener contraseña actual de la base de datos
        $stmt = $conn->prepare("SELECT password FROM administradores WHERE id = ?");
        $stmt->bind_param("i", $admin_id);
        $stmt->execute();
        $resultado = $stmt->get_result();
        
        if ($resultado->num_rows > 0) {
            $admin_data = $resultado->fetch_assoc();
            
            // Verificar si la contraseña actual es correcta
            if (password_verify($password_actual, $admin_data['password'])) {
                // Encriptar nueva contraseña
                $password_hash = password_hash($password_nueva, PASSWORD_DEFAULT);
                
                // Actualizar contraseña en la base de datos
                $stmt = $conn->prepare("UPDATE administradores SET password = ? WHERE id = ?");
                $stmt->bind_param("si", $password_hash, $admin_id);
                
                if ($stmt->execute()) {
                    $mensaje = "Contraseña actualizada correctamente";
                    $tipo_mensaje = "success";
                } else {
                    $mensaje = "Error al actualizar la contraseña: " . $conn->error;
                    $tipo_mensaje = "danger";
                }
            } else {
                $mensaje = "La contraseña actual es incorrecta";
                $tipo_mensaje = "danger";
            }
        } else {
            $mensaje = "Error al verificar la cuenta de administrador";
            $tipo_mensaje = "danger";
        }
    } else {
        $mensaje = implode("<br>", $errores);
        $tipo_mensaje = "danger";
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cambiar Contraseña - Panel de Administración - Ecosistema VIDA UG</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --ug-blue: #003057;
            --ug-gold: #F2A900;
            --ug-light-blue: #e6f0f7;
            --ug-light-gold: #fff8e6;
            --ug-gray: #f8f9fa;
            --shadow-sm: 0 2px 5px rgba(0, 0, 0, 0.05);
            --shadow-md: 0 4px 10px rgba(0, 0, 0, 0.1);
            --shadow-lg: 0 10px 25px rgba(0, 0, 0, 0.1);
            --transition: all 0.3s ease;
        }

        body {
            background-color: var(--ug-gray);
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        /* Navbar */
        .navbar {
            background-color: var(--ug-blue);
            box-shadow: var(--shadow-md);
        }

        .navbar-brand {
            font-weight: bold;
            color: white;
        }

        .navbar-brand span {
            color: var(--ug-gold);
        }

        .user-avatar {
            width: 32px;
            height: 32px;
            background-color: var(--ug-gold);
            color: var(--ug-blue);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 8px;
        }

        /* Sidebar */
        .sidebar {
            background-color: white;
            height: calc(100vh - 56px);
            box-shadow: var(--shadow-md);
            padding: 1rem 0;
        }

        .sidebar-link {
            display: block;
            padding: 0.75rem 1.5rem;
            color: #495057;
            text-decoration: none;
            transition: var(--transition);
            border-left: 3px solid transparent;
        }

        .sidebar-link:hover {
            background-color: var(--ug-light-blue);
            color: var(--ug-blue);
            border-left-color: var(--ug-blue);
        }

        .sidebar-link.active {
            background-color: var(--ug-light-blue);
            color: var(--ug-blue);
            border-left-color: var(--ug-gold);
            font-weight: 500;
        }

        .sidebar-link i {
            width: 20px;
            margin-right: 10px;
        }

        /* Content */
        .content {
            background-color: var(--ug-gray);
            min-height: calc(100vh - 56px);
        }

        /* Cards */
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: var(--shadow-md);
            transition: var(--transition);
            margin-bottom: 1.5rem;
        }

        .card:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .card-header {
            background-color: white;
            border-bottom: 2px solid var(--ug-light-blue);
            padding: 1.25rem 1.5rem;
        }

        .card-header h5 {
            color: var(--ug-blue);
            font-weight: 600;
            margin: 0;
            display: flex;
            align-items: center;
        }

        .card-header h5 i {
            color: var(--ug-gold);
            margin-right: 10px;
        }

        .card-body {
            padding: 1.5rem;
        }

        /* Forms */
        .form-label {
            font-weight: 500;
            color: var(--ug-blue);
            margin-bottom: 0.5rem;
        }

        .form-control {
            border-radius: 8px;
            padding: 0.75rem 1rem;
            border: 1px solid #ced4da;
            transition: var(--transition);
            background-color: #f8f9fa;
        }

        .form-control:focus {
            box-shadow: 0 0 0 0.25rem rgba(0, 48, 87, 0.15);
            border-color: var(--ug-blue);
            background-color: white;
        }

        .form-text {
            color: #6c757d;
            font-size: 0.85rem;
            margin-top: 0.5rem;
        }

        /* Buttons */
        .btn {
            padding: 0.6rem 1.25rem;
            border-radius: 8px;
            font-weight: 500;
            transition: var(--transition);
            box-shadow: var(--shadow-sm);
        }

        .btn-primary {
            background-color: var(--ug-blue);
            border-color: var(--ug-blue);
        }

        .btn-primary:hover {
            background-color: #002040;
            border-color: #002040;
            transform: translateY(-2px);
            box-shadow: var(--shadow-md);
        }

        /* Alerts */
        .alert {
            border-radius: 10px;
            border: none;
            box-shadow: var(--shadow-sm);
            padding: 1rem 1.25rem;
        }

        .alert-success {
            background-color: rgba(25, 135, 84, 0.1);
            color: #198754;
        }

        .alert-danger {
            background-color: rgba(220, 53, 69, 0.1);
            color: #dc3545;
        }

        /* Animations */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .card {
            animation: fadeIn 0.5s ease-out;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .card-body {
                padding: 1rem;
            }
            
            .btn {
                padding: 0.5rem 1rem;
            }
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
                            <li><a class="dropdown-item" href="perfil.php"><i class="fas fa-user me-2"></i> Mi Perfil</a></li>
                            <li><a class="dropdown-item active" href="cambiar-password.php"><i class="fas fa-key me-2"></i> Cambiar Contraseña</a></li>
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
                    <h2 class="mb-0"><i class="fas fa-key me-2 text-primary"></i>Cambiar Contraseña</h2>
                </div>
                
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-lock me-2"></i>Actualizar Contraseña de Acceso</h5>
                    </div>
                    <div class="card-body">
                        <?php if (!empty($mensaje)): ?>
                        <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show" role="alert">
                            <i class="fas fa-<?php echo $tipo_mensaje == 'success' ? 'check-circle' : 'exclamation-circle'; ?> me-2"></i>
                            <?php echo $mensaje; ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                        </div>
                        <?php endif; ?>
                        
                        <form method="POST" action="">
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label for="password_actual" class="form-label">Contraseña actual</label>
                                    <input type="password" class="form-control" id="password_actual" name="password_actual" required>
                                </div>
                            </div>
                            
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label for="password_nueva" class="form-label">Nueva contraseña</label>
                                    <input type="password" class="form-control" id="password_nueva" name="password_nueva" required>
                                    <div class="form-text">La contraseña debe tener al menos 8 caracteres.</div>
                                </div>
                            </div>
                            
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label for="password_confirmar" class="form-label">Confirmar nueva contraseña</label>
                                    <input type="password" class="form-control" id="password_confirmar" name="password_confirmar" required>
                                </div>
                            </div>
                            
                            <div class="text-end">
                                <button type="submit" name="cambiar_password" class="btn btn-primary">
                                    <i class="fas fa-save me-2"></i>Actualizar Contraseña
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