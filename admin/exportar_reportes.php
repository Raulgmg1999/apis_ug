<?php
// Configuración de sesión
require_once '../config/session_config.php';
session_start();
require_once '../config/database.php';
require_once 'includes/permisos.php';

// Configuración para exportación CSV
header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="reportes_' . date('Y-m-d_H-i-s') . '.csv"');
header('Pragma: no-cache');
header('Expires: 0');

// Verificar si el usuario está logueado como administrador
if (!isset($_SESSION['usuario_id']) || $_SESSION['usuario_tipo'] != 'admin') {
    header('Location: ../login.php');
    exit;
}

// Aplicar validaciones de seguridad de sesión
validar_sesion_segura();

// Verificar permisos para ver reportes
$admin_id = $_SESSION['usuario_id'];

// Verificar si tiene permisos para ver reportes usando MySQLi
$stmt = $conn->prepare("
    SELECT COUNT(*) FROM admin_permisos ap 
    JOIN permisos p ON ap.permiso_id = p.id 
    WHERE ap.admin_id = ? AND p.nombre = 'ver_reportes' AND ap.activo = 1
");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$result = $stmt->get_result();
$tiene_permisos = $result->fetch_row()[0] > 0;

// Verificar si es superadministrador
$stmt = $conn->prepare("SELECT nivel FROM administradores WHERE id = ?");
$stmt->bind_param("i", $admin_id);
$stmt->execute();
$result = $stmt->get_result();
$admin_data = $result->fetch_assoc();
$es_superadmin = $admin_data && $admin_data['nivel'] === 'superadmin';

if (!$tiene_permisos && !$es_superadmin) {
    header('Location: index.php?error=sin_permisos');
    exit;
}

// Configurar zona horaria
date_default_timezone_set('America/Guatemala');

// Configurar headers para evitar caché
header('Cache-Control: no-cache, must-revalidate');
header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');

// Obtener parámetros de filtro
$fecha_inicio = isset($_GET['fecha_inicio']) ? $_GET['fecha_inicio'] : date('Y-m-d', strtotime('-30 days'));
$fecha_fin = isset($_GET['fecha_fin']) ? $_GET['fecha_fin'] : date('Y-m-d');

// Solo se permite exportación CSV
$formato = 'csv';

// Función para obtener todos los datos de usuarios (optimizada)
function obtenerDatosUsuarios($conn, $fecha_inicio, $fecha_fin) {
    $datos = [];
    
    try {
        // Consulta unificada usando UNION para mejor rendimiento
        $stmt = $conn->prepare("
            (
                SELECT 
                    'institucional' as tipo_usuario,
                    COALESCE(nombre, '') as nombre,
                    COALESCE(apellidos, '') as apellidos,
                    COALESCE(email, '') as email,
                    COALESCE(telefono, '') as telefono,
                    COALESCE(campus, '') as campus,
                    COALESCE(division, '') as division,
                    COALESCE(rol, '') as rol,
                    COALESCE(nua, '') as identificacion,
                    COALESCE(estado, 'pendiente_verificacion') as estado,
                    fecha_registro,
                    fecha_verificacion,
                    fecha_aprobacion,
                    id
                FROM usuarios_internos 
                WHERE fecha_registro BETWEEN ? AND ?
            )
            UNION ALL
            (
                SELECT 
                    'externo' as tipo_usuario,
                    COALESCE(nombre, '') as nombre,
                    COALESCE(apellidos, '') as apellidos,
                    COALESCE(email, '') as email,
                    COALESCE(telefono, '') as telefono,
                    '' as campus,
                    '' as division,
                    '' as rol,
                    COALESCE(nue, '') as identificacion,
                    COALESCE(estado, 'pendiente_verificacion') as estado,
                    fecha_registro,
                    fecha_verificacion,
                    fecha_aprobacion,
                    id
                FROM usuarios_externos 
                WHERE fecha_registro BETWEEN ? AND ?
            )
            ORDER BY fecha_registro DESC, tipo_usuario ASC
        ");
        
        $stmt->bind_param("ssss", $fecha_inicio, $fecha_fin, $fecha_inicio, $fecha_fin);
        $stmt->execute();
        $result = $stmt->get_result();
        
        while ($row = $result->fetch_assoc()) {
            // Limpiar y formatear datos
            $row['nombre'] = trim($row['nombre']);
            $row['apellidos'] = trim($row['apellidos']);
            $row['email'] = strtolower(trim($row['email']));
            $row['telefono'] = preg_replace('/[^0-9+\-\s]/', '', $row['telefono']);
            $row['estado'] = strtolower(trim($row['estado']));
            
            $datos[] = $row;
        }
        
        $stmt->close();
        
    } catch (Exception $e) {
        error_log("Error en obtenerDatosUsuarios: " . $e->getMessage());
        throw new Exception("Error al obtener datos de usuarios: " . $e->getMessage());
    }
    
    return $datos;
}

// Función para obtener estadísticas (optimizada)
function obtenerEstadisticas($conn, $fecha_inicio, $fecha_fin) {
    $estadisticas = [];
    
    try {
        // Consulta optimizada para obtener totales por tipo de usuario
        $stmt = $conn->prepare("
            SELECT 
                'institucional' as tipo,
                COUNT(*) as total,
                SUM(CASE WHEN estado = 'pendiente_verificacion' THEN 1 ELSE 0 END) as pendiente_verificacion,
                SUM(CASE WHEN estado = 'pendiente_aprobacion' THEN 1 ELSE 0 END) as pendiente_aprobacion,
                SUM(CASE WHEN estado = 'activo' THEN 1 ELSE 0 END) as activo,
                SUM(CASE WHEN estado = 'rechazado' THEN 1 ELSE 0 END) as rechazado,
                SUM(CASE WHEN fecha_verificacion IS NOT NULL THEN 1 ELSE 0 END) as con_verificacion,
                SUM(CASE WHEN fecha_aprobacion IS NOT NULL THEN 1 ELSE 0 END) as con_aprobacion
            FROM usuarios_internos 
            WHERE fecha_registro BETWEEN ? AND ?
            
            UNION ALL
            
            SELECT 
                'externo' as tipo,
                COUNT(*) as total,
                SUM(CASE WHEN estado = 'pendiente_verificacion' THEN 1 ELSE 0 END) as pendiente_verificacion,
                SUM(CASE WHEN estado = 'pendiente_aprobacion' THEN 1 ELSE 0 END) as pendiente_aprobacion,
                SUM(CASE WHEN estado = 'activo' THEN 1 ELSE 0 END) as activo,
                SUM(CASE WHEN estado = 'rechazado' THEN 1 ELSE 0 END) as rechazado,
                SUM(CASE WHEN fecha_verificacion IS NOT NULL THEN 1 ELSE 0 END) as con_verificacion,
                SUM(CASE WHEN fecha_aprobacion IS NOT NULL THEN 1 ELSE 0 END) as con_aprobacion
            FROM usuarios_externos 
            WHERE fecha_registro BETWEEN ? AND ?
        ");
        
        $stmt->bind_param("ssss", $fecha_inicio, $fecha_fin, $fecha_inicio, $fecha_fin);
        $stmt->execute();
        $result = $stmt->get_result();
        
        // Inicializar contadores
        $estadisticas['institucionales'] = 0;
        $estadisticas['externos'] = 0;
        $estadisticas['por_estado'] = [
            'pendiente_verificacion' => 0,
            'pendiente_aprobacion' => 0,
            'activo' => 0,
            'rechazado' => 0
        ];
        $estadisticas['con_verificacion'] = 0;
        $estadisticas['con_aprobacion'] = 0;
        
        // Procesar resultados
        while ($row = $result->fetch_assoc()) {
            if ($row['tipo'] === 'institucional') {
                $estadisticas['institucionales'] = (int)$row['total'];
            } else {
                $estadisticas['externos'] = (int)$row['total'];
            }
            
            // Sumar estadísticas por estado
            $estadisticas['por_estado']['pendiente_verificacion'] += (int)$row['pendiente_verificacion'];
            $estadisticas['por_estado']['pendiente_aprobacion'] += (int)$row['pendiente_aprobacion'];
            $estadisticas['por_estado']['activo'] += (int)$row['activo'];
            $estadisticas['por_estado']['rechazado'] += (int)$row['rechazado'];
            $estadisticas['con_verificacion'] += (int)$row['con_verificacion'];
            $estadisticas['con_aprobacion'] += (int)$row['con_aprobacion'];
        }
        
        $estadisticas['total'] = $estadisticas['institucionales'] + $estadisticas['externos'];
        
        // Calcular porcentajes
        if ($estadisticas['total'] > 0) {
            $estadisticas['porcentajes'] = [
                'internos' => round(($estadisticas['institucionales'] / $estadisticas['total']) * 100, 2),
                'externos' => round(($estadisticas['externos'] / $estadisticas['total']) * 100, 2),
                'verificados' => round(($estadisticas['con_verificacion'] / $estadisticas['total']) * 100, 2),
                'aprobados' => round(($estadisticas['con_aprobacion'] / $estadisticas['total']) * 100, 2)
            ];
        } else {
            $estadisticas['porcentajes'] = [
                'internos' => 0,
                'externos' => 0,
                'verificados' => 0,
                'aprobados' => 0
            ];
        }
        
        $stmt->close();
        
    } catch (Exception $e) {
        error_log("Error en obtenerEstadisticas: " . $e->getMessage());
        throw new Exception("Error al obtener estadísticas: " . $e->getMessage());
    }
    
    return $estadisticas;
}

// Función para exportar estadísticas básicas a CSV (solo datos numéricos)
function exportarCSV($datos, $estadisticas, $fecha_inicio, $fecha_fin) {
    try {
        // Abrir el flujo de salida
        $output = fopen('php://output', 'w');
        
        if (!$output) {
            throw new Exception('No se pudo abrir el flujo de salida para CSV');
        }
        
        // Configurar BOM para UTF-8 (compatibilidad con Excel)
        fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
        
        // Escribir información del reporte
        fputcsv($output, ['UNIVERSIDAD DE GUADALAJARA - ECOSISTEMA VIDA'], ';');
        fputcsv($output, ['Estadísticas de Usuarios'], ';');
        fputcsv($output, ['Generado:', date('d/m/Y H:i:s')], ';');
        fputcsv($output, ['Período:', $fecha_inicio . ' al ' . $fecha_fin], ';');
        fputcsv($output, [], ';'); // Línea vacía
        
        // Escribir encabezados
        fputcsv($output, ['Estadística', 'Cantidad'], ';');
        
        // Calcular estadísticas específicas requeridas
        $total_usuarios = $estadisticas['total'];
        $usuarios_activos = isset($estadisticas['por_estado']['activo']) ? $estadisticas['por_estado']['activo'] : 0;
        $usuarios_pendientes = 0;
        $usuarios_rechazados = isset($estadisticas['por_estado']['rechazado']) ? $estadisticas['por_estado']['rechazado'] : 0;
        
        // Sumar todos los estados pendientes
        if (isset($estadisticas['por_estado']['pendiente_verificacion'])) {
            $usuarios_pendientes += $estadisticas['por_estado']['pendiente_verificacion'];
        }
        if (isset($estadisticas['por_estado']['pendiente_aprobacion'])) {
            $usuarios_pendientes += $estadisticas['por_estado']['pendiente_aprobacion'];
        }
        
        // Escribir únicamente las estadísticas solicitadas
        fputcsv($output, ['Total de Usuarios', $total_usuarios], ';');
        fputcsv($output, ['Usuarios Activos', $usuarios_activos], ';');
        fputcsv($output, ['Usuarios Pendientes', $usuarios_pendientes], ';');
        fputcsv($output, ['Usuarios Rechazados', $usuarios_rechazados], ';');
        
        // Cerrar el flujo de salida
        fclose($output);
        
    } catch (Exception $e) {
        error_log("Error al generar CSV: " . $e->getMessage());
        throw new Exception('Error al generar el reporte CSV: ' . $e->getMessage());
    }
}



// Procesar la exportación
try {
    // Obtener datos
    $datos_usuarios = obtenerDatosUsuarios($conn, $fecha_inicio, $fecha_fin);
    $estadisticas = obtenerEstadisticas($conn, $fecha_inicio, $fecha_fin);
    
    // Exportar exclusivamente a CSV
    exportarCSV($datos_usuarios, $estadisticas, $fecha_inicio, $fecha_fin);
    
} catch (Exception $e) {
    // En caso de error, redirigir con mensaje
    header('Location: reportes.php?error=export_failed&message=' . urlencode($e->getMessage()));
    exit;
}
?>