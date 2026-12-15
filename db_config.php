<?php
// db_config.php - Подключение к базе данных
session_start();

// $host = '127.0.0.1';
// $port = '3206';
// $dbname = 'students270426';
// $username = 'root';
// $password = '';

$host = '127.0.0.1';
$port = '3308';
$dbname = 'host1340522_students131026';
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
} catch (PDOException $e) {
    die("Ошибка подключения к базе данных: " . $e->getMessage());
}

/**
 * Проверка авторизации
 */
function isAuthenticated()
{
    return isset($_SESSION['user_id']) && $_SESSION['user_id'] > 0;
}

/**
 * Получить текущего пользователя
 */
function currentUser()
{
    if (!isAuthenticated())
        return null;
    return [
        'id' => $_SESSION['user_id'] ?? 0,
        'username' => $_SESSION['username'] ?? '',
        'full_name' => $_SESSION['user_full_name'] ?? '',
        'role' => $_SESSION['user_role'] ?? 'teacher',
    ];
}

/**
 * Проверка логина и пароля
 * @return array|false  данные пользователя или false
 */
function authenticateUser($pdo, $username, $password)
{
    try {
        $stmt = $pdo->prepare("
            SELECT id, username, password_hash, full_name, role, is_active
            FROM users
            WHERE username = ?
            LIMIT 1
        ");
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if (!$user)
            return false;
        if (!$user['is_active'])
            return false;
        if (!password_verify($password, $user['password_hash']))
            return false;

        // Обновляем last_login
        $stmt = $pdo->prepare("
            UPDATE users
            SET last_login_at = NOW(), last_login_ip = ?
            WHERE id = ?
        ");
        $stmt->execute([$_SERVER['REMOTE_ADDR'] ?? null, $user['id']]);

        return $user;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Сохранить пользователя в сессии
 */
function loginUser($user)
{
    $_SESSION['user_id'] = (int) $user['id'];
    $_SESSION['username'] = $user['username'];
    $_SESSION['user_full_name'] = $user['full_name'];
    $_SESSION['user_role'] = $user['role'];
    $_SESSION['user_name'] = $user['full_name'] ?: $user['username']; // совместимость с существующим кодом
}

/**
 * Выход
 */
function logoutUser()
{
    $_SESSION = [];
    if (ini_get("session.use_cookies")) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params["path"],
            $params["domain"],
            $params["secure"],
            $params["httponly"]
        );
    }
    session_destroy();
}
?>