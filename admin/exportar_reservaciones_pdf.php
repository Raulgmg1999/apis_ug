<?php
// Configuración de sesión
require_once '../config/session_config.php';

// Iniciar sesión
session_start();

// Verificar si el usuario está logueado y es administrador
if (!isset($_SESSION['admin_id']) || $_SESSION['usuario_tipo'] !== 'administrador') {
    header('Location: ../login.php');
    exit();
}

// Incluir archivos necesarios
require_once '../config/database.php';
require_once '../includes/permisos.php';

// Verificar permisos para exportar reportes
if (!tienePermiso($_SESSION['admin_id'], 'reportes', 'read')) {
    header('Location: dashboard.php?error=sin_permisos');
    exit();
}

// Configurar zona horaria
date_default_timezone_set('America/Guatemala');

// Configurar headers para evitar caché
header('Cache-Control: no-cache, must-revalidate');
header('Expires: Sat, 26 Jul 1997 05:00:00 GMT');

// Limpiar cualquier salida previa para evitar errores en PDF
ob_clean();

// Verificar si TCPDF está disponible, si no, usar una implementación básica
if (file_exists('../vendor/tecnickcom/tcpdf/tcpdf.php')) {
    require_once '../vendor/tecnickcom/tcpdf/tcpdf.php';
    $use_tcpdf = true;
} else {
    $use_tcpdf = false;
}

// Función para obtener colores según el estado
function getEstadoColor($estado) {
    switch ($estado) {
        case 'pendiente':
            return [255, 193, 7]; // Amarillo
        case 'aprobada':
            return [40, 167, 69]; // Verde
        case 'rechazada':
            return [220, 53, 69]; // Rojo
        case 'cancelada':
            return [108, 117, 125]; // Gris
        default:
            return [255, 255, 255]; // Blanco
    }
}

// Función para generar PDF con TCPDF
function generarPDFConTCPDF($reservaciones) {
    // Crear nueva instancia de TCPDF
    $pdf = new TCPDF(PDF_PAGE_ORIENTATION, PDF_UNIT, PDF_PAGE_FORMAT, true, 'UTF-8', false);
    
    // Configurar información del documento
    $pdf->SetCreator('Ecosistema VIDA UG');
    $pdf->SetAuthor('Sistema de Reservaciones');
    $pdf->SetTitle('Reporte de Reservaciones');
    $pdf->SetSubject('Exportación completa de reservaciones');
    
    // Configurar márgenes
    $pdf->SetMargins(15, 27, 15);
    $pdf->SetHeaderMargin(5);
    $pdf->SetFooterMargin(10);
    
    // Configurar salto de página automático
    $pdf->SetAutoPageBreak(TRUE, 25);
    
    // Configurar fuente
    $pdf->SetFont('helvetica', '', 10);
    
    // Agregar página
    $pdf->AddPage();
    
    // Título del reporte
    $pdf->SetFont('helvetica', 'B', 16);
    $pdf->Cell(0, 10, 'REPORTE COMPLETO DE RESERVACIONES', 0, 1, 'C');
    $pdf->SetFont('helvetica', '', 10);
    $pdf->Cell(0, 5, 'Ecosistema VIDA UG', 0, 1, 'C');
    $pdf->Cell(0, 5, 'Generado el: ' . date('d/m/Y H:i:s'), 0, 1, 'C');
    $pdf->Ln(10);
    
    // Estadísticas generales
    $total_reservaciones = count($reservaciones);
    $pendientes = array_filter($reservaciones, function($r) { return $r['estado'] == 'pendiente'; });
    $aprobadas = array_filter($reservaciones, function($r) { return $r['estado'] == 'aprobada'; });
    $rechazadas = array_filter($reservaciones, function($r) { return $r['estado'] == 'rechazada'; });
    $canceladas = array_filter($reservaciones, function($r) { return $r['estado'] == 'cancelada'; });
    
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->Cell(0, 8, 'RESUMEN ESTADÍSTICO', 0, 1, 'L');
    $pdf->SetFont('helvetica', '', 10);
    
    $pdf->Cell(45, 6, 'Total de Reservaciones:', 0, 0, 'L');
    $pdf->Cell(20, 6, $total_reservaciones, 0, 1, 'L');
    
    $pdf->Cell(45, 6, 'Pendientes:', 0, 0, 'L');
    $pdf->Cell(20, 6, count($pendientes), 0, 1, 'L');
    
    $pdf->Cell(45, 6, 'Aprobadas:', 0, 0, 'L');
    $pdf->Cell(20, 6, count($aprobadas), 0, 1, 'L');
    
    $pdf->Cell(45, 6, 'Rechazadas:', 0, 0, 'L');
    $pdf->Cell(20, 6, count($rechazadas), 0, 1, 'L');
    
    $pdf->Cell(45, 6, 'Canceladas:', 0, 0, 'L');
    $pdf->Cell(20, 6, count($canceladas), 0, 1, 'L');
    
    $pdf->Ln(10);
    
    // Tabla de reservaciones
    $pdf->SetFont('helvetica', 'B', 12);
    $pdf->Cell(0, 8, 'DETALLE DE RESERVACIONES', 0, 1, 'L');
    
    foreach ($reservaciones as $index => $reservacion) {
        // Verificar si necesitamos una nueva página
        if ($pdf->GetY() > 250) {
            $pdf->AddPage();
        }
        
        $pdf->SetFont('helvetica', 'B', 10);
        $pdf->Cell(0, 8, 'RESERVACIÓN #' . $reservacion['id'], 1, 1, 'C', true);
        
        $pdf->SetFont('helvetica', '', 9);
        
        // Información del usuario
        $pdf->Cell(50, 6, 'Tipo de Usuario:', 1, 0, 'L');
        $pdf->Cell(130, 6, $reservacion['tipo_usuario'], 1, 1, 'L');
        
        $pdf->Cell(50, 6, 'Nombre Completo:', 1, 0, 'L');
        $pdf->Cell(130, 6, $reservacion['usuario_nombre'] . ' ' . $reservacion['usuario_apellidos'], 1, 1, 'L');
        
        $pdf->Cell(50, 6, 'Email:', 1, 0, 'L');
        $pdf->Cell(130, 6, $reservacion['usuario_email'], 1, 1, 'L');
        
        if ($reservacion['division']) {
            $pdf->Cell(50, 6, 'División:', 1, 0, 'L');
            $pdf->Cell(130, 6, $reservacion['division'], 1, 1, 'L');
        }
        
        if ($reservacion['campus']) {
            $pdf->Cell(50, 6, 'Campus:', 1, 0, 'L');
            $pdf->Cell(130, 6, $reservacion['campus'], 1, 1, 'L');
        }
        
        // Información de la reservación
        $pdf->Cell(50, 6, 'Teléfono:', 1, 0, 'L');
        $pdf->Cell(130, 6, $reservacion['telefono'], 1, 1, 'L');
        
        $pdf->Cell(50, 6, 'Espacio:', 1, 0, 'L');
        $pdf->Cell(130, 6, $reservacion['espacio_nombre'], 1, 1, 'L');
        
        $pdf->Cell(50, 6, 'Ubicación:', 1, 0, 'L');
        $pdf->Cell(130, 6, $reservacion['espacio_ubicacion'], 1, 1, 'L');
        
        $pdf->Cell(50, 6, 'Capacidad:', 1, 0, 'L');
        $pdf->Cell(130, 6, $reservacion['espacio_capacidad'] . ' personas', 1, 1, 'L');
        
        $pdf->Cell(50, 6, 'Asistentes:', 1, 0, 'L');
        $pdf->Cell(130, 6, $reservacion['num_asistentes'] . ' personas', 1, 1, 'L');
        
        $fecha_inicio = new DateTime($reservacion['fecha_inicio']);
        $fecha_fin = new DateTime($reservacion['fecha_fin']);
        
        $pdf->Cell(50, 6, 'Fecha y Hora:', 1, 0, 'L');
        $pdf->Cell(130, 6, $fecha_inicio->format('d/m/Y H:i') . ' - ' . $fecha_fin->format('H:i'), 1, 1, 'L');
        
        // Estado con color
        $pdf->Cell(50, 6, 'Estado:', 1, 0, 'L');
        $estado_color = getEstadoColor($reservacion['estado']);
        $pdf->SetFillColor($estado_color[0], $estado_color[1], $estado_color[2]);
        $pdf->Cell(130, 6, strtoupper($reservacion['estado']), 1, 1, 'C', true);
        $pdf->SetFillColor(255, 255, 255); // Resetear color
        
        // Objetivo
        $pdf->Cell(50, 6, 'Objetivo:', 1, 0, 'L');
        $objetivo = substr($reservacion['objetivo'], 0, 100) . (strlen($reservacion['objetivo']) > 100 ? '...' : '');
        $pdf->Cell(130, 6, $objetivo, 1, 1, 'L');
        
        // Fechas del sistema
        $pdf->Cell(50, 6, 'Fecha Solicitud:', 1, 0, 'L');
        $fecha_solicitud = new DateTime($reservacion['fecha_solicitud']);
        $pdf->Cell(130, 6, $fecha_solicitud->format('d/m/Y H:i:s'), 1, 1, 'L');
        
        // Motivos si existen
        if ($reservacion['motivo_rechazo']) {
            $pdf->Cell(50, 6, 'Motivo Rechazo:', 1, 0, 'L');
            $motivo = substr($reservacion['motivo_rechazo'], 0, 100) . (strlen($reservacion['motivo_rechazo']) > 100 ? '...' : '');
            $pdf->Cell(130, 6, $motivo, 1, 1, 'L');
        }
        
        if ($reservacion['motivo_cancelacion']) {
            $pdf->Cell(50, 6, 'Motivo Cancelación:', 1, 0, 'L');
            $motivo = substr($reservacion['motivo_cancelacion'], 0, 100) . (strlen($reservacion['motivo_cancelacion']) > 100 ? '...' : '');
            $pdf->Cell(130, 6, $motivo, 1, 1, 'L');
        }
        
        $pdf->Ln(5);
    }
    
    // Generar y enviar PDF
    $filename = 'Reservaciones_' . date('Y-m-d_H-i-s') . '.pdf';
    $pdf->Output($filename, 'D');
}

// Función para generar PDF básico con HTML
function generarPDFBasico($reservaciones) {
    // Implementación básica usando HTML y CSS para navegadores que soporten impresión a PDF
    header('Content-Type: text/html; charset=UTF-8');
    
    echo '<!DOCTYPE html>\n<html lang="es">\n<head>\n    <meta charset="UTF-8">\n    <meta name="viewport" content="width=device-width, initial-scale=1.0">\n    <title>Reporte de Reservaciones</title>\n    <style>\n        @media print {\n            body { margin: 0; }\n            .no-print { display: none; }\n        }\n        body {\n            font-family: Arial, sans-serif;\n            font-size: 12px;\n            line-height: 1.4;\n            margin: 20px;\n        }\n        .header {\n            text-align: center;\n            margin-bottom: 30px;\n            border-bottom: 2px solid #333;\n            padding-bottom: 10px;\n        }\n        .header h1 {\n            margin: 0;\n            color: #333;\n        }\n        .stats {\n            background: #f8f9fa;\n            padding: 15px;\n            border-radius: 5px;\n            margin-bottom: 20px;\n        }\n        .reservacion {\n            border: 1px solid #ddd;\n            margin-bottom: 20px;\n            page-break-inside: avoid;\n        }\n        .reservacion-header {\n            background: #007bff;\n            color: white;\n            padding: 10px;\n            font-weight: bold;\n            text-align: center;\n        }\n        .reservacion-body {\n            padding: 15px;\n        }\n        .field {\n            margin-bottom: 8px;\n        }\n        .field-label {\n            font-weight: bold;\n            display: inline-block;\n            width: 150px;\n        }\n        .estado {\n            padding: 4px 8px;\n            border-radius: 4px;\n            color: white;\n            font-weight: bold;\n        }\n        .estado-pendiente { background: #ffc107; color: #000; }\n        .estado-aprobada { background: #28a745; }\n        .estado-rechazada { background: #dc3545; }\n        .estado-cancelada { background: #6c757d; }\n        .print-btn {\n            position: fixed;\n            top: 20px;\n            right: 20px;\n            padding: 10px 20px;\n            background: #007bff;\n            color: white;\n            border: none;\n            border-radius: 5px;\n            cursor: pointer;\n        }\n    </style>\n</head>\n<body>';
    
    echo '<button class="print-btn no-print" onclick="window.print()">Imprimir/Guardar PDF</button>';
    
    echo '<div class="header">';
    echo '<h1>REPORTE COMPLETO DE RESERVACIONES</h1>';
    echo '<p>Ecosistema VIDA UG</p>';
    echo '<p>Generado el: ' . date('d/m/Y H:i:s') . '</p>';
    echo '</div>';
    
    // Estadísticas
    $total_reservaciones = count($reservaciones);
    $pendientes = array_filter($reservaciones, function($r) { return $r['estado'] == 'pendiente'; });
    $aprobadas = array_filter($reservaciones, function($r) { return $r['estado'] == 'aprobada'; });
    $rechazadas = array_filter($reservaciones, function($r) { return $r['estado'] == 'rechazada'; });
    $canceladas = array_filter($reservaciones, function($r) { return $r['estado'] == 'cancelada'; });
    
    echo '<div class="stats">';
    echo '<h3>Resumen Estadístico</h3>';
    echo '<div class="field"><span class="field-label">Total de Reservaciones:</span> ' . $total_reservaciones . '</div>';
    echo '<div class="field"><span class="field-label">Pendientes:</span> ' . count($pendientes) . '</div>';
    echo '<div class="field"><span class="field-label">Aprobadas:</span> ' . count($aprobadas) . '</div>';
    echo '<div class="field"><span class="field-label">Rechazadas:</span> ' . count($rechazadas) . '</div>';
    echo '<div class="field"><span class="field-label">Canceladas:</span> ' . count($canceladas) . '</div>';
    echo '</div>';
    
    // Detalle de reservaciones
    foreach ($reservaciones as $reservacion) {
        echo '<div class="reservacion">';
        echo '<div class="reservacion-header">RESERVACIÓN #' . $reservacion['id'] . '</div>';
        echo '<div class="reservacion-body">';
        
        echo '<div class="field"><span class="field-label">Tipo de Usuario:</span> ' . htmlspecialchars($reservacion['tipo_usuario']) . '</div>';
        echo '<div class="field"><span class="field-label">Nombre Completo:</span> ' . htmlspecialchars($reservacion['usuario_nombre'] . ' ' . $reservacion['usuario_apellidos']) . '</div>';
        echo '<div class="field"><span class="field-label">Email:</span> ' . htmlspecialchars($reservacion['usuario_email']) . '</div>';
        
        if ($reservacion['division']) {
            echo '<div class="field"><span class="field-label">División:</span> ' . htmlspecialchars($reservacion['division']) . '</div>';
        }
        
        if ($reservacion['campus']) {
            echo '<div class="field"><span class="field-label">Campus:</span> ' . htmlspecialchars($reservacion['campus']) . '</div>';
        }
        
        echo '<div class="field"><span class="field-label">Teléfono:</span> ' . htmlspecialchars($reservacion['telefono']) . '</div>';
        echo '<div class="field"><span class="field-label">Espacio:</span> ' . htmlspecialchars($reservacion['espacio_nombre']) . '</div>';
        echo '<div class="field"><span class="field-label">Ubicación:</span> ' . htmlspecialchars($reservacion['espacio_ubicacion']) . '</div>';
        echo '<div class="field"><span class="field-label">Capacidad:</span> ' . $reservacion['espacio_capacidad'] . ' personas</div>';
        echo '<div class="field"><span class="field-label">Asistentes:</span> ' . $reservacion['num_asistentes'] . ' personas</div>';
        
        $fecha_inicio = new DateTime($reservacion['fecha_inicio']);
        $fecha_fin = new DateTime($reservacion['fecha_fin']);
        echo '<div class="field"><span class="field-label">Fecha y Hora:</span> ' . $fecha_inicio->format('d/m/Y H:i') . ' - ' . $fecha_fin->format('H:i') . '</div>';
        
        echo '<div class="field"><span class="field-label">Estado:</span> <span class="estado estado-' . $reservacion['estado'] . '">' . strtoupper($reservacion['estado']) . '</span></div>';
        
        echo '<div class="field"><span class="field-label">Objetivo:</span> ' . htmlspecialchars($reservacion['objetivo']) . '</div>';
        
        $fecha_solicitud = new DateTime($reservacion['fecha_solicitud']);
        echo '<div class="field"><span class="field-label">Fecha Solicitud:</span> ' . $fecha_solicitud->format('d/m/Y H:i:s') . '</div>';
        
        if ($reservacion['motivo_rechazo']) {
            echo '<div class="field"><span class="field-label">Motivo Rechazo:</span> ' . htmlspecialchars($reservacion['motivo_rechazo']) . '</div>';
        }
        
        if ($reservacion['motivo_cancelacion']) {
            echo '<div class="field"><span class="field-label">Motivo Cancelación:</span> ' . htmlspecialchars($reservacion['motivo_cancelacion']) . '</div>';
        }
        
        echo '</div></div>';
    }
    
    echo '</body></html>';
}

// Obtener todas las reservaciones con información completa
$query = "
    SELECT 
        r.id,
        r.nombre as reservacion_nombre,
        r.apellidos as reservacion_apellidos,
        r.email as reservacion_email,
        r.telefono,
        r.objetivo,
        r.num_asistentes,
        r.fecha_inicio,
        r.fecha_fin,
        r.estado,
        r.motivo_rechazo,
        r.motivo_cancelacion,
        r.fecha_solicitud,
        r.fecha_actualizacion,
        e.nombre as espacio_nombre,
        e.descripcion as espacio_descripcion,
        e.capacidad as espacio_capacidad,
        e.tipo as espacio_tipo,
        e.ubicacion as espacio_ubicacion,
        CASE 
            WHEN r.usuario_interno_id IS NOT NULL THEN 'Institucional'
            ELSE 'Externo'
        END as tipo_usuario,
        CASE 
            WHEN r.usuario_interno_id IS NOT NULL THEN ui.nombre
            ELSE ue.nombre
        END as usuario_nombre,
        CASE 
            WHEN r.usuario_interno_id IS NOT NULL THEN ui.apellidos
            ELSE ue.apellidos
        END as usuario_apellidos,
        CASE 
            WHEN r.usuario_interno_id IS NOT NULL THEN ui.email
            ELSE ue.email
        END as usuario_email,
        CASE 
            WHEN r.usuario_interno_id IS NOT NULL THEN ui.division
            ELSE NULL
        END as division,
        CASE 
            WHEN r.usuario_interno_id IS NOT NULL THEN ui.campus
            ELSE NULL
        END as campus
    FROM reservaciones r
    LEFT JOIN espacios e ON r.espacio_id = e.id
    LEFT JOIN usuarios_internos ui ON r.usuario_interno_id = ui.id
    LEFT JOIN usuarios_externos ue ON r.usuario_externo_id = ue.id
    ORDER BY r.fecha_solicitud DESC
";

$result = $conn->query($query);

if (!$result) {
    die('Error en la consulta: ' . $conn->error);
}

$reservaciones = $result->fetch_all(MYSQLI_ASSOC);

if ($use_tcpdf) {
    // Usar TCPDF para generar PDF profesional
    generarPDFConTCPDF($reservaciones);
} else {
    // Usar implementación básica con HTML y CSS
    generarPDFBasico($reservaciones);
}

?>