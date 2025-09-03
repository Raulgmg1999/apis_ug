<?php
// Verificar sesión y permisos
session_start();
require_once '../config/database.php';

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

try {
    // Función para obtener estadísticas de usuarios
    function obtenerEstadisticasUsuarios($conn) {
        $estadisticas = [
            'total_usuarios' => 0,
            'usuarios_activos' => 0,
            'usuarios_pendientes' => 0,
            'usuarios_rechazados' => 0
        ];
        
        try {
            // Estadísticas para usuarios internos
            $stmt = $conn->prepare("SELECT COUNT(*) as total, estado FROM usuarios_internos GROUP BY estado");
            $stmt->execute();
            $result = $stmt->get_result();
            $estadisticas_internos = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
            $stmt->close();
            
            // Estadísticas para usuarios externos
            $stmt = $conn->prepare("SELECT COUNT(*) as total, estado FROM usuarios_externos GROUP BY estado");
            $stmt->execute();
            $result = $stmt->get_result();
            $estadisticas_externos = $result ? $result->fetch_all(MYSQLI_ASSOC) : [];
            $stmt->close();
            
            // Procesar estadísticas de usuarios internos
            foreach ($estadisticas_internos as $stat) {
                $estadisticas['total_usuarios'] += $stat['total'];
                
                switch ($stat['estado']) {
                    case 'activo':
                        $estadisticas['usuarios_activos'] += $stat['total'];
                        break;
                    case 'pendiente_aprobacion':
                    case 'pendiente_verificacion':
                        $estadisticas['usuarios_pendientes'] += $stat['total'];
                        break;
                    case 'rechazado':
                        $estadisticas['usuarios_rechazados'] += $stat['total'];
                        break;
                }
            }
            
            // Procesar estadísticas de usuarios externos
            foreach ($estadisticas_externos as $stat) {
                $estadisticas['total_usuarios'] += $stat['total'];
                
                switch ($stat['estado']) {
                    case 'activo':
                        $estadisticas['usuarios_activos'] += $stat['total'];
                        break;
                    case 'pendiente_aprobacion':
                    case 'pendiente_verificacion':
                        $estadisticas['usuarios_pendientes'] += $stat['total'];
                        break;
                    case 'rechazado':
                        $estadisticas['usuarios_rechazados'] += $stat['total'];
                        break;
                }
            }
            
        } catch (Exception $e) {
            error_log("Error al obtener estadísticas de usuarios: " . $e->getMessage());
        }
        
        return $estadisticas;
    }
    
    // Función para sanitizar datos CSV
    function sanitizarCSV($valor) {
        if ($valor === null || $valor === '') {
            return '';
        }
        
        // Convertir a string y limpiar caracteres especiales
        $valor = (string) $valor;
        $valor = str_replace(['"', "\r", "\n", "\t"], ['""', ' ', ' ', ' '], $valor);
        
        // Envolver en comillas si contiene separadores
        if (strpos($valor, ';') !== false || strpos($valor, '"') !== false || strpos($valor, "\n") !== false) {
            $valor = '"' . $valor . '"';
        }
        
        return $valor;
    }
    
    // Obtener estadísticas
    $estadisticas = obtenerEstadisticasUsuarios($conn);
    
    // Configurar encabezados para descarga CSV
    $timestamp = date('Y-m-d_H-i-s');
    $filename = "estadisticas_usuarios_{$timestamp}.csv";
    
    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-cache, must-revalidate');
    header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');
    
    // Agregar BOM UTF-8 para compatibilidad con Excel
    echo "\xEF\xBB\xBF";
    
    // Crear contenido CSV
    $output = fopen('php://output', 'w');
    
    // Encabezado del reporte
    fputcsv($output, ['ESTADÍSTICAS DE USUARIOS - ECOSISTEMA VIDA UG'], ';');
    fputcsv($output, ['Fecha de generación: ' . date('d/m/Y H:i:s')], ';');
    fputcsv($output, [''], ';'); // Línea vacía
    
    // Encabezados de datos
    fputcsv($output, ['Métrica', 'Cantidad'], ';');
    
    // Datos de estadísticas
    fputcsv($output, [sanitizarCSV('Total de Usuarios'), sanitizarCSV($estadisticas['total_usuarios'])], ';');
    fputcsv($output, [sanitizarCSV('Usuarios Activos'), sanitizarCSV($estadisticas['usuarios_activos'])], ';');
    fputcsv($output, [sanitizarCSV('Usuarios Pendientes'), sanitizarCSV($estadisticas['usuarios_pendientes'])], ';');
    fputcsv($output, [sanitizarCSV('Usuarios Rechazados'), sanitizarCSV($estadisticas['usuarios_rechazados'])], ';');
    
    // Línea vacía
    fputcsv($output, [''], ';');
    
    // Información adicional
    fputcsv($output, ['NOTAS:'], ';');
    fputcsv($output, ['- Los usuarios pendientes incluyen tanto pendientes de verificación como de aprobación'], ';');
    fputcsv($output, ['- Los datos incluyen usuarios internos (institucionales) y externos'], ';');
    fputcsv($output, ['- Generado desde el panel de administración de reservaciones'], ';');
    
    fclose($output);
    
} catch (Exception $e) {
    // En caso de error, devolver mensaje de error
    header('Content-Type: text/plain; charset=UTF-8');
    header('HTTP/1.1 500 Internal Server Error');
    echo "Error al generar CSV: " . $e->getMessage();
    error_log("Error en exportar_usuarios_csv.php: " . $e->getMessage());
}
?>