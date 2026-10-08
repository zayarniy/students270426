<?php
require_once 'db_config.php';

if (!isAuthenticated()) {
    header('Location: login.php');
    exit;
}

// Получение интервала обновления
$refreshInterval = isset($_GET['refresh']) ? intval($_GET['refresh']) : 60;
if ($refreshInterval < 5) $refreshInterval = 5;
if ($refreshInterval > 3600) $refreshInterval = 3600;

// ============ ОБРАБОТКА AJAX ============
if (isset($_POST['ajax_action'])) {
    header('Content-Type: application/json');

    $action = $_POST['ajax_action'];
    $studentId = (int)($_POST['student_id'] ?? 0);
    $iconId = (int)($_POST['icon_id'] ?? 0);
    $eventId = isset($_POST['event_id']) && $_POST['event_id'] !== '' ? (int)$_POST['event_id'] : null;

    if (!$studentId || !$iconId) {
        echo json_encode(['success' => false, 'error' => 'Не переданы параметры']);
        exit;
    }

    try {
        if ($action === 'assign_icon') {
            // Проверка на дубликат
            $sql = "SELECT id FROM student_icons_history WHERE student_id = ? AND icon_id = ? AND " 
                 . ($eventId ? "event_id = ?" : "event_id IS NULL");
            $stmt = $pdo->prepare($sql);
            if ($eventId) {
                $stmt->execute([$studentId, $iconId, $eventId]);
            } else {
                $stmt->execute([$studentId, $iconId]);
            }
            if ($stmt->fetch()) {
                echo json_encode(['success' => false, 'error' => 'Иконка уже назначена']);
                exit;
            }

            if ($eventId) {
                $stmt = $pdo->prepare("INSERT INTO student_icons_history (student_id, icon_id, event_id, assigned_by) VALUES (?, ?, ?, ?)");
                $stmt->execute([$studentId, $iconId, $eventId, $_SESSION['user_name'] ?? 'Admin']);
            } else {
                $stmt = $pdo->prepare("INSERT INTO student_icons_history (student_id, icon_id, assigned_by) VALUES (?, ?, ?)");
                $stmt->execute([$studentId, $iconId, $_SESSION['user_name'] ?? 'Admin']);
            }

            echo json_encode(['success' => true]);
            exit;
        }

        if ($action === 'remove_icon') {
            if ($eventId) {
                $stmt = $pdo->prepare("DELETE FROM student_icons_history WHERE student_id = ? AND icon_id = ? AND event_id = ?");
                $stmt->execute([$studentId, $iconId, $eventId]);
            } else {
                $stmt = $pdo->prepare("DELETE FROM student_icons_history WHERE student_id = ? AND icon_id = ? AND event_id IS NULL");
                $stmt->execute([$studentId, $iconId]);
            }
            echo json_encode(['success' => true]);
            exit;
        }

        echo json_encode(['success' => false, 'error' => 'Неизвестное действие']);
        exit;
    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        exit;
    }
}

// ============ ЗАГРУЗКА ДАННЫХ ============

// Группы
$groups = [];
try {
    $stmt = $pdo->query("SELECT * FROM `groups` ORDER BY name");
    $groups = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Ошибка загрузки групп: " . $e->getMessage();
}

// Иконки
$allIcons = [];
try {
    $stmt = $pdo->query("SELECT * FROM icons WHERE is_active = 1 ORDER BY sort_order ASC, id ASC");
    $allIcons = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Ошибка загрузки иконок: " . $e->getMessage();
}

// Все уникальные названия событий (для фильтра)
$eventTitles = [];
try {
    $stmt = $pdo->query("SELECT DISTINCT title FROM calendar_events ORDER BY title");
    $eventTitles = $stmt->fetchAll(PDO::FETCH_COLUMN);
} catch (PDOException $e) {
    // Игнорируем
}

$selectedGroup = isset($_GET['group_id']) ? intval($_GET['group_id']) : 0;
$selectedTitle = isset($_GET['event_title']) ? trim($_GET['event_title']) : '';

$dateFrom = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-d', strtotime('-30 days'));
$dateTo = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d', strtotime('+60 days'));

// Студенты группы
$students = [];
if ($selectedGroup > 0) {
    try {
        $stmt = $pdo->prepare("
            SELECT s.*, g.name as group_name 
            FROM students s 
            LEFT JOIN `groups` g ON s.group_id = g.id 
            WHERE s.group_id = ? 
            ORDER BY s.last_name, s.first_name
        ");
        $stmt->execute([$selectedGroup]);
        $students = $stmt->fetchAll();
    } catch (PDOException $e) {
        $error = "Ошибка загрузки студентов: " . $e->getMessage();
    }
}

// События с фильтром по названию
$events = [];
$eventsByDate = [];
if ($selectedGroup > 0) {
    try {
        $sql = "SELECT * FROM calendar_events 
                WHERE group_id = ? AND event_date BETWEEN ? AND ?";
        $params = [$selectedGroup, $dateFrom, $dateTo];

        if ($selectedTitle !== '') {
            $sql .= " AND title = ?";
            $params[] = $selectedTitle;
        }

        $sql .= " ORDER BY event_date ASC, event_time ASC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $events = $stmt->fetchAll();

        foreach ($events as $event) {
            $eventsByDate[$event['event_date']][] = $event;
        }
    } catch (PDOException $e) {
        $error = "Ошибка загрузки событий: " . $e->getMessage();
    }
}

// Общие иконки студентов
$studentGeneralIcons = [];
if (!empty($students)) {
    $studentIds = array_column($students, 'id');
    $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
    try {
        $stmt = $pdo->prepare("
            SELECT sih.student_id, sih.icon_id, i.unicode_char, i.name, i.color 
            FROM student_icons_history sih
            JOIN icons i ON sih.icon_id = i.id
            WHERE sih.student_id IN ($placeholders) AND sih.event_id IS NULL
            ORDER BY i.sort_order ASC
        ");
        $stmt->execute($studentIds);
        foreach ($stmt->fetchAll() as $row) {
            $studentGeneralIcons[$row['student_id']][] = $row;
        }
    } catch (PDOException $e) {}
}

// Иконки за события
$assignedIcons = [];
if (!empty($students) && !empty($events)) {
    $eventIds = array_column($events, 'id');
    $studentIds = array_column($students, 'id');
    $placeholdersEvents = implode(',', array_fill(0, count($eventIds), '?'));
    $placeholdersStudents = implode(',', array_fill(0, count($studentIds), '?'));

    try {
        $stmt = $pdo->prepare("
            SELECT sih.student_id, sih.icon_id, sih.event_id, i.unicode_char, i.name, i.color 
            FROM student_icons_history sih
            JOIN icons i ON sih.icon_id = i.id
            WHERE sih.student_id IN ($placeholdersStudents) 
            AND sih.event_id IN ($placeholdersEvents)
            ORDER BY i.sort_order ASC
        ");
        $params = array_merge($studentIds, $eventIds);
        $stmt->execute($params);
        foreach ($stmt->fetchAll() as $row) {
            $assignedIcons[$row['student_id']][$row['event_id']][] = $row;
        }
    } catch (PDOException $e) {}
}

// ============ AJAX: get_data ============
if (isset($_GET['ajax']) && $_GET['ajax'] == 'get_data') {
    header('Content-Type: application/json');

    $result = [
        'students' => [],
        'events' => [],
        'generalIcons' => [],
        'assignedIcons' => [],
        'stats' => []
    ];

    foreach ($students as $student) {
        $result['students'][$student['id']] = [
            'id' => $student['id'],
            'last_name' => $student['last_name'],
            'first_name' => $student['first_name'],
            'patronymic' => $student['patronymic'],
            'note' => $student['note'],
            'group_name' => $student['group_name']
        ];
        if (isset($studentGeneralIcons[$student['id']])) {
            $result['generalIcons'][$student['id']] = $studentGeneralIcons[$student['id']];
        }
    }

    foreach ($events as $event) {
        $result['events'][$event['id']] = $event;
    }

    foreach ($assignedIcons as $studentId => $eventsIcons) {
        foreach ($eventsIcons as $eventId => $icons) {
            $result['assignedIcons'][$studentId][$eventId] = $icons;
        }
    }

    $totalAssigned = 0;
    foreach ($assignedIcons as $sa) {
        foreach ($sa as $ea) $totalAssigned += count($ea);
    }
    $totalGeneral = 0;
    foreach ($studentGeneralIcons as $gi) $totalGeneral += count($gi);

    $result['stats'] = [
        'students' => count($students),
        'events' => count($events),
        'assigned' => $totalAssigned,
        'general' => $totalGeneral
    ];

    echo json_encode($result);
    exit;
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=yes">
    <title>Просмотр студентов - Мои студенты</title>
    <link rel="icon" type="image/png" sizes="32x32" href="icon32.png">
    <link rel="manifest" href="/students270426/manifest.json">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            background: #f5f5f5;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
        }

        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 1rem;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .header-content {
            max-width: 1600px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }

        .header h1 { font-size: 1.3rem; margin: 0; display: flex; align-items: center; gap: 8px; }

        .back-btn {
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            padding: 6px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            text-decoration: none;
        }

        .container-custom { max-width: 1600px; margin: 0 auto; padding: 1rem; }

        /* Фильтры */
        .filters-bar {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            align-items: flex-end;
        }

        .filter-group { flex: 1; min-width: 150px; }

        .filter-label {
            font-size: 0.75rem;
            color: #666;
            margin-bottom: 5px;
            display: block;
        }

        .filter-select, .filter-input {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 10px;
            font-size: 0.9rem;
        }

        .submit-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 8px 24px;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 500;
        }

        .clear-btn {
            background: #e0e0e0;
            color: #333;
            border: none;
            padding: 8px 16px;
            border-radius: 10px;
            cursor: pointer;
            font-size: 0.85rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
        }

        /* Статистика */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 1rem;
            margin-bottom: 1rem;
        }

        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            text-align: center;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }

        .stat-number { font-size: 1.8rem; font-weight: bold; color: #667eea; }
        .stat-label { font-size: 0.8rem; color: #666; margin-top: 5px; }

        /* Индикатор обновления */
        .refresh-indicator {
            position: fixed;
            bottom: 20px;
            right: 20px;
            background: #333;
            color: white;
            padding: 8px 16px;
            border-radius: 30px;
            font-size: 0.75rem;
            z-index: 1000;
            display: flex;
            align-items: center;
            gap: 10px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.2);
        }

        .refresh-timer {
            font-weight: bold;
            color: #667eea;
            background: white;
            padding: 2px 8px;
            border-radius: 20px;
        }

        .refresh-spinner {
            display: inline-block;
            width: 16px;
            height: 16px;
            border: 2px solid #f3f3f3;
            border-top: 2px solid #667eea;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin { to { transform: rotate(360deg); } }

        /* Таблица */
        .table-wrapper {
            background: white;
            border-radius: 16px;
            overflow-x: auto;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            -webkit-overflow-scrolling: touch;
        }

        .table-wrapper::-webkit-scrollbar { height: 10px; background-color: #f1f1f1; border-radius: 10px; }
        .table-wrapper::-webkit-scrollbar-thumb { background: #667eea; border-radius: 10px; }

        .view-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 650px;
            font-size: 0.75rem;
        }

        .view-table th {
            padding: 0.6rem 0.3rem;
            background: #f8f9fa;
            font-weight: 600;
            border-bottom: 2px solid #e0e0e0;
            text-align: center;
            vertical-align: middle;
            position: sticky;
            top: 0;
            z-index: 10;
        }

        .view-table td {
            padding: 0.4rem 0.2rem;
            border-bottom: 1px solid #f0f0f0;
            vertical-align: middle;
        }

        .view-table th:first-child,
        .view-table td:first-child {
            position: sticky;
            left: 0;
            background: white;
            z-index: 5;
            text-align: left;
            width: 130px;
            min-width: 130px;
            max-width: 130px;
        }

        .view-table th:first-child {
            background: #f8f9fa;
            z-index: 15;
        }

        .view-table td:first-child {
            background: #fafafa;
            border-right: 2px solid #e0e0e0;
            padding: 0.4rem;
        }

        .student-name-cell {
            min-width: 130px;
            max-width: 130px;
        }

        .student-fullname {
            font-weight: 600;
            font-size: 0.75rem;
            line-height: 1.2;
            word-wrap: break-word;
        }

        .student-patronymic-sm {
            font-size: 0.6rem;
            color: #888;
            word-wrap: break-word;
        }

        /* Общие иконки */
        .general-icons {
            display: flex;
            flex-wrap: wrap;
            gap: 3px;
            margin-top: 4px;
        }

        .general-icon-sm {
            display: inline-flex;
            align-items: center;
            background: #e8eaf6;
            border-radius: 15px;
            padding: 2px 6px;
            font-size: 0.7rem;
            cursor: pointer;
            transition: all 0.2s;
            position: relative;
            border: 1px solid transparent;
        }

        .general-icon-sm:hover {
            background: #ffebee;
            border-color: #f44336;
        }

        .add-icon-sm {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 20px;
            height: 20px;
            background: #fff;
            border: 1px dashed #667eea;
            border-radius: 50%;
            color: #667eea;
            font-size: 0.75rem;
            cursor: pointer;
            transition: all 0.2s;
            line-height: 1;
        }

        .add-icon-sm:hover { background: #e8eaf6; }

        /* Ячейка события */
        .event-cell {
            min-width: 90px;
            background: #fff;
            text-align: center;
        }

        .event-header { text-align: center; }

        .event-title-sm {
            font-weight: 600;
            font-size: 0.7rem;
            margin-bottom: 2px;
            word-wrap: break-word;
        }

        .event-date-sm { font-size: 0.6rem; color: #667eea; }
        .event-time-sm { font-size: 0.55rem; color: #888; }

        .icons-in-cell {
            display: flex;
            flex-wrap: wrap;
            gap: 3px;
            justify-content: center;
            align-items: center;
            min-height: 35px;
        }

        .icon-badge {
            display: inline-flex;
            background: #e8eaf6;
            border-radius: 15px;
            padding: 3px 6px;
            font-size: 0.75rem;
            cursor: pointer;
            border: 1px solid #667eea;
            transition: all 0.2s;
            position: relative;
        }

        .icon-badge:hover {
            background: #ffebee;
            border-color: #f44336;
        }

        .add-icon-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 22px;
            height: 22px;
            background: #f0f0f0;
            border: 1px dashed #ccc;
            border-radius: 50%;
            color: #667eea;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.2s;
        }

        .add-icon-btn:hover {
            background: #e8eaf6;
            border-color: #667eea;
        }

        .no-icon { color: #ccc; font-size: 0.65rem; font-style: italic; }

        /* Модальное окно */
        .modal-custom {
            display: none;
            position: fixed;
            inset: 0;
            background: rgba(0,0,0,0.5);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }

        .modal-custom.active { display: flex; }

        .modal-content {
            background: white;
            border-radius: 24px;
            max-width: 500px;
            width: 100%;
            max-height: 85vh;
            overflow-y: auto;
            animation: slideUp 0.3s ease;
        }

        @keyframes slideUp {
            from { transform: translateY(50px); opacity: 0; }
            to { transform: translateY(0); opacity: 1; }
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
            z-index: 2;
        }

        .modal-header h3 { margin: 0; font-size: 1.1rem; }

        .modal-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #999;
            width: 30px;
            height: 30px;
        }

        .modal-body { padding: 1.2rem; }

        .modal-info {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 10px;
            font-size: 0.85rem;
            margin-bottom: 1rem;
            color: #555;
        }

        .icons-selector {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(70px, 1fr));
            gap: 10px;
        }

        .selector-icon {
            background: #f8f9fa;
            border: 2px solid transparent;
            border-radius: 16px;
            padding: 12px 5px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
            position: relative;
        }

        .selector-icon:hover { background: #e8eaf6; }

        .selector-icon.selected {
            background: #e8eaf6;
            border-color: #667eea;
        }

        .selector-emoji { font-size: 2rem; display: block; }

        .selector-name {
            font-size: 0.65rem;
            color: #888;
            margin-top: 4px;
            display: block;
        }

        /* Тост */
        .toast-message {
            position: fixed;
            bottom: 20px;
            left: 50%;
            transform: translateX(-50%);
            background: #333;
            color: white;
            padding: 12px 24px;
            border-radius: 30px;
            font-size: 0.9rem;
            z-index: 4000;
            box-shadow: 0 5px 20px rgba(0,0,0,0.4);
            animation: fadeInUp 0.3s ease;
            max-width: 90vw;
            text-align: center;
        }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateX(-50%) translateY(20px); }
            to { opacity: 1; transform: translateX(-50%) translateY(0); }
        }

        .empty-state { text-align: center; padding: 3rem; }
        .empty-icon { font-size: 4rem; margin-bottom: 1rem; }
        .compact-text { font-size: 0.6rem; color: #666; }

        /* Tooltip */
        .tooltip-text {
            visibility: hidden;
            background-color: #333;
            color: #fff;
            text-align: center;
            border-radius: 6px;
            padding: 4px 8px;
            position: absolute;
            z-index: 1000;
            bottom: 125%;
            left: 50%;
            transform: translateX(-50%);
            white-space: nowrap;
            font-size: 0.7rem;
            opacity: 0;
            transition: opacity 0.3s;
            pointer-events: none;
        }

        [data-tooltip]:hover .tooltip-text {
            visibility: visible;
            opacity: 1;
        }

        [data-tooltip] { position: relative; }

        @media (max-width: 768px) {
            .filters-bar { flex-direction: column; }
            .filter-group { width: 100%; }
            .student-name-cell { min-width: 100px; max-width: 100px; }
            .view-table th:first-child,
            .view-table td:first-child { width: 100px; min-width: 100px; max-width: 100px; }
            .event-cell { min-width: 70px; }
            .student-fullname { font-size: 0.65rem; }
            .icon-badge { padding: 2px 5px; font-size: 0.65rem; }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <h1><span>👁️</span> Просмотр студентов</h1>
            <a href="index.php" class="back-btn">← Назад</a>
        </div>
    </div>

    <div class="container-custom">
        <form method="GET" id="filterForm" class="filters-bar">
            <div class="filter-group">
                <label class="filter-label">Группа</label>
                <select name="group_id" class="filter-select">
                    <option value="0">-- Выберите группу --</option>
                    <?php foreach ($groups as $group): ?>
                        <option value="<?php echo $group['id']; ?>" <?php echo $selectedGroup == $group['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($group['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label class="filter-label">Название события</label>
                <select name="event_title" class="filter-select">
                    <option value="">-- Все события --</option>
                    <?php foreach ($eventTitles as $title): ?>
                        <option value="<?php echo htmlspecialchars($title); ?>" <?php echo $selectedTitle === $title ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($title); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label class="filter-label">Дата от</label>
                <input type="date" name="date_from" class="filter-input" value="<?php echo htmlspecialchars($dateFrom); ?>">
            </div>
            <div class="filter-group">
                <label class="filter-label">Дата до</label>
                <input type="date" name="date_to" class="filter-input" value="<?php echo htmlspecialchars($dateTo); ?>">
            </div>
            <div class="filter-group" style="min-width:130px;">
                <label class="filter-label">Обновление (сек)</label>
                <input type="number" name="refresh" class="filter-input" id="refreshIntervalInput" 
                       value="<?php echo $refreshInterval; ?>" min="5" max="3600" step="1">
            </div>
            <button type="submit" class="submit-btn">Применить</button>
            <a href="students_view.php" class="clear-btn">✖ Сброс</a>
        </form>

        <?php if ($selectedGroup == 0): ?>
            <div class="empty-state">
                <div class="empty-icon">👥</div>
                <h5>Выберите группу</h5>
                <p class="text-muted">Выберите группу из списка выше для просмотра</p>
            </div>
        <?php elseif (empty($students)): ?>
            <div class="empty-state">
                <div class="empty-icon">👨‍🎓</div>
                <h5>Нет студентов</h5>
                <p class="text-muted">В выбранной группе нет студентов</p>
            </div>
        <?php else: ?>
            <?php
            $totalStudents = count($students);
            $totalEvents = count($events);
            $totalAssigned = 0;
            foreach ($assignedIcons as $sa) {
                foreach ($sa as $ea) $totalAssigned += count($ea);
            }
            $totalGeneral = 0;
            foreach ($studentGeneralIcons as $gi) $totalGeneral += count($gi);
            ?>
            <div class="stats-grid" id="statsGrid">
                <div class="stat-card">
                    <div class="stat-number" id="statStudents"><?php echo $totalStudents; ?></div>
                    <div class="stat-label">Студентов</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number" id="statEvents"><?php echo $totalEvents; ?></div>
                    <div class="stat-label">Событий</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number" id="statAssigned"><?php echo $totalAssigned; ?></div>
                    <div class="stat-label">Назначено иконок</div>
                </div>
                <div class="stat-card">
                    <div class="stat-number" id="statGeneral"><?php echo $totalGeneral; ?></div>
                    <div class="stat-label">Общих иконок</div>
                </div>
            </div>

            <div class="table-wrapper" id="tableWrapper">
                <table class="view-table" id="dataTable">
                    <thead>
                        <tr>
                            <th>Студент / Общие</th>
                            <?php foreach ($events as $event): ?>
                                <th class="event-header">
                                    <div class="event-title-sm" data-tooltip="<?php echo htmlspecialchars($event['title']); ?>">
                                        <?php echo htmlspecialchars(mb_substr($event['title'], 0, 10)); ?>
                                        <span class="tooltip-text"><?php echo htmlspecialchars($event['title']); ?></span>
                                    </div>
                                    <div class="event-date-sm"><?php echo date('d.m', strtotime($event['event_date'])); ?></div>
                                    <?php if ($event['event_time']): ?>
                                        <div class="event-time-sm"><?php echo date('H:i', strtotime($event['event_time'])); ?></div>
                                    <?php endif; ?>
                                </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody id="tableBody">
                        <?php foreach ($students as $student): ?>
                            <tr id="row-<?php echo $student['id']; ?>" data-student-id="<?php echo $student['id']; ?>">
                                <td class="student-name-cell">
                                    <div class="student-fullname" data-tooltip="<?php echo htmlspecialchars($student['last_name'] . ' ' . $student['first_name'] . ' ' . $student['patronymic']); ?>">
                                        <?php echo htmlspecialchars($student['last_name']); ?><br>
                                        <?php echo htmlspecialchars($student['first_name']); ?>
                                        <span class="tooltip-text"><?php echo htmlspecialchars($student['last_name'] . ' ' . $student['first_name'] . ' ' . $student['patronymic']); ?></span>
                                    </div>
                                    <?php if ($student['patronymic']): ?>
                                        <div class="student-patronymic-sm"><?php echo htmlspecialchars(mb_substr($student['patronymic'], 0, 1)) . '.'; ?></div>
                                    <?php endif; ?>
                                    <div class="general-icons" id="general-<?php echo $student['id']; ?>">
                                        <?php if (isset($studentGeneralIcons[$student['id']]) && count($studentGeneralIcons[$student['id']]) > 0): ?>
                                            <?php foreach ($studentGeneralIcons[$student['id']] as $icon): ?>
                                                <span class="general-icon-sm" 
                                                      data-tooltip="<?php echo htmlspecialchars($icon['name']); ?>"
                                                      onclick="removeGeneralIcon(<?php echo $student['id']; ?>, <?php echo $icon['icon_id']; ?>, '<?php echo htmlspecialchars($icon['name'], ENT_QUOTES); ?>')">
                                                    <span style="color: <?php echo htmlspecialchars($icon['color']); ?>">
                                                        <?php echo htmlspecialchars($icon['unicode_char']); ?>
                                                    </span>
                                                    <span class="tooltip-text"><?php echo htmlspecialchars($icon['name']); ?></span>
                                                </span>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                        <span class="add-icon-sm" 
                                              data-tooltip="Добавить общую иконку"
                                              onclick="openIconSelector(<?php echo $student['id']; ?>, null, '<?php echo htmlspecialchars($student['last_name'] . ' ' . $student['first_name'], ENT_QUOTES); ?>')">+</span>
                                    </div>
                                    <?php if ($student['note']): ?>
                                        <div class="compact-text" style="margin-top: 3px;" data-tooltip="<?php echo htmlspecialchars($student['note']); ?>">
                                            📝
                                            <span class="tooltip-text"><?php echo htmlspecialchars($student['note']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <?php foreach ($events as $event): ?>
                                    <?php $iconsInCell = $assignedIcons[$student['id']][$event['id']] ?? []; ?>
                                    <td class="event-cell" id="cell-<?php echo $student['id']; ?>-<?php echo $event['id']; ?>">
                                        <div class="icons-in-cell" id="icons-<?php echo $student['id']; ?>-<?php echo $event['id']; ?>">
                                            <?php foreach ($iconsInCell as $icon): ?>
                                                <span class="icon-badge" 
                                                      data-tooltip="<?php echo htmlspecialchars($icon['name']); ?>"
                                                      onclick="removeEventIcon(<?php echo $student['id']; ?>, <?php echo $icon['icon_id']; ?>, <?php echo $event['id']; ?>, '<?php echo htmlspecialchars($icon['name'], ENT_QUOTES); ?>')">
                                                    <span style="color: <?php echo htmlspecialchars($icon['color']); ?>">
                                                        <?php echo htmlspecialchars($icon['unicode_char']); ?>
                                                    </span>
                                                    <span class="tooltip-text"><?php echo htmlspecialchars($icon['name']); ?></span>
                                                </span>
                                            <?php endforeach; ?>
                                            <span class="add-icon-btn" 
                                                  data-tooltip="Добавить иконку"
                                                  onclick="openIconSelector(<?php echo $student['id']; ?>, <?php echo $event['id']; ?>, '<?php echo htmlspecialchars($student['last_name'] . ' ' . $student['first_name'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($event['title'], ENT_QUOTES); ?>')">+</span>
                                        </div>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <div class="refresh-indicator" id="refreshIndicator">
                <span>🔄 Обновление через</span>
                <span class="refresh-timer" id="refreshTimer"><?php echo $refreshInterval; ?></span>
                <span>сек</span>
            </div>

            <div class="stats-grid" style="margin-top: 1rem; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));">
                <div class="stat-card" style="text-align: left;">
                    <strong>💡 Как пользоваться:</strong><br>
                    <span style="font-size:0.85rem;color:#555;">
                        • Клик по иконке — <strong>удалить</strong><br>
                        • Кнопка <strong>+</strong> под именем — добавить <strong>общую иконку</strong><br>
                        • Кнопка <strong>+</strong> в ячейке — добавить иконку <strong>за событие</strong>
                    </span>
                </div>
                <div class="stat-card" style="text-align: left;">
                    <strong>🔍 Навигация:</strong><br>
                    <span style="font-size:0.85rem;color:#555;">
                        • Фильтр по <strong>названию события</strong> — оставить только нужные столбцы<br>
                        • <strong>Даты</strong> — ограничить период<br>
                        • <strong>Автообновление</strong> — каждые <?php echo $refreshInterval; ?> сек
                    </span>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Модальное окно выбора иконок -->
    <div id="iconModal" class="modal-custom">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="iconModalTitle">Выберите иконку</h3>
                <button class="modal-close" onclick="closeIconModal()">×</button>
            </div>
            <div class="modal-body">
                <div class="modal-info" id="iconModalInfo"></div>
                <div class="icons-selector" id="iconsSelector">
                    <?php foreach ($allIcons as $icon): ?>
                        <div class="selector-icon" 
                             data-icon-id="<?php echo $icon['id']; ?>"
                             onclick="toggleIcon(<?php echo $icon['id']; ?>)">
                            <span class="selector-emoji" style="color: <?php echo htmlspecialchars($icon['color']); ?>">
                                <?php echo htmlspecialchars($icon['unicode_char']); ?>
                            </span>
                            <span class="selector-name"><?php echo htmlspecialchars($icon['name']); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

<script>
// ============================================================
//  СОСТОЯНИЕ
// ============================================================
let refreshIntervalSeconds = <?php echo $refreshInterval; ?>;
let autoRefreshInterval = null;
let isUpdating = false;

// Данные для модального окна
let modalStudentId = null;
let modalEventId = null; // null = общая иконка

// Карта назначенных иконок (студент → событие → [icon_id])
// Для быстрой работы модального окна
let assignedMap = <?php
    $map = [];
    foreach ($assignedIcons as $sid => $events) {
        foreach ($events as $eid => $icons) {
            $map[$sid][$eid] = array_map(function($i){ return (int)$i['icon_id']; }, $icons);
        }
    }
    echo json_encode($map);
?>;
let generalMap = <?php
    $gmap = [];
    foreach ($studentGeneralIcons as $sid => $icons) {
        $gmap[$sid] = array_map(function($i){ return (int)$i['icon_id']; }, $icons);
    }
    echo json_encode($gmap);
?>;

// ============================================================
//  МОДАЛЬНОЕ ОКНО ВЫБОРА ИКОНОК
// ============================================================
function openIconSelector(studentId, eventId, studentName, eventTitle) {
    modalStudentId = studentId;
    modalEventId = eventId;

    // Заголовок и информация
    const title = document.getElementById('iconModalTitle');
    const info = document.getElementById('iconModalInfo');

    if (eventId === null) {
        title.textContent = 'Общая иконка';
        info.innerHTML = `Ученик: <strong>${escapeHtml(studentName)}</strong><br>Тип: <strong>Общая иконка</strong> (без привязки к событию)`;
    } else {
        title.textContent = 'Иконка за событие';
        info.innerHTML = `Ученик: <strong>${escapeHtml(studentName)}</strong><br>Событие: <strong>${escapeHtml(eventTitle || '')}</strong>`;
    }

    // Подсветка уже назначенных иконок
    const assignedIds = getAssignedIconIds(studentId, eventId);
    document.querySelectorAll('.selector-icon').forEach(el => {
        const iconId = parseInt(el.dataset.iconId);
        el.classList.toggle('selected', assignedIds.includes(iconId));
    });

    document.getElementById('iconModal').classList.add('active');
}

function getAssignedIconIds(studentId, eventId) {
    if (eventId === null) {
        return generalMap[studentId] || [];
    } else {
        return (assignedMap[studentId] && assignedMap[studentId][eventId]) || [];
    }
}

function closeIconModal() {
    document.getElementById('iconModal').classList.remove('active');
    modalStudentId = null;
    modalEventId = null;
}

async function toggleIcon(iconId) {
    if (!modalStudentId) return;

    const assigned = getAssignedIconIds(modalStudentId, modalEventId);
    const isAssigned = assigned.includes(iconId);

    const action = isAssigned ? 'remove_icon' : 'assign_icon';

    const fd = new FormData();
    fd.append('ajax_action', action);
    fd.append('student_id', modalStudentId);
    fd.append('icon_id', iconId);
    fd.append('event_id', modalEventId === null ? '' : modalEventId);

    try {
        const res = await fetch(window.location.href, { method: 'POST', body: fd });
        const data = await res.json();

        if (data.success) {
            // Обновляем локально
            if (modalEventId === null) {
                if (!generalMap[modalStudentId]) generalMap[modalStudentId] = [];
                if (isAssigned) {
                    generalMap[modalStudentId] = generalMap[modalStudentId].filter(id => id !== iconId);
                } else {
                    generalMap[modalStudentId].push(iconId);
                }
            } else {
                if (!assignedMap[modalStudentId]) assignedMap[modalStudentId] = {};
                if (!assignedMap[modalStudentId][modalEventId]) assignedMap[modalStudentId][modalEventId] = [];

                if (isAssigned) {
                    assignedMap[modalStudentId][modalEventId] = assignedMap[modalStudentId][modalEventId].filter(id => id !== iconId);
                } else {
                    assignedMap[modalStudentId][modalEventId].push(iconId);
                }
            }

            // Обновляем UI селектора
            const el = document.querySelector(`.selector-icon[data-icon-id="${iconId}"]`);
            if (el) el.classList.toggle('selected');

            // Перерисовываем таблицу
            refreshData();
            showToast(isAssigned ? '✓ Иконка удалена' : '✓ Иконка назначена');
        } else {
            showToast(data.error || 'Ошибка', true);
        }
    } catch (err) {
        console.error(err);
        showToast('Ошибка сети', true);
    }
}

// ============================================================
//  УДАЛЕНИЕ ИКОНОК ИЗ ТАБЛИЦЫ
// ============================================================
async function removeGeneralIcon(studentId, iconId, iconName) {
    if (!confirm(`Удалить общую иконку "${iconName}" у ученика?`)) return;

    const fd = new FormData();
    fd.append('ajax_action', 'remove_icon');
    fd.append('student_id', studentId);
    fd.append('icon_id', iconId);
    fd.append('event_id', '');

    try {
        const res = await fetch(window.location.href, { method: 'POST', body: fd });
        const data = await res.json();
        if (data.success) {
            if (generalMap[studentId]) {
                generalMap[studentId] = generalMap[studentId].filter(id => id !== iconId);
            }
            refreshData();
            showToast('✓ Иконка удалена');
        } else {
            showToast(data.error || 'Ошибка', true);
        }
    } catch (err) {
        showToast('Ошибка сети', true);
    }
}

async function removeEventIcon(studentId, iconId, eventId, iconName) {
    if (!confirm(`Удалить иконку "${iconName}" за это событие?`)) return;

    const fd = new FormData();
    fd.append('ajax_action', 'remove_icon');
    fd.append('student_id', studentId);
    fd.append('icon_id', iconId);
    fd.append('event_id', eventId);

    try {
        const res = await fetch(window.location.href, { method: 'POST', body: fd });
        const data = await res.json();
        if (data.success) {
            if (assignedMap[studentId] && assignedMap[studentId][eventId]) {
                assignedMap[studentId][eventId] = assignedMap[studentId][eventId].filter(id => id !== iconId);
            }
            refreshData();
            showToast('✓ Иконка удалена');
        } else {
            showToast(data.error || 'Ошибка', true);
        }
    } catch (err) {
        showToast('Ошибка сети', true);
    }
}

// ============================================================
//  ОБНОВЛЕНИЕ ДАННЫХ
// ============================================================
async function refreshData() {
    if (isUpdating) return;
    isUpdating = true;

    const groupId = document.querySelector('select[name="group_id"]').value;
    const eventTitle = document.querySelector('select[name="event_title"]').value;
    const dateFrom = document.querySelector('input[name="date_from"]').value;
    const dateTo = document.querySelector('input[name="date_to"]').value;

    if (!groupId || groupId === '0') {
        isUpdating = false;
        return;
    }

    const indicator = document.getElementById('refreshIndicator');
    if (indicator) {
        indicator.innerHTML = '<span>🔄 Обновление...</span><div class="refresh-spinner"></div>';
    }

    try {
        const url = new URL(window.location.href);
        url.searchParams.set('ajax', 'get_data');
        url.searchParams.set('group_id', groupId);
        url.searchParams.set('event_title', eventTitle);
        url.searchParams.set('date_from', dateFrom);
        url.searchParams.set('date_to', dateTo);

        const response = await fetch(url.toString());
        const data = await response.json();

        if (data && data.students) {
            updateTable(data);
            updateStats(data.stats);
        }
    } catch (error) {
        console.error('Error refreshing data:', error);
    } finally {
        if (indicator) {
            indicator.innerHTML = '<span>🔄 Обновление через</span><span class="refresh-timer" id="refreshTimer">' + refreshIntervalSeconds + '</span><span>сек</span>';
        }
        isUpdating = false;
    }
}

function updateTable(data) {
    const students = data.students;
    const events = data.events;
    const generalIcons = data.generalIcons;
    const assignedIcons = data.assignedIcons;

    // Синхронизируем карты
    generalMap = {};
    for (const sid in generalIcons) {
        generalMap[sid] = generalIcons[sid].map(i => parseInt(i.icon_id));
    }

    assignedMap = {};
    for (const sid in assignedIcons) {
        assignedMap[sid] = {};
        for (const eid in assignedIcons[sid]) {
            assignedMap[sid][eid] = assignedIcons[sid][eid].map(i => parseInt(i.icon_id));
        }
    }

    for (const studentId in students) {
        const row = document.getElementById(`row-${studentId}`);
        if (!row) continue;

        // Общие иконки
        const generalContainer = document.getElementById(`general-${studentId}`);
        if (generalContainer) {
            let html = '';
            (generalIcons[studentId] || []).forEach(icon => {
                html += `
                    <span class="general-icon-sm" 
                          data-tooltip="${escapeHtml(icon.name)}"
                          onclick="removeGeneralIcon(${studentId}, ${icon.icon_id}, '${escapeHtml(icon.name).replace(/'/g, "\\'")}')">
                        <span style="color: ${icon.color}">${icon.unicode_char}</span>
                        <span class="tooltip-text">${escapeHtml(icon.name)}</span>
                    </span>
                `;
            });
            html += `<span class="add-icon-sm" 
                            data-tooltip="Добавить общую иконку"
                            onclick="openIconSelector(${studentId}, null, '${escapeHtml((students[studentId].last_name || '') + ' ' + (students[studentId].first_name || '')).replace(/'/g, "\\'")}')">+</span>`;
            generalContainer.innerHTML = html;
        }

        // Иконки в ячейках
        for (const eventId in events) {
            const cell = document.getElementById(`icons-${studentId}-${eventId}`);
            if (!cell) continue;

            let html = '';
            if (assignedIcons[studentId] && assignedIcons[studentId][eventId]) {
                assignedIcons[studentId][eventId].forEach(icon => {
                    html += `
                        <span class="icon-badge" 
                              data-tooltip="${escapeHtml(icon.name)}"
                              onclick="removeEventIcon(${studentId}, ${icon.icon_id}, ${eventId}, '${escapeHtml(icon.name).replace(/'/g, "\\'")}')">
                            <span style="color: ${icon.color}">${icon.unicode_char}</span>
                            <span class="tooltip-text">${escapeHtml(icon.name)}</span>
                        </span>
                    `;
                });
            }
            const studentName = ((students[studentId].last_name || '') + ' ' + (students[studentId].first_name || '')).replace(/'/g, "\\'");
            const eventTitle = (events[eventId].title || '').replace(/'/g, "\\'");
            html += `<span class="add-icon-btn" 
                            data-tooltip="Добавить иконку за событие"
                            onclick="openIconSelector(${studentId}, ${eventId}, '${studentName}', '${eventTitle}')">+</span>`;
            cell.innerHTML = html;
        }

        row.classList.add('updating-row');
        setTimeout(() => row.classList.remove('updating-row'), 500);
    }
}

function updateStats(stats) {
    if (!stats) return;
    const ids = ['statStudents', 'statEvents', 'statAssigned', 'statGeneral'];
    const keys = ['students', 'events', 'assigned', 'general'];
    keys.forEach((k, i) => {
        const el = document.getElementById(ids[i]);
        if (el) el.textContent = stats[k] || 0;
    });
}

// ============================================================
//  ТАЙМЕР
// ============================================================
function startTimer() {
    if (autoRefreshInterval) clearInterval(autoRefreshInterval);
    let timer = refreshIntervalSeconds;
    const timerEl = document.getElementById('refreshTimer');
    if (timerEl) timerEl.textContent = timer;

    autoRefreshInterval = setInterval(() => {
        timer--;
        if (timerEl) timerEl.textContent = timer;
        if (timer <= 0) {
            refreshData();
            timer = refreshIntervalSeconds;
            if (timerEl) timerEl.textContent = timer;
        }
    }, 1000);
}

// ============================================================
//  УТИЛИТЫ
// ============================================================
function escapeHtml(text) {
    if (text == null) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function showToast(message, isError = false) {
    const existing = document.querySelector('.toast-message');
    if (existing) existing.remove();

    const toast = document.createElement('div');
    toast.className = 'toast-message';
    toast.style.background = isError ? '#f44336' : '#4caf50';
    toast.textContent = message;
    document.body.appendChild(toast);
    setTimeout(() => toast.remove(), 2500);
}

// ============================================================
//  ЗАКРЫТИЕ МОДАЛЬНОГО ОКНА
// ============================================================
document.getElementById('iconModal').addEventListener('click', function(e) {
    if (e.target === this) closeIconModal();
});
document.addEventListener('keydown', e => {
    if (e.key === 'Escape') closeIconModal();
});

// ============================================================
//  ИНИЦИАЛИЗАЦИЯ
// ============================================================
document.addEventListener('DOMContentLoaded', function() {
    <?php if ($selectedGroup > 0 && !empty($students)): ?>
        startTimer();
    <?php endif; ?>

    // Автосабмит при изменении группы
    document.querySelector('select[name="group_id"]').addEventListener('change', function() {
        document.getElementById('filterForm').submit();
    });
    document.querySelector('select[name="event_title"]').addEventListener('change', function() {
        document.getElementById('filterForm').submit();
    });
});

window.addEventListener('beforeunload', function() {
    if (autoRefreshInterval) clearInterval(autoRefreshInterval);
});
</script>
</body>
</html>