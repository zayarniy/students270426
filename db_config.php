<?php
// db_config.php - Подключение к базе данных
session_start();

/*localhost
$host = '127.0.0.1';
$port = '3306';
$dbname = 'students270426';
$username = 'root';
$password = '';
*/
//server
$host = '127.0.0.1';
$port = '3308';
$dbname = 'host1340522_students270426';
$username = 'host1340522_user26';
$password = 'a32d3bd4';

try {
    $pdo = new PDO(
        "mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4",
        $username,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false
        ]
    );
} catch(PDOException $e) {
    die("Ошибка подключения к базе данных: " . $e->getMessage());
}

// Функция проверки авторизации
function isAuthenticated() {
    return isset($_SESSION['user_authenticated']) && $_SESSION['user_authenticated'] === true;
}

// Функция проверки пароля
function checkPassword($inputPassword) {
    $configFile = __DIR__ . '/config.php';
    if (file_exists($configFile)) {
        $config = include $configFile;
        $storedHash = $config['admin_password_hash'] ?? '';
        return password_verify($inputPassword, $storedHash);
    }
    return false;
}
?>