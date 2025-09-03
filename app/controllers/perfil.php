<?php
/**
 * Versión corregida de perfil.php
 * Soluciona el problema de redirección al login después de actualizar el perfil
 */

// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../../config/session_config.php';
session_start();

// Configurar manejo de errores
ini_set('display_errors', 1);
ini_set('log_errors', 1);
error_reporting(E_ALL);

// Configurar log específico para perfil
$log_file = __DIR__ . '/logs/perfil.log';
ini_set('error_log', $log_file);

// Función helper para logging
function log_perfil($message) {
    global $log_file;
    $timestamp = date('Y-m-d H:i:s');
    $log_message = "[$timestamp] $message" . PHP_EOL;
    file_put_contents($log_file, $log_message, FILE_APPEND | LOCK_EX);
}

// Incluir configuración de base de datos
require_once '../../config/database.php';

// Verificar sesión - CRÍTICO: Validación mejorada
// Verificación más flexible para evitar pérdidas de sesión innecesarias
if (!isset($_SESSION['usuario_id']) || empty($_SESSION['usuario_id'])) {
    log_perfil("Acceso sin sesión válida - Session ID: " . session_id());
    log_perfil("Variables de sesión disponibles: " . json_encode(array_keys($_SESSION)));
    header("Location: ../controllers/login.php?error=session_expired");
    exit;
}

// Verificar que las variables críticas existan, si no, intentar recuperarlas
if (!isset($_SESSION['usuario_email']) || !isset($_SESSION['usuario_tipo'])) {
    log_perfil("Variables de sesión incompletas, intentando recuperar desde BD");
    
    // Intentar recuperar información del usuario desde la base de datos
    $usuario_id = $_SESSION['usuario_id'];
    
    // Primero intentar en usuarios_internos
    $sql_interno = "SELECT email, 'institucional' as tipo FROM usuarios_internos WHERE id = ? AND estado = 'activo'";
    $stmt = $conn->prepare($sql_interno);
    $stmt->bind_param("i", $usuario_id);
    $stmt->execute();
    $result = $stmt->get_result();
    
    if ($result->num_rows > 0) {
        $user_data = $result->fetch_assoc();
        $_SESSION['usuario_email'] = $user_data['email'];
        $_SESSION['usuario_tipo'] = $user_data['tipo'];
        log_perfil("Sesión recuperada para usuario interno: " . $user_data['email']);
    } else {
        // Intentar en usuarios_externos
        $sql_externo = "SELECT email, 'externo' as tipo FROM usuarios_externos WHERE id = ? AND estado = 'activo'";
        $stmt = $conn->prepare($sql_externo);
        $stmt->bind_param("i", $usuario_id);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result->num_rows > 0) {
            $user_data = $result->fetch_assoc();
            $_SESSION['usuario_email'] = $user_data['email'];
            $_SESSION['usuario_tipo'] = $user_data['tipo'];
            log_perfil("Sesión recuperada para usuario externo: " . $user_data['email']);
        } else {
            log_perfil("No se pudo recuperar información del usuario ID: " . $usuario_id);
            header('Location: login.php?error=session_expired');
            exit();
        }
    }
    $stmt->close();
}

// Log de acceso exitoso
log_perfil("Acceso exitoso para usuario ID: " . $_SESSION['usuario_id']);

// Variables de sesión
$usuario_id = $_SESSION['usuario_id'];
$usuario_nombre = $_SESSION['usuario_nombre'] ?? '';
$usuario_apellidos = $_SESSION['usuario_apellidos'] ?? '';
$usuario_email = $_SESSION['usuario_email'] ?? '';
$usuario_tipo = $_SESSION['usuario_tipo'] ?? '';

// Variables para mensajes
$mensaje = '';
$tipo_mensaje = '';
$actualizado = false;

// Verificar si viene de una actualización exitosa
if (isset($_GET['updated']) && $_GET['updated'] == '1') {
    $mensaje = "Perfil actualizado correctamente";
    $tipo_mensaje = "success";
    $actualizado = true;
    log_perfil("Mostrando mensaje de actualización exitosa para usuario ID: $usuario_id");
}

// PROCESAMIENTO DEL FORMULARIO UNIFICADO DE PERFIL Y CONTRASEÑA
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['actualizar_todo'])) {
    
    // CRÍTICO: Verificar que la sesión sigue válida antes de procesar
    if (!isset($_SESSION['usuario_id']) || empty($_SESSION['usuario_id']) || !isset($_SESSION['usuario_tipo'])) {
        log_perfil("ERROR CRÍTICO: Sesión perdida durante el procesamiento del formulario");
        log_perfil("Session ID: " . session_id());
        log_perfil("Variables de sesión: " . json_encode($_SESSION));
        
        // Redirigir inmediatamente
        header("Location: login.php?error=session_expired");
        exit;
    }
    
    // Log del intento de actualización
    log_perfil("Iniciando actualización para usuario ID: $usuario_id");
    log_perfil("Tipo de usuario: $usuario_tipo");
    log_perfil("Session ID durante actualización: " . session_id());
    
    // Obtener y sanitizar datos
    $nombre = isset($_POST['nombre']) ? htmlspecialchars(trim($_POST['nombre']), ENT_QUOTES, 'UTF-8') : '';
    $apellidos = isset($_POST['apellidos']) ? htmlspecialchars(trim($_POST['apellidos']), ENT_QUOTES, 'UTF-8') : '';
    
    // Obtener datos de cambio de contraseña (opcionales)
    $password_actual = isset($_POST['password_actual']) ? trim($_POST['password_actual']) : '';
    $password_nueva = isset($_POST['password_nueva']) ? trim($_POST['password_nueva']) : '';
    $password_confirmar = isset($_POST['password_confirmar']) ? trim($_POST['password_confirmar']) : '';
    
    // Log de datos recibidos
    log_perfil("Datos recibidos - Nombre: '$nombre', Apellidos: '$apellidos'");
    log_perfil("Cambio de contraseña solicitado: " . (!empty($password_actual) ? 'SÍ' : 'NO'));
    
    // Validar datos básicos
    $errores = [];
    
    if (empty($nombre)) {
        $errores[] = "El nombre es obligatorio";
    }
    
    if (empty($apellidos)) {
        $errores[] = "Los apellidos son obligatorios";
    }
    
    // Variables específicas por tipo de usuario
    $correo_personal = '';
    $telefono = '';
    $domicilio = '';
    
    // Validación específica según tipo de usuario
    if ($usuario_tipo == 'institucional') {
        $correo_personal = isset($_POST['correo_personal']) ? filter_var(trim($_POST['correo_personal']), FILTER_SANITIZE_EMAIL) : '';
        log_perfil("Correo personal recibido: '$correo_personal'");
        
        if (empty($correo_personal)) {
            $errores[] = "El correo personal es obligatorio";
        } elseif (!filter_var($correo_personal, FILTER_VALIDATE_EMAIL)) {
            $errores[] = "El formato del correo personal no es válido";
        }
    } else {
        // Para usuarios externos
        $telefono = isset($_POST['telefono']) ? preg_replace('/[^0-9]/', '', $_POST['telefono']) : '';
        $domicilio = isset($_POST['domicilio']) ? htmlspecialchars(trim($_POST['domicilio']), ENT_QUOTES, 'UTF-8') : '';
        
        log_perfil("Datos externos - Teléfono: '$telefono', Domicilio: '$domicilio'");
        
        if (empty($telefono)) {
            $errores[] = "El teléfono es obligatorio";
        } elseif (strlen($telefono) < 10) {
            $errores[] = "El teléfono debe tener al menos 10 dígitos";
        }
        
        if (empty($domicilio)) {
            $errores[] = "La dirección es obligatoria";
        }
    }
    
    // Validación de cambio de contraseña (opcional)
    $cambiar_password = false;
    if (!empty($password_actual) || !empty($password_nueva) || !empty($password_confirmar)) {
        $cambiar_password = true;
        
        if (empty($password_actual)) {
            $errores[] = "La contraseña actual es obligatoria para cambiar la contraseña";
        }
        
        if (empty($password_nueva)) {
            $errores[] = "La nueva contraseña es obligatoria";
        } elseif (strlen($password_nueva) < 8) {
            $errores[] = "La nueva contraseña debe tener al menos 8 caracteres";
        } elseif (!preg_match('/[A-Z]/', $password_nueva)) {
            $errores[] = "La nueva contraseña debe contener al menos una letra mayúscula";
        } elseif (!preg_match('/[a-z]/', $password_nueva)) {
            $errores[] = "La nueva contraseña debe contener al menos una letra minúscula";
        } elseif (!preg_match('/[0-9]/', $password_nueva)) {
            $errores[] = "La nueva contraseña debe contener al menos un número";
        }
        
        if ($password_nueva !== $password_confirmar) {
            $errores[] = "Las contraseñas no coinciden";
        }
        
        log_perfil("Validación de contraseña - Errores encontrados: " . count($errores));
    }
    
    // Si no hay errores, proceder con la actualización
    if (empty($errores)) {
        
        try {
            // Verificar que el usuario existe antes de actualizar
            if ($usuario_tipo == 'institucional') {
                $check_stmt = $conn->prepare("SELECT id, nombre, apellidos FROM usuarios_internos WHERE id = ?");
                $check_stmt->bind_param("i", $usuario_id);
                $check_stmt->execute();
                $check_result = $check_stmt->get_result();
                
                if ($check_result->num_rows == 0) {
                    throw new Exception("Usuario institucional no encontrado con ID: $usuario_id");
                }
                
                $current_data = $check_result->fetch_assoc();
                log_perfil("Usuario institucional encontrado - Datos actuales: " . json_encode($current_data));
                
            } else {
                $check_stmt = $conn->prepare("SELECT id, nombre, apellidos FROM usuarios_externos WHERE id = ?");
                $check_stmt->bind_param("i", $usuario_id);
                $check_stmt->execute();
                $check_result = $check_stmt->get_result();
                
                if ($check_result->num_rows == 0) {
                    throw new Exception("Usuario externo no encontrado con ID: $usuario_id");
                }
                
                $current_data = $check_result->fetch_assoc();
                log_perfil("Usuario externo encontrado - Datos actuales: " . json_encode($current_data));
            }
            
            // Iniciar transacción
            $conn->begin_transaction();
            log_perfil("Transacción iniciada");
            
            // Preparar consulta según tipo de usuario
            if ($usuario_tipo == 'institucional') {
                $sql = "UPDATE usuarios_internos SET nombre = ?, apellidos = ?, correo_personal = ? WHERE id = ?";
                $stmt = $conn->prepare($sql);
                
                if (!$stmt) {
                    throw new Exception("Error al preparar consulta institucional: " . $conn->error);
                }
                
                $stmt->bind_param("sssi", $nombre, $apellidos, $correo_personal, $usuario_id);
                
                log_perfil("Ejecutando UPDATE institucional - SQL: $sql");
                log_perfil("Parámetros: nombre='$nombre', apellidos='$apellidos', correo_personal='$correo_personal', id=$usuario_id");
                
            } else {
                $sql = "UPDATE usuarios_externos SET nombre = ?, apellidos = ?, telefono = ?, domicilio = ? WHERE id = ?";
                $stmt = $conn->prepare($sql);
                
                if (!$stmt) {
                    throw new Exception("Error al preparar consulta externa: " . $conn->error);
                }
                
                $stmt->bind_param("ssssi", $nombre, $apellidos, $telefono, $domicilio, $usuario_id);
                
                log_perfil("Ejecutando UPDATE externo - SQL: $sql");
                log_perfil("Parámetros: nombre='$nombre', apellidos='$apellidos', telefono='$telefono', domicilio='$domicilio', id=$usuario_id");
            }
            
            // Ejecutar la consulta
            if (!$stmt->execute()) {
                throw new Exception("Error al ejecutar la actualización: " . $stmt->error);
            }
            
            // Log del resultado
            $affected_rows = $stmt->affected_rows;
            log_perfil("UPDATE ejecutado. Filas afectadas: $affected_rows");
            
            if ($affected_rows == 0) {
                log_perfil("ADVERTENCIA - No se afectaron filas. Posible problema con la consulta o datos idénticos.");
            }
            
            // Confirmar transacción
            $conn->commit();
            log_perfil("Transacción confirmada (commit)");
            
            // Verificación final de integridad de sesión - MEJORADA
            if (!isset($_SESSION['usuario_id']) || $_SESSION['usuario_id'] != $usuario_id) {
                log_perfil("ADVERTENCIA: Sesión comprometida después de commit, restaurando...");
                $_SESSION['usuario_id'] = $usuario_id;
                $_SESSION['usuario_email'] = $usuario_email; // Usar el email original
                $_SESSION['usuario_tipo'] = $usuario_tipo;
                $_SESSION['usuario_nombre'] = $nombre;
                $_SESSION['usuario_apellidos'] = $apellidos;
                log_perfil("Sesión restaurada exitosamente");
            }
            
            // Verificación adicional de variables críticas
            if (!isset($_SESSION['usuario_email']) || !isset($_SESSION['usuario_tipo'])) {
                log_perfil("ADVERTENCIA: Variables críticas de sesión perdidas, restaurando...");
                $_SESSION['usuario_email'] = $usuario_email;
                $_SESSION['usuario_tipo'] = $usuario_tipo;
                log_perfil("Variables críticas de sesión restauradas");
            }
            
            // Actualizar variables de sesión inmediatamente
            $_SESSION['usuario_nombre'] = $nombre;
            $_SESSION['usuario_apellidos'] = $apellidos;
            
            // CRÍTICO: NO regenerar session_id después de actualización para evitar pérdida de sesión
            // La regeneración de session_id está causando que se pierda la sesión
            // Comentado para mantener la sesión activa
            /*
            $old_session_id = session_id();
            if (session_regenerate_id(false)) {
                log_perfil("Session ID regenerado exitosamente: " . $old_session_id . " -> " . session_id());
            } else {
                log_perfil("Advertencia: No se pudo regenerar el Session ID");
            }
            */
            
            log_perfil("Variables de sesión actualizadas para usuario ID: $usuario_id");
            log_perfil("Session ID mantenido: " . session_id());
            
            // Verificación crítica: asegurar que la sesión se mantenga válida después de la actualización
            // Comentado temporalmente para evitar pérdida de sesión durante actualizaciones
            /*
            if (!isset($_SESSION['usuario_id']) || $_SESSION['usuario_id'] != $usuario_id) {
                log_perfil("ERROR CRÍTICO: Sesión perdida después de la actualización");
                throw new Exception("Error de sesión durante la actualización");
            }
            */
            
            // Verificar datos actualizados en la base de datos
            if ($usuario_tipo == 'institucional') {
                $verify_stmt = $conn->prepare("SELECT nombre, apellidos, correo_personal FROM usuarios_internos WHERE id = ?");
                $verify_stmt->bind_param("i", $usuario_id);
                
                if (!$verify_stmt->execute()) {
                    log_perfil("Error al verificar datos institucionales: " . $verify_stmt->error);
                } else {
                    $result = $verify_stmt->get_result();
                    
                    if ($row = $result->fetch_assoc()) {
                        $usuario_nombre = $row['nombre'];
                        $usuario_apellidos = $row['apellidos'];
                        $correo_personal = $row['correo_personal'];
                        
                        log_perfil("Datos verificados desde BD institucional - Nombre: '{$row['nombre']}', Apellidos: '{$row['apellidos']}', Correo: '{$row['correo_personal']}'");
                        
                        // Verificar que los datos coinciden con lo enviado
                        if ($row['nombre'] !== $nombre || $row['apellidos'] !== $apellidos) {
                            log_perfil("ADVERTENCIA - Los datos en BD no coinciden con los enviados");
                            log_perfil("Enviado - Nombre: '$nombre', Apellidos: '$apellidos'");
                            log_perfil("En BD - Nombre: '{$row['nombre']}', Apellidos: '{$row['apellidos']}'");
                        }
                    } else {
                        log_perfil("ERROR - No se pudieron recuperar los datos después de la actualización institucional");
                    }
                }
            } else {
                $verify_stmt = $conn->prepare("SELECT nombre, apellidos, telefono, domicilio FROM usuarios_externos WHERE id = ?");
                $verify_stmt->bind_param("i", $usuario_id);
                
                if (!$verify_stmt->execute()) {
                    log_perfil("Error al verificar datos externos: " . $verify_stmt->error);
                } else {
                    $result = $verify_stmt->get_result();
                    
                    if ($row = $result->fetch_assoc()) {
                        $usuario_nombre = $row['nombre'];
                        $usuario_apellidos = $row['apellidos'];
                        $telefono = $row['telefono'];
                        $domicilio = $row['domicilio'];
                        
                        log_perfil("Datos verificados desde BD externo - Nombre: '{$row['nombre']}', Apellidos: '{$row['apellidos']}', Teléfono: '{$row['telefono']}'");
                        
                        // Verificar que los datos coinciden con lo enviado
                        if ($row['nombre'] !== $nombre || $row['apellidos'] !== $apellidos) {
                            log_perfil("ADVERTENCIA - Los datos en BD no coinciden con los enviados");
                            log_perfil("Enviado - Nombre: '$nombre', Apellidos: '$apellidos'");
                            log_perfil("En BD - Nombre: '{$row['nombre']}', Apellidos: '{$row['apellidos']}'");
                        }
                    } else {
                        log_perfil("ERROR - No se pudieron recuperar los datos después de la actualización externa");
                    }
                }
            }
            
            // Procesar cambio de contraseña si se solicitó
            if ($cambiar_password && !empty($password_actual)) {
                log_perfil("Iniciando proceso de cambio de contraseña para usuario ID: $usuario_id");
                
                // Determinar la tabla según el tipo de usuario
                $tabla_password = ($usuario_tipo == 'institucional') ? 'usuarios_internos' : 'usuarios_externos';
                
                // Obtener contraseña actual de la base de datos
                $stmt_password = $conn->prepare("SELECT password FROM $tabla_password WHERE id = ?");
                $stmt_password->bind_param("i", $usuario_id);
                $stmt_password->execute();
                $resultado_password = $stmt_password->get_result();
                
                if ($resultado_password->num_rows > 0) {
                    $usuario_password_data = $resultado_password->fetch_assoc();
                    
                    // Verificar si la contraseña actual es correcta
                    if (password_verify($password_actual, $usuario_password_data['password'])) {
                        // Encriptar nueva contraseña
                        $password_hash = password_hash($password_nueva, PASSWORD_DEFAULT);
                        
                        log_perfil("Contraseña actual verificada correctamente. Actualizando nueva contraseña...");
                        
                        // Actualizar contraseña en la base de datos
                        $stmt_update_password = $conn->prepare("UPDATE $tabla_password SET password = ? WHERE id = ?");
                        $stmt_update_password->bind_param("si", $password_hash, $usuario_id);
                        
                        if ($stmt_update_password->execute()) {
                            log_perfil("Contraseña actualizada exitosamente en la base de datos");
                            $mensaje = "Perfil y contraseña actualizados correctamente";
                        } else {
                            log_perfil("ERROR al actualizar contraseña: " . $stmt_update_password->error);
                            $mensaje = "Perfil actualizado, pero hubo un error al cambiar la contraseña: " . $stmt_update_password->error;
                            $tipo_mensaje = "warning";
                        }
                    } else {
                        log_perfil("ERROR: Contraseña actual incorrecta");
                        $mensaje = "Perfil actualizado, pero la contraseña actual es incorrecta";
                        $tipo_mensaje = "warning";
                    }
                } else {
                    log_perfil("ERROR: No se pudo obtener la contraseña actual del usuario");
                    $mensaje = "Perfil actualizado, pero hubo un error al verificar la contraseña actual";
                    $tipo_mensaje = "warning";
                }
            } else {
                $mensaje = "Perfil actualizado correctamente";
            }
            
            $actualizado = true;
            $tipo_mensaje = $tipo_mensaje ?: "success";
            
            log_perfil("Actualización completada exitosamente para usuario ID: $usuario_id");
            
            // No usar redirección automática, mantener en la misma página
            // El mensaje de éxito se mostrará en la misma página
            
        } catch (Exception $e) {
            $conn->rollback();
            
            log_perfil("ERROR en actualización para usuario ID: $usuario_id - " . $e->getMessage());
            
            $mensaje = "Error al actualizar el perfil: " . $e->getMessage();
            $tipo_mensaje = "danger";
        }
    } else {
        // Mostrar errores de validación
        log_perfil("Errores de validación para usuario ID: $usuario_id - " . implode(", ", $errores));
        
        $mensaje = implode("<br>", $errores);
        $tipo_mensaje = "danger";
    }
}

// CARGAR DATOS ACTUALES DEL USUARIO
// Solo cargar si no se ha actualizado en esta petición
if (!$actualizado) {
    log_perfil("Cargando datos iniciales para usuario ID: $usuario_id, tipo: $usuario_tipo");
    
    if ($usuario_tipo == 'institucional') {
        $stmt = $conn->prepare("SELECT nombre, apellidos, email, correo_personal, nua, rol, curp, campus, division, imagen_perfil FROM usuarios_internos WHERE id = ?");
        
        if (!$stmt) {
            log_perfil("Error al preparar consulta de carga institucional: " . $conn->error);
            header('Location: logout.php');
            exit;
        }
        
        $stmt->bind_param("i", $usuario_id);
        
        if (!$stmt->execute()) {
            log_perfil("Error al ejecutar consulta de carga institucional: " . $stmt->error);
            header('Location: logout.php');
            exit;
        }
        
        $resultado = $stmt->get_result();
        
        if ($resultado->num_rows > 0) {
            $usuario_data = $resultado->fetch_assoc();
            $usuario_nombre = $usuario_data['nombre'];
            $usuario_apellidos = $usuario_data['apellidos'];
            $usuario_email = $usuario_data['email'];
            $correo_personal = $usuario_data['correo_personal'] ?? '';
            $imagen_perfil = $usuario_data['imagen_perfil'] ?? null;
            
            log_perfil("Datos cargados desde BD institucional - " . json_encode([
                'id' => $usuario_id,
                'nombre' => $usuario_nombre,
                'apellidos' => $usuario_apellidos,
                'email' => $usuario_email,
                'correo_personal' => $correo_personal
            ]));
        } else {
            log_perfil("Usuario institucional no encontrado con ID: $usuario_id");
            header('Location: logout.php');
            exit;
        }
    } else {
        $stmt = $conn->prepare("SELECT nombre, apellidos, email, telefono, domicilio, imagen_perfil FROM usuarios_externos WHERE id = ?");
        
        if (!$stmt) {
            log_perfil("Error al preparar consulta de carga externa: " . $conn->error);
            header('Location: logout.php');
            exit;
        }
        
        $stmt->bind_param("i", $usuario_id);
        
        if (!$stmt->execute()) {
            log_perfil("Error al ejecutar consulta de carga externa: " . $stmt->error);
            header('Location: logout.php');
            exit;
        }
        
        $resultado = $stmt->get_result();
        
        if ($resultado->num_rows > 0) {
            $usuario_data = $resultado->fetch_assoc();
            $usuario_nombre = $usuario_data['nombre'];
            $usuario_apellidos = $usuario_data['apellidos'];
            $usuario_email = $usuario_data['email'];
            $telefono = $usuario_data['telefono'] ?? '';
            $domicilio = $usuario_data['domicilio'] ?? '';
            $imagen_perfil = $usuario_data['imagen_perfil'] ?? null;
            
            log_perfil("Datos cargados desde BD externo - " . json_encode([
                'id' => $usuario_id,
                'nombre' => $usuario_nombre,
                'apellidos' => $usuario_apellidos,
                'email' => $usuario_email,
                'telefono' => $telefono,
                'domicilio' => $domicilio
            ]));
        } else {
            log_perfil("Usuario externo no encontrado con ID: $usuario_id");
            header('Location: logout.php');
            exit;
        }
    }
} else {
    // Si se actualizó, usar los datos ya cargados en las variables
    if ($usuario_tipo == 'institucional') {
        $stmt = $conn->prepare("SELECT nua, rol, curp, campus, division FROM usuarios_internos WHERE id = ?");
        $stmt->bind_param("i", $usuario_id);
        $stmt->execute();
        $resultado = $stmt->get_result();
        
        if ($resultado->num_rows > 0) {
            $extra_data = $resultado->fetch_assoc();
            $usuario_data = array_merge([
                'nombre' => $usuario_nombre,
                'apellidos' => $usuario_apellidos,
                'email' => $usuario_email,
                'correo_personal' => $correo_personal
            ], $extra_data);
        }
    } else {
        $usuario_data = [
            'nombre' => $usuario_nombre,
            'apellidos' => $usuario_apellidos,
            'email' => $usuario_email,
            'telefono' => $telefono,
            'domicilio' => $domicilio
        ];
    }
}

function mostrarAlerta($mensaje, $tipo) {
    return '<div class="alert alert-' . $tipo . ' alert-dismissible fade show" role="alert">' .
        $mensaje .
        '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>' .
    '</div>';
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <!-- Metadatos básicos -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Perfil - Ecosistema VIDA UG</title>
    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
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
            padding: 0.5rem 1rem;
            min-height: 120px;
        }
        .navbar-brand {
            font-weight: bold;
            color: white;
            margin-right: 0;
            position: absolute;
            left: 50%;
            transform: translateX(-50%);
            z-index: 1;
        }
        .navbar-brand span {
            color: var(--ug-gold);
        }
        .navbar-brand img {
            display: block;
            margin: 0 auto;
            max-height: 100px;
            width: auto;
        }
        @media (max-width: 991.98px) {
            .navbar-brand img { max-height: 80px; }
            .navbar { min-height: 100px; }
            .navbar-toggler { margin-top: 10px; }
        }
        .content { padding: 20px; }
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.05);
            margin-bottom: 20px;
        }
        .card-header {
            background-color: #fff;
            border-bottom: 1px solid rgba(0, 0, 0, 0.05);
            font-weight: 600;
        }
        .user-avatar {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background-color: var(--ug-blue);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: bold;
            margin-right: 10px;
        }
        .profile-section {
            text-align: center;
            margin-bottom: 30px;
        }
        .profile-avatar {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            background-color: var(--ug-blue);
            color: white;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            font-weight: bold;
            margin: 0 auto 15px;
        }
        .profile-name {
            font-size: 1.5rem;
            font-weight: bold;
            margin-bottom: 5px;
        }
        .profile-role {
            color: #6c757d;
            font-size: 1rem;
            margin-bottom: 20px;
        }
        .form-control:read-only {
            background-color: #f8f9fa;
            cursor: not-allowed;
        }
    </style>
</head>
<body>

    <nav class="navbar navbar-expand-lg navbar-dark sticky-top">
        <div class="container-fluid position-relative">

            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav" aria-controls="navbarNav" aria-expanded="false" aria-label="Toggle navigation">
                <span class="navbar-toggler-icon"></span>
            </button>
            

            <div class="navbar-brand">
                <img src="../../public/assets/img/Logos/ApisUG_fondo azul.png" alt="Logo UG" style="height:100px;">
            </div>
            

            <div class="collapse navbar-collapse justify-content-end" id="navbarNav">
                <ul class="navbar-nav ms-auto">

                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle" href="#" id="userDropdown" role="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <div class="d-flex align-items-center">
                                <div class="user-avatar" style="<?php echo ($imagen_perfil && file_exists($imagen_perfil)) ? 'background: none; padding: 0; overflow: hidden;' : ''; ?>">
                                    <?php if ($imagen_perfil && file_exists($imagen_perfil)): ?>
                                        <img src="<?php echo htmlspecialchars($imagen_perfil); ?>" alt="Perfil" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;">
                                    <?php else: ?>
                                        <?php echo strtoupper(substr($usuario_nombre, 0, 1)); ?>
                                    <?php endif; ?>
                                </div>
                                <span class="d-none d-lg-inline"><?php echo $usuario_nombre; ?></span>
                            </div>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="userDropdown">
                            <li><a class="dropdown-item active" href="perfil.php"><i class="fas fa-user me-2"></i> Perfil</a></li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="logout.php"><i class="fas fa-sign-out-alt me-2"></i> Cerrar Sesión</a></li>
                        </ul>
                    </li>
                </ul>
            </div>
        </div>
    </nav>

    <div class="container-fluid">
        <div class="row justify-content-center">
            <div class="col-lg-10 mx-auto content">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <h2 class="mb-0"><i class="fas fa-user me-2 text-primary"></i>Perfil</h2>
                    <a href="dashboard.php" class="btn btn-outline-primary"><i class="fas fa-arrow-left me-2"></i>Volver al Dashboard</a>
                </div>
                
                <?php if (!empty($mensaje)): ?>
                    <?php echo mostrarAlerta($mensaje, $tipo_mensaje ?: 'info'); ?>
                <?php endif; ?>
                
                <div class="card">
                    <div class="card-header">
                        <h5><i class="fas fa-user-circle me-2"></i>Información Personal</h5>
                    </div>
                    <div class="card-body">
                        <div class="profile-section">
                            <div class="profile-avatar" style="<?php echo ($imagen_perfil && file_exists($imagen_perfil)) ? 'background: none; padding: 0;' : ''; ?>">
                                <?php if ($imagen_perfil && file_exists($imagen_perfil)): ?>
                                    <img src="<?php echo htmlspecialchars($imagen_perfil); ?>" alt="Perfil" style="width: 100%; height: 100%; object-fit: cover; border-radius: 50%;">
                                <?php else: ?>
                                    <?php echo strtoupper(substr($usuario_nombre, 0, 1)); ?>
                                <?php endif; ?>
                            </div>
                            <h3 class="profile-name"><?php echo htmlspecialchars($usuario_nombre . ' ' . $usuario_apellidos); ?></h3>
                            <p class="profile-role">Usuario <?php echo ucfirst($usuario_tipo); ?></p>
                        </div>
                        
                        <form method="POST" action="">
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label for="nombre" class="form-label">Nombre(s) <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="nombre" name="nombre" value="<?php echo htmlspecialchars($usuario_data['nombre']); ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label for="apellidos" class="form-label">Apellidos <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" id="apellidos" name="apellidos" value="<?php echo htmlspecialchars($usuario_data['apellidos']); ?>" required>
                                </div>
                            </div>
                            
                            <div class="mb-3">
                                <label for="email" class="form-label">Correo electrónico</label>
                                <input type="email" class="form-control" id="email" value="<?php echo htmlspecialchars($usuario_data['email']); ?>" readonly>
                                <div class="form-text">El correo electrónico no se puede modificar.</div>
                            </div>
                            
                            <?php if ($usuario_tipo == 'institucional'): ?>
                                <div class="mb-3">
                                    <label for="correo_personal" class="form-label">Correo Personal <span class="text-danger">*</span></label>
                                    <input type="email" class="form-control" id="correo_personal" name="correo_personal" value="<?php echo htmlspecialchars($usuario_data['correo_personal']); ?>" required>
                                </div>
                                
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label for="nua" class="form-label"><?php echo ($usuario_data['rol'] == 'estudiante') ? 'NUA' : 'NUE'; ?></label>
                                        <input type="text" class="form-control" id="nua" value="<?php echo htmlspecialchars($usuario_data['nua']); ?>" readonly>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="rol" class="form-label">Rol</label>
                                        <input type="text" class="form-control" id="rol" value="<?php echo ucfirst(htmlspecialchars($usuario_data['rol'])); ?>" readonly>
                                    </div>
                                </div>
                                
                                <div class="mb-3">
                                    <label for="curp" class="form-label">CURP</label>
                                    <input type="text" class="form-control" id="curp" value="<?php echo htmlspecialchars($usuario_data['curp']); ?>" readonly>
                                </div>
                                
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label for="campus" class="form-label">Campus</label>
                                        <input type="text" class="form-control" id="campus" value="<?php echo htmlspecialchars($usuario_data['campus']); ?>" readonly>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="division" class="form-label">División</label>
                                        <input type="text" class="form-control" id="division" value="<?php echo htmlspecialchars($usuario_data['division']); ?>" readonly>
                                    </div>
                                </div>
                            <?php else: ?>
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label for="telefono" class="form-label">Teléfono <span class="text-danger">*</span></label>
                                        <input type="tel" class="form-control" id="telefono" name="telefono" value="<?php echo htmlspecialchars($usuario_data['telefono']); ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="domicilio" class="form-label">Dirección <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="domicilio" name="domicilio" value="<?php echo htmlspecialchars($usuario_data['domicilio']); ?>" required>
                                    </div>
                                </div>
                            <?php endif; ?>
                            
                            
                            <!-- Sección de Cambio de Contraseña (Opcional) -->
                            <hr class="my-4">
                            <h6 class="mb-3"><i class="fas fa-key me-2"></i>Cambiar Contraseña (Opcional)</h6>
                            <p class="text-muted small">Deja estos campos vacíos si no deseas cambiar tu contraseña.</p>
                            
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label for="password_actual" class="form-label">Contraseña actual</label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" id="password_actual" name="password_actual">
                                        <button class="btn btn-outline-secondary toggle-password" type="button" data-target="password_actual">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label for="password_nueva" class="form-label">Nueva contraseña</label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" id="password_nueva" name="password_nueva">
                                        <button class="btn btn-outline-secondary toggle-password" type="button" data-target="password_nueva">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                    <div class="form-text">La contraseña debe tener al menos 8 caracteres, una letra mayúscula, una minúscula y un número.</div>
                                    
                                    <!-- Indicador de fortaleza de contraseña -->
                                    <div class="mt-2">
                                        <label class="form-label">Fortaleza de la contraseña:</label>
                                        <div class="progress">
                                            <div id="password-strength" class="progress-bar" role="progressbar" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
                                        </div>
                                        <div id="password-strength-text" class="form-text mt-1">Sin contraseña</div>
                                    </div>
                                    
                                    <!-- Requisitos de contraseña -->
                                    <div class="mt-2">
                                        <div id="length-check" class="text-muted"><i class="fas fa-times-circle"></i> Al menos 8 caracteres</div>
                                        <div id="uppercase-check" class="text-muted"><i class="fas fa-times-circle"></i> Al menos una mayúscula</div>
                                        <div id="lowercase-check" class="text-muted"><i class="fas fa-times-circle"></i> Al menos una minúscula</div>
                                        <div id="number-check" class="text-muted"><i class="fas fa-times-circle"></i> Al menos un número</div>
                                    </div>
                                </div>
                            </div>
                            
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label for="password_confirmar" class="form-label">Confirmar nueva contraseña</label>
                                    <div class="input-group">
                                        <input type="password" class="form-control" id="password_confirmar" name="password_confirmar">
                                        <button class="btn btn-outline-secondary toggle-password" type="button" data-target="password_confirmar">
                                            <i class="fas fa-eye"></i>
                                        </button>
                                    </div>
                                    <div id="password-match" class="form-text"></div>
                                </div>
                            </div>
                            
                            <div class="text-end mt-4">
                                <a href="dashboard.php" class="btn btn-outline-secondary me-2">
                                    <i class="fas fa-times me-2"></i>Cancelar
                                </a>
                                <button type="submit" name="actualizar_todo" class="btn btn-primary">
                                    <i class="fas fa-save me-2"></i>Actualizar
                                </button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" defer></script>
    <script>
        // Funcionalidad básica sin interferir con el envío de formularios
        document.addEventListener('DOMContentLoaded', function() {
            console.log('Perfil.php cargado correctamente');
        });
        
        // Funcionalidad para mostrar/ocultar contraseñas
        document.querySelectorAll('.toggle-password').forEach(button => {
            button.addEventListener('click', function() {
                const targetId = this.getAttribute('data-target');
                const targetInput = document.getElementById(targetId);
                const icon = this.querySelector('i');
                
                if (targetInput.type === 'password') {
                    targetInput.type = 'text';
                    icon.classList.remove('fa-eye');
                    icon.classList.add('fa-eye-slash');
                } else {
                    targetInput.type = 'password';
                    icon.classList.remove('fa-eye-slash');
                    icon.classList.add('fa-eye');
                }
            });
        });
        
        // Validación de fortaleza de contraseña
        const passwordInput = document.getElementById('password_nueva');
        const confirmPasswordInput = document.getElementById('password_confirmar');
        const strengthBar = document.getElementById('password-strength');
        const strengthText = document.getElementById('password-strength-text');
        const lengthCheck = document.getElementById('length-check');
        const uppercaseCheck = document.getElementById('uppercase-check');
        const lowercaseCheck = document.getElementById('lowercase-check');
        const numberCheck = document.getElementById('number-check');
        const passwordMatch = document.getElementById('password-match');
        
        function updatePasswordStrength() {
            const password = passwordInput.value;
            let strength = 0;
            let strengthText = '';
            let strengthClass = '';
            
            // Verificar longitud
            if (password.length >= 8) {
                strength += 25;
                lengthCheck.innerHTML = '<i class="fas fa-check-circle text-success"></i> Al menos 8 caracteres';
                lengthCheck.className = 'text-success';
            } else {
                lengthCheck.innerHTML = '<i class="fas fa-times-circle"></i> Al menos 8 caracteres';
                lengthCheck.className = 'text-muted';
            }
            
            // Verificar mayúscula
            if (/[A-Z]/.test(password)) {
                strength += 25;
                uppercaseCheck.innerHTML = '<i class="fas fa-check-circle text-success"></i> Al menos una mayúscula';
                uppercaseCheck.className = 'text-success';
            } else {
                uppercaseCheck.innerHTML = '<i class="fas fa-times-circle"></i> Al menos una mayúscula';
                uppercaseCheck.className = 'text-muted';
            }
            
            // Verificar minúscula
            if (/[a-z]/.test(password)) {
                strength += 25;
                lowercaseCheck.innerHTML = '<i class="fas fa-check-circle text-success"></i> Al menos una minúscula';
                lowercaseCheck.className = 'text-success';
            } else {
                lowercaseCheck.innerHTML = '<i class="fas fa-times-circle"></i> Al menos una minúscula';
                lowercaseCheck.className = 'text-muted';
            }
            
            // Verificar número
            if (/[0-9]/.test(password)) {
                strength += 25;
                numberCheck.innerHTML = '<i class="fas fa-check-circle text-success"></i> Al menos un número';
                numberCheck.className = 'text-success';
            } else {
                numberCheck.innerHTML = '<i class="fas fa-times-circle"></i> Al menos un número';
                numberCheck.className = 'text-muted';
            }
            
            // Actualizar barra de progreso
            if (strength === 0) {
                strengthText = 'Sin contraseña';
                strengthClass = '';
            } else if (strength <= 25) {
                strengthText = 'Muy débil';
                strengthClass = 'bg-danger';
            } else if (strength <= 50) {
                strengthText = 'Débil';
                strengthClass = 'bg-warning';
            } else if (strength <= 75) {
                strengthText = 'Buena';
                strengthClass = 'bg-info';
            } else {
                strengthText = 'Fuerte';
                strengthClass = 'bg-success';
            }
            
            strengthBar.style.width = strength + '%';
            strengthBar.className = 'progress-bar ' + strengthClass;
            document.getElementById('password-strength-text').textContent = strengthText;
        }
        
        function checkPasswordMatch() {
            const password = passwordInput.value;
            const confirmPassword = confirmPasswordInput.value;
            
            if (confirmPassword === '') {
                passwordMatch.textContent = '';
                passwordMatch.className = 'form-text';
            } else if (password === confirmPassword) {
                passwordMatch.innerHTML = '<i class="fas fa-check-circle text-success"></i> Las contraseñas coinciden';
                passwordMatch.className = 'form-text text-success';
            } else {
                passwordMatch.innerHTML = '<i class="fas fa-times-circle text-danger"></i> Las contraseñas no coinciden';
                passwordMatch.className = 'form-text text-danger';
            }
        }
        
        if (passwordInput) {
            passwordInput.addEventListener('input', updatePasswordStrength);
            passwordInput.addEventListener('input', checkPasswordMatch);
        }
        
        if (confirmPasswordInput) {
            confirmPasswordInput.addEventListener('input', checkPasswordMatch);
        }
    </script>