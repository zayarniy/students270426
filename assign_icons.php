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

// Обработка назначения и удаления иконок (AJAX)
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

// Получение назначенных иконок для каждого студента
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

// Для AJAX запроса получения иконок студента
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
    <title>Назначение иконок (сетка) - Мои студенты</title>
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
        
        /* Сетка студентов */
        .students-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
            gap: 16px;
        }
        
        .student-card {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            transition: all 0.3s;
        }
        
        .student-header {
            padding: 1rem;
            background: linear-gradient(135deg, #f8f9fa 0%, #e9ecef 100%);
            border-bottom: 1px solid #e0e0e0;
        }
        
        .student-name {
            font-weight: 600;
            font-size: 1rem;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 8px;
        }
        
        .student-group {
            font-size: 0.7rem;
            color: #667eea;
            background: rgba(102,126,234,0.1);
            padding: 4px 10px;
            border-radius: 15px;
        }
        
        .student-note {
            font-size: 0.75rem;
            color: #888;
            margin-top: 6px;
        }
        
        /* Назначенные иконки */
        .assigned-icons {
            padding: 12px;
            background: #f8f9fa;
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            border-bottom: 1px solid #e0e0e0;
            min-height: 70px;
        }
        
        .assigned-icon {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: white;
            padding: 5px 10px;
            border-radius: 25px;
            font-size: 0.8rem;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            cursor: pointer;
            transition: all 0.2s;
            border: 1px solid #e0e0e0;
        }
        
        .assigned-icon:active {
            transform: scale(0.95);
        }
        
        .remove-icon {
            color: #999;
            font-size: 0.8rem;
            margin-left: 3px;
        }
        
        .empty-icons {
            color: #999;
            font-size: 0.75rem;
            font-style: italic;
        }
        
        /* Сетка иконок */
        .icons-grid {
            padding: 12px;
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(65px, 1fr));
            gap: 8px;
        }
        
        .icon-item {
            background: #f8f9fa;
            border: 1px solid #e0e0e0;
            border-radius: 12px;
            padding: 8px 5px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
        }
        
        .icon-item:active {
            transform: scale(0.95);
        }
        
        .icon-item.assigned {
            background: #e8eaf6;
            border-color: #667eea;
        }
        
        .icon-emoji {
            font-size: 1.5rem;
            display: block;
        }
        
        .icon-name {
            font-size: 0.65rem;
            color: #666;
            margin-top: 5px;
            display: block;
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
        
        /* Анимация обновления */
        @keyframes pulse {
            0% { opacity: 1; }
            50% { opacity: 0.5; }
            100% { opacity: 1; }
        }
        
        .updating {
            animation: pulse 0.5s ease;
        }
        
        @media (max-width: 768px) {
            .students-grid {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <h1>
                <span>🏆</span>
                Назначение иконок
            </h1>
            <div style="display: flex; gap: 10px;">
                <div class="view-switch">
                    <a href="assign_icons.php" class="view-btn active">📱 Сетка</a>
                    <a href="assign_icons_list.php<?php echo $selectedGroup ? '?group_id=' . $selectedGroup : ''; ?>" class="view-btn">📋 Список</a>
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
            <div class="students-grid" id="studentsGrid">
                <?php foreach ($students as $student): ?>
                    <div class="student-card" data-student-id="<?php echo $student['id']; ?>" id="student-<?php echo $student['id']; ?>">
                        <div class="student-header">
                            <div class="student-name">
                                <span><?php echo htmlspecialchars($student['last_name'] . ' ' . $student['first_name']); ?></span>
                                <span class="student-group"><?php echo htmlspecialchars($student['group_name']); ?></span>
                            </div>
                            <?php if ($student['patronymic']): ?>
                                <div class="student-note"><?php echo htmlspecialchars($student['patronymic']); ?></div>
                            <?php endif; ?>
                            <?php if ($student['note']): ?>
                                <div class="student-note">📝 <?php echo htmlspecialchars(mb_substr($student['note'], 0, 50)); ?></div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="assigned-icons" id="assigned-<?php echo $student['id']; ?>">
                            <div class="loading-placeholder" style="text-align: center; width: 100%;">加载中...</div>
                        </div>
                        
                        <div class="icons-grid" id="icons-grid-<?php echo $student['id']; ?>">
                            <?php foreach ($icons as $icon): ?>
                                <div class="icon-item" data-icon-id="<?php echo $icon['id']; ?>" 
                                     onclick="toggleIcon(<?php echo $student['id']; ?>, <?php echo $icon['id']; ?>)">
                                    <span class="icon-emoji" style="color: <?php echo htmlspecialchars($icon['color']); ?>">
                                        <?php echo htmlspecialchars($icon['unicode_char']); ?>
                                    </span>
                                    <span class="icon-name"><?php echo htmlspecialchars($icon['name']); ?></span>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <script>
        // Хранилище назначенных иконок для каждого студента
        let studentIcons = {};
        
        // Загрузка иконок для студента
        async function loadStudentIcons(studentId) {
            try {
                const response = await fetch(`assign_icons.php?ajax=get_icons&student_id=${studentId}`);
                const icons = await response.json();
                studentIcons[studentId] = icons;
                
                // Обновляем отображение
                updateAssignedIconsDisplay(studentId);
                updateIconsGridDisplay(studentId);
            } catch (error) {
                console.error('Error loading icons:', error);
            }
        }
        
        // Обновление отображения назначенных иконок
        function updateAssignedIconsDisplay(studentId) {
            const container = document.getElementById(`assigned-${studentId}`);
            if (!container) return;
            
            const icons = studentIcons[studentId] || [];
            
            if (icons.length === 0) {
                container.innerHTML = '<span class="empty-icons">Нет назначенных иконок</span>';
            } else {
                container.innerHTML = icons.map(icon => `
                    <span class="assigned-icon" onclick="event.stopPropagation(); removeIcon(${studentId}, ${icon.icon_id})">
                        <span style="color: ${icon.color}">${icon.unicode_char}</span>
                        <span>${icon.name}</span>
                        <span class="remove-icon">×</span>
                    </span>
                `).join('');
            }
        }
        
        // Обновление сетки иконок (подсветка назначенных)
        function updateIconsGridDisplay(studentId) {
            const grid = document.getElementById(`icons-grid-${studentId}`);
            if (!grid) return;
            
            const assignedIconIds = (studentIcons[studentId] || []).map(i => i.icon_id);
            const iconItems = grid.querySelectorAll('.icon-item');
            
            iconItems.forEach(item => {
                const iconId = parseInt(item.getAttribute('data-icon-id'));
                if (assignedIconIds.includes(iconId)) {
                    item.classList.add('assigned');
                } else {
                    item.classList.remove('assigned');
                }
            });
        }
        
        // Переключение иконки (назначить/удалить)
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
                
                const response = await fetch('assign_icons.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    // Обновляем данные студента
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
                
                const response = await fetch('assign_icons.php', {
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
        
        // Выбор группы
        function selectGroup(groupId) {
            window.location.href = `assign_icons.php?group_id=${groupId}`;
        }
        
        // Загрузка всех студентов
        async function loadAllStudents() {
            const studentCards = document.querySelectorAll('.student-card');
            const promises = [];
            studentCards.forEach(card => {
                const studentId = parseInt(card.getAttribute('data-student-id'));
                if (studentId) {
                    promises.push(loadStudentIcons(studentId));
                }
            });
            await Promise.all(promises);
        }
        
        // Автоматическое обновление (каждые 10 секунд)
        let autoRefreshInterval = null;
        
        function startAutoRefresh() {
            if (autoRefreshInterval) clearInterval(autoRefreshInterval);
            autoRefreshInterval = setInterval(() => {
                refreshAllData();
            }, 10000);
        }
        
        async function refreshAllData() {
            const studentCards = document.querySelectorAll('.student-card');
            for (const card of studentCards) {
                const studentId = parseInt(card.getAttribute('data-student-id'));
                if (studentId) {
                    card.classList.add('updating');
                    await loadStudentIcons(studentId);
                    setTimeout(() => card.classList.remove('updating'), 300);
                }
            }
        }
        
        // Инициализация
        document.addEventListener('DOMContentLoaded', async function() {
            await loadAllStudents();
            startAutoRefresh();
        });
        
        // Остановка автообновления при уходе со страницы
        window.addEventListener('beforeunload', function() {
            if (autoRefreshInterval) clearInterval(autoRefreshInterval);
        });
    </script>
</body>
</html>