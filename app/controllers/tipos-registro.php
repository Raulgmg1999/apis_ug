<?php
// CONFIGURACIÓN CRÍTICA: Aplicar configuración de sesiones ANTES de session_start()
require_once '../../config/session_config.php';
session_start();

$mensaje = '';
if (isset($_SESSION['mensaje'])) {
    $mensaje = $_SESSION['mensaje'];
    unset($_SESSION['mensaje']);
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tipos de Registro - Ecosistema VIDA UG</title>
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
        }
        .navbar-brand {
            font-weight: bold;
            color: white;
        }
        .navbar-brand span {
            color: var(--ug-gold);
        }
        .hero-section {
            background: linear-gradient(rgba(0, 0, 0, 0), rgba(0, 0, 0, 0)), url('../../public/assets/img/Portada APIS UG.png');
            background-size: cover;
            background-position: center;
            color: white;
            padding: 100px 0;
            margin-bottom: 30px;
        }
        .hero-title {
            font-size: 2.2rem;
            font-weight: bold;
            margin-bottom: 20px;
        }
        .hero-subtitle {
            font-size: 1.2rem;
            margin-bottom: 30px;
        }
        .hero-text-container {
            background: rgba(0, 0, 0, 0.6);
            padding: 30px;
            border-radius: 15px;
            box-shadow: 0 0.5rem 1rem rgba(0, 0, 0, 0.3);
            display: inline-block;
            margin-bottom: 20px;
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
        .btn-outline-primary {
            color: var(--ug-blue);
            border-color: var(--ug-blue);
        }
        .btn-outline-primary:hover {
            background-color: var(--ug-blue);
            color: white;
        }
        footer {
            background: linear-gradient(rgba(0, 0, 0, 0), rgba(0, 0, 0, 0)), url('../../public/assets/img/Material  nuevo sistema/Portadas y botones/Pie de página.png');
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
        }
        
        footer .container {
            width: 100%;
            max-width: 100%;
            padding-left: 0;
            padding-right: 0;
        }
        .alert {
            border-radius: 10px;
        }
    </style>
</head>
<body>

     <header class="py-3" style="background-color: #202c53;">
        <div class="container text-center">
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
                </ul>
            </nav>
        </div>
    </header>

    <?php if (!empty($mensaje)): ?>
    <div class="container mt-3">
        <div class="alert alert-info alert-dismissible fade show" role="alert">
            <?php echo $mensaje; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    </div>
    <?php endif; ?>


    <section class="hero-section text-center">
        <div class="container">
            <div class="hero-text-container">
                <h1 class="hero-title">Seleccione su Tipo de Registro</h1>
                <p class="hero-subtitle">Elija la opción que mejor se adapte a su perfil para acceder al Ecosistema VIDA UG</p>
            </div>
        </div>
    </section>


    <section class="container mb-5">
        <div class="row justify-content-center">

            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0">Usuario Institucional</h5>
                    </div>
                    <div class="card-body">
                        <p>Para estudiantes, profesores y personal administrativo de la Universidad de Guanajuato.</p>
                        <ul class="list-group list-group-flush mb-3">
                            <li class="list-group-item"><i class="fas fa-check text-success me-2"></i> Acceso con correo institucional @ugto.mx</li>
                            <li class="list-group-item"><i class="fas fa-check text-success me-2"></i> Validación automática</li>
                            <li class="list-group-item"><i class="fas fa-check text-success me-2"></i> Acceso a recursos exclusivos</li>
                        </ul>
                        <a href="registro.php?tipo=institucional" class="btn btn-primary w-100">Registrarse como Usuario Institucional</a>
                    </div>
                </div>
            </div>

            <div class="col-md-6">
                <div class="card mb-4">
                    <div class="card-header">
                        <h5 class="mb-0">Usuario Externo</h5>
                    </div>
                    <div class="card-body">
                        <p>Para colaboradores, visitantes y personas interesadas en los servicios de la Universidad.</p>
                        <ul class="list-group list-group-flush mb-3">
                            <li class="list-group-item"><i class="fas fa-check text-success me-2"></i> Registro con cualquier correo electrónico</li>
                            <li class="list-group-item"><i class="fas fa-check text-success me-2"></i> Proceso de validación por administrador</li>
                            <li class="list-group-item"><i class="fas fa-check text-success me-2"></i> Acceso a recursos públicos</li>
                        </ul>
                        <a href="registro.php?tipo=externo" class="btn btn-outline-primary w-100">Registrarse como Usuario Externo</a>
                    </div>
                </div>
            </div>
        </div>
        <div class="text-center mt-4">
            <a href="../../index.php" class="btn btn-outline-secondary">Volver al Inicio</a>
        </div>
    </section>


    <footer class="text-center">
        <div class="container-fluid">
            <div class="row">
                <div class="col-12">
                    <img src="../../public/assets/img/Logos/VIDAUG.png" alt="Ecosistema VIDA UG" style="max-width: 320px; width: 100%; height: auto; margin-bottom: 10px; display: block; margin-left: auto; margin-right: auto;">
                </div>
            </div>
        </div>
    </footer>


    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js" defer></script>
</body>
</html>