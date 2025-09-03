<?php
/**
 * Sistema de Login Seguro - Ecosistema VIDA UG
 * 
 * Implementa autenticación segura con gestión avanzada de sesiones
 */

// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../../config/session_config.php';
session_start();
require_once '../../config/database.php';
require_once '../../functions/validation.php';

// Aplicar validaciones de seguridad de sesión
validar_sesion_segura();

$errores = [];
$mensaje = '';

if (isset($_SESSION['usuario_id'])) {
    if ($_SESSION['usuario_tipo'] == 'admin') {
        header("Location: ../../admin/index.php");
    } else {
        header("Location: ../../modules/reservaciones/dashboard.php");
    }
    exit;
}
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    if (empty($email)) {
        $errores[] = "El correo electrónico es obligatorio";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errores[] = "El formato del correo electrónico no es válido";
    }
    
    if (empty($password)) {
        $errores[] = "La contraseña es obligatoria";
    }
    
    if (!isset($_SESSION['intentos_login'])) {
        $_SESSION['intentos_login'] = 0;
    }
    
    $max_intentos = 5;
    $tiempo_espera = 300;
    
    if ($_SESSION['intentos_login'] >= $max_intentos) {
        if (!isset($_SESSION['tiempo_bloqueo']) || (time() - $_SESSION['tiempo_bloqueo']) > $tiempo_espera) {
            $_SESSION['intentos_login'] = 0;
            $_SESSION['tiempo_bloqueo'] = null;
        } else {
            $tiempo_restante = ceil(($tiempo_espera - (time() - $_SESSION['tiempo_bloqueo'])) / 60);
            $errores[] = "Has excedido el número máximo de intentos. Por favor, espera $tiempo_restante minutos antes de intentarlo nuevamente.";
        }
    }
    if (empty($errores)) {
        // Primero verificar si es un administrador
        $stmt = $conn->prepare("SELECT id, nombre, email, password, nivel, activo FROM administradores WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $resultado = $stmt->get_result();
        
        if ($resultado->num_rows > 0) {
            $admin = $resultado->fetch_assoc();
            
            // Verificar si la cuenta está activa
            if ($admin['activo'] != 1) {
                $errores[] = "Cuenta de administrador desactivada";
            } elseif (password_verify($password, $admin['password'])) {
                // Establecer variables de sesión seguras
                $_SESSION['usuario_id'] = $admin['id'];
                $_SESSION['usuario_nombre'] = $admin['nombre'];
                $_SESSION['usuario_apellidos'] = ''; // Los administradores no tienen apellidos en la BD
                $_SESSION['usuario_email'] = $admin['email'];
                $_SESSION['usuario_tipo'] = 'admin';
                $_SESSION['usuario_nivel'] = $admin['nivel'];
                
                // Configurar seguridad de sesión
                $_SESSION['session_start_time'] = time();
                $_SESSION['last_activity'] = time();
                $_SESSION['user_ip'] = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
                $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
                $_SESSION['session_id_regenerated'] = time();
                
                // Regenerar ID de sesión por seguridad
                session_regenerate_id(true);
                
                $fecha_actual = date('Y-m-d H:i:s');
                $stmt = $conn->prepare("UPDATE administradores SET ultimo_acceso = ? WHERE id = ?");
                $stmt->bind_param("si", $fecha_actual, $admin['id']);
                $stmt->execute();
                
                $_SESSION['intentos_login'] = 0;
                $_SESSION['tiempo_bloqueo'] = null;
                
                // Log del login exitoso
                error_log("[LOGIN] Admin {$admin['id']} ({$admin['email']}) - Login exitoso");
                
                header("Location: ../../admin/index.php");
                exit;
            } else {
                $errores[] = "Contraseña incorrecta";
            }
        } else {
            // Si no es administrador, verificar usuarios normales
            $stmt = $conn->prepare("SELECT id, nombre, apellidos, email, password, 'institucional' AS tipo, estado FROM usuarios_internos WHERE email = ?");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $resultado = $stmt->get_result();
            if ($resultado->num_rows > 0) {
                $usuario = $resultado->fetch_assoc();
            } else {
                $stmt = $conn->prepare("SELECT id, nombre, apellidos, email, password, 'externo' AS tipo, estado FROM usuarios_externos WHERE email = ?");
                $stmt->bind_param("s", $email);
                $stmt->execute();
                $resultado = $stmt->get_result();
                if ($resultado->num_rows > 0) {
                    $usuario = $resultado->fetch_assoc();
                } else {
                    $usuario = false;
                }
            }
            if ($usuario) {
                if (password_verify($password, $usuario['password'])) {
                    if ($usuario['estado'] == 'activo') {
                        // Establecer variables de sesión seguras
                        $_SESSION['usuario_id'] = $usuario['id'];
                        $_SESSION['usuario_nombre'] = $usuario['nombre'];
                        $_SESSION['usuario_apellidos'] = $usuario['apellidos'];
                        $_SESSION['usuario_email'] = $usuario['email'];
                        $_SESSION['usuario_tipo'] = $usuario['tipo'];
                        
                        // Configurar seguridad de sesión
                        $_SESSION['session_start_time'] = time();
                        $_SESSION['last_activity'] = time();
                        $_SESSION['user_ip'] = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
                        $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? 'unknown';
                        $_SESSION['session_id_regenerated'] = time();
                        
                        // Regenerar ID de sesión por seguridad
                        session_regenerate_id(true);
                        
                        // Actualizar último acceso si la columna existe
                        $tabla = ($usuario['tipo'] === 'institucional') ? 'usuarios_internos' : 'usuarios_externos';
                        $fecha_actual = date('Y-m-d H:i:s');
                        
                        try {
                            $stmt = $conn->prepare("SHOW COLUMNS FROM {$tabla} LIKE 'ultimo_acceso'");
                            $stmt->execute();
                            $result = $stmt->get_result();
                            
                            if ($result->num_rows > 0) {
                                $stmt = $conn->prepare("UPDATE {$tabla} SET ultimo_acceso = ? WHERE id = ?");
                                $stmt->bind_param("si", $fecha_actual, $usuario['id']);
                                $stmt->execute();
                            }
                        } catch (Exception $e) {
                            error_log("[LOGIN] Error actualizando último acceso: " . $e->getMessage());
                        }
                        
                        $_SESSION['intentos_login'] = 0;
                        $_SESSION['tiempo_bloqueo'] = null;
                        
                        // Log del login exitoso
                        error_log("[LOGIN] Usuario {$usuario['id']} ({$usuario['email']}) - Tipo: {$usuario['tipo']} - Login exitoso");
                        
                        header("Location: ../../modules/reservaciones/dashboard.php");
                        exit;
                    } elseif ($usuario['estado'] == 'pendiente_verificacion') {
                        $errores[] = "Tu cuenta aún no ha sido verificada. Por favor, revisa tu correo electrónico para completar la verificación.";
                    } elseif ($usuario['estado'] == 'pendiente_aprobacion') {
                        $errores[] = "Tu cuenta está pendiente de aprobación por un administrador. Te notificaremos cuando sea aprobada.";
                    } elseif ($usuario['estado'] == 'rechazado') {
                        $errores[] = "Lo sentimos, tu solicitud de cuenta ha sido rechazada. Para más información, contacta al administrador.";
                    }
                } else {
                    $errores[] = "Contraseña incorrecta";
                }
            } else {
                $errores[] = "No existe una cuenta con este correo electrónico";
                $_SESSION['intentos_login']++;
                if ($_SESSION['intentos_login'] >= 5) {
                    $_SESSION['tiempo_bloqueo'] = time();
                }
            }
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Iniciar Sesión - Ecosistema VIDA UG</title>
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
        .navbar-brand {
            font-weight: bold;
            color: white;
        }
        .navbar-brand span {
            color: var(--ug-gold);
        }
        .navbar-logos {
            display: flex;
            align-items: center;
        }
        .navbar-logos img {
            max-height: 80px;
            width: auto;
        }
        @media (max-width: 768px) {
            .navbar-logos img {
                max-height: 50px;
            }
        }
        .login-container {
            margin-top: 50px;
            margin-bottom: 50px;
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
        .form-label {
            font-weight: 500;
        }
        footer {
            background: linear-gradient(rgba(0, 0, 0, 0.5), rgba(0, 0, 0, 0.5)), url('../../public/assets/img/Material  nuevo sistema/Portadas y botones/Pie de página.png');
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
            position: relative;
        }
        
        footer .container-fluid {
            width: 100%;
            max-width: 100%;
            padding-left: 15px;
            padding-right: 15px;
        }
        
        .alert {
            border-radius: 10px;
        }

    </style>
</head>
<body>
    <header class="py-3" style="background-color: #202c53;">
        <div class="container text-center">
            <img src="../../public/assets/img/Logos/ApisUG_fondo azul.png" alt="Logo UG" style="height:120px; display:block; margin:0 auto;">
            <nav class="mt-3">
                <ul class="nav justify-content-center">
                    <li class="nav-item">
                        <a class="nav-link text-white" href="../../index.php">Inicio</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link text-white" href="tipos-registro.php">Registro</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link text-white active" href="login.php">Iniciar Sesión</a>
                    </li>

                  <li class="nav-item"><a class="nav-link text-white" href="../../modules/bolsa_trabajo/vista vacantes.php">Ver Vacantes</a></li>

                </ul>
            </nav>
        </div>
    </header>

    <div class="container login-container">
        <div class="row justify-content-center">
            <div class="col-md-10">

                <?php if (!empty($errores)): ?>
                    <?php foreach ($errores as $error): ?>
                        <div class="alert alert-danger alert-dismissible fade show" role="alert">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <?php echo htmlspecialchars($error); ?>
                            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>

                <?php if (!empty($mensaje)): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i>
                        <?php echo htmlspecialchars($mensaje); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <div class="card">
                    <div class="row g-0">
                        <div class="col-12">
                            <div class="card-header">
                                <h4 class="mb-0">Iniciar Sesión</h4>
                            </div>
                            <div class="card-body p-4">
                                <p class="card-text mb-4">Ingresa tus credenciales para acceder al sistema</p>
                                
                                <form action="login.php" method="POST" novalidate>
                                    <div class="mb-3">
                                        <label for="email" class="form-label">Correo Electrónico</label>
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="fas fa-envelope"></i></span>
                                            <input type="email" class="form-control" id="email" name="email" value="<?php echo isset($email) ? htmlspecialchars($email) : ''; ?>" required>
                                        </div>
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
                                    
                                    <div class="mb-3 form-check">
                                        <input type="checkbox" class="form-check-input" id="recordar" name="recordar">
                                        <label class="form-check-label" for="recordar">Recordar mis datos</label>
                                    </div>
                                    
                                    <div class="d-grid gap-2">
                                        <button type="submit" class="btn btn-primary btn-lg">Iniciar Sesión</button>
                                    </div>
                                </form>
                                
                                <div class="mt-4 text-center">
                                    <p><a href="recuperar-password.php">¿Olvidaste tu contraseña?</a></p>
                                    <p class="mb-0">¿No tienes una cuenta? <a href="tipos-registro.php">Regístrate aquí</a></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>


    <footer class="text-center">
        <div class="container-fluid">
            <div class="row">
                <div class="col-12">
                    <img src="../../public/assets/img/Logos/VIDAUG.png" alt="Ecosistema VIDA UG" style="max-width: 320px; width: 100%; height: auto; margin-bottom: 10px; display: block; margin-left: auto; margin-right: auto;">
                </div>
            </div>
        </div>
    </footer>


    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" defer></script>
    
    <script>
        document.getElementById('togglePassword').addEventListener('click', function() {
            const passwordInput = document.getElementById('password');
            const icon = this.querySelector('i');
            
            if (passwordInput.type === 'password') {
                passwordInput.type = 'text';
                icon.classList.remove('fa-eye');
                icon.classList.add('fa-eye-slash');
            } else {
                passwordInput.type = 'password';
                icon.classList.remove('fa-eye-slash');
                icon.classList.add('fa-eye');
            }
        });
        
        // Configurar seguridad de sesión solo si el usuario está logueado
        <?php if (isset($_SESSION['usuario_id'])): ?>
        // Cargar el sistema de seguridad de sesiones
        const script = document.createElement('script');
        script.src = 'js/session_security.js';
        script.onload = function() {
            // Inicializar el sistema de seguridad
            const sessionSecurity = new SessionSecurity({
                validateUrl: 'functions/validate_session.php',
                heartbeatUrl: 'functions/session_heartbeat.php',
                logoutUrl: 'logout.php',
                validateInterval: 60000, // 1 minuto
                heartbeatInterval: 300000, // 5 minutos
                enableBeforeUnload: true,
                enableVisibilityChange: true,
                debug: false
            });
            
            sessionSecurity.init();
            
            // Log de inicialización
            console.log('[SESSION] Sistema de seguridad de sesiones inicializado');
        };
        document.head.appendChild(script);
        <?php endif; ?>
    </script>
</body>
</html>