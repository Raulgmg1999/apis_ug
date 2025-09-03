<?php
/**
 * Exportación de Reservaciones a CSV - Ecosistema VIDA UG
 * 
 * Este archivo permite exportar todas las reservaciones del sistema en formato CSV
 * para análisis y reportes administrativos.
 *
 * @author Ecosistema VIDA UG
 * @version 1.0
 * @package Sistema de Reservaciones
 */

// Verificar sesión y permisos
require_once '../config/session_config.php';
session_start();
require_once '../config/database.php';
require_once 'includes/permisos.php';
require_once 'includes/session_validator.php';

// Aplicar validación de sesión segura
validar_sesion_segura();

// Verificar que el usuario esté logueado y sea administrador
if (!isset($_SESSION['usuario_id']) || $_SESSION['usuario_tipo'] !== 'admin') {
    header('HTTP/1.1 403 Forbidden');
    exit('Acceso denegado');
}

// Verificar permisos de administrador
if (!isset($_SESSION['usuario_nivel']) || $_SESSION['usuario_nivel'] < 2) {
    header('HTTP/1.1 403 Forbidden');
    exit('Permisos insuficientes');
}

// Verificar permisos específicos para exportar reservaciones
$admin_id = $_SESSION['usuario_id'];
try {
    if (!tienePermiso($conn, $admin_id, 'gestionar_reservaciones') && !esSuperAdmin($conn, $admin_id)) {
        header('HTTP/1.1 403 Forbidden');
        exit('Sin permisos para exportar reservaciones');
    }
} catch (Exception $e) {
    error_log("[EXPORTAR_RESERVACIONES_CSV] Error verificando permisos: " . $e->getMessage());
    header('HTTP/1.1 403 Forbidden');
    exit('Error de permisos');
}

try {
    // Función para obtener reservaciones con filtros
    function obtenerReservaciones($conn, $filtro = 'todas') {
        $whereClause = '';
        
        // Aplicar filtros según la selección
        switch ($filtro) {
            case 'pendientes':
                $whereClause = "WHERE r.estado = 'pendiente'";
                break;
            case 'aprobadas':
                $whereClause = "WHERE r.estado = 'aprobada'";
                break;
            case 'rechazadas':
                $whereClause = "WHERE r.estado = 'rechazada'";
                break;
            case 'canceladas':
                $whereClause = "WHERE r.estado = 'cancelada'";
                break;
            case 'todas':
            default:
                $whereClause = '';
                break;
        }
        
        $query = "
            SELECT 
                r.id,
                r.fecha_inicio,
                r.fecha_fin,
                r.objetivo as proposito,
                r.estado,
                r.fecha_solicitud as fecha_creacion,
                r.fecha_actualizacion,
                e.nombre as espacio_nombre,
                e.ubicacion as espacio_ubicacion,
                e.capacidad as espacio_capacidad,
                CASE 
                    WHEN r.usuario_interno_id IS NOT NULL THEN 'Institucional'
                    ELSE 'Externo'
                END as tipo_usuario,
                CASE 
                    WHEN r.usuario_interno_id IS NOT NULL THEN 
                        CONCAT(ui.nombre, ' ', ui.apellidos)
                    ELSE 
                        CONCAT(ue.nombre, ' ', ue.apellidos)
                END as usuario_nombre,
                CASE 
                    WHEN r.usuario_interno_id IS NOT NULL THEN ui.email
                    ELSE ue.email
                END as usuario_email,
                CASE 
                    WHEN r.usuario_interno_id IS NOT NULL THEN ui.codigo_universitario
                    ELSE NULL
                END as codigo_universitario,
                CASE 
                    WHEN r.usuario_interno_id IS NOT NULL THEN ui.division
                    ELSE 'Organización Externa'
                END as dependencia_organizacion,
                a.nombre as admin_nombre
            FROM reservaciones r
            JOIN espacios e ON r.espacio_id = e.id
            LEFT JOIN usuarios_internos ui ON r.usuario_interno_id = ui.id
            LEFT JOIN usuarios_externos ue ON r.usuario_externo_id = ue.id
            LEFT JOIN administradores a ON r.admin_id = a.id
            $whereClause
            ORDER BY r.fecha_creacion DESC
        ";
        
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if (!$result) {
            throw new Exception('Error al obtener las reservaciones: ' . $conn->error);
        }
        
        return $result->fetch_all(MYSQLI_ASSOC);
    }
    
    // Función para obtener estadísticas de reservaciones
    function obtenerEstadisticasReservaciones($conn) {
        $estadisticas = [
            'total_reservaciones' => 0,
            'reservaciones_pendientes' => 0,
            'reservaciones_aprobadas' => 0,
            'reservaciones_rechazadas' => 0,
            'reservaciones_canceladas' => 0
        ];
        
        $query = "SELECT COUNT(*) as total, estado FROM reservaciones GROUP BY estado";
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $result = $stmt->get_result();
        
        if ($result) {
            while ($row = $result->fetch_assoc()) {
                $estadisticas['total_reservaciones'] += $row['total'];
                
                switch ($row['estado']) {
                    case 'pendiente':
                        $estadisticas['reservaciones_pendientes'] = $row['total'];
                        break;
                    case 'aprobada':
                        $estadisticas['reservaciones_aprobadas'] = $row['total'];
                        break;
                    case 'rechazada':
                        $estadisticas['reservaciones_rechazadas'] = $row['total'];
                        break;
                    case 'cancelada':
                        $estadisticas['reservaciones_canceladas'] = $row['total'];
                        break;
                }
            }
        }
        
        return $estadisticas;
    }
    
    // Función para sanitizar datos CSV
    function sanitizarCSV($valor) {
        if ($valor === null || $valor === '') {
            return '';
        }
        
        // Convertir a string y limpiar
        $valor = (string) $valor;
        $valor = trim($valor);
        
        // Escapar comillas dobles
        $valor = str_replace('"', '""', $valor);
        
        // Si contiene caracteres especiales, envolver en comillas
        if (strpos($valor, ',') !== false || strpos($valor, '"') !== false || strpos($valor, "\n") !== false) {
            $valor = '"' . $valor . '"';
        }
        
        return $valor;
    }
    
    // Obtener filtro desde parámetros POST
    $filtro = isset($_POST['filtro_exportacion']) ? $_POST['filtro_exportacion'] : 'todas';
    
    // Validar filtro
    $filtros_validos = ['todas', 'pendientes', 'aprobadas', 'rechazadas', 'canceladas'];
    if (!in_array($filtro, $filtros_validos)) {
        $filtro = 'todas';
    }
    
    // Obtener datos
    $reservaciones = obtenerReservaciones($conn, $filtro);
    $estadisticas = obtenerEstadisticasReservaciones($conn);
    
    // Configurar encabezados para descarga CSV
    $timestamp = date('Y-m-d_H-i-s');
    $filtro_nombre = ($filtro === 'todas') ? 'todas' : $filtro;
    $filename = "reservaciones_{$filtro_nombre}_{$timestamp}.csv";
    
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-cache, must-revalidate');
    header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');
    
    // Agregar BOM para UTF-8
    echo "\xEF\xBB\xBF";
    
    // Crear contenido CSV
    $output = fopen('php://output', 'w');
    
    if (!$output) {
        throw new Exception('No se pudo crear el archivo CSV');
    }
    
    // Encabezado del reporte
    $titulo_filtro = ($filtro === 'todas') ? 'TODAS LAS RESERVACIONES' : 'RESERVACIONES ' . strtoupper($filtro);
    fputcsv($output, [$titulo_filtro . ' - ECOSISTEMA VIDA UG'], ';');
    fputcsv($output, ['Fecha de generación: ' . date('d/m/Y H:i:s')], ';');
    fputcsv($output, ['Filtro aplicado: ' . ucfirst($filtro_nombre)], ';');
    fputcsv($output, [''], ';'); // Línea vacía
    
    // Estadísticas generales
    fputcsv($output, ['ESTADÍSTICAS GENERALES'], ';');
    fputcsv($output, ['Métrica', 'Cantidad'], ';');
    fputcsv($output, ['Total de Reservaciones', $estadisticas['total_reservaciones']], ';');
    fputcsv($output, ['Reservaciones Pendientes', $estadisticas['reservaciones_pendientes']], ';');
    fputcsv($output, ['Reservaciones Aprobadas', $estadisticas['reservaciones_aprobadas']], ';');
    fputcsv($output, ['Reservaciones Rechazadas', $estadisticas['reservaciones_rechazadas']], ';');
    fputcsv($output, ['Reservaciones Canceladas', $estadisticas['reservaciones_canceladas']], ';');
    fputcsv($output, [''], ';'); // Línea vacía
    
    // Encabezados de las columnas de datos
    fputcsv($output, ['DETALLE DE RESERVACIONES'], ';');
    fputcsv($output, [
        'ID',
        'Fecha Inicio',
        'Fecha Fin',
        'Espacio',
        'Ubicación',
        'Capacidad',
        'Propósito',
        'Estado',
        'Tipo Usuario',
        'Nombre Usuario',
        'Email Usuario',
        'Código Universitario',
        'Dependencia/Organización',
        'Administrador',
        'Fecha Creación',
        'Fecha Actualización'
    ], ';');
    
    // Datos de las reservaciones
    foreach ($reservaciones as $reservacion) {
        fputcsv($output, [
            sanitizarCSV($reservacion['id']),
            sanitizarCSV(date('d/m/Y H:i', strtotime($reservacion['fecha_inicio']))),
            sanitizarCSV(date('d/m/Y H:i', strtotime($reservacion['fecha_fin']))),
            sanitizarCSV($reservacion['espacio_nombre']),
            sanitizarCSV($reservacion['espacio_ubicacion']),
            sanitizarCSV($reservacion['espacio_capacidad']),
            sanitizarCSV($reservacion['proposito']),
            sanitizarCSV(ucfirst($reservacion['estado'])),
            sanitizarCSV($reservacion['tipo_usuario']),
            sanitizarCSV($reservacion['usuario_nombre']),
            sanitizarCSV($reservacion['usuario_email']),
            sanitizarCSV($reservacion['codigo_universitario']),
            sanitizarCSV($reservacion['dependencia_organizacion']),
            sanitizarCSV($reservacion['admin_nombre']),
            sanitizarCSV(date('d/m/Y H:i', strtotime($reservacion['fecha_creacion']))),
            sanitizarCSV($reservacion['fecha_actualizacion'] ? date('d/m/Y H:i', strtotime($reservacion['fecha_actualizacion'])) : '')
        ], ';');
    }
    
    // Notas al final
    fputcsv($output, [''], ';');
    fputcsv($output, ['NOTAS:'], ';');
    fputcsv($output, ['- Este reporte incluye todas las reservaciones del sistema'], ';');
    fputcsv($output, ['- Los usuarios institucionales tienen código universitario'], ';');
    fputcsv($output, ['- Los usuarios externos pertenecen a organizaciones externas'], ';');
    fputcsv($output, ['- Generado desde el panel de administración de reservaciones'], ';');
    
    fclose($output);
    
} catch (Exception $e) {
    // Log del error
    error_log("Error en exportar_reservaciones_csv.php: " . $e->getMessage());
    
    // Mostrar error al usuario
    header('Content-Type: text/html; charset=UTF-8');
    echo "Error al generar CSV: " . htmlspecialchars($e->getMessage());
}
?>