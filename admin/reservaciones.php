<?php
/**
 * Administración de Reservaciones - Ecosistema VIDA UG
 * 
 * Este archivo permite a los administradores gestionar las reservaciones de espacios,
 * incluyendo la aprobación, rechazo y cancelación de solicitudes.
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
require_once 'includes/permisos.php';
require_once 'includes/session_validator.php';

// Aplicar validación de sesión segura (sin validaciones estrictas)
validar_sesion_segura();

// Validar sesión de administrador de forma robusta
validarSesionORedireccionar($conn, 'acceso_denegado');

// Verificar permisos para gestionar reservaciones (con manejo de errores)
$admin_id = $_SESSION['admin_id'];

// Verificar permisos para gestionar reservaciones (con manejo de errores)
try {
    if (!tienePermiso($conn, $admin_id, 'gestionar_reservaciones') && !esSuperAdmin($conn, $admin_id)) {
        header('Location: dashboard.php?error=sin_permisos');
        exit;
    }
} catch (Exception $e) {
    error_log("[RESERVACIONES] Error verificando permisos: " . $e->getMessage());
    // Continuar si hay error de DB para evitar bloqueos
}

if (false) { // Código anterior comentado para referencia
    header('Location: index.php?error=sin_permisos');
    exit;
}

// Obtener información del administrador desde la sesión activa
$admin_id = $_SESSION['usuario_id'];          // ID único del administrador
$admin_nombre = isset($_SESSION['usuario_nombre']) ? $_SESSION['usuario_nombre'] : 'Administrador';  // Nombre del administrador

// Obtener notificaciones no leídas para el administrador actual
$notificaciones_admin = [];
$num_notificaciones_admin = 0;
$stmt = $conn->prepare("SELECT id, tipo, mensaje, fecha_creacion, leido FROM notificaciones WHERE admin_id = ? ORDER BY fecha_creacion DESC LIMIT 10");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$result = $stmt->get_result();
if ($result) {
    $notificaciones_admin = $result->fetch_all(MYSQLI_ASSOC);
    // Contar notificaciones no leídas
    foreach ($notificaciones_admin as $notif) {
        if (!$notif['leido']) {
            $num_notificaciones_admin++;
        }
    }
}

// Procesar acciones de aprobación/rechazo/cancelación
$mensaje = '';
$tipo_mensaje = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['aprobar'])) {
        $reservacion_id = filter_input(INPUT_POST, 'reservacion_id', FILTER_VALIDATE_INT);
        
        if ($reservacion_id) {
            // Actualizar estado a aprobada
            $stmt = $conn->prepare("UPDATE reservaciones SET estado = 'aprobada', fecha_actualizacion = NOW(), admin_id = ? WHERE id = ?");
            $stmt->bind_param("ii", $admin_id, $reservacion_id);
            
            if ($stmt->execute()) {
                // Obtener detalles de la reservación para la notificación
                $stmt = $conn->prepare("SELECT r.*, e.nombre as espacio_nombre, 
                                      CASE WHEN r.usuario_interno_id IS NOT NULL THEN 'institucional' ELSE 'externo' END as tipo_usuario,
                                      COALESCE(r.usuario_interno_id, r.usuario_externo_id) as usuario_id
                                      FROM reservaciones r 
                                      JOIN espacios e ON r.espacio_id = e.id 
                                      WHERE r.id = ?");
                $stmt->bind_param("i", $reservacion_id);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result && $result->num_rows > 0) {
                    $reservacion = $result->fetch_assoc();
                    $fecha_inicio = new DateTime($reservacion['fecha_inicio']);
                    $fecha_fin = new DateTime($reservacion['fecha_fin']);
                    
                    // Crear notificación para el usuario
                    $mensaje_notificacion = "¡Excelente noticia! Tu reservación para {$reservacion['espacio_nombre']} el día " . 
                                           $fecha_inicio->format('d/m/Y') . " de " . 
                                           $fecha_inicio->format('H:i') . " a " . 
                                           $fecha_fin->format('H:i') . " ha sido aprobada. Ya puedes ingresar al salón en el horario reservado.";
                    
                    if ($reservacion['tipo_usuario'] == 'institucional') {
                        $stmt = $conn->prepare("INSERT INTO notificaciones (usuario_interno_id, tipo, mensaje, leido, fecha_creacion) 
                                               VALUES (?, 'sistema', ?, 0, NOW())");
                    } else {
                        $stmt = $conn->prepare("INSERT INTO notificaciones (usuario_externo_id, tipo, mensaje, leido, fecha_creacion) 
                                               VALUES (?, 'sistema', ?, 0, NOW())");
                    }
                    
                    $stmt->bind_param("is", $reservacion['usuario_id'], $mensaje_notificacion);
                    $stmt->execute();
                }
                
                $mensaje = "Reservación aprobada correctamente.";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al aprobar la reservación.";
                $tipo_mensaje = "danger";
            }
        }
    } elseif (isset($_POST['rechazar'])) {
        $reservacion_id = filter_input(INPUT_POST, 'reservacion_id', FILTER_VALIDATE_INT);
        $motivo_rechazo = htmlspecialchars(trim($_POST['motivo_rechazo'] ?? ''), ENT_QUOTES, 'UTF-8');
        
        if ($reservacion_id && !empty($motivo_rechazo)) {
            // Actualizar estado a rechazada
            $stmt = $conn->prepare("UPDATE reservaciones SET estado = 'rechazada', motivo_rechazo = ?, fecha_actualizacion = NOW(), admin_id = ? WHERE id = ?");
            $stmt->bind_param("sii", $motivo_rechazo, $admin_id, $reservacion_id);
            
            if ($stmt->execute()) {
                // Obtener detalles de la reservación para la notificación
                $stmt = $conn->prepare("SELECT r.*, e.nombre as espacio_nombre, 
                                      CASE WHEN r.usuario_interno_id IS NOT NULL THEN 'institucional' ELSE 'externo' END as tipo_usuario,
                                      COALESCE(r.usuario_interno_id, r.usuario_externo_id) as usuario_id
                                      FROM reservaciones r 
                                      JOIN espacios e ON r.espacio_id = e.id 
                                      WHERE r.id = ?");
                $stmt->bind_param("i", $reservacion_id);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result && $result->num_rows > 0) {
                    $reservacion = $result->fetch_assoc();
                    $fecha_inicio = new DateTime($reservacion['fecha_inicio']);
                    $fecha_fin = new DateTime($reservacion['fecha_fin']);
                    
                    // Crear notificación para el usuario
                    $mensaje_notificacion = "Tu reservación para {$reservacion['espacio_nombre']} el día " . 
                                           $fecha_inicio->format('d/m/Y') . " de " . 
                                           $fecha_inicio->format('H:i') . " a " . 
                                           $fecha_fin->format('H:i') . " ha sido rechazada. Motivo: {$motivo_rechazo}";
                    
                    if ($reservacion['tipo_usuario'] == 'institucional') {
                        $stmt = $conn->prepare("INSERT INTO notificaciones (usuario_interno_id, tipo, mensaje, leido, fecha_creacion) 
                                               VALUES (?, 'sistema', ?, 0, NOW())");
                    } else {
                        $stmt = $conn->prepare("INSERT INTO notificaciones (usuario_externo_id, tipo, mensaje, leido, fecha_creacion) 
                                               VALUES (?, 'sistema', ?, 0, NOW())");
                    }
                    
                    $stmt->bind_param("is", $reservacion['usuario_id'], $mensaje_notificacion);
                    $stmt->execute();
                }
                
                $mensaje = "Reservación rechazada correctamente.";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al rechazar la reservación.";
                $tipo_mensaje = "danger";
            }
        } else {
            $mensaje = "Debe proporcionar un motivo para rechazar la reservación.";
            $tipo_mensaje = "warning";
        }
    } elseif (isset($_POST['cancelar'])) {
        $reservacion_id = filter_input(INPUT_POST, 'reservacion_id', FILTER_VALIDATE_INT);
        $motivo_cancelacion = htmlspecialchars(trim($_POST['motivo_cancelacion'] ?? ''), ENT_QUOTES, 'UTF-8');
        
        if ($reservacion_id && !empty($motivo_cancelacion)) {
            // Actualizar estado a cancelada
            $stmt = $conn->prepare("UPDATE reservaciones SET estado = 'cancelada', motivo_rechazo = ?, fecha_actualizacion = NOW(), admin_id = ? WHERE id = ?");
            $stmt->bind_param("sii", $motivo_cancelacion, $admin_id, $reservacion_id);
            
            if ($stmt->execute()) {
                // Obtener detalles de la reservación para la notificación
                $stmt = $conn->prepare("SELECT r.*, e.nombre as espacio_nombre, 
                                      CASE WHEN r.usuario_interno_id IS NOT NULL THEN 'institucional' ELSE 'externo' END as tipo_usuario,
                                      COALESCE(r.usuario_interno_id, r.usuario_externo_id) as usuario_id
                                      FROM reservaciones r 
                                      JOIN espacios e ON r.espacio_id = e.id 
                                      WHERE r.id = ?");
                $stmt->bind_param("i", $reservacion_id);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result && $result->num_rows > 0) {
                    $reservacion = $result->fetch_assoc();
                    $fecha_inicio = new DateTime($reservacion['fecha_inicio']);
                    $fecha_fin = new DateTime($reservacion['fecha_fin']);
                    
                    // Crear notificación para el usuario
                    $mensaje_notificacion = "Tu reservación para {$reservacion['espacio_nombre']} el día " . 
                                           $fecha_inicio->format('d/m/Y') . " de " . 
                                           $fecha_inicio->format('H:i') . " a " . 
                                           $fecha_fin->format('H:i') . " ha sido cancelada por un administrador. Motivo: {$motivo_cancelacion}";
                    
                    if ($reservacion['tipo_usuario'] == 'institucional') {
                        $stmt = $conn->prepare("INSERT INTO notificaciones (usuario_interno_id, tipo, mensaje, leido, fecha_creacion) 
                                               VALUES (?, 'sistema', ?, 0, NOW())");
                    } else {
                        $stmt = $conn->prepare("INSERT INTO notificaciones (usuario_externo_id, tipo, mensaje, leido, fecha_creacion) 
                                               VALUES (?, 'sistema', ?, 0, NOW())");
                    }
                    
                    $stmt->bind_param("is", $reservacion['usuario_id'], $mensaje_notificacion);
                    $stmt->execute();
                }
                
                $mensaje = "Reservación cancelada correctamente.";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al cancelar la reservación.";
                $tipo_mensaje = "danger";
            }
        } else {
            $mensaje = "Debe proporcionar un motivo para cancelar la reservación.";
            $tipo_mensaje = "warning";
        }
    } elseif (isset($_POST['agregar_horario_no_disponible'])) {
        $espacio_id = filter_input(INPUT_POST, 'espacio_id', FILTER_VALIDATE_INT);
        $fecha = htmlspecialchars(trim(filter_input(INPUT_POST, 'fecha')), ENT_QUOTES, 'UTF-8');
        $hora_inicio = htmlspecialchars(trim(filter_input(INPUT_POST, 'hora_inicio')), ENT_QUOTES, 'UTF-8');
        $hora_fin = htmlspecialchars(trim(filter_input(INPUT_POST, 'hora_fin')), ENT_QUOTES, 'UTF-8');
        $motivo = htmlspecialchars(trim(filter_input(INPUT_POST, 'motivo')), ENT_QUOTES, 'UTF-8');
        
        if ($espacio_id && $fecha && $hora_inicio && $hora_fin) {
            // Formatear fechas
            $fecha_inicio = new DateTime($fecha . ' ' . $hora_inicio);
            $fecha_fin = new DateTime($fecha . ' ' . $hora_fin);
            
            // Validar que las horas no sean iguales
            if ($hora_inicio === $hora_fin) {
                $mensaje = "La hora de inicio y la hora de fin no pueden ser iguales. Debe seleccionar un rango de tiempo válido.";
                $tipo_mensaje = "warning";
            // Validar que la hora de fin sea posterior a la hora de inicio
            } elseif ($fecha_fin <= $fecha_inicio) {
                $mensaje = "La hora de fin debe ser posterior a la hora de inicio.";
                $tipo_mensaje = "warning";
            } else {
                // Verificar si hay reservaciones en ese horario
                $fecha_inicio_str = $fecha_inicio->format('Y-m-d H:i:s');
                $fecha_fin_str = $fecha_fin->format('Y-m-d H:i:s');
                
                $stmt = $conn->prepare("SELECT id FROM reservaciones WHERE espacio_id = ? AND estado IN ('pendiente', 'aprobada') AND 
                                      ((fecha_inicio <= ? AND fecha_fin > ?) OR 
                                       (fecha_inicio < ? AND fecha_fin >= ?) OR 
                                       (fecha_inicio >= ? AND fecha_fin <= ?))");
                $stmt->bind_param("issssss", $espacio_id, $fecha_fin_str, $fecha_inicio_str, $fecha_fin_str, $fecha_inicio_str, $fecha_inicio_str, $fecha_fin_str);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    $mensaje = "Hay reservaciones en ese horario. No se puede marcar como no disponible.";
                    $tipo_mensaje = "warning";
                } else {
                    // Insertar horario no disponible
                    $stmt = $conn->prepare("INSERT INTO horarios_no_disponibles (espacio_id, fecha_inicio, fecha_fin, motivo, admin_id, fecha_creacion) 
                                           VALUES (?, ?, ?, ?, ?, NOW())");
                    $stmt->bind_param("isssi", $espacio_id, $fecha_inicio_str, $fecha_fin_str, $motivo, $admin_id);
                    
                    if ($stmt->execute()) {
                        $mensaje = "Horario marcado como no disponible correctamente.";
                        $tipo_mensaje = "success";
                    } else {
                        $mensaje = "Error al marcar el horario como no disponible.";
                        $tipo_mensaje = "danger";
                    }
                }
            }
        } else {
            $mensaje = "Todos los campos son obligatorios.";
            $tipo_mensaje = "warning";
        }
    } elseif (isset($_POST['eliminar_horario_no_disponible'])) {
        $horario_id = filter_input(INPUT_POST, 'horario_id', FILTER_VALIDATE_INT);
        
        if ($horario_id) {
            // Eliminar horario no disponible
            $stmt = $conn->prepare("DELETE FROM horarios_no_disponibles WHERE id = ?");
            $stmt->bind_param("i", $horario_id);
            
            if ($stmt->execute()) {
                $mensaje = "Horario eliminado correctamente.";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al eliminar el horario.";
                $tipo_mensaje = "danger";
            }
        }
    } elseif (isset($_POST['agregar_horario_disponible'])) {
        $espacio_id = filter_input(INPUT_POST, 'espacio_id', FILTER_VALIDATE_INT);
        $hora_inicio = htmlspecialchars(trim(filter_input(INPUT_POST, 'hora_inicio')), ENT_QUOTES, 'UTF-8');
        $hora_fin = htmlspecialchars(trim(filter_input(INPUT_POST, 'hora_fin')), ENT_QUOTES, 'UTF-8');
        
        // Convertir números de días a nombres para el campo SET
        $dias_nombres = [];
        if (isset($_POST['dias_semana'])) {
            $dias_map = [
                '1' => 'lunes',
                '2' => 'martes', 
                '3' => 'miercoles',
                '4' => 'jueves',
                '5' => 'viernes',
                '6' => 'sabado',
                '7' => 'domingo'
            ];
            
            // Verificar si dias_semana es un array o un string
            if (is_array($_POST['dias_semana'])) {
                // Caso: checkboxes del modal (array de números)
                foreach ($_POST['dias_semana'] as $dia_num) {
                    if (isset($dias_map[$dia_num])) {
                        $dias_nombres[] = $dias_map[$dia_num];
                    }
                }
            } else {
                // Caso: input hidden del botón "Habilitar esta hora" (string con nombres separados por comas)
                $dias_nombres_string = $_POST['dias_semana'];
                $dias_nombres = explode(',', $dias_nombres_string);
            }
        }
        $dias_semana = implode(',', $dias_nombres);
        
        if ($espacio_id && $hora_inicio && $hora_fin && $dias_semana) {
            // Validar que las horas no sean iguales
            if ($hora_inicio === $hora_fin) {
                $mensaje = "La hora de inicio y la hora de fin no pueden ser iguales. Debe seleccionar un rango de tiempo válido.";
                $tipo_mensaje = "warning";
            // Validar que la hora de fin sea posterior a la hora de inicio
            } elseif (strtotime($hora_fin) <= strtotime($hora_inicio)) {
                $mensaje = "La hora de fin debe ser posterior a la hora de inicio.";
                $tipo_mensaje = "warning";
            } else {
                // Verificar si ya existe ese horario para el espacio con los mismos días
                $stmt = $conn->prepare("SELECT id FROM horarios_disponibles WHERE espacio_id = ? AND hora_inicio = ? AND hora_fin = ? AND dias_semana = ?");
                $stmt->bind_param("isss", $espacio_id, $hora_inicio, $hora_fin, $dias_semana);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    $mensaje = "Ya existe un horario disponible con esas horas para este espacio.";
                    $tipo_mensaje = "warning";
                } else {
                    // Insertar horario disponible
                    $stmt = $conn->prepare("INSERT INTO horarios_disponibles (espacio_id, hora_inicio, hora_fin, dias_semana, fecha_creacion) 
                                           VALUES (?, ?, ?, ?, NOW())");
                    $stmt->bind_param("isss", $espacio_id, $hora_inicio, $hora_fin, $dias_semana);
                    
                    if ($stmt->execute()) {
                        $mensaje = "Horario disponible agregado correctamente.";
                        $tipo_mensaje = "success";
                    } else {
                        $mensaje = "Error al agregar el horario disponible.";
                        $tipo_mensaje = "danger";
                    }
                }
            }
        } else {
            $mensaje = "Todos los campos son obligatorios.";
            $tipo_mensaje = "warning";
        }
    } elseif (isset($_POST['eliminar_horario_disponible'])) {
        $horario_id = filter_input(INPUT_POST, 'horario_id', FILTER_VALIDATE_INT);
        
        if ($horario_id) {
            // Eliminar horario disponible
            $stmt = $conn->prepare("DELETE FROM horarios_disponibles WHERE id = ?");
            $stmt->bind_param("i", $horario_id);
            
            if ($stmt->execute()) {
                $mensaje = "Horario disponible eliminado correctamente.";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al eliminar el horario disponible.";
                $tipo_mensaje = "danger";
            }
        }
    } elseif (isset($_POST['toggle_horario_disponible'])) {
        $horario_id = filter_input(INPUT_POST, 'horario_id', FILTER_VALIDATE_INT);
        $activo = filter_input(INPUT_POST, 'activo', FILTER_VALIDATE_INT);
        
        if ($horario_id !== false && $activo !== false) {
            // Cambiar estado del horario disponible
            $stmt = $conn->prepare("UPDATE horarios_disponibles SET activo = ? WHERE id = ?");
            $stmt->bind_param("ii", $activo, $horario_id);
            
            if ($stmt->execute()) {
                $mensaje = $activo ? "Horario activado correctamente." : "Horario desactivado correctamente.";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al cambiar el estado del horario.";
                $tipo_mensaje = "danger";
            }
        }
    } elseif (isset($_POST['reset_horarios'])) {
        // Restablecer horarios por defecto
        try {
            // Comenzar transacción
            $conn->autocommit(false);
            
            // Limpiar horarios existentes
            $stmt = $conn->prepare("DELETE FROM horarios_disponibles");
            $stmt->execute();
            
            // Obtener todos los espacios activos
            $stmt = $conn->prepare("SELECT id FROM espacios WHERE activo = 1");
            $stmt->execute();
            $result = $stmt->get_result();
            $espacios = $result->fetch_all(MYSQLI_ASSOC);
            
            // Horarios por defecto (09:00 a 15:00)
            $horarios_defecto = [
                ['09:00:00', '10:00:00'],
                ['10:00:00', '11:00:00'],
                ['11:00:00', '12:00:00'],
                ['12:00:00', '13:00:00'],
                ['13:00:00', '14:00:00'],
                ['14:00:00', '15:00:00']
            ];
            
            $dias_laborales = 'lunes,martes,miercoles,jueves,viernes';
            
            // Insertar horarios para cada espacio
            $stmt = $conn->prepare("INSERT INTO horarios_disponibles (espacio_id, hora_inicio, hora_fin, dias_semana, activo, fecha_creacion) VALUES (?, ?, ?, ?, 1, NOW())");
            
            foreach ($espacios as $espacio) {
                foreach ($horarios_defecto as $horario) {
                    $stmt->bind_param("isss", $espacio['id'], $horario[0], $horario[1], $dias_laborales);
                    $stmt->execute();
                }
            }
            
            // Confirmar transacción
            $conn->commit();
            $conn->autocommit(true);
            
            $mensaje = "Horarios restablecidos correctamente. Se han configurado los horarios por defecto (09:00-15:00, Lunes a Viernes) para todos los espacios.";
            $tipo_mensaje = "success";
        } catch (Exception $e) {
            // Revertir transacción en caso de error
            $conn->rollback();
            $conn->autocommit(true);
            $mensaje = "Error al restablecer horarios: " . $e->getMessage();
            $tipo_mensaje = "danger";
        }
    } elseif (isset($_POST['agregar_horario_deshabilitado'])) {
        $espacio_id = filter_input(INPUT_POST, 'espacio_id', FILTER_VALIDATE_INT);
        $dia_semana = htmlspecialchars(trim(filter_input(INPUT_POST, 'dia_semana')), ENT_QUOTES, 'UTF-8');
        $hora_inicio = htmlspecialchars(trim(filter_input(INPUT_POST, 'hora_inicio')), ENT_QUOTES, 'UTF-8');
        $hora_fin = htmlspecialchars(trim(filter_input(INPUT_POST, 'hora_fin')), ENT_QUOTES, 'UTF-8');
        $motivo = htmlspecialchars(trim($_POST['motivo'] ?? ''), ENT_QUOTES, 'UTF-8');
        
        if ($espacio_id && $dia_semana && $hora_inicio && $hora_fin) {
            // Validar que la hora de fin sea posterior a la hora de inicio
            if (strtotime($hora_fin) <= strtotime($hora_inicio)) {
                $mensaje = "La hora de fin debe ser posterior a la hora de inicio.";
                $tipo_mensaje = "warning";
            } else {
                // Verificar si ya existe una restricción similar
                $stmt = $conn->prepare("SELECT id FROM horarios_deshabilitados_semanal WHERE espacio_id = ? AND dia_semana = ? AND hora_inicio = ? AND hora_fin = ? AND activo = 1");
                $stmt->bind_param("isss", $espacio_id, $dia_semana, $hora_inicio, $hora_fin);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    $mensaje = "Ya existe una restricción activa para este horario y día.";
                    $tipo_mensaje = "warning";
                } else {
                    // Insertar horario deshabilitado
                    $stmt = $conn->prepare("INSERT INTO horarios_deshabilitados_semanal (espacio_id, dia_semana, hora_inicio, hora_fin, motivo, admin_id, fecha_creacion) VALUES (?, ?, ?, ?, ?, ?, NOW())");
                    $stmt->bind_param("issssi", $espacio_id, $dia_semana, $hora_inicio, $hora_fin, $motivo, $admin_id);
                    
                    if ($stmt->execute()) {
                        $mensaje = "Horario deshabilitado correctamente para los " . ucfirst($dia_semana) . ".";
                        $tipo_mensaje = "success";
                    } else {
                        $mensaje = "Error al deshabilitar el horario.";
                        $tipo_mensaje = "danger";
                    }
                }
            }
        } else {
            $mensaje = "Todos los campos obligatorios deben ser completados.";
            $tipo_mensaje = "warning";
        }
    } elseif (isset($_POST['agregar_bloqueo_temporal'])) {
        $espacio_id = filter_input(INPUT_POST, 'espacio_id', FILTER_VALIDATE_INT);
        $fecha_inicio = htmlspecialchars(trim(filter_input(INPUT_POST, 'fecha_inicio')), ENT_QUOTES, 'UTF-8');
        $fecha_fin = htmlspecialchars(trim(filter_input(INPUT_POST, 'fecha_fin')), ENT_QUOTES, 'UTF-8');
        $hora_inicio = htmlspecialchars(trim(filter_input(INPUT_POST, 'hora_inicio')), ENT_QUOTES, 'UTF-8');
        $hora_fin = htmlspecialchars(trim(filter_input(INPUT_POST, 'hora_fin')), ENT_QUOTES, 'UTF-8');
        $motivo = htmlspecialchars(trim($_POST['motivo'] ?? ''), ENT_QUOTES, 'UTF-8');
        
        if ($espacio_id && $fecha_inicio && $fecha_fin && $hora_inicio && $hora_fin && $motivo) {
            // Validar fechas
            if (strtotime($fecha_fin) < strtotime($fecha_inicio)) {
                $mensaje = "La fecha de fin debe ser posterior o igual a la fecha de inicio.";
                $tipo_mensaje = "warning";
            } elseif (strtotime($hora_fin) <= strtotime($hora_inicio)) {
                $mensaje = "La hora de fin debe ser posterior a la hora de inicio.";
                $tipo_mensaje = "warning";
            } else {
                // Verificar si ya existe un bloqueo que se superponga
                $stmt = $conn->prepare("SELECT id FROM horarios_bloqueados_temporales WHERE espacio_id = ? AND activo = 1 AND ((fecha_inicio <= ? AND fecha_fin >= ?) OR (fecha_inicio <= ? AND fecha_fin >= ?) OR (fecha_inicio >= ? AND fecha_fin <= ?))");
                $stmt->bind_param("issssss", $espacio_id, $fecha_inicio, $fecha_inicio, $fecha_fin, $fecha_fin, $fecha_inicio, $fecha_fin);
                $stmt->execute();
                $result = $stmt->get_result();
                
                if ($result->num_rows > 0) {
                    $mensaje = "Ya existe un bloqueo temporal que se superpone con las fechas seleccionadas.";
                    $tipo_mensaje = "warning";
                } else {
                    // Insertar bloqueo temporal
                    $stmt = $conn->prepare("INSERT INTO horarios_bloqueados_temporales (espacio_id, fecha_inicio, fecha_fin, hora_inicio, hora_fin, motivo, admin_id, fecha_creacion) VALUES (?, ?, ?, ?, ?, ?, ?, NOW())");
                    $stmt->bind_param("isssssi", $espacio_id, $fecha_inicio, $fecha_fin, $hora_inicio, $hora_fin, $motivo, $admin_id);
                    
                    if ($stmt->execute()) {
                        $mensaje = "Bloqueo temporal creado correctamente del " . date('d/m/Y', strtotime($fecha_inicio)) . " al " . date('d/m/Y', strtotime($fecha_fin)) . ".";
                        $tipo_mensaje = "success";
                    } else {
                        $mensaje = "Error al crear el bloqueo temporal.";
                        $tipo_mensaje = "danger";
                    }
                }
            }
        } else {
            $mensaje = "Todos los campos son obligatorios.";
            $tipo_mensaje = "warning";
        }
    } elseif (isset($_POST['actualizar_global'])) {
        $tiempo_global = filter_input(INPUT_POST, 'tiempo_global', FILTER_VALIDATE_INT);
        
        if ($tiempo_global && $tiempo_global >= 1 && $tiempo_global <= 168) {
            // Actualizar configuración global en la base de datos
            $stmt = $conn->prepare("UPDATE configuracion_anticipacion SET tiempo_minimo_horas = ?, admin_id = ?, fecha_actualizacion = NOW() WHERE espacio_id IS NULL");
            $stmt->bind_param("ii", $tiempo_global, $admin_id);
            
            if ($stmt->execute()) {
                if ($stmt->affected_rows == 0) {
                    // Si no existe configuración global, crearla
                    $stmt = $conn->prepare("INSERT INTO configuracion_anticipacion (tiempo_minimo_horas, admin_id, fecha_creacion) VALUES (?, ?, NOW())");
                    $stmt->bind_param("ii", $tiempo_global, $admin_id);
                    $stmt->execute();
                }
                $mensaje = "Configuración global actualizada a " . $tiempo_global . " horas.";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al actualizar la configuración global.";
                $tipo_mensaje = "danger";
            }
        } else {
            $mensaje = "El tiempo debe estar entre 1 y 168 horas.";
            $tipo_mensaje = "warning";
        }
    } elseif (isset($_POST['actualizar_espacio'])) {
        $espacio_id = filter_input(INPUT_POST, 'espacio_id', FILTER_VALIDATE_INT);
        $tiempo_espacio = filter_input(INPUT_POST, 'tiempo_espacio', FILTER_VALIDATE_INT);
        
        if ($espacio_id && $tiempo_espacio && $tiempo_espacio >= 1 && $tiempo_espacio <= 168) {
            // Verificar si ya existe configuración para este espacio
            $stmt = $conn->prepare("SELECT id FROM configuracion_anticipacion WHERE espacio_id = ?");
            $stmt->bind_param("i", $espacio_id);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows > 0) {
                // Actualizar configuración existente
                $stmt = $conn->prepare("UPDATE configuracion_anticipacion SET tiempo_minimo_horas = ?, admin_id = ?, fecha_actualizacion = NOW() WHERE espacio_id = ?");
                $stmt->bind_param("iii", $tiempo_espacio, $admin_id, $espacio_id);
            } else {
                // Crear nueva configuración
                $stmt = $conn->prepare("INSERT INTO configuracion_anticipacion (espacio_id, tiempo_minimo_horas, admin_id, fecha_creacion) VALUES (?, ?, ?, NOW())");
                $stmt->bind_param("iii", $espacio_id, $tiempo_espacio, $admin_id);
            }
            
            if ($stmt->execute()) {
                $mensaje = "Configuración específica actualizada correctamente.";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al actualizar la configuración específica.";
                $tipo_mensaje = "danger";
            }
        } else {
            $mensaje = "Debe seleccionar un espacio y un tiempo válido (1-168 horas).";
            $tipo_mensaje = "warning";
        }
    } elseif (isset($_POST['toggle_horario_deshabilitado'])) {
        $horario_id = filter_input(INPUT_POST, 'horario_id', FILTER_VALIDATE_INT);
        $activo = filter_input(INPUT_POST, 'activo', FILTER_VALIDATE_INT);
        
        if ($horario_id !== false && $activo !== false) {
            $stmt = $conn->prepare("UPDATE horarios_deshabilitados_semanal SET activo = ? WHERE id = ?");
            $stmt->bind_param("ii", $activo, $horario_id);
            
            if ($stmt->execute()) {
                $mensaje = $activo ? "Restricción activada correctamente." : "Restricción desactivada correctamente.";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al cambiar el estado de la restricción.";
                $tipo_mensaje = "danger";
            }
        }
    } elseif (isset($_POST['eliminar_horario_deshabilitado'])) {
        $horario_id = filter_input(INPUT_POST, 'horario_id', FILTER_VALIDATE_INT);
        
        if ($horario_id) {
            $stmt = $conn->prepare("DELETE FROM horarios_deshabilitados_semanal WHERE id = ?");
            $stmt->bind_param("i", $horario_id);
            
            if ($stmt->execute()) {
                $mensaje = "Restricción eliminada correctamente.";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al eliminar la restricción.";
                $tipo_mensaje = "danger";
            }
        }
    } elseif (isset($_POST['toggle_bloqueo_temporal'])) {
        $bloqueo_id = filter_input(INPUT_POST, 'bloqueo_id', FILTER_VALIDATE_INT);
        $activo = filter_input(INPUT_POST, 'activo', FILTER_VALIDATE_INT);
        
        if ($bloqueo_id !== false && $activo !== false) {
            $stmt = $conn->prepare("UPDATE horarios_bloqueados_temporales SET activo = ? WHERE id = ?");
            $stmt->bind_param("ii", $activo, $bloqueo_id);
            
            if ($stmt->execute()) {
                $mensaje = $activo ? "Bloqueo activado correctamente." : "Bloqueo desactivado correctamente.";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al cambiar el estado del bloqueo.";
                $tipo_mensaje = "danger";
            }
        }
    } elseif (isset($_POST['eliminar_bloqueo_temporal'])) {
        $bloqueo_id = filter_input(INPUT_POST, 'bloqueo_id', FILTER_VALIDATE_INT);
        
        if ($bloqueo_id) {
            $stmt = $conn->prepare("DELETE FROM horarios_bloqueados_temporales WHERE id = ?");
            $stmt->bind_param("i", $bloqueo_id);
            
            if ($stmt->execute()) {
                $mensaje = "Bloqueo temporal eliminado correctamente.";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al eliminar el bloqueo temporal.";
                $tipo_mensaje = "danger";
            }
        }
    } elseif (isset($_POST['eliminar_configuracion_anticipacion'])) {
        $config_id = filter_input(INPUT_POST, 'config_id', FILTER_VALIDATE_INT);
        
        if ($config_id) {
            $stmt = $conn->prepare("DELETE FROM configuracion_anticipacion WHERE id = ? AND espacio_id IS NOT NULL");
            $stmt->bind_param("i", $config_id);
            
            if ($stmt->execute()) {
                $mensaje = "Configuración específica eliminada correctamente.";
                $tipo_mensaje = "success";
            } else {
                $mensaje = "Error al eliminar la configuración específica.";
                $tipo_mensaje = "danger";
            }
        }
    }
    // Nota: La funcionalidad de crear_horarios_defecto se ha eliminado
    // Los horarios ahora se pre-pueblan automáticamente en el sistema
}

// Obtener espacios disponibles PRIMERO (solo espacios específicos permitidos)
$espacios = [];
// Filtro de espacios permitidos removido para mostrar todas las reservaciones
// $espacios_permitidos = ['IDEA LAB', 'Nexus Digital', 'Nexus Makers', 'Nexus Arena', 'Nexus Summit', 'Nexus Studio'];
$stmt = $conn->prepare("SELECT id, nombre, descripcion, capacidad, tipo, ubicacion FROM espacios WHERE estado = 'disponible' ORDER BY nombre");
$stmt->execute();
$result = $stmt->get_result();
if ($result) {
    $espacios = $result->fetch_all(MYSQLI_ASSOC);
}

// Asegurar que $espacios no esté vacío para evitar errores
if (empty($espacios)) {
    $espacios = [];
}

// Sistema de pre-población automática con amplia disponibilidad de horarios
if (!empty($espacios)) {
    // Horarios restringidos de 09:00 a 15:00 únicamente
    $horarios_extensos = [
        // Horarios de 09:00 a 15:00 (horarios permitidos)
        ['09:00:00', '10:00:00'],
        ['10:00:00', '11:00:00'],
        ['11:00:00', '12:00:00'],
        ['12:00:00', '13:00:00'],
        ['13:00:00', '14:00:00'],
        ['14:00:00', '15:00:00']
    ];
    
    $dias_laborales = 'lunes,martes,miercoles,jueves,viernes';
    
    // Pre-poblar automáticamente todos los horarios extensos para cada espacio
    foreach ($espacios as $espacio) {
        foreach ($horarios_extensos as $horario) {
            $hora_inicio = $horario[0];
            $hora_fin = $horario[1];
            
            // Verificar si ya existe este horario específico
            $stmt = $conn->prepare("SELECT id FROM horarios_disponibles WHERE espacio_id = ? AND hora_inicio = ? AND hora_fin = ? AND dias_semana = ?");
            $stmt->bind_param("isss", $espacio['id'], $hora_inicio, $hora_fin, $dias_laborales);
            $stmt->execute();
            $result = $stmt->get_result();
            
            if ($result->num_rows == 0) {
                // Crear el horario automáticamente
                $stmt = $conn->prepare("INSERT INTO horarios_disponibles (espacio_id, hora_inicio, hora_fin, dias_semana, activo, fecha_creacion) VALUES (?, ?, ?, ?, 1, NOW())");
                $stmt->bind_param("isss", $espacio['id'], $hora_inicio, $hora_fin, $dias_laborales);
                $stmt->execute();
            }
        }
    }
}

// Obtener reservaciones pendientes (optimizada con índices)
$reservaciones_pendientes = [];

// Preparar filtro de búsqueda
$busqueda = isset($_GET['busqueda']) ? trim($_GET['busqueda']) : '';
$where_busqueda = "";
$params_busqueda = [];
$types_busqueda = "";

if (!empty($busqueda)) {
    // Convertir formato de fecha dd/mm/yyyy a yyyy-mm-dd para búsqueda
    $fecha_busqueda = null;
    if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $busqueda, $matches)) {
        $dia = str_pad($matches[1], 2, '0', STR_PAD_LEFT);
        $mes = str_pad($matches[2], 2, '0', STR_PAD_LEFT);
        $año = $matches[3];
        $fecha_busqueda = "$año-$mes-$dia";
    }
    
    $where_busqueda = " AND (CONCAT(COALESCE(ui.nombre, ue.nombre), ' ', COALESCE(ui.apellidos, ue.apellidos)) LIKE ? 
                           OR e.nombre LIKE ? 
                           OR COALESCE(ui.email, ue.email) LIKE ?";
    
    if ($fecha_busqueda) {
        $where_busqueda .= " OR DATE(r.fecha_inicio) = ? OR DATE(r.fecha_fin) = ?";
        $params_busqueda = ["%$busqueda%", "%$busqueda%", "%$busqueda%", $fecha_busqueda, $fecha_busqueda];
        $types_busqueda = "sssss";
    } else {
        $params_busqueda = ["%$busqueda%", "%$busqueda%", "%$busqueda%"];
        $types_busqueda = "sss";
    }
    
    $where_busqueda .= ")";
}

$sql_pendientes = "SELECT r.id, r.objetivo, r.num_asistentes, r.fecha_inicio, r.fecha_fin, r.fecha_solicitud, r.estado, 
                   COALESCE(ui.nombre, ue.nombre) as nombre, COALESCE(ui.apellidos, ue.apellidos) as apellidos, 
                   COALESCE(ui.email, ue.email) as email, COALESCE(ui.correo_personal, ue.telefono, ui.email, ue.email) as telefono, 
                   e.nombre as espacio_nombre, e.ubicacion as espacio_ubicacion, e.capacidad as espacio_capacidad 
                   FROM reservaciones r FORCE INDEX (idx_estado_fecha) 
                   LEFT JOIN usuarios_internos ui ON r.usuario_interno_id = ui.id 
                   LEFT JOIN usuarios_externos ue ON r.usuario_externo_id = ue.id 
                   JOIN espacios e ON r.espacio_id = e.id 
                   WHERE r.estado = 'pendiente'" . $where_busqueda . " 
                   ORDER BY r.fecha_solicitud ASC LIMIT 100";

$stmt = $conn->prepare($sql_pendientes);
if (!empty($params_busqueda)) {
    $stmt->bind_param($types_busqueda, ...$params_busqueda);
}
$stmt->execute();
$result = $stmt->get_result();
if ($result) {
    $reservaciones_pendientes = $result->fetch_all(MYSQLI_ASSOC);
}

// Obtener reservaciones aprobadas (optimizada con índices y límite)
$reservaciones_aprobadas = [];

$sql_aprobadas = "SELECT r.id, r.objetivo, r.num_asistentes, r.fecha_inicio, r.fecha_fin, r.fecha_solicitud, r.estado, 
                  COALESCE(ui.nombre, ue.nombre) as nombre, COALESCE(ui.apellidos, ue.apellidos) as apellidos, 
                  COALESCE(ui.email, ue.email) as email, COALESCE(ui.correo_personal, ue.telefono, ui.email, ue.email) as telefono, 
                  e.nombre as espacio_nombre, e.ubicacion as espacio_ubicacion, e.capacidad as espacio_capacidad 
                  FROM reservaciones r FORCE INDEX (idx_estado_fecha) 
                  LEFT JOIN usuarios_internos ui ON r.usuario_interno_id = ui.id 
                  LEFT JOIN usuarios_externos ue ON r.usuario_externo_id = ue.id 
                  JOIN espacios e ON r.espacio_id = e.id 
                  WHERE r.estado = 'aprobada' AND r.fecha_fin >= CURDATE()" . $where_busqueda . " 
                  ORDER BY r.fecha_inicio ASC LIMIT 50";

$stmt = $conn->prepare($sql_aprobadas);
if (!empty($params_busqueda)) {
    $stmt->bind_param($types_busqueda, ...$params_busqueda);
}
$stmt->execute();
$result = $stmt->get_result();
if ($result) {
    $reservaciones_aprobadas = $result->fetch_all(MYSQLI_ASSOC);
}

// Obtener horarios no disponibles (optimizada con índices y límite)
$horarios_no_disponibles = [];
$stmt = $conn->prepare("SELECT h.id, h.espacio_id, h.fecha_inicio, h.fecha_fin, h.motivo, h.fecha_creacion, 
                        e.nombre as espacio_nombre, e.ubicacion as espacio_ubicacion 
                        FROM horarios_no_disponibles h FORCE INDEX (idx_fecha_fin_activa)
                        JOIN espacios e ON h.espacio_id = e.id 
                        WHERE h.fecha_fin >= CURDATE()
                        ORDER BY h.fecha_inicio ASC LIMIT 30");
$stmt->execute();
$result = $stmt->get_result();
if ($result) {
    $horarios_no_disponibles = $result->fetch_all(MYSQLI_ASSOC);
}

// Obtener horarios disponibles (optimizada con índices y caché)
$horarios_disponibles = [];
$stmt = $conn->prepare("SELECT h.id, h.espacio_id, h.hora_inicio, h.hora_fin, h.dias_semana, h.activo, h.fecha_creacion, 
                        e.nombre as espacio_nombre, e.ubicacion as espacio_ubicacion 
                        FROM horarios_disponibles h 
                        JOIN espacios e ON h.espacio_id = e.id 
                        ORDER BY e.nombre ASC, h.hora_inicio ASC");
$stmt->execute();
$result = $stmt->get_result();
if ($result) {
    $horarios_disponibles = $result->fetch_all(MYSQLI_ASSOC);
}

// Obtener horarios deshabilitados por día de semana
$horarios_deshabilitados_semanal = [];
$stmt = $conn->prepare("SELECT h.id, h.espacio_id, h.dia_semana, h.hora_inicio, h.hora_fin, h.motivo, h.activo, h.fecha_creacion, 
                        e.nombre as espacio_nombre 
                        FROM horarios_deshabilitados_semanal h 
                        JOIN espacios e ON h.espacio_id = e.id 
                        WHERE h.activo = 1
                        ORDER BY e.nombre ASC, h.dia_semana ASC, h.hora_inicio ASC");
$stmt->execute();
$result = $stmt->get_result();
if ($result) {
    $horarios_deshabilitados_semanal = $result->fetch_all(MYSQLI_ASSOC);
}

// Obtener bloqueos temporales
$bloqueos_temporales = [];
$stmt = $conn->prepare("SELECT b.id, b.espacio_id, b.fecha_inicio, b.fecha_fin, b.hora_inicio, b.hora_fin, b.motivo, b.activo, b.fecha_creacion, 
                        e.nombre as espacio_nombre 
                        FROM horarios_bloqueados_temporales b 
                        JOIN espacios e ON b.espacio_id = e.id 
                        WHERE b.activo = 1 AND b.fecha_fin >= CURDATE()
                        ORDER BY e.nombre ASC, b.fecha_inicio ASC");
$stmt->execute();
$result = $stmt->get_result();
if ($result) {
    $bloqueos_temporales = $result->fetch_all(MYSQLI_ASSOC);
}

// Obtener configuración de anticipación
$configuracion_anticipacion = [];
$stmt = $conn->prepare("SELECT c.id, c.espacio_id, c.tiempo_minimo_horas, c.activo, c.fecha_creacion, 
                        e.nombre as espacio_nombre 
                        FROM configuracion_anticipacion c 
                        JOIN espacios e ON c.espacio_id = e.id 
                        WHERE c.activo = 1
                        ORDER BY e.nombre ASC");
$stmt->execute();
$result = $stmt->get_result();
if ($result) {
    $configuracion_anticipacion = $result->fetch_all(MYSQLI_ASSOC);
}

// Obtener configuración global de anticipación (si existe)
$configuracion_global = null;
$stmt = $conn->prepare("SELECT tiempo_minimo_horas FROM configuracion_anticipacion WHERE espacio_id IS NULL AND activo = 1 LIMIT 1");
$stmt->execute();
$result = $stmt->get_result();
if ($result && $result->num_rows > 0) {
    $configuracion_global = $result->fetch_assoc();
}

// Función para mostrar alertas
function mostrarAlerta($mensaje, $tipo) {
    return '<div class="alert alert-' . $tipo . ' alert-dismissible fade show" role="alert">' . $mensaje . '<button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button></div>';
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Administración de Reservaciones - Ecosistema VIDA UG</title>
    
    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Font Awesome -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <!-- FullCalendar CSS -->
    <link href="https://cdn.jsdelivr.net/npm/fullcalendar@5.10.0/main.min.css" rel="stylesheet">
    <!-- Estilos unificados del panel de administración -->
    <link rel="stylesheet" href="includes/admin_styles.css">
    
    <style>
        /* Estilos específicos para reservaciones */
        .stat-card {
            background: white;
            border-radius: 12px;
            padding: 1rem;
            text-align: center;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
            transition: all 0.3s ease;
            border: 2px solid transparent;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0, 0, 0, 0.15);
        }
        
        .stat-number {
            font-size: 1.8rem;
            font-weight: 700;
            color: var(--ug-blue);
            line-height: 1;
        }
        
        .stat-label {
            font-size: 0.85rem;
            color: #6c757d;
            font-weight: 500;
            margin-top: 0.25rem;
        }
        
        /* Estilos específicos para FullCalendar */
        .fc-header-toolbar {
            margin-bottom: 1.5em !important;
        }
        
        .fc-toolbar-title {
            font-size: 1.5em !important;
            font-weight: 600 !important;
        }
        
        .fc-button-primary {
            background-color: var(--ug-blue) !important;
            border-color: var(--ug-blue) !important;
        }
        .fc-button-primary:hover {
            background-color: #002040 !important;
            border-color: #002040 !important;
        }
        .fc-event {
            cursor: pointer;
            border-radius: 4px;
        }
        .fc-event-time, .fc-event-title {
            padding: 0 2px;
            white-space: normal;
        }
        
        /* Estilos para eventos del calendario */
        .event-pendiente {
            background-color: #ffc107 !important;
            border-color: #ffc107 !important;
            color: #000 !important;
        }
        .event-aprobada {
            background-color: #28a745 !important;
            border-color: #28a745 !important;
        }
        .event-rechazada {
            background-color: #dc3545 !important;
            border-color: #dc3545 !important;
        }
        .event-cancelada {
            background-color: #6c757d !important;
            border-color: #6c757d !important;
        }
        .event-no-disponible {
            background-color: #6c757d !important;
            border-color: #6c757d !important;
            opacity: 0.7;
        }
        
        /* Estilos mejorados para las pestañas */
        .nav-tabs {
            border-bottom: 2px solid #e9ecef;
            margin-bottom: 2rem;
        }
        
        .nav-tabs .nav-link {
            color: #6c757d;
            font-weight: 500;
            padding: 1rem 1.5rem;
            border: none;
            border-radius: 12px 12px 0 0;
            margin-right: 0.5rem;
            transition: all 0.3s ease;
            position: relative;
            background: transparent;
            overflow: hidden;
        }
        
        .nav-tabs .nav-link::before {
            content: '';
            position: absolute;
            bottom: 0;
            left: 0;
            width: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--ug-blue), var(--ug-gold));
            transition: width 0.3s ease;
        }
        
        .nav-tabs .nav-link:hover {
            color: var(--ug-blue);
            background: linear-gradient(135deg, rgba(0, 48, 87, 0.05) 0%, rgba(242, 169, 0, 0.05) 100%);
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }
        
        .nav-tabs .nav-link:hover::before {
            width: 100%;
        }
        
        .nav-tabs .nav-link.active {
            color: var(--ug-blue);
            font-weight: 600;
            background: white;
            border: 2px solid #e9ecef;
            border-bottom: 2px solid white;
            margin-bottom: -2px;
            box-shadow: 0 -4px 12px rgba(0, 0, 0, 0.1);
        }
        
        .nav-tabs .nav-link.active::before {
            width: 100%;
            background: var(--ug-blue);
        }
        
        .nav-tabs .nav-link .badge {
            font-size: 0.7rem;
            padding: 0.25rem 0.5rem;
            margin-left: 0.5rem;
            border-radius: 10px;
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0% { transform: scale(1); }
            50% { transform: scale(1.1); }
            100% { transform: scale(1); }
        }
        
        /* Contenido de pestañas */
        .tab-content {
            background: white;
            border-radius: 0 12px 12px 12px;
            box-shadow: 0 4px 20px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }
        
        .tab-pane {
            padding: 0;
        }
        
        /* Responsividad de pestañas */
        @media (max-width: 768px) {
            .nav-tabs .nav-link {
                padding: 0.75rem 1rem;
                margin-right: 0.25rem;
                font-size: 0.9rem;
            }
            
            .nav-tabs .nav-link .badge {
                font-size: 0.6rem;
                padding: 0.2rem 0.4rem;
            }
        }
        
        /* Estilos para las tablas */
        .table th {
            background-color: #f8f9fa;
            font-weight: 600;
        }
        .table-hover tbody tr:hover {
            background-color: rgba(0, 48, 87, 0.05);
        }
        
        /* Estilos para botones de exportación e impresión */
        .btn-group .btn {
            transition: all 0.3s ease;
        }
        
        .btn-outline-secondary:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 8px rgba(108, 117, 125, 0.3);
        }
        
        .dropdown-menu {
            border: none;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.1);
            border-radius: 8px;
        }
        
        .dropdown-item {
            transition: all 0.2s ease;
            padding: 8px 16px;
        }
        
        .dropdown-item:hover {
            background: linear-gradient(135deg, #6c757d 0%, #5a6268 100%);
            color: white;
            transform: translateX(5px);
        }
        
        /* Estilos para notificaciones */
        .alert {
            border: none;
            border-radius: 10px;
            margin-bottom: 10px;
            animation: slideInRight 0.3s ease-out;
        }
        
        @keyframes slideInRight {
            from {
                transform: translateX(100%);
                opacity: 0;
            }
            to {
                transform: translateX(0);
                opacity: 1;
            }
        }
        
        .alert-success {
            background: linear-gradient(135deg, #d4edda 0%, #c3e6cb 100%);
            border-left: 4px solid #28a745;
        }
        
        .alert-info {
            background: linear-gradient(135deg, #d1ecf1 0%, #bee5eb 100%);
            border-left: 4px solid #17a2b8;
        }
        
        .alert-warning {
            background: linear-gradient(135deg, #fff3cd 0%, #ffeaa7 100%);
            border-left: 4px solid #ffc107;
        }
        
        .alert-danger {
            background: linear-gradient(135deg, #f8d7da 0%, #f5c6cb 100%);
            border-left: 4px solid #dc3545;
        }
        
        /* Estilos para impresión */
        @media print {
            .navbar, .sidebar, .btn-toolbar, .nav-tabs, #contenedor-notificaciones {
                display: none !important;
            }
            
            .content {
                margin: 0 !important;
                padding: 0 !important;
                width: 100% !important;
                max-width: none !important;
            }
            
            .container-fluid {
                padding: 0 !important;
            }
            
            .row {
                margin: 0 !important;
            }
            
            .stat-card {
                border: 1px solid #ddd !important;
                background: white !important;
                box-shadow: none !important;
                page-break-inside: avoid;
            }
            
            .table {
                font-size: 12px !important;
                page-break-inside: avoid;
            }
            
            .table thead th {
                background: #f8f9fa !important;
                color: #000 !important;
                border: 1px solid #ddd !important;
            }
            
            .table tbody td {
                border: 1px solid #ddd !important;
                padding: 8px !important;
            }
            
            .badge {
                border: 1px solid #000 !important;
                background: white !important;
                color: #000 !important;
            }
            
            .btn {
                display: none !important;
            }
            
            h1, h2 {
                color: #000 !important;
                page-break-after: avoid;
            }
            
            .tab-content {
                display: block !important;
            }
            
            .tab-pane {
                display: block !important;
                opacity: 1 !important;
            }
            
            /* Mostrar solo la pestaña activa al imprimir */
            .tab-pane:not(.active) {
                display: none !important;
            }
        }
    </style>
</head>
<body>
    <!-- Barra de navegación -->
    <nav class="navbar navbar-expand-lg navbar-dark sticky-top">
        <div class="container-fluid">
            <a class="navbar-brand" href="../index.php">Ecosistema <span>VIDA UG</span> | Admin</a>
            <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navbarNav">
                <span class="navbar-toggler-icon"></span>
            </button>
            <div class="collapse navbar-collapse" id="navbarNav">
                <ul class="navbar-nav ms-auto">
                    <li class="nav-item">
                        <a class="nav-link" href="#">
                            <i class="fas fa-user-circle me-1"></i> <?php echo htmlspecialchars($admin_nombre); ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link" href="logout.php">
                            <i class="fas fa-sign-out-alt me-1"></i> Cerrar Sesión
                        </a>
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
            <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4 content">
                <?php if (!empty($mensaje)): ?>
                    <div class="alert alert-<?php echo $tipo_mensaje; ?> alert-dismissible fade show" role="alert">
                        <?php echo $mensaje; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <!-- Encabezado de página -->
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Administración de Reservaciones</h1>
                    <div class="btn-toolbar mb-2 mb-md-0">
                        <div class="btn-group me-2">
                            <button type="button" class="btn btn-sm btn-outline-secondary" id="btnImprimir">
                                <i class="fas fa-print me-1"></i>Imprimir
                            </button>
                        </div>
                    </div>
                </div>
                
                <!-- Tarjetas de estadísticas -->
                <div class="row mb-4">
                    <div class="col-md-3">
                        <div class="stat-card">
                            <div class="stat-number"><?php echo count($reservaciones_pendientes); ?></div>
                            <div class="stat-label">Pendientes</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card">
                            <div class="stat-number"><?php echo count($reservaciones_aprobadas); ?></div>
                            <div class="stat-label">Aprobadas</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card">
                            <div class="stat-number"><?php echo count($horarios_no_disponibles); ?></div>
                            <div class="stat-label">No Disponibles</div>
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="stat-card">
                            <div class="stat-number"><?php echo count($espacios); ?></div>
                            <div class="stat-label">Espacios</div>
                        </div>
                    </div>
                </div>
                
                <!-- Formulario de búsqueda -->                
                <div class="row mb-4">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0"><i class="fas fa-search me-2"></i>Filtrar Reservaciones</h5>
                            </div>
                            <div class="card-body">
                                <form method="GET" action="" class="row g-3">
                                    <div class="col-md-8">
                                        <div class="input-group">
                                            <span class="input-group-text"><i class="fas fa-search"></i></span>
                                            <input type="text" class="form-control" name="busqueda" id="busqueda" 
                                                   placeholder="Buscar por nombre de usuario, espacio o fecha (dd/mm/yyyy)..." 
                                                   value="<?php echo isset($_GET['busqueda']) ? htmlspecialchars($_GET['busqueda']) : ''; ?>">
                                        </div>
                                        <small class="form-text text-muted mt-1">
                                            <i class="fas fa-info-circle me-1"></i>
                                            Busque por nombre completo, espacio (ej: "IDEA LAB") o fecha (ej: "15/12/2024")
                                        </small>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="d-grid gap-2 d-md-flex">
                                            <button type="submit" class="btn btn-primary flex-fill">
                                                <i class="fas fa-filter me-1"></i>Filtrar
                                            </button>
                                            <?php if (isset($_GET['busqueda']) && !empty($_GET['busqueda'])): ?>
                                            <a href="reservaciones.php" class="btn btn-outline-secondary">
                                                <i class="fas fa-times me-1"></i>Limpiar
                                            </a>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </form>
                                <?php if (isset($_GET['busqueda']) && !empty($_GET['busqueda'])): ?>
                                <div class="mt-3">
                                    <div class="alert alert-info mb-0">
                                        <i class="fas fa-filter me-2"></i>
                                        Mostrando resultados para: <strong>"<?php echo htmlspecialchars($_GET['busqueda']); ?>"</strong>
                                    </div>
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
                
                <!-- Pestañas de navegación -->
                <ul class="nav nav-tabs mb-4" id="reservacionesTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="pendientes-tab" data-bs-toggle="tab" data-bs-target="#pendientes" type="button" role="tab">
                            <i class="fas fa-clock me-1"></i> Pendientes
                            <?php if (count($reservaciones_pendientes) > 0): ?>
                            <span class="badge bg-warning text-dark"><?php echo count($reservaciones_pendientes); ?></span>
                            <?php endif; ?>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="aprobadas-tab" data-bs-toggle="tab" data-bs-target="#aprobadas" type="button" role="tab">
                            <i class="fas fa-check-circle me-1"></i> Aprobadas
                            <?php if (count($reservaciones_aprobadas) > 0): ?>
                            <span class="badge bg-success"><?php echo count($reservaciones_aprobadas); ?></span>
                            <?php endif; ?>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="calendario-tab" data-bs-toggle="tab" data-bs-target="#calendario" type="button" role="tab">
                            <i class="fas fa-calendar-alt me-1"></i> Calendario
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="horarios-tab" data-bs-toggle="tab" data-bs-target="#horarios" type="button" role="tab">
                            <i class="fas fa-clock me-1"></i> Horarios
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="horarios-deshabilitados-tab" data-bs-toggle="tab" data-bs-target="#horarios-deshabilitados" type="button" role="tab">
                            <i class="fas fa-ban me-1"></i> Horarios Deshabilitados
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="bloqueos-temporales-tab" data-bs-toggle="tab" data-bs-target="#bloqueos-temporales" type="button" role="tab">
                            <i class="fas fa-pause-circle me-1"></i> Bloqueos Temporales
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="configuracion-anticipacion-tab" data-bs-toggle="tab" data-bs-target="#configuracion-anticipacion" type="button" role="tab">
                            <i class="fas fa-cog me-1"></i> Configuración
                        </button>
                    </li>
                </ul>
                
                <!-- Contenido de las pestañas -->
                <div class="tab-content" id="reservacionesTabsContent">
                    <!-- Pestaña de Reservaciones Pendientes -->
                    <div class="tab-pane fade show active" id="pendientes" role="tabpanel">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Solicitudes Pendientes</h5>
                            </div>
                            <div class="card-body">
                                <?php if (count($reservaciones_pendientes) > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Solicitante</th>
                                                <th>Espacio</th>
                                                <th>Fecha</th>
                                                <th>Horario</th>
                                                <th>Asistentes</th>
                                                <th>Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($reservaciones_pendientes as $reservacion): ?>
                                            <tr>
                                                <td><?php echo $reservacion['nombre'] . ' ' . $reservacion['apellidos']; ?></td>
                                                <td><?php echo $reservacion['espacio_nombre']; ?></td>
                                                <td><?php echo date('d/m/Y', strtotime($reservacion['fecha_inicio'])); ?></td>
                                                <td><?php echo date('H:i', strtotime($reservacion['fecha_inicio'])) . ' - ' . date('H:i', strtotime($reservacion['fecha_fin'])); ?></td>
                                                <td><?php echo $reservacion['num_asistentes']; ?></td>
                                                <td><?php echo date('d/m/Y H:i', strtotime($reservacion['fecha_solicitud'])); ?></td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#detalleModal" data-reservacion-id="<?php echo $reservacion['id']; ?>">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#aprobarModal" data-reservacion-id="<?php echo $reservacion['id']; ?>">
                                                        <i class="fas fa-check"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-danger" data-bs-toggle="modal" data-bs-target="#rechazarModal" data-reservacion-id="<?php echo $reservacion['id']; ?>">
                                                        <i class="fas fa-times"></i>
                                                    </button>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php else: ?>
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle me-2"></i> No hay solicitudes pendientes.
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Pestaña de Reservaciones Aprobadas -->
                    <div class="tab-pane fade" id="aprobadas" role="tabpanel" aria-labelledby="aprobadas-tab">
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0">Reservaciones Aprobadas</h5>
                            </div>
                            <div class="card-body">
                                <?php if (count($reservaciones_aprobadas) > 0): ?>
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Solicitante</th>
                                                <th>Espacio</th>
                                                <th>Fecha</th>
                                                <th>Horario</th>
                                                <th>Asistentes</th>
                                                <th>Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($reservaciones_aprobadas as $reservacion): ?>
                                            <tr>
                                                <td><?php echo $reservacion['nombre'] . ' ' . $reservacion['apellidos']; ?></td>
                                                <td><?php echo $reservacion['espacio_nombre']; ?></td>
                                                <td><?php echo date('d/m/Y', strtotime($reservacion['fecha_inicio'])); ?></td>
                                                <td><?php echo date('H:i', strtotime($reservacion['fecha_inicio'])) . ' - ' . date('H:i', strtotime($reservacion['fecha_fin'])); ?></td>
                                                <td><?php echo $reservacion['num_asistentes']; ?></td>
                                                <td>
                                                    <button type="button" class="btn btn-sm btn-info" data-bs-toggle="modal" data-bs-target="#detalleModal" data-reservacion-id="<?php echo $reservacion['id']; ?>">
                                                        <i class="fas fa-eye"></i>
                                                    </button>
                                                    <button type="button" class="btn btn-sm btn-secondary" data-bs-toggle="modal" data-bs-target="#cancelarModal" data-reservacion-id="<?php echo $reservacion['id']; ?>">
                                                        <i class="fas fa-ban"></i>
                                                    </button>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                <?php else: ?>
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle me-2"></i> No hay reservaciones aprobadas.
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Pestaña de Calendario -->
                    <div class="tab-pane fade" id="calendario" role="tabpanel" aria-labelledby="calendario-tab">
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0">Calendario de Reservaciones</h5>
                                <div>
                                    <select id="espacio-calendario" class="form-select form-select-sm">
                                        <option value="">Todos los espacios</option>
                                        <?php foreach ($espacios as $espacio): ?>
                                        <option value="<?php echo $espacio['id']; ?>"><?php echo $espacio['nombre']; ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="card-body">
                                <div id="calendario-admin"></div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Pestaña de Horarios -->
                    <div class="tab-pane fade" id="horarios" role="tabpanel" aria-labelledby="horarios-tab">
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0">Gestión de Horarios por Defecto</h5>
                                <div>
                                    <button type="button" class="btn btn-success btn-sm me-2" data-bs-toggle="modal" data-bs-target="#agregarHorarioModal">
                                        <i class="fas fa-plus me-1"></i> Agregar Horario
                                    </button>
                                    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#resetHorariosModal">
                                        <i class="fas fa-refresh me-1"></i> Restablecer Horarios
                                    </button>
                                </div>
                            </div>
                            <div class="card-body">
                                <div class="alert alert-info">
                                    <i class="fas fa-info-circle me-2"></i>
                                    <strong>Horarios por defecto:</strong> Lunes a Viernes de 09:00 a 15:00 horas para todos los espacios.
                                </div>
                                
                                <!-- Filtros -->
                                <div class="row mb-4">
                                    <div class="col-md-6">
                                        <label for="filtro-espacio-horarios" class="form-label">Filtrar por Espacio:</label>
                                        <select id="filtro-espacio-horarios" class="form-select">
                                            <option value="">Todos los espacios</option>
                                            <?php foreach ($espacios as $espacio): ?>
                                            <option value="<?php echo $espacio['id']; ?>"><?php echo $espacio['nombre']; ?></option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="filtro-estado-horarios" class="form-label">Filtrar por Estado:</label>
                                        <select id="filtro-estado-horarios" class="form-select">
                                            <option value="">Todos los estados</option>
                                            <option value="1">Activos</option>
                                            <option value="0">Inactivos</option>
                                        </select>
                                    </div>
                                </div>
                                
                                <!-- Tabla de horarios -->
                                <div class="table-responsive">
                                    <table class="table table-hover" id="tabla-horarios">
                                        <thead>
                                            <tr>
                                                <th>Espacio</th>
                                                <th>Hora Inicio</th>
                                                <th>Hora Fin</th>
                                                <th>Días de la Semana</th>
                                                <th>Estado</th>
                                                <th>Fecha Creación</th>
                                                <th>Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody id="tabla-horarios-body">
                                            <?php foreach ($horarios_disponibles as $horario): ?>
                                            <tr data-espacio="<?php echo $horario['espacio_id']; ?>" data-estado="<?php echo $horario['activo']; ?>">
                                                <td><?php echo $horario['espacio_nombre']; ?></td>
                                                <td><?php echo date('H:i', strtotime($horario['hora_inicio'])); ?></td>
                                                <td><?php echo date('H:i', strtotime($horario['hora_fin'])); ?></td>
                                                <td>
                                                    <span class="badge bg-secondary"><?php echo str_replace(',', ', ', ucwords(str_replace(',', ', ', $horario['dias_semana']))); ?></span>
                                                </td>
                                                <td>
                                                    <?php if ($horario['activo']): ?>
                                                    <span class="badge bg-success">Activo</span>
                                                    <?php else: ?>
                                                    <span class="badge bg-danger">Inactivo</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo date('d/m/Y H:i', strtotime($horario['fecha_creacion'])); ?></td>
                                                <td>
                                                    <div class="btn-group" role="group">
                                                        <button type="button" class="btn btn-sm <?php echo $horario['activo'] ? 'btn-warning' : 'btn-success'; ?>" 
                                                                onclick="toggleHorario(<?php echo $horario['id']; ?>, <?php echo $horario['activo'] ? 0 : 1; ?>)"
                                                                title="<?php echo $horario['activo'] ? 'Desactivar' : 'Activar'; ?> horario">
                                                            <i class="fas <?php echo $horario['activo'] ? 'fa-pause' : 'fa-play'; ?>"></i>
                                                        </button>
                                                        <button type="button" class="btn btn-sm btn-danger" 
                                                                onclick="eliminarHorario(<?php echo $horario['id']; ?>)"
                                                                title="Eliminar horario">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                                
                                <?php if (empty($horarios_disponibles)): ?>
                                <div class="alert alert-warning text-center">
                                    <i class="fas fa-exclamation-triangle me-2"></i>
                                    No hay horarios configurados. Use el botón "Restablecer Horarios" para crear los horarios por defecto.
                                </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Pestaña de Horarios Deshabilitados por Día -->
                    <div class="tab-pane fade" id="horarios-deshabilitados" role="tabpanel" aria-labelledby="horarios-deshabilitados-tab">
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0">Gestión de Horarios Deshabilitados por Día</h5>
                                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarHorarioDeshabilitadoModal">
                                    <i class="fas fa-plus me-1"></i> Agregar Restricción
                                </button>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Espacio</th>
                                                <th>Día de la Semana</th>
                                                <th>Hora Inicio</th>
                                                <th>Hora Fin</th>
                                                <th>Motivo</th>
                                                <th>Estado</th>
                                                <th>Fecha Creación</th>
                                                <th>Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody id="tabla-horarios-deshabilitados-body">
                                            <?php foreach ($horarios_deshabilitados_semanal as $horario): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($horario['espacio_nombre']); ?></td>
                                                <td><span class="badge bg-info"><?php echo ucfirst($horario['dia_semana']); ?></span></td>
                                                <td><?php echo date('H:i', strtotime($horario['hora_inicio'])); ?></td>
                                                <td><?php echo date('H:i', strtotime($horario['hora_fin'])); ?></td>
                                                <td><?php echo htmlspecialchars($horario['motivo'] ?? 'Sin motivo especificado'); ?></td>
                                                <td>
                                                    <?php if ($horario['activo']): ?>
                                                    <span class="badge bg-success">Activo</span>
                                                    <?php else: ?>
                                                    <span class="badge bg-danger">Inactivo</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td><?php echo date('d/m/Y H:i', strtotime($horario['fecha_creacion'])); ?></td>
                                                <td>
                                                    <div class="btn-group" role="group">
                                                        <button type="button" class="btn btn-sm btn-warning" 
                                                                onclick="toggleHorarioDeshabilitado(<?php echo $horario['id']; ?>, 0)"
                                                                title="Desactivar restricción">
                                                            <i class="fas fa-pause"></i>
                                                        </button>
                                                        <button type="button" class="btn btn-sm btn-danger" 
                                                                onclick="eliminarHorarioDeshabilitado(<?php echo $horario['id']; ?>)"
                                                                title="Eliminar restricción">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                            <?php if (empty($horarios_deshabilitados_semanal)): ?>
                                            <tr>
                                                <td colspan="8" class="text-center text-muted">
                                                    <i class="fas fa-info-circle me-2"></i>
                                                    No hay horarios deshabilitados configurados.
                                                </td>
                                            </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Pestaña de Bloqueos Temporales -->
                    <div class="tab-pane fade" id="bloqueos-temporales" role="tabpanel" aria-labelledby="bloqueos-temporales-tab">
                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h5 class="mb-0">Gestión de Bloqueos Temporales</h5>
                                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#agregarBloqueoTemporalModal">
                                    <i class="fas fa-plus me-1"></i> Agregar Bloqueo
                                </button>
                            </div>
                            <div class="card-body">
                                <div class="table-responsive">
                                    <table class="table table-hover">
                                        <thead>
                                            <tr>
                                                <th>Espacio</th>
                                                <th>Fecha Inicio</th>
                                                <th>Fecha Fin</th>
                                                <th>Hora Inicio</th>
                                                <th>Hora Fin</th>
                                                <th>Motivo</th>
                                                <th>Estado</th>
                                                <th>Acciones</th>
                                            </tr>
                                        </thead>
                                        <tbody id="tabla-bloqueos-temporales-body">
                                            <?php foreach ($bloqueos_temporales as $bloqueo): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($bloqueo['espacio_nombre']); ?></td>
                                                <td><?php echo date('d/m/Y', strtotime($bloqueo['fecha_inicio'])); ?></td>
                                                <td><?php echo date('d/m/Y', strtotime($bloqueo['fecha_fin'])); ?></td>
                                                <td><?php echo date('H:i', strtotime($bloqueo['hora_inicio'])); ?></td>
                                                <td><?php echo date('H:i', strtotime($bloqueo['hora_fin'])); ?></td>
                                                <td><?php echo htmlspecialchars($bloqueo['motivo'] ?? 'Sin motivo especificado'); ?></td>
                                                <td>
                                                    <?php if ($bloqueo['activo']): ?>
                                                    <span class="badge bg-danger">Bloqueado</span>
                                                    <?php else: ?>
                                                    <span class="badge bg-secondary">Inactivo</span>
                                                    <?php endif; ?>
                                                </td>
                                                <td>
                                                    <div class="btn-group" role="group">
                                                        <button type="button" class="btn btn-sm btn-warning" 
                                                                onclick="toggleBloqueoTemporal(<?php echo $bloqueo['id']; ?>, 0)"
                                                                title="Desactivar bloqueo">
                                                            <i class="fas fa-unlock"></i>
                                                        </button>
                                                        <button type="button" class="btn btn-sm btn-danger" 
                                                                onclick="eliminarBloqueoTemporal(<?php echo $bloqueo['id']; ?>)"
                                                                title="Eliminar bloqueo">
                                                            <i class="fas fa-trash"></i>
                                                        </button>
                                                    </div>
                                                </td>
                                            </tr>
                                            <?php endforeach; ?>
                                            <?php if (empty($bloqueos_temporales)): ?>
                                            <tr>
                                                <td colspan="8" class="text-center text-muted">
                                                    <i class="fas fa-info-circle me-2"></i>
                                                    No hay bloqueos temporales configurados.
                                                </td>
                                            </tr>
                                            <?php endif; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Pestaña de Configuración de Anticipación -->
                    <div class="tab-pane fade" id="configuracion-anticipacion" role="tabpanel" aria-labelledby="configuracion-anticipacion-tab">
                        <div class="card">
                            <div class="card-header">
                                <h5 class="mb-0">Configuración de Tiempo Mínimo de Anticipación</h5>
                            </div>
                            <div class="card-body">
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="card">
                                            <div class="card-header">
                                                <h6 class="mb-0">Configuración Global</h6>
                                            </div>
                                            <div class="card-body">
                                                <form method="POST" id="form-configuracion-global">
                                                    <div class="mb-3">
                                                        <label for="tiempo_global" class="form-label">Tiempo mínimo global (horas)</label>
                                                        <input type="number" class="form-control" id="tiempo_global" name="tiempo_global" min="1" max="168" value="24">
                                                        <div class="form-text">Aplica a todos los espacios que no tengan configuración específica</div>
                                                    </div>
                                                    <button type="submit" name="actualizar_global" class="btn btn-primary">
                                                        <i class="fas fa-save me-1"></i> Guardar Global
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="card">
                                            <div class="card-header">
                                                <h6 class="mb-0">Configuración por Espacio</h6>
                                            </div>
                                            <div class="card-body">
                                                <form method="POST" id="form-configuracion-espacio">
                                                    <div class="mb-3">
                                                        <label for="espacio_config" class="form-label">Seleccionar Espacio</label>
                                                        <select class="form-select" id="espacio_config" name="espacio_id" required>
                                                            <option value="">Seleccione un espacio</option>
                                                            <?php foreach ($espacios as $espacio): ?>
                                                            <option value="<?php echo $espacio['id']; ?>"><?php echo htmlspecialchars($espacio['nombre']); ?></option>
                                                            <?php endforeach; ?>
                                                        </select>
                                                    </div>
                                                    <div class="mb-3">
                                                        <label for="tiempo_espacio" class="form-label">Tiempo mínimo (horas)</label>
                                                        <input type="number" class="form-control" id="tiempo_espacio" name="tiempo_espacio" min="1" max="168">
                                                    </div>
                                                    <button type="submit" name="actualizar_espacio" class="btn btn-success">
                                                        <i class="fas fa-save me-1"></i> Guardar Específico
                                                    </button>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                <div class="mt-4">
                                    <div class="card">
                                        <div class="card-header">
                                            <h6 class="mb-0">Configuraciones Actuales</h6>
                                        </div>
                                        <div class="card-body">
                                            <div class="table-responsive">
                                                <table class="table table-sm">
                                                    <thead>
                                                        <tr>
                                                            <th>Espacio</th>
                                                            <th>Tiempo Mínimo (horas)</th>
                                                            <th>Tipo</th>
                                                            <th>Acciones</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody id="tabla-configuracion-anticipacion">
                                                        <?php foreach ($configuracion_anticipacion as $config): ?>
                                                        <tr>
                                                            <td><?php echo htmlspecialchars($config['espacio_nombre']); ?></td>
                                                            <td><?php echo $config['tiempo_minimo_horas']; ?> horas</td>
                                                            <td><span class="badge bg-primary">Específico</span></td>
                                                            <td>
                                                                <button type="button" class="btn btn-sm btn-danger" 
                                                                        onclick="eliminarConfiguracionAnticipacion(<?php echo $config['id']; ?>)"
                                                                        title="Eliminar configuración específica">
                                                                    <i class="fas fa-trash"></i>
                                                                </button>
                                                            </td>
                                                        </tr>
                                                        <?php endforeach; ?>
                                                        <tr class="table-info">
                                                            <td><strong>Configuración Global</strong></td>
                                                            <td><strong><?php echo $configuracion_global_anticipacion; ?> horas</strong></td>
                                                            <td><span class="badge bg-info">Global</span></td>
                                                            <td>-</td>
                                                        </tr>
                                                        <?php if (empty($configuracion_anticipacion)): ?>
                                                        <tr>
                                                            <td colspan="4" class="text-center text-muted">
                                                                <i class="fas fa-info-circle me-2"></i>
                                                                Solo configuración global activa.
                                                            </td>
                                                        </tr>
                                                        <?php endif; ?>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                </div>
            </div>
        </div>



    <!-- Modal para ver detalles de reservación -->
    <div class="modal fade" id="detalleModal" tabindex="-1" aria-labelledby="detalleModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="detalleModalLabel">Detalles de la Reservación</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="detalle-reservacion">
                    <!-- Se llenará con JavaScript -->
                    <div class="text-center">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Cargando...</span>
                        </div>
                        <p class="mt-2">Cargando detalles...</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal para aprobar reservación -->
    <div class="modal fade" id="aprobarModal" tabindex="-1" aria-labelledby="aprobarModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="aprobarModalLabel">Aprobar Reservación</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <p>¿Estás seguro de que deseas aprobar esta reservación?</p>
                    <form method="POST" action="" id="form-aprobar">
                        <input type="hidden" name="reservacion_id" id="aprobar-reservacion-id">
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" form="form-aprobar" name="aprobar" class="btn btn-success">Aprobar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal para rechazar reservación -->
    <div class="modal fade" id="rechazarModal" tabindex="-1" aria-labelledby="rechazarModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="rechazarModalLabel">Rechazar Reservación</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form method="POST" action="" id="form-rechazar">
                        <input type="hidden" name="reservacion_id" id="rechazar-reservacion-id">
                        <div class="mb-3">
                            <label for="motivo_rechazo" class="form-label">Motivo del rechazo</label>
                            <textarea class="form-control" id="motivo_rechazo" name="motivo_rechazo" rows="3" required></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" form="form-rechazar" name="rechazar" class="btn btn-danger">Rechazar</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal para cancelar reservación -->
    <div class="modal fade" id="cancelarModal" tabindex="-1" aria-labelledby="cancelarModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="cancelarModalLabel">Cancelar Reservación</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <form method="POST" action="" id="form-cancelar">
                        <input type="hidden" name="reservacion_id" id="cancelar-reservacion-id">
                        <div class="mb-3">
                            <label for="motivo_cancelacion" class="form-label">Motivo de la cancelación</label>
                            <textarea class="form-control" id="motivo_cancelacion" name="motivo_cancelacion" rows="3" required></textarea>
                        </div>
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
                    <button type="submit" form="form-cancelar" name="cancelar" class="btn btn-danger">Cancelar Reservación</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal para restablecer horarios -->
    <div class="modal fade" id="resetHorariosModal" tabindex="-1" aria-labelledby="resetHorariosModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="resetHorariosModalLabel">Restablecer Horarios por Defecto</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <strong>¡Atención!</strong> Esta acción restablecerá todos los horarios a la configuración por defecto.
                    </div>
                    <p><strong>Configuración por defecto:</strong></p>
                    <ul>
                        <li>Días: Lunes a Viernes</li>
                        <li>Horarios: 09:00, 10:00, 11:00, 12:00, 13:00, 14:00, 15:00</li>
                        <li>Espacios: Todos los espacios disponibles</li>
                    </ul>
                    <p>¿Está seguro de que desea continuar?</p>
                    <form method="POST" action="" id="form-reset-horarios">
                        <input type="hidden" name="reset_horarios" value="1">
                    </form>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" form="form-reset-horarios" class="btn btn-warning">Restablecer Horarios</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Modal para agregar horario -->
    <div class="modal fade" id="agregarHorarioModal" tabindex="-1" aria-labelledby="agregarHorarioModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="agregarHorarioModalLabel">
                        <i class="fas fa-plus me-2"></i>Agregar Nuevo Horario
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" id="form-agregar-horario">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-12 mb-3">
                                <label for="espacio_id" class="form-label">Espacio <span class="text-danger">*</span></label>
                                <select class="form-select" id="espacio_id" name="espacio_id" required>
                                    <option value="">Seleccione un espacio</option>
                                    <?php foreach ($espacios as $espacio): ?>
                                    <option value="<?php echo $espacio['id']; ?>"><?php echo $espacio['nombre']; ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="hora_inicio" class="form-label">Hora de Inicio <span class="text-danger">*</span></label>
                                <select class="form-select" id="hora_inicio" name="hora_inicio" required>
                                    <option value="">Seleccione hora</option>
                                    <option value="09:00:00">09:00</option>
                                    <option value="10:00:00">10:00</option>
                                    <option value="11:00:00">11:00</option>
                                    <option value="12:00:00">12:00</option>
                                    <option value="13:00:00">13:00</option>
                                    <option value="14:00:00">14:00</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="hora_fin" class="form-label">Hora de Fin <span class="text-danger">*</span></label>
                                <select class="form-select" id="hora_fin" name="hora_fin" required>
                                    <option value="">Seleccione hora</option>
                                    <option value="10:00:00">10:00</option>
                                    <option value="11:00:00">11:00</option>
                                    <option value="12:00:00">12:00</option>
                                    <option value="13:00:00">13:00</option>
                                    <option value="14:00:00">14:00</option>
                                    <option value="15:00:00">15:00</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Días de la Semana <span class="text-danger">*</span></label>
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" value="1" id="lunes" name="dias_semana[]">
                                        <label class="form-check-label" for="lunes">Lunes</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" value="2" id="martes" name="dias_semana[]">
                                        <label class="form-check-label" for="martes">Martes</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" value="3" id="miercoles" name="dias_semana[]">
                                        <label class="form-check-label" for="miercoles">Miércoles</label>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" value="4" id="jueves" name="dias_semana[]">
                                        <label class="form-check-label" for="jueves">Jueves</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" value="5" id="viernes" name="dias_semana[]">
                                        <label class="form-check-label" for="viernes">Viernes</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" value="6" id="sabado" name="dias_semana[]">
                                        <label class="form-check-label" for="sabado">Sábado</label>
                                    </div>
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" value="7" id="domingo" name="dias_semana[]">
                                        <label class="form-check-label" for="domingo">Domingo</label>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Nota:</strong> Los horarios disponibles son de 09:00 a 15:00 horas.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            <i class="fas fa-times me-2"></i>Cancelar
                        </button>
                        <button type="submit" name="agregar_horario_disponible" class="btn btn-success">
                            <i class="fas fa-plus me-2"></i>Agregar Horario
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal para agregar horario deshabilitado -->
    <div class="modal fade" id="agregarHorarioDeshabilitadoModal" tabindex="-1" aria-labelledby="agregarHorarioDeshabilitadoModalLabel" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="agregarHorarioDeshabilitadoModalLabel">
                        <i class="fas fa-ban me-2"></i>Deshabilitar Horario por Día
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" id="form-agregar-horario-deshabilitado">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-12 mb-3">
                                <label for="espacio_id_deshabilitado" class="form-label">Espacio <span class="text-danger">*</span></label>
                                <select class="form-select" id="espacio_id_deshabilitado" name="espacio_id" required>
                                    <option value="">Seleccione un espacio</option>
                                    <?php foreach ($espacios as $espacio): ?>
                                    <option value="<?php echo $espacio['id']; ?>"><?php echo htmlspecialchars($espacio['nombre']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label for="dia_semana" class="form-label">Día de la Semana <span class="text-danger">*</span></label>
                                <select class="form-select" id="dia_semana" name="dia_semana" required>
                                    <option value="">Seleccione día</option>
                                    <option value="lunes">Lunes</option>
                                    <option value="martes">Martes</option>
                                    <option value="miercoles">Miércoles</option>
                                    <option value="jueves">Jueves</option>
                                    <option value="viernes">Viernes</option>
                                    <option value="sabado">Sábado</option>
                                    <option value="domingo">Domingo</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label for="hora_inicio_deshabilitado" class="form-label">Hora Inicio <span class="text-danger">*</span></label>
                                <select class="form-select" id="hora_inicio_deshabilitado" name="hora_inicio" required>
                                    <option value="">Seleccione hora</option>
                                    <option value="09:00:00">09:00</option>
                                    <option value="10:00:00">10:00</option>
                                    <option value="11:00:00">11:00</option>
                                    <option value="12:00:00">12:00</option>
                                    <option value="13:00:00">13:00</option>
                                    <option value="14:00:00">14:00</option>
                                    <option value="15:00:00">15:00</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label for="hora_fin_deshabilitado" class="form-label">Hora Fin <span class="text-danger">*</span></label>
                                <select class="form-select" id="hora_fin_deshabilitado" name="hora_fin" required>
                                    <option value="">Seleccione hora</option>
                                    <option value="10:00:00">10:00</option>
                                    <option value="11:00:00">11:00</option>
                                    <option value="12:00:00">12:00</option>
                                    <option value="13:00:00">13:00</option>
                                    <option value="14:00:00">14:00</option>
                                    <option value="15:00:00">15:00</option>
                                    <option value="16:00:00">16:00</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="motivo_deshabilitado" class="form-label">Motivo</label>
                            <textarea class="form-control" id="motivo_deshabilitado" name="motivo" rows="3" placeholder="Especifique el motivo de la deshabilitación (opcional)"></textarea>
                        </div>
                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle me-2"></i>
                            <strong>Atención:</strong> Esta restricción se aplicará todos los días de la semana seleccionados.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            <i class="fas fa-times me-2"></i>Cancelar
                        </button>
                        <button type="submit" name="agregar_horario_deshabilitado" class="btn btn-warning">
                            <i class="fas fa-ban me-2"></i>Deshabilitar Horario
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal para agregar bloqueo temporal -->
    <div class="modal fade" id="agregarBloqueoTemporalModal" tabindex="-1" aria-labelledby="agregarBloqueoTemporalModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="agregarBloqueoTemporalModalLabel">
                        <i class="fas fa-lock me-2"></i>Bloquear Horarios Temporalmente
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <form method="POST" id="form-agregar-bloqueo-temporal">
                    <div class="modal-body">
                        <div class="row">
                            <div class="col-12 mb-3">
                                <label for="espacio_id_bloqueo" class="form-label">Espacio <span class="text-danger">*</span></label>
                                <select class="form-select" id="espacio_id_bloqueo" name="espacio_id" required>
                                    <option value="">Seleccione un espacio</option>
                                    <?php foreach ($espacios as $espacio): ?>
                                    <option value="<?php echo $espacio['id']; ?>"><?php echo htmlspecialchars($espacio['nombre']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="fecha_inicio_bloqueo" class="form-label">Fecha Inicio <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" id="fecha_inicio_bloqueo" name="fecha_inicio" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="fecha_fin_bloqueo" class="form-label">Fecha Fin <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" id="fecha_fin_bloqueo" name="fecha_fin" required>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="hora_inicio_bloqueo" class="form-label">Hora Inicio <span class="text-danger">*</span></label>
                                <select class="form-select" id="hora_inicio_bloqueo" name="hora_inicio" required>
                                    <option value="">Seleccione hora</option>
                                    <option value="09:00:00">09:00</option>
                                    <option value="10:00:00">10:00</option>
                                    <option value="11:00:00">11:00</option>
                                    <option value="12:00:00">12:00</option>
                                    <option value="13:00:00">13:00</option>
                                    <option value="14:00:00">14:00</option>
                                    <option value="15:00:00">15:00</option>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="hora_fin_bloqueo" class="form-label">Hora Fin <span class="text-danger">*</span></label>
                                <select class="form-select" id="hora_fin_bloqueo" name="hora_fin" required>
                                    <option value="">Seleccione hora</option>
                                    <option value="10:00:00">10:00</option>
                                    <option value="11:00:00">11:00</option>
                                    <option value="12:00:00">12:00</option>
                                    <option value="13:00:00">13:00</option>
                                    <option value="14:00:00">14:00</option>
                                    <option value="15:00:00">15:00</option>
                                    <option value="16:00:00">16:00</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="motivo_bloqueo" class="form-label">Motivo del Bloqueo <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="motivo_bloqueo" name="motivo" rows="3" required placeholder="Especifique el motivo del bloqueo temporal"></textarea>
                        </div>
                        <div class="alert alert-info">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Información:</strong> Este bloqueo se aplicará durante el rango de fechas especificado.
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            <i class="fas fa-times me-2"></i>Cancelar
                        </button>
                        <button type="submit" name="agregar_bloqueo_temporal" class="btn btn-danger">
                            <i class="fas fa-lock me-2"></i>Crear Bloqueo
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Scripts externos -->
    <!-- jQuery - Necesario para FullCalendar -->
    <script src="https://cdn.jsdelivr.net/npm/jquery@3.6.0/dist/jquery.min.js"></script>
    <!-- Bootstrap JS - Necesario para componentes interactivos -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <!-- FullCalendar JS -->
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.10.0/main.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.10.0/locales/es.js"></script>
    
    <!-- Scripts personalizados -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {

            
            // Sistema de notificaciones mejorado
            function mostrarNotificacion(titulo, mensaje, tipo = 'success') {
                // Crear contenedor de notificación si no existe
                let contenedorNotificaciones = document.getElementById('contenedor-notificaciones');
                if (!contenedorNotificaciones) {
                    contenedorNotificaciones = document.createElement('div');
                    contenedorNotificaciones.id = 'contenedor-notificaciones';
                    contenedorNotificaciones.style.cssText = `
                        position: fixed;
                        top: 20px;
                        right: 20px;
                        z-index: 9999;
                        max-width: 350px;
                    `;
                    document.body.appendChild(contenedorNotificaciones);
                }
                
                // Crear notificación
                const notificacion = document.createElement('div');
                const iconos = {
                    success: 'fas fa-check-circle',
                    info: 'fas fa-info-circle',
                    warning: 'fas fa-exclamation-triangle',
                    error: 'fas fa-times-circle'
                };
                const colores = {
                    success: 'alert-success',
                    info: 'alert-info',
                    warning: 'alert-warning',
                    error: 'alert-danger'
                };
                
                notificacion.className = `alert ${colores[tipo]} alert-dismissible fade show shadow-lg`;
                notificacion.innerHTML = `
                    <div class="d-flex align-items-center">
                        <i class="${iconos[tipo]} me-2"></i>
                        <div>
                            <strong>${titulo}</strong><br>
                            <small>${mensaje}</small>
                        </div>
                        <button type="button" class="btn-close ms-auto" data-bs-dismiss="alert"></button>
                    </div>
                `;
                
                contenedorNotificaciones.appendChild(notificacion);
                
                // Auto-remover después de 5 segundos
                setTimeout(() => {
                    if (notificacion.parentNode) {
                        notificacion.remove();
                    }
                }, 5000);
            }
            

            
            // Funcionalidad del botón Imprimir
            const btnImprimir = document.getElementById('btnImprimir');
            if (btnImprimir) {
                btnImprimir.addEventListener('click', function() {
                    mostrarNotificacion('Preparando Impresión', 'Se abrirá el diálogo de impresión en breve...', 'info');
                    
                    setTimeout(function() {
                        window.print();
                    }, 1000);
                });
            }
            
            // Función para detectar la pestaña activa
            function obtenerPestanaActiva() {
                const pestanaActiva = document.querySelector('.nav-tabs .nav-link.active');
                if (pestanaActiva) {
                    const href = pestanaActiva.getAttribute('href');
                    if (href === '#pendientes') return 'pendientes';
                    if (href === '#aprobadas') return 'aprobadas';
                    if (href === '#calendario') return 'todas'; // El calendario muestra todas
                    if (href === '#horarios') return 'todas'; // Los horarios no son reservaciones
                }
                return 'todas';
            }
            

            
            // Activar la pestaña correspondiente según el hash de la URL
            if (window.location.hash) {
                const hash = window.location.hash.substring(1);
                const tabElement = document.getElementById(hash + '-tab');
                if (tabElement) {
                    const tab = new bootstrap.Tab(tabElement);
                    tab.show();
                }
            }
            
            // Variable global para el calendario
            var calendar = null;
            
            // Función para inicializar el calendario
            function initCalendar() {
                var calendarEl = document.getElementById('calendario-admin');
                 
                 if (!calendarEl) {
                     console.error('No se encontró el elemento calendario-admin');
                     return;
                 }
                 
                 // Si el calendario ya existe, no lo reinicializar
                 if (calendar) {
                     calendar.render();
                     return;
                 }
                
                calendar = new FullCalendar.Calendar(calendarEl, {
                locale: 'es',
                initialView: 'dayGridMonth',
                headerToolbar: {
                    left: 'prev,next today',
                    center: 'title',
                    right: 'dayGridMonth,timeGridWeek,timeGridDay'
                },
                buttonText: {
                    today: 'Hoy',
                    month: 'Mes',
                    week: 'Semana',
                    day: 'Día'
                },
                firstDay: 1, // Lunes como primer día de la semana
                slotMinTime: '09:00:00',
                slotMaxTime: '15:00:00',
                allDaySlot: false,
                height: 'auto',
                timeZone: 'America/Mexico_City',
                eventTimeFormat: {
                    hour: '2-digit',
                    minute: '2-digit',
                    hour12: false
                },
                events: function(info, successCallback, failureCallback) {
                    // Obtener eventos del servidor según el espacio seleccionado
                    var espacio_id = document.getElementById('espacio-calendario').value;
                    var url = 'get_eventos.php?start=' + info.startStr + '&end=' + info.endStr;
                    
                    if (espacio_id) {
                        url += '&espacio_id=' + espacio_id;
                    }
                    
                    fetch(url)
                         .then(response => response.json())
                         .then(data => {
                             successCallback(data);
                         })
                        .catch(error => {
                            console.error('Error al cargar eventos:', error);
                            failureCallback(error);
                        });
                },
                eventClick: function(info) {
                    // Mostrar detalles de la reservación al hacer clic en un evento
                    var id = info.event.id;
                    
                    // Si es un horario no disponible (prefijo 'nd-')
                    if (id.startsWith('nd-')) {
                        alert('Horario no disponible: ' + info.event.title);
                        return;
                    }
                    
                    // Abrir modal de detalles
                    var detalleModal = new bootstrap.Modal(document.getElementById('detalleModal'));
                    detalleModal.show();
                    
                    // Cargar detalles de la reservación
                    fetch('get_reservacion.php?id=' + id)
                        .then(response => response.json())
                        .then(data => {
                            if (data.success) {
                                mostrarDetallesReservacion(data.reservacion);
                            } else {
                                document.getElementById('detalle-reservacion').innerHTML = '<div class="alert alert-danger">Error al cargar los detalles de la reservación: ' + data.message + '</div>';
                            }
                        })
                        .catch(error => {
                            console.error('Error al cargar detalles de la reservación:', error);
                            document.getElementById('detalle-reservacion').innerHTML = '<div class="alert alert-danger">Error al cargar los detalles de la reservación</div>';
                        });
                }
            });
            
            calendar.render();
            
            // Actualizar calendario al cambiar el espacio seleccionado
            document.getElementById('espacio-calendario').addEventListener('change', function() {
                calendar.refetchEvents();
            });
            }
            
            // Inicializar el calendario inmediatamente
            initCalendar();
            
            // También inicializar cuando se active la pestaña del calendario
            document.getElementById('calendario-tab').addEventListener('shown.bs.tab', function() {
                // Pequeño delay para asegurar que el DOM esté listo
                setTimeout(function() {
                    initCalendar();
                }, 100);
            });
            
            // Configurar modales
            var detalleModal = document.getElementById('detalleModal');
            detalleModal.addEventListener('show.bs.modal', function(event) {
                var button = event.relatedTarget;
                if (button) {
                    var reservacionId = button.getAttribute('data-reservacion-id');
                    cargarDetallesReservacion(reservacionId);
                }
            });
            
            var aprobarModal = document.getElementById('aprobarModal');
            aprobarModal.addEventListener('show.bs.modal', function(event) {
                var button = event.relatedTarget;
                var reservacionId = button.getAttribute('data-reservacion-id');
                document.getElementById('aprobar-reservacion-id').value = reservacionId;
            });
            
            var rechazarModal = document.getElementById('rechazarModal');
            rechazarModal.addEventListener('show.bs.modal', function(event) {
                var button = event.relatedTarget;
                var reservacionId = button.getAttribute('data-reservacion-id');
                document.getElementById('rechazar-reservacion-id').value = reservacionId;
            });
            
            var cancelarModal = document.getElementById('cancelarModal');
            cancelarModal.addEventListener('show.bs.modal', function(event) {
                var button = event.relatedTarget;
                var reservacionId = button.getAttribute('data-reservacion-id');
                document.getElementById('cancelar-reservacion-id').value = reservacionId;
            });
            
            // Función para cargar detalles de una reservación
            function cargarDetallesReservacion(reservacionId) {
                document.getElementById('detalle-reservacion').innerHTML = `
                    <div class="text-center">
                        <div class="spinner-border text-primary" role="status">
                            <span class="visually-hidden">Cargando...</span>
                        </div>
                        <p class="mt-2">Cargando detalles...</p>
                    </div>
                `;
                
                fetch('get_reservacion.php?id=' + reservacionId)
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            mostrarDetallesReservacion(data.reservacion);
                        } else {
                            document.getElementById('detalle-reservacion').innerHTML = '<div class="alert alert-danger">Error al cargar los detalles de la reservación: ' + data.message + '</div>';
                        }
                    })
                    .catch(error => {
                        console.error('Error al cargar detalles de la reservación:', error);
                        document.getElementById('detalle-reservacion').innerHTML = '<div class="alert alert-danger">Error al cargar los detalles de la reservación</div>';
                    });
            }
            
            // Función para mostrar los detalles de una reservación en el modal
            function mostrarDetallesReservacion(reservacion) {
                // Formatear fecha y hora para mostrar
                var fechaInicio = new Date(reservacion.fecha_inicio + 'T' + reservacion.hora_inicio);
                var fechaFin = new Date(reservacion.fecha_fin + 'T' + reservacion.hora_fin);
                
                var options = { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' };
                var fechaFormateada = fechaInicio.toLocaleDateString('es-MX', options);
                
                var horaInicio = fechaInicio.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
                var horaFin = fechaFin.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
                
                // Determinar el color del estado
                var estadoClass = '';
                switch(reservacion.estado) {
                    case 'pendiente':
                        estadoClass = 'bg-warning';
                        break;
                    case 'aprobada':
                        estadoClass = 'bg-success';
                        break;
                    case 'rechazada':
                        estadoClass = 'bg-danger';
                        break;
                    case 'cancelada':
                        estadoClass = 'bg-secondary';
                        break;
                    default:
                        estadoClass = 'bg-info';
                }
                
                // Construir el HTML con los detalles
                var html = `
                    <div class="card mb-3">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0">Detalles de la Reservación</h5>
                        </div>
                        <div class="card-body">
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <h6 class="fw-bold">Espacio:</h6>
                                    <p>${reservacion.nombre_espacio}</p>
                                </div>
                                <div class="col-md-6">
                                    <h6 class="fw-bold">Ubicación:</h6>
                                    <p>${reservacion.ubicacion}</p>
                                </div>
                            </div>
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <h6 class="fw-bold">Capacidad:</h6>
                                    <p>${reservacion.capacidad} personas</p>
                                </div>
                                <div class="col-md-6">
                                    <h6 class="fw-bold">Estado:</h6>
                                    <span class="badge ${estadoClass}">${reservacion.estado.toUpperCase()}</span>
                                </div>
                            </div>
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <h6 class="fw-bold">Fecha:</h6>
                                    <p>${fechaFormateada}</p>
                                </div>
                                <div class="col-md-6">
                                    <h6 class="fw-bold">Horario:</h6>
                                    <p>${horaInicio} - ${horaFin}</p>
                                </div>
                            </div>
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <h6 class="fw-bold">Solicitante:</h6>
                                    <p>${reservacion.nombre} ${reservacion.apellidos}</p>
                                </div>
                                <div class="col-md-6">
                                    <h6 class="fw-bold">Correo:</h6>
                                    <p>${reservacion.correo}</p>
                                </div>
                            </div>
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <h6 class="fw-bold">Teléfono:</h6>
                                    <p>${reservacion.telefono}</p>
                                </div>
                                <div class="col-md-6">
                                    <h6 class="fw-bold">Asistentes:</h6>
                                    <p>${reservacion.num_asistentes}</p>
                                </div>
                            </div>
                            <div class="row mb-3">
                                <div class="col-12">
                                    <h6 class="fw-bold">Objetivo de la actividad:</h6>
                                    <p>${reservacion.objetivo}</p>
                                </div>
                            </div>`;
                
                // Mostrar motivo de rechazo o cancelación si existe
                if (reservacion.motivo_rechazo) {
                    html += `
                            <div class="row mb-3">
                                <div class="col-12">
                                    <h6 class="fw-bold">Motivo de rechazo:</h6>
                                    <p class="text-danger">${reservacion.motivo_rechazo}</p>
                                </div>
                            </div>`;
                }
                
                if (reservacion.motivo_cancelacion) {
                    html += `
                            <div class="row mb-3">
                                <div class="col-12">
                                    <h6 class="fw-bold">Motivo de cancelación:</h6>
                                    <p class="text-secondary">${reservacion.motivo_cancelacion}</p>
                                </div>
                            </div>`;
                }
                
                // Cerrar divs
                html += `
                        </div>
                    </div>`;
                
                // Agregar botones de acción según el estado
                if (reservacion.estado === 'pendiente') {
                    html += `
                    <div class="d-flex justify-content-end gap-2">
                        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#aprobarModal" data-reservacion-id="${reservacion.id}">
                            <i class="fas fa-check-circle me-1"></i> Aprobar
                        </button>
                        <button type="button" class="btn btn-danger" data-bs-toggle="modal" data-bs-target="#rechazarModal" data-reservacion-id="${reservacion.id}">
                            <i class="fas fa-times-circle me-1"></i> Rechazar
                        </button>
                    </div>`;
                } else if (reservacion.estado === 'aprobada') {
                    html += `
                    <div class="d-flex justify-content-end">
                        <button type="button" class="btn btn-secondary" data-bs-toggle="modal" data-bs-target="#cancelarModal" data-reservacion-id="${reservacion.id}">
                            <i class="fas fa-ban me-1"></i> Cancelar
                        </button>
                    </div>`;
                }
                
                // Actualizar el contenido del modal
                document.getElementById('detalle-reservacion').innerHTML = html;
            }
            
            // Validación del formulario de agregar horario disponible
            document.getElementById('agregarHorarioModal').addEventListener('submit', function(e) {
                var checkboxes = document.querySelectorAll('input[name="dias_semana[]"]');
                var checked = false;
                
                for (var i = 0; i < checkboxes.length; i++) {
                    if (checkboxes[i].checked) {
                        checked = true;
                        break;
                    }
                }
                
                if (!checked) {
                    e.preventDefault();
                    alert('Por favor, selecciona al menos un día de la semana.');
                    return false;
                }
            });
            
            // Funciones para la pestaña de horarios
            function cargarHorarios() {
                const espacioId = document.getElementById('filtro-espacio-horarios').value;
                const estado = document.getElementById('filtro-estado-horarios').value;
                
                let url = 'get_horarios_disponibles.php';
                const params = new URLSearchParams();
                
                if (espacioId) params.append('espacio_id', espacioId);
                if (estado !== '') params.append('activo', estado);
                
                if (params.toString()) {
                    url += '?' + params.toString();
                }
                
                fetch(url)
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            mostrarHorarios(data.horarios);
                        } else {
                            document.getElementById('tabla-horarios-body').innerHTML = 
                                '<tr><td colspan="7" class="text-center text-danger">Error al cargar horarios: ' + data.message + '</td></tr>';
                        }
                    })
                    .catch(error => {
                        console.error('Error al cargar horarios:', error);
                        document.getElementById('tabla-horarios-body').innerHTML = 
                            '<tr><td colspan="7" class="text-center text-danger">Error al cargar horarios</td></tr>';
                    });
            }
            
            function mostrarHorarios(horarios) {
                const tbody = document.getElementById('tabla-horarios-body');
                
                if (horarios.length === 0) {
                    tbody.innerHTML = '<tr><td colspan="7" class="text-center text-muted">No se encontraron horarios</td></tr>';
                    return;
                }
                
                let html = '';
                horarios.forEach(horario => {
                    const estadoClass = horario.activo == 1 ? 'success' : 'danger';
                    const estadoTexto = horario.activo == 1 ? 'Activo' : 'Inactivo';
                    const estadoIcon = horario.activo == 1 ? 'check-circle' : 'times-circle';
                    
                    html += `
                        <tr>
                            <td><strong>${horario.espacio_nombre}</strong></td>
                            <td>${horario.hora_inicio.substring(0, 5)}</td>
                            <td>${horario.hora_fin.substring(0, 5)}</td>
                            <td>
                                <span class="badge bg-secondary">${horario.dias_semana.replace(/,/g, ', ')}</span>
                            </td>
                            <td>
                                <span class="badge bg-${estadoClass}">
                                    <i class="fas fa-${estadoIcon} me-1"></i>${estadoTexto}
                                </span>
                            </td>
                            <td>${new Date(horario.fecha_creacion).toLocaleDateString('es-MX')}</td>
                            <td>
                                <div class="btn-group" role="group">
                                    <button type="button" class="btn btn-sm btn-${horario.activo == 1 ? 'warning' : 'success'}" 
                                            onclick="toggleHorario(${horario.id}, ${horario.activo == 1 ? 0 : 1})"
                                            title="${horario.activo == 1 ? 'Desactivar' : 'Activar'} horario">
                                        <i class="fas fa-${horario.activo == 1 ? 'pause' : 'play'}"></i>
                                    </button>
                                    <button type="button" class="btn btn-sm btn-danger" 
                                            onclick="eliminarHorario(${horario.id})"
                                            title="Eliminar horario">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    `;
                });
                
                tbody.innerHTML = html;
            }
            
            // Event listeners para la pestaña de horarios
            document.getElementById('horarios-tab').addEventListener('shown.bs.tab', function() {
                cargarHorarios();
            });
            
            document.getElementById('filtro-espacio-horarios').addEventListener('change', cargarHorarios);
            document.getElementById('filtro-estado-horarios').addEventListener('change', cargarHorarios);
            
            // Inicializar tooltips
            var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'));
            var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
                return new bootstrap.Tooltip(tooltipTriggerEl);
            });
            
            // Animaciones suaves para las tarjetas de estadísticas
            const statsCards = document.querySelectorAll('.card.border-0.shadow-sm');
            statsCards.forEach((card, index) => {
                card.style.opacity = '0';
                card.style.transform = 'translateY(20px)';
                
                setTimeout(() => {
                    card.style.transition = 'all 0.5s ease';
                    card.style.opacity = '1';
                    card.style.transform = 'translateY(0)';
                }, index * 100);
            });
            
            // Efecto hover mejorado para las filas de la tabla
            const tableRows = document.querySelectorAll('tbody tr');
            tableRows.forEach(row => {
                row.addEventListener('mouseenter', function() {
                    this.style.transform = 'scale(1.01)';
                    this.style.transition = 'transform 0.2s ease';
                    this.style.boxShadow = '0 4px 8px rgba(0,0,0,0.1)';
                });
                
                row.addEventListener('mouseleave', function() {
                    this.style.transform = 'scale(1)';
                    this.style.boxShadow = 'none';
                });
            });
            
            // Confirmación mejorada para crear horarios por defecto
            const createDefaultBtn = document.querySelector('button[name="crear_horarios_defecto"]');
            if (createDefaultBtn) {
                createDefaultBtn.addEventListener('click', function(e) {
                    e.preventDefault();
                    
                    const confirmModal = document.createElement('div');
                    confirmModal.innerHTML = `
                        <div class="modal fade" id="confirmDefaultModal" tabindex="-1">
                            <div class="modal-dialog modal-dialog-centered">
                                <div class="modal-content">
                                    <div class="modal-header bg-success text-white">
                                        <h5 class="modal-title">
                                            <i class="fas fa-magic me-2"></i>Crear Horarios Por Defecto
                                        </h5>
                                        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                    </div>
                                    <div class="modal-body">
                                        <div class="text-center mb-3">
                                            <i class="fas fa-clock display-4 text-success mb-3"></i>
                                            <h6>Se crearán horarios estándar para todas las aulas:</h6>
                                        </div>
                                        <div class="row">
                                            <div class="col-md-6">
                                                <div class="card bg-light">
                                                    <div class="card-body text-center">
                                                        <h6 class="text-success">📅 Días</h6>
                                                        <p class="mb-0">Lunes a Viernes</p>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-6">
                                                <div class="card bg-light">
                                                    <div class="card-body text-center">
                                                        <h6 class="text-primary">⏰ Horarios</h6>
                                                        <small>
                                                            09:00<br>
                                                            10:00<br>
                                                            11:00<br>
                                                            12:00<br>
                                                            13:00<br>
                                                            14:00<br>
                                                            15:00
                                                        </small>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="alert alert-info mt-3">
                                            <i class="fas fa-info-circle me-2"></i>
                                            <strong>Nota:</strong> Solo se crearán horarios para aulas que no tengan estos horarios configurados.
                                        </div>
                                    </div>
                                    <div class="modal-footer">
                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                                            <i class="fas fa-times me-2"></i>Cancelar
                                        </button>
                                        <button type="button" class="btn btn-success" id="confirmCreateDefault">
                                            <i class="fas fa-magic me-2"></i>Crear Horarios
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    `;
                    
                    document.body.appendChild(confirmModal);
                    const modal = new bootstrap.Modal(document.getElementById('confirmDefaultModal'));
                    modal.show();
                    
                    document.getElementById('confirmCreateDefault').addEventListener('click', function() {
                        // Crear un formulario temporal y enviarlo
                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.innerHTML = '<input type="hidden" name="crear_horarios_defecto" value="1">';
                        document.body.appendChild(form);
                        form.submit();
                    });
                    
                    // Limpiar el modal cuando se cierre
                    document.getElementById('confirmDefaultModal').addEventListener('hidden.bs.modal', function() {
                        document.body.removeChild(confirmModal);
                    });
                });
            }
        });
        
        // Funciones globales para los botones de acción de horarios
        function toggleHorario(horarioId, nuevoEstado) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="horario_id" value="${horarioId}">
                <input type="hidden" name="toggle_horario_disponible" value="1">
                <input type="hidden" name="activo" value="${nuevoEstado}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
        
        function eliminarHorario(horarioId) {
            if (confirm('¿Está seguro de que desea eliminar este horario? Esta acción no se puede deshacer.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="horario_id" value="${horarioId}">
                    <input type="hidden" name="eliminar_horario_disponible" value="1">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        // Funciones para horarios deshabilitados
        function toggleHorarioDeshabilitado(horarioId, nuevoEstado) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="horario_id" value="${horarioId}">
                <input type="hidden" name="toggle_horario_deshabilitado" value="1">
                <input type="hidden" name="activo" value="${nuevoEstado}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
        
        function eliminarHorarioDeshabilitado(horarioId) {
            if (confirm('¿Está seguro de que desea eliminar esta restricción? Esta acción no se puede deshacer.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="horario_id" value="${horarioId}">
                    <input type="hidden" name="eliminar_horario_deshabilitado" value="1">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        // Funciones para bloqueos temporales
        function toggleBloqueoTemporal(bloqueoId, nuevoEstado) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="bloqueo_id" value="${bloqueoId}">
                <input type="hidden" name="toggle_bloqueo_temporal" value="1">
                <input type="hidden" name="activo" value="${nuevoEstado}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
        
        function eliminarBloqueoTemporal(bloqueoId) {
            if (confirm('¿Está seguro de que desea eliminar este bloqueo temporal? Esta acción no se puede deshacer.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="bloqueo_id" value="${bloqueoId}">
                    <input type="hidden" name="eliminar_bloqueo_temporal" value="1">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        // Función para eliminar configuración de anticipación
        function eliminarConfiguracionAnticipacion(configId) {
            if (confirm('¿Está seguro de que desea eliminar esta configuración específica? Se aplicará la configuración global.')) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="config_id" value="${configId}">
                    <input type="hidden" name="eliminar_configuracion_anticipacion" value="1">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }
        
        // Validación de formularios
        document.addEventListener('DOMContentLoaded', function() {
            // Validar formulario de horario deshabilitado
            const formHorarioDeshabilitado = document.getElementById('agregarHorarioDeshabilitadoModal');
            if (formHorarioDeshabilitado) {
                formHorarioDeshabilitado.addEventListener('submit', function(e) {
                    const horaInicio = document.querySelector('#agregarHorarioDeshabilitadoModal input[name="hora_inicio"]').value;
                    const horaFin = document.querySelector('#agregarHorarioDeshabilitadoModal input[name="hora_fin"]').value;
                    
                    if (horaInicio && horaFin && horaInicio >= horaFin) {
                        e.preventDefault();
                        alert('La hora de fin debe ser posterior a la hora de inicio.');
                        return false;
                    }
                });
            }
            
            // Validar formulario de bloqueo temporal
            const formBloqueoTemporal = document.getElementById('agregarBloqueoTemporalModal');
            if (formBloqueoTemporal) {
                formBloqueoTemporal.addEventListener('submit', function(e) {
                    const fechaInicio = document.querySelector('#agregarBloqueoTemporalModal input[name="fecha_inicio"]').value;
                    const fechaFin = document.querySelector('#agregarBloqueoTemporalModal input[name="fecha_fin"]').value;
                    const horaInicio = document.querySelector('#agregarBloqueoTemporalModal input[name="hora_inicio"]').value;
                    const horaFin = document.querySelector('#agregarBloqueoTemporalModal input[name="hora_fin"]').value;
                    
                    if (fechaInicio && fechaFin && fechaInicio > fechaFin) {
                        e.preventDefault();
                        alert('La fecha de fin debe ser posterior o igual a la fecha de inicio.');
                        return false;
                    }
                    
                    if (horaInicio && horaFin && horaInicio >= horaFin) {
                        e.preventDefault();
                        alert('La hora de fin debe ser posterior a la hora de inicio.');
                        return false;
                    }
                });
            }
            
            // Validar configuración de anticipación
            const formGlobal = document.querySelector('form[action=""] input[name="actualizar_global"]');
            if (formGlobal) {
                formGlobal.closest('form').addEventListener('submit', function(e) {
                    const tiempoGlobal = document.querySelector('input[name="tiempo_global"]').value;
                    if (tiempoGlobal && (tiempoGlobal < 1 || tiempoGlobal > 168)) {
                        e.preventDefault();
                        alert('El tiempo debe estar entre 1 y 168 horas.');
                        return false;
                    }
                });
            }
            
            const formEspacio = document.querySelector('form[action=""] input[name="actualizar_espacio"]');
            if (formEspacio) {
                formEspacio.closest('form').addEventListener('submit', function(e) {
                    const tiempoEspacio = document.querySelector('input[name="tiempo_espacio"]').value;
                    if (tiempoEspacio && (tiempoEspacio < 1 || tiempoEspacio > 168)) {
                        e.preventDefault();
                        alert('El tiempo debe estar entre 1 y 168 horas.');
                        return false;
                    }
                });
            }
        });
    </script>
            </main>
        </div>
    </div>
</body>
</html>