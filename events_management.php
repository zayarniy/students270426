<?php
require_once 'db_config.php';

if (!isAuthenticated()) {
    header('Location: login.php');
    exit;
}

// Обработка добавления события
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add') {
        $title = trim($_POST['title'] ?? 'Урок');
        $description = trim($_POST['description'] ?? '');
        $event_date = $_POST['event_date'] ?? '';
        $event_time = $_POST['event_time'] ?? '';
        $duration = intval($_POST['duration'] ?? 60);
        $group_id = intval($_POST['group_id'] ?? 0);

        if ($event_date && $group_id > 0) {
            try {
                $stmt = $pdo->prepare("INSERT INTO calendar_events (title, description, event_date, event_time, duration, group_id) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$title, $description, $event_date, $event_time ?: null, $duration, $group_id]);
                $success = "Событие успешно добавлено!";
            } catch (PDOException $e) {
                $error = "Ошибка: " . $e->getMessage();
            }
        } else {
            $error = "Заполните обязательные поля (Дата и Группа)!";
        }
    }

    // Обработка редактирования
    if ($_POST['action'] === 'edit') {
        $id = intval($_POST['event_id']);
        $title = trim($_POST['title'] ?? 'Урок');
        $description = trim($_POST['description'] ?? '');
        $event_date = $_POST['event_date'] ?? '';
        $event_time = $_POST['event_time'] ?? '';
        $duration = intval($_POST['duration'] ?? 60);
        $group_id = intval($_POST['group_id'] ?? 0);

        if ($event_date && $group_id > 0 && $id > 0) {
            try {
                $stmt = $pdo->prepare("UPDATE calendar_events SET title = ?, description = ?, event_date = ?, event_time = ?, duration = ?, group_id = ? WHERE id = ?");
                $stmt->execute([$title, $description, $event_date, $event_time ?: null, $duration, $group_id, $id]);
                $success = "Событие успешно обновлено!";
            } catch (PDOException $e) {
                $error = "Ошибка: " . $e->getMessage();
            }
        } else {
            $error = "Заполните обязательные поля!";
        }
    }

    // Обработка удаления
    if ($_POST['action'] === 'delete') {
        $id = intval($_POST['event_id']);
        $forceDelete = isset($_POST['force_delete']) && $_POST['force_delete'] === '1';
        $deleteIcons = isset($_POST['delete_icons']) && $_POST['delete_icons'] === '1';

        try {
            // Проверяем, есть ли связанные иконки
            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM student_icons_history WHERE event_id = ?");
            $stmt->execute([$id]);
            $iconsCount = $stmt->fetch()['count'];

            if ($iconsCount > 0) {
                if ($forceDelete) {
                    // Пользователь подтвердил удаление с иконками
                    if ($deleteIcons) {
                        // Удаляем связанные иконки
                        $stmt = $pdo->prepare("DELETE FROM student_icons_history WHERE event_id = ?");
                        $stmt->execute([$id]);
                    } else {
                        // Оставляем иконки, но отвязываем их от события (event_id = NULL)
                        $stmt = $pdo->prepare("UPDATE student_icons_history SET event_id = NULL WHERE event_id = ?");
                        $stmt->execute([$id]);
                    }
                } else {
                    // Первая попытка - предупреждение
                    $error = "WARNING_ICONS_EXIST";
                    $errorEventId = $id;
                    $errorIconsCount = $iconsCount;
                }
            }

            // Если нет предупреждения - удаляем
            if (!isset($error) || $error !== "WARNING_ICONS_EXIST") {
                $stmt = $pdo->prepare("DELETE FROM calendar_events WHERE id = ?");
                $stmt->execute([$id]);
                $success = "Событие удалено!" . ($iconsCount > 0 && $deleteIcons ? " (вместе с $iconsCount иконками)" : "");
            }
        } catch (PDOException $e) {
            $error = "Ошибка: " . $e->getMessage();
        }
    }

    // Массовое удаление
    if ($_POST['action'] === 'mass_delete') {
        $ids = $_POST['event_ids'] ?? [];
        $forceDelete = isset($_POST['force_delete']) && $_POST['force_delete'] === '1';
        $deleteIcons = isset($_POST['delete_icons']) && $_POST['delete_icons'] === '1';

        if (!empty($ids)) {
            $deleted = 0;
            $errors = [];
            $warningEvents = [];

            foreach ($ids as $id) {
                try {
                    // Проверяем связанные иконки
                    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM student_icons_history WHERE event_id = ?");
                    $stmt->execute([$id]);
                    $iconsCount = $stmt->fetch()['count'];

                    if ($iconsCount > 0 && !$forceDelete) {
                        // Собираем события с иконками для предупреждения
                        $stmt = $pdo->prepare("SELECT title FROM calendar_events WHERE id = ?");
                        $stmt->execute([$id]);
                        $eventTitle = $stmt->fetch()['title'] ?? "ID $id";
                        $warningEvents[] = [
                            'id' => $id,
                            'title' => $eventTitle,
                            'icons_count' => $iconsCount
                        ];
                    } else {
                        // Удаляем или отвязываем иконки
                        if ($iconsCount > 0) {
                            if ($deleteIcons) {
                                $stmt = $pdo->prepare("DELETE FROM student_icons_history WHERE event_id = ?");
                                $stmt->execute([$id]);
                            } else {
                                $stmt = $pdo->prepare("UPDATE student_icons_history SET event_id = NULL WHERE event_id = ?");
                                $stmt->execute([$id]);
                            }
                        }
                        
                        $stmt = $pdo->prepare("DELETE FROM calendar_events WHERE id = ?");
                        $stmt->execute([$id]);
                        $deleted++;
                    }
                } catch (PDOException $e) {
                    $errors[] = "Ошибка при удалении ID $id";
                }
            }

            if (!empty($warningEvents)) {
                // Есть события с иконками - показываем предупреждение
                $_SESSION['mass_delete_warning'] = [
                    'events' => $warningEvents,
                    'all_ids' => $ids
                ];
                $error = "WARNING_MASS_ICONS_EXIST";
            } else {
                $success = "Удалено событий: $deleted";
                if (!empty($errors)) {
                    $error = implode('<br>', $errors);
                }
            }
        } else {
            $error = "Не выбраны события для удаления";
        }
    }
}

// Фильтрация
$selectedGroup = isset($_GET['group_id']) ? intval($_GET['group_id']) : 0;
$dateFrom = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-d', strtotime('-30 days'));
$dateTo = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d', strtotime('+60 days'));
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

// Получение списка групп
$groups = [];
try {
    $stmt = $pdo->query("SELECT * FROM `groups` ORDER BY name");
    $groups = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Ошибка загрузки групп: " . $e->getMessage();
}

// Получение списка событий
$events = [];
try {
    $sql = "SELECT e.*, g.name as group_name,
            (SELECT COUNT(*) FROM student_icons_history sih WHERE sih.event_id = e.id) as icons_count
            FROM calendar_events e 
            LEFT JOIN `groups` g ON e.group_id = g.id 
            WHERE e.event_date BETWEEN ? AND ?";
    $params = [$dateFrom, $dateTo];

    if ($selectedGroup > 0) {
        $sql .= " AND e.group_id = ?";
        $params[] = $selectedGroup;
    }

    if ($search) {
        $sql .= " AND (e.title LIKE ? OR e.description LIKE ?)";
        $likeSearch = "%$search%";
        $params[] = $likeSearch;
        $params[] = $likeSearch;
    }

    $sql .= " ORDER BY e.event_date ASC, e.event_time ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $events = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Ошибка загрузки событий: " . $e->getMessage();
}

// Статистика
$stats = [];
try {
    $stmt = $pdo->query("
        SELECT 
            COUNT(*) as total,
            COUNT(DISTINCT group_id) as groups_count,
            SUM(CASE WHEN event_date >= CURDATE() THEN 1 ELSE 0 END) as upcoming
        FROM calendar_events
    ");
    $stats = $stmt->fetch();
} catch (PDOException $e) {
    $stats = ['total' => 0, 'groups_count' => 0, 'upcoming' => 0];
}

// Получаем данные о предупреждении массового удаления
$massDeleteWarning = null;
if (isset($_SESSION['mass_delete_warning'])) {
    $massDeleteWarning = $_SESSION['mass_delete_warning'];
    unset($_SESSION['mass_delete_warning']);
}
?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=yes">
    <title>Управление событиями - Мои студенты</title>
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
            padding-bottom: 70px;
        }

        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 1rem;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
        }

        .header-content {
            max-width: 600px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .header h1 {
            font-size: 1.3rem;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .back-btn {
            background: rgba(255, 255, 255, 0.2);
            border: none;
            color: white;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.9rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.3s;
        }

        .back-btn:hover {
            background: rgba(255, 255, 255, 0.3);
            color: white;
        }

        .container-custom {
            max-width: 600px;
            margin: 0 auto;
            padding: 1rem;
        }

        /* Статистика */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 0.75rem;
            margin-bottom: 1rem;
        }

        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 0.8rem;
            text-align: center;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .stat-number {
            font-size: 1.5rem;
            font-weight: bold;
            color: #667eea;
        }

        .stat-label {
            font-size: 0.7rem;
            color: #666;
            margin-top: 5px;
        }

        /* Панель фильтров */
        .filters-panel {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .date-range {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px;
            margin-bottom: 12px;
        }

        .date-input {
            padding: 8px 10px;
            border: 1px solid #ddd;
            border-radius: 10px;
            font-size: 0.85rem;
        }

        .search-box {
            display: flex;
            gap: 8px;
            margin-bottom: 12px;
        }

        .search-input {
            flex: 1;
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 10px;
            font-size: 0.9rem;
        }

        .group-filter {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .group-btn {
            padding: 5px 12px;
            background: #f0f0f0;
            border: none;
            border-radius: 20px;
            font-size: 0.8rem;
            cursor: pointer;
            transition: all 0.2s;
        }

        .group-btn.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        /* Карточка события */
        .event-card {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            margin-bottom: 0.75rem;
            transition: all 0.3s;
            border-left: 4px solid #667eea;
            position: relative;
        }

        .event-card.selected {
            background: #e8eaf6;
            border-left-color: #764ba2;
        }

        .event-card.has-icons {
            border-left-color: #ff9800;
        }

        .event-header {
            display: flex;
            align-items: flex-start;
            justify-content: space-between;
            margin-bottom: 8px;
        }

        .event-checkbox {
            margin-right: 12px;
            margin-top: 2px;
        }

        .event-title {
            font-weight: 600;
            font-size: 1rem;
            flex: 1;
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .event-badge {
            background: #667eea;
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
        }

        .event-badge-warning {
            background: #ff9800;
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            display: inline-flex;
            align-items: center;
            gap: 4px;
        }

        .event-datetime {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 8px;
            font-size: 0.85rem;
            color: #666;
        }

        .event-date {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .event-time {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .event-duration {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .event-group {
            background: #e8eaf6;
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 0.75rem;
            color: #667eea;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            margin-bottom: 8px;
        }

        .event-description {
            font-size: 0.8rem;
            color: #888;
            margin-top: 8px;
            padding-top: 8px;
            border-top: 1px solid #f0f0f0;
        }

        .event-actions {
            display: flex;
            gap: 8px;
            margin-top: 10px;
            justify-content: flex-end;
        }

        .icon-btn {
            background: none;
            border: none;
            padding: 6px 10px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 0.85rem;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .icon-btn:active {
            transform: scale(0.95);
        }

        .btn-edit {
            background: #e3f2fd;
            color: #1976d2;
        }

        .btn-delete {
            background: #ffebee;
            color: #f44336;
        }

        /* Панель действий */
        .action-bar {
            background: white;
            border-radius: 16px;
            padding: 0.8rem;
            margin-bottom: 1rem;
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .action-btn {
            flex: 1;
            padding: 8px;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.2s;
        }

        .btn-add {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        .btn-mass-delete {
            background: #F44336;
            color: white;
        }

        .btn-clear-filters {
            background: #757575;
            color: white;
        }

        /* Модальное окно */
        .modal-custom {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }

        .modal-custom.active {
            display: flex;
        }

        .modal-content {
            background: white;
            border-radius: 24px;
            max-width: 500px;
            width: 100%;
            max-height: 90vh;
            overflow-y: auto;
            animation: slideUp 0.3s ease;
        }

        @keyframes slideUp {
            from {
                transform: translateY(50px);
                opacity: 0;
            }

            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        .modal-header {
            padding: 1.2rem;
            border-bottom: 1px solid #e0e0e0;
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            background: white;
            border-radius: 24px 24px 0 0;
        }

        .modal-header h3 {
            margin: 0;
            font-size: 1.1rem;
        }

        .modal-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #999;
            padding: 0;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 15px;
        }

        .modal-body {
            padding: 1.2rem;
        }

        .form-group {
            margin-bottom: 1rem;
        }

        .form-label {
            display: block;
            margin-bottom: 0.4rem;
            font-weight: 500;
            font-size: 0.85rem;
        }

        .form-control,
        .form-select {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 10px;
            font-size: 0.9rem;
        }

        .form-control:focus,
        .form-select:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .btn-submit {
            width: 100%;
            padding: 10px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
        }

        /* Алерты */
        .alert-custom {
            position: fixed;
            top: 70px;
            left: 1rem;
            right: 1rem;
            max-width: 600px;
            margin: 0 auto;
            z-index: 1500;
            animation: slideDown 0.3s ease;
        }

        @keyframes slideDown {
            from {
                transform: translateY(-100px);
                opacity: 0;
            }

            to {
                transform: translateY(0);
                opacity: 1;
            }
        }

        /* Пустое состояние */
        .empty-state {
            text-align: center;
            padding: 2rem;
            background: white;
            border-radius: 20px;
        }

        .empty-icon {
            font-size: 3rem;
            margin-bottom: 0.5rem;
        }

        /* Планшет */
        @media (min-width: 768px) {
            .container-custom {
                max-width: 800px;
            }

            .stats-grid {
                grid-template-columns: repeat(4, 1fr);
            }
        }

        .select-all {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 12px;
            padding: 8px;
            background: #f8f9fa;
            border-radius: 12px;
            font-size: 0.85rem;
        }

        .fab-button {
            position: fixed;
            bottom: 80px;
            right: 20px;
            width: 56px;
            height: 56px;
            border-radius: 28px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            font-size: 1.8rem;
            display: flex;
            align-items: center;
            justify-content: center;
            cursor: pointer;
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
            z-index: 1000;
        }

        .fab-button:active {
            transform: scale(0.95);
        }

        /* Быстрые фильтры */
        .quick-filters {
            display: flex;
            gap: 8px;
            margin-top: 8px;
            flex-wrap: wrap;
        }

        .quick-filter-btn {
            background: #f0f0f0;
            border: none;
            padding: 4px 10px;
            border-radius: 15px;
            font-size: 0.75rem;
            cursor: pointer;
        }

        /* Модальное окно предупреждения */
        .warning-modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            z-index: 2100;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }

        .warning-modal.active {
            display: flex;
        }

        .warning-content {
            background: white;
            border-radius: 24px;
            max-width: 450px;
            width: 100%;
            animation: slideUp 0.3s ease;
            overflow: hidden;
        }

        .warning-header {
            padding: 1.5rem;
            background: linear-gradient(135deg, #ff9800 0%, #f57c00 100%);
            color: white;
            text-align: center;
        }

        .warning-header h3 {
            margin: 0;
            font-size: 1.2rem;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .warning-body {
            padding: 1.5rem;
        }

        .warning-text {
            font-size: 0.9rem;
            color: #333;
            margin-bottom: 1rem;
            line-height: 1.5;
        }

        .warning-list {
            max-height: 200px;
            overflow-y: auto;
            background: #fff3e0;
            border-radius: 12px;
            padding: 10px;
            margin-bottom: 1rem;
        }

        .warning-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 6px 0;
            border-bottom: 1px solid #ffe0b2;
            font-size: 0.85rem;
        }

        .warning-item:last-child {
            border-bottom: none;
        }

        .warning-option {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 12px;
            background: #f8f9fa;
            border-radius: 12px;
            margin-bottom: 10px;
            cursor: pointer;
            transition: all 0.2s;
        }

        .warning-option:hover {
            background: #e8eaf6;
        }

        .warning-option input[type="radio"] {
            margin-top: 3px;
            cursor: pointer;
        }

        .warning-option-info {
            flex: 1;
        }

        .warning-option-title {
            font-weight: 600;
            font-size: 0.9rem;
            margin-bottom: 3px;
        }

        .warning-option-desc {
            font-size: 0.75rem;
            color: #666;
        }

        .warning-buttons {
            display: flex;
            gap: 10px;
            padding: 1rem;
            border-top: 1px solid #e0e0e0;
        }

        .warning-btn {
            flex: 1;
            padding: 10px;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.2s;
            font-size: 0.9rem;
        }

        .warning-btn-cancel {
            background: #e0e0e0;
            color: #666;
        }

        .warning-btn-delete {
            background: #f44336;
            color: white;
        }

        .warning-btn-delete:hover {
            background: #d32f2f;
        }

        .warning-btn:active {
            transform: scale(0.98);
        }
    </style>
</head>

<body>
    <div class="header">
        <div class="header-content">
            <h1>
                <span>📅</span>
                События календаря
            </h1>
            <a href="index.php" class="back-btn">← Назад</a>
        </div>
    </div>

    <div class="container-custom">
        <?php if (isset($success)): ?>
            <div class="alert alert-success alert-custom" id="successAlert">
                <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($error) && $error !== "WARNING_ICONS_EXIST" && $error !== "WARNING_MASS_ICONS_EXIST"): ?>
            <div class="alert alert-danger alert-custom" id="errorAlert">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <!-- Статистика -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['total'] ?? 0; ?></div>
                <div class="stat-label">Всего событий</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['groups_count'] ?? 0; ?></div>
                <div class="stat-label">Групп</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['upcoming'] ?? 0; ?></div>
                <div class="stat-label">Предстоящих</div>
            </div>
            <div class="stat-card">
                <div class="stat-number">📊</div>
                <div class="stat-label">Активных</div>
            </div>
        </div>

        <!-- Панель фильтров -->
        <div class="filters-panel">
            <form method="GET" id="filterForm">
                <div class="date-range">
                    <input type="date" class="date-input" name="date_from"
                        value="<?php echo htmlspecialchars($dateFrom); ?>">
                    <input type="date" class="date-input" name="date_to"
                        value="<?php echo htmlspecialchars($dateTo); ?>">
                </div>

                <div class="search-box">
                    <input type="text" class="search-input" name="search"
                        placeholder="Поиск по названию или описанию..."
                        value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="btn btn-primary btn-sm" style="padding: 8px 15px;">🔍</button>
                </div>

                <div class="group-filter">
                    <button type="button" class="group-btn <?php echo $selectedGroup == 0 ? 'active' : ''; ?>"
                        onclick="setGroup(0)">Все группы</button>
                    <?php foreach ($groups as $group): ?>
                        <button type="button"
                            class="group-btn <?php echo $selectedGroup == $group['id'] ? 'active' : ''; ?>"
                            onclick="setGroup(<?php echo $group['id']; ?>)">
                            <?php echo htmlspecialchars($group['name']); ?>
                        </button>
                    <?php endforeach; ?>
                </div>

                <div class="quick-filters">
                    <button type="button" class="quick-filter-btn" onclick="setQuickFilter('today')">📅 Сегодня</button>
                    <button type="button" class="quick-filter-btn" onclick="setQuickFilter('tomorrow')">📆
                        Завтра</button>
                    <button type="button" class="quick-filter-btn" onclick="setQuickFilter('week')">📊 Эта
                        неделя</button>
                    <button type="button" class="quick-filter-btn" onclick="setQuickFilter('month')">🗓️ Этот
                        месяц</button>
                </div>

                <input type="hidden" name="group_id" id="group_id" value="<?php echo $selectedGroup; ?>">
            </form>
        </div>

        <!-- Панель действий -->
        <div class="action-bar">
            <button class="action-btn btn-add" onclick="openAddModal()">➕ Добавить событие</button>
            <button class="action-btn btn-mass-delete" onclick="massDelete()">🗑️ Массовое удаление</button>
            <button class="action-btn btn-clear-filters" onclick="clearFilters()">✖️ Сбросить фильтры</button>
        </div>

        <!-- Выделить все -->
        <?php if (!empty($events)): ?>
            <div class="select-all">
                <input type="checkbox" id="selectAllCheckbox" onchange="toggleSelectAll()">
                <label for="selectAllCheckbox">Выделить все события</label>
                <span class="ms-auto" id="selectedCount">Выбрано: 0</span>
            </div>
        <?php endif; ?>

        <!-- Список событий -->
        <form id="massDeleteForm" method="POST">
            <input type="hidden" name="action" value="mass_delete">
            <input type="hidden" name="force_delete" id="massForceDelete" value="0">
            <input type="hidden" name="delete_icons" id="massDeleteIcons" value="0">
            <div id="selectedIdsContainer"></div>
        </form>

        <?php if (empty($events)): ?>
            <div class="empty-state">
                <div class="empty-icon">📆</div>
                <h5>Нет событий</h5>
                <p class="text-muted small">Создайте первое событие или измените фильтры</p>
            </div>
        <?php else: ?>
            <?php foreach ($events as $event): ?>
                <div class="event-card <?php echo $event['icons_count'] > 0 ? 'has-icons' : ''; ?>" 
                     data-event-id="<?php echo $event['id']; ?>">
                    <div class="event-header">
                        <input type="checkbox" class="event-checkbox" data-id="<?php echo $event['id']; ?>"
                            onchange="updateSelectedCount()">
                        <div class="event-title">
                            <?php echo htmlspecialchars($event['title']); ?>
                            <?php if ($event['duration']): ?>
                                <span class="event-badge"><?php echo $event['duration']; ?> мин</span>
                            <?php endif; ?>
                            <?php if ($event['icons_count'] > 0): ?>
                                <span class="event-badge-warning" title="Этому событию назначены иконки">
                                    🏆 <?php echo $event['icons_count']; ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>

                    <div class="event-datetime">
                        <div class="event-date">
                            📅 <?php echo date('d.m.Y', strtotime($event['event_date'])); ?>
                        </div>
                        <?php if ($event['event_time']): ?>
                            <div class="event-time">
                                ⏰ <?php echo date('H:i', strtotime($event['event_time'])); ?>
                            </div>
                        <?php endif; ?>
                        <?php if ($event['duration']): ?>
                            <div class="event-duration">
                                ⏱️ <?php echo $event['duration']; ?> мин
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="event-group">
                        👥 <?php echo htmlspecialchars($event['group_name'] ?? 'Без группы'); ?>
                    </div>

                    <?php if ($event['description']): ?>
                        <div class="event-description">
                            <?php echo nl2br(htmlspecialchars($event['description'])); ?>
                        </div>
                    <?php endif; ?>

                    <div class="event-actions">
                        <button class="icon-btn btn-edit"
                            onclick="openEditModal(<?php echo htmlspecialchars(json_encode($event)); ?>)">
                            ✏️ Редактировать
                        </button>
                        <button class="icon-btn btn-delete"
                            onclick="confirmDelete(<?php echo $event['id']; ?>, '<?php echo htmlspecialchars($event['title']); ?>', <?php echo $event['icons_count']; ?>)">
                            🗑️ Удалить
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <button class="fab-button" onclick="openAddModal()">+</button>

    <!-- Модальное окно добавления/редактирования -->
    <div id="eventModal" class="modal-custom">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Добавить событие</h3>
                <button class="modal-close" onclick="closeModal()">×</button>
            </div>
            <div class="modal-body">
                <form id="eventForm" method="POST">
                    <input type="hidden" id="action" name="action" value="add">
                    <input type="hidden" id="event_id" name="event_id">

                    <div class="form-group">
                        <label class="form-label">Название события *</label>
                        <input type="text" class="form-control" id="title" name="title" value="Урок" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Группа *</label>
                        <select class="form-select" id="group_id_modal" name="group_id" required>
                            <option value="">Выберите группу</option>
                            <?php foreach ($groups as $group): ?>
                                <option value="<?php echo $group['id']; ?>"><?php echo htmlspecialchars($group['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Дата *</label>
                        <input type="date" class="form-control" id="event_date" name="event_date" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Время</label>
                        <input type="time" class="form-control" id="event_time" name="event_time">
                        <small class="text-muted">Необязательно</small>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Продолжительность (минуты)</label>
                        <input type="number" class="form-control" id="duration" name="duration" value="60" min="1"
                            max="1440">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Описание</label>
                        <textarea class="form-control" id="description" name="description" rows="2"
                            placeholder="Дополнительная информация о событии..."></textarea>
                    </div>

                    <button type="submit" class="btn-submit">Сохранить</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Модальное окно предупреждения об удалении -->
    <div id="warningModal" class="warning-modal">
        <div class="warning-content">
            <div class="warning-header">
                <h3>⚠️ Внимание!</h3>
            </div>
            <div class="warning-body">
                <div class="warning-text" id="warningText">
                    Этому событию назначены иконки. Выберите действие:
                </div>
                <div id="warningEventsList"></div>
                
                <label class="warning-option">
                    <input type="radio" name="delete_option" value="unlink" checked>
                    <div class="warning-option-info">
                        <div class="warning-option-title">🔗 Отвязать иконки</div>
                        <div class="warning-option-desc">Иконки останутся у студентов, но перестанут быть привязанными к событию</div>
                    </div>
                </label>
                
                <label class="warning-option">
                    <input type="radio" name="delete_option" value="delete_icons">
                    <div class="warning-option-info">
                        <div class="warning-option-title">🗑️ Удалить иконки вместе с событием</div>
                        <div class="warning-option-desc">Все иконки, назначенные за это событие, будут удалены</div>
                    </div>
                </label>
            </div>
            <div class="warning-buttons">
                <button class="warning-btn warning-btn-cancel" onclick="closeWarningModal()">Отмена</button>
                <button class="warning-btn warning-btn-delete" onclick="executeDelete()">Удалить</button>
            </div>
        </div>
    </div>

    <!-- Форма для удаления -->
    <form id="deleteForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" id="delete_event_id" name="event_id">
        <input type="hidden" id="delete_force" name="force_delete" value="0">
        <input type="hidden" id="delete_icons_flag" name="delete_icons" value="0">
    </form>

    <script>
        let selectedEvents = new Set();
        let pendingDeleteId = null;
        let pendingDeleteIsMass = false;
        let pendingMassIds = [];
        let massDeleteWarnings = <?php echo json_encode($massDeleteWarning); ?>;

        function setGroup(groupId) {
            document.getElementById('group_id').value = groupId;
            document.getElementById('filterForm').submit();
        }

        function setQuickFilter(filter) {
            const today = new Date();
            let from = '', to = '';

            if (filter === 'today') {
                from = to = today.toISOString().split('T')[0];
            } else if (filter === 'tomorrow') {
                const tomorrow = new Date(today);
                tomorrow.setDate(tomorrow.getDate() + 1);
                from = to = tomorrow.toISOString().split('T')[0];
            } else if (filter === 'week') {
                from = today.toISOString().split('T')[0];
                const nextWeek = new Date(today);
                nextWeek.setDate(nextWeek.getDate() + 7);
                to = nextWeek.toISOString().split('T')[0];
            } else if (filter === 'month') {
                from = today.toISOString().split('T')[0];
                const nextMonth = new Date(today);
                nextMonth.setMonth(nextMonth.getMonth() + 1);
                to = nextMonth.toISOString().split('T')[0];
            }

            document.querySelector('input[name="date_from"]').value = from;
            document.querySelector('input[name="date_to"]').value = to;
            document.getElementById('filterForm').submit();
        }

        function clearFilters() {
            document.querySelector('input[name="date_from"]').value = '';
            document.querySelector('input[name="date_to"]').value = '';
            document.querySelector('input[name="search"]').value = '';
            document.getElementById('group_id').value = '0';
            document.getElementById('filterForm').submit();
        }

        function openAddModal() {
            document.getElementById('modalTitle').textContent = 'Добавить событие';
            document.getElementById('action').value = 'add';
            document.getElementById('event_id').value = '';
            document.getElementById('title').value = 'Урок';
            document.getElementById('group_id_modal').value = '';
            document.getElementById('event_date').value = new Date().toISOString().split('T')[0];
            document.getElementById('event_time').value = '';
            document.getElementById('duration').value = '60';
            document.getElementById('description').value = '';
            document.getElementById('eventModal').classList.add('active');
        }

        function openEditModal(event) {
            document.getElementById('modalTitle').textContent = 'Редактировать событие';
            document.getElementById('action').value = 'edit';
            document.getElementById('event_id').value = event.id;
            document.getElementById('title').value = event.title;
            document.getElementById('group_id_modal').value = event.group_id;
            document.getElementById('event_date').value = event.event_date;
            document.getElementById('event_time').value = event.event_time || '';
            document.getElementById('duration').value = event.duration || '60';
            document.getElementById('description').value = event.description || '';
            document.getElementById('eventModal').classList.add('active');
        }

        function closeModal() {
            document.getElementById('eventModal').classList.remove('active');
        }

        function confirmDelete(id, title, iconsCount) {
            if (iconsCount > 0) {
                // Показываем предупреждение с выбором действия
                pendingDeleteId = id;
                pendingDeleteIsMass = false;
                
                document.getElementById('warningText').textContent = 
                    `Событию "${title}" назначено иконок: ${iconsCount}. Выберите действие:`;
                document.getElementById('warningEventsList').innerHTML = '';
                
                document.getElementById('warningModal').classList.add('active');
            } else {
                // Обычное удаление без иконок
                if (confirm(`Вы уверены, что хотите удалить событие "${title}"?\n\nЭто действие нельзя отменить.`)) {
                    document.getElementById('delete_event_id').value = id;
                    document.getElementById('delete_force').value = '0';
                    document.getElementById('delete_icons_flag').value = '0';
                    document.getElementById('deleteForm').submit();
                }
            }
        }

        function massDelete() {
            const selectedIds = getSelectedIds();
            if (selectedIds.length === 0) {
                alert('Выберите события для удаления');
                return;
            }

            // Проверяем, есть ли среди выбранных события с иконками
            let hasIcons = false;
            let totalIcons = 0;
            const eventsWithIcons = [];
            
            selectedIds.forEach(id => {
                const card = document.querySelector(`.event-card[data-event-id="${id}"]`);
                if (card && card.classList.contains('has-icons')) {
                    hasIcons = true;
                    const badge = card.querySelector('.event-badge-warning');
                    if (badge) {
                        const count = parseInt(badge.textContent.replace('🏆', '').trim()) || 0;
                        totalIcons += count;
                        const title = card.querySelector('.event-title').textContent.trim().split('  ')[0];
                        eventsWithIcons.push({ title: title, count: count });
                    }
                }
            });

            if (hasIcons) {
                // Показываем предупреждение для массового удаления
                pendingDeleteIsMass = true;
                pendingMassIds = selectedIds;
                
                document.getElementById('warningText').textContent = 
                    `Среди выбранных событий есть те, которым назначены иконки (всего: ${totalIcons}). Выберите действие:`;
                
                let listHtml = '<div class="warning-list">';
                eventsWithIcons.forEach(e => {
                    listHtml += `<div class="warning-item"><span>${e.title}</span><span>🏆 ${e.count}</span></div>`;
                });
                listHtml += '</div>';
                document.getElementById('warningEventsList').innerHTML = listHtml;
                
                document.getElementById('warningModal').classList.add('active');
            } else {
                // Обычное массовое удаление без иконок
                if (confirm(`Вы уверены, что хотите удалить ${selectedIds.length} событие(й)?\n\nЭто действие нельзя отменить.`)) {
                    executeMassDelete(selectedIds, false, false);
                }
            }
        }

        function closeWarningModal() {
            document.getElementById('warningModal').classList.remove('active');
            pendingDeleteId = null;
            pendingDeleteIsMass = false;
            pendingMassIds = [];
        }

        function executeDelete() {
            const deleteOption = document.querySelector('input[name="delete_option"]:checked').value;
            const deleteIcons = deleteOption === 'delete_icons';
            
            if (pendingDeleteIsMass) {
                // Массовое удаление
                executeMassDelete(pendingMassIds, true, deleteIcons);
            } else if (pendingDeleteId) {
                // Одиночное удаление
                document.getElementById('delete_event_id').value = pendingDeleteId;
                document.getElementById('delete_force').value = '1';
                document.getElementById('delete_icons_flag').value = deleteIcons ? '1' : '0';
                document.getElementById('deleteForm').submit();
            }
            
            closeWarningModal();
        }

        function executeMassDelete(ids, force, deleteIcons) {
            const container = document.getElementById('selectedIdsContainer');
            container.innerHTML = '';
            ids.forEach(id => {
                const input = document.createElement('input');
                input.type = 'hidden';
                input.name = 'event_ids[]';
                input.value = id;
                container.appendChild(input);
            });
            
            document.getElementById('massForceDelete').value = force ? '1' : '0';
            document.getElementById('massDeleteIcons').value = deleteIcons ? '1' : '0';
            document.getElementById('massDeleteForm').submit();
        }

        function toggleSelectAll() {
            const selectAll = document.getElementById('selectAllCheckbox');
            const checkboxes = document.querySelectorAll('.event-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = selectAll.checked;
                const card = checkbox.closest('.event-card');
                if (selectAll.checked) {
                    card.classList.add('selected');
                    selectedEvents.add(checkbox.dataset.id);
                } else {
                    card.classList.remove('selected');
                    selectedEvents.delete(checkbox.dataset.id);
                }
            });
            updateSelectedCount();
        }

        function updateSelectedCount() {
            const checkboxes = document.querySelectorAll('.event-checkbox');
            selectedEvents.clear();
            checkboxes.forEach(checkbox => {
                if (checkbox.checked) {
                    selectedEvents.add(checkbox.dataset.id);
                    checkbox.closest('.event-card').classList.add('selected');
                } else {
                    checkbox.closest('.event-card').classList.remove('selected');
                }
            });
            document.getElementById('selectedCount').textContent = `Выбрано: ${selectedEvents.size}`;

            const selectAll = document.getElementById('selectAllCheckbox');
            if (selectAll) {
                selectAll.checked = selectedEvents.size === checkboxes.length && checkboxes.length > 0;
            }
        }

        function getSelectedIds() {
            return Array.from(selectedEvents);
        }

        // Закрытие модального окна по клику на фон
        document.getElementById('eventModal').addEventListener('click', function (e) {
            if (e.target === this) closeModal();
        });

        document.getElementById('warningModal').addEventListener('click', function (e) {
            if (e.target === this) closeWarningModal();
        });

        // Если есть предупреждение массового удаления - показываем модальное окно
        if (massDeleteWarnings && massDeleteWarnings.events && massDeleteWarnings.events.length > 0) {
            document.addEventListener('DOMContentLoaded', function() {
                pendingDeleteIsMass = true;
                pendingMassIds = massDeleteWarnings.all_ids || [];
                
                document.getElementById('warningText').textContent = 
                    `Среди выбранных событий есть те, которым назначены иконки. Выберите действие:`;
                
                let listHtml = '<div class="warning-list">';
                massDeleteWarnings.events.forEach(e => {
                    listHtml += `<div class="warning-item"><span>${e.title}</span><span>🏆 ${e.icons_count}</span></div>`;
                });
                listHtml += '</div>';
                document.getElementById('warningEventsList').innerHTML = listHtml;
                
                document.getElementById('warningModal').classList.add('active');
            });
        }

        // Автоскрытие алертов
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert-custom');
            alerts.forEach(alert => {
                setTimeout(() => alert.style.display = 'none', 3000);
            });
        }, 100);

        // Установка сегодняшней даты по умолчанию для добавления
        if (!document.getElementById('event_date').value) {
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('event_date').value = today;
        }

        // Горячие клавиши
        document.addEventListener('keydown', function (e) {
            if (e.ctrlKey && e.key === 'n') {
                e.preventDefault();
                openAddModal();
            }
            if (e.key === 'Escape') {
                closeModal();
                closeWarningModal();
            }
        });
    </script>
</body>

</html>