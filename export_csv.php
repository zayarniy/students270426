<?php
require_once 'db_config.php';

if (!isAuthenticated()) {
    header('Location: login.php');
    exit;
}

// Функция для определения периода
function getPeriodDates($period, $customFrom = '', $customTo = '') {
    $today = new DateTime();
    $currentYear = intval($today->format('Y'));
    $currentMonth = intval($today->format('m'));
    
    switch ($period) {
        case 'current_month':
            return [
                'from' => date('Y-m-01'),
                'to' => date('Y-m-t'),
                'name' => 'Текущий месяц'
            ];
            
        case 'autumn_trimester':
            return [
                'from' => $currentYear . '-09-01',
                'to' => $currentYear . '-12-31',
                'name' => 'Осенний триместр ' . $currentYear
            ];
            
        case 'spring_trimester':
            return [
                'from' => $currentYear . '-01-01',
                'to' => $currentYear . '-06-31',
                'name' => 'Весенний триместр ' . $currentYear
            ];
            
        case 'academic_year':
            if ($currentMonth >= 9) {
                // Осенний триместр - берем текущий + следующий весенний
                return [
                    'from' => $currentYear . '-09-01',
                    'to' => ($currentYear + 1) . '-06-30',
                    'name' => 'Учебный год ' . $currentYear . '/' . ($currentYear + 1)
                ];
            } else {
                // Весенний триместр - берем предыдущий осенний + текущий
                return [
                    'from' => ($currentYear - 1) . '-09-01',
                    'to' => $currentYear . '-06-30',
                    'name' => 'Учебный год ' . ($currentYear - 1) . '/' . $currentYear
                ];
            }
            
        case 'custom':
            return [
                'from' => $customFrom ?: date('Y-m-d', strtotime('-30 days')),
                'to' => $customTo ?: date('Y-m-d'),
                'name' => 'Свой период'
            ];
            
        default:
            return [
                'from' => date('Y-m-01'),
                'to' => date('Y-m-t'),
                'name' => 'Текущий месяц'
            ];
    }
}

// Получение параметров
$selectedGroup = isset($_GET['group_id']) ? intval($_GET['group_id']) : 0;
$period = isset($_GET['period']) ? $_GET['period'] : 'current_month';
$customFrom = isset($_GET['custom_from']) ? $_GET['custom_from'] : '';
$customTo = isset($_GET['custom_to']) ? $_GET['custom_to'] : '';
$selectedStudents = isset($_GET['students']) ? array_map('intval', explode(',', $_GET['students'])) : [];

// Получаем даты периода
$periodDates = getPeriodDates($period, $customFrom, $customTo);
$dateFrom = $periodDates['from'];
$dateTo = $periodDates['to'];

// Получение списка групп
$groups = [];
try {
    $stmt = $pdo->query("SELECT * FROM `groups` ORDER BY name");
    $groups = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Ошибка загрузки групп: " . $e->getMessage();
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

// Получение событий за период
$events = [];
if ($selectedGroup > 0) {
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

// Получение общих иконок студентов
$studentGeneralIcons = [];
// Получение иконок за события
$assignedIcons = [];

if (!empty($students) && !empty($selectedStudents)) {
    $filteredStudentIds = $selectedStudents;
    $placeholders = implode(',', array_fill(0, count($filteredStudentIds), '?'));
    
    // Общие иконки
    try {
        $stmt = $pdo->prepare("
            SELECT sih.student_id, sih.icon_id, i.unicode_char, i.name, i.color 
            FROM student_icons_history sih
            JOIN icons i ON sih.icon_id = i.id
            WHERE sih.student_id IN ($placeholders) AND sih.event_id IS NULL
            ORDER BY i.sort_order ASC
        ");
        $stmt->execute($filteredStudentIds);
        $results = $stmt->fetchAll();
        foreach ($results as $row) {
            $studentGeneralIcons[$row['student_id']][] = $row;
        }
    } catch (PDOException $e) {}
    
    // Иконки за события
    if (!empty($events)) {
        $eventIds = array_column($events, 'id');
        $placeholdersEvents = implode(',', array_fill(0, count($eventIds), '?'));
        
        try {
            $stmt = $pdo->prepare("
                SELECT sih.student_id, sih.icon_id, sih.event_id, i.unicode_char, i.name, i.color 
                FROM student_icons_history sih
                JOIN icons i ON sih.icon_id = i.id
                WHERE sih.student_id IN ($placeholders) 
                AND sih.event_id IN ($placeholdersEvents)
                ORDER BY i.sort_order ASC
            ");
            $params = array_merge($filteredStudentIds, $eventIds);
            $stmt->execute($params);
            $results = $stmt->fetchAll();
            foreach ($results as $row) {
                $assignedIcons[$row['student_id']][$row['event_id']][] = $row;
            }
        } catch (PDOException $e) {}
    }
}

// ========================================
// ЭКСПОРТ В CSV
// ========================================
if (isset($_POST['export_csv'])) {
    $encoding = $_POST['encoding'] ?? 'UTF-8';
    $delimiter = $_POST['delimiter'] ?? ';';
    $exportPeriod = $_POST['export_period'] ?? 'current_month';
    $exportCustomFrom = $_POST['export_custom_from'] ?? '';
    $exportCustomTo = $_POST['export_custom_to'] ?? '';
    $exportGroupId = intval($_POST['export_group_id'] ?? 0);
    $exportStudents = isset($_POST['export_students']) ? array_map('intval', explode(',', $_POST['export_students'])) : [];
    
    // Получаем даты периода
    $exportPeriodDates = getPeriodDates($exportPeriod, $exportCustomFrom, $exportCustomTo);
    $exportDateFrom = $exportPeriodDates['from'];
    $exportDateTo = $exportPeriodDates['to'];
    
    try {
        // Получаем студентов
        $stmt = $pdo->prepare("
            SELECT s.*, g.name as group_name 
            FROM students s 
            LEFT JOIN `groups` g ON s.group_id = g.id 
            WHERE s.group_id = ? 
            ORDER BY s.last_name, s.first_name
        ");
        $stmt->execute([$exportGroupId]);
        $exportStudentsData = $stmt->fetchAll();
        
        // Фильтруем по выбранным студентам
        if (!empty($exportStudents)) {
            $exportStudentsData = array_filter($exportStudentsData, function($s) use ($exportStudents) {
                return in_array($s['id'], $exportStudents);
            });
        }
        
        // Получаем события
        $stmt = $pdo->prepare("
            SELECT * FROM calendar_events 
            WHERE group_id = ? AND event_date BETWEEN ? AND ?
            ORDER BY event_date ASC, event_time ASC
        ");
        $stmt->execute([$exportGroupId, $exportDateFrom, $exportDateTo]);
        $exportEvents = $stmt->fetchAll();
        
        // Получаем общие иконки
        $exportGeneralIcons = [];
        $exportAssignedIcons = [];
        
        if (!empty($exportStudentsData)) {
            $exportStudentIds = array_column($exportStudentsData, 'id');
            $placeholders = implode(',', array_fill(0, count($exportStudentIds), '?'));
            
            $stmt = $pdo->prepare("
                SELECT sih.student_id, sih.icon_id, i.unicode_char, i.name, i.color 
                FROM student_icons_history sih
                JOIN icons i ON sih.icon_id = i.id
                WHERE sih.student_id IN ($placeholders) AND sih.event_id IS NULL
            ");
            $stmt->execute($exportStudentIds);
            foreach ($stmt->fetchAll() as $row) {
                $exportGeneralIcons[$row['student_id']][] = $row;
            }
            
            if (!empty($exportEvents)) {
                $eventIds = array_column($exportEvents, 'id');
                $placeholdersEvents = implode(',', array_fill(0, count($eventIds), '?'));
                
                $stmt = $pdo->prepare("
                    SELECT sih.student_id, sih.icon_id, sih.event_id, i.unicode_char, i.name, i.color 
                    FROM student_icons_history sih
                    JOIN icons i ON sih.icon_id = i.id
                    WHERE sih.student_id IN ($placeholders) 
                    AND sih.event_id IN ($placeholdersEvents)
                ");
                $params = array_merge($exportStudentIds, $eventIds);
                $stmt->execute($params);
                foreach ($stmt->fetchAll() as $row) {
                    $exportAssignedIcons[$row['student_id']][$row['event_id']][] = $row;
                }
            }
        }
        
        // Формируем CSV
        $output = [];
        
        // Заголовок
        $header = ['Студент', 'Группа', 'Примечание'];
        foreach ($exportEvents as $event) {
            $header[] = $event['title'] . ' (' . date('d.m.Y', strtotime($event['event_date'])) . ')';
        }
        $header[] = 'Общие иконки';
        $output[] = $header;
        
        // Данные студентов
        foreach ($exportStudentsData as $student) {
            $row = [
                $student['last_name'] . ' ' . $student['first_name'] . ' ' . $student['patronymic'],
                $student['group_name'],
                $student['note'] ?? ''
            ];
            
            foreach ($exportEvents as $event) {
                $iconsText = '';
                if (isset($exportAssignedIcons[$student['id']][$event['id']])) {
                    $iconsList = [];
                    foreach ($exportAssignedIcons[$student['id']][$event['id']] as $icon) {
                        $iconsList[] = $icon['unicode_char'] . ' ' . $icon['name'];
                    }
                    $iconsText = implode(', ', $iconsList);
                }
                $row[] = $iconsText;
            }
            
            // Общие иконки
            $generalText = '';
            if (isset($exportGeneralIcons[$student['id']])) {
                $generalList = [];
                foreach ($exportGeneralIcons[$student['id']] as $icon) {
                    $generalList[] = $icon['unicode_char'] . ' ' . $icon['name'];
                }
                $generalText = implode(', ', $generalList);
            }
            $row[] = $generalText;
            
            $output[] = $row;
        }
        
        // Формируем имя файла
        $filename = 'students_export_' . date('Y-m-d_H-i-s') . '.csv';
        
        // Устанавливаем заголовки для скачивания
        header('Content-Type: text/csv; charset=' . ($encoding === 'ANSI' ? 'windows-1251' : 'utf-8'));
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');
        
        // Открываем поток вывода
        $fp = fopen('php://output', 'w');
        
        // BOM для UTF-8 (чтобы Excel корректно открывал)
        if ($encoding === 'UTF-8') {
            fwrite($fp, "\xEF\xBB\xBF");
        }
        
        // Записываем данные
        foreach ($output as $row) {
            if ($encoding === 'ANSI') {
                $convertedRow = array_map(function($cell) {
                    return mb_convert_encoding($cell, 'windows-1251', 'UTF-8');
                }, $row);
                fputcsv($fp, $convertedRow, $delimiter);
            } else {
                fputcsv($fp, $row, $delimiter);
            }
        }
        
        fclose($fp);
        exit;
        
    } catch (PDOException $e) {
        $error = "Ошибка экспорта: " . $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=yes">
    <title>Экспорт данных - Мои студенты</title>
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
        
        /* Панель настроек */
        .settings-panel {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        
        .settings-title {
            font-weight: 600;
            font-size: 1rem;
            margin-bottom: 12px;
            color: #667eea;
        }
        
        .settings-row {
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            align-items: flex-end;
            margin-bottom: 12px;
        }
        
        .setting-group {
            flex: 1;
            min-width: 150px;
        }
        
        .setting-label {
            font-size: 0.75rem;
            color: #666;
            margin-bottom: 5px;
            display: block;
        }
        
        .setting-select, .setting-input {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 10px;
            font-size: 0.9rem;
        }
        
        /* Периоды */
        .period-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            margin-top: 8px;
        }
        
        .period-btn {
            padding: 8px 16px;
            background: #f0f0f0;
            border: 2px solid transparent;
            border-radius: 25px;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .period-btn:hover {
            background: #e8eaf6;
        }
        
        .period-btn.active {
            background: #667eea;
            color: white;
            border-color: #667eea;
        }
        
        /* Кастомный период */
        .custom-period {
            display: none;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
            margin-top: 12px;
            padding-top: 12px;
            border-top: 1px solid #e0e0e0;
        }
        
        .custom-period.active {
            display: flex;
        }
        
        /* Студенты */
        .students-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 10px;
            margin-top: 12px;
            max-height: 400px;
            overflow-y: auto;
            padding: 4px;
        }
        
        .student-checkbox-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 12px;
            border: 1px solid #e0e0e0;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .student-checkbox-item:hover {
            background: #e8eaf6;
            border-color: #667eea;
        }
        
        .student-checkbox-item.selected {
            background: #e8eaf6;
            border-color: #667eea;
        }
        
        .student-checkbox-item input[type="checkbox"] {
            width: 20px;
            height: 20px;
            cursor: pointer;
            flex-shrink: 0;
        }
        
        .student-checkbox-info {
            flex: 1;
        }
        
        .student-checkbox-name {
            font-weight: 500;
            font-size: 0.9rem;
        }
        
        .student-checkbox-note {
            font-size: 0.7rem;
            color: #888;
        }
        
        /* Кнопки управления */
        .control-buttons {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 15px;
            padding-top: 15px;
            border-top: 1px solid #e0e0e0;
        }
        
        .btn-action {
            padding: 10px 20px;
            border: none;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            font-size: 0.9rem;
        }
        
        .btn-select-all {
            background: #e8eaf6;
            color: #667eea;
        }
        
        .btn-deselect-all {
            background: #f0f0f0;
            color: #666;
        }
        
        .btn-show {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .btn-export {
            background: #4caf50;
            color: white;
        }
        
        .btn-action:active {
            transform: scale(0.98);
        }
        
        /* Параметры экспорта */
        .export-options {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 15px;
            margin-top: 15px;
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            align-items: flex-end;
        }
        
        .export-option {
            flex: 1;
            min-width: 150px;
        }
        
        /* Результаты */
        .results-section {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            margin-top: 1rem;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        
        .results-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .results-count {
            background: #e8eaf6;
            padding: 8px 16px;
            border-radius: 25px;
            font-weight: 600;
            color: #667eea;
        }
        
        /* Таблица */
        .table-wrapper {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
            border-radius: 12px;
            border: 1px solid #e0e0e0;
        }
        
        .table-wrapper::-webkit-scrollbar {
            height: 8px;
            background-color: #f1f1f1;
        }
        
        .table-wrapper::-webkit-scrollbar-thumb {
            background: #667eea;
            border-radius: 8px;
        }
        
        .data-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 600px;
            font-size: 0.8rem;
        }
        
        .data-table th {
            padding: 0.6rem 0.4rem;
            background: #f8f9fa;
            font-weight: 600;
            border-bottom: 2px solid #e0e0e0;
            text-align: center;
            vertical-align: middle;
            position: sticky;
            top: 0;
            z-index: 10;
        }
        
        .data-table td {
            padding: 0.4rem;
            border-bottom: 1px solid #f0f0f0;
            vertical-align: middle;
        }
        
        .data-table th:first-child,
        .data-table td:first-child {
            position: sticky;
            left: 0;
            background: white;
            z-index: 5;
            text-align: left;
            min-width: 150px;
        }
        
        .data-table th:first-child {
            background: #f8f9fa;
            z-index: 15;
        }
        
        .data-table td:first-child {
            background: #fafafa;
            border-right: 2px solid #e0e0e0;
        }
        
        .event-header-cell {
            min-width: 100px;
        }
        
        .event-date-sm {
            font-size: 0.65rem;
            color: #667eea;
            font-weight: normal;
        }
        
        .event-time-sm {
            font-size: 0.6rem;
            color: #888;
        }
        
        .icons-in-cell {
            display: flex;
            flex-wrap: wrap;
            gap: 3px;
            justify-content: center;
            align-items: center;
            min-height: 30px;
        }
        
        .icon-badge {
            display: inline-flex;
            background: #e8eaf6;
            border-radius: 15px;
            padding: 2px 6px;
            font-size: 0.75rem;
            border: 1px solid #667eea;
            cursor: default;
            position: relative;
        }
        
        .general-icons-cell {
            background: #fff8e1;
        }
        
        .no-icon {
            color: #ccc;
            font-size: 0.7rem;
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
        
        .alert-info-custom {
            background: #e3f2fd;
            border-left: 4px solid #2196f3;
            padding: 12px;
            border-radius: 8px;
            margin-bottom: 12px;
            font-size: 0.85rem;
        }
        
        @media (max-width: 768px) {
            .settings-row {
                flex-direction: column;
            }
            .setting-group {
                width: 100%;
            }
            .students-list {
                grid-template-columns: 1fr;
            }
            .export-options {
                flex-direction: column;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <h1>
                <span>📤</span>
                Экспорт данных
            </h1>
            <a href="index.php" class="back-btn">← Назад</a>
        </div>
    </div>
    
    <div class="container-custom">
        <form method="GET" id="mainForm">
            <!-- Панель настроек -->
            <div class="settings-panel">
                <div class="settings-title">📋 Параметры экспорта</div>
                
                <!-- Выбор группы -->
                <div class="settings-row">
                    <div class="setting-group">
                        <label class="setting-label">Группа</label>
                        <select name="group_id" class="setting-select" onchange="document.getElementById('mainForm').submit()">
                            <option value="0">-- Выберите группу --</option>
                            <?php foreach ($groups as $group): ?>
                                <option value="<?php echo $group['id']; ?>" <?php echo $selectedGroup == $group['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($group['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <?php if ($selectedGroup > 0 && !empty($students)): ?>
                
                <!-- Выбор периода -->
                <div class="setting-group" style="margin-bottom: 12px;">
                    <label class="setting-label">Период</label>
                    <div class="period-buttons">
                        <button type="button" class="period-btn <?php echo $period == 'current_month' ? 'active' : ''; ?>" 
                                onclick="setPeriod('current_month')">📅 Текущий месяц</button>
                        <button type="button" class="period-btn <?php echo $period == 'autumn_trimester' ? 'active' : ''; ?>" 
                                onclick="setPeriod('autumn_trimester')">🍂 Осенний триместр</button>
                        <button type="button" class="period-btn <?php echo $period == 'spring_trimester' ? 'active' : ''; ?>" 
                                onclick="setPeriod('spring_trimester')">🌸 Весенний триместр</button>
                        <button type="button" class="period-btn <?php echo $period == 'academic_year' ? 'active' : ''; ?>" 
                                onclick="setPeriod('academic_year')">🎓 Учебный год</button>
                        <button type="button" class="period-btn <?php echo $period == 'custom' ? 'active' : ''; ?>" 
                                onclick="setPeriod('custom')">⚙️ Свой период</button>
                    </div>
                </div>
                
                <!-- Кастомный период -->
                <div class="custom-period <?php echo $period == 'custom' ? 'active' : ''; ?>" id="customPeriod">
                    <div class="setting-group">
                        <label class="setting-label">Дата от</label>
                        <input type="date" name="custom_from" class="setting-input" value="<?php echo htmlspecialchars($customFrom); ?>">
                    </div>
                    <div class="setting-group">
                        <label class="setting-label">Дата до</label>
                        <input type="date" name="custom_to" class="setting-input" value="<?php echo htmlspecialchars($customTo); ?>">
                    </div>
                </div>
                
                <!-- Информация о выбранном периоде -->
                <div class="alert-info-custom">
                    📅 Период: <strong><?php echo htmlspecialchars($periodDates['name']); ?></strong>
                    (с <?php echo date('d.m.Y', strtotime($dateFrom)); ?> по <?php echo date('d.m.Y', strtotime($dateTo)); ?>)
                    <br>📊 Найдено событий: <strong><?php echo count($events); ?></strong>
                    <br>👥 Студентов в группе: <strong><?php echo count($students); ?></strong>
                </div>
                
                <!-- Выбор студентов -->
                <div class="setting-group">
                    <label class="setting-label">Выберите студентов (отметьте нужных)</label>
                    <div class="students-list" id="studentsList">
                        <?php foreach ($students as $student): ?>
                            <label class="student-checkbox-item <?php echo in_array($student['id'], $selectedStudents) ? 'selected' : ''; ?>" 
                                   data-student-id="<?php echo $student['id']; ?>">
                                <input type="checkbox" class="student-checkbox" value="<?php echo $student['id']; ?>"
                                       <?php echo in_array($student['id'], $selectedStudents) ? 'checked' : ''; ?>
                                       onchange="toggleStudent(this)">
                                <div class="student-checkbox-info">
                                    <div class="student-checkbox-name">
                                        <?php echo htmlspecialchars($student['last_name'] . ' ' . $student['first_name']); ?>
                                    </div>
                                    <?php if ($student['patronymic']): ?>
                                        <div class="student-checkbox-note"><?php echo htmlspecialchars($student['patronymic']); ?></div>
                                    <?php endif; ?>
                                    <?php if ($student['note']): ?>
                                        <div class="student-checkbox-note">📝 <?php echo htmlspecialchars(mb_substr($student['note'], 0, 40)); ?></div>
                                    <?php endif; ?>
                                </div>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
                
                <!-- Кнопки управления -->
                <div class="control-buttons">
                    <button type="button" class="btn-action btn-select-all" onclick="selectAllStudents()">✅ Выбрать всех</button>
                    <button type="button" class="btn-action btn-deselect-all" onclick="deselectAllStudents()">❌ Снять всех</button>
                    <button type="submit" class="btn-action btn-show" name="show_data" value="1">👁️ Показать данные</button>
                </div>
                
                <?php endif; ?>
            </div>
        </form>
        
        <?php if ($selectedGroup == 0): ?>
            <div class="empty-state">
                <div class="empty-icon">📤</div>
                <h5>Выберите группу</h5>
                <p class="text-muted">Выберите группу для начала экспорта данных</p>
            </div>
        <?php elseif (empty($students)): ?>
            <div class="empty-state">
                <div class="empty-icon">👨‍🎓</div>
                <h5>Нет студентов</h5>
                <p class="text-muted">В выбранной группе нет студентов</p>
            </div>
        <?php elseif (!empty($selectedStudents) && isset($_GET['show_data'])): ?>
            
            <!-- Форма экспорта -->
            <form method="POST" id="exportForm" class="settings-panel">
                <div class="settings-title">💾 Параметры экспорта в CSV</div>
                
                <div class="export-options">
                    <div class="export-option">
                        <label class="setting-label">Кодировка</label>
                        <select name="encoding" class="setting-select">
                            <option value="UTF-8">UTF-8 (с BOM, для Excel)</option>
                            <option value="ANSI">ANSI (Windows-1251)</option>
                        </select>
                    </div>
                    <div class="export-option">
                        <label class="setting-label">Разделитель</label>
                        <select name="delimiter" class="setting-select">
                            <option value=";">Точка с запятой ( ; )</option>
                            <option value=",">Запятая ( , )</option>
                            <option value="&#9;">Табуляция ( \t )</option>
                            <option value="|">Вертикальная черта ( | )</option>
                        </select>
                    </div>
                    <div class="export-option">
                        <label class="setting-label">&nbsp;</label>
                        <button type="submit" name="export_csv" value="1" class="btn-action btn-export" style="width: 100%;">
                            📥 Экспортировать в CSV
                        </button>
                    </div>
                </div>
                
                <!-- Скрытые поля -->
                <input type="hidden" name="export_period" value="<?php echo htmlspecialchars($period); ?>">
                <input type="hidden" name="export_custom_from" value="<?php echo htmlspecialchars($customFrom); ?>">
                <input type="hidden" name="export_custom_to" value="<?php echo htmlspecialchars($customTo); ?>">
                <input type="hidden" name="export_group_id" value="<?php echo $selectedGroup; ?>">
                <input type="hidden" name="export_students" value="<?php echo implode(',', $selectedStudents); ?>">
            </form>
            
            <!-- Результаты -->
            <div class="results-section">
                <div class="results-header">
                    <div class="results-count">
                        👥 Выбрано студентов: <strong><?php echo count($selectedStudents); ?></strong>
                    </div>
                    <div class="results-count">
                        📅 Событий за период: <strong><?php echo count($events); ?></strong>
                    </div>
                </div>
                
                <?php if (empty($events)): ?>
                    <div class="alert alert-warning">В выбранном периоде нет событий для этой группы</div>
                <?php endif; ?>
                
                <div class="table-wrapper">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Студент</th>
                                <?php foreach ($events as $event): ?>
                                    <th class="event-header-cell">
                                        <div><?php echo htmlspecialchars(mb_substr($event['title'], 0, 12)); ?></div>
                                        <div class="event-date-sm"><?php echo date('d.m.Y', strtotime($event['event_date'])); ?></div>
                                        <?php if ($event['event_time']): ?>
                                            <div class="event-time-sm"><?php echo date('H:i', strtotime($event['event_time'])); ?></div>
                                        <?php endif; ?>
                                    </th>
                                <?php endforeach; ?>
                                <th class="general-icons-cell">📌 Общие иконки</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $student): ?>
                                <?php if (!in_array($student['id'], $selectedStudents)) continue; ?>
                                <tr>
                                    <td>
                                        <div style="font-weight: 600; font-size: 0.85rem;">
                                            <?php echo htmlspecialchars($student['last_name'] . ' ' . $student['first_name']); ?>
                                        </div>
                                        <?php if ($student['patronymic']): ?>
                                            <div style="font-size: 0.7rem; color: #888;">
                                                <?php echo htmlspecialchars($student['patronymic']); ?>
                                            </div>
                                        <?php endif; ?>
                                        <?php if ($student['note']): ?>
                                            <div style="font-size: 0.65rem; color: #999; margin-top: 3px;">
                                                📝 <?php echo htmlspecialchars(mb_substr($student['note'], 0, 30)); ?>
                                            </div>
                                        <?php endif; ?>
                                    </td>
                                    <?php foreach ($events as $event): ?>
                                        <td>
                                            <div class="icons-in-cell">
                                                <?php if (isset($assignedIcons[$student['id']][$event['id']])): ?>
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
                                    <td class="general-icons-cell">
                                        <div class="icons-in-cell">
                                            <?php if (isset($studentGeneralIcons[$student['id']])): ?>
                                                <?php foreach ($studentGeneralIcons[$student['id']] as $icon): ?>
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
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
            
        <?php elseif (!empty($selectedStudents)): ?>
            <div class="empty-state">
                <div class="empty-icon">👁️</div>
                <h5>Нажмите "Показать данные"</h5>
                <p class="text-muted">Выберите студентов и нажмите кнопку "Показать данные" для просмотра</p>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-icon">☑️</div>
                <h5>Выберите студентов</h5>
                <p class="text-muted">Отметьте нужных студентов в списке выше и нажмите "Показать данные"</p>
            </div>
        <?php endif; ?>
    </div>
    
    <script>
        function setPeriod(period) {
            const url = new URL(window.location.href);
            url.searchParams.set('period', period);
            if (period !== 'custom') {
                url.searchParams.delete('custom_from');
                url.searchParams.delete('custom_to');
            }
            url.searchParams.set('group_id', '<?php echo $selectedGroup; ?>');
            window.location.href = url.toString();
        }
        
        function toggleStudent(checkbox) {
            const item = checkbox.closest('.student-checkbox-item');
            if (checkbox.checked) {
                item.classList.add('selected');
            } else {
                item.classList.remove('selected');
            }
            updateStudentsInput();
        }
        
        function selectAllStudents() {
            document.querySelectorAll('.student-checkbox').forEach(cb => {
                cb.checked = true;
                cb.closest('.student-checkbox-item').classList.add('selected');
            });
            updateStudentsInput();
        }
        
        function deselectAllStudents() {
            document.querySelectorAll('.student-checkbox').forEach(cb => {
                cb.checked = false;
                cb.closest('.student-checkbox-item').classList.remove('selected');
            });
            updateStudentsInput();
        }
        
        function updateStudentsInput() {
            const selected = [];
            document.querySelectorAll('.student-checkbox:checked').forEach(cb => {
                selected.push(cb.value);
            });
            
            // Обновляем скрытое поле в форме экспорта
            const exportStudentsField = document.querySelector('input[name="export_students"]');
            if (exportStudentsField) {
                exportStudentsField.value = selected.join(',');
            }
            
            // Обновляем URL для сохранения выбора
            const url = new URL(window.location.href);
            if (selected.length > 0) {
                url.searchParams.set('students', selected.join(','));
            } else {
                url.searchParams.delete('students');
            }
            url.searchParams.delete('show_data');
            
            // Не перезагружаем страницу сразу, только сохраняем в history
            window.history.replaceState({}, '', url.toString());
        }
        
        // Обработка отправки формы с показом данных
        document.getElementById('mainForm')?.addEventListener('submit', function(e) {
            const selected = [];
            document.querySelectorAll('.student-checkbox:checked').forEach(cb => {
                selected.push(cb.value);
            });
            
            // Добавляем скрытое поле с выбранными студентами
            let hiddenInput = this.querySelector('input[name="students"]');
            if (!hiddenInput) {
                hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = 'students';
                this.appendChild(hiddenInput);
            }
            hiddenInput.value = selected.join(',');
        });
    </script>
</body>
</html>