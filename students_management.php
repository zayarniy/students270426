<?php
require_once 'db_config.php';

if (!isAuthenticated()) {
    header('Location: login.php');
    exit;
}

// Функция для записи в историю
function addToHistory($pdo, $studentId, $action, $data, $oldData = null) {
    try {
        if ($action === 'UPDATE' && $oldData) {
            // Проверяем, что действительно были изменения
            $hasChanges = false;
            foreach ($data as $key => $value) {
                if (isset($oldData[$key]) && $oldData[$key] != $value) {
                    $hasChanges = true;
                    break;
                }
            }
            if (!$hasChanges) return;
        }
        
        $stmt = $pdo->prepare("
            INSERT INTO students_history (student_id, action, last_name, first_name, patronymic, group_id, note, changed_by) 
            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ");
        $stmt->execute([
            $studentId,
            $action,
            $data['last_name'] ?? null,
            $data['first_name'] ?? null,
            $data['patronymic'] ?? null,
            $data['group_id'] ?? null,
            $data['note'] ?? null,
            $_SESSION['user_name'] ?? 'Admin'
        ]);
    } catch (PDOException $e) {
        // Логируем ошибку но не прерываем выполнение
        error_log("History error: " . $e->getMessage());
    }
}

// Обработка добавления студента
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add') {
        $last_name = trim($_POST['last_name'] ?? '');
        $first_name = trim($_POST['first_name'] ?? '');
        $patronymic = trim($_POST['patronymic'] ?? '');
        $group_id = intval($_POST['group_id'] ?? 0);
        $note = trim($_POST['note'] ?? '');
        
        if ($last_name && $first_name && $group_id > 0) {
            try {
                $stmt = $pdo->prepare("INSERT INTO students (last_name, first_name, patronymic, group_id, note) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$last_name, $first_name, $patronymic, $group_id, $note]);
                $studentId = $pdo->lastInsertId();
                
                // Записываем в историю
                addToHistory($pdo, $studentId, 'INSERT', [
                    'last_name' => $last_name,
                    'first_name' => $first_name,
                    'patronymic' => $patronymic,
                    'group_id' => $group_id,
                    'note' => $note
                ]);
                
                $success = "Студент успешно добавлен!";
            } catch (PDOException $e) {
                $error = "Ошибка: " . $e->getMessage();
            }
        } else {
            $error = "Заполните обязательные поля (Фамилия, Имя, Группа)!";
        }
    }
    
    // Обработка редактирования
    if ($_POST['action'] === 'edit') {
        $id = intval($_POST['student_id']);
        $last_name = trim($_POST['last_name'] ?? '');
        $first_name = trim($_POST['first_name'] ?? '');
        $patronymic = trim($_POST['patronymic'] ?? '');
        $group_id = intval($_POST['group_id'] ?? 0);
        $note = trim($_POST['note'] ?? '');
        
        // Получаем старые данные
        $stmt = $pdo->prepare("SELECT * FROM students WHERE id = ?");
        $stmt->execute([$id]);
        $oldData = $stmt->fetch();
        
        if ($oldData && $last_name && $first_name && $group_id > 0) {
            try {
                $stmt = $pdo->prepare("UPDATE students SET last_name = ?, first_name = ?, patronymic = ?, group_id = ?, note = ? WHERE id = ?");
                $stmt->execute([$last_name, $first_name, $patronymic, $group_id, $note, $id]);
                
                // Записываем в историю
                addToHistory($pdo, $id, 'UPDATE', [
                    'last_name' => $last_name,
                    'first_name' => $first_name,
                    'patronymic' => $patronymic,
                    'group_id' => $group_id,
                    'note' => $note
                ], $oldData);
                
                $success = "Студент успешно обновлен!";
            } catch (PDOException $e) {
                $error = "Ошибка: " . $e->getMessage();
            }
        } else {
            $error = "Заполните обязательные поля!";
        }
    }
    
    // Обработка удаления
    if ($_POST['action'] === 'delete') {
        $id = intval($_POST['student_id']);
        
        // Получаем данные для истории
        $stmt = $pdo->prepare("SELECT * FROM students WHERE id = ?");
        $stmt->execute([$id]);
        $student = $stmt->fetch();
        
        if ($student) {
            try {
                // Записываем в историю перед удалением
                addToHistory($pdo, $id, 'DELETE', $student);
                
                $stmt = $pdo->prepare("DELETE FROM students WHERE id = ?");
                $stmt->execute([$id]);
                $success = "Студент удален!";
            } catch (PDOException $e) {
                $error = "Ошибка: " . $e->getMessage();
            }
        }
    }
    
    // Обработка массового удаления
    if ($_POST['action'] === 'mass_delete') {
        $ids = $_POST['student_ids'] ?? [];
        if (!empty($ids)) {
            $deleted = 0;
            foreach ($ids as $id) {
                try {
                    // Получаем данные для истории
                    $stmt = $pdo->prepare("SELECT * FROM students WHERE id = ?");
                    $stmt->execute([$id]);
                    $student = $stmt->fetch();
                    
                    if ($student) {
                        addToHistory($pdo, $id, 'DELETE', $student);
                        $stmt = $pdo->prepare("DELETE FROM students WHERE id = ?");
                        $stmt->execute([$id]);
                        $deleted++;
                    }
                } catch (PDOException $e) {
                    $error = "Ошибка при удалении: " . $e->getMessage();
                }
            }
            $success = "Удалено студентов: $deleted";
        } else {
            $error = "Не выбраны студенты для удаления";
        }
    }
    
    // Импорт из CSV
    if ($_POST['action'] === 'import_csv' && isset($_FILES['csv_file'])) {
        $file = $_FILES['csv_file'];
        if ($file['error'] === UPLOAD_ERR_OK) {
            $handle = fopen($file['tmp_name'], 'r');
            if ($handle) {
                $imported = 0;
                $errors = [];
                $rowNum = 0;
                
                while (($data = fgetcsv($handle, 1000, ',')) !== false) {
                    $rowNum++;
                    if ($rowNum === 1) continue; // Пропускаем заголовок
                    
                    if (count($data) >= 4) {
                        $last_name = trim($data[0]);
                        $first_name = trim($data[1]);
                        $patronymic = trim($data[2] ?? '');
                        $group_name = trim($data[3]);
                        $note = trim($data[4] ?? '');
                        
                        if ($last_name && $first_name && $group_name) {
                            // Находим или создаем группу
                            $stmt = $pdo->prepare("SELECT id FROM `groups` WHERE name = ?");
                            $stmt->execute([$group_name]);
                            $group = $stmt->fetch();
                            
                            if (!$group) {
                                $stmt = $pdo->prepare("INSERT INTO `groups` (name) VALUES (?)");
                                $stmt->execute([$group_name]);
                                $group_id = $pdo->lastInsertId();
                            } else {
                                $group_id = $group['id'];
                            }
                            
                            // Добавляем студента
                            $stmt = $pdo->prepare("INSERT INTO students (last_name, first_name, patronymic, group_id, note) VALUES (?, ?, ?, ?, ?)");
                            $stmt->execute([$last_name, $first_name, $patronymic, $group_id, $note]);
                            $studentId = $pdo->lastInsertId();
                            
                            // Записываем в историю
                            addToHistory($pdo, $studentId, 'INSERT', [
                                'last_name' => $last_name,
                                'first_name' => $first_name,
                                'patronymic' => $patronymic,
                                'group_id' => $group_id,
                                'note' => $note
                            ]);
                            
                            $imported++;
                        } else {
                            $errors[] = "Строка $rowNum: не хватает данных";
                        }
                    }
                }
                fclose($handle);
                $success = "Импортировано студентов: $imported";
                if (!empty($errors)) {
                    $error = implode('<br>', $errors);
                }
            } else {
                $error = "Не удалось открыть файл";
            }
        } else {
            $error = "Ошибка загрузки файла";
        }
    }
}

// Получение списка студентов с группами
$students = [];
$groups = [];
$selectedGroup = isset($_GET['group_id']) ? intval($_GET['group_id']) : 0;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';

try {
    // Получаем группы
    $stmt = $pdo->query("SELECT * FROM `groups` ORDER BY name");
    $groups = $stmt->fetchAll();
    
    // Получаем студентов с фильтрацией
    $sql = "SELECT s.*, g.name as group_name 
            FROM students s 
            LEFT JOIN `groups` g ON s.group_id = g.id 
            WHERE 1=1";
    $params = [];
    
    if ($selectedGroup > 0) {
        $sql .= " AND s.group_id = ?";
        $params[] = $selectedGroup;
    }
    
    if ($search) {
        $sql .= " AND (s.last_name LIKE ? OR s.first_name LIKE ? OR s.patronymic LIKE ?)";
        $likeSearch = "%$search%";
        $params[] = $likeSearch;
        $params[] = $likeSearch;
        $params[] = $likeSearch;
    }
    
    $sql .= " ORDER BY s.last_name, s.first_name";
    
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $students = $stmt->fetchAll();
    
} catch (PDOException $e) {
    $error = "Ошибка загрузки данных: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=yes">
    <title>Управление студентами - Мои студенты</title>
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
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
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
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.9rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }
        
        .container-custom {
            max-width: 600px;
            margin: 0 auto;
            padding: 1rem;
        }
        
        /* Панель фильтров */
        .filters-panel {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        
        .search-box {
            display: flex;
            gap: 8px;
            margin-bottom: 12px;
        }
        
        .search-input {
            flex: 1;
            padding: 10px 12px;
            border: 1px solid #ddd;
            border-radius: 12px;
            font-size: 0.9rem;
        }
        
        .group-filter {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        
        .group-btn {
            padding: 6px 12px;
            background: #f0f0f0;
            border: none;
            border-radius: 20px;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .group-btn.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        /* Карточка студента */
        .student-card {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            margin-bottom: 0.75rem;
            display: flex;
            align-items: center;
            gap: 1rem;
            transition: all 0.3s;
            border: 1px solid #e0e0e0;
            position: relative;
        }
        
        .student-card.selected {
            background: #e8eaf6;
            border-color: #667eea;
        }
        
        .student-checkbox {
            width: 24px;
            height: 24px;
            cursor: pointer;
        }
        
        .student-avatar {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border-radius: 25px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-weight: bold;
            font-size: 1.2rem;
            flex-shrink: 0;
        }
        
        .student-info {
            flex: 1;
        }
        
        .student-name {
            font-weight: 600;
            font-size: 1rem;
            margin-bottom: 4px;
        }
        
        .student-details {
            font-size: 0.8rem;
            color: #666;
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        
        .student-group {
            background: #e8eaf6;
            padding: 2px 8px;
            border-radius: 12px;
            color: #667eea;
            font-size: 0.7rem;
        }
        
        .student-note {
            color: #999;
            font-style: italic;
        }
        
        .student-actions {
            display: flex;
            gap: 8px;
            flex-shrink: 0;
        }
        
        .icon-btn {
            background: none;
            border: none;
            padding: 8px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 1.1rem;
            transition: all 0.2s;
        }
        
        .icon-btn:active {
            transform: scale(0.9);
        }
        
        .btn-edit { color: #2196F3; }
        .btn-delete { color: #F44336; }
        .btn-history { color: #FF9800; }
        
        /* Кнопки действий */
        .action-bar {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            margin-bottom: 1rem;
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        
        .action-btn {
            flex: 1;
            padding: 10px;
            border: none;
            border-radius: 12px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .btn-add {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        .btn-import {
            background: #4CAF50;
            color: white;
        }
        
        .btn-mass-delete {
            background: #F44336;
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
            padding: 1.5rem;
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
            font-size: 1.2rem;
        }
        
        .modal-close {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #999;
        }
        
        .modal-body {
            padding: 1.5rem;
        }
        
        .form-group {
            margin-bottom: 1.2rem;
        }
        
        .form-label {
            display: block;
            margin-bottom: 0.5rem;
            font-weight: 500;
            font-size: 0.9rem;
        }
        
        .form-control, .form-select {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #ddd;
            border-radius: 12px;
            font-size: 1rem;
        }
        
        .form-control:focus, .form-select:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }
        
        .btn-submit {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 12px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
        }
        
        /* История */
        .history-item {
            padding: 12px;
            border-left: 3px solid #667eea;
            background: #f8f9fa;
            margin-bottom: 8px;
            border-radius: 8px;
        }
        
        .history-action {
            font-weight: bold;
            color: #667eea;
        }
        
        .history-date {
            font-size: 0.7rem;
            color: #999;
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
        
        /* Пример CSV */
        .csv-example {
            background: #f8f9fa;
            padding: 12px;
            border-radius: 12px;
            font-family: monospace;
            font-size: 0.8rem;
            margin-top: 10px;
        }
        
        @media (min-width: 768px) {
            .container-custom {
                max-width: 800px;
            }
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
            box-shadow: 0 4px 12px rgba(0,0,0,0.15);
            z-index: 1000;
        }
        
        .select-all {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 12px;
            padding: 8px;
            background: #f8f9fa;
            border-radius: 12px;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <h1>
                <span>👥</span>
                Управление студентами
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
        
        <!-- Панель фильтров -->
        <div class="filters-panel">
            <form method="GET" id="filterForm">
                <div class="search-box">
                    <input type="text" class="search-input" name="search" placeholder="Поиск по ФИО..." 
                           value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="btn btn-primary" style="padding: 8px 20px;">🔍</button>
                </div>
                <div class="group-filter">
                    <button type="button" class="group-btn <?php echo $selectedGroup == 0 ? 'active' : ''; ?>" 
                            onclick="setGroup(0)">Все</button>
                    <?php foreach ($groups as $group): ?>
                        <button type="button" class="group-btn <?php echo $selectedGroup == $group['id'] ? 'active' : ''; ?>" 
                                onclick="setGroup(<?php echo $group['id']; ?>)">
                            <?php echo htmlspecialchars($group['name']); ?>
                        </button>
                    <?php endforeach; ?>
                </div>
                <input type="hidden" name="group_id" id="group_id" value="<?php echo $selectedGroup; ?>">
            </form>
        </div>
        
        <!-- Панель действий -->
        <div class="action-bar">
            <button class="action-btn btn-add" onclick="openAddModal()">➕ Добавить</button>
            <button class="action-btn btn-import" onclick="openImportModal()">📁 Импорт CSV</button>
            <button class="action-btn btn-mass-delete" onclick="massDelete()">🗑️ Массовое удаление</button>
        </div>
        
        <!-- Выделить все -->
        <?php if (!empty($students)): ?>
            <div class="select-all">
                <input type="checkbox" id="selectAllCheckbox" onchange="toggleSelectAll()">
                <label for="selectAllCheckbox">Выделить всех студентов</label>
                <span class="ms-auto" id="selectedCount">Выбрано: 0</span>
            </div>
        <?php endif; ?>
        
        <!-- Список студентов -->
        <form id="massDeleteForm" method="POST">
            <input type="hidden" name="action" value="mass_delete">
            <div id="selectedIdsContainer"></div>
        </form>
        
        <?php if (empty($students)): ?>
            <div class="empty-state text-center p-5 bg-white rounded-4">
                <div style="font-size: 4rem;">👨‍🎓</div>
                <h4 class="mt-3">Нет студентов</h4>
                <p class="text-muted">Добавьте первого студента или измените фильтры</p>
            </div>
        <?php else: ?>
            <?php foreach ($students as $student): ?>
                <div class="student-card" data-student-id="<?php echo $student['id']; ?>">
                    <input type="checkbox" class="student-checkbox" data-id="<?php echo $student['id']; ?>" onchange="updateSelectedCount()">
                    <div class="student-avatar">
                        <?php echo strtoupper(mb_substr($student['first_name'], 0, 1)); ?>
                    </div>
                    <div class="student-info">
                        <div class="student-name">
                            <?php echo htmlspecialchars($student['last_name'] . ' ' . $student['first_name'] . ' ' . $student['patronymic']); ?>
                        </div>
                        <div class="student-details">
                            <span class="student-group">📚 <?php echo htmlspecialchars($student['group_name'] ?? 'Без группы'); ?></span>
                            <?php if ($student['note']): ?>
                                <span class="student-note">📝 <?php echo htmlspecialchars(mb_substr($student['note'], 0, 30)); ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="student-actions">
                        <button class="icon-btn btn-history" onclick="showHistory(<?php echo $student['id']; ?>)" title="История">📜</button>
                        <button class="icon-btn btn-edit" onclick="openEditModal(<?php echo htmlspecialchars(json_encode($student)); ?>)" title="Редактировать">✏️</button>
                        <button class="icon-btn btn-delete" onclick="confirmDelete(<?php echo $student['id']; ?>, '<?php echo htmlspecialchars($student['last_name'] . ' ' . $student['first_name']); ?>')" title="Удалить">🗑️</button>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    
    <button class="fab-button" onclick="openAddModal()">+</button>
    
    <!-- Модальное окно добавления/редактирования -->
    <div id="studentModal" class="modal-custom">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Добавить студента</h3>
                <button class="modal-close" onclick="closeModal()">×</button>
            </div>
            <div class="modal-body">
                <form id="studentForm" method="POST">
                    <input type="hidden" id="action" name="action" value="add">
                    <input type="hidden" id="student_id" name="student_id">
                    
                    <div class="form-group">
                        <label class="form-label">Фамилия *</label>
                        <input type="text" class="form-control" id="last_name" name="last_name" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Имя *</label>
                        <input type="text" class="form-control" id="first_name" name="first_name" required>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Отчество</label>
                        <input type="text" class="form-control" id="patronymic" name="patronymic">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Группа *</label>
                        <select class="form-select" id="group_id" name="group_id" required>
                            <option value="">Выберите группу</option>
                            <?php foreach ($groups as $group): ?>
                                <option value="<?php echo $group['id']; ?>"><?php echo htmlspecialchars($group['name']); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Примечание</label>
                        <textarea class="form-control" id="note" name="note" rows="2"></textarea>
                    </div>
                    
                    <button type="submit" class="btn-submit">Сохранить</button>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Модальное окно импорта CSV -->
    <div id="importModal" class="modal-custom">
        <div class="modal-content">
            <div class="modal-header">
                <h3>Импорт студентов из CSV</h3>
                <button class="modal-close" onclick="closeImportModal()">×</button>
            </div>
            <div class="modal-body">
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="import_csv">
                    
                    <div class="form-group">
                        <label class="form-label">Выберите CSV файл</label>
                        <input type="file" class="form-control" name="csv_file" accept=".csv" required>
                    </div>
                    
                    <button type="submit" class="btn-submit">📤 Импортировать</button>
                </form>
                
                <div class="csv-example">
                    <strong>📄 Пример CSV файла:</strong><br>
                    <code>
                        Фамилия,Имя,Отчество,Группа,Примечание<br>
                        Иванов,Иван,Иванович,Группа А,Отличник<br>
                        Петрова,Мария,Сергеевна,Группа Б,Староста
                    </code>
                    <div class="mt-2">
                        <button class="btn btn-sm btn-outline-primary mt-2" onclick="downloadExampleCSV()">⬇️ Скачать пример CSV</button>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Модальное окно истории -->
    <div id="historyModal" class="modal-custom">
        <div class="modal-content" style="max-width: 500px;">
            <div class="modal-header">
                <h3>История изменений</h3>
                <button class="modal-close" onclick="closeHistoryModal()">×</button>
            </div>
            <div class="modal-body" id="historyContent">
                <div class="text-center">Загрузка...</div>
            </div>
        </div>
    </div>
    
    <form id="deleteForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" id="delete_student_id" name="student_id">
    </form>
    
    <script>
        let selectedStudents = new Set();
        
        function setGroup(groupId) {
            document.getElementById('group_id').value = groupId;
            document.getElementById('filterForm').submit();
        }
        
        function openAddModal() {
            document.getElementById('modalTitle').textContent = 'Добавить студента';
            document.getElementById('action').value = 'add';
            document.getElementById('student_id').value = '';
            document.getElementById('last_name').value = '';
            document.getElementById('first_name').value = '';
            document.getElementById('patronymic').value = '';
            document.getElementById('group_id').value = '';
            document.getElementById('note').value = '';
            document.getElementById('studentModal').classList.add('active');
        }
        
        function openEditModal(student) {
            document.getElementById('modalTitle').textContent = 'Редактировать студента';
            document.getElementById('action').value = 'edit';
            document.getElementById('student_id').value = student.id;
            document.getElementById('last_name').value = student.last_name;
            document.getElementById('first_name').value = student.first_name;
            document.getElementById('patronymic').value = student.patronymic || '';
            document.getElementById('group_id').value = student.group_id;
            document.getElementById('note').value = student.note || '';
            document.getElementById('studentModal').classList.add('active');
        }
        
        function openImportModal() {
            document.getElementById('importModal').classList.add('active');
        }
        
        function closeModal() {
            document.getElementById('studentModal').classList.remove('active');
        }
        
        function closeImportModal() {
            document.getElementById('importModal').classList.remove('active');
        }
        
        function closeHistoryModal() {
            document.getElementById('historyModal').classList.remove('active');
        }
        
        function confirmDelete(id, name) {
            if (confirm(`Вы уверены, что хотите удалить студента "${name}"?\n\nЭто действие нельзя отменить.`)) {
                document.getElementById('delete_student_id').value = id;
                document.getElementById('deleteForm').submit();
            }
        }
        
        function massDelete() {
            const selectedIds = getSelectedIds();
            if (selectedIds.length === 0) {
                alert('Выберите студентов для удаления');
                return;
            }
            
            if (confirm(`Вы уверены, что хотите удалить ${selectedIds.length} студента(ов)?\n\nЭто действие нельзя отменить.`)) {
                const container = document.getElementById('selectedIdsContainer');
                container.innerHTML = '';
                selectedIds.forEach(id => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'student_ids[]';
                    input.value = id;
                    container.appendChild(input);
                });
                document.getElementById('massDeleteForm').submit();
            }
        }
        
        function toggleSelectAll() {
            const selectAll = document.getElementById('selectAllCheckbox');
            const checkboxes = document.querySelectorAll('.student-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = selectAll.checked;
                const card = checkbox.closest('.student-card');
                if (selectAll.checked) {
                    card.classList.add('selected');
                    selectedStudents.add(checkbox.dataset.id);
                } else {
                    card.classList.remove('selected');
                    selectedStudents.delete(checkbox.dataset.id);
                }
            });
            updateSelectedCount();
        }
        
        function updateSelectedCount() {
            const checkboxes = document.querySelectorAll('.student-checkbox');
            selectedStudents.clear();
            checkboxes.forEach(checkbox => {
                if (checkbox.checked) {
                    selectedStudents.add(checkbox.dataset.id);
                    checkbox.closest('.student-card').classList.add('selected');
                } else {
                    checkbox.closest('.student-card').classList.remove('selected');
                }
            });
            document.getElementById('selectedCount').textContent = `Выбрано: ${selectedStudents.size}`;
            
            const selectAll = document.getElementById('selectAllCheckbox');
            if (selectAll) {
                selectAll.checked = selectedStudents.size === checkboxes.length && checkboxes.length > 0;
            }
        }
        
        function getSelectedIds() {
            return Array.from(selectedStudents);
        }
        
        async function showHistory(studentId) {
            const modal = document.getElementById('historyModal');
            const content = document.getElementById('historyContent');
            content.innerHTML = '<div class="text-center">Загрузка...</div>';
            modal.classList.add('active');
            
            try {
                const response = await fetch(`get_student_history.php?id=${studentId}`);
                const data = await response.json();
                
                if (data.length === 0) {
                    content.innerHTML = '<div class="text-center text-muted">История изменений пуста</div>';
                    return;
                }
                
                let html = '';
                data.forEach(item => {
                    const actionText = {
                        'INSERT': '➕ Добавление',
                        'UPDATE': '✏️ Редактирование',
                        'DELETE': '🗑️ Удаление'
                    }[item.action] || item.action;
                    
                    html += `
                        <div class="history-item">
                            <div class="history-action">${actionText}</div>
                            <div class="history-date">${item.changed_at}</div>
                            <div class="small mt-1">
                                ФИО: ${item.last_name || ''} ${item.first_name || ''} ${item.patronymic || ''}<br>
                                Группа ID: ${item.group_id || '-'}<br>
                                Примечание: ${item.note || '-'}
                            </div>
                            <div class="small text-muted">Кто: ${item.changed_by}</div>
                        </div>
                    `;
                });
                content.innerHTML = html;
            } catch (error) {
                content.innerHTML = '<div class="text-center text-danger">Ошибка загрузки истории</div>';
            }
        }
        
        function downloadExampleCSV() {
            const csvContent = "Фамилия,Имя,Отчество,Группа,Примечание\nИванов,Иван,Иванович,Группа А,Отличник\nПетрова,Мария,Сергеевна,Группа Б,Староста\nСидоров,Петр,Алексеевич,Группа А,\nКузнецова,Анна,Владимировна,Группа В,Требует внимания";
            const blob = new Blob(["\uFEFF" + csvContent], { type: "text/csv;charset=utf-8;" });
            const link = document.createElement("a");
            const url = URL.createObjectURL(blob);
            link.href = url;
            link.setAttribute("download", "students_example.csv");
            document.body.appendChild(link);
            link.click();
            document.body.removeChild(link);
            URL.revokeObjectURL(url);
        }
        
        // Закрытие модальных окон по клику на фон
        document.getElementById('studentModal').addEventListener('click', function(e) {
            if (e.target === this) closeModal();
        });
        document.getElementById('importModal').addEventListener('click', function(e) {
            if (e.target === this) closeImportModal();
        });
        document.getElementById('historyModal').addEventListener('click', function(e) {
            if (e.target === this) closeHistoryModal();
        });
        
        // Автоскрытие алертов
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert-custom');
            alerts.forEach(alert => {
                setTimeout(() => alert.style.display = 'none', 3000);
            });
        }, 100);
    </script>
</body>
</html>