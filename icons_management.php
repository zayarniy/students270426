<?php
require_once 'db_config.php';

if (!isAuthenticated()) {
    header('Location: login.php');
    exit;
}

// Обработка добавления иконки
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add') {
        $code = trim($_POST['icon_code'] ?? '');
        $unicode_char = trim($_POST['unicode_char'] ?? '');
        $name = trim($_POST['icon_name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $color = trim($_POST['color'] ?? '#000000');
        $sort_order = intval($_POST['sort_order'] ?? 0);
        
        try {
            $stmt = $pdo->prepare("INSERT INTO icons (code, unicode_char, name, description, color, sort_order) VALUES (?, ?, ?, ?, ?, ?)");
            $stmt->execute([$code, $unicode_char, $name, $description, $color, $sort_order]);
            $success = "Иконка успешно добавлена!";
        } catch (PDOException $e) {
            $error = "Ошибка: " . $e->getMessage();
        }
    }
    
    // Обработка редактирования
    if ($_POST['action'] === 'edit') {
        $id = intval($_POST['icon_id']);
        $code = trim($_POST['icon_code'] ?? '');
        $unicode_char = trim($_POST['unicode_char'] ?? '');
        $name = trim($_POST['icon_name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $color = trim($_POST['color'] ?? '#000000');
        $sort_order = intval($_POST['sort_order'] ?? 0);
        
        try {
            $stmt = $pdo->prepare("UPDATE icons SET code = ?, unicode_char = ?, name = ?, description = ?, color = ?, sort_order = ? WHERE id = ?");
            $stmt->execute([$code, $unicode_char, $name, $description, $color, $sort_order, $id]);
            $success = "Иконка успешно обновлена!";
        } catch (PDOException $e) {
            $error = "Ошибка: " . $e->getMessage();
        }
    }
    
    // Обработка удаления
    if ($_POST['action'] === 'delete') {
        $id = intval($_POST['icon_id']);
        try {
            $stmt = $pdo->prepare("DELETE FROM icons WHERE id = ?");
            $stmt->execute([$id]);
            $success = "Иконка удалена!";
        } catch (PDOException $e) {
            $error = "Ошибка: " . $e->getMessage();
        }
    }
    
    // Обработка активации/деактивации
    if ($_POST['action'] === 'toggle_status') {
        $id = intval($_POST['icon_id']);
        $currentStatus = $_POST['current_status'] === 'true' ? 1 : 0;
        $newStatus = $currentStatus ? 0 : 1;
        try {
            $stmt = $pdo->prepare("UPDATE icons SET is_active = ? WHERE id = ?");
            $stmt->execute([$newStatus, $id]);
            $success = "Статус иконки обновлен!";
        } catch (PDOException $e) {
            $error = "Ошибка: " . $e->getMessage();
        }
    }
}

// Получение списка иконок
$icons = [];
try {
    $stmt = $pdo->query("SELECT * FROM icons ORDER BY sort_order ASC, id ASC");
    $icons = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Ошибка загрузки иконок: " . $e->getMessage();
}

// Получение статистики использования иконок
$stats = [];
try {
    $stmt = $pdo->query("
        SELECT icon_id, COUNT(*) as count 
        FROM student_icons_history 
        GROUP BY icon_id
    ");
    $stats = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
} catch (PDOException $e) {
    // Таблица может быть пустой
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=yes">
    <title>Управление иконками - Мои студенты</title>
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
            padding-bottom: 70px;
        }
        
        /* Header */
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
        
        /* Main container */
        .container-custom {
            max-width: 600px;
            margin: 0 auto;
            padding: 1rem;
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
        
        /* Карточка иконки */
        .icon-card {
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
        
        .icon-card:active {
            transform: scale(0.99);
        }
        
        .icon-display {
            width: 65px;
            height: 65px;
            background: linear-gradient(135deg, #f5f5f5 0%, #e8e8e8 100%);
            border-radius: 16px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 2.5rem;
            flex-shrink: 0;
            position: relative;
        }
        
        .icon-color-dot {
            position: absolute;
            bottom: 5px;
            right: 5px;
            width: 12px;
            height: 12px;
            border-radius: 6px;
            border: 2px solid white;
        }
        
        .icon-info {
            flex: 1;
        }
        
        .icon-name {
            font-weight: 600;
            font-size: 1rem;
            margin-bottom: 4px;
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        
        .icon-code {
            font-size: 0.7rem;
            color: #999;
            font-family: monospace;
        }
        
        .icon-description {
            font-size: 0.8rem;
            color: #666;
            margin-bottom: 6px;
        }
        
        .icon-stats {
            font-size: 0.7rem;
            color: #4CAF50;
            display: flex;
            align-items: center;
            gap: 4px;
        }
        
        .icon-actions {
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
            transition: all 0.2s;
            font-size: 1.1rem;
        }
        
        .icon-btn:active {
            transform: scale(0.9);
        }
        
        .btn-edit {
            color: #2196F3;
        }
        
        .btn-edit:hover {
            background: rgba(33,150,243,0.1);
        }
        
        .btn-delete {
            color: #F44336;
        }
        
        .btn-delete:hover {
            background: rgba(244,67,54,0.1);
        }
        
        .btn-status {
            color: #4CAF50;
        }
        
        .btn-status.inactive {
            color: #999;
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
        
        .form-control-color {
            height: 50px;
            padding: 5px;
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
            padding: 3rem 1rem;
            background: white;
            border-radius: 20px;
        }
        
        .empty-icon {
            font-size: 4rem;
            margin-bottom: 1rem;
        }
        
        /* Планшетная версия */
        @media (min-width: 768px) {
            .container-custom {
                max-width: 800px;
            }
            
            .icon-card {
                padding: 1.2rem;
            }
            
            .icon-display {
                width: 80px;
                height: 80px;
                font-size: 3rem;
            }
        }
        
        /* Индикатор загрузки */
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 2px solid #f3f3f3;
            border-top: 2px solid #667eea;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }
        
        @keyframes spin {
            0% { transform: rotate(0deg); }
            100% { transform: rotate(360deg); }
        }
        
        /* Кастомный скролл */
        ::-webkit-scrollbar {
            width: 6px;
        }
        
        ::-webkit-scrollbar-track {
            background: #f1f1f1;
        }
        
        ::-webkit-scrollbar-thumb {
            background: #888;
            border-radius: 3px;
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <h1>
                <span>🏆</span>
                Управление иконками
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
                }, 3000);
            </script>
        <?php endif; ?>
        
        <?php if (empty($icons)): ?>
            <div class="empty-state">
                <div class="empty-icon">🎨</div>
                <h4>Нет иконок</h4>
                <p class="text-muted">Добавьте первую иконку, нажав на кнопку +</p>
            </div>
        <?php else: ?>
            <?php foreach ($icons as $icon): ?>
                <div class="icon-card" data-icon-id="<?php echo $icon['id']; ?>">
                    <div class="icon-display">
                        <?php echo htmlspecialchars($icon['unicode_char']); ?>
                        <div class="icon-color-dot" style="background: <?php echo htmlspecialchars($icon['color']); ?>;"></div>
                    </div>
                    <div class="icon-info">
                        <div class="icon-name">
                            <?php echo htmlspecialchars($icon['name']); ?>
                            <span class="icon-code"><?php echo htmlspecialchars($icon['code']); ?></span>
                        </div>
                        <div class="icon-description">
                            <?php echo htmlspecialchars($icon['description'] ?: 'Нет описания'); ?>
                        </div>
                        <div class="icon-stats">
                            <span>📊</span>
                            Использований: <?php echo isset($stats[$icon['id']]) ? $stats[$icon['id']] : 0; ?>
                            <span style="margin-left: 8px;">🔢</span>
                            Порядок: <?php echo $icon['sort_order']; ?>
                        </div>
                    </div>
                    <div class="icon-actions">
                        <button class="icon-btn btn-status <?php echo $icon['is_active'] ? '' : 'inactive'; ?>" 
                                onclick="toggleStatus(<?php echo $icon['id']; ?>, <?php echo $icon['is_active'] ? 'true' : 'false'; ?>)"
                                title="<?php echo $icon['is_active'] ? 'Деактивировать' : 'Активировать'; ?>">
                            <?php echo $icon['is_active'] ? '✅' : '⛔'; ?>
                        </button>
                        <button class="icon-btn btn-edit" onclick="openEditModal(<?php echo htmlspecialchars(json_encode($icon)); ?>)" title="Редактировать">
                            ✏️
                        </button>
                        <button class="icon-btn btn-delete" onclick="confirmDelete(<?php echo $icon['id']; ?>, '<?php echo htmlspecialchars($icon['name']); ?>')" title="Удалить">
                            🗑️
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
    
    <!-- Кнопка добавления -->
    <button class="fab-button" onclick="openAddModal()">+</button>
    
    <!-- Модальное окно добавления/редактирования -->
    <div id="iconModal" class="modal-custom">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Добавить иконку</h3>
                <button class="modal-close" onclick="closeModal()">×</button>
            </div>
            <div class="modal-body">
                <form id="iconForm" method="POST">
                    <input type="hidden" id="action" name="action" value="add">
                    <input type="hidden" id="icon_id" name="icon_id" value="">
                    
                    <div class="form-group">
                        <label class="form-label">Код иконки (уникальный идентификатор) *</label>
                        <input type="text" class="form-control" id="icon_code" name="icon_code" required 
                               placeholder="например: excellent, good, warning">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Unicode символ *</label>
                        <input type="text" class="form-control" id="unicode_char" name="unicode_char" required 
                               placeholder="например: ⭐, 👍, ⚠️" maxlength="10">
                        <small class="text-muted">Можно использовать эмодзи или Unicode символы</small>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Название *</label>
                        <input type="text" class="form-control" id="icon_name" name="icon_name" required 
                               placeholder="например: Отличник, Хорошо, Внимание">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Описание</label>
                        <textarea class="form-control" id="description" name="description" rows="2" 
                                  placeholder="Что означает эта иконка?"></textarea>
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Цвет</label>
                        <input type="color" class="form-control form-control-color" id="color" name="color" value="#000000">
                    </div>
                    
                    <div class="form-group">
                        <label class="form-label">Порядок сортировки</label>
                        <input type="number" class="form-control" id="sort_order" name="sort_order" value="0">
                        <small class="text-muted">Меньше число - выше в списке</small>
                    </div>
                    
                    <button type="submit" class="btn-submit">Сохранить</button>
                </form>
            </div>
        </div>
    </div>
    
    <!-- Форма для удаления -->
    <form id="deleteForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" id="delete_icon_id" name="icon_id">
    </form>
    
    <!-- Форма для изменения статуса -->
    <form id="statusForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="toggle_status">
        <input type="hidden" id="status_icon_id" name="icon_id">
        <input type="hidden" id="current_status" name="current_status">
    </form>
    
    <script>
        // Открытие модального окна для добавления
        function openAddModal() {
            document.getElementById('modalTitle').textContent = 'Добавить иконку';
            document.getElementById('action').value = 'add';
            document.getElementById('icon_id').value = '';
            document.getElementById('icon_code').value = '';
            document.getElementById('unicode_char').value = '';
            document.getElementById('icon_name').value = '';
            document.getElementById('description').value = '';
            document.getElementById('color').value = '#000000';
            document.getElementById('sort_order').value = '0';
            document.getElementById('iconModal').classList.add('active');
        }
        
        // Открытие модального окна для редактирования
        function openEditModal(icon) {
            document.getElementById('modalTitle').textContent = 'Редактировать иконку';
            document.getElementById('action').value = 'edit';
            document.getElementById('icon_id').value = icon.id;
            document.getElementById('icon_code').value = icon.code;
            document.getElementById('unicode_char').value = icon.unicode_char;
            document.getElementById('icon_name').value = icon.name;
            document.getElementById('description').value = icon.description || '';
            document.getElementById('color').value = icon.color;
            document.getElementById('sort_order').value = icon.sort_order;
            document.getElementById('iconModal').classList.add('active');
        }
        
        // Закрытие модального окна
        function closeModal() {
            document.getElementById('iconModal').classList.remove('active');
        }
        
        // Подтверждение удаления
        function confirmDelete(id, name) {
            if (confirm(`Вы уверены, что хотите удалить иконку "${name}"?\n\nЭто действие нельзя отменить.`)) {
                document.getElementById('delete_icon_id').value = id;
                document.getElementById('deleteForm').submit();
            }
        }
        
        // Переключение статуса
        function toggleStatus(id, currentStatus) {
            const action = currentStatus ? 'деактивировать' : 'активировать';
            if (confirm(`Вы уверены, что хотите ${action} эту иконку?`)) {
                document.getElementById('status_icon_id').value = id;
                document.getElementById('current_status').value = currentStatus;
                document.getElementById('statusForm').submit();
            }
        }
        
        // Закрытие модального окна при клике на фон
        document.getElementById('iconModal').addEventListener('click', function(e) {
            if (e.target === this) {
                closeModal();
            }
        });
        
        // Предпросмотр Unicode символа при вводе
        const unicodeInput = document.getElementById('unicode_char');
        if (unicodeInput) {
            unicodeInput.addEventListener('input', function(e) {
                // Ограничение длины
                if (this.value.length > 10) {
                    this.value = this.value.slice(0, 10);
                }
            });
        }
        
        // Автоматическая генерация кода из названия (для добавления)
        const nameInput = document.getElementById('icon_name');
        const codeInput = document.getElementById('icon_code');
        
        if (nameInput && codeInput) {
            nameInput.addEventListener('input', function() {
                // Только если поле кода пустое и мы в режиме добавления
                if (document.getElementById('action').value === 'add' && !codeInput.value) {
                    let generatedCode = this.value
                        .toLowerCase()
                        .replace(/[^a-zа-яё0-9]/g, '_')
                        .replace(/_+/g, '_')
                        .replace(/^_|_$/g, '');
                    codeInput.value = generatedCode;
                }
            });
        }
        
        // Закрытие алертов по клику
        document.querySelectorAll('.alert-custom').forEach(alert => {
            alert.addEventListener('click', function() {
                this.style.display = 'none';
            });
        });
    </script>
</body>
</html>