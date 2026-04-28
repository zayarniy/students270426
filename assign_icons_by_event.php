<?php
require_once 'db_config.php';

if (!isAuthenticated()) {
    header('Location: login.php');
    exit;
}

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
$dateRange = isset($_GET['date_range']) ? $_GET['date_range'] : 'week';
$customDateFrom = isset($_GET['date_from']) ? $_GET['date_from'] : '';
$customDateTo = isset($_GET['date_to']) ? $_GET['date_to'] : '';

// Вычисление диапазона дат
$dateFrom = '';
$dateTo = '';
$today = date('Y-m-d');

switch ($dateRange) {
    case 'today':
        $dateFrom = $today;
        $dateTo = $today;
        break;
    case 'week':
        $dateFrom = date('Y-m-d', strtotime('monday this week'));
        $dateTo = date('Y-m-d', strtotime('sunday this week'));
        break;
    case 'next_week':
        $dateFrom = date('Y-m-d', strtotime('next monday'));
        $dateTo = date('Y-m-d', strtotime('next sunday'));
        break;
    case 'month':
        $dateFrom = date('Y-m-01');
        $dateTo = date('Y-m-t');
        break;
    case 'next_month':
        $dateFrom = date('Y-m-01', strtotime('first day of next month'));
        $dateTo = date('Y-m-t', strtotime('last day of next month'));
        break;
    case 'custom':
        $dateFrom = $customDateFrom;
        $dateTo = $customDateTo;
        break;
    default:
        $dateFrom = date('Y-m-d', strtotime('monday this week'));
        $dateTo = date('Y-m-d', strtotime('sunday this week'));
}

// Получение событий для выбранной группы в диапазоне дат
$events = [];
if ($selectedGroup > 0 && $dateFrom && $dateTo) {
    try {
        $stmt = $pdo->prepare("
            SELECT * FROM calendar_events 
            WHERE group_id = ? AND event_date BETWEEN ? AND ?
            ORDER BY event_date ASC, event_time ASC
        ");
        $stmt->execute([$selectedGroup, $dateFrom, $dateTo]);
        $events = $stmt->fetchAll();
    } catch (PDOException $e) {
        $error = "Ошибка загрузки событий: " . $e->getMessage();
    }
}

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

// Получение назначенных иконок для событий
$assignedIcons = [];
if (!empty($students) && !empty($events)) {
    $eventIds = array_column($events, 'id');
    $studentIds = array_column($students, 'id');
    $placeholders = implode(',', array_fill(0, count($eventIds), '?'));
    
    try {
        $stmt = $pdo->prepare("
            SELECT sih.student_id, sih.icon_id, sih.event_id, i.unicode_char, i.name, i.color 
            FROM student_icons_history sih
            JOIN icons i ON sih.icon_id = i.id
            WHERE sih.student_id IN (" . implode(',', array_fill(0, count($studentIds), '?')) . ") 
            AND sih.event_id IN ($placeholders)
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

// Обработка AJAX запросов
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    $student_id = intval($_POST['student_id'] ?? 0);
    $icon_id = intval($_POST['icon_id'] ?? 0);
    $event_id = intval($_POST['event_id'] ?? 0);
    
    if ($_POST['action'] === 'assign') {
        try {
            $stmt = $pdo->prepare("SELECT id FROM student_icons_history WHERE student_id = ? AND icon_id = ? AND event_id = ?");
            $stmt->execute([$student_id, $icon_id, $event_id]);
            if (!$stmt->fetch()) {
                $stmt = $pdo->prepare("INSERT INTO student_icons_history (student_id, icon_id, event_id, assigned_by) VALUES (?, ?, ?, ?)");
                $stmt->execute([$student_id, $icon_id, $event_id, $_SESSION['user_name'] ?? 'Admin']);
                echo json_encode(['success' => true, 'action' => 'assigned']);
            } else {
                echo json_encode(['success' => false, 'message' => 'Иконка уже назначена']);
            }
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
    
    if ($_POST['action'] === 'remove') {
        try {
            $stmt = $pdo->prepare("DELETE FROM student_icons_history WHERE student_id = ? AND icon_id = ? AND event_id = ?");
            $stmt->execute([$student_id, $icon_id, $event_id]);
            echo json_encode(['success' => true, 'action' => 'removed']);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
}

// AJAX получение иконок для студента по событию
if (isset($_GET['ajax']) && $_GET['ajax'] == 'get_icons' && isset($_GET['student_id']) && isset($_GET['event_id'])) {
    header('Content-Type: application/json');
    $studentId = intval($_GET['student_id']);
    $eventId = intval($_GET['event_id']);
    try {
        $stmt = $pdo->prepare("
            SELECT sih.icon_id, i.unicode_char, i.name, i.color 
            FROM student_icons_history sih
            JOIN icons i ON sih.icon_id = i.id
            WHERE sih.student_id = ? AND sih.event_id = ?
            ORDER BY i.sort_order ASC
        ");
        $stmt->execute([$studentId, $eventId]);
        $icons = $stmt->fetchAll();
        echo json_encode($icons);
    } catch (PDOException $e) {
        echo json_encode([]);
    }
    exit;
}

// Получение информации о назначенных иконках для ячеек
$cellData = [];
foreach ($students as $student) {
    foreach ($events as $event) {
        $key = $student['id'] . '_' . $event['id'];
        $cellData[$key] = isset($assignedIcons[$student['id']][$event['id']]) 
            ? $assignedIcons[$student['id']][$event['id']] 
            : [];
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=yes">
    <title>Назначение иконок по событиям - Мои студенты</title>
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
            padding-bottom: 20px;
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
            max-width: 1400px;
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
            max-width: 1400px;
            margin: 0 auto;
            padding: 1rem;
        }
        
        /* Выбор группы */
        .group-selector {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        
        .group-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-top: 8px;
        }
        
        .group-btn {
            padding: 8px 16px;
            background: #f0f0f0;
            border: none;
            border-radius: 25px;
            font-size: 0.9rem;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .group-btn.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        /* Панель выбора диапазона */
        .date-range-panel {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        
        .range-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 15px;
        }
        
        .range-btn {
            padding: 8px 16px;
            background: #f0f0f0;
            border: none;
            border-radius: 25px;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .range-btn.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .custom-range {
            display: none;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
            padding-top: 10px;
            border-top: 1px solid #e0e0e0;
        }
        
        .custom-range.active {
            display: flex;
        }
        
        .date-input {
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 10px;
            font-size: 0.85rem;
        }
        
        .apply-btn {
            padding: 8px 20px;
            background: #667eea;
            color: white;
            border: none;
            border-radius: 10px;
            cursor: pointer;
        }
        
        /* Таблица */
        .table-container {
            background: white;
            border-radius: 16px;
            overflow-x: auto;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        
        .event-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 800px;
        }
        
        .event-table th {
            padding: 1rem;
            background: #f8f9fa;
            font-weight: 600;
            font-size: 0.85rem;
            border-bottom: 2px solid #e0e0e0;
            text-align: center;
        }
        
        .event-table td {
            padding: 0.8rem;
            border-bottom: 1px solid #f0f0f0;
            vertical-align: middle;
            text-align: center;
        }
        
        .student-cell {
            text-align: left !important;
            min-width: 180px;
            background: #fafafa;
            font-weight: 500;
        }
        
        .student-name {
            font-size: 0.95rem;
        }
        
        .student-patronymic {
            font-size: 0.7rem;
            color: #888;
        }
        
        .event-header-cell {
            min-width: 120px;
        }
        
        .event-date {
            font-size: 0.8rem;
            color: #667eea;
            font-weight: normal;
        }
        
        .event-title {
            font-weight: 600;
            font-size: 0.85rem;
        }
        
        .event-time {
            font-size: 0.7rem;
            color: #888;
        }
        
        /* Ячейка с иконками */
        .icons-cell {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            justify-content: center;
            align-items: center;
            min-height: 60px;
        }
        
        .assigned-icon {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: #e8eaf6;
            padding: 5px 10px;
            border-radius: 25px;
            font-size: 0.8rem;
            cursor: pointer;
            transition: all 0.2s;
            border: 1px solid #667eea;
        }
        
        .assigned-icon:active {
            transform: scale(0.95);
        }
        
        .add-icon-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 32px;
            height: 32px;
            background: #f0f0f0;
            border: 1px dashed #ccc;
            border-radius: 25px;
            font-size: 1.2rem;
            color: #667eea;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .add-icon-btn:active {
            transform: scale(0.95);
            background: #e8eaf6;
        }
        
        /* Модальное окно выбора иконок */
        .modal-custom {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0,0,0,0.5);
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
            max-height: 80vh;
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
        }
        
        .modal-body {
            padding: 1.2rem;
        }
        
        .icons-selector {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(80px, 1fr));
            gap: 10px;
        }
        
        .selector-icon {
            background: #f8f9fa;
            border: 1px solid #e0e0e0;
            border-radius: 12px;
            padding: 10px 5px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .selector-icon:active {
            transform: scale(0.95);
        }
        
        .selector-icon.selected {
            background: #e8eaf6;
            border-color: #667eea;
        }
        
        .selector-emoji {
            font-size: 1.8rem;
            display: block;
        }
        
        .selector-name {
            font-size: 0.7rem;
            color: #666;
            margin-top: 5px;
        }
        
        .empty-state {
            text-align: center;
            padding: 3rem;
            background: white;
            border-radius: 20px;
        }
        
        .empty-icon {
            font-size: 4rem;
            margin-bottom: 1rem;
        }
        
        .toast-message {
            position: fixed;
            bottom: 20px;
            left: 50%;
            transform: translateX(-50%);
            background: #333;
            color: white;
            padding: 10px 20px;
            border-radius: 30px;
            font-size: 0.85rem;
            z-index: 2000;
            animation: fadeInUp 0.3s ease;
        }
        
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateX(-50%) translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateX(-50%) translateY(0);
            }
        }
        
        .updating-cell {
            animation: pulse 0.5s ease;
        }
        
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.5; }
            100% { opacity: 1; }
        }
        
        .info-text {
            font-size: 0.8rem;
            color: #666;
            margin-top: 1rem;
            text-align: center;
        }
        
        @media (max-width: 768px) {
            .event-title {
                font-size: 0.75rem;
            }
            .student-name {
                font-size: 0.85rem;
            }
            .assigned-icon {
                font-size: 0.7rem;
                padding: 3px 8px;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <h1>
                <span>🏆</span>
                Назначение иконок по событиям
            </h1>
            <a href="index.php" class="back-btn">← Назад</a>
        </div>
    </div>
    
    <div class="container-custom">
        <!-- Выбор группы -->
        <div class="group-selector">
            <label style="font-weight: 500; font-size: 0.9rem;">Выберите группу:</label>
            <div class="group-buttons">
                <?php foreach ($groups as $group): ?>
                    <button type="button" class="group-btn <?php echo $selectedGroup == $group['id'] ? 'active' : ''; ?>" 
                            onclick="selectGroup(<?php echo $group['id']; ?>)">
                        <?php echo htmlspecialchars($group['name']); ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
        
        <!-- Выбор диапазона дат -->
        <div class="date-range-panel">
            <div class="range-buttons">
                <button type="button" class="range-btn <?php echo $dateRange == 'today' ? 'active' : ''; ?>" onclick="setDateRange('today')">📅 Сегодня</button>
                <button type="button" class="range-btn <?php echo $dateRange == 'week' ? 'active' : ''; ?>" onclick="setDateRange('week')">📊 Текущая неделя</button>
                <button type="button" class="range-btn <?php echo $dateRange == 'next_week' ? 'active' : ''; ?>" onclick="setDateRange('next_week')">⏩ Следующая неделя</button>
                <button type="button" class="range-btn <?php echo $dateRange == 'month' ? 'active' : ''; ?>" onclick="setDateRange('month')">🗓️ Текущий месяц</button>
                <button type="button" class="range-btn <?php echo $dateRange == 'next_month' ? 'active' : ''; ?>" onclick="setDateRange('next_month')">📆 Следующий месяц</button>
                <button type="button" class="range-btn <?php echo $dateRange == 'custom' ? 'active' : ''; ?>" onclick="showCustomRange()">⚙️ Свой диапазон</button>
            </div>
            
            <div class="custom-range <?php echo $dateRange == 'custom' ? 'active' : ''; ?>" id="customRange">
                <input type="date" class="date-input" id="customDateFrom" value="<?php echo htmlspecialchars($customDateFrom); ?>" placeholder="Дата от">
                <span>—</span>
                <input type="date" class="date-input" id="customDateTo" value="<?php echo htmlspecialchars($customDateTo); ?>" placeholder="Дата до">
                <button class="apply-btn" onclick="applyCustomRange()">Применить</button>
            </div>
        </div>
        
        <?php if ($selectedGroup == 0): ?>
            <div class="empty-state">
                <div class="empty-icon">👥</div>
                <h5>Выберите группу</h5>
                <p class="text-muted">Выберите группу из списка выше, чтобы начать назначение иконок по событиям</p>
            </div>
        <?php elseif (empty($students)): ?>
            <div class="empty-state">
                <div class="empty-icon">👨‍🎓</div>
                <h5>Нет студентов</h5>
                <p class="text-muted">В выбранной группе нет студентов.</p>
                <a href="students_management.php?group_id=<?php echo $selectedGroup; ?>" class="btn btn-primary mt-3">Добавить студентов</a>
            </div>
        <?php elseif (empty($events)): ?>
            <div class="empty-state">
                <div class="empty-icon">📅</div>
                <h5>Нет событий</h5>
                <p class="text-muted">В выбранном диапазоне нет событий для этой группы.</p>
                <a href="events_management.php?group_id=<?php echo $selectedGroup; ?>" class="btn btn-primary mt-3">Создать событие</a>
            </div>
        <?php else: ?>
            <!-- Таблица событий и студентов -->
            <div class="table-container">
                <table class="event-table">
                    <thead>
                        <tr>
                            <th>Студент</th>
                            <?php foreach ($events as $event): ?>
                                <th class="event-header-cell">
                                    <div class="event-title"><?php echo htmlspecialchars($event['title']); ?></div>
                                    <div class="event-date"><?php echo date('d.m.Y', strtotime($event['event_date'])); ?></div>
                                    <?php if ($event['event_time']): ?>
                                        <div class="event-time"><?php echo date('H:i', strtotime($event['event_time'])); ?></div>
                                    <?php endif; ?>
                                </th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($students as $student): ?>
                            <tr id="student-row-<?php echo $student['id']; ?>">
                                <td class="student-cell">
                                    <div class="student-name">
                                        <?php echo htmlspecialchars($student['last_name'] . ' ' . $student['first_name']); ?>
                                    </div>
                                    <?php if ($student['patronymic']): ?>
                                        <div class="student-patronymic"><?php echo htmlspecialchars($student['patronymic']); ?></div>
                                    <?php endif; ?>
                                </td>
                                <?php foreach ($events as $event): ?>
                                    <?php 
                                    $cellKey = $student['id'] . '_' . $event['id'];
                                    $iconsInCell = $cellData[$cellKey] ?? [];
                                    ?>
                                    <td id="cell-<?php echo $student['id']; ?>-<?php echo $event['id']; ?>">
                                        <div class="icons-cell" id="icons-cell-<?php echo $student['id']; ?>-<?php echo $event['id']; ?>">
                                            <?php foreach ($iconsInCell as $icon): ?>
                                                <span class="assigned-icon" onclick="event.stopPropagation(); removeIcon(<?php echo $student['id']; ?>, <?php echo $icon['icon_id']; ?>, <?php echo $event['id']; ?>)">
                                                    <span style="color: <?php echo htmlspecialchars($icon['color']); ?>"><?php echo htmlspecialchars($icon['unicode_char']); ?></span>
                                                    <span><?php echo htmlspecialchars($icon['name']); ?></span>
                                                    <span style="color: #999;">×</span>
                                                </span>
                                            <?php endforeach; ?>
                                            <span class="add-icon-btn" onclick="openIconSelector(<?php echo $student['id']; ?>, <?php echo $event['id']; ?>)">+</span>
                                        </div>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="info-text">
                💡 Нажмите на иконку, чтобы удалить её. Нажмите на +, чтобы назначить новую иконку за это событие.
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Модальное окно выбора иконок -->
    <div id="iconSelectorModal" class="modal-custom">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Выберите иконку</h3>
                <button class="modal-close" onclick="closeModal()">×</button>
            </div>
            <div class="modal-body">
                <div class="icons-selector" id="iconsSelector">
                    <?php foreach ($allIcons as $icon): ?>
                        <div class="selector-icon" data-icon-id="<?php echo $icon['id']; ?>" onclick="selectIconForAssignment(<?php echo $icon['id']; ?>)">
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
        let currentStudentId = null;
        let currentEventId = null;
        let autoRefreshInterval = null;
        
        // Выбор группы
        function selectGroup(groupId) {
            const url = new URL(window.location.href);
            url.searchParams.set('group_id', groupId);
            window.location.href = url.toString();
        }
        
        // Установка диапазона дат
        function setDateRange(range) {
            const url = new URL(window.location.href);
            url.searchParams.set('date_range', range);
            url.searchParams.delete('date_from');
            url.searchParams.delete('date_to');
            window.location.href = url.toString();
        }
        
        function showCustomRange() {
            document.getElementById('customRange').classList.add('active');
            const url = new URL(window.location.href);
            url.searchParams.set('date_range', 'custom');
            window.location.href = url.toString();
        }
        
        function applyCustomRange() {
            const dateFrom = document.getElementById('customDateFrom').value;
            const dateTo = document.getElementById('customDateTo').value;
            
            if (!dateFrom || !dateTo) {
                alert('Выберите обе даты');
                return;
            }
            
            const url = new URL(window.location.href);
            url.searchParams.set('date_range', 'custom');
            url.searchParams.set('date_from', dateFrom);
            url.searchParams.set('date_to', dateTo);
            window.location.href = url.toString();
        }
        
        // Открытие модального окна выбора иконок
        function openIconSelector(studentId, eventId) {
            currentStudentId = studentId;
            currentEventId = eventId;
            
            // Подсвечиваем уже назначенные иконки
            const cell = document.getElementById(`icons-cell-${studentId}-${eventId}`);
            const assignedIcons = cell.querySelectorAll('.assigned-icon');
            const assignedIconIds = [];
            
            assignedIcons.forEach(icon => {
                const onclickAttr = icon.getAttribute('onclick');
                const match = onclickAttr.match(/removeIcon\((\d+), (\d+), (\d+)\)/);
                if (match) {
                    assignedIconIds.push(parseInt(match[2]));
                }
            });
            
            // Обновляем выделение в модальном окне
            const selectorIcons = document.querySelectorAll('.selector-icon');
            selectorIcons.forEach(icon => {
                const iconId = parseInt(icon.getAttribute('data-icon-id'));
                if (assignedIconIds.includes(iconId)) {
                    icon.classList.add('selected');
                } else {
                    icon.classList.remove('selected');
                }
            });
            
            document.getElementById('iconSelectorModal').classList.add('active');
        }
        
        // Выбор иконки для назначения
        async function selectIconForAssignment(iconId) {
            await assignIcon(currentStudentId, iconId, currentEventId);
            closeModal();
        }
        
        // Назначение иконки
        async function assignIcon(studentId, iconId, eventId) {
            try {
                const formData = new FormData();
                formData.append('action', 'assign');
                formData.append('student_id', studentId);
                formData.append('icon_id', iconId);
                formData.append('event_id', eventId);
                
                const response = await fetch(window.location.href, {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    await reloadCell(studentId, eventId);
                    showToast('✓ Иконка назначена');
                } else {
                    showToast(result.message || 'Ошибка при назначении', true);
                }
            } catch (error) {
                console.error('Error:', error);
                showToast('Ошибка сети', true);
            }
        }
        
        // Удаление иконки
        async function removeIcon(studentId, iconId, eventId) {
            try {
                const formData = new FormData();
                formData.append('action', 'remove');
                formData.append('student_id', studentId);
                formData.append('icon_id', iconId);
                formData.append('event_id', eventId);
                
                const response = await fetch(window.location.href, {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    await reloadCell(studentId, eventId);
                    showToast('✓ Иконка удалена');
                } else {
                    showToast(result.message || 'Ошибка при удалении', true);
                }
            } catch (error) {
                console.error('Error:', error);
                showToast('Ошибка сети', true);
            }
        }
        
        // Перезагрузка ячейки
        async function reloadCell(studentId, eventId) {
            const cell = document.getElementById(`icons-cell-${studentId}-${eventId}`);
            if (!cell) return;
            
            cell.classList.add('updating-cell');
            
            try {
                const response = await fetch(`${window.location.href}&ajax=get_icons&student_id=${studentId}&event_id=${eventId}`);
                const icons = await response.json();
                
                let html = '';
                icons.forEach(icon => {
                    html += `
                        <span class="assigned-icon" onclick="event.stopPropagation(); removeIcon(${studentId}, ${icon.icon_id}, ${eventId})">
                            <span style="color: ${icon.color}">${icon.unicode_char}</span>
                            <span>${icon.name}</span>
                            <span style="color: #999;">×</span>
                        </span>
                    `;
                });
                html += `<span class="add-icon-btn" onclick="openIconSelector(${studentId}, ${eventId})">+</span>`;
                
                cell.innerHTML = html;
            } catch (error) {
                console.error('Error reloading cell:', error);
            } finally {
                setTimeout(() => cell.classList.remove('updating-cell'), 300);
            }
        }
        
        // Перезагрузка всех ячеек
        async function reloadAllCells() {
            const cells = document.querySelectorAll('[id^="icons-cell-"]');
            for (const cell of cells) {
                const ids = cell.id.replace('icons-cell-', '').split('-');
                if (ids.length === 2) {
                    const studentId = parseInt(ids[0]);
                    const eventId = parseInt(ids[1]);
                    await reloadCell(studentId, eventId);
                }
            }
        }
        
        // Закрытие модального окна
        function closeModal() {
            document.getElementById('iconSelectorModal').classList.remove('active');
            currentStudentId = null;
            currentEventId = null;
        }
        
        // Показ уведомления
        function showToast(message, isError = false) {
            const existingToast = document.querySelector('.toast-message');
            if (existingToast) existingToast.remove();
            
            const toast = document.createElement('div');
            toast.className = 'toast-message';
            toast.style.background = isError ? '#f44336' : '#4caf50';
            toast.textContent = message;
            document.body.appendChild(toast);
            
            setTimeout(() => {
                if (toast && toast.parentNode) toast.remove();
            }, 2000);
        }
        
        // Автоматическое обновление (каждые 15 секунд)
        function startAutoRefresh() {
            if (autoRefreshInterval) clearInterval(autoRefreshInterval);
            autoRefreshInterval = setInterval(() => {
                if (document.querySelector('.event-table')) {
                    reloadAllCells();
                }
            }, 15000);
        }
        
        // Инициализация
        document.addEventListener('DOMContentLoaded', function() {
            startAutoRefresh();
        });
        
        // Закрытие модального окна по клику на фон
        document.getElementById('iconSelectorModal').addEventListener('click', function(e) {
            if (e.target === this) closeModal();
        });
        
        // Остановка автообновления
        window.addEventListener('beforeunload', function() {
            if (autoRefreshInterval) clearInterval(autoRefreshInterval);
        });
    </script>
</body>
</html>