<?php
session_start();

// Si el usuario ya está logueado, lo redirige al panel principal
if (isset($_SESSION['id_usuario'])) {
    header('Location: index.php');
    exit();
}

require_once '../config/database.php';

$error_message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $error_message = 'Por favor, introduce tu email y contraseña.';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM Usuarios WHERE email = ? AND activo = 1');
        $stmt->execute([$email]);
        $usuario = $stmt->fetch();

        if ($usuario && password_verify($password, $usuario['password_hash'])) {
            $_SESSION['id_usuario'] = $usuario['id_usuario'];
            $_SESSION['nombre_completo'] = $usuario['nombre_completo'];
            $_SESSION['id_rol'] = $usuario['id_rol'];
            header('Location: index.php');
            exit();
        } else {
            $error_message = 'Email o contraseña incorrectos.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login Prodent</title>
    <script src="https://kit.fontawesome.com/8fb3d075c8.js" crossorigin="anonymous"></script>
    <script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
    <link rel="stylesheet" href="./css/style.css">
</head>
<body>
    <div class="container"> 
        <div class="forms-container">
            <div class="signin-signup">
                <!-- <h2 class="card-title text-center mb-4">Sistema de Gestión Integral</h2> -->
                <?php if ($error_message): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error_message); ?></div>
                <?php endif; ?>
                <form class="sign-in-form" action="login.php" method="POST">
                    <h2 class="title">Login</h2>
                    <div class="input-field">
                        <i class="fa-solid fa-envelope"></i>
                        <input type="email" id="email" name="email" placeholder="Email" required>
                    </div>
                    <div class="input-field">
                        <i class="fas fa-lock"></i>
                        <input type="password" name="password" id="password" placeholder="Password" required>
                    </div>
                    <input type="submit" name="accion" value="Ingresar" name="ingresar" class="btn solid">
                </form>
            </div>
        </div>
        
        <div class="panels-container">
            <div class="panel left-panel">
                <div class="content">
                    <h3>PRODENT</h3>
                    <p>
                        Aplicativo de gestión integral para clínicas dentales.
                    </p>
                </div>
                <img src="img/log.svg" class="image" alt="" />
            </div>
            <div class="panel right-panel">
                <div class="content">
                    <h3>Estas registrado?</h3>
                    <p>
                        ¡Inicia sesión ahora para disfrutar de todos nuestros increíbles beneficios exclusivos!
                    </p>
                    <button class="btn transparent" id="sign-in-btn">
                        Login
                    </button>
                </div>
                <img src="img/register.svg" class="image" alt="" />
            </div>
        </div>
    </div>

    <script src="./js/app.js"></script>
</body>
</html>