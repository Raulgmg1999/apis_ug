<?php
require_once '../config/session_config.php';
session_start();

echo "<h2>Estado de la Sesión</h2>";
echo "<p><strong>Session ID:</strong> " . session_id() . "</p>";
echo "<p><strong>Session Status:</strong> " . session_status() . "</p>";
echo "<p><strong>Session Variables:</strong></p>";
echo "<pre>";
print_r($_SESSION);
echo "</pre>";

echo "<h3>Verificación de Autenticación</h3>";
if (!isset($_SESSION['usuario_id']) || !isset($_SESSION['usuario_tipo']) || $_SESSION['usuario_tipo'] != 'admin') {
    echo "<p style='color: red;'>❌ NO AUTENTICADO - No hay sesión de administrador activa</p>";
    echo "<p><a href='../login.php'>Ir a Login</a></p>";
} else {
    echo "<p style='color: green;'>✅ AUTENTICADO - Sesión de administrador activa</p>";
    echo "<p><strong>Usuario ID:</strong> " . $_SESSION['usuario_id'] . "</p>";
    echo "<p><strong>Usuario Nombre:</strong> " . $_SESSION['usuario_nombre'] . "</p>";
    echo "<p><strong>Usuario Tipo:</strong> " . $_SESSION['usuario_tipo'] . "</p>";
    
    echo "<h3>Prueba de get_reservacion.php</h3>";
    echo "<button onclick='testGetReservacion()'>Probar get_reservacion.php</button>";
    echo "<div id='result'></div>";
}
?>

<script>
function testGetReservacion() {
    fetch('get_reservacion.php?id=4')
        .then(response => response.json())
        .then(data => {
            document.getElementById('result').innerHTML = '<h4>Resultado:</h4><pre>' + JSON.stringify(data, null, 2) + '</pre>';
        })
        .catch(error => {
            document.getElementById('result').innerHTML = '<h4>Error:</h4><pre>' + error + '</pre>';
        });
}
</script>