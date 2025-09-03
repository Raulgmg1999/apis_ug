<?php
// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../../config/session_config.php';
session_start();
require_once '../../config/database.php';
require_once '../../functions/validation.php';
require_once '../../functions/email.php';

$tipo_usuario = isset($_GET['tipo']) ? $_GET['tipo'] : 'institucional';
$titulo_form = ($tipo_usuario == 'institucional') ? 'Usuario Institucional' : 'Usuario Externo';

$errores = [];
$mensaje = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nombre = isset($_POST['nombre']) ? htmlspecialchars(trim($_POST['nombre']), ENT_QUOTES, 'UTF-8') : '';
    $apellidos = isset($_POST['apellidos']) ? htmlspecialchars(trim($_POST['apellidos']), ENT_QUOTES, 'UTF-8') : '';
    $email = filter_input(INPUT_POST, 'email', FILTER_SANITIZE_EMAIL);
    $password = isset($_POST['password']) ? $_POST['password'] : '';
    $confirm_password = isset($_POST['confirm_password']) ? $_POST['confirm_password'] : '';
    $tipo = isset($_POST['tipo']) ? htmlspecialchars(trim($_POST['tipo']), ENT_QUOTES, 'UTF-8') : '';
    $nua = isset($_POST['nua']) ? htmlspecialchars(trim($_POST['nua']), ENT_QUOTES, 'UTF-8') : '';
    $rol = isset($_POST['rol']) ? htmlspecialchars(trim($_POST['rol']), ENT_QUOTES, 'UTF-8') : '';
    $campus = isset($_POST['campus']) ? htmlspecialchars(trim($_POST['campus']), ENT_QUOTES, 'UTF-8') : '';
    $division = isset($_POST['division']) ? htmlspecialchars(trim($_POST['division']), ENT_QUOTES, 'UTF-8') : '';
    $curp = isset($_POST['curp']) ? htmlspecialchars(trim($_POST['curp']), ENT_QUOTES, 'UTF-8') : '';
    $correo_personal = isset($_POST['correo_personal']) ? filter_var($_POST['correo_personal'], FILTER_SANITIZE_EMAIL) : '';
    $domicilio = isset($_POST['domicilio']) ? htmlspecialchars(trim($_POST['domicilio']), ENT_QUOTES, 'UTF-8') : '';
    $telefono = isset($_POST['telefono']) ? htmlspecialchars(trim($_POST['telefono']), ENT_QUOTES, 'UTF-8') : '';
    $secretaria_area_rectoria_general = isset($_POST['rectoria_general_opcion']) ? htmlspecialchars(trim($_POST['rectoria_general_opcion']), ENT_QUOTES, 'UTF-8') : '';
    $secretaria_area_secretaria_general = isset($_POST['secretaria_general_opcion']) ? htmlspecialchars(trim($_POST['secretaria_general_opcion']), ENT_QUOTES, 'UTF-8') : '';
    $secretaria_area_secretaria_academica = isset($_POST['secretaria_academica_opcion']) ? htmlspecialchars(trim($_POST['secretaria_academica_opcion']), ENT_QUOTES, 'UTF-8') : '';
    $secretaria_area_secretaria_gestion = isset($_POST['secretaria_gestion_opcion']) ? htmlspecialchars(trim($_POST['secretaria_gestion_opcion']), ENT_QUOTES, 'UTF-8') : '';
    if (empty($nombre)) {
        $errores[] = "El nombre es obligatorio";
    }
    
    if (empty($apellidos)) {
        $errores[] = "Los apellidos son obligatorios";
    }
    
    if (empty($email)) {
        $errores[] = "El correo electrónico es obligatorio";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errores[] = "El formato del correo electrónico no es válido";
    }
    
    if ($tipo == 'institucional') {
        if (!preg_match('/^[\w.%+-]+@ugto\.mx$/i', $email)) {
            $errores[] = "Para registro institucional, debe usar un correo con dominio @ugto.mx";
        }
        if (empty($correo_personal)) {
            $errores[] = "El correo personal es obligatorio para usuarios institucionales";
        } elseif (!filter_var($correo_personal, FILTER_VALIDATE_EMAIL)) {
            $errores[] = "El formato del correo personal no es válido";
        }
        if (empty($nua)) {
            $errores[] = "El NUA es obligatorio para usuarios institucionales";
        }
        if (empty($rol)) {
            $errores[] = "El rol es obligatorio para usuarios institucionales";
        } elseif (!in_array($rol, ['docente', 'estudiante', 'administrativo'])) {
            $errores[] = "El rol seleccionado no es válido";
        }
        if (empty($campus)) {
            $errores[] = "El campus es obligatorio para usuarios institucionales";
        }
        if (empty($division)) {
            $errores[] = "La división es obligatoria para usuarios institucionales";
        }
        if (empty($curp)) {
            $errores[] = "El CURP es obligatorio para usuarios institucionales";
        } elseif (!preg_match('/^[A-Z]{4}[0-9]{6}[HM][A-Z]{5}[0-9A-Z]{2}$/i', $curp)) {
            $errores[] = "El formato del CURP no es válido";
        }
    } else if ($tipo == 'externo') {
        if (empty($domicilio)) {
            $errores[] = "El domicilio es obligatorio para usuarios externos";
        }
        if (empty($telefono)) {
            $errores[] = "El teléfono es obligatorio para usuarios externos";
        }
    }
    
    if (empty($password)) {
        $errores[] = "La contraseña es obligatoria";
    } elseif (strlen($password) < 8) {
        $errores[] = "La contraseña debe tener al menos 8 caracteres";
    } elseif (!preg_match('/[A-Z]/', $password) || !preg_match('/[a-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $errores[] = "La contraseña debe contener al menos una letra mayúscula, una minúscula y un número";
    }
    
    if ($password !== $confirm_password) {
        $errores[] = "Las contraseñas no coinciden";
    }
    $email_existe = false;
    
    $stmt = $conn->prepare("SELECT id FROM usuarios_internos WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $email_existe = true;
    }
    if (!$email_existe) {
        $stmt = $conn->prepare("SELECT id FROM usuarios_externos WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $email_existe = true;
        }
    }
    // Verificación de email completada con las tablas existentes
    
    if ($email_existe) {
        $errores[] = "Este correo electrónico ya está registrado. Si ya tienes una cuenta, puedes <a href='login.php'>iniciar sesión aquí</a>.";
    }
    if (empty($errores)) {
        $password_hash = password_hash($password, PASSWORD_DEFAULT);
        
        $token = bin2hex(random_bytes(32));
        $estado = 'pendiente_verificacion';
        
        // Asegurar que siempre haya un rol válido para usuarios institucionales
        if ($tipo == 'institucional' && (empty($rol) || !in_array($rol, ['docente', 'estudiante', 'administrativo']))) {
            $rol = 'estudiante'; // Rol por defecto
        }
        
        if ($tipo == 'institucional') {
            // Para usuarios administrativos: estado pendiente_aprobacion, sin verificación de email
            if ($rol == 'administrativo') {
                $estado = 'pendiente_aprobacion';
            }
            $stmt = $conn->prepare("INSERT INTO usuarios_internos (nombre, apellidos, email, password, rol, estado, nua, campus, division, curp, correo_personal, fecha_registro) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())");
            $stmt->bind_param("sssssssssss", $nombre, $apellidos, $email, $password_hash, $rol, $estado, $nua, $campus, $division, $curp, $correo_personal);
        } else if ($tipo == 'externo') {
            $stmt = $conn->prepare("INSERT INTO usuarios_externos (nombre, apellidos, email, password, estado, domicilio, telefono, fecha_registro) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
            $stmt->bind_param("sssssss", $nombre, $apellidos, $email, $password_hash, $estado, $domicilio, $telefono);
        }
        
        try {
            if ($stmt->execute()) {
                $user_id = $conn->insert_id;
                
                // Solo crear token y enviar correo si NO es usuario administrativo
                if ($tipo == 'institucional' && $rol == 'administrativo') {
                    // Para administradores: notificar al superadministrador
                    enviarNotificacionSuperAdmin($nombre, $apellidos, $email, $rol);
                    $_SESSION['mensaje'] = "¡Registro exitoso! Tu solicitud de cuenta administrativa ha sido enviada al superadministrador para su aprobación. Recibirás un correo de confirmación una vez que tu cuenta sea activada por raul.munoz@ugto.mx.";
                } else {
                    // Para usuarios no administrativos: proceso normal de verificación
                    $expires_at = date('Y-m-d H:i:s', strtotime('+24 hours'));
                    if ($tipo == 'institucional') {
                        $stmt2 = $conn->prepare("INSERT INTO email_verifications (user_interno_id, token, expires_at) VALUES (?, ?, ?)");
                        $stmt2->bind_param("iss", $user_id, $token, $expires_at);
                    } else {
                        $stmt2 = $conn->prepare("INSERT INTO email_verifications (user_externo_id, token, expires_at) VALUES (?, ?, ?)");
                        $stmt2->bind_param("iss", $user_id, $token, $expires_at);
                    }
                    $stmt2->execute();
                    
                    if ($tipo == 'institucional') {
                        $correo_enviado = enviarCorreoVerificacion($nombre, $email, $token, $tipo);
                        if (!empty($correo_personal) && filter_var($correo_personal, FILTER_VALIDATE_EMAIL)) {
                            enviarCorreoVerificacion($nombre, $correo_personal, $token, $tipo);
                        }
                    } else {
                        $correo_enviado = enviarCorreoVerificacion($nombre, $email, $token, $tipo);
                    }
                    
                    if ($correo_enviado) {
                        if ($tipo == 'institucional') {
                            $_SESSION['mensaje'] = "¡Registro exitoso! Hemos enviado un correo de verificación a tu dirección de email. Por favor revisa tu bandeja de entrada y haz clic en el enlace de verificación para activar tu cuenta. Una vez verificada, podrás acceder inmediatamente al sistema.";
                        } else {
                            $_SESSION['mensaje'] = "¡Registro exitoso! Hemos enviado un correo de verificación a tu dirección de email. Por favor revisa tu bandeja de entrada y haz clic en el enlace de verificación. Después de verificar tu correo, tu solicitud será revisada por nuestro equipo administrativo.";
                        }
                    } else {
                        enviarCorreoAdmin($nombre, $apellidos, $email);
                        $_SESSION['mensaje'] = "Registro exitoso, pero hubo un problema al enviar el correo de verificación. Por favor contacta al administrador o intenta más tarde.";
                    }
                }
                
                header("Location: tipos-registro.php");
                exit;
            } else {
                // Verificar si es un error de duplicación de email
                if (strpos($stmt->error, 'Duplicate entry') !== false && strpos($stmt->error, 'email') !== false) {
                    $errores[] = "Este correo electrónico ya está registrado. Si ya tienes una cuenta, puedes <a href='login.php'>iniciar sesión aquí</a>.";
                } else {
                    $errores[] = "Error al registrar usuario. Por favor intenta nuevamente o contacta al administrador.";
                }
            }
        } catch (mysqli_sql_exception $e) {
            // Capturar específicamente errores de duplicación
            if ($e->getCode() == 1062) { // Código de error para duplicate entry
                $errores[] = "Este correo electrónico ya está registrado. Si ya tienes una cuenta, puedes <a href='login.php'>iniciar sesión aquí</a>.";
            } else {
                $errores[] = "Error al registrar usuario. Por favor intenta nuevamente o contacta al administrador.";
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
    <title>Registro de <?php echo $titulo_form; ?> - Ecosistema VIDA UG</title>
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome para iconos -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root {
            --ug-blue: #202c53;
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
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.15);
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
        }
        .btn-primary:hover {
            background-color: #002040;
            border-color: #002040;
        }
        .form-label {
            font-weight: 500;
        }
        .form-text {
            font-size: 0.85rem;
        }
        footer {
            background: linear-gradient(rgba(0, 0, 0, 0.5), rgba(0, 0, 0, 0.5)), url('../../public/assets/img/Material  nuevo sistema/Portadas y botones/Pie de página.png');
            background-size: cover;
            background-position: center;
            color: white; /* Texto en color blanco para contraste */
            padding: 20px 0; /* Espaciado vertical */
            margin-top: 50px; /* Margen superior */
            text-shadow: 1px 1px 3px rgba(0, 0, 0, 0.7); /* Sombra para mejorar legibilidad del texto */
            width: 100%; /* Asegurar que ocupe todo el ancho */
            max-width: 100%; /* Evitar que exceda el ancho de la ventana */
            margin-left: 0; /* Eliminar margen izquierdo */
            margin-right: 0; /* Eliminar margen derecho */
            box-sizing: border-box; /* Incluir padding en el ancho total */
            position: relative; /* Asegurar que el footer se posicione correctamente */
        }
        
        footer .container-fluid {
            width: 100%; /* Hacer que el contenedor ocupe todo el ancho disponible */
            max-width: 100%; /* Eliminar el ancho máximo del contenedor */
            padding-left: 15px; /* Añadir padding izquierdo para mejor apariencia */
            padding-right: 15px; /* Añadir padding derecho para mejor apariencia */
        }
        .tipo-badge {
            background-color: var(--ug-gold);
            color: var(--ug-blue);
            font-weight: bold;
            padding: 5px 10px;
            border-radius: 20px;
            margin-left: 10px;
            font-size: 0.8rem;
        }
        .password-strength {
            height: 5px;
            margin-top: 5px;
            border-radius: 5px;
            transition: all 0.3s;
        }
        .password-feedback {
            font-size: 0.8rem;
            margin-top: 5px;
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
                        <a class="nav-link text-white active" href="registro.php">Registro</a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link text-white" href="login.php">Iniciar Sesión</a>
                    </li>
                </ul>
            </nav>
        </div>
    </header>

    <div class="container py-5">
        <div class="row justify-content-center">
            <div class="col-md-8">
                <!-- Mensajes de error -->
                <?php if (!empty($errores)): ?>
                    <?php foreach ($errores as $error): ?>
                        <?php echo mostrarAlerta($error, 'danger'); ?>
                    <?php endforeach; ?>
                <?php endif; ?>

                <?php if (!empty($mensaje)): ?>
                    <?php echo mostrarAlerta($mensaje, 'success'); ?>
                <?php endif; ?>
                
                <!-- Tarjeta de registro -->
                <div class="card">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h4 class="mb-0">Registro de Usuario</h4>
                        <span class="tipo-badge"><?php echo $titulo_form; ?></span>
                    </div>
                    <div class="card-body p-4">
                        <p class="card-text mb-4">
                            <?php if ($tipo_usuario == 'institucional'): ?>
                                Complete el formulario con sus datos institucionales. Se requiere un correo electrónico con dominio @ugto.mx.
                            <?php else: ?>
                                Complete el formulario con sus datos personales. Su solicitud será revisada por un administrador.
                            <?php endif; ?>
                        </p>
                        
                        <form action="registro.php?tipo=<?php echo $tipo_usuario; ?>" method="POST" id="registroForm" novalidate>
                            <input type="hidden" name="tipo" value="<?php echo $tipo_usuario; ?>">
                            
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label for="nombre" class="form-label">Nombre(s) <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="nombre" name="nombre" value="<?php echo isset($nombre) ? htmlspecialchars($nombre) : ''; ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="apellidos" class="form-label">Apellidos <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="apellidos" name="apellidos" value="<?php echo isset($apellidos) ? htmlspecialchars($apellidos) : ''; ?>" required>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label for="email" class="form-label">Correo Electrónico <span class="text-danger">*</span></label>
                                <input type="email" class="form-control" id="email" name="email" value="<?php echo isset($email) ? htmlspecialchars($email) : ''; ?>" required>
                                <?php if ($tipo_usuario == 'institucional'): ?>
                                <div class="form-text">Debe ser un correo institucional con dominio @ugto.mx</div>
                                <?php endif; ?>
                            </div>
                            
                            <?php if ($tipo_usuario == 'institucional'): ?>
                            <div class="mb-3">
                                <label for="correo_personal" class="form-label">Correo Personal <span class="text-danger">*</span></label>
                                <input type="email" class="form-control" id="correo_personal" name="correo_personal" value="<?php echo isset($correo_personal) ? htmlspecialchars($correo_personal) : ''; ?>" required>
                                <div class="form-text">Ingrese un correo personal (no institucional).</div>
                            </div>
                            <!-- Campos específicos para usuarios institucionales -->
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label for="nua" class="form-label" id="nuaLabel">NUA <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="nua" name="nua" value="<?php echo isset($nua) ? htmlspecialchars($nua) : ''; ?>" required placeholder="Número Único de Alumno">
                                    <div class="form-text" id="nuaHelp">Número Único de Alumno</div>
                                </div>
                                <div class="col-md-6">
                                    <label for="rol" class="form-label">Rol <span class="text-danger">*</span></label>
                                    <select class="form-select" id="rol" name="rol" required>
                                        <option value="" selected disabled>Seleccione su rol</option>
                                        <option value="docente" <?php echo (isset($rol) && $rol == 'docente') ? 'selected' : ''; ?>>Docente</option>
                                        <option value="estudiante" <?php echo (isset($rol) && $rol == 'estudiante') ? 'selected' : ''; ?>>Estudiante</option>
                                        <option value="administrativo" <?php echo (isset($rol) && $rol == 'administrativo') ? 'selected' : ''; ?>>Administrativo</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label for="curp" class="form-label">CURP <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="curp" name="curp" value="<?php echo isset($curp) ? htmlspecialchars($curp) : ''; ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="campus" class="form-label">Campus <span class="text-danger">*</span></label>
                                    <select class="form-select" id="campus" name="campus" required>
                                        <option value="" selected disabled>Seleccione un campus</option>
                                        <option value="Campus Guanajuato">Campus Guanajuato</option>
                                        <option value="Campus León">Campus León</option>
                                        <option value="Campus Irapuato-Salamanca">Campus Irapuato-Salamanca</option>
                                        <option value="Campus Celaya - Salvatierra">Campus Celaya - Salvatierra</option>
                                        <option value="Colegio de Nivel Medio Superior">Colegio de Nivel Medio Superior</option>
                                    </select>
                                </div>
                            </div>
                            
                            <div class="row mb-3">
                                <div class="col-md-12">
                                    <label for="division" class="form-label">División <span class="text-danger">*</span></label>
                                    <select class="form-select" id="division" name="division" required>
                                        <option value="" selected disabled>Seleccione una división</option>
                                    </select>
                                </div>
                            </div>
                            <div class="col-md-6" id="rectoriaGeneralContainer" style="display:none;">
                                <label for="rectoria_general_opcion" class="form-label">Área de Rectoría General <span class="text-danger">*</span></label>
                                <select class="form-select" id="rectoria_general_opcion" name="rectoria_general_opcion" required>
                                    <option value="" selected disabled>Seleccione un área</option>
                                    <option value="Rectoría General">Rectoría General</option>
                                    <option value="Oficina de la Abogacía General">Oficina de la Abogacía General</option>
                                    <option value="Ecosistema de Vinculación, Innovación, Desarrollo y Aplicación del Conocimiento">Ecosistema de Vinculación, Innovación, Desarrollo y Aplicación del Conocimiento</option>
                                    <option value="Ecosistema para la Cultura de Paz, Igualdad de Género y Derechos Humanos">Ecosistema para la Cultura de Paz, Igualdad de Género y Derechos Humanos</option>
                                    <option value="Dirección de Desarrollo Estudiantil">Dirección de Desarrollo Estudiantil</option>
                                    <option value="Unidad de Transparencia">Unidad de Transparencia</option>
                                    <option value="Dirección de Comunicación y Enlace">Dirección de Comunicación y Enlace</option>
                                </select>
                            </div>
                            <div class="col-md-6" id="secretariaGeneralContainer" style="display:none;">
                                <label for="secretaria_general_opcion" class="form-label">Área de Secretaría General <span class="text-danger">*</span></label>
                                <select class="form-select" id="secretaria_general_opcion" name="secretaria_general_opcion" required>
                                    <option value="" selected disabled>Seleccione un área</option>
                                    <option value="Secretaría General">Secretaría General</option>
                                    <option value="Secretaría Técnica de Órganos Colegiados">Secretaría Técnica de Órganos Colegiados</option>
                                    <option value="Unidad de Prevención y Seguridad Universitaria">Unidad de Prevención y Seguridad Universitaria</option>
                                </select>
                            </div>
                            <div class="col-md-6" id="secretariaAcademicaContainer" style="display:none;">
                                <label for="secretaria_academica_opcion" class="form-label">Área de Secretaría Académica <span class="text-danger">*</span></label>
                                <select class="form-select" id="secretaria_academica_opcion" name="secretaria_academica_opcion" required>
                                    <option value="" selected disabled>Seleccione un área</option>
                                    <option value="Secretaría Académica">Secretaría Académica</option>
                                    <option value="Dirección de Administración Escolar">Dirección de Administración Escolar</option>
                                    <option value="Dirección de Extensión Cultural">Dirección de Extensión Cultural</option>
                                    <option value="Dirección de Apoyo a la Investigación y al Posgrado">Dirección de Apoyo a la Investigación y al Posgrado</option>
                                    <option value="Dirección de Internacionalización">Dirección de Internacionalización</option>
                                    <option value="Unidad de Apoyo al Desarrollo Educativo">Unidad de Apoyo al Desarrollo Educativo</option>
                                    <option value="Sistema de Educación Digital">Sistema de Educación Digital</option>
                                    <option value="Programa Editorial Universitario">Programa Editorial Universitario</option>
                                    <option value="Sistema Bibliotecario">Sistema Bibliotecario</option>
                                </select>
                            </div>
                            <div class="col-md-6" id="secretariaGestionContainer" style="display:none;">
                                <label for="secretaria_gestion_opcion" class="form-label">Área de Secretaría de Gestión y Desarrollo <span class="text-danger">*</span></label>
                                <select class="form-select" id="secretaria_gestion_opcion" name="secretaria_gestion_opcion" required>
                                    <option value="" selected disabled>Seleccione un área</option>
                                    <option value="Secretaría de Gestión y Desarrollo">Secretaría de Gestión y Desarrollo</option>
                                    <option value="Dirección de Recursos Humanos">Dirección de Recursos Humanos</option>
                                    <option value="Dirección de Recursos Financieros">Dirección de Recursos Financieros</option>
                                    <option value="Red Médica Universitaria">Red Médica Universitaria</option>
                                    <option value="Dirección de Infraestructura y Sustentabilidad Universitaria">Dirección de Infraestructura y Sustentabilidad Universitaria</option>
                                    <option value="Dirección de Servicios Tecnologías de la Información de">Dirección de Servicios Tecnologías de la Información de</option>
                                    <option value="Dirección de Planeación">Dirección de Planeación</option>
                                </select>
                            </div>
                            <?php endif; ?>
                            
                            <?php if ($tipo_usuario == 'externo'): ?>
                            <!-- Campos específicos para usuarios externos -->
                            <div class="mb-3">
                                <label for="domicilio" class="form-label">Domicilio <span class="text-danger">*</span></label>
                                <textarea class="form-control" id="domicilio" name="domicilio" rows="2" required><?php echo isset($domicilio) ? htmlspecialchars($domicilio) : ''; ?></textarea>
                            </div>
                            <div class="mb-3">
                                <label for="telefono" class="form-label">Teléfono <span class="text-danger">*</span></label>
                                <input type="tel" class="form-control" id="telefono" name="telefono" value="<?php echo isset($telefono) ? htmlspecialchars($telefono) : ''; ?>" required>
                            </div>
                            <?php endif; ?>
                            
                            <div class="mb-3">
                                <label for="password" class="form-label">Contraseña <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" class="form-control" id="password" name="password" required>
                                    <button class="btn btn-outline-secondary" type="button" id="togglePassword">
                                        <i class="fas fa-eye"></i>
                                    </button>
                                </div>
                                <div class="password-strength" id="passwordStrength"></div>
                                <div class="password-feedback" id="passwordFeedback"></div>
                                <div class="form-text">La contraseña debe tener al menos 8 caracteres, incluir mayúsculas, minúsculas y números.</div>
                            </div>
                            
                            <div class="mb-4">
                                <label for="confirm_password" class="form-label">Confirmar Contraseña <span class="text-danger">*</span></label>
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                            </div>
                            
                            <?php if ($tipo_usuario == 'externo'): ?>
                            <!-- El campo de Motivo de Registro ha sido eliminado -->
                            <?php endif; ?>
                            
                            <div class="mb-3 form-check">
                                <input type="checkbox" class="form-check-input" id="terminos" name="terminos" required>
                                <label class="form-check-label" for="terminos">Acepto los <a href="#" data-bs-toggle="modal" data-bs-target="#terminosModal">términos y condiciones</a> y la <a href="#" data-bs-toggle="modal" data-bs-target="#privacidadModal">política de privacidad</a></label>
                            </div>
                            
                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-primary btn-lg">Registrarse</button>
                                <a href="../../index.php" class="btn btn-outline-secondary">Cancelar</a>
                            </div>
                        </form>
                        
                        <div class="mt-4 text-center">
                            <p>¿Ya tienes una cuenta? <a href="login.php">Inicia sesión aquí</a></p>
                            <p class="mb-0">
                                <?php if ($tipo_usuario == 'institucional'): ?>
                                    ¿No eres miembro de la UG? <a href="registro.php?tipo=externo">Regístrate como usuario externo</a>
                                <?php else: ?>
                                    ¿Eres miembro de la UG? <a href="registro.php?tipo=institucional">Regístrate con tu correo institucional</a>
                                <?php endif; ?>
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Términos y Condiciones -->
    <div class="modal fade" id="terminosModal" tabindex="-1" aria-labelledby="terminosModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="terminosModalLabel">Términos y Condiciones</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <h6>1. Aceptación de los Términos</h6>
                    <p>Al registrarse en el Ecosistema VIDA UG, usted acepta cumplir con estos términos y condiciones. Si no está de acuerdo con alguno de estos términos, no debe utilizar este servicio.</p>
                    
                    <h6>2. Descripción del Servicio</h6>
                    <p>El Ecosistema VIDA UG proporciona una plataforma para la gestión de usuarios relacionados con la Universidad de Guanajuato, facilitando el acceso a diversos recursos y servicios.</p>
                    
                    <h6>3. Registro de Cuenta</h6>
                    <p>Al registrarse, usted acepta proporcionar información precisa y completa. Es responsable de mantener la confidencialidad de su contraseña y cuenta.</p>
                    
                    <h6>4. Uso Aceptable</h6>
                    <p>Usted acepta no utilizar el servicio para fines ilegales o prohibidos por estos términos. No debe intentar obtener acceso no autorizado a sistemas o redes conectadas al servicio.</p>
                    
                    <h6>5. Modificaciones al Servicio</h6>
                    <p>La Universidad de Guanajuato se reserva el derecho de modificar o descontinuar el servicio en cualquier momento sin previo aviso.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal Política de Privacidad -->
    <div class="modal fade" id="privacidadModal" tabindex="-1" aria-labelledby="privacidadModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="privacidadModalLabel">Política de Privacidad</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <h6>1. Información que Recopilamos</h6>
                    <p>Recopilamos información personal como nombre, apellidos y correo electrónico para proporcionar y mejorar nuestros servicios.</p>
                    
                    <h6>2. Uso de la Información</h6>
                    <p>Utilizamos la información recopilada para administrar su cuenta, proporcionar los servicios solicitados, y comunicarnos con usted.</p>
                    
                    <h6>3. Protección de Datos</h6>
                    <p>Implementamos medidas de seguridad para proteger su información personal contra acceso no autorizado o alteración.</p>
                    
                    <h6>4. Compartir Información</h6>
                    <p>No compartimos su información personal con terceros sin su consentimiento, excepto cuando sea requerido por ley.</p>
                    
                    <h6>5. Sus Derechos</h6>
                    <p>Tiene derecho a acceder, corregir o eliminar su información personal. Para ejercer estos derechos, contáctenos a través de los canales oficiales.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Pie de página -->
    <footer class="text-center">
        <div class="container-fluid">
            <div class="row">
                <div class="col-12">
                    <img src="../../public/assets/img/Logos/VIDAUG.png" alt="Ecosistema VIDA UG" style="max-width: 320px; width: 100%; height: auto; margin-bottom: 10px; display: block; margin-left: auto; margin-right: auto;">
                </div>
            </div>
        </div>
    </footer>

    <!-- Bootstrap JS -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" defer></script>
    
    <script>
        // Mostrar/ocultar contraseña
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
        
        // Validación de contraseña en tiempo real
        document.getElementById('password').addEventListener('input', function() {
            const password = this.value;
            const strength = document.getElementById('passwordStrength');
            const feedback = document.getElementById('passwordFeedback');
            
            // Criterios de validación
            const hasUpperCase = /[A-Z]/.test(password);
            const hasLowerCase = /[a-z]/.test(password);
            const hasNumbers = /[0-9]/.test(password);
            const hasMinLength = password.length >= 8;
            
            // Calcular fortaleza
            let strengthValue = 0;
            if (hasUpperCase) strengthValue += 25;
            if (hasLowerCase) strengthValue += 25;
            if (hasNumbers) strengthValue += 25;
            if (hasMinLength) strengthValue += 25;
            
            // Actualizar barra de progreso
            strength.style.width = strengthValue + '%';
            
            // Establecer color según fortaleza
            if (strengthValue <= 25) {
                strength.style.backgroundColor = '#dc3545'; // Rojo
                feedback.innerHTML = 'Contraseña muy débil';
                feedback.style.color = '#dc3545';
            } else if (strengthValue <= 50) {
                strength.style.backgroundColor = '#ffc107'; // Amarillo
                feedback.innerHTML = 'Contraseña débil';
                feedback.style.color = '#ffc107';
            } else if (strengthValue <= 75) {
                strength.style.backgroundColor = '#0dcaf0'; // Azul claro
                feedback.innerHTML = 'Contraseña moderada';
                feedback.style.color = '#0dcaf0';
            } else {
                strength.style.backgroundColor = '#198754'; // Verde
                feedback.innerHTML = 'Contraseña fuerte';
                feedback.style.color = '#198754';
            }
        });
        
        // Validación de coincidencia de contraseñas
        document.getElementById('confirm_password').addEventListener('input', function() {
            const password = document.getElementById('password').value;
            const confirmPassword = this.value;
            
            if (password !== confirmPassword) {
                this.setCustomValidity('Las contraseñas no coinciden');
            } else {
                this.setCustomValidity('');
            }
        });
        
        // Validación de correo institucional
        document.getElementById('email').addEventListener('input', function() {
            const email = this.value;
            const tipoUsuario = '<?php echo $tipo_usuario; ?>';
            
            if (tipoUsuario === 'institucional' && email.trim() !== '' && !email.endsWith('@ugto.mx')) {
                this.setCustomValidity('Debe usar un correo con dominio @ugto.mx');
            } else {
                this.setCustomValidity('');
            }
        });
        
        // Validación de CURP (para usuarios institucionales)
        const curpInput = document.getElementById('curp');
        if (curpInput) {
            curpInput.addEventListener('input', function() {
                const curp = this.value.toUpperCase();
                this.value = curp; // Convertir a mayúsculas automáticamente
                
                // Validar formato de CURP
                const curpRegex = /^[A-Z]{4}[0-9]{6}[HM][A-Z]{5}[0-9A-Z]{2}$/;
                if (curp.trim() !== '' && !curpRegex.test(curp)) {
                    this.setCustomValidity('El formato del CURP no es válido');
                } else {
                    this.setCustomValidity('');
                }
            });
        }
        
        // Cambiar dinámicamente NUA/NUE según el rol seleccionado
        function actualizarCampoNUA() {
            const rolElement = document.getElementById('rol');
            if (!rolElement) return;
            
            const rol = rolElement.value;
            const nuaLabel = document.getElementById('nuaLabel');
            const nuaInput = document.getElementById('nua');
            const nuaHelp = document.getElementById('nuaHelp');
            
            if (!nuaLabel || !nuaInput || !nuaHelp) return;
            
            // Preservar el valor actual del campo
            const valorActual = nuaInput.value;
            
            if (rol === 'estudiante') {
                nuaLabel.innerHTML = 'NUA <span class="text-danger">*</span>';
                nuaInput.placeholder = 'Número Único de Alumno';
                nuaHelp.textContent = 'Número Único de Alumno';
                // No borrar el valor, solo cambiar el contexto
            } else if (rol === 'docente' || rol === 'administrativo') {
                nuaLabel.innerHTML = 'NUE <span class="text-danger">*</span>';
                nuaInput.placeholder = 'Número Único de Empleado';
                nuaHelp.textContent = 'Número Único de Empleado';
                // No borrar el valor, solo cambiar el contexto
            } else {
                nuaLabel.innerHTML = 'NUA/NUE <span class="text-danger">*</span>';
                nuaInput.placeholder = 'Ingrese su NUA o NUE según corresponda';
                nuaHelp.textContent = 'NUA para estudiantes, NUE para docentes y administrativos';
                // No borrar el valor cuando no hay rol seleccionado
            }
        }
        const rolSelectElement = document.getElementById('rol');
        if (rolSelectElement) {
            rolSelectElement.addEventListener('change', actualizarCampoNUA);
        }
        // Ejecutar al cargar por si hay valor preseleccionado
        actualizarCampoNUA();
        
        // Validación de NUA/NUE (para usuarios institucionales)
        const nuaInput = document.getElementById('nua');
        if (nuaInput) {
            nuaInput.addEventListener('input', function() {
                const nua = this.value;
                // Permitir solo números en el NUA/NUE
                if (nua.trim() !== '' && !/^\d+$/.test(nua)) {
                    this.setCustomValidity('El NUA/NUE debe contener solo números');
                } else {
                    this.setCustomValidity('');
                }
            });
        }
        
        // Validación de teléfono (para usuarios externos)
        const telefonoInput = document.getElementById('telefono');
        if (telefonoInput) {
            telefonoInput.addEventListener('input', function() {
                const telefono = this.value;
                // Permitir solo números y algunos caracteres especiales en el teléfono
                if (telefono.trim() !== '' && !/^[\d\s\(\)\-\+]+$/.test(telefono)) {
                    this.setCustomValidity('El teléfono debe contener solo números y caracteres como +, -, (, )');
                } else {
                    this.setCustomValidity('');
                }
            });
        }
        
        // Asegurar que el formulario valide los términos y condiciones
        document.getElementById('registroForm').addEventListener('submit', function(event) {
            const terminosCheck = document.getElementById('terminos');
            if (!terminosCheck.checked) {
                event.preventDefault();
                alert('Debe aceptar los términos y condiciones para continuar');
                return false;
            }
            
            // Validaciones adicionales según el tipo de usuario
            const tipoUsuario = '<?php echo $tipo_usuario; ?>';
            
            if (tipoUsuario === 'institucional') {
                // Validar campos de usuario institucional
                const nua = document.getElementById('nua').value;
                const rol = document.getElementById('rol').value;
                const campus = document.getElementById('campus').value;
                const division = document.getElementById('division').value;
                const curp = document.getElementById('curp').value;
                
                if (!nua || !rol || !campus || !division || !curp) {
                    event.preventDefault();
                    alert('Todos los campos marcados con * son obligatorios');
                    return false;
                }
            } else if (tipoUsuario === 'externo') {
                // Validar campos de usuario externo
                const domicilio = document.getElementById('domicilio').value;
                const telefono = document.getElementById('telefono').value;
                
                if (!domicilio || !telefono) {
                    event.preventDefault();
                    alert('Todos los campos marcados con * son obligatorios');
                    return false;
                }
            }
        });
        
        // Opciones de divisiones por campus
        const divisionesPorCampus = {
            "Campus Guanajuato": [
                "División de Arquitectura, Arte y Diseño (DAAD)",
                "División de Ciencias Económico Administrativas (DCEA)",
                "División de Ciencias Naturales y Exactas (DCNE)",
                "División de Ciencias Sociales y Humanidades (DCSH)- Guanajuato",
                "División de Derecho, Política y Gobierno (DDPG)",
                "División de Ingenierías (DI)-Guanajuato"
            ],
            "Campus León": [
                "División de Ciencias Sociales y Humanidades (DCSH)- León",
                "División de Ciencias e Ingenierías (DCI)",
                "División de Ciencias de la Salud (DCS)"
            ],
            "Campus Irapuato-Salamanca": [
                "División de Ingenierías (DI)-C.Irapuato-Salamanca",
                "División de Ciencias de la Vida (DCV)"
            ],
            "Campus Celaya - Salvatierra": [
                "División de Ciencias de la Salud e Ingenierías (DCSI)",
                "División de Ciencias Sociales y Administrativas (DCSA)"
            ],
            "Colegio de Nivel Medio Superior": [
                "Escuela de Nivel Medio Superior De Moroleón",
                "Escuela de Nivel Medio Superior De Silao",
                "Escuela de Nivel Medio Superior De San Luis De La Paz",
                "Escuela de Nivel Medio Superior De Salvatierra",
                "Escuela de Nivel Medio Superior De Salamanca",
                "Escuela de Nivel Medio Superior De Pénjamo",
                "Escuela de Nivel Medio Superior Centro Historico León",
                "Escuela de Nivel Medio Superior De León",
                "Escuela de Nivel Medio Superior De Irapuato",
                "Escuela de Nivel Medio Superior De Guanajuato",
                "Escuela de Nivel Medio Superior De Celaya"
            ]
        };

        // Función para actualizar opciones de campus basado en el rol
        function actualizarCampus() {
            const rolElement = document.getElementById('rol');
            if (!rolElement) return;
            
            const rol = rolElement.value;
            const campusSelect = document.getElementById('campus');
            
            if (!campusSelect) return;
            
            // Guardar el valor actual del campus
            const campusActual = campusSelect.value;
            
            // Limpiar opciones actuales
            campusSelect.innerHTML = '<option value="" selected disabled>Seleccione un campus</option>';
            
            // Opciones base de campus
            const opcionesBaseCampus = [
                "Campus Guanajuato",
                "Campus León",
                "Campus Irapuato-Salamanca",
                "Campus Celaya - Salvatierra",
                "Colegio de Nivel Medio Superior"
            ];
            
            // Añadir opciones base
            opcionesBaseCampus.forEach(function(campus) {
                const option = document.createElement('option');
                option.value = campus;
                option.textContent = campus;
                campusSelect.appendChild(option);
            });
            
            // Si el rol es administrativo, añadir opciones adicionales
            if (rol === 'administrativo') {
                const opcionesAdministrativo = [
                    "Rectoría General",
                    "Secretaría General",
                    "Secretaría Académica"
                ];
                
                opcionesAdministrativo.forEach(function(campus) {
                    const option = document.createElement('option');
                    option.value = campus;
                    option.textContent = campus;
                    campusSelect.appendChild(option);
                });
            }
            
            // Restaurar el valor anterior si aún existe
            if (campusActual && Array.from(campusSelect.options).some(option => option.value === campusActual)) {
                campusSelect.value = campusActual;
            }
            
            // Actualizar divisiones después de cambiar campus
            actualizarDivisiones();
        }

        // Divisiones específicas para rol administrativo
        const divisionesAdministrativo = {
            "Rectoría General": [
                "Rectoría General",
                "Oficina de la Abogacía General",
                "Ecosistema de Vinculación, Innovación, Desarrollo y Aplicación del Conocimiento",
                "Ecosistema para la Cultura de Paz, Igualdad de Género y Derechos Humanos",
                "Dirección de Desarrollo Estudiantil",
                "Unidad de Transparencia",
                "Dirección de Comunicación y Enlace"
            ],
            "Secretaría General": [
                "Secretaría General",
                "Secretaría Técnica de Órganos Colegiados",
                "Unidad de Prevención y Seguridad Universitaria"
            ],
            "Secretaría Académica": [
                "Secretaría Académica",
                "Dirección de Administración Escolar",
                "Dirección de Extensión Cultural",
                "Dirección de Apoyo a la Investigación y al Posgrado",
                "Dirección de Internacionalización",
                "Unidad de Apoyo al Desarrollo Educativo",
                "Sistema de Educación Digital",
                "Programa Editorial Universitario",
                "Sistema Bibliotecario"
            ]
        };

        // Función para actualizar divisiones basado en campus y rol
        function actualizarDivisiones() {
            const campus = document.getElementById('campus').value;
            const rol = document.getElementById('rol').value;
            const divisionSelect = document.getElementById('division');
            
            divisionSelect.innerHTML = '<option value="" selected disabled>Seleccione una división</option>';
            
            // Si es rol administrativo y campus específico, usar divisiones administrativas
            if (rol === 'administrativo' && divisionesAdministrativo[campus]) {
                divisionSelect.required = true;
                divisionesAdministrativo[campus].forEach(function(division) {
                    const option = document.createElement('option');
                    option.value = division;
                    option.textContent = division;
                    divisionSelect.appendChild(option);
                });
            }
            // Para otros campus y roles, usar divisiones normales
            else if (divisionesPorCampus[campus]) {
                divisionSelect.required = true;
                divisionesPorCampus[campus].forEach(function(division) {
                    const option = document.createElement('option');
                    option.value = division;
                    option.textContent = division;
                    divisionSelect.appendChild(option);
                });
            } else {
                divisionSelect.required = false;
            }
        }

        // Asegurar que campusSelect esté definido
        const campusSelect = document.getElementById('campus');
        const divisionSelect = document.getElementById('division');
        const rolSelect = document.getElementById('rol');
        
        if (campusSelect && divisionSelect) {
            campusSelect.addEventListener('change', actualizarDivisiones);
            campusSelect.addEventListener('blur', function() {
                if (!campusSelect.value) {
                    divisionSelect.required = false;
                }
            });
        }
        
        if (rolSelect && divisionSelect && campusSelect) {
            rolSelect.addEventListener('change', function() {
                actualizarCampus();
                actualizarDivisiones();
            });
        }
    </script>
</body>
</html>