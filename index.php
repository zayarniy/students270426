<?php
require_once 'db_config.php';

// Проверка авторизации
if (!isAuthenticated()) {
    header('Location: login.php');
    exit;
}

// Ссылки на модули (можно редактировать вручную)
$modules = [
    [
        'name' => 'Урок',
        'description' => 'Создание уроков с кодом, посещаемостью и эмоциями',
        'icon' => '📚',
        'url' => 'lessons_management.php',
        'color' => '#4CAF50'
    ],
    [
        'name' => 'Просмотр уроков',
        'description' => 'Просмотр, редактирование, эмоции, управление иконками',
        'icon' => '📋',
        'url' => 'lesson_view.php',
        'color' => '#607D8B'
    ],
    [
        'name' => 'Просмотр информации',
        'description' => 'Просмотр информации о студентах',
        'icon' => '👁️',
        'url' => 'students_view.php',
        'color' => '#2196F3'
    ],
    [
        'name' => 'Иконки по событиям',
        'description' => 'Назначение иконок студентам за конкретные события',
        'icon' => '🏅',
        'url' => 'assign_icons_by_event.php',
        'color' => '#FF5722'
    ],
    [
        'name' => 'Календарь событий',
        'description' => 'Управление событиями для групп',
        'icon' => '📅',
        'url' => 'events_management.php',
        'color' => '#FF9800'
    ],
    [
        'name' => 'Экспорт в CSV',
        'description' => 'Экспорт данных студентов и иконок в CSV файл',
        'icon' => '📤',
        'url' => 'export_csv.php',
        'color' => '#4CAF50'
    ],
    [
        'name' => 'Анализ иконок',
        'description' => 'Поиск студентов по выбранным иконкам (И/ИЛИ)',
        'icon' => '📊',
        'url' => 'icons_analysis.php',
        'color' => '#FF9800'
    ],
    [
        'name' => 'Управление группами',
        'description' => 'Создание и редактирование групп студентов',
        'icon' => '📚',
        'url' => 'groups_management.php',
        'color' => '#FF9800'
    ],

    [
        'name' => 'Банк событий',
        'description' => 'Шаблоны типовых событий для быстрого создания',
        'icon' => '🏦',
        'url' => 'event_bank.php',
        'color' => '#4CAF50'
    ],
    [
        'name' => 'Назначение иконок',
        'description' => 'Назначение и удаление иконок студентам',
        'icon' => '🏆',
        'url' => 'assign_icons.php',
        'color' => '#9C27B0'
    ],

    [
        'name' => 'Управление студентами',
        'description' => 'Добавление, удаление и редактирование студентов',
        'icon' => '👥',
        'url' => 'students_management.php',
        'color' => '#4CAF50'
    ],
    [
        'name' => 'Управление иконками',
        'description' => 'Добавление и редактирование иконок',
        'icon' => '🏆',
        'url' => 'icons_management.php',
        'color' => '#FF5722'
    ],
    [
        'name' => 'Настройки',
        'description' => 'Настройка пароля и системы',
        'icon' => '⚙️',
        'url' => 'admin.php',
        'color' => '#607D8B'
    ]
];
?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=yes">
    <title>Мои студенты - Главная</title>
    <link rel="icon" type="image/png" sizes="32x32" href="icon32.png">
    <link rel="manifest" href="/students270426/manifest.json">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: #f5f5f5;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            padding-bottom: 80px;
        }

        /* Mobile First стили */
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 1.5rem 1rem;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        .header h1 {
            font-size: 1.5rem;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .header p {
            font-size: 0.85rem;
            margin: 0.5rem 0 0 0;
            opacity: 0.9;
        }

        .user-info {
            position: absolute;
            top: 1rem;
            right: 1rem;
            display: flex;
            gap: 10px;
        }

        .logout-btn {
            background: rgba(255, 255, 255, 0.2);
            border: none;
            color: white;
            padding: 5px 12px;
            border-radius: 20px;
            font-size: 0.85rem;
            text-decoration: none;
            transition: all 0.3s;
        }

        .logout-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            color: white;
        }

        .container-custom {
            padding: 1rem;
            max-width: 600px;
            margin: 0 auto;
        }

        /* Карточки модулей для мобильных устройств */
        .module-card {
            background: white;
            border-radius: 20px;
            padding: 1.25rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            transition: all 0.3s ease;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 1rem;
            text-decoration: none;
            color: inherit;
            border: 1px solid #e0e0e0;
        }

        .module-card:active {
            transform: scale(0.98);
            background: #f8f8f8;
        }

        .module-icon {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2rem;
            flex-shrink: 0;
        }

        .module-content {
            flex: 1;
        }

        .module-content h3 {
            font-size: 1.1rem;
            margin: 0 0 5px 0;
            font-weight: 600;
        }

        .module-content p {
            font-size: 0.85rem;
            margin: 0;
            color: #666;
            line-height: 1.3;
        }

        .module-arrow {
            font-size: 1.2rem;
            color: #ccc;
            flex-shrink: 0;
        }

        /* Статистика */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 0.75rem;
            margin-bottom: 1.5rem;
        }

        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 1rem;
            text-align: center;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .stat-number {
            font-size: 1.8rem;
            font-weight: bold;
            color: #667eea;
        }

        .stat-label {
            font-size: 0.8rem;
            color: #666;
            margin-top: 5px;
        }

        /* Планшетная версия */
        @media (min-width: 768px) {
            .container-custom {
                max-width: 800px;
            }

            .module-card {
                padding: 1.5rem;
            }

            .module-icon {
                width: 70px;
                height: 70px;
                font-size: 2.2rem;
            }

            .module-content h3 {
                font-size: 1.2rem;
            }

            .stats-grid {
                grid-template-columns: repeat(4, 1fr);
                gap: 1rem;
            }
        }

        /* Десктопная версия */
        @media (min-width: 1024px) {
            .container-custom {
                max-width: 1000px;
            }

            .module-card:hover {
                transform: translateY(-3px);
                box-shadow: 0 8px 20px rgba(0, 0, 0, 0.1);
            }
        }

        .footer-nav {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            background: white;
            border-top: 1px solid #e0e0e0;
            padding: 0.75rem;
            display: flex;
            justify-content: space-around;
            box-shadow: 0 -2px 10px rgba(0, 0, 0, 0.05);
            z-index: 1000;
        }

        .nav-item {
            text-align: center;
            text-decoration: none;
            color: #999;
            font-size: 0.7rem;
            flex: 1;
            transition: all 0.3s;
        }

        .nav-item.active {
            color: #667eea;
        }

        .nav-icon {
            font-size: 1.3rem;
            display: block;
            margin-bottom: 3px;
        }

        @media (min-width: 768px) {
            .footer-nav {
                display: none;
            }
        }
    </style>
</head>

<body>
    <div class="header">
        <div class="user-info">
            <a href="logout.php" class="logout-btn">Выйти</a>
        </div>
        <div class="container-custom" style="padding: 0;">
            <h1>
                <span>🎓</span>
                Мои студенты
            </h1>
            <p>Управление студентами и их достижениями</p>
        </div>
    </div>

    <div class="container-custom">
        <?php
        // Получаем статистику
        try {
            $stmt = $pdo->query("SELECT COUNT(*) as total FROM students");
            $studentsCount = $stmt->fetch()['total'];

            $stmt = $pdo->query("SELECT COUNT(*) as total FROM `groups`");
            $groupsCount = $stmt->fetch()['total'];

            $stmt = $pdo->query("SELECT COUNT(*) as total FROM calendar_events WHERE event_date >= CURDATE()");
            $upcomingEvents = $stmt->fetch()['total'];
        } catch (PDOException $e) {
            $studentsCount = 0;
            $groupsCount = 0;
            $upcomingEvents = 0;
        }
        ?>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?php echo $studentsCount; ?></div>
                <div class="stat-label">Студентов</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $groupsCount; ?></div>
                <div class="stat-label">Групп</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $upcomingEvents; ?></div>
                <div class="stat-label">Предстоящих событий</div>
            </div>
            <div class="stat-card">
                <div class="stat-number">🏆</div>
                <div class="stat-label">Иконок</div>
            </div>
        </div>

        <h5 class="mb-3" style="font-weight: 600;">Модули приложения</h5>

        <?php foreach ($modules as $module): ?>
            <a href="<?php echo htmlspecialchars($module['url']); ?>" class="module-card">
                <div class="module-icon"
                    style="background: linear-gradient(135deg, <?php echo $module['color']; ?> 0%, <?php echo $module['color']; ?>CC 100%);">
                    <?php echo $module['icon']; ?>
                </div>
                <div class="module-content">
                    <h3><?php echo htmlspecialchars($module['name']); ?></h3>
                    <p><?php echo htmlspecialchars($module['description']); ?></p>
                </div>
                <div class="module-arrow">→</div>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Нижняя навигация для мобильных устройств -->
    <div class="footer-nav">
        <?php foreach ($modules as $index => $module): ?>
            <a href="<?php echo htmlspecialchars($module['url']); ?>" class="nav-item">
                <span class="nav-icon"><?php echo $module['icon']; ?></span>
                <span><?php echo htmlspecialchars($module['name']); ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>