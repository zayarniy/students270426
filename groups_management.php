<?php
require_once 'db_config.php';

if (!isAuthenticated()) {
    header('Location: login.php');
    exit;
}

// Обработка добавления группы
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add') {
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        
        if ($name) {
            try {
                $stmt = $pdo->prepare("INSERT INTO `groups` (name, description) VALUES (?, ?)");
                $stmt->execute([$name, $description]);
                $success = "Группа успешно добавлена!";
            } catch (PDOException $e) {
                if ($e->getCode() == 23000) {
                    $error = "Группа с таким названием уже существует!";
                } else {
                    $error = "Ошибка: " . $e->getMessage();
                }
            }
        } else {
            $error = "Введите название группы!";
        }
    }
    
    // Обработка редактирования
    if ($_POST['action'] === 'edit') {
        $id = intval($_POST['group_id']);
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        
        if ($name && $id > 0) {
            try {
                $stmt = $pdo->prepare("UPDATE `groups` SET name = ?, description = ? WHERE id = ?");
                $stmt->execute([$name, $description, $id]);
                $success = "Группа успешно обновлена!";
            } catch (PDOException $e) {
                if ($e->getCode() == 23000) {
                    $error = "Группа с таким названием уже существует!";
                } else {
                    $error = "Ошибка: " . $e->getMessage();
                }
            }
        } else {
            $error = "Введите название группы!";
        }
    }
    
    // Обработка удаления
    if ($_POST['action'] === 'delete') {
        $id = intval($_POST['group_id']);
        
        // Проверяем, есть ли студенты в группе
        try {
            $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM students WHERE group_id = ?");
            $stmt->execute([$id]);
            $studentCount = $stmt->fetch()['count'];
            
            if ($studentCount > 0) {
                $error = "Невозможно удалить группу, в которой есть студенты! Сначала переместите или удалите студентов.";
            } else {
                // Проверяем события
                $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM calendar_events WHERE group_id = ?");
                $stmt->execute([$id]);
                $eventsCount = $stmt->fetch()['count'];
                
                if ($eventsCount > 0) {
                    $error = "Невозможно удалить группу, для которой созданы события!";
                } else {
                    $stmt = $pdo->prepare("DELETE FROM `groups` WHERE id = ?");
                    $stmt->execute([$id]);
                    $success = "Группа удалена!";
                }
            }
        } catch (PDOException $e) {
            $error = "Ошибка: " . $e->getMessage();
        }
    }
}

// Получение списка групп со статистикой
$groups = [];
try {
    $stmt = $pdo->query("
        SELECT g.*, 
               COUNT(DISTINCT s.id) as students_count,
               COUNT(DISTINCT ce.id) as events_count
        FROM `groups` g
        LEFT JOIN students s ON s.group_id = g.id
        LEFT JOIN calendar_events ce ON ce.group_id = g.id
        GROUP BY g.id
        ORDER BY g.name
    ");
    $groups = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Ошибка загрузки групп: " . $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=yes">
    <title>Управление группами - Мои студенты</title>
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
            transition: all 0.3s;
        }
        
        .back-btn:hover {
            background: rgba(255,255,255,0.3);
            color: white;
        }
        
        .container-custom {
            max-width: 600px;
            margin: 0 auto;
            padding: 1rem;
        }
        
        /* Статистика */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 0.75rem;
            margin-bottom: 1.5rem;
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
        
        /* Карточка группы */
        .group-card {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            margin-bottom: 0.75rem;
            transition: all 0.3s;
            border: 1px solid #e0e0e0;
            position: relative;
            overflow: hidden;
        }
        
        .group-card:active {
            transform: scale(0.99);
        }
        
        .group-header {
            display: flex;
            align-items: center;
            justify-content: space-between;
            margin-bottom: 10px;
        }
        
        .group-name {
            font-weight: 600;
            font-size: 1.1rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .group-icon {
            font-size: 1.3rem;
        }
        
        .group-description {
            font-size: 0.85rem;
            color: #666;
            margin-bottom: 12px;
            line-height: 1.4;
        }
        
        .group-stats {
            display: flex;
            gap: 16px;
            margin-bottom: 12px;
            font-size: 0.8rem;
        }
        
        .stat-item {
            display: flex;
            align-items: center;
            gap: 5px;
            color: #666;
        }
        
        .stat-value {
            font-weight: 600;
            color: #333;
        }
        
        .group-actions {
            display: flex;
            gap: 8px;
            justify-content: flex-end;
            border-top: 1px solid #f0f0f0;
            padding-top: 10px;
        }
        
        .action-btn {
            background: none;
            border: none;
            padding: 6px 12px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 0.85rem;
            display: inline-flex;
            align-items: center;
            gap: 5px;
            transition: all 0.2s;
        }
        
        .action-btn:active {
            transform: scale(0.95);
        }
        
        .btn-edit {
            background: #e3f2fd;
            color: #1976d2;
        }
        
        .btn-delete {
            background: #ffebee;
            color: #f44336;
        }
        
        .btn-view {
            background: #e8f5e9;
            color: #4caf50;
        }
        
        /* Кнопка добавления */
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
            transition: all 0.3s;
            z-index: 1000;
        }
        
        .fab-button:active {
            transform: scale(0.95);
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
            border-radius: 24px 24px 0 0;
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
            padding: 0;
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 15px;
        }
        
        .modal-close:active {
            background: #f0f0f0;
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
        
        .form-control {
            width: 100%;
            padding: 10px 12px;
            border: 1px solid #ddd;
            border-radius: 12px;
            font-size: 1rem;
            transition: all 0.3s;
        }
        
        .form-control:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }
        
        textarea.form-control {
            resize: vertical;
            min-height: 80px;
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
            transition: all 0.3s;
        }
        
        .btn-submit:active {
            transform: scale(0.98);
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
        
        /* Пустое состояние */
        .empty-state {
            text-align: center;
            padding: 3rem 1.5rem;
            background: white;
            border-radius: 20px;
        }
        
        .empty-icon {
            font-size: 4rem;
            margin-bottom: 1rem;
        }
        
        /* Подсказка */
        .info-tip {
            background: #e8eaf6;
            border-radius: 12px;
            padding: 12px;
            margin-bottom: 1rem;
            font-size: 0.85rem;
            color: #667eea;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        @media (min-width: 768px) {
            .container-custom {
                max-width: 800px;
            }
            
            .stats-grid {
                grid-template-columns: repeat(4, 1fr);
            }
            
            .group-card {
                padding: 1.2rem;
            }
        }
        
        /* Анимации */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .group-card {
            animation: fadeIn 0.3s ease;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <h1>
                <span>📚</span>
                Управление группами
            </h1>
            <a href="index.php" class="back-btn">← Назад</a>
        </div>
    </div>
    
    <div class="container-custom">
        <?php if (isset($success)): ?>
            <div class="alert alert-success alert-custom" id="successAlert">
                <?php echo htmlspecialchars($success); ?>
            </div>
            <script>
                setTimeout(() => {
                    const alert = document.getElementById('successAlert');
                    if (alert) alert.style.display = 'none';
                }, 3000);
            </script>
        <?php endif; ?>
        
        <?php if (isset($error)): ?>
            <div class="alert alert-danger alert-custom" id="errorAlert">
                <?php echo htmlspecialchars($error); ?>
            </div>
            <script>
                setTimeout(() => {
                    const alert = document.getElementById('errorAlert');
                    if (alert) alert.style.display = 'none';
                }, 5000);
            </script>
        <?php endif; ?>
        
        <!-- Статистика -->
        <?php 
        $totalStudents = array_sum(array_column($groups, 'students_count'));
        $totalEvents = array_sum(array_column($groups, 'events_count'));
        $totalGroups = count($groups);
        ?>
        
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?php echo $totalGroups; ?></div>
                <div class="stat-label">Всего групп</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $totalStudents; ?></div>
                <div class="stat-label">Студентов</div>
            </div>
            <div class="stat-card">
                <div class="stat-number"><?php echo $totalEvents; ?></div>
                <div class="stat-label">Событий</div>
            </div>
            <div class="stat-card">
                <div class="stat-number">📊</div>
                <div class="stat-label">Активных</div>
            </div>
        </div>
        
        <!-- Информационная подсказка -->
        <div class="info-tip">
            <span>💡</span>
            <span>Группы используются для организации студентов и назначения событий. Удалить можно только пустую группу.</span>
        </div>
        
        <!-- Список групп -->
        <?php if (empty($groups)): ?>
            <div class="empty-state">
                <div class="empty-icon">👥</div>
                <h4>Нет групп</h4>
                <p class="text-muted">Создайте первую группу, нажав на кнопку +</p>
            </div>
        <?php else: ?>
            <?php foreach ($groups as $group): ?>
                <div class="group-card">
                    <div class="group-header">
                        <div class="group-name">
                            <span class="group-icon">👥</span>
                            <?php echo htmlspecialchars($group['name']); ?>
                        </div>
                    </div>
                    
                    <?php if ($group['description']): ?>
                        <div class="group-description">
                            <?php echo htmlspecialchars($group['description']); ?>
                        </div>
                    <?php endif; ?>
                    
                    <div class="group-stats">
                        <div class="stat-item">
                            <span>👨‍🎓</span>
                            <span class="stat-value"><?php echo $group['students_count']; ?></span>
                            <span>студентов</span>
                        </div>
                        <div class="stat-item">
                            <span>📅</span>
                            <span class="stat-value"><?php echo $group['events_count']; ?></span>
                            <span>событий</span>
                        </div>
                    </div>
                    
                    <div class="group-actions">
                        <button class="action-btn btn-view" onclick="viewGroup(<?php echo $group['id']; ?>)">
                            👁️ Просмотр
                        </button>
                        <button class="action-btn btn-edit" onclick="openEditModal(<?php echo htmlspecialchars(json_encode($group)); ?>)">
                            ✏️ Редактировать
                        </button>
                        <button class="action-btn btn-delete" onclick="confirmDelete(<?php echo $group['id']; ?>, '<?php echo htmlspecialchars($group['name']); ?>', <?php echo $group['students_count']; ?>)">
                            🗑️ Удалить
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    
    <!-- Кнопка добавления -->
    <button class="fab-button" onclick="openAddModal()">+</button>
    
    <!-- Модальное окно добавления/редактирования -->
    <div id="groupModal" class="modal-custom">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Добавить группу</h3>
                <button class="modal-close" onclick="closeModal()">×</button>
            </div>
            <div class="modal-body">
                <form id="groupForm" method="POST">
                    <input type="hidden" id="action" name="action" value="add">
                    <input type="hidden" id="group_id" name="group_id">
                    
                    <div class="form-group">
                        <label class="form-label">Название группы *</label>
                        <input type="text" class="form-control" id="name" name="name" required 
                               placeholder="Например: Группа А, ПМ-01, 1 курс">
                        <small class="text-muted">Уникальное название группы</small>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Описание</label>
                        <textarea class="form-control" id="description" name="description" 
                                  placeholder="Дополнительная информация о группе..."></textarea>
                    </div>
                    
                    <button type="submit" class="btn-submit">Сохранить</button>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Форма для удаления -->
    <form id="deleteForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" id="delete_group_id" name="group_id">
    </form>
    
    <script>
        function openAddModal() {
            document.getElementById('modalTitle').textContent = 'Добавить группу';
            document.getElementById('action').value = 'add';
            document.getElementById('group_id').value = '';
            document.getElementById('name').value = '';
            document.getElementById('description').value = '';
            document.getElementById('groupModal').classList.add('active');
        }
        
        function openEditModal(group) {
            document.getElementById('modalTitle').textContent = 'Редактировать группу';
            document.getElementById('action').value = 'edit';
            document.getElementById('group_id').value = group.id;
            document.getElementById('name').value = group.name;
            document.getElementById('description').value = group.description || '';
            document.getElementById('groupModal').classList.add('active');
        }
        
        function closeModal() {
            document.getElementById('groupModal').classList.remove('active');
        }
        
        function confirmDelete(id, name, studentCount) {
            let message = `Вы уверены, что хотите удалить группу "${name}"?`;
            
            if (studentCount > 0) {
                message = `Группа "${name}" содержит ${studentCount} студента(ов).\n\nУдалить можно только пустую группу.\nСначала переместите или удалите студентов.`;
                alert(message);
                return;
            }
            
            if (confirm(message + '\n\nЭто действие нельзя отменить.')) {
                document.getElementById('delete_group_id').value = id;
                document.getElementById('deleteForm').submit();
            }
        }
        
        function viewGroup(groupId) {
            // Переход к просмотру студентов группы
            window.location.href = `students_management.php?group_id=${groupId}`;
        }
        
        // Закрытие модального окна при клике на фон
        document.getElementById('groupModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });
        
        // Автофокус на поле ввода при открытии
        const observer = new MutationObserver(function(mutations) {
            mutations.forEach(function(mutation) {
                if (mutation.attributeName === 'class') {
                    const modal = document.getElementById('groupModal');
                    if (modal.classList.contains('active')) {
                        document.getElementById('name').focus();
                    }
                }
            });
        });
        
        observer.observe(document.getElementById('groupModal'), { attributes: true });
        
        // Валидация формы перед отправкой
        document.getElementById('groupForm').addEventListener('submit', function(e) {
            const nameInput = document.getElementById('name');
            if (!nameInput.value.trim()) {
                e.preventDefault();
                alert('Введите название группы');
                nameInput.focus();
            }
        });
        
        // Автоскрытие алертов по клику
        document.querySelectorAll('.alert-custom').forEach(alert => {
            alert.addEventListener('click', function() {
                this.style.display = 'none';
            });
        });
        
        // Горячие клавиши
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                closeModal();
            }
            if (e.ctrlKey && e.key === 'n') {
                e.preventDefault();
                openAddModal();
            }
        });
    </script>
</body>
</html>