<?php
// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../../config/session_config.php';
session_start();
require_once '../../config/database.php';
require_once '../../functions/validation.php';
require_once '../../functions/email.php';

// Variables para mensajes
$mensaje = '';
$tipo_mensaje = '';
$errores = [];

// Procesar formulario de recuperación
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['recuperar_password'])) {
    $email = trim($_POST['email']);
    
    // Validar email
    if (empty($email)) {
        $errores[] = "El email es obligatorio";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errores[] = "El formato del email no es válido";
    }
    
    if (empty($errores)) {
        // Buscar el usuario en ambas tablas
        $usuario_encontrado = false;
        $tabla_usuario = '';
        $usuario_id = 0;
        $usuario_nombre = '';
        
        // Buscar en usuarios_internos
        $stmt = $conn->prepare("SELECT id, nombre, apellidos FROM usuarios_internos WHERE email = ? AND estado = 'activo'");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $resultado = $stmt->get_result();
        
        if ($resultado->num_rows > 0) {
            $usuario = $resultado->fetch_assoc();
            $usuario_encontrado = true;
            $tabla_usuario = 'usuarios_internos';
            $usuario_id = $usuario['id'];
            $usuario_nombre = $usuario['nombre'] . ' ' . $usuario['apellidos'];
        } else {
            // Buscar en usuarios_externos
            $stmt = $conn->prepare("SELECT id, nombre, apellidos FROM usuarios_externos WHERE email = ? AND estado = 'activo'");
            $stmt->bind_param("s", $email);
            $stmt->execute();
            $resultado = $stmt->get_result();
            
            if ($resultado->num_rows > 0) {
                $usuario = $resultado->fetch_assoc();
                $usuario_encontrado = true;
                $tabla_usuario = 'usuarios_externos';
                $usuario_id = $usuario['id'];
                $usuario_nombre = $usuario['nombre'] . ' ' . $usuario['apellidos'];
            }
        }
        
        if ($usuario_encontrado) {
            // Generar token único
            $token = bin2hex(random_bytes(32));
            $expiracion = date('Y-m-d H:i:s', strtotime('+1 hour'));
            
            // Guardar token en la base de datos
            $stmt = $conn->prepare("INSERT INTO password_reset_tokens (user_id, tabla_usuario, email, token, expiracion, creado_en) VALUES (?, ?, ?, ?, ?, NOW()) ON DUPLICATE KEY UPDATE token = VALUES(token), expiracion = VALUES(expiracion), creado_en = NOW()");
            $stmt->bind_param("issss", $usuario_id, $tabla_usuario, $email, $token, $expiracion);
            
            if ($stmt->execute()) {
                // Enviar email de recuperación
                $enlace_recuperacion = "http://" . $_SERVER['HTTP_HOST'] . "/ug/Ecosistema%20VIDA%20UG/app/controllers/restablecer-password.php?token=" . $token;
                
                $asunto = "Recuperación de Contraseña - Ecosistema VIDA UG";
                $mensaje_email = "
                <html>
                <head>
                    <title>Recuperación de Contraseña</title>
                </head>
                <body>
                    <h2>Recuperación de Contraseña</h2>
                    <p>Hola {$usuario_nombre},</p>
                    <p>Has solicitado restablecer tu contraseña en el sistema Ecosistema VIDA UG.</p>
                    <p>Haz clic en el siguiente enlace para restablecer tu contraseña:</p>
                    <p><a href='{$enlace_recuperacion}'>Restablecer Contraseña</a></p>
                    <p>Este enlace expirará en 1 hora.</p>
                    <p>Si no solicitaste este cambio, puedes ignorar este email.</p>
                    <br>
                    <p>Saludos,<br>Equipo Ecosistema VIDA UG</p>
                </body>
                </html>
                ";
                
                if (enviarCorreo($email, $asunto, $mensaje_email)) {
                    $mensaje = "Se ha enviado un enlace de recuperación a tu email. Revisa tu bandeja de entrada.";
                    $tipo_mensaje = "success";
                } else {
                    $errores[] = "Error al enviar el email. Inténtalo de nuevo más tarde.";
                }
            } else {
                $errores[] = "Error interno. Inténtalo de nuevo más tarde.";
            }
        } else {
            // Por seguridad, mostrar el mismo mensaje aunque el usuario no exista
            $mensaje = "Se ha enviado un enlace de recuperación a tu email. Revisa tu bandeja de entrada.";
            $tipo_mensaje = "success";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Recuperar Contraseña - Ecosistema VIDA UG</title>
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
        .form-control {
            border-radius: 10px;
            border: 2px solid #e9ecef;
        }
        .form-control:focus {
            border-color: var(--ug-blue);
            box-shadow: 0 0 0 0.2rem rgba(0, 48, 87, 0.25);
        }
        .form-label {
            font-weight: 500;
        }
        .alert {
            border-radius: 10px;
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
        .login-container {
            margin-top: 50px;
            margin-bottom: 50px;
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
                        <a class="nav-link text-white" href="login.php">Iniciar Sesión</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link text-white" href="../../modules/bolsa_trabajo/vista vacantes.php">Ver Vacantes</a>
                    </li>
                </ul>
            </nav>
        </div>
    </header>

    <div class="container login-container">
        <div class="row justify-content-center">
            <div class="col-md-6">
                <div class="card">
                     <div class="card-header text-center">
                         <h4 class="mb-0"><i class="fas fa-key me-2"></i>Recuperar Contraseña</h4>
                     </div>
                     <div class="card-body">
                         <div class="text-center mb-4">
                             <p class="text-muted">Ingresa tu correo electrónico para recibir un enlace de recuperación</p>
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
                            </div>
                        <?php endif; ?>
                        
                        <form method="POST" action="">
                            <div class="mb-3">
                                <label for="email" class="form-label">
                                    <i class="fas fa-envelope me-2"></i>Email
                                </label>
                                <input type="email" class="form-control" id="email" name="email" 
                                       placeholder="Ingresa tu email" required 
                                       value="<?php echo isset($_POST['email']) ? htmlspecialchars($_POST['email']) : ''; ?>">
                            </div>
                            
                            <div class="d-grid gap-2">
                                <button type="submit" name="recuperar_password" class="btn btn-primary btn-lg">
                                    <i class="fas fa-paper-plane me-2"></i>Enviar Enlace de Recuperación
                                </button>
                            </div>
                        </form>
                        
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
</body>
</html>