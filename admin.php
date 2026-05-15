<?php
require_once 'db_config.php';

// Проверяем, установлен ли уже пароль
$configFile = __DIR__ . '/config.php';
$isPasswordSet = file_exists($configFile);

$message = '';
$messageType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $newPassword = $_POST['new_password'] ?? '';
    $confirmPassword = $_POST['confirm_password'] ?? '';

    if (strlen($newPassword) < 4) {
        $message = 'Пароль должен содержать минимум 4 символа!';
        $messageType = 'danger';
    } elseif ($newPassword !== $confirmPassword) {
        $message = 'Пароли не совпадают!';
        $messageType = 'danger';
    } else {
        $hash = password_hash($newPassword, PASSWORD_DEFAULT);
        $configContent = "<?php\n// config.php - Автоматически сгенерирован\n// Дата создания: " . date('Y-m-d H:i:s') . "\n\nreturn [\n    'admin_password_hash' => '$hash'\n];\n?>";

        if (file_put_contents($configFile, $configContent)) {
            $message = 'Пароль успешно установлен! Теперь вы можете войти в систему.';
            $messageType = 'success';
            $isPasswordSet = true;

            // Перенаправляем на страницу входа через 2 секунды
            echo "<meta http-equiv='refresh' content='2;url=login.php'>";
        } else {
            $message = 'Ошибка при сохранении пароля. Проверьте права на запись.';
            $messageType = 'danger';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title>Настройка пароля - Мои студенты</title>
    <link rel="icon" type="image/png" sizes="32x32" href="icon32.png">
    <link rel="manifest" href="/students270426/manifest.json">    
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

        .admin-card {
            background: white;
            border-radius: 30px;
            padding: 2rem 1.5rem;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            max-width: 450px;
            width: 90%;
            margin: 1rem;
        }

        .btn-primary {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            padding: 12px;
            font-size: 1rem;
            font-weight: 600;
        }

        .info-box {
            background: #f8f9fa;
            border-left: 4px solid #667eea;
            padding: 1rem;
            font-size: 0.9rem;
        }

        @media (max-width: 480px) {
            .admin-card {
                padding: 1.5rem 1rem;
            }
        }
    </style>
</head>

<body>
    <div class="admin-card">
        <div class="text-center mb-4">
            <div style="font-size: 3rem;">🔐</div>
            <h3>Настройка пароля доступа</h3>
            <p class="text-muted small">Установите пароль для входа в приложение</p>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $messageType; ?> alert-dismissible fade show" role="alert">
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($isPasswordSet && !isset($_POST['new_password'])): ?>
            <div class="info-box mb-3">
                ✅ Пароль уже установлен. <a href="login.php">Перейти к входу</a>
            </div>
        <?php endif; ?>

        <form method="POST">
            <div class="mb-3">
                <label for="new_password" class="form-label">Новый пароль</label>
                <input type="password" class="form-control form-control-lg" id="new_password" name="new_password"
                    required <?php echo $isPasswordSet ? 'placeholder="Введите новый пароль для смены"' : 'placeholder="Придумайте пароль"'; ?>>
            </div>
            <div class="mb-3">
                <label for="confirm_password" class="form-label">Подтверждение пароля</label>
                <input type="password" class="form-control form-control-lg" id="confirm_password"
                    name="confirm_password" required>
            </div>
            <button type="submit" class="btn btn-primary w-100">
                <?php echo $isPasswordSet ? 'Сменить пароль' : 'Установить пароль'; ?>
            </button>
        </form>

        <?php if ($isPasswordSet): ?>
            <hr>
            <div class="text-center">
                <a href="login.php" class="btn btn-outline-secondary w-100">Вернуться ко входу</a>
            </div>
        <?php endif; ?>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>