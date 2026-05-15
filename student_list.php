<?php
require_once 'config.php';

// Проверка авторизации
if (!isAuthenticated()) {
    header('Location: index.php');
    exit;
}

$pdo = getDBConnection();
$message = '';
$messageType = '';

// Получение списка групп
$groups = [];
try {
    $stmt = $pdo->query("SELECT * FROM groups ORDER BY name");
    $groups = $stmt->fetchAll();
} catch (PDOException $e) {
    $message = "Ошибка загрузки групп: " . $e->getMessage();
    $messageType = "danger";
}

// Получение всех иконок
$allIcons = [];
try {
    $stmt = $pdo->query("SELECT * FROM icons WHERE is_active = 1 ORDER BY sort_order");
    $allIcons = $stmt->fetchAll();
} catch (PDOException $e) {
    $message = "Ошибка загрузки иконок: " . $e->getMessage();
    $messageType = "danger";
}

// Параметры фильтрации
$selectedGroupId = isset($_GET['group_id']) ? (int) $_GET['group_id'] : 0;

// Получение студентов выбранной группы
$students = [];
if ($selectedGroupId > 0) {
    try {
        $stmt = $pdo->prepare("
            SELECT s.*, g.name as group_name
            FROM students s
            LEFT JOIN groups g ON s.group_id = g.id
            WHERE s.group_id = ?
            ORDER BY s.last_name, s.first_name
        ");
        $stmt->execute([$selectedGroupId]);
        $students = $stmt->fetchAll();
    } catch (PDOException $e) {
        $message = "Ошибка загрузки студентов: " . $e->getMessage();
        $messageType = "danger";
    }
}

// Получение дат, назначенных группе (или общих для всех)
$groupDates = [];
if ($selectedGroupId > 0) {
    try {
        $stmt = $pdo->prepare("
            SELECT * FROM academic_dates 
            WHERE (group_id = ? OR group_id IS NULL)
                AND date_value >= CURDATE()
            ORDER BY date_value ASC
            LIMIT 30
        ");
        $stmt->execute([$selectedGroupId]);
        $groupDates = $stmt->fetchAll();
    } catch (PDOException $e) {
        $message = "Ошибка загрузки дат: " . $e->getMessage();
        $messageType = "danger";
    }
}

// Получение всех назначенных иконок для студентов группы на эти даты
$assignedIcons = [];
$iconsByStudentAndDate = [];
if ($selectedGroupId > 0 && !empty($students) && !empty($groupDates)) {
    try {
        $studentIds = array_column($students, 'id');
        $dateValues = array_column($groupDates, 'date_value');
        $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
        $datePlaceholders = implode(',', array_fill(0, count($dateValues), '?'));

        $stmt = $pdo->prepare("
            SELECT h.*, i.unicode_char, i.name as icon_name, i.color_code
            FROM student_icons_history h
            JOIN icons i ON h.icon_id = i.id
            WHERE h.student_id IN ($placeholders)
                AND DATE(h.assigned_at) IN ($datePlaceholders)
                AND h.is_active = 1
            ORDER BY h.assigned_at DESC
        ");
        $params = array_merge($studentIds, $dateValues);
        $stmt->execute($params);
        $assignedIcons = $stmt->fetchAll();

        // Индексируем для быстрого доступа [student_id][date] = icon
        $iconsByStudentAndDate = [];
        foreach ($assignedIcons as $icon) {
            $date = date('Y-m-d', strtotime($icon['assigned_at']));
            $iconsByStudentAndDate[$icon['student_id']][$date][] = $icon;
        }
    } catch (PDOException $e) {
        $message = "Ошибка загрузки иконок: " . $e->getMessage();
        $messageType = "danger";
    }
}

// Обработка назначения иконки
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'assign_icon') {
        $studentId = (int) $_POST['student_id'];
        $iconId = (int) $_POST['icon_id'];
        $assignedAt = $_POST['assigned_at'] ?? date('Y-m-d H:i:s');
        $comment = trim($_POST['comment'] ?? '');

        try {
            // Проверяем, есть ли уже такая иконка у студента на эту дату
            $stmt = $pdo->prepare("
                SELECT id FROM student_icons_history 
                WHERE student_id = ? AND icon_id = ? AND DATE(assigned_at) = DATE(?) AND is_active = 1
            ");
            $stmt->execute([$studentId, $iconId, $assignedAt]);

            if ($stmt->fetch()) {
                $message = "Эта иконка уже назначена студенту на выбранную дату!";
                $messageType = "warning";
            } else {
                // Добавляем новую запись
                $stmt = $pdo->prepare("
                    INSERT INTO student_icons_history (student_id, icon_id, assigned_at, comment, assigned_by, is_active)
                    VALUES (?, ?, ?, ?, ?, 1)
                ");
                $stmt->execute([$studentId, $iconId, $assignedAt, $comment, $_SESSION['user'] ?? 'admin']);

                // Обновляем текущие иконки
                $stmt = $pdo->prepare("
                    INSERT INTO student_current_icons (student_id, icon_id, assigned_at)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE assigned_at = ?
                ");
                $stmt->execute([$studentId, $iconId, $assignedAt, $assignedAt]);

                $message = "Иконка успешно назначена!";
                $messageType = "success";
            }
        } catch (PDOException $e) {
            $message = "Ошибка при назначении иконки: " . $e->getMessage();
            $messageType = "danger";
        }
    }

    if ($_POST['action'] === 'remove_icon') {
        $historyId = (int) $_POST['history_id'];

        try {
            $stmt = $pdo->prepare("SELECT student_id, icon_id FROM student_icons_history WHERE id = ?");
            $stmt->execute([$historyId]);
            $iconData = $stmt->fetch();

            if ($iconData) {
                $stmt = $pdo->prepare("
                    UPDATE student_icons_history 
                    SET is_active = 0, removed_at = NOW() 
                    WHERE id = ?
                ");
                $stmt->execute([$historyId]);

                $stmt = $pdo->prepare("
                    SELECT id FROM student_icons_history 
                    WHERE student_id = ? AND icon_id = ? AND is_active = 1
                ");
                $stmt->execute([$iconData['student_id'], $iconData['icon_id']]);

                if (!$stmt->fetch()) {
                    $stmt = $pdo->prepare("
                        DELETE FROM student_current_icons 
                        WHERE student_id = ? AND icon_id = ?
                    ");
                    $stmt->execute([$iconData['student_id'], $iconData['icon_id']]);
                }

                $message = "Иконка успешно удалена!";
                $messageType = "success";
            }
        } catch (PDOException $e) {
            $message = "Ошибка при удалении иконки: " . $e->getMessage();
            $messageType = "danger";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Список студентов - Мои Студенты</title>
    <link rel="icon" type="image/png" sizes="32x32" href="icon32.png">
<link rel="manifest" href="/students270426/manifest.json">    

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.10.0/font/bootstrap-icons.css">
    <style>
        :root {
            --primary-gradient: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        body {
            background: var(--primary-gradient);
            min-height: 100vh;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }

        .navbar {
            background: rgba(0, 0, 0, 0.8) !important;
            backdrop-filter: blur(10px);
        }

        .main-card {
            border-radius: 20px;
            border: none;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            overflow-x: auto;
        }

        .student-table {
            min-width: 800px;
        }

        .student-table th {
            position: sticky;
            top: 0;
            background: white;
            z-index: 10;
            padding: 12px 8px;
            vertical-align: middle;
        }

        .student-table td {
            padding: 12px 8px;
            vertical-align: middle;
        }

        .student-name {
            font-weight: 600;
            position: sticky;
            left: 0;
            background: white;
            z-index: 5;
        }

        .date-cell {
            text-align: center;
            min-width: 120px;
            transition: all 0.3s;
            vertical-align: middle;
        }

        .date-cell:hover {
            background-color: #f8f9fa;
            transform: scale(1.02);
        }

        .icon-badge {
            font-size: 1.8rem;
            margin: 2px;
            display: inline-block;
            cursor: pointer;
            transition: transform 0.2s;
            position: relative;
        }

        .icon-badge:hover {
            transform: scale(1.2);
        }

        .add-icon-btn {
            opacity: 0.5;
            transition: opacity 0.3s;
            cursor: pointer;
            display: inline-block;
            margin-top: 5px;
            font-size: 1rem;
        }

        .date-cell:hover .add-icon-btn {
            opacity: 1;
        }

        .filter-section {
            background: white;
            border-radius: 15px;
            padding: 20px;
            margin-bottom: 20px;
            box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1);
        }

        .today {
            background-color: #e3f2fd;
        }

        .weekend {
            background-color: #fff3e0;
        }

        .modal-icon-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(100px, 1fr));
            gap: 10px;
            max-height: 400px;
            overflow-y: auto;
        }

        .icon-option {
            text-align: center;
            padding: 10px;
            border: 2px solid #dee2e6;
            border-radius: 10px;
            cursor: pointer;
            transition: all 0.3s;
        }

        .icon-option:hover {
            border-color: #667eea;
            background-color: #f8f9fa;
            transform: translateY(-3px);
        }

        .icon-option.selected {
            border-color: #28a745;
            background-color: #d4edda;
        }

        .icon-option-icon {
            font-size: 2rem;
        }

        .assigned-icons-list {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 5px;
        }

        .event-info {
            font-size: 0.7rem;
            color: #6c757d;
            margin-top: 3px;
        }

        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .fade-in {
            animation: fadeIn 0.5s ease-out;
        }

        .table-wrapper {
            max-height: 70vh;
            overflow: auto;
            position: relative;
        }

        .btn-icon-sm {
            padding: 0.25rem 0.5rem;
            font-size: 0.875rem;
        }

        .modal-header {
            background: var(--primary-gradient);
            color: white;
        }

        .date-header {
            cursor: pointer;
            transition: all 0.3s;
        }

        .date-header:hover {
            background-color: #e9ecef;
            transform: scale(1.05);
        }

        .event-tooltip {
            position: absolute;
            background: rgba(0, 0, 0, 0.8);
            color: white;
            padding: 2px 6px;
            border-radius: 4px;
            font-size: 0.7rem;
            white-space: nowrap;
            z-index: 1000;
            pointer-events: none;
        }

        .no-dates-warning {
            background: #fff3cd;
            border: 1px solid #ffc107;
            border-radius: 10px;
            padding: 20px;
            margin-top: 20px;
        }
    </style>
</head>

<body>

    <nav class="navbar navbar-dark shadow mb-4">
        <div class="container">
            <a class="navbar-brand" href="index.php">
                <i class="bi bi-arrow-left-circle"></i> На главную
            </a>
            <div class="d-flex gap-2">
                <a href="students.php" class="btn btn-outline-light btn-sm">
                    <i class="bi bi-people-fill"></i> Студенты
                </a>
                <a href="groups.php" class="btn btn-outline-light btn-sm">
                    <i class="bi bi-grid-3x3-gap-fill"></i> Группы
                </a>
                <a href="icons.php" class="btn btn-outline-light btn-sm">
                    <i class="bi bi-emoji-smile-fill"></i> Иконки
                </a>
                <a href="dates.php" class="btn btn-outline-light btn-sm">
                    <i class="bi bi-calendar-event-fill"></i> Даты
                </a>
                <span class="navbar-text">
                    <i class="bi bi-table"></i> Список студентов
                </span>
            </div>
        </div>
    </nav>

    <div class="container mb-5">
        <!-- Заголовок -->
        <div class="text-center text-white mb-4 fade-in">
            <i class="bi bi-calendar-check-fill display-1"></i>
            <h1 class="display-5 fw-bold">Активность студентов</h1>
            <p class="lead">Назначение и просмотр иконок по учебным датам</p>
        </div>

        <!-- Сообщения -->
        <?php if ($message): ?>
            <div class="alert alert-<?php echo $messageType; ?> alert-dismissible fade show shadow-sm" role="alert">
                <i
                    class="bi bi-<?php echo $messageType === 'success' ? 'check-circle-fill' : ($messageType === 'warning' ? 'exclamation-triangle-fill' : 'x-circle-fill'); ?> me-2"></i>
                <?php echo $message; ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Фильтры -->
        <div class="filter-section">
            <form method="GET" action="" id="filterForm">
                <div class="row g-3 align-items-end">
                    <div class="col-md-6">
                        <label class="form-label"><i class="bi bi-people-fill"></i> Выберите группу</label>
                        <select class="form-select" name="group_id" required>
                            <option value="">-- Выберите группу --</option>
                            <?php foreach ($groups as $group): ?>
                                <option value="<?php echo $group['id']; ?>" <?php echo $selectedGroupId == $group['id'] ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($group['name']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-search"></i> Показать расписание
                        </button>
                    </div>
                </div>
            </form>
        </div>

        <!-- Основная таблица -->
        <?php if ($selectedGroupId > 0 && !empty($students) && !empty($groupDates)): ?>
            <div class="card main-card">
                <div class="card-header bg-dark text-white py-3">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <h3 class="h5 mb-0">
                            <i class="bi bi-table"></i>
                            Студенты группы: <?php echo htmlspecialchars($students[0]['group_name'] ?? 'Неизвестно'); ?>
                            <small class="text-muted ms-2">(<?php echo count($students); ?> студентов,
                                <?php echo count($groupDates); ?> занятий)</small>
                        </h3>
                        <a href="dates.php?group_id=<?php echo $selectedGroupId; ?>" class="btn btn-sm btn-info">
                            <i class="bi bi-calendar-plus"></i> Управлять датами группы
                        </a>
                    </div>
                </div>
                <div class="table-wrapper">
                    <table class="table table-bordered student-table mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="min-width: 200px; position: sticky; left: 0; background: #f8f9fa; z-index: 15;">
                                    Студент
                                </th>
                                <?php foreach ($groupDates as $date):
                                    $isWeekend = date('N', strtotime($date['date_value'])) >= 6;
                                    $isToday = $date['date_value'] == date('Y-m-d');
                                    $dayOfWeek = ['Пн', 'Вт', 'Ср', 'Чт', 'Пт', 'Сб', 'Вс'][date('N', strtotime($date['date_value'])) - 1];
                                    $typeIcons = ['lesson' => '📖', 'exam' => '📝', 'event' => '🎉', 'deadline' => '⏰', 'holiday' => '🎄'];
                                    $typeIcon = $typeIcons[$date['type']] ?? '📌';
                                    ?>
                                    <th class="<?php echo $isWeekend ? 'weekend' : ''; ?> <?php echo $isToday ? 'today' : ''; ?> date-header"
                                        style="min-width: 130px;"
                                        title="<?php echo htmlspecialchars($date['description'] ?? ''); ?>">
                                        <div><?php echo $typeIcon; ?>         <?php echo date('d.m', strtotime($date['date_value'])); ?>
                                        </div>
                                        <small class="text-muted"><?php echo $dayOfWeek; ?></small>
                                        <div class="event-info">
                                            <?php echo htmlspecialchars(mb_substr($date['name'], 0, 20)); ?>
                                            <?php if ($date['is_important']): ?>
                                                <i class="bi bi-star-fill text-warning"></i>
                                            <?php endif; ?>
                                        </div>
                                    </th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($students as $student): ?>
                                <tr data-student-id="<?php echo $student['id']; ?>">
                                    <td style="position: sticky; left: 0; background: white; z-index: 5;" class="student-name">
                                        <div>
                                            <strong><?php echo htmlspecialchars($student['last_name'] . ' ' . $student['first_name']); ?></strong>
                                            <?php if ($student['patronymic']): ?>
                                                <br><small
                                                    class="text-muted"><?php echo htmlspecialchars($student['patronymic']); ?></small>
                                            <?php endif; ?>
                                        </div>
                                        <button class="btn btn-sm btn-primary mt-2 btn-icon-sm"
                                            onclick="showAssignModal(<?php echo $student['id']; ?>, '<?php echo htmlspecialchars($student['last_name'] . ' ' . $student['first_name']); ?>', '<?php echo $groupDates[0]['date_value'] ?? date('Y-m-d'); ?>')">
                                            <i class="bi bi-plus-circle"></i> Назначить
                                        </button>
                                    </td>
                                    <?php foreach ($groupDates as $date):
                                        $currentDate = $date['date_value'];
                                        $iconsOnDate = $iconsByStudentAndDate[$student['id']][$currentDate] ?? [];
                                        $isWeekend = date('N', strtotime($currentDate)) >= 6;
                                        $isToday = $currentDate == date('Y-m-d');
                                        ?>
                                        <td class="date-cell <?php echo $isWeekend ? 'weekend' : ''; ?> <?php echo $isToday ? 'today' : ''; ?> text-center align-middle"
                                            data-student-id="<?php echo $student['id']; ?>" data-date="<?php echo $currentDate; ?>">
                                            <div class="assigned-icons-list">
                                                <?php if (!empty($iconsOnDate)): ?>
                                                    <?php foreach ($iconsOnDate as $icon): ?>
                                                        <span class="icon-badge"
                                                            style="color: <?php echo htmlspecialchars($icon['color_code']); ?>;"
                                                            title="<?php echo htmlspecialchars($icon['icon_name']); ?>\nНазначена: <?php echo date('d.m.Y H:i', strtotime($icon['assigned_at'])); ?>\n<?php echo htmlspecialchars($icon['comment'] ?? 'Нет комментария'); ?>"
                                                            onclick="showIconInfo(<?php echo $icon['id']; ?>, '<?php echo htmlspecialchars($icon['unicode_char']); ?>', '<?php echo htmlspecialchars($icon['icon_name']); ?>', '<?php echo htmlspecialchars($icon['comment'] ?? ''); ?>', '<?php echo $icon['assigned_at']; ?>')">
                                                            <?php echo htmlspecialchars($icon['unicode_char']); ?>
                                                        </span>
                                                    <?php endforeach; ?>
                                                <?php else: ?>
                                                    <span class="text-muted" style="font-size: 0.8rem;">—</span>
                                                <?php endif; ?>
                                                <div class="add-icon-btn"
                                                    onclick="event.stopPropagation(); showAssignModal(<?php echo $student['id']; ?>, '<?php echo htmlspecialchars($student['last_name'] . ' ' . $student['first_name']); ?>', '<?php echo $currentDate; ?>')">
                                                    <i class="bi bi-plus-circle"></i>
                                                </div>
                                            </div>
                                        </td>
                                    <?php endforeach; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Легенда -->
            <div class="card mt-3">
                <div class="card-body">
                    <div class="row g-3">
                        <div class="col-md-4">
                            <small><i class="bi bi-star-fill text-warning"></i> Важное событие</small>
                        </div>
                        <div class="col-md-4">
                            <small><i class="bi bi-plus-circle"></i> Назначить иконку</small>
                        </div>
                        <div class="col-md-4">
                            <small><span class="badge" style="background: #e3f2fd;">📖 Занятие</span>
                                <span class="badge" style="background: #fff3e0;">📝 Экзамен</span>
                                <span class="badge" style="background: #e8f5e9;">🎉 Событие</span></small>
                        </div>
                    </div>
                </div>
            </div>

        <?php elseif ($selectedGroupId > 0 && empty($students)): ?>
            <div class="alert alert-warning text-center">
                <i class="bi bi-person-x-fill fs-1"></i>
                <h5>В выбранной группе нет студентов</h5>
                <p>Добавьте студентов через раздел "Управление студентами"</p>
                <a href="students.php" class="btn btn-primary">Перейти к студентам</a>
            </div>

        <?php elseif ($selectedGroupId > 0 && empty($groupDates)): ?>
            <div class="no-dates-warning text-center">
                <i class="bi bi-calendar-x-fill fs-1 text-warning"></i>
                <h5 class="mt-2">Для этой группы не назначено ни одной даты!</h5>
                <p class="mb-3">Чтобы использовать календарь активности, сначала добавьте даты (занятия, экзамены, события)
                    для этой группы.</p>
                <a href="dates.php?group_id=<?php echo $selectedGroupId; ?>" class="btn btn-success">
                    <i class="bi bi-calendar-plus-fill"></i> Добавить даты для группы
                </a>
            </div>

        <?php elseif ($selectedGroupId == 0): ?>
            <div class="alert alert-info text-center">
                <i class="bi bi-info-circle-fill fs-1"></i>
                <h5>Выберите группу для отображения расписания</h5>
                <p>Выберите группу из списка выше, чтобы увидеть календарь активности студентов с назначенными датами</p>
            </div>
        <?php endif; ?>
    </div>

    <!-- Модальное окно назначения иконки -->
    <div class="modal fade" id="assignModal" tabindex="-1" data-bs-backdrop="static">
        <div class="modal-dialog modal-lg modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-plus-circle-fill"></i> Назначение иконки
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST" action="" id="assignForm">
                    <div class="modal-body">
                        <input type="hidden" name="action" value="assign_icon">
                        <input type="hidden" name="student_id" id="assign_student_id">

                        <div class="alert alert-info">
                            <i class="bi bi-person-badge-fill"></i>
                            Студент: <strong id="assign_student_name"></strong>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><i class="bi bi-calendar"></i> Дата и время назначения</label>
                            <input type="datetime-local" class="form-control" name="assigned_at" id="assign_datetime"
                                required>
                            <small class="text-muted">Выберите дату и время, когда была назначена иконка (можно
                                изменить)</small>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><i class="bi bi-emoji-smile-fill"></i> Выберите иконку</label>
                            <div class="modal-icon-list" id="iconsList">
                                <?php foreach ($allIcons as $icon): ?>
                                    <div class="icon-option" data-icon-id="<?php echo $icon['id']; ?>"
                                        onclick="selectIcon(<?php echo $icon['id']; ?>, this)">
                                        <div class="icon-option-icon"
                                            style="color: <?php echo htmlspecialchars($icon['color_code']); ?>">
                                            <?php echo htmlspecialchars($icon['unicode_char']); ?>
                                        </div>
                                        <div class="icon-option-name small"><?php echo htmlspecialchars($icon['name']); ?>
                                        </div>
                                        <input type="radio" name="icon_id" value="<?php echo $icon['id']; ?>"
                                            style="display: none;">
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><i class="bi bi-chat-text-fill"></i> Комментарий
                                (опционально)</label>
                            <textarea class="form-control" name="comment" rows="3"
                                placeholder="Дополнительная информация о назначении..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Отмена</button>
                        <button type="submit" class="btn btn-primary">Назначить</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Модальное окно информации об иконке -->
    <div class="modal fade" id="iconInfoModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-info-circle-fill"></i> Информация об иконке
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-3">
                        <div id="iconInfoChar" style="font-size: 4rem;"></div>
                        <h4 id="iconInfoName"></h4>
                    </div>
                    <hr>
                    <div class="mb-2">
                        <strong><i class="bi bi-calendar"></i> Дата назначения:</strong>
                        <span id="iconInfoDate"></span>
                    </div>
                    <div class="mb-2">
                        <strong><i class="bi bi-chat-text"></i> Комментарий:</strong>
                        <p id="iconInfoComment" class="text-muted mt-1"></p>
                    </div>
                </div>
                <div class="modal-footer">
                    <form method="POST" action="" id="removeIconForm">
                        <input type="hidden" name="action" value="remove_icon">
                        <input type="hidden" name="history_id" id="remove_history_id">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Закрыть</button>
                        <button type="submit" class="btn btn-danger"
                            onclick="return confirm('Вы уверены, что хотите удалить эту иконку?')">
                            <i class="bi bi-trash3"></i> Удалить иконку
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let selectedIconId = null;
        let currentAssignModal = null;
        let currentIconInfoModal = null;

        // Функция для показа модального окна назначения
        function showAssignModal(studentId, studentName, defaultDate) {
            document.getElementById('assign_student_id').value = studentId;
            document.getElementById('assign_student_name').textContent = studentName;

            // Устанавливаем дату и время (по умолчанию выбранная дата в 12:00)
            let datetime = defaultDate + 'T12:00';
            const now = new Date();
            const today = now.toISOString().slice(0, 10);

            // Если выбрана сегодняшняя дата, ставим текущее время
            if (defaultDate === today) {
                datetime = now.toISOString().slice(0, 16);
            }
            document.getElementById('assign_datetime').value = datetime;

            // Сбрасываем выбранную иконку
            selectedIconId = null;
            document.querySelectorAll('.icon-option').forEach(opt => {
                opt.classList.remove('selected');
                const radio = opt.querySelector('input[type="radio"]');
                if (radio) radio.checked = false;
            });

            if (currentAssignModal) {
                currentAssignModal.hide();
            }
            currentAssignModal = new bootstrap.Modal(document.getElementById('assignModal'));
            currentAssignModal.show();
        }

        // Функция выбора иконки
        function selectIcon(iconId, element) {
            document.querySelectorAll('.icon-option').forEach(opt => {
                opt.classList.remove('selected');
                const radio = opt.querySelector('input[type="radio"]');
                if (radio) radio.checked = false;
            });

            element.classList.add('selected');
            const radio = element.querySelector('input[type="radio"]');
            if (radio) radio.checked = true;
            selectedIconId = iconId;
        }

        // Валидация формы перед отправкой
        document.getElementById('assignForm')?.addEventListener('submit', function (e) {
            if (!selectedIconId) {
                e.preventDefault();
                alert('Пожалуйста, выберите иконку!');
                return false;
            }

            const datetime = document.getElementById('assign_datetime').value;
            if (!datetime) {
                e.preventDefault();
                alert('Пожалуйста, выберите дату и время!');
                return false;
            }
        });

        // Функция показа информации об иконке
        function showIconInfo(historyId, iconChar, iconName, comment, assignedAt) {
            document.getElementById('iconInfoChar').textContent = iconChar;
            document.getElementById('iconInfoName').textContent = iconName;
            document.getElementById('iconInfoComment').textContent = comment || 'Нет комментария';

            const dateObj = new Date(assignedAt);
            const formattedDate = dateObj.toLocaleString('ru-RU', {
                day: '2-digit',
                month: '2-digit',
                year: 'numeric',
                hour: '2-digit',
                minute: '2-digit'
            });
            document.getElementById('iconInfoDate').textContent = formattedDate;
            document.getElementById('remove_history_id').value = historyId;

            if (currentIconInfoModal) {
                currentIconInfoModal.hide();
            }
            currentIconInfoModal = new bootstrap.Modal(document.getElementById('iconInfoModal'));
            currentIconInfoModal.show();
        }

        // Автообновление при изменении группы
        document.querySelector('select[name="group_id"]')?.addEventListener('change', function () {
            if (this.value) {
                document.getElementById('filterForm').submit();
            }
        });

        // Обработка закрытия модального окна
        document.getElementById('assignModal')?.addEventListener('hidden.bs.modal', function () {
            selectedIconId = null;
        });

        // Подсказки при наведении на даты
        document.querySelectorAll('.date-header').forEach(header => {
            header.addEventListener('mouseenter', function () {
                this.style.cursor = 'pointer';
            });
        });

        // Анимация при загрузке
        document.addEventListener('DOMContentLoaded', function () {
            const rows = document.querySelectorAll('.student-table tbody tr');
            rows.forEach((row, index) => {
                row.style.animation = `fadeIn 0.3s ease-out ${index * 0.05}s forwards`;
                row.style.opacity = '0';
            });

            // Инициализация модальных окон
            const assignModalEl = document.getElementById('assignModal');
            if (assignModalEl) {
                currentAssignModal = new bootstrap.Modal(assignModalEl);
            }
            const iconInfoModalEl = document.getElementById('iconInfoModal');
            if (iconInfoModalEl) {
                currentIconInfoModal = new bootstrap.Modal(iconInfoModalEl);
            }
        });
    </script>

    <footer class="bg-dark text-white py-3 mt-5">
        <div class="container text-center">
            <small>
                <i class="bi bi-calendar-check-fill"></i> Активность студентов |
                Иконки назначаются на учебные даты группы
            </small>
        </div>
    </footer>

</body>

</html>