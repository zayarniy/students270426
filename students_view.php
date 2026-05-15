<?php
require_once 'db_config.php';

if (!isAuthenticated()) {
    header('Location: login.php');
    exit;
}

// Получение интервала обновления из GET или установка по умолчанию (60 секунд)
$refreshInterval = isset($_GET['refresh']) ? intval($_GET['refresh']) : 60;
if ($refreshInterval < 5) $refreshInterval = 5;
if ($refreshInterval > 3600) $refreshInterval = 3600;

// Получение списка групп
$groups = [];
try {
    $stmt = $pdo->query("SELECT * FROM `groups` ORDER BY name");
    $groups = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Ошибка загрузки групп: " . $e->getMessage();
}

// Получение списка иконок
$allIcons = [];
try {
    $stmt = $pdo->query("SELECT * FROM icons WHERE is_active = 1 ORDER BY sort_order ASC, id ASC");
    $allIcons = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Ошибка загрузки иконок: " . $e->getMessage();
}

// Получение выбранной группы
$selectedGroup = isset($_GET['group_id']) ? intval($_GET['group_id']) : 0;

// Диапазон дат
$dateFrom = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-d', strtotime('-30 days'));
$dateTo = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d', strtotime('+60 days'));

// Получение студентов выбранной группы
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

// Получение событий для выбранной группы в диапазоне дат
$events = [];
$eventsByDate = [];
if ($selectedGroup > 0) {
    try {
        $stmt = $pdo->prepare("
            SELECT * FROM calendar_events 
            WHERE group_id = ? AND event_date BETWEEN ? AND ?
            ORDER BY event_date ASC, event_time ASC
        ");
        $stmt->execute([$selectedGroup, $dateFrom, $dateTo]);
        $events = $stmt->fetchAll();
        
        // Группируем события по датам
        foreach ($events as $event) {
            $eventsByDate[$event['event_date']][] = $event;
        }
    } catch (PDOException $e) {
        $error = "Ошибка загрузки событий: " . $e->getMessage();
    }
}

// Получение всех иконок студентов (общие)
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
        $results = $stmt->fetchAll();
        foreach ($results as $row) {
            $studentGeneralIcons[$row['student_id']][] = $row;
        }
    } catch (PDOException $e) {
        // Игнорируем ошибки
    }
}

// Получение назначенных иконок для событий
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
        $results = $stmt->fetchAll();
        
        foreach ($results as $row) {
            $assignedIcons[$row['student_id']][$row['event_id']][] = $row;
        }
    } catch (PDOException $e) {
        // Игнорируем ошибки
    }
}

// Получение всех уникальных дат с событиями
$allDates = array_keys($eventsByDate);

// Для AJAX запроса получения данных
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
    
    $result['stats'] = [
        'students' => count($students),
        'events' => count($events),
        'assigned' => $totalAssigned ?? 0,
        'general' => $totalGeneral ?? 0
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
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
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
        
        .header h1 {
            font-size: 1.3rem;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .back-btn {
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            padding: 6px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            text-decoration: none;
        }
        
        .container-custom {
            max-width: 1600px;
            margin: 0 auto;
            padding: 1rem;
        }
        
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
        
        .filter-group {
            flex: 1;
            min-width: 150px;
        }
        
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
        
        .refresh-group {
            min-width: 180px;
        }
        
        .refresh-input {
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
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        /* Контейнер таблицы */
        .table-wrapper {
            background: white;
            border-radius: 16px;
            overflow-x: auto;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            -webkit-overflow-scrolling: touch;
        }
        
        .table-wrapper::-webkit-scrollbar {
            height: 10px;
            background-color: #f1f1f1;
            border-radius: 10px;
        }
        
        .table-wrapper::-webkit-scrollbar-track {
            background: #f1f1f1;
            border-radius: 10px;
        }
        
        .table-wrapper::-webkit-scrollbar-thumb {
            background: #667eea;
            border-radius: 10px;
        }
        
        /* Таблица */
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
        
        /* Первый столбец - студент (УМЕНЬШЕННАЯ ШИРИНА) */
        .view-table th:first-child,
        .view-table td:first-child {
            position: sticky;
            left: 0;
            background: white;
            z-index: 5;
            text-align: left;
            width: 100px;
            min-width: 100px;
            max-width: 100px;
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
        
        /* Студент */
        .student-name-cell {
            min-width: 100px;
            max-width: 100px;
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
            background: #e8eaf6;
            border-radius: 15px;
            padding: 2px 5px;
            font-size: 0.65rem;
            cursor: default;
        }
        
        /* Ячейка события */
        .event-cell {
            min-width: 80px;
            background: #fff;
        }
        
        .event-header {
            text-align: center;
        }
        
        .event-title-sm {
            font-weight: 600;
            font-size: 0.7rem;
            margin-bottom: 2px;
            word-wrap: break-word;
        }
        
        .event-date-sm {
            font-size: 0.6rem;
            color: #667eea;
        }
        
        .event-time-sm {
            font-size: 0.55rem;
            color: #888;
        }
        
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
            padding: 2px 5px;
            font-size: 0.7rem;
            cursor: default;
            border: 1px solid #667eea;
        }
        
        .no-icon {
            color: #ccc;
            font-size: 0.65rem;
            font-style: italic;
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem;
        }
        
        .empty-icon {
            font-size: 4rem;
            margin-bottom: 1rem;
        }
        
        /* Компактные элементы */
        .compact-text {
            font-size: 0.6rem;
            color: #666;
        }
        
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
        
        [data-tooltip] {
            position: relative;
        }
        
        /* Анимация обновления */
        .updating-row {
            animation: pulse 0.5s ease;
        }
        
        @keyframes pulse {
            0% { opacity: 1; background: transparent; }
            50% { opacity: 0.7; background: #e8eaf6; }
            100% { opacity: 1; background: transparent; }
        }
        
        @media (max-width: 768px) {
            .filters-bar {
                flex-direction: column;
            }
            .filter-group {
                width: 100%;
            }
            .student-name-cell {
                min-width: 80px;
                max-width: 80px;
            }
            .view-table th:first-child,
            .view-table td:first-child {
                width: 80px;
                min-width: 80px;
                max-width: 80px;
            }
            .event-cell {
                min-width: 70px;
            }
            .student-fullname {
                font-size: 0.65rem;
            }
            .icon-badge {
                padding: 1px 3px;
                font-size: 0.6rem;
            }
            .refresh-indicator {
                bottom: 10px;
                right: 10px;
                font-size: 0.65rem;
                padding: 5px 10px;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <h1>
                <span>👁️</span>
                Просмотр студентов
            </h1>
            <a href="index.php" class="back-btn">← Назад</a>
        </div>
    </div>
    
    <div class="container-custom">
        <!-- Фильтры -->
        <form method="GET" id="filterForm" class="filters-bar">
            <div class="filter-group">
                <label class="filter-label">Группа</label>
                <select name="group_id" class="filter-select" onchange="this.form.submit()">
                    <option value="0">-- Выберите группу --</option>
                    <?php foreach ($groups as $group): ?>
                        <option value="<?php echo $group['id']; ?>" <?php echo $selectedGroup == $group['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($group['name']); ?>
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
            <div class="filter-group refresh-group">
                <label class="filter-label">Обновлять каждые (сек)</label>
                <input type="number" name="refresh" class="refresh-input" id="refreshIntervalInput" 
                       value="<?php echo $refreshInterval; ?>" min="5" max="3600" step="1">
            </div>
            <button type="submit" class="submit-btn">Применить</button>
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
            <!-- Статистика -->
            <?php
            $totalStudents = count($students);
            $totalEvents = count($events);
            $totalAssigned = 0;
            foreach ($assignedIcons as $studentAssigned) {
                foreach ($studentAssigned as $eventAssigned) {
                    $totalAssigned += count($eventAssigned);
                }
            }
            $totalGeneral = 0;
            foreach ($studentGeneralIcons as $icons) {
                $totalGeneral += count($icons);
            }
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
            
            <!-- Таблица -->
            <div class="table-wrapper" id="tableWrapper">
                <table class="view-table" id="dataTable">
                    <thead>
                        <tr>
                            <th>Студент</th>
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
                                                <span class="general-icon-sm" data-tooltip="<?php echo htmlspecialchars($icon['name']); ?>">
                                                    <span style="color: <?php echo htmlspecialchars($icon['color']); ?>">
                                                        <?php echo htmlspecialchars($icon['unicode_char']); ?>
                                                    </span>
                                                    <span class="tooltip-text"><?php echo htmlspecialchars($icon['name']); ?></span>
                                                </span>
                                            <?php endforeach; ?>
                                        <?php else: ?>
                                            <span class="compact-text">—</span>
                                        <?php endif; ?>
                                    </div>
                                    <?php if ($student['note']): ?>
                                        <div class="compact-text" style="margin-top: 3px;" data-tooltip="<?php echo htmlspecialchars($student['note']); ?>">
                                            📝
                                            <span class="tooltip-text"><?php echo htmlspecialchars($student['note']); ?></span>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <?php foreach ($events as $event): ?>
                                    <td class="event-cell" id="cell-<?php echo $student['id']; ?>-<?php echo $event['id']; ?>">
                                        <div class="icons-in-cell" id="icons-<?php echo $student['id']; ?>-<?php echo $event['id']; ?>">
                                            <?php if (isset($assignedIcons[$student['id']][$event['id']]) && count($assignedIcons[$student['id']][$event['id']]) > 0): ?>
                                                <?php foreach ($assignedIcons[$student['id']][$event['id']] as $icon): ?>
                                                    <span class="icon-badge" data-tooltip="<?php echo htmlspecialchars($icon['name']); ?>">
                                                        <span style="color: <?php echo htmlspecialchars($icon['color']); ?>">
                                                            <?php echo htmlspecialchars($icon['unicode_char']); ?>
                                                        </span>
                                                        <span class="tooltip-text"><?php echo htmlspecialchars($icon['name']); ?></span>
                                                    </span>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <span class="no-icon">—</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                <?php endforeach; ?>
                            </td>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Индикатор обновления -->
            <div class="refresh-indicator" id="refreshIndicator">
                <span>🔄 Обновление через</span>
                <span class="refresh-timer" id="refreshTimer"><?php echo $refreshInterval; ?></span>
                <span>сек</span>
            </div>
            
            <!-- Легенда -->
            <div class="stats-grid" style="margin-top: 1rem; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));">
                <div class="stat-card" style="text-align: left;">
                    <strong>📌 Легенда:</strong><br>
                    🏷️ <strong>Общие иконки</strong> - под именем<br>
                    🎯 <strong>Иконки в ячейках</strong> - за событие<br>
                    🔍 <strong>Наведите курсор</strong> - название иконки<br>
                    🔄 <strong>Автообновление</strong> - каждые <?php echo $refreshInterval; ?> сек
                </div>
                <div class="stat-card" style="text-align: left;">
                    <strong>📊 Информация:</strong><br>
                    📅 <strong>Даты</strong> - в заголовках столбцов<br>
                    👥 <strong>Студенты</strong> - фамилия и имя<br>
                    📝 <strong>Примечания</strong> - значок 📝<br>
                    🎨 <strong>Цвет иконок</strong> - сохранён
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <script>
        let refreshIntervalSeconds = <?php echo $refreshInterval; ?>;
        let currentTimer = refreshIntervalSeconds;
        let autoRefreshInterval = null;
        let isUpdating = false;
        
        // Функция обновления данных через AJAX
        async function refreshData() {
            if (isUpdating) return;
            isUpdating = true;
            
            const groupId = document.querySelector('select[name="group_id"]').value;
            const dateFrom = document.querySelector('input[name="date_from"]').value;
            const dateTo = document.querySelector('input[name="date_to"]').value;
            
            if (!groupId || groupId === '0') {
                isUpdating = false;
                return;
            }
            
            // Показываем индикатор загрузки
            const indicator = document.getElementById('refreshIndicator');
            if (indicator) {
                const originalHtml = indicator.innerHTML;
                indicator.innerHTML = '<span>🔄 Обновление...</span><div class="refresh-spinner"></div>';
            }
            
            try {
                const response = await fetch(`students_view.php?ajax=get_data&group_id=${groupId}&date_from=${dateFrom}&date_to=${dateTo}&refresh=${refreshIntervalSeconds}`);
                const data = await response.json();
                
                if (data && data.students) {
                    updateTable(data);
                    updateStats(data.stats);
                }
            } catch (error) {
                console.error('Error refreshing data:', error);
            } finally {
                // Восстанавливаем индикатор
                if (indicator) {
                    indicator.innerHTML = '<span>🔄 Обновление через</span><span class="refresh-timer" id="refreshTimer">' + refreshIntervalSeconds + '</span><span>сек</span>';
                }
                isUpdating = false;
            }
        }
        
        // Обновление таблицы
        function updateTable(data) {
            const students = data.students;
            const events = data.events;
            const generalIcons = data.generalIcons;
            const assignedIcons = data.assignedIcons;
            
            // Обновляем каждую строку
            for (const studentId in students) {
                const row = document.getElementById(`row-${studentId}`);
                if (!row) continue;
                
                const student = students[studentId];
                
                // Обновляем общие иконки
                const generalContainer = document.getElementById(`general-${studentId}`);
                if (generalContainer && generalIcons[studentId]) {
                    let iconsHtml = '';
                    generalIcons[studentId].forEach(icon => {
                        iconsHtml += `
                            <span class="general-icon-sm" data-tooltip="${escapeHtml(icon.name)}">
                                <span style="color: ${icon.color}">${icon.unicode_char}</span>
                                <span class="tooltip-text">${escapeHtml(icon.name)}</span>
                            </span>
                        `;
                    });
                    if (iconsHtml === '') {
                        iconsHtml = '<span class="compact-text">—</span>';
                    }
                    generalContainer.innerHTML = iconsHtml;
                }
                
                // Обновляем ячейки событий
                for (const eventId in events) {
                    const cellContainer = document.getElementById(`icons-${studentId}-${eventId}`);
                    if (cellContainer) {
                        let iconsHtml = '';
                        if (assignedIcons[studentId] && assignedIcons[studentId][eventId]) {
                            assignedIcons[studentId][eventId].forEach(icon => {
                                iconsHtml += `
                                    <span class="icon-badge" data-tooltip="${escapeHtml(icon.name)}">
                                        <span style="color: ${icon.color}">${icon.unicode_char}</span>
                                        <span class="tooltip-text">${escapeHtml(icon.name)}</span>
                                    </span>
                                `;
                            });
                        }
                        if (iconsHtml === '') {
                            iconsHtml = '<span class="no-icon">—</span>';
                        }
                        cellContainer.innerHTML = iconsHtml;
                    }
                }
                
                // Анимация обновления строки
                row.classList.add('updating-row');
                setTimeout(() => row.classList.remove('updating-row'), 500);
            }
        }
        
        // Обновление статистики
        function updateStats(stats) {
            if (stats) {
                const statStudents = document.getElementById('statStudents');
                const statEvents = document.getElementById('statEvents');
                const statAssigned = document.getElementById('statAssigned');
                const statGeneral = document.getElementById('statGeneral');
                
                if (statStudents) statStudents.textContent = stats.students || 0;
                if (statEvents) statEvents.textContent = stats.events || 0;
                if (statAssigned) statAssigned.textContent = stats.assigned || 0;
                if (statGeneral) statGeneral.textContent = stats.general || 0;
            }
        }
        
        // Экранирование HTML
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        // Таймер обратного отсчета
        function startTimer() {
            if (autoRefreshInterval) clearInterval(autoRefreshInterval);
            
            let timer = refreshIntervalSeconds;
            const timerElement = document.getElementById('refreshTimer');
            
            // Обновляем интервал в индикаторе
            if (timerElement) {
                timerElement.textContent = timer;
            }
            
            autoRefreshInterval = setInterval(() => {
                timer--;
                if (timerElement) {
                    timerElement.textContent = timer;
                }
                
                if (timer <= 0) {
                    refreshData();
                    timer = refreshIntervalSeconds;
                    if (timerElement) {
                        timerElement.textContent = timer;
                    }
                }
            }, 1000);
        }
        
        // Изменение интервала обновления
        function updateRefreshInterval() {
            const input = document.getElementById('refreshIntervalInput');
            let newValue = parseInt(input.value);
            
            if (isNaN(newValue)) newValue = 60;
            if (newValue < 5) newValue = 5;
            if (newValue > 3600) newValue = 3600;
            
            if (newValue !== refreshIntervalSeconds) {
                refreshIntervalSeconds = newValue;
                // Обновляем URL с новым интервалом
                const url = new URL(window.location.href);
                url.searchParams.set('refresh', refreshIntervalSeconds);
                window.location.href = url.toString();
            }
        }
        
        // Проверка скролла
        function checkScroll() {
            const wrapper = document.getElementById('tableWrapper');
            if (wrapper) {
                const indicator = document.getElementById('scrollIndicator');
                if (wrapper.scrollWidth > wrapper.clientWidth) {
                    if (!indicator) {
                        const newIndicator = document.createElement('div');
                        newIndicator.id = 'scrollIndicator';
                        newIndicator.className = 'scroll-indicator';
                        newIndicator.innerHTML = '<span>◀ Прокрутите таблицу вправо ▶</span>';
                        wrapper.parentNode.insertBefore(newIndicator, wrapper.nextSibling);
                    }
                } else if (indicator) {
                    indicator.remove();
                }
            }
        }
        
        // Инициализация
        document.addEventListener('DOMContentLoaded', function() {
            if (<?php echo $selectedGroup; ?> > 0) {
                startTimer();
                setTimeout(checkScroll, 100);
                window.addEventListener('resize', checkScroll);
            }
            
            // Обработчик изменения интервала
            const refreshInput = document.getElementById('refreshIntervalInput');
            if (refreshInput) {
                let timeout;
                refreshInput.addEventListener('input', function() {
                    clearTimeout(timeout);
                    timeout = setTimeout(() => {
                        updateRefreshInterval();
                    }, 500);
                });
            }
        });
        
        // Остановка интервала при уходе со страницы
        window.addEventListener('beforeunload', function() {
            if (autoRefreshInterval) clearInterval(autoRefreshInterval);
        });
    </script>
    
    <style>
        .scroll-indicator {
            text-align: center;
            padding: 8px;
            background: #f8f9fa;
            border-radius: 8px;
            margin-top: 10px;
            font-size: 0.75rem;
            color: #667eea;
        }
    </style>
</body>
</html>