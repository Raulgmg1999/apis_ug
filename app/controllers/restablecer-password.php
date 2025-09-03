<?php
// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../../config/session_config.php';
session_start();
require_once '../../config/database.php';
require_once '../../functions/validation.php';

// Variables para mensajes
$mensaje = '';
$tipo_mensaje = '';
$errores = [];
$token_valido = false;
$usuario_data = null;

// Verificar token
if (isset($_GET['token'])) {
    $token = $_GET['token'];
    
    // Validar token en la base de datos
    $stmt = $conn->prepare("SELECT user_id, tabla_usuario, email, expiracion, usado FROM password_reset_tokens WHERE token = ?");
    $stmt->bind_param("s", $token);
    $stmt->execute();
    $resultado = $stmt->get_result();
    
    if ($resultado->num_rows > 0) {
        $token_data = $resultado->fetch_assoc();
        
        // Verificar si el token no ha expirado y no ha sido usado
        if (!$token_data['usado'] && strtotime($token_data['expiracion']) > time()) {
            $token_valido = true;
            $usuario_data = $token_data;
        } else {
            $errores[] = "El enlace ha expirado o ya ha sido utilizado.";
        }
    } else {
        $errores[] = "Token inválido.";
    }
} else {
    $errores[] = "Token no proporcionado.";
}

// Procesar formulario de restablecimiento
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['restablecer_password']) && $token_valido) {
    $password_nueva = $_POST['password_nueva'];
    $password_confirmar = $_POST['password_confirmar'];
    
    // Validar contraseña
    $validacion = validarPassword($password_nueva);
    if (!$validacion['valido']) {
        $errores = array_merge($errores, $validacion['errores']);
    }
    
    if ($password_nueva !== $password_confirmar) {
        $errores[] = "Las contraseñas no coinciden";
    }
    
    if (empty($errores)) {
        // Encriptar nueva contraseña
        $password_hash = password_hash($password_nueva, PASSWORD_DEFAULT);
        
        // Actualizar contraseña en la tabla correspondiente
        $tabla = $usuario_data['tabla_usuario'];
        $user_id = $usuario_data['user_id'];
        
        // Preparar consulta según la tabla de usuario
        $sql_update = "";
        switch ($tabla) {
            case 'usuarios_internos':
                $sql_update = "UPDATE usuarios_internos SET password = ? WHERE id = ?";
                break;
            case 'usuarios_externos':
                $sql_update = "UPDATE usuarios_externos SET password = ? WHERE id = ?";
                break;
            default:
                $errores[] = "Tipo de usuario no válido.";
                break;
        }
        
        if (!empty($sql_update)) {
             $stmt = $conn->prepare($sql_update);
             $stmt->bind_param("si", $password_hash, $user_id);
         
             if ($stmt->execute()) {
                // Marcar token como usado
                $stmt = $conn->prepare("UPDATE password_reset_tokens SET usado = TRUE WHERE token = ?");
                $stmt->bind_param("s", $token);
                $stmt->execute();
                
                $mensaje = "Tu contraseña ha sido restablecida exitosamente. Ya puedes iniciar sesión con tu nueva contraseña.";
                $tipo_mensaje = "success";
                $token_valido = false; // Ocultar formulario
            } else {
                $errores[] = "Error al actualizar la contraseña. Inténtalo de nuevo.";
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
    <title>Restablecer Contraseña - Ecosistema VIDA UG</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --ug-blue: #202c53; 
            --ug-gold: #F2A900;
        }
        body {
            background-color: #f8f9fa;
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
            transition: transform 0.3s;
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
        .btn-primary {
            background-color: var(--ug-blue);
            border-color: var(--ug-blue);
            border-radius: 10px;
        }
        .btn-primary:hover {
            background-color: #002040;
            border-color: #002040;
        }
        .form-control {
            border-radius: 10px;
            border: 2px solid #e9ecef;
        }
        .form-control:focus {
            border-color: var(--ug-blue);
            box-shadow: 0 0 0 0.2rem rgba(32, 44, 83, 0.25);
        }
        .password-requirements {
            font-size: 0.875rem;
            color: #6c757d;
        }
        .password-requirements ul {
            margin: 0;
            padding-left: 1.2rem;
        }
        .alert {
            border-radius: 10px;
        }
        .text-primary {
            color: var(--ug-blue) !important;
        }
        .feature-icon {
            font-size: 2.5rem;
            color: var(--ug-gold);
            margin-bottom: 15px;
        }
        header {
            background-color: var(--ug-blue);
        }
        .nav-link {
            color: white !important;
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
        }
    </style>
</head>
<body>
    <header class="py-3" style="background-color: #202c53;">
        <div class="container text-center">
            <nav class="mt-3">
                <ul class="nav justify-content-center">
                    <li class="nav-item">
                        <a class="nav-link text-white" href="../../index.php">Inicio</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link text-white" href="tipos-registro.php">Registro</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link text-white" href="login.php">Iniciar Sesión</a>
                    </li>
                </ul>
            </nav>
        </div>
    </header>

    <div class="container">
        <div class="row justify-content-center align-items-center" style="min-height: 80vh;">
            <div class="col-md-6 col-lg-4">
                <div class="card">
                    <div class="card-header text-center">
                        <i class="fas fa-lock fa-2x mb-2"></i>
                        <h4 class="mb-0">Restablecer Contraseña</h4>
                    </div>
                    <div class="card-body p-4">
                        <div class="text-center mb-4">
                            <p class="text-muted">Ingresa tu nueva contraseña</p>
                        </div>
                        
                        <?php if (!empty($errores)): ?>
                            <div class="alert alert-danger">
                                <ul class="mb-0">
                                    <?php foreach ($errores as $error): ?>
                                        <li><?php echo htmlspecialchars($error); ?></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        <?php endif; ?>
                        
                        <?php if (!empty($mensaje)): ?>
                            <div class="alert alert-<?php echo $tipo_mensaje; ?>">
                                <?php echo htmlspecialchars($mensaje); ?>
                                <?php if ($tipo_mensaje === 'success'): ?>
                                    <div class="mt-3">
                                        <a href="login.php" class="btn btn-primary">Ir al Login</a>
                                    </div>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($token_valido): ?>
                            <form method="POST" action="">
                                <input type="hidden" name="token" value="<?php echo htmlspecialchars($token); ?>">
                                
                                <div class="mb-3">
                                    <label for="password_nueva" class="form-label">
                                        <i class="fas fa-key me-2"></i>Nueva Contraseña
                                    </label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" id="password_nueva" name="password_nueva" 
                                               placeholder="Ingresa tu nueva contraseña" required>
                                        <button class="btn btn-outline-secondary" type="button" id="togglePassword1">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                    <div class="password-requirements mt-2">
                                        <small>La contraseña debe contener:</small>
                                        <ul>
                                            <li>Al menos 8 caracteres</li>
                                            <li>Una letra mayúscula</li>
                                            <li>Una letra minúscula</li>
                                            <li>Un número</li>
                                        </ul>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="password_confirmar" class="form-label">
                                        <i class="fas fa-key me-2"></i>Confirmar Contraseña
                                    </label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" id="password_confirmar" name="password_confirmar" 
                                               placeholder="Confirma tu nueva contraseña" required>
                                        <button class="btn btn-outline-secondary" type="button" id="togglePassword2">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                </div>
                                
                                <div class="d-grid gap-2">
                                    <button type="submit" name="restablecer_password" class="btn btn-primary btn-lg">
                                        <i class="fas fa-save me-2"></i>Restablecer Contraseña
                                    </button>
                                </div>
                            </form>
                        <?php endif; ?>
                        
                        <div class="mt-4 text-center">
                            <p><a href="login.php">Volver al Login</a></p>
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
                    <img src="../../public/assets/img/Logos/VIDAUG.png" alt="Ecosistema VIDA UG" 
                         style="max-width: 320px; width: 100%; height: auto; margin-bottom: 10px; display: block; margin-left: auto; margin-right: auto;">
                </div>
            </div>
        </div>
    </footer>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Toggle password visibility - solo si los elementos existen
        const togglePassword1 = document.getElementById('togglePassword1');
        const togglePassword2 = document.getElementById('togglePassword2');
        
        if (togglePassword1) {
            togglePassword1.addEventListener('click', function() {
                const passwordInput = document.getElementById('password_nueva');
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
        }
        
        if (togglePassword2) {
            togglePassword2.addEventListener('click', function() {
                const passwordInput = document.getElementById('password_confirmar');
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
        }
    </script>
</body>
</html>