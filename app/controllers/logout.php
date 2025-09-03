<?php
/**
 * Sistema de Cierre de Sesión Seguro - Ecosistema VIDA UG
 * 
 * Maneja el cierre de sesión tanto manual como automático
 * Compatible con el sistema de seguridad JavaScript
 */

// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../../config/session_config.php';
session_start();
require_once '../../config/database.php';

// Configurar respuesta para solicitudes AJAX
if (isset($_POST['accion']) || isset($_GET['ajax'])) {
    header('Content-Type: application/json');
    header('Cache-Control: no-cache, must-revalidate');
}

/**
 * Función mejorada para cerrar sesión de forma segura
 */
function cerrarSesionSegura($motivo = 'manual', $tab_id = '') {
    global $conn;
    
    // Verificar que la sesión esté iniciada
    if (session_status() !== PHP_SESSION_ACTIVE) {
        error_log("[LOGOUT] Advertencia: Sesión no activa al intentar cerrar");
        return false;
    }
    
    // Log del cierre de sesión
    $usuario_id = $_SESSION['usuario_id'] ?? 'desconocido';
    $usuario_tipo = $_SESSION['usuario_tipo'] ?? 'desconocido';
    
    error_log("[LOGOUT] Usuario {$usuario_id} ({$usuario_tipo}) - Motivo: {$motivo} - Tab: {$tab_id}");
    
    // Actualizar último acceso antes de cerrar sesión (solo si hay datos válidos)
    if (isset($_SESSION['usuario_id']) && isset($_SESSION['usuario_tipo']) && 
        $_SESSION['usuario_id'] !== 'desconocido' && !empty($_SESSION['usuario_id'])) {
        
        $resultado = actualizarUltimoAccesoLogout($_SESSION['usuario_id'], $_SESSION['usuario_tipo']);
        if (!$resultado) {
            error_log("[LOGOUT] Advertencia: No se pudo actualizar último acceso para usuario {$usuario_id}");
        }
    }
    
    // Usar la función segura del config
    try {
        if (function_exists('destruir_sesion_segura')) {
            destruir_sesion_segura();
        } else {
            throw new Error("Función destruir_sesion_segura no disponible");
        }
    } catch (Error $e) {
        error_log("[LOGOUT] Usando destrucción manual de sesión: " . $e->getMessage());
        
        // Si la función no está disponible, destruir sesión manualmente
        try {
            $_SESSION = array();
            
            // Eliminar cookie de sesión
            if (ini_get("session.use_cookies")) {
                $params = session_get_cookie_params();
                setcookie(session_name(), '', time() - 42000,
                    $params["path"], $params["domain"],
                    $params["secure"], $params["httponly"]
                );
            }
            
            // Destruir sesión
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_destroy();
            }
        } catch (Exception $ex) {
            error_log("[LOGOUT] Error crítico destruyendo sesión manualmente: " . $ex->getMessage());
            return false;
        }
    } catch (Exception $e) {
        error_log("[LOGOUT] Error inesperado en destrucción de sesión: " . $e->getMessage());
        return false;
    }
    
    return true;
}

/**
 * Actualizar último acceso al hacer logout
 */
function actualizarUltimoAccesoLogout($usuario_id, $usuario_tipo) {
    global $conn;
    
    // Validar conexión a la base de datos
    if (!isset($conn) || !($conn instanceof mysqli) || $conn->connect_error) {
        error_log("[LOGOUT] Error: Conexión a la base de datos no válida");
        return false;
    }
    
    $fecha_actual = date('Y-m-d H:i:s');
    
    try {
        if ($usuario_tipo === 'admin') {
            $stmt = $conn->prepare("UPDATE administradores SET ultimo_acceso = ? WHERE id = ?");
            
            // Validar que la preparación fue exitosa
            if (!$stmt) {
                error_log("[LOGOUT] Error preparando consulta admin: " . $conn->error);
                return false;
            }
            
            if (!$stmt->bind_param("si", $fecha_actual, $usuario_id)) {
                error_log("[LOGOUT] Error en bind_param admin: " . $stmt->error);
                $stmt->close();
                return false;
            }
            
            if (!$stmt->execute()) {
                error_log("[LOGOUT] Error ejecutando consulta admin: " . $stmt->error);
                $stmt->close();
                return false;
            }
            
            $stmt->close();
        } else {
            $tabla = ($usuario_tipo === 'institucional') ? 'usuarios_internos' : 'usuarios_externos';
            
            // Verificar si existe la columna ultimo_acceso
            $stmt = $conn->prepare("SHOW COLUMNS FROM {$tabla} LIKE 'ultimo_acceso'");
            
            // Validar que la preparación fue exitosa
            if (!$stmt) {
                error_log("[LOGOUT] Error preparando consulta SHOW COLUMNS: " . $conn->error);
                return false;
            }
            
            if (!$stmt->execute()) {
                error_log("[LOGOUT] Error ejecutando SHOW COLUMNS: " . $stmt->error);
                $stmt->close();
                return false;
            }
            
            $result = $stmt->get_result();
            if (!$result) {
                error_log("[LOGOUT] Error obteniendo resultado SHOW COLUMNS: " . $stmt->error);
                $stmt->close();
                return false;
            }
            
            if ($result->num_rows > 0) {
                $stmt->close(); // Cerrar el statement anterior
                
                $stmt = $conn->prepare("UPDATE {$tabla} SET ultimo_acceso = ? WHERE id = ?");
                
                // Validar que la preparación fue exitosa
                if (!$stmt) {
                    error_log("[LOGOUT] Error preparando consulta UPDATE: " . $conn->error);
                    return false;
                }
                
                if (!$stmt->bind_param("si", $fecha_actual, $usuario_id)) {
                    error_log("[LOGOUT] Error en bind_param UPDATE: " . $stmt->error);
                    $stmt->close();
                    return false;
                }
                
                if (!$stmt->execute()) {
                    error_log("[LOGOUT] Error ejecutando consulta UPDATE: " . $stmt->error);
                    $stmt->close();
                    return false;
                }
                
                $stmt->close();
            } else {
                $stmt->close();
            }
        }
        
        return true;
        
    } catch (Exception $e) {
        error_log("[LOGOUT] Error actualizando último acceso: " . $e->getMessage());
        if (isset($stmt) && $stmt instanceof mysqli_stmt) {
            $stmt->close();
        }
        return false;
    }
}

// Procesar solicitudes AJAX de cierre de sesión
if (isset($_POST['accion']) && $_POST['accion'] == 'cerrar_sesion') {
    $motivo = $_POST['motivo'] ?? 'manual';
    $tab_id = $_POST['tab_id'] ?? '';
    
    cerrarSesionSegura($motivo, $tab_id);
    
    echo json_encode([
        'status' => 'success', 
        'mensaje' => 'Sesión cerrada correctamente',
        'motivo' => $motivo,
        'timestamp' => time()
    ]);
    exit;
}

// Procesar solicitudes GET AJAX
if (isset($_GET['ajax']) && $_GET['ajax'] == '1') {
    $motivo = $_GET['motivo'] ?? 'manual';
    $tab_id = $_GET['tab_id'] ?? '';
    
    cerrarSesionSegura($motivo, $tab_id);
    
    echo json_encode([
        'status' => 'success', 
        'mensaje' => 'Sesión cerrada correctamente',
        'motivo' => $motivo,
        'timestamp' => time()
    ]);
    exit;
}

// Cierre de sesión normal (no AJAX)
cerrarSesionSegura('manual');

// Redirigir a la página principal
header("Location: ../../index.php?mensaje=logout_success");
exit;

// Si es una solicitud directa al archivo, mostrar la página
if (!isset($_POST['accion'])):
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cerrando Sesión - Ecosistema VIDA UG</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body {
            font-family: 'Arial', sans-serif;
            background-color: #f8f9fa;
            margin: 0;
            padding: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            color: #333;
        }
        .container {
            background-color: #fff;
            border-radius: 8px;
            box-shadow: 0 0 15px rgba(0, 0, 0, 0.1);
            padding: 30px;
            text-align: center;
            max-width: 500px;
            width: 90%;
        }
        h1 {
            color: #28a745;
            margin-bottom: 20px;
        }
        p {
            font-size: 18px;
            line-height: 1.6;
            margin-bottom: 25px;
        }
        .loader {
            border: 5px solid #f3f3f3;
            border-top: 5px solid #28a745;
            border-radius: 50%;
            width: 50px;
            height: 50px;
            animation: spin 1s linear infinite;
            margin: 0 auto 20px;
        }
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        .btn {
            display: inline-block;
            background-color: #28a745;
            color: white;
            padding: 10px 20px;
            border-radius: 5px;
            text-decoration: none;
            font-weight: bold;
            transition: background-color 0.3s;
        }
        .btn:hover {
            background-color: #218838;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="loader"></div>
        <h1>Cerrando Sesión</h1>
        <p>Estamos cerrando tu sesión de forma segura. Serás redirigido automáticamente a la página de inicio.</p>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" defer></script>
    <script>
        // PROBLEMA CORREGIDO: Se eliminó el evento 'beforeunload' que cerraba la sesión
        // automáticamente al navegar entre páginas, causando el cierre inesperado de sesión
        
        // Función para cerrar sesión mediante AJAX cuando el usuario hace clic en cerrar sesión
        function cerrarSesionAjax() {
            fetch('logout.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'accion=cerrar_sesion'
            })
            .then(response => response.json())
            .then(data => {
                console.log('Sesión cerrada:', data);
            })
            .catch(error => {
                console.error('Error al cerrar sesión:', error);
            });
        }

        // Redirigir a la página de inicio después de un breve retraso
        setTimeout(function() {
            window.location.href = 'index.php';
        }, 2000);
    </script>
</body>
</html>
<?php
else:
    // Si es una solicitud AJAX, redirigir a la página de inicio
    header("Location: ../../index.php");
    exit;
endif;
?>