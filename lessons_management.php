<?php
require_once 'db_config.php';

if (!isAuthenticated()) {
    header('Location: login.php');
    exit;
}

// ============ ФУНКЦИЯ ГЕНЕРАЦИИ КОДА ============
function generateLessonCode($pdo) {
    $letters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $attempts = 0;
    do {
        $code = '';
        for ($i = 0; $i < 4; $i++) {
            $code .= $letters[random_int(0, 25)];
        }
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM lessons WHERE code = ? AND status IN ('created','active')");
        $stmt->execute([$code]);
        $attempts++;
        if ($attempts > 100) {
            throw new Exception('Не удалось сгенерировать уникальный код');
        }
    } while ($stmt->fetchColumn() > 0);
    return $code;
}

// ============ ОБРАБОТКА СОЗДАНИЯ УРОКА ============
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add') {
        $title = trim($_POST['title'] ?? 'Урок');
        $description = trim($_POST['description'] ?? '');
        $event_date = $_POST['event_date'] ?? '';
        $event_time = $_POST['event_time'] ?? '';
        $duration = intval($_POST['duration'] ?? 80);
        $group_id = intval($_POST['group_id'] ?? 0);
        $auto_start_minutes = intval($_POST['auto_start_minutes'] ?? 5);
        $late_minutes = intval($_POST['late_minutes'] ?? 10);

        if ($event_date && $group_id > 0) {
            try {
                $pdo->beginTransaction();

                // Создаём событие в календаре
                $stmt = $pdo->prepare("INSERT INTO calendar_events (title, description, event_date, event_time, duration, group_id) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$title, $description, $event_date, $event_time ?: null, $duration, $group_id]);
                $event_id = $pdo->lastInsertId();

                // Генерируем код и создаём урок
                $code = generateLessonCode($pdo);
                $stmt = $pdo->prepare("INSERT INTO lessons (event_id, code, auto_start_minutes, late_minutes, status) VALUES (?, ?, ?, ?, 'created')");
                $stmt->execute([$event_id, $code, $auto_start_minutes, $late_minutes]);
                $lesson_id = $pdo->lastInsertId();

                $pdo->commit();

                // Редирект на экран учителя
                header('Location: lesson_teacher.php?id=' . $lesson_id);
                exit;
            } catch (Exception $e) {
                $pdo->rollBack();
                $error = "Ошибка: " . $e->getMessage();
            }
        } else {
            $error = "Заполните обязательные поля (Дата и Группа)!";
        }
    }

  

    // Удаление урока
    if ($_POST['action'] === 'delete') {
        $id = intval($_POST['lesson_id']);
        try {
            // Получаем event_id для каскадного удаления
            $stmt = $pdo->prepare("SELECT event_id FROM lessons WHERE id = ?");
            $stmt->execute([$id]);
            $lesson = $stmt->fetch();

            if ($lesson) {
                // Удаляем урок
                $stmt = $pdo->prepare("DELETE FROM lessons WHERE id = ?");
                $stmt->execute([$id]);

                // Удаляем связанное событие (если есть)
                $stmt = $pdo->prepare("DELETE FROM calendar_events WHERE id = ?");
                $stmt->execute([$lesson['event_id']]);

                $success = "Урок удалён!";
            }
        } catch (PDOException $e) {
            $error = "Ошибка: " . $e->getMessage();
        }
    }

    // Завершение урока вручную
    if ($_POST['action'] === 'finish') {
        $id = intval($_POST['lesson_id']);
        try {
            $stmt = $pdo->prepare("UPDATE lessons SET status = 'finished', actual_end = NOW() WHERE id = ? AND status IN ('created','active')");
            $stmt->execute([$id]);
            $success = "Урок завершён!";
        } catch (PDOException $e) {
            $error = "Ошибка: " . $e->getMessage();
        }
    }
}

// ============ ЛЕНИВАЯ ПРОВЕРКА СТАТУСОВ ============
// Обновляем статусы всех уроков (автостарт и автофиниш)
try {
    // Автозапуск: если created и время >= event_date + event_time + auto_start_minutes
    $stmt = $pdo->query("
        SELECT l.id, l.auto_start_minutes, 
               CONCAT(e.event_date, ' ', IFNULL(e.event_time, '00:00:00')) as event_start
        FROM lessons l
        JOIN calendar_events e ON l.event_id = e.id
        WHERE l.status = 'created'
    ");
    foreach ($stmt->fetchAll() as $row) {
        $startDT = strtotime($row['event_start']) + $row['auto_start_minutes'] * 60;
        if (time() >= $startDT) {
            $upd = $pdo->prepare("UPDATE lessons SET status = 'active', actual_start = NOW() WHERE id = ? AND status = 'created'");
            $upd->execute([$row['id']]);
        }
    }

    // Автофиниш: если active и время >= event_date + event_time + duration + extended
    $stmt = $pdo->query("
        SELECT l.id, l.extended_minutes, e.duration,
               CONCAT(e.event_date, ' ', IFNULL(e.event_time, '00:00:00')) as event_start
        FROM lessons l
        JOIN calendar_events e ON l.event_id = e.id
        WHERE l.status = 'active'
    ");
    foreach ($stmt->fetchAll() as $row) {
        $endDT = strtotime($row['event_start']) 
               + ($row['duration'] + $row['extended_minutes']) * 60;
        if (time() >= $endDT) {
            $upd = $pdo->prepare("UPDATE lessons SET status = 'finished', actual_end = NOW() WHERE id = ? AND status = 'active'");
            $upd->execute([$row['id']]);
        }
    }
} catch (PDOException $e) {
    // Игнорируем ошибки ленивой проверки
}

// ============ ПОЛУЧЕНИЕ СПИСКА УРОКОВ ============
$lessons = [];
$filterStatus = isset($_GET['status']) ? $_GET['status'] : 'all';

try {
    $sql = "SELECT l.*, e.title, e.description, e.event_date, e.event_time, e.duration, 
                   g.name as group_name,
                   (SELECT COUNT(*) FROM lesson_attendance la WHERE la.lesson_id = l.id) as attendance_count,
                   (SELECT COUNT(*) FROM students s WHERE s.group_id = e.group_id) as total_students
            FROM lessons l
            JOIN calendar_events e ON l.event_id = e.id
            LEFT JOIN `groups` g ON e.group_id = g.id
            WHERE 1=1";

    if ($filterStatus !== 'all') {
        $sql .= " AND l.status = ?";
        $params = [$filterStatus];
    } else {
        $params = [];
    }

    $sql .= " ORDER BY e.event_date DESC, e.event_time DESC, l.id DESC LIMIT 100";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $lessons = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Ошибка загрузки уроков: " . $e->getMessage();
}

// Получение списка групп
$groups = [];
try {
    $stmt = $pdo->query("SELECT * FROM `groups` ORDER BY name");
    $groups = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Ошибка загрузки групп: " . $e->getMessage();
}

// Банк событий (для автозаполнения)
$eventBank = [];
try {
    $stmt = $pdo->query("SELECT * FROM event_bank WHERE is_active = 1 ORDER BY sort_order ASC, title ASC");
    $eventBank = $stmt->fetchAll();
} catch (PDOException $e) {
    // Игнорируем
}

// Статистика
$stats = ['total' => 0, 'created' => 0, 'active' => 0, 'finished' => 0];
try {
    $stmt = $pdo->query("SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'created' THEN 1 ELSE 0 END) as created,
        SUM(CASE WHEN status = 'active' THEN 1 ELSE 0 END) as active,
        SUM(CASE WHEN status = 'finished' THEN 1 ELSE 0 END) as finished
        FROM lessons");
    $stats = $stmt->fetch();
} catch (PDOException $e) {
    // Игнорируем
}

// Функция отображения статуса
function statusBadge($status) {
    switch ($status) {
        case 'created':
            return '<span class="badge bg-secondary">⏳ Ожидание</span>';
        case 'active':
            return '<span class="badge bg-success">🟢 Идёт</span>';
        case 'finished':
            return '<span class="badge bg-dark">✅ Завершён</span>';
    }
    return '';
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=yes">
    <title>Уроки - Мои студенты</title>
    <link rel="icon" type="image/png" sizes="32x32" href="icon32.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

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
            max-width: 900px;
            margin: 0 auto;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }

        .header h1 { font-size: 1.3rem; margin: 0; display: flex; align-items: center; gap: 8px; }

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

        .back-btn:hover { background: rgba(255, 255, 255, 0.3); color: white; }

        .container-custom { max-width: 900px; margin: 0 auto; padding: 1rem; }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(4, 1fr);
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

        .stat-number { font-size: 1.5rem; font-weight: bold; color: #667eea; }
        .stat-label { font-size: 0.7rem; color: #666; margin-top: 5px; }

        .filter-bar {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
        }

        .filter-btn {
            padding: 8px 16px;
            background: #f0f0f0;
            border: none;
            border-radius: 25px;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
            color: #333;
        }

        .filter-btn.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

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
            padding: 10px;
            border: none;
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.9rem;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
        }

        .btn-add { background: linear-gradient(135deg, #4caf50 0%, #388e3c 100%); color: white; }
        .action-btn:active { transform: scale(0.98); }

        .lesson-card {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            margin-bottom: 0.75rem;
            border-left: 4px solid #667eea;
            transition: all 0.3s;
        }

        .lesson-card.status-active { border-left-color: #4caf50; }
        .lesson-card.status-finished { border-left-color: #999; opacity: 0.85; }
        .lesson-card.status-created { border-left-color: #ff9800; }

        .lesson-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 10px;
            margin-bottom: 8px;
            flex-wrap: wrap;
        }

        .lesson-title { font-weight: 600; font-size: 1rem; flex: 1; }

        .lesson-code {
            font-family: 'Courier New', monospace;
            font-weight: bold;
            font-size: 1.1rem;
            letter-spacing: 3px;
            background: #e8eaf6;
            padding: 4px 12px;
            border-radius: 8px;
            color: #667eea;
        }

        .lesson-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            font-size: 0.8rem;
            color: #666;
            margin-bottom: 8px;
        }

        .lesson-actions {
            display: flex;
            gap: 8px;
            margin-top: 10px;
            justify-content: flex-end;
            flex-wrap: wrap;
        }

        .icon-btn {
            background: none;
            border: none;
            padding: 6px 12px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 0.85rem;
            transition: all 0.2s;
            text-decoration: none;
            color: inherit;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .icon-btn:active { transform: scale(0.95); }
        .btn-primary-custom { background: #e3f2fd; color: #1976d2; }
        .btn-success-custom { background: #e8f5e9; color: #2e7d32; }
        .btn-danger-custom { background: #ffebee; color: #c62828; }

        .empty-state {
            text-align: center;
            padding: 3rem;
            background: white;
            border-radius: 20px;
        }

        .empty-icon { font-size: 4rem; margin-bottom: 1rem; }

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

        .modal-custom.active { display: flex; }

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
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .modal-body { padding: 1.2rem; }

        .form-group { margin-bottom: 1rem; }
        .form-label { display: block; margin-bottom: 0.4rem; font-weight: 500; font-size: 0.85rem; }

        .form-control, .form-select {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 10px;
            font-size: 0.9rem;
        }

        .form-control:focus, .form-select:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102, 126, 234, 0.1);
        }

        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }

        .btn-submit {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 10px;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
        }

        .btn-submit:active { transform: scale(0.98); }

        .alert-custom {
            position: fixed;
            top: 70px;
            left: 1rem;
            right: 1rem;
            max-width: 600px;
            margin: 0 auto;
            z-index: 1500;
        }

        .fab-button {
            position: fixed;
            bottom: 80px;
            right: 20px;
            width: 56px;
            height: 56px;
            border-radius: 28px;
            background: linear-gradient(135deg, #4caf50 0%, #388e3c 100%);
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

        .fab-button:active { transform: scale(0.95); }

        @media (max-width: 768px) {
            .stats-grid { grid-template-columns: repeat(2, 1fr); }
            .form-row { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <h1><span>📚</span> Уроки</h1>
            <a href="index.php" class="back-btn">← Назад</a>
        </div>
    </div>

    <div class="container-custom">
        <?php if (isset($success)): ?>
            <div class="alert alert-success alert-custom" id="successAlert"><?php echo htmlspecialchars($success); ?></div>
        <?php endif; ?>
        <?php if (isset($error)): ?>
            <div class="alert alert-danger alert-custom" id="errorAlert"><?php echo htmlspecialchars($error); ?></div>
        <?php endif; ?>

        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['total'] ?? 0; ?></div>
                <div class="stat-label">Всего</div>
            </div>
            <div class="stat-card">
                <div class="stat-number" style="color: #ff9800;"><?php echo $stats['created'] ?? 0; ?></div>
                <div class="stat-label">Ожидание</div>
            </div>
            <div class="stat-card">
                <div class="stat-number" style="color: #4caf50;"><?php echo $stats['active'] ?? 0; ?></div>
                <div class="stat-label">Идут</div>
            </div>
            <div class="stat-card">
                <div class="stat-number" style="color: #999;"><?php echo $stats['finished'] ?? 0; ?></div>
                <div class="stat-label">Завершены</div>
            </div>
        </div>

        <div class="filter-bar">
            <a href="?status=all" class="filter-btn <?php echo $filterStatus == 'all' ? 'active' : ''; ?>">Все</a>
            <a href="?status=created" class="filter-btn <?php echo $filterStatus == 'created' ? 'active' : ''; ?>">⏳ Ожидание</a>
            <a href="?status=active" class="filter-btn <?php echo $filterStatus == 'active' ? 'active' : ''; ?>">🟢 Идут</a>
            <a href="?status=finished" class="filter-btn <?php echo $filterStatus == 'finished' ? 'active' : ''; ?>">✅ Завершены</a>
        </div>

        <div class="action-bar">
            <button class="action-btn btn-add" onclick="openAddModal()">➕ Создать урок</button>
            <a href="lesson_join.php" class="action-btn" style="background:#e3f2fd;color:#1976d2;text-decoration:none;" target="_blank">
                👨‍🎓 Страница ученика
            </a>
        </div>

        <?php if (empty($lessons)): ?>
            <div class="empty-state">
                <div class="empty-icon">📚</div>
                <h5>Уроков пока нет</h5>
                <p class="text-muted">Создайте первый урок, чтобы начать</p>
                <button class="btn btn-success mt-3" onclick="openAddModal()">➕ Создать урок</button>
            </div>
        <?php else: ?>
            <?php foreach ($lessons as $lesson): ?>
                <div class="lesson-card status-<?php echo $lesson['status']; ?>">
                    <div class="lesson-header">
                        <div class="lesson-title">
                            <?php echo htmlspecialchars($lesson['title']); ?>
                            <?php echo statusBadge($lesson['status']); ?>
                        </div>
                        <div class="lesson-code"><?php echo htmlspecialchars($lesson['code']); ?></div>
                    </div>

                    <div class="lesson-meta">
                        <span>📅 <?php echo date('d.m.Y', strtotime($lesson['event_date'])); ?>
                            <?php if ($lesson['event_time']): ?>
                                ⏰ <?php echo date('H:i', strtotime($lesson['event_time'])); ?>
                            <?php endif; ?>
                        </span>
                        <span>⏱️ <?php echo $lesson['duration']; ?> мин</span>
                        <span>👥 <?php echo htmlspecialchars($lesson['group_name'] ?? '—'); ?></span>
                        <span>✅ <?php echo $lesson['attendance_count']; ?>/<?php echo $lesson['total_students']; ?> подключились</span>
                        <?php if ($lesson['extended_minutes'] > 0): ?>
                            <span style="color:#ff9800;">➕ продлён на <?php echo $lesson['extended_minutes']; ?> мин</span>
                        <?php endif; ?>
                    </div>

                    <div class="lesson-actions">
                        <a href="lesson_teacher.php?id=<?php echo $lesson['id']; ?>" class="icon-btn btn-primary-custom">
                            🎓 Открыть урок
                        </a>
                        <a href="lesson_join.php?lesson_id=<?php echo $lesson['id']; ?>" class="icon-btn btn-success-custom" target="_blank">
                            👨‍🎓 Открыть у ученика
                        </a>
                        <?php if ($lesson['status'] !== 'finished'): ?>
                            <button class="icon-btn btn-danger-custom" onclick="confirmFinish(<?php echo $lesson['id']; ?>)">
                                ⏹️ Завершить
                            </button>
                        <?php endif; ?>
                        <button class="icon-btn btn-danger-custom" onclick="confirmDelete(<?php echo $lesson['id']; ?>)">
                            🗑️ Удалить
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <button class="fab-button" onclick="openAddModal()">+</button>

    <!-- Модальное окно создания урока -->
    <div id="addModal" class="modal-custom">
        <div class="modal-content">
            <div class="modal-header">
                <h3>📚 Создать урок</h3>
                <button class="modal-close" onclick="closeAddModal()">×</button>
            </div>
            <div class="modal-body">
                <form method="POST" id="addForm">
                    <input type="hidden" name="action" value="add">

                    <div class="form-group">
                        <label class="form-label">Событие из банка (необязательно)</label>
                        <select class="form-select" id="bank_select" onchange="selectFromBank()">
                            <option value="">— Ввести вручную —</option>
                            <?php foreach ($eventBank as $be): ?>
                                <option value="<?php echo $be['id']; ?>"
                                        data-title="<?php echo htmlspecialchars($be['title']); ?>"
                                        data-description="<?php echo htmlspecialchars($be['description']); ?>"
                                        data-duration="<?php echo $be['duration']; ?>">
                                    <?php echo htmlspecialchars($be['title']); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Название урока *</label>
                        <input type="text" class="form-control" name="title" id="title" value="Урок" required>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Группа *</label>
                        <select class="form-select" name="group_id" required>
                            <option value="">— Выберите группу —</option>
                            <?php foreach ($groups as $g): ?>
                                <option value="<?php echo $g['id']; ?>"><?php echo htmlspecialchars($g['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Дата *</label>
                            <input type="date" class="form-control" name="event_date" id="event_date" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Время начала *</label>
                            <input type="time" class="form-control" name="event_time" id="event_time" required>
                        </div>
                    </div>

                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label">Продолжительность, мин</label>
                            <input type="number" class="form-control" name="duration" id="duration" value="80" min="1" max="1440">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Автозапуск через, мин</label>
                            <input type="number" class="form-control" name="auto_start_minutes" value="5" min="0" max="120">
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Считать опоздавшим через, мин</label>
                        <input type="number" class="form-control" name="late_minutes" value="10" min="0" max="120">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Описание</label>
                        <textarea class="form-control" name="description" id="description" rows="2"></textarea>
                    </div>

                    <button type="submit" class="btn-submit">Создать урок</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Формы для удаления/завершения -->
    <form id="deleteForm" method="POST" style="display:none;">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" id="delete_lesson_id" name="lesson_id">
    </form>
    <form id="finishForm" method="POST" style="display:none;">
        <input type="hidden" name="action" value="finish">
        <input type="hidden" id="finish_lesson_id" name="lesson_id">
    </form>

    <script>
        function openAddModal() {
            const now = new Date();
            const dateStr = now.toISOString().split('T')[0];
            const timeStr = String(now.getHours()).padStart(2, '0') + ':' + String(now.getMinutes()).padStart(2, '0');

            document.getElementById('event_date').value = dateStr;
            document.getElementById('event_time').value = timeStr;
            document.getElementById('title').value = 'Урок';
            document.getElementById('duration').value = '80';
            document.getElementById('description').value = '';
            document.getElementById('bank_select').value = '';

            document.getElementById('addModal').classList.add('active');
        }

        function closeAddModal() {
            document.getElementById('addModal').classList.remove('active');
        }

        function selectFromBank() {
            const select = document.getElementById('bank_select');
            const opt = select.options[select.selectedIndex];
            if (opt.value) {
                document.getElementById('title').value = opt.dataset.title || '';
                document.getElementById('description').value = opt.dataset.description || '';
                if (opt.dataset.duration) {
                    document.getElementById('duration').value = opt.dataset.duration;
                }
            }
        }

        function confirmDelete(id) {
            if (confirm('Удалить урок? Все данные (посещения, эмоции, иконки события) будут удалены.')) {
                document.getElementById('delete_lesson_id').value = id;
                document.getElementById('deleteForm').submit();
            }
        }

        function confirmFinish(id) {
            if (confirm('Завершить урок досрочно?')) {
                document.getElementById('finish_lesson_id').value = id;
                document.getElementById('finishForm').submit();
            }
        }

        document.getElementById('addModal').addEventListener('click', function(e) {
            if (e.target === this) closeAddModal();
        });

        setTimeout(() => {
            document.querySelectorAll('.alert-custom').forEach(a => {
                setTimeout(() => a.style.display = 'none', 3000);
            });
        }, 100);

        document.addEventListener('keydown', e => {
            if (e.key === 'Escape') closeAddModal();
            if (e.ctrlKey && e.key === 'n') { e.preventDefault(); openAddModal(); }
        });
    </script>
</body>
</html>