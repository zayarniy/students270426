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
$icons = [];
try {
    $stmt = $pdo->query("SELECT * FROM icons WHERE is_active = 1 ORDER BY sort_order ASC, id ASC");
    $icons = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Ошибка загрузки иконок: " . $e->getMessage();
}

// Получение выбранной группы
$selectedGroup = isset($_GET['group_id']) ? intval($_GET['group_id']) : 0;
$sortBy = isset($_GET['sort']) ? $_GET['sort'] : 'last_name';

// Обработка AJAX запросов
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    header('Content-Type: application/json');
    
    $student_id = intval($_POST['student_id'] ?? 0);
    $icon_id = intval($_POST['icon_id'] ?? 0);
    
    if ($_POST['action'] === 'assign') {
        try {
            $stmt = $pdo->prepare("SELECT id FROM student_icons_history WHERE student_id = ? AND icon_id = ? AND event_id IS NULL");
            $stmt->execute([$student_id, $icon_id]);
            if (!$stmt->fetch()) {
                $stmt = $pdo->prepare("INSERT INTO student_icons_history (student_id, icon_id, assigned_by) VALUES (?, ?, ?)");
                $stmt->execute([$student_id, $icon_id, $_SESSION['user_name'] ?? 'Admin']);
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
            $stmt = $pdo->prepare("DELETE FROM student_icons_history WHERE student_id = ? AND icon_id = ? AND event_id IS NULL");
            $stmt->execute([$student_id, $icon_id]);
            echo json_encode(['success' => true, 'action' => 'removed']);
        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => $e->getMessage()]);
        }
        exit;
    }
}

// Получение студентов выбранной группы
$students = [];
if ($selectedGroup > 0) {
    $orderBy = $sortBy === 'first_name' ? 's.first_name' : 's.last_name';
    try {
        $stmt = $pdo->prepare("
            SELECT s.*, g.name as group_name 
            FROM students s 
            LEFT JOIN `groups` g ON s.group_id = g.id 
            WHERE s.group_id = ? 
            ORDER BY $orderBy ASC
        ");
        $stmt->execute([$selectedGroup]);
        $students = $stmt->fetchAll();
    } catch (PDOException $e) {
        $error = "Ошибка загрузки студентов: " . $e->getMessage();
    }
}

// Получение назначенных иконок
$assignedIcons = [];
if ($selectedGroup > 0 && !empty($students)) {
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
            $assignedIcons[$row['student_id']][] = $row;
        }
    } catch (PDOException $e) {
        // Игнорируем ошибки
    }
}

// AJAX получение иконок студента
if (isset($_GET['ajax']) && $_GET['ajax'] == 'get_icons' && isset($_GET['student_id'])) {
    header('Content-Type: application/json');
    $studentId = intval($_GET['student_id']);
    try {
        $stmt = $pdo->prepare("
            SELECT sih.icon_id, i.unicode_char, i.name, i.color 
            FROM student_icons_history sih
            JOIN icons i ON sih.icon_id = i.id
            WHERE sih.student_id = ? AND sih.event_id IS NULL
            ORDER BY i.sort_order ASC
        ");
        $stmt->execute([$studentId]);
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
    <title>Назначение иконок (список) - Мои студенты</title>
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
            max-width: 1200px;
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
        
        .view-switch {
            display: flex;
            gap: 10px;
        }
        
        .view-btn {
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            padding: 6px 15px;
            border-radius: 20px;
            text-decoration: none;
            font-size: 0.85rem;
            transition: all 0.3s;
        }
        
        .view-btn.active {
            background: rgba(255,255,255,0.4);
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
            max-width: 1200px;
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
        
        /* Сортировка */
        .sort-bar {
            background: white;
            border-radius: 16px;
            padding: 0.8rem 1rem;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .sort-label {
            font-size: 0.85rem;
            color: #666;
        }
        
        .sort-buttons {
            display: flex;
            gap: 8px;
        }
        
        .sort-btn {
            padding: 5px 12px;
            background: #f0f0f0;
            border: none;
            border-radius: 20px;
            font-size: 0.8rem;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .sort-btn.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }
        
        /* Таблица студентов */
        .students-table {
            background: white;
            border-radius: 16px;
            overflow-x: auto;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        
        table {
            width: 100%;
            border-collapse: collapse;
            min-width: 600px;
        }
        
        th {
            text-align: left;
            padding: 1rem;
            background: #f8f9fa;
            font-weight: 600;
            font-size: 0.85rem;
            border-bottom: 2px solid #e0e0e0;
        }
        
        td {
            padding: 1rem;
            border-bottom: 1px solid #f0f0f0;
            vertical-align: middle;
        }
        
        tr:hover {
            background: #f8f9fa;
        }
        
        .student-name-cell {
            font-weight: 500;
            min-width: 180px;
        }
        
        .student-name {
            font-size: 0.95rem;
        }
        
        .student-patronymic {
            font-size: 0.75rem;
            color: #888;
        }
        
        /* Назначенные иконки в таблице */
        .assigned-icons-list {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            align-items: center;
        }
        
        .assigned-icon-badge {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: #e8eaf6;
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 0.75rem;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .assigned-icon-badge:active {
            transform: scale(0.95);
        }
        
        .empty-icons-badge {
            color: #999;
            font-size: 0.75rem;
            font-style: italic;
        }
        
        /* Иконки действий */
        .action-icons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            min-width: 200px;
        }
        
        .action-icon {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            gap: 3px;
            background: #f8f9fa;
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            padding: 6px 10px;
            cursor: pointer;
            transition: all 0.2s;
            min-width: 55px;
        }
        
        .action-icon:active {
            transform: scale(0.95);
        }
        
        .action-icon.assigned {
            background: #e8eaf6;
            border-color: #667eea;
        }
        
        .icon-emoji-small {
            font-size: 1.2rem;
        }
        
        .icon-name-small {
            font-size: 0.6rem;
            color: #666;
        }
        
        .student-note-cell {
            max-width: 200px;
            font-size: 0.75rem;
            color: #888;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        /* Тосты */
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
        
        .updating-row {
            animation: pulse 0.5s ease;
        }
        
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.5; }
            100% { opacity: 1; }
        }
        
        @media (max-width: 768px) {
            .student-note-cell {
                display: none;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <h1>
                <span>📋</span>
                Назначение иконок
            </h1>
            <div style="display: flex; gap: 10px;">
                <div class="view-switch">
                    <a href="assign_icons.php<?php echo $selectedGroup ? '?group_id=' . $selectedGroup : ''; ?>" class="view-btn">📱 Сетка</a>
                    <a href="assign_icons_list.php" class="view-btn active">📋 Список</a>
                </div>
                <a href="index.php" class="back-btn">← Назад</a>
            </div>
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
        
        <?php if ($selectedGroup == 0): ?>
            <div class="empty-state">
                <div class="empty-icon">👥</div>
                <h5>Выберите группу</h5>
                <p class="text-muted">Выберите группу из списка выше, чтобы начать назначение иконок</p>
            </div>
        <?php elseif (empty($students)): ?>
            <div class="empty-state">
                <div class="empty-icon">👨‍🎓</div>
                <h5>Нет студентов</h5>
                <p class="text-muted">В выбранной группе нет студентов.</p>
                <a href="students_management.php?group_id=<?php echo $selectedGroup; ?>" class="btn btn-primary mt-3">Добавить студентов</a>
            </div>
        <?php else: ?>
            <!-- Панель сортировки -->
            <div class="sort-bar">
                <span class="sort-label">Сортировать по:</span>
                <div class="sort-buttons">
                    <button class="sort-btn <?php echo $sortBy == 'last_name' ? 'active' : ''; ?>" onclick="setSort('last_name')">Фамилии</button>
                    <button class="sort-btn <?php echo $sortBy == 'first_name' ? 'active' : ''; ?>" onclick="setSort('first_name')">Имени</button>
                </div>
            </div>
            
            <!-- Таблица студентов -->
            <div class="students-table">
                <table>
                    <thead>
                        <tr>
                            <th>Студент</th>
                            <th>Примечание</th>
                            <th>Назначенные иконки</th>
                            <th>Доступные иконки</th>
                        </tr>
                    </thead>
                    <tbody id="studentsTableBody">
                        <?php foreach ($students as $student): ?>
                            <tr id="student-row-<?php echo $student['id']; ?>" data-student-id="<?php echo $student['id']; ?>">
                                <td class="student-name-cell">
                                    <div class="student-name">
                                        <?php echo htmlspecialchars($student['last_name'] . ' ' . $student['first_name']); ?>
                                    </div>
                                    <?php if ($student['patronymic']): ?>
                                        <div class="student-patronymic"><?php echo htmlspecialchars($student['patronymic']); ?></div>
                                    <?php endif; ?>
                                    <small class="text-muted"><?php echo htmlspecialchars($student['group_name']); ?></small>
                                </td>
                                <td class="student-note-cell">
                                    <?php echo htmlspecialchars($student['note'] ?: '—'); ?>
                                </td>
                                <td class="assigned-icons-cell" id="assigned-cell-<?php echo $student['id']; ?>">
                                    <div class="assigned-icons-list">
                                        <div class="loading-placeholder">加载中...</div>
                                    </div>
                                </td>
                                <td class="action-icons-cell" id="actions-cell-<?php echo $student['id']; ?>">
                                    <div class="action-icons">
                                        <?php foreach ($icons as $icon): ?>
                                            <div class="action-icon" data-icon-id="<?php echo $icon['id']; ?>" 
                                                 onclick="toggleIcon(<?php echo $student['id']; ?>, <?php echo $icon['id']; ?>)">
                                                <span class="icon-emoji-small" style="color: <?php echo htmlspecialchars($icon['color']); ?>">
                                                    <?php echo htmlspecialchars($icon['unicode_char']); ?>
                                                </span>
                                                <span class="icon-name-small"><?php echo htmlspecialchars($icon['name']); ?></span>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
    
    <script>
        let studentIcons = {};
        let autoRefreshInterval = null;
        
        // Выбор группы
        function selectGroup(groupId) {
            window.location.href = `assign_icons_list.php?group_id=${groupId}&sort=<?php echo $sortBy; ?>`;
        }
        
        // Установка сортировки
        function setSort(sort) {
            window.location.href = `assign_icons_list.php?group_id=<?php echo $selectedGroup; ?>&sort=${sort}`;
        }
        
        // Загрузка иконок для студента
        async function loadStudentIcons(studentId) {
            try {
                const response = await fetch(`assign_icons_list.php?ajax=get_icons&student_id=${studentId}`);
                const icons = await response.json();
                studentIcons[studentId] = icons;
                updateAssignedIconsDisplay(studentId);
                updateActionsDisplay(studentId);
            } catch (error) {
                console.error('Error loading icons:', error);
            }
        }
        
        // Обновление отображения назначенных иконок
        function updateAssignedIconsDisplay(studentId) {
            const container = document.getElementById(`assigned-cell-${studentId}`);
            if (!container) return;
            
            const icons = studentIcons[studentId] || [];
            const iconsList = container.querySelector('.assigned-icons-list');
            
            if (icons.length === 0) {
                iconsList.innerHTML = '<span class="empty-icons-badge">Нет иконок</span>';
            } else {
                iconsList.innerHTML = icons.map(icon => `
                    <span class="assigned-icon-badge" onclick="event.stopPropagation(); removeIcon(${studentId}, ${icon.icon_id})">
                        <span style="color: ${icon.color}">${icon.unicode_char}</span>
                        ${icon.name}
                        <span style="color: #999;">×</span>
                    </span>
                `).join('');
            }
        }
        
        // Обновление отображения действий (подсветка назначенных иконок)
        function updateActionsDisplay(studentId) {
            const container = document.getElementById(`actions-cell-${studentId}`);
            if (!container) return;
            
            const assignedIconIds = (studentIcons[studentId] || []).map(i => i.icon_id);
            const actionIcons = container.querySelectorAll('.action-icon');
            
            actionIcons.forEach(icon => {
                const iconId = parseInt(icon.getAttribute('data-icon-id'));
                if (assignedIconIds.includes(iconId)) {
                    icon.classList.add('assigned');
                } else {
                    icon.classList.remove('assigned');
                }
            });
        }
        
        // Переключение иконки
        async function toggleIcon(studentId, iconId) {
            const isAssigned = (studentIcons[studentId] || []).some(i => i.icon_id === iconId);
            
            if (isAssigned) {
                await removeIcon(studentId, iconId);
            } else {
                await assignIcon(studentId, iconId);
            }
        }
        
        // Назначение иконки
        async function assignIcon(studentId, iconId) {
            try {
                const formData = new FormData();
                formData.append('action', 'assign');
                formData.append('student_id', studentId);
                formData.append('icon_id', iconId);
                
                const response = await fetch('assign_icons_list.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    await loadStudentIcons(studentId);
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
        async function removeIcon(studentId, iconId) {
            try {
                const formData = new FormData();
                formData.append('action', 'remove');
                formData.append('student_id', studentId);
                formData.append('icon_id', iconId);
                
                const response = await fetch('assign_icons_list.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    await loadStudentIcons(studentId);
                    showToast('✓ Иконка удалена');
                } else {
                    showToast(result.message || 'Ошибка при удалении', true);
                }
            } catch (error) {
                console.error('Error:', error);
                showToast('Ошибка сети', true);
            }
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
        
        // Загрузка всех студентов
        async function loadAllStudents() {
            const rows = document.querySelectorAll('#studentsTableBody tr');
            for (const row of rows) {
                const studentId = parseInt(row.getAttribute('data-student-id'));
                if (studentId) {
                    await loadStudentIcons(studentId);
                }
            }
        }
        
        // Автоматическое обновление
        function startAutoRefresh() {
            if (autoRefreshInterval) clearInterval(autoRefreshInterval);
            autoRefreshInterval = setInterval(async () => {
                const rows = document.querySelectorAll('#studentsTableBody tr');
                for (const row of rows) {
                    const studentId = parseInt(row.getAttribute('data-student-id'));
                    if (studentId) {
                        row.classList.add('updating-row');
                        await loadStudentIcons(studentId);
                        setTimeout(() => row.classList.remove('updating-row'), 300);
                    }
                }
            }, 10000);
        }
        
        // Инициализация
        document.addEventListener('DOMContentLoaded', async function() {
            await loadAllStudents();
            startAutoRefresh();
        });
        
        // Остановка автообновления
        window.addEventListener('beforeunload', function() {
            if (autoRefreshInterval) clearInterval(autoRefreshInterval);
        });
    </script>
</body>
</html>