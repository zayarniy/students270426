<?php
require_once 'db_config.php';

if (!isAuthenticated()) {
    header('Location: login.php');
    exit;
}
// В начале файла assign_icons_by_event.php добавьте загрузку банка событий
$eventBank = [];
try {
    $stmt = $pdo->query("SELECT * FROM event_bank WHERE is_active = 1 ORDER BY sort_order ASC, title ASC");
    $eventBank = $stmt->fetchAll();
} catch (PDOException $e) {
    // Игнорируем
}
// ============ ОБРАБОТКА ДОБАВЛЕНИЯ СОБЫТИЯ ============
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_event') {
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

            // Редирект на ту же страницу с сохранением группы и диапазона
            $redirectUrl = 'assign_icons_by_event.php?group_id=' . $group_id;
            if (isset($_POST['date_range'])) {
                $redirectUrl .= '&date_range=' . urlencode($_POST['date_range']);
            }
            if (isset($_POST['date_from'])) {
                $redirectUrl .= '&date_from=' . urlencode($_POST['date_from']);
            }
            if (isset($_POST['date_to'])) {
                $redirectUrl .= '&date_to=' . urlencode($_POST['date_to']);
            }
            $redirectUrl .= '&success=1';

            header('Location: ' . $redirectUrl);
            exit;
        } catch (PDOException $e) {
            $error = "Ошибка: " . $e->getMessage();
        }
    } else {
        $error = "Заполните обязательные поля (Дата и Группа)!";
    }
}

// ============ ПОКАЗ СООБЩЕНИЯ ОБ УСПЕХЕ ПОСЛЕ РЕДИРЕКТА ============
/*
if (isset($_GET['success']) && $_GET['success'] == '1') {
    $success = "Событие успешно добавлено!";
}*/

// Функция для определения дат семестра
function getSemesterDates()
{
    $currentDate = new DateTime();
    $currentYear = intval($currentDate->format('Y'));
    $currentMonth = intval($currentDate->format('m'));

    // Семестр начинается либо с 1 января, либо с 1 сентября
    if ($currentMonth < 9) {
        // Весенний семестр (январь - август)
        $startDate = new DateTime("$currentYear-01-01");
        $endDate = new DateTime("$currentYear-08-31");
    } else {
        // Осенний семестр (сентябрь - декабрь)
        $startDate = new DateTime("$currentYear-09-01");
        $endDate = new DateTime("$currentYear-12-31");
    }

    return [
        'start' => $startDate->format('Y-m-d'),
        'end' => $endDate->format('Y-m-d'),
        'name' => $currentMonth < 9 ? 'Весенний семестр' : 'Осенний семестр'
    ];
}

// Функция для определения дат учебного года
function getAcademicYearDates()
{
    $currentDate = new DateTime();
    $currentYear = intval($currentDate->format('Y'));
    $currentMonth = intval($currentDate->format('m'));

    if ($currentMonth < 9) {
        // До 1 сентября - учебный год начался в прошлом году
        $startDate = new DateTime(($currentYear - 1) . "-09-01");
        $endDate = new DateTime($currentYear . "-06-30");
        $yearName = ($currentYear - 1) . '/' . $currentYear;
    } else {
        // После 1 сентября - учебный год начался в этом году
        $startDate = new DateTime($currentYear . "-09-01");
        $endDate = new DateTime(($currentYear + 1) . "-06-30");
        $yearName = $currentYear . '/' . ($currentYear + 1);
    }

    return [
        'start' => $startDate->format('Y-m-d'),
        'end' => $endDate->format('Y-m-d'),
        'name' => $yearName
    ];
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

// Получаем даты для семестра и учебного года
$semester = getSemesterDates();
$academicYear = getAcademicYearDates();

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
    case 'semester':
        $dateFrom = $semester['start'];
        $dateTo = $semester['end'];
        break;
    case 'academic_year':
        $dateFrom = $academicYear['start'];
        $dateTo = $academicYear['end'];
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

// Получение всех иконок студентов (общие, не привязанные к событиям)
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

// Обработка AJAX запросов
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');

    $student_id = intval($_POST['student_id'] ?? 0);
    $icon_id = intval($_POST['icon_id'] ?? 0);
    $event_id = isset($_POST['event_id']) && $_POST['event_id'] !== '' ? intval($_POST['event_id']) : null;

    if ($_POST['action'] === 'assign') {
        try {
            $stmt = $pdo->prepare("SELECT id FROM student_icons_history WHERE student_id = ? AND icon_id = ? AND " . ($event_id ? "event_id = ?" : "event_id IS NULL"));
            if ($event_id) {
                $stmt->execute([$student_id, $icon_id, $event_id]);
            } else {
                $stmt->execute([$student_id, $icon_id]);
            }

            if (!$stmt->fetch()) {
                if ($event_id) {
                    $stmt = $pdo->prepare("INSERT INTO student_icons_history (student_id, icon_id, event_id, assigned_by) VALUES (?, ?, ?, ?)");
                    $stmt->execute([$student_id, $icon_id, $event_id, $_SESSION['user_name'] ?? 'Admin']);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO student_icons_history (student_id, icon_id, assigned_by) VALUES (?, ?, ?)");
                    $stmt->execute([$student_id, $icon_id, $_SESSION['user_name'] ?? 'Admin']);
                }
                echo json_encode(['success' => true, 'action' => 'assigned', 'event_id' => $event_id]);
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
            if ($event_id) {
                $stmt = $pdo->prepare("DELETE FROM student_icons_history WHERE student_id = ? AND icon_id = ? AND event_id = ?");
                $stmt->execute([$student_id, $icon_id, $event_id]);
            } else {
                $stmt = $pdo->prepare("DELETE FROM student_icons_history WHERE student_id = ? AND icon_id = ? AND event_id IS NULL");
                $stmt->execute([$student_id, $icon_id]);
            }
            echo json_encode(['success' => true, 'action' => 'removed', 'event_id' => $event_id]);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
}

// AJAX получение иконок
if (isset($_GET['ajax']) && $_GET['ajax'] == 'get_icons' && isset($_GET['student_id'])) {
    header('Content-Type: application/json');
    $studentId = intval($_GET['student_id']);
    $eventId = isset($_GET['event_id']) && $_GET['event_id'] !== '' ? intval($_GET['event_id']) : null;

    try {
        if ($eventId) {
            $stmt = $pdo->prepare("
                SELECT sih.icon_id, i.unicode_char, i.name, i.color 
                FROM student_icons_history sih
                JOIN icons i ON sih.icon_id = i.id
                WHERE sih.student_id = ? AND sih.event_id = ?
                ORDER BY i.sort_order ASC
            ");
            $stmt->execute([$studentId, $eventId]);
        } else {
            $stmt = $pdo->prepare("
                SELECT sih.icon_id, i.unicode_char, i.name, i.color 
                FROM student_icons_history sih
                JOIN icons i ON sih.icon_id = i.id
                WHERE sih.student_id = ? AND sih.event_id IS NULL
                ORDER BY i.sort_order ASC
            ");
            $stmt->execute([$studentId]);
        }
        $icons = $stmt->fetchAll();
        echo json_encode($icons);
    } catch (PDOException $e) {
        echo json_encode([]);
    }
    exit;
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
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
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
            background: rgba(255, 255, 255, 0.2);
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
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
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
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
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

        /* Кнопка "Добавить событие" */
        .add-event-bar {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            display: flex;
            gap: 10px;
            align-items: center;
            flex-wrap: wrap;
        }

        .btn-add-event {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 10px 20px;
            background: linear-gradient(135deg, #4caf50 0%, #388e3c 100%);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            box-shadow: 0 2px 8px rgba(76, 175, 80, 0.3);
        }

        .btn-add-event:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(76, 175, 80, 0.4);
        }

        .btn-add-event:active {
            transform: scale(0.98);
        }

        .add-event-hint {
            font-size: 0.8rem;
            color: #666;
            flex: 1;
            min-width: 200px;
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

        /* Контейнер таблицы с горизонтальным скроллом */
        .table-wrapper {
            background: white;
            border-radius: 16px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            overflow-x: auto;
            overflow-y: visible;
            -webkit-overflow-scrolling: touch;
            position: relative;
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

        .table-wrapper::-webkit-scrollbar-thumb:hover {
            background: #5a67d8;
        }

        /* Таблица */
        .event-table {
            width: 100%;
            border-collapse: collapse;
            min-width: 600px;
        }

        .event-table th {
            padding: 0.8rem;
            background: #f8f9fa;
            font-weight: 600;
            font-size: 0.85rem;
            border-bottom: 2px solid #e0e0e0;
            text-align: center;
            vertical-align: top;
            position: sticky;
            top: 0;
            background: #f8f9fa;
            z-index: 10;
        }

        .event-table td {
            padding: 0.6rem;
            border-bottom: 1px solid #f0f0f0;
            vertical-align: top;
        }

        /* Первый столбец (студенты) */
        .event-table th:first-child,
        .event-table td:first-child {
            position: sticky;
            left: 0;
            background: white;
            z-index: 5;
            width: 130px;
            min-width: 130px;
            max-width: 130px;
        }

        .event-table th:first-child {
            background: #f8f9fa;
            z-index: 15;
            width: 130px;
            min-width: 130px;
            max-width: 130px;
        }

        .event-table td:first-child {
            background: #fafafa;
            border-right: 2px solid #e0e0e0;
            padding: 0.5rem;
        }

        .student-cell {
            width: 130px;
            min-width: 130px;
            max-width: 130px;
        }

        .student-info {
            padding: 0;
        }

        .student-name {
            font-size: 0.85rem;
            font-weight: 600;
            margin-bottom: 3px;
            word-wrap: break-word;
            line-height: 1.2;
        }

        .student-patronymic {
            font-size: 0.65rem;
            color: #888;
            margin-bottom: 6px;
            word-wrap: break-word;
        }

        .student-general-icons {
            display: flex;
            flex-wrap: wrap;
            gap: 4px;
            margin-top: 6px;
            padding-top: 6px;
            border-top: 1px dashed #ddd;
            align-items: center;
        }

        .general-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #e8eaf6;
            border-radius: 15px;
            padding: 3px 6px;
            font-size: 0.8rem;
            cursor: pointer;
            transition: all 0.2s;
            position: relative;
        }

        .general-icon:active {
            transform: scale(0.95);
        }

        .general-icon:hover {
            background: #d0d4f0;
        }

        /* Индикатор скролла */
        .scroll-indicator {
            display: none;
            text-align: center;
            padding: 8px;
            background: #f8f9fa;
            border-radius: 8px;
            margin-top: 10px;
            font-size: 0.75rem;
            color: #667eea;
            gap: 10px;
            justify-content: center;
            align-items: center;
        }

        .scroll-indicator.active {
            display: flex;
        }

        .scroll-arrow {
            cursor: pointer;
            background: #e8eaf6;
            padding: 4px 12px;
            border-radius: 20px;
            transition: all 0.2s;
        }

        .scroll-arrow:active {
            transform: scale(0.95);
        }

        /* Всплывающая подсказка */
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

        .tooltip-text::after {
            content: "";
            position: absolute;
            top: 100%;
            left: 50%;
            transform: translateX(-50%);
            border-width: 5px;
            border-style: solid;
            border-color: #333 transparent transparent transparent;
        }

        [data-tooltip]:hover .tooltip-text {
            visibility: visible;
            opacity: 1;
        }

        .event-header-cell {
            min-width: 120px;
        }

        .event-date {
            font-size: 0.7rem;
            color: #667eea;
            font-weight: normal;
            margin-top: 4px;
        }

        .event-title {
            font-weight: 600;
            font-size: 0.8rem;
        }

        .event-time {
            font-size: 0.65rem;
            color: #888;
            margin-top: 2px;
        }

        /* Ячейка с иконками */
        .icons-cell {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            justify-content: center;
            align-items: center;
            min-height: 50px;
        }

        .assigned-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: #e8eaf6;
            border-radius: 20px;
            padding: 4px 8px;
            font-size: 0.9rem;
            cursor: pointer;
            transition: all 0.2s;
            border: 1px solid #667eea;
            position: relative;
        }

        .assigned-icon:active {
            transform: scale(0.95);
        }

        .assigned-icon:hover {
            background: #ffebee;
            border-color: #f44336;
        }

        .add-icon-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
            background: #f0f0f0;
            border: 1px dashed #ccc;
            border-radius: 20px;
            font-size: 1rem;
            color: #667eea;
            cursor: pointer;
            transition: all 0.2s;
            position: relative;
        }

        .add-icon-btn:active {
            transform: scale(0.95);
            background: #e8eaf6;
        }

        .add-icon-btn:hover {
            background: #e8eaf6;
            border-color: #667eea;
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

        .icons-selector {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(70px, 1fr));
            gap: 10px;
        }

        .selector-icon {
            background: #f8f9fa;
            border: 1px solid #e0e0e0;
            border-radius: 16px;
            padding: 12px 5px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
            position: relative;
        }

        .selector-icon:active {
            transform: scale(0.95);
        }

        .selector-icon.selected {
            background: #e8eaf6;
            border-color: #667eea;
        }

        .selector-icon:hover {
            background: #e8eaf6;
        }

        .selector-emoji {
            font-size: 2rem;
            display: block;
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

        /* Модальное окно подтверждения удаления */
        .confirm-modal {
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

        .confirm-modal.active {
            display: flex;
        }

        .confirm-content {
            background: white;
            border-radius: 24px;
            max-width: 400px;
            width: 100%;
            animation: slideUp 0.3s ease;
            overflow: hidden;
        }

        .confirm-header {
            padding: 1.2rem;
            background: #f44336;
            color: white;
            text-align: center;
        }

        .confirm-header h3 {
            margin: 0;
            font-size: 1.2rem;
        }

        .confirm-body {
            padding: 1.5rem;
            text-align: center;
        }

        .confirm-icon-preview {
            font-size: 2rem;
            margin-bottom: 10px;
        }

        .confirm-student-name {
            font-weight: bold;
            color: #667eea;
        }

        .confirm-buttons {
            display: flex;
            gap: 10px;
            padding: 1rem;
            border-top: 1px solid #e0e0e0;
        }

        .confirm-btn {
            flex: 1;
            padding: 10px;
            border: none;
            border-radius: 12px;
            cursor: pointer;
            font-weight: 600;
            transition: all 0.2s;
        }

        .confirm-btn-cancel {
            background: #e0e0e0;
            color: #666;
        }

        .confirm-btn-delete {
            background: #f44336;
            color: white;
        }

        .confirm-btn-delete:hover {
            background: #d32f2f;
        }

        .confirm-btn-cancel:active,
        .confirm-btn-delete:active {
            transform: scale(0.98);
        }

        .updating-cell {
            animation: pulse 0.5s ease;
        }

        @keyframes pulse {
            0% {
                opacity: 1;
            }

            50% {
                opacity: 0.5;
            }

            100% {
                opacity: 1;
            }
        }

        .info-text {
            font-size: 0.8rem;
            color: #666;
            margin-top: 1rem;
            text-align: center;
            padding: 12px;
            background: #f8f9fa;
            border-radius: 12px;
        }

        @media (max-width: 768px) {
            .event-title {
                font-size: 0.7rem;
            }

            .student-name {
                font-size: 0.75rem;
            }

            .assigned-icon {
                padding: 3px 6px;
                font-size: 0.8rem;
            }

            .general-icon {
                padding: 2px 5px;
                font-size: 0.7rem;
            }

            .event-header-cell {
                min-width: 100px;
            }

            .event-table th:first-child,
            .event-table td:first-child {
                width: 110px;
                min-width: 110px;
                max-width: 110px;
            }

            .student-cell {
                width: 110px;
                min-width: 110px;
                max-width: 110px;
            }

            .add-icon-btn {
                width: 24px;
                height: 24px;
                font-size: 0.9rem;
            }

            .btn-add-event {
                width: 100%;
                justify-content: center;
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
        <?php if (isset($success)): ?>
            <div class="alert alert-success alert-custom" id="successAlert">
                <?php echo htmlspecialchars($success); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($error)): ?>
            <div class="alert alert-danger alert-custom" id="errorAlert">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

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

        <!-- Кнопка "Добавить событие" -->
        <?php if ($selectedGroup > 0): ?>
            <div class="add-event-bar">
                <button type="button" class="btn-add-event" onclick="openAddEventModal()">
                    <span>➕</span>
                    <span>Добавить событие</span>
                </button>
                <div class="add-event-hint">
                    💡 Создайте новое событие для выбранной группы. После создания событие появится в таблице назначения
                    иконок.
                </div>
            </div>
        <?php endif; ?>

        <!-- Выбор диапазона дат -->
        <div class="date-range-panel">
            <div class="range-buttons">
                <button type="button" class="range-btn <?php echo $dateRange == 'today' ? 'active' : ''; ?>"
                    onclick="setDateRange('today')">📅 Сегодня</button>
                <button type="button" class="range-btn <?php echo $dateRange == 'week' ? 'active' : ''; ?>"
                    onclick="setDateRange('week')">📊 Текущая неделя</button>
                <button type="button" class="range-btn <?php echo $dateRange == 'next_week' ? 'active' : ''; ?>"
                    onclick="setDateRange('next_week')">⏩ Следующая неделя</button>
                <button type="button" class="range-btn <?php echo $dateRange == 'month' ? 'active' : ''; ?>"
                    onclick="setDateRange('month')">🗓️ Текущий месяц</button>
                <button type="button" class="range-btn <?php echo $dateRange == 'semester' ? 'active' : ''; ?>"
                    onclick="setDateRange('semester')">📖 <?php echo $semester['name']; ?></button>
                <button type="button" class="range-btn <?php echo $dateRange == 'academic_year' ? 'active' : ''; ?>"
                    onclick="setDateRange('academic_year')">🎓 Учебный год <?php echo $academicYear['name']; ?></button>
                <button type="button" class="range-btn <?php echo $dateRange == 'custom' ? 'active' : ''; ?>"
                    onclick="showCustomRange()">⚙️ Свой диапазон</button>
            </div>

            <div class="custom-range <?php echo $dateRange == 'custom' ? 'active' : ''; ?>" id="customRange">
                <input type="date" class="date-input" id="customDateFrom"
                    value="<?php echo htmlspecialchars($customDateFrom); ?>" placeholder="Дата от">
                <span>—</span>
                <input type="date" class="date-input" id="customDateTo"
                    value="<?php echo htmlspecialchars($customDateTo); ?>" placeholder="Дата до">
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
                <a href="students_management.php?group_id=<?php echo $selectedGroup; ?>"
                    class="btn btn-primary mt-3">Добавить студентов</a>
            </div>
        <?php elseif (empty($events)): ?>
            <div class="empty-state">
                <div class="empty-icon">📅</div>
                <h5>Нет событий</h5>
                <p class="text-muted">В выбранном диапазоне нет событий для этой группы.</p>
                <button type="button" class="btn btn-success mt-3" onclick="openAddEventModal()">
                    ➕ Добавить событие
                </button>
            </div>
        <?php else: ?>
            <!-- Обертка с горизонтальным скроллом -->
            <div class="table-wrapper" id="tableWrapper">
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
                            <tr id="student-row-<?php echo $student['id']; ?>" data-student-id="<?php echo $student['id']; ?>">
                                <td class="student-cell">
                                    <div class="student-info">
                                        <div class="student-name">
                                            <?php echo htmlspecialchars($student['last_name'] . ' ' . $student['first_name']); ?>
                                        </div>
                                        <?php if ($student['patronymic']): ?>
                                            <div class="student-patronymic">
                                                <?php echo htmlspecialchars($student['patronymic']); ?>
                                            </div>
                                        <?php endif; ?>

                                        <!-- Общие иконки студента -->
                                        <div class="student-general-icons" id="general-icons-<?php echo $student['id']; ?>">
                                            <?php if (isset($studentGeneralIcons[$student['id']]) && count($studentGeneralIcons[$student['id']]) > 0): ?>
                                                <?php foreach ($studentGeneralIcons[$student['id']] as $icon): ?>
                                                    <span class="general-icon"
                                                        data-tooltip="<?php echo htmlspecialchars($icon['name']); ?>"
                                                        onclick="event.stopPropagation(); removeGeneralIcon(<?php echo $student['id']; ?>, <?php echo $icon['icon_id']; ?>)">
                                                        <span style="color: <?php echo htmlspecialchars($icon['color']); ?>">
                                                            <?php echo htmlspecialchars($icon['unicode_char']); ?>
                                                        </span>
                                                        <span class="tooltip-text">
                                                            <?php echo htmlspecialchars($icon['name']); ?>
                                                        </span>
                                                    </span>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <span class="general-icon" data-tooltip="Добавить иконку"
                                                    onclick="event.stopPropagation(); openGeneralIconSelector(<?php echo $student['id']; ?>)">
                                                    ➕
                                                    <span class="tooltip-text">Добавить иконку</span>
                                                </span>
                                            <?php endif; ?>
                                            <span class="general-icon" data-tooltip="Управление иконками"
                                                onclick="event.stopPropagation(); openGeneralIconSelector(<?php echo $student['id']; ?>)">
                                                ✏️
                                                <span class="tooltip-text">Управление иконками</span>
                                            </span>
                                        </div>
                                    </div>
                                </td>
                                <?php foreach ($events as $event): ?>
                                    <?php
                                    $iconsInCell = $assignedIcons[$student['id']][$event['id']] ?? [];
                                    ?>
                                    <td id="cell-<?php echo $student['id']; ?>-<?php echo $event['id']; ?>">
                                        <div class="icons-cell"
                                            id="icons-cell-<?php echo $student['id']; ?>-<?php echo $event['id']; ?>">
                                            <?php foreach ($iconsInCell as $icon): ?>
                                                <span class="assigned-icon"
                                                    data-tooltip="<?php echo htmlspecialchars($icon['name']); ?>"
                                                    onclick="event.stopPropagation(); confirmRemoveIcon(<?php echo $student['id']; ?>, <?php echo $icon['icon_id']; ?>, <?php echo $event['id']; ?>, '<?php echo htmlspecialchars($icon['name']); ?>', '<?php echo htmlspecialchars($student['last_name'] . ' ' . $student['first_name']); ?>')">
                                                    <span style="color: <?php echo htmlspecialchars($icon['color']); ?>">
                                                        <?php echo htmlspecialchars($icon['unicode_char']); ?>
                                                    </span>
                                                    <span class="tooltip-text">
                                                        <?php echo htmlspecialchars($icon['name']); ?>
                                                    </span>
                                                </span>
                                            <?php endforeach; ?>
                                            <span class="add-icon-btn" data-tooltip="Добавить иконку"
                                                onclick="openIconSelector(<?php echo $student['id']; ?>, <?php echo $event['id']; ?>)">
                                                +
                                                <span class="tooltip-text">Добавить иконку</span>
                                            </span>
                                        </div>
                                    </td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <!-- Индикатор скролла -->
            <div class="scroll-indicator" id="scrollIndicator">
                <span class="scroll-arrow" onclick="scrollTable('left')">◀</span>
                <span>Прокрутите таблицу вправо →</span>
                <span class="scroll-arrow" onclick="scrollTable('right')">▶</span>
            </div>

            <div class="info-text">
                💡 <strong>Общие иконки</strong> - нажмите ✏️ чтобы добавить/удалить.<br>
                🎯 <strong>Иконки за событие</strong> - нажмите на иконку чтобы удалить (с подтверждением), нажмите + чтобы
                добавить новую.<br>
                🔍 <strong>Подсказки</strong> - наведите курсор на иконку, чтобы увидеть её название.<br>
                📖 <strong>Семестр</strong> - автоматически определяется по текущей дате (весенний: янв-авг, осенний:
                сен-дек).<br>
                🎓 <strong>Учебный год</strong> - с 1 сентября по 30 июня следующего года.
            </div>
        <?php endif; ?>
    </div>

    <!-- Модальное окно добавления события -->
    <div id="addEventModal" class="modal-custom">
        <div class="modal-content">
            <div class="modal-header">
                <h3>➕ Добавить событие</h3>
                <button class="modal-close" onclick="closeAddEventModal()">×</button>
            </div>
            <div class="modal-body">
                <form method="POST" id="addEventForm">
                    <input type="hidden" name="action" value="add_event">

                    <div class="form-group">
                        <label class="form-label">Событие из банка</label>
                        <select class="form-select" id="bank_event_select" onchange="selectFromBank()">
                            <option value="">-- Выбрать из банка --</option>
                            <?php foreach ($eventBank as $bankEvent): ?>
                                <option value="<?php echo $bankEvent['id']; ?>"
                                    data-title="<?php echo htmlspecialchars($bankEvent['title']); ?>"
                                    data-description="<?php echo htmlspecialchars($bankEvent['description']); ?>"
                                    data-duration="<?php echo $bankEvent['duration']; ?>">
                                    <?php echo htmlspecialchars($bankEvent['title']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <small class="text-muted">Или введите название вручную ниже</small>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Название события *</label>
                        <input type="text" class="form-control" name="title" id="new_event_title" value="Урок" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Группа *</label>
                        <select class="form-select" name="group_id" id="new_event_group_id" required>
                            <option value="">Выберите группу</option>
                            <?php foreach ($groups as $group): ?>
                                <option value="<?php echo $group['id']; ?>" <?php echo $selectedGroup == $group['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($group['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Дата *</label>
                        <input type="date" class="form-control" name="event_date" id="new_event_date" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Время</label>
                        <input type="time" class="form-control" name="event_time" id="new_event_time">
                        <small class="text-muted">Необязательно</small>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Продолжительность (минуты)</label>
                        <input type="number" class="form-control" name="duration" id="new_event_duration" value="60"
                            min="1" max="1440">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Описание</label>
                        <textarea class="form-control" name="description" id="new_event_description" rows="2"
                            placeholder="Дополнительная информация о событии..."></textarea>
                    </div>

                    <button type="submit" class="btn-submit">Сохранить событие</button>
                </form>
            </div>
        </div>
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
                        <div class="selector-icon" data-icon-id="<?php echo $icon['id']; ?>"
                            data-tooltip="<?php echo htmlspecialchars($icon['name']); ?>"
                            onclick="selectIconForAssignment(<?php echo $icon['id']; ?>)">
                            <span class="selector-emoji" style="color: <?php echo htmlspecialchars($icon['color']); ?>">
                                <?php echo htmlspecialchars($icon['unicode_char']); ?>
                            </span>
                            <span class="tooltip-text"><?php echo htmlspecialchars($icon['name']); ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Модальное окно подтверждения удаления -->
    <div id="confirmModal" class="confirm-modal">
        <div class="confirm-content">
            <div class="confirm-header">
                <h3>⚠️ Подтверждение удаления</h3>
            </div>
            <div class="confirm-body">
                <div class="confirm-icon-preview" id="confirmIconPreview"></div>
                <p>Вы действительно хотите удалить иконку</p>
                <p><strong id="confirmIconName"></strong></p>
                <p>у студента</p>
                <p><span class="confirm-student-name" id="confirmStudentName"></span>?</p>
                <p class="text-muted small mt-2">Это действие нельзя отменить.</p>
            </div>
            <div class="confirm-buttons">
                <button class="confirm-btn confirm-btn-cancel" onclick="closeConfirmModal()">Отмена</button>
                <button class="confirm-btn confirm-btn-delete" onclick="executeRemoveIcon()">Удалить</button>
            </div>
        </div>
    </div>

    <script>
        let currentStudentId = null;
        let currentEventId = null;
        let currentIconId = null;
        let currentMode = 'event';
        let autoRefreshInterval = null;
        let pendingRemoveData = null;

        // ============ ДОБАВЛЕНИЕ СОБЫТИЯ ============
        function openAddEventModal() {
            // Устанавливаем текущую дату по умолчанию
            const today = new Date().toISOString().split('T')[0];
            document.getElementById('new_event_date').value = today;
            document.getElementById('new_event_title').value = 'Урок';
            document.getElementById('new_event_duration').value = '60';
            document.getElementById('new_event_time').value = '';
            document.getElementById('new_event_description').value = '';

            // Устанавливаем выбранную группу
            const groupSelect = document.getElementById('new_event_group_id');
            if (groupSelect) {
                groupSelect.value = '<?php echo $selectedGroup; ?>';
            }

            document.getElementById('addEventModal').classList.add('active');
        }

        function closeAddEventModal() {
            document.getElementById('addEventModal').classList.remove('active');
        }

        // Выбор группы
        function selectGroup(groupId) {
            localStorage.setItem('assign_icons_group_id', groupId);
            const url = new URL(window.location.href);
            url.searchParams.set('group_id', groupId);
            window.location.href = url.toString();
        }

        // Установка диапазона дат
        // Обновляем функции выбора
        function setDateRange(range) {
            localStorage.setItem('assign_icons_date_range', range);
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

        // Проверка наличия скролла и показ индикатора
        function checkScroll() {
            const wrapper = document.getElementById('tableWrapper');
            const indicator = document.getElementById('scrollIndicator');
            if (wrapper && indicator) {
                if (wrapper.scrollWidth > wrapper.clientWidth) {
                    indicator.classList.add('active');
                } else {
                    indicator.classList.remove('active');
                }
            }
        }

        // Прокрутка таблицы
        function scrollTable(direction) {
            const wrapper = document.getElementById('tableWrapper');
            if (wrapper) {
                const scrollAmount = wrapper.clientWidth * 0.8;
                if (direction === 'left') {
                    wrapper.scrollBy({ left: -scrollAmount, behavior: 'smooth' });
                } else {
                    wrapper.scrollBy({ left: scrollAmount, behavior: 'smooth' });
                }
            }
        }

        // Открытие модального окна подтверждения удаления
        function confirmRemoveIcon(studentId, iconId, eventId, iconName, studentName) {
            currentStudentId = studentId;
            currentEventId = eventId;
            currentIconId = iconId;

            document.getElementById('confirmIconPreview').innerHTML = '';
            document.getElementById('confirmIconName').textContent = iconName;
            document.getElementById('confirmStudentName').textContent = studentName;

            document.getElementById('confirmModal').classList.add('active');
        }

        // Закрытие модального окна подтверждения
        function closeConfirmModal() {
            document.getElementById('confirmModal').classList.remove('active');
            currentStudentId = null;
            currentEventId = null;
            currentIconId = null;
        }

        // Выполнение удаления после подтверждения
        async function executeRemoveIcon() {
            if (currentStudentId && currentEventId && currentIconId) {
                await removeIcon(currentStudentId, currentIconId, currentEventId);
                closeConfirmModal();
            }
        }

        // Открытие модального окна выбора иконок для события
        function openIconSelector(studentId, eventId) {
            currentStudentId = studentId;
            currentEventId = eventId;
            currentMode = 'event';
            document.getElementById('modalTitle').textContent = 'Выберите иконку для события';

            const cell = document.getElementById(`icons-cell-${studentId}-${eventId}`);
            const assignedIcons = cell.querySelectorAll('.assigned-icon');
            const assignedIconIds = [];

            assignedIcons.forEach(icon => {
                const onclickAttr = icon.getAttribute('onclick');
                const match = onclickAttr.match(/confirmRemoveIcon\((\d+), (\d+), (\d+),/);
                if (match) {
                    assignedIconIds.push(parseInt(match[2]));
                }
            });

            updateSelectorHighlight(assignedIconIds);
            document.getElementById('iconSelectorModal').classList.add('active');
        }

        // Открытие модального окна для общих иконок студента
        function openGeneralIconSelector(studentId) {
            currentStudentId = studentId;
            currentEventId = null;
            currentMode = 'general';
            document.getElementById('modalTitle').textContent = 'Выберите общую иконку для студента';

            const generalIconsDiv = document.getElementById(`general-icons-${studentId}`);
            const assignedIconIds = [];
            const existingIcons = generalIconsDiv.querySelectorAll('.general-icon');
            existingIcons.forEach(icon => {
                const onclickAttr = icon.getAttribute('onclick');
                if (onclickAttr && onclickAttr.includes('removeGeneralIcon')) {
                    const match = onclickAttr.match(/removeGeneralIcon\((\d+), (\d+)\)/);
                    if (match) {
                        assignedIconIds.push(parseInt(match[2]));
                    }
                }
            });

            updateSelectorHighlight(assignedIconIds);
            document.getElementById('iconSelectorModal').classList.add('active');
        }

        // Выбор иконки для назначения
        async function selectIconForAssignment(iconId) {
            if (currentMode === 'event') {
                await assignIcon(currentStudentId, iconId, currentEventId);
            } else if (currentMode === 'general') {
                await assignGeneralIcon(currentStudentId, iconId);
            }
            closeModal();
        }

        // Назначение иконки за событие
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

        // Назначение общей иконки студенту
        async function assignGeneralIcon(studentId, iconId) {
            try {
                const formData = new FormData();
                formData.append('action', 'assign');
                formData.append('student_id', studentId);
                formData.append('icon_id', iconId);
                formData.append('event_id', '');

                const response = await fetch(window.location.href, {
                    method: 'POST',
                    body: formData
                });

                const result = await response.json();

                if (result.success) {
                    await reloadGeneralIcons(studentId);
                    showToast('✓ Общая иконка добавлена');
                } else {
                    showToast(result.message || 'Ошибка при назначении', true);
                }
            } catch (error) {
                console.error('Error:', error);
                showToast('Ошибка сети', true);
            }
        }

        // Удаление иконки за событие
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

        // Удаление общей иконки студента (без подтверждения для общих)
        async function removeGeneralIcon(studentId, iconId) {
            if (confirm('Вы уверены, что хотите удалить эту общую иконку?')) {
                try {
                    const formData = new FormData();
                    formData.append('action', 'remove');
                    formData.append('student_id', studentId);
                    formData.append('icon_id', iconId);
                    formData.append('event_id', '');

                    const response = await fetch(window.location.href, {
                        method: 'POST',
                        body: formData
                    });

                    const result = await response.json();

                    if (result.success) {
                        await reloadGeneralIcons(studentId);
                        showToast('✓ Общая иконка удалена');
                    } else {
                        showToast(result.message || 'Ошибка при удалении', true);
                    }
                } catch (error) {
                    console.error('Error:', error);
                    showToast('Ошибка сети', true);
                }
            }
        }

        // Перезагрузка ячейки события
        async function reloadCell(studentId, eventId) {
            const cell = document.getElementById(`icons-cell-${studentId}-${eventId}`);
            if (!cell) return;

            cell.classList.add('updating-cell');

            try {
                const response = await fetch(`${window.location.href}&ajax=get_icons&student_id=${studentId}&event_id=${eventId}`);
                const icons = await response.json();

                // Получаем имя студента из DOM
                const studentRow = document.getElementById(`student-row-${studentId}`);
                let studentName = '';
                if (studentRow) {
                    const nameElement = studentRow.querySelector('.student-name');
                    if (nameElement) {
                        studentName = nameElement.textContent.trim();
                    }
                }

                let html = '';
                icons.forEach(icon => {
                    html += `
                        <span class="assigned-icon" data-tooltip="${escapeHtml(icon.name)}" 
                              onclick="event.stopPropagation(); confirmRemoveIcon(${studentId}, ${icon.icon_id}, ${eventId}, '${escapeHtml(icon.name)}', '${escapeHtml(studentName)}')">
                            <span style="color: ${icon.color}">${icon.unicode_char}</span>
                            <span class="tooltip-text">${escapeHtml(icon.name)}</span>
                        </span>
                    `;
                });
                html += `<span class="add-icon-btn" data-tooltip="Добавить иконку" onclick="openIconSelector(${studentId}, ${eventId})">
                            +
                            <span class="tooltip-text">Добавить иконку</span>
                        </span>`;

                cell.innerHTML = html;
            } catch (error) {
                console.error('Error reloading cell:', error);
            } finally {
                setTimeout(() => cell.classList.remove('updating-cell'), 300);
            }
        }

        // Перезагрузка общих иконок студента
        async function reloadGeneralIcons(studentId) {
            const container = document.getElementById(`general-icons-${studentId}`);
            if (!container) return;

            try {
                const response = await fetch(`${window.location.href}&ajax=get_icons&student_id=${studentId}`);
                const icons = await response.json();

                let html = '';

                if (icons.length > 0) {
                    icons.forEach(icon => {
                        html += `
                            <span class="general-icon" data-tooltip="${escapeHtml(icon.name)}" 
                                  onclick="event.stopPropagation(); removeGeneralIcon(${studentId}, ${icon.icon_id})">
                                <span style="color: ${icon.color}">${icon.unicode_char}</span>
                                <span class="tooltip-text">${escapeHtml(icon.name)}</span>
                            </span>
                        `;
                    });
                    html += `<span class="general-icon" data-tooltip="Управление иконками" 
                                  onclick="event.stopPropagation(); openGeneralIconSelector(${studentId})">
                                ✏️
                                <span class="tooltip-text">Управление иконками</span>
                            </span>`;
                } else {
                    html += `<span class="general-icon" data-tooltip="Добавить иконку" 
                                  onclick="event.stopPropagation(); openGeneralIconSelector(${studentId})">
                                ➕
                                <span class="tooltip-text">Добавить иконку</span>
                            </span>`;
                    html += `<span class="general-icon" data-tooltip="Управление иконками" 
                                  onclick="event.stopPropagation(); openGeneralIconSelector(${studentId})">
                                ✏️
                                <span class="tooltip-text">Управление иконками</span>
                            </span>`;
                }

                container.innerHTML = html;
            } catch (error) {
                console.error('Error reloading general icons:', error);
            }
        }

        // Обновление выделения в селекторе
        function updateSelectorHighlight(assignedIconIds) {
            const selectorIcons = document.querySelectorAll('.selector-icon');
            selectorIcons.forEach(icon => {
                const iconId = parseInt(icon.getAttribute('data-icon-id'));
                if (assignedIconIds.includes(iconId)) {
                    icon.classList.add('selected');
                } else {
                    icon.classList.remove('selected');
                }
            });
        }

        // Экранирование HTML
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        // Закрытие модального окна выбора иконок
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

        // Автоматическое обновление
        function startAutoRefresh() {
            if (autoRefreshInterval) clearInterval(autoRefreshInterval);
            autoRefreshInterval = setInterval(() => {
                if (document.querySelector('.event-table')) {
                    refreshAllData();
                }
            }, 15000);
        }

        async function refreshAllData() {
            const cells = document.querySelectorAll('[id^="icons-cell-"]');
            for (const cell of cells) {
                const ids = cell.id.replace('icons-cell-', '').split('-');
                if (ids.length === 2) {
                    const studentId = parseInt(ids[0]);
                    const eventId = parseInt(ids[1]);
                    await reloadCell(studentId, eventId);
                }
            }

            const studentRows = document.querySelectorAll('[id^="student-row-"]');
            for (const row of studentRows) {
                const studentId = parseInt(row.getAttribute('data-student-id'));
                if (studentId) {
                    await reloadGeneralIcons(studentId);
                }
            }
        }

        // Инициализация
        document.addEventListener('DOMContentLoaded', function () {
            const urlParams = new URLSearchParams(window.location.search);
            const hasGroup = urlParams.has('group_id');
            const hasRange = urlParams.has('date_range');

            // Если в URL нет параметров — восстанавливаем из localStorage
            if (!hasGroup && !hasRange) {
                const savedGroup = localStorage.getItem('assign_icons_group_id');
                const savedRange = localStorage.getItem('assign_icons_date_range');
                const savedFrom = localStorage.getItem('assign_icons_date_from');
                const savedTo = localStorage.getItem('assign_icons_date_to');

                if (savedGroup || savedRange) {
                    const url = new URL(window.location.href);
                    if (savedGroup) url.searchParams.set('group_id', savedGroup);
                    if (savedRange) url.searchParams.set('date_range', savedRange);
                    if (savedFrom) url.searchParams.set('date_from', savedFrom);
                    if (savedTo) url.searchParams.set('date_to', savedTo);
                    window.location.href = url.toString();
                }
            }

            // Сохраняем текущие параметры
            if (hasGroup) localStorage.setItem('assign_icons_group_id', urlParams.get('group_id'));
            if (hasRange) localStorage.setItem('assign_icons_date_range', urlParams.get('date_range'));
            if (urlParams.has('date_from')) localStorage.setItem('assign_icons_date_from', urlParams.get('date_from'));
            if (urlParams.has('date_to')) localStorage.setItem('assign_icons_date_to', urlParams.get('date_to'));
        });

        // Закрытие модального окна выбора иконок по клику на фон
        document.getElementById('iconSelectorModal').addEventListener('click', function (e) {
            if (e.target === this) closeModal();
        });

        // Остановка автообновления
        window.addEventListener('beforeunload', function () {
            if (autoRefreshInterval) clearInterval(autoRefreshInterval);
        });

        // Горячие клавиши
        document.addEventListener('keydown', function (e) {
            if (e.ctrlKey && e.key === 'n') {
                e.preventDefault();
                openAddEventModal();
            }
            if (e.key === 'Escape') {
                closeModal();
                closeConfirmModal();
                closeAddEventModal();
            }
        });

        function selectFromBank() {
            const select = document.getElementById('bank_event_select');
            const option = select.options[select.selectedIndex];

            if (option.value) {
                document.getElementById('new_event_title').value = option.dataset.title || '';
                document.getElementById('new_event_description').value = option.dataset.description || '';
                document.getElementById('new_event_duration').value = option.dataset.duration || '60';
            }
        }
    </script>
</body>

</html>