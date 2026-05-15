<?php
require_once 'db_config.php';

// Если уже авторизован, перенаправляем на главную
if (isAuthenticated()) {
    header('Location: index.php');
    exit;
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $inputPassword = $_POST['password'] ?? '';
    
    if (checkPassword($inputPassword)) {
        $_SESSION['user_authenticated'] = true;
        header('Location: index.php');
        exit;
    } else {
        $error = 'Неверный пароль!';
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Вход - Мои студенты</title>
    <link rel="icon" type="image/png" sizes="32x32" href="icon32.png">
    <link rel="manifest" href="manifest.json">    
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
        }
        .login-card {
            background: white;
            border-radius: 30px;
            padding: 2rem 1.5rem;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            max-width: 400px;
            width: 90%;
            margin: 1rem;
        }
        .login-icon {
            text-align: center;
            font-size: 4rem;
            margin-bottom: 1rem;
        }
        .btn-login {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            padding: 12px;
            font-size: 1.1rem;
            font-weight: 600;
            width: 100%;
        }
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 15px rgba(0,0,0,0.2);
        }
        @media (max-width: 480px) {
            .login-card {
                padding: 1.5rem 1rem;
            }
            .login-icon {
                font-size: 3rem;
            }
        }
    </style>
</head>
<body>
    <div class="login-card">
        <div class="login-icon">
            🎓
        </div>
        <h3 class="text-center mb-4">Мои студенты</h3>
        <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($error); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <form method="POST">
            <div class="mb-3">
                <label for="password" class="form-label">Введите пароль</label>
                <input type="password" class="form-control form-control-lg" id="password" name="password" required autofocus>
            </div>
            <button type="submit" class="btn btn-primary btn-login">Войти</button>
        </form>
        <div class="text-center mt-3">
            <small class="text-muted">Демо-версия приложения</small>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>