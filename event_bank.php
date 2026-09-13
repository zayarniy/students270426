<?php
require_once 'db_config.php';

if (!isAuthenticated()) {
    header('Location: login.php');
    exit;
}

// ============ ОБРАБОТКА ДЕЙСТВИЙ ============
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    // Добавление
    if ($_POST['action'] === 'add') {
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $duration = intval($_POST['duration'] ?? 60);
        $color = trim($_POST['color'] ?? '#667eea');
        $sort_order = intval($_POST['sort_order'] ?? 0);

        if ($title) {
            try {
                $stmt = $pdo->prepare("INSERT INTO event_bank (title, description, duration, color, sort_order) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$title, $description, $duration, $color, $sort_order]);
                $success = "Событие добавлено в банк!";
            } catch (PDOException $e) {
                $error = "Ошибка: " . $e->getMessage();
            }
        } else {
            $error = "Введите название события!";
        }
    }

    // Редактирование
    if ($_POST['action'] === 'edit') {
        $id = intval($_POST['event_id']);
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $duration = intval($_POST['duration'] ?? 60);
        $color = trim($_POST['color'] ?? '#667eea');
        $sort_order = intval($_POST['sort_order'] ?? 0);

        if ($title && $id > 0) {
            try {
                $stmt = $pdo->prepare("UPDATE event_bank SET title = ?, description = ?, duration = ?, color = ?, sort_order = ? WHERE id = ?");
                $stmt->execute([$title, $description, $duration, $color, $sort_order, $id]);
                $success = "Событие обновлено!";
            } catch (PDOException $e) {
                $error = "Ошибка: " . $e->getMessage();
            }
        } else {
            $error = "Введите название события!";
        }
    }

    // Удаление
    if ($_POST['action'] === 'delete') {
        $id = intval($_POST['event_id']);
        try {
            $stmt = $pdo->prepare("DELETE FROM event_bank WHERE id = ?");
            $stmt->execute([$id]);
            $success = "Событие удалено из банка!";
        } catch (PDOException $e) {
            $error = "Ошибка: " . $e->getMessage();
        }
    }

    // Массовое удаление
    if ($_POST['action'] === 'mass_delete') {
        $ids = $_POST['event_ids'] ?? [];
        if (!empty($ids)) {
            $placeholders = implode(',', array_fill(0, count($ids), '?'));
            try {
                $stmt = $pdo->prepare("DELETE FROM event_bank WHERE id IN ($placeholders)");
                $stmt->execute($ids);
                $success = "Удалено событий: " . count($ids);
            } catch (PDOException $e) {
                $error = "Ошибка: " . $e->getMessage();
            }
        } else {
            $error = "Не выбраны события для удаления";
        }
    }

    // Переключение активности
    if ($_POST['action'] === 'toggle_active') {
        $id = intval($_POST['event_id']);
        try {
            $stmt = $pdo->prepare("UPDATE event_bank SET is_active = NOT is_active WHERE id = ?");
            $stmt->execute([$id]);
            $success = "Статус изменён!";
        } catch (PDOException $e) {
            $error = "Ошибка: " . $e->getMessage();
        }
    }
}

// ============ ПОЛУЧЕНИЕ СПИСКА СОБЫТИЙ ============
$bankEvents = [];
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filterActive = isset($_GET['filter_active']) ? $_GET['filter_active'] : 'all';

try {
    $sql = "SELECT * FROM event_bank WHERE 1=1";
    $params = [];

    if ($search) {
        $sql .= " AND (title LIKE ? OR description LIKE ?)";
        $likeSearch = "%$search%";
        $params[] = $likeSearch;
        $params[] = $likeSearch;
    }

    if ($filterActive === 'active') {
        $sql .= " AND is_active = 1";
    } elseif ($filterActive === 'inactive') {
        $sql .= " AND is_active = 0";
    }

    $sql .= " ORDER BY sort_order ASC, title ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $bankEvents = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Ошибка загрузки банка событий: " . $e->getMessage();
}

// Статистика
$stats = ['total' => 0, 'active' => 0, 'inactive' => 0];
try {
    $stmt = $pdo->query("SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN is_active = 1 THEN 1 ELSE 0 END) as active,
        SUM(CASE WHEN is_active = 0 THEN 1 ELSE 0 END) as inactive
        FROM event_bank");
    $stats = $stmt->fetch();
} catch (PDOException $e) {
    // Игнорируем
}
?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=yes">
    <title>Банк событий - Мои студенты</title>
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
            max-width: 800px;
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
            background: rgba(255, 255, 255, 0.3);
            color: white;
        }

        .container-custom {
            max-width: 800px;
            margin: 0 auto;
            padding: 1rem;
        }

        /* Статистика */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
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

        .stat-number {
            font-size: 1.5rem;
            font-weight: bold;
            color: #667eea;
        }

        .stat-label {
            font-size: 0.7rem;
            color: #666;
            margin-top: 5px;
        }

        /* Панель фильтров */
        .filters-panel {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
        }

        .search-box {
            display: flex;
            gap: 8px;
            margin-bottom: 12px;
        }

        .search-input {
            flex: 1;
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 10px;
            font-size: 0.9rem;
        }

        .filter-buttons {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .filter-btn {
            padding: 6px 14px;
            background: #f0f0f0;
            border: none;
            border-radius: 20px;
            font-size: 0.8rem;
            cursor: pointer;
            transition: all 0.2s;
        }

        .filter-btn.active {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
        }

        /* Панель действий */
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
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 5px;
        }

        .btn-add {
            background: linear-gradient(135deg, #4caf50 0%, #388e3c 100%);
            color: white;
        }

        .btn-mass-delete {
            background: #F44336;
            color: white;
        }

        .action-btn:active {
            transform: scale(0.98);
        }

        /* Карточка события */
        .event-card {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            margin-bottom: 0.75rem;
            transition: all 0.3s;
            border-left: 4px solid #667eea;
            position: relative;
        }

        .event-card.inactive {
            opacity: 0.6;
            border-left-color: #999;
        }

        .event-card.selected {
            background: #e8eaf6;
            border-left-color: #764ba2;
        }

        .event-header {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            margin-bottom: 8px;
        }

        .event-checkbox {
            margin-top: 4px;
            cursor: pointer;
        }

        .event-color-indicator {
            width: 14px;
            height: 14px;
            border-radius: 50%;
            flex-shrink: 0;
            margin-top: 5px;
            border: 2px solid white;
            box-shadow: 0 0 0 1px #ddd;
        }

        .event-title {
            font-weight: 600;
            font-size: 1rem;
            flex: 1;
        }

        .event-badge {
            background: #667eea;
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.7rem;
            white-space: nowrap;
        }

        .event-badge-inactive {
            background: #999;
        }

        .event-datetime {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 8px;
            font-size: 0.85rem;
            color: #666;
        }

        .event-meta {
            display: flex;
            align-items: center;
            gap: 5px;
        }

        .event-description {
            font-size: 0.8rem;
            color: #888;
            margin-top: 8px;
            padding-top: 8px;
            border-top: 1px solid #f0f0f0;
        }

        .event-actions {
            display: flex;
            gap: 8px;
            margin-top: 10px;
            justify-content: flex-end;
            flex-wrap: wrap;
        }

        .icon-btn {
            background: none;
            border: none;
            padding: 6px 10px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 0.85rem;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .icon-btn:active {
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

        .btn-toggle {
            background: #fff3e0;
            color: #f57c00;
        }

        .btn-toggle.active {
            background: #e8f5e9;
            color: #4caf50;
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
            width: 30px;
            height: 30px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 15px;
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

        .form-control-color {
            height: 45px;
            padding: 5px;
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
            padding: 3rem;
            background: white;
            border-radius: 20px;
        }

        .empty-icon {
            font-size: 4rem;
            margin-bottom: 1rem;
        }

        /* FAB */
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

        .fab-button:active {
            transform: scale(0.95);
        }

        /* Выделить все */
        .select-all {
            display: flex;
            align-items: center;
            gap: 8px;
            margin-bottom: 12px;
            padding: 8px;
            background: #f8f9fa;
            border-radius: 12px;
            font-size: 0.85rem;
        }

        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: repeat(3, 1fr);
            }

            .action-btn {
                font-size: 0.8rem;
                padding: 8px;
            }
        }
    </style>
</head>

<body>
    <div class="header">
        <div class="header-content">
            <h1>
                <span>🏦</span>
                Банк событий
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

        <!-- Статистика -->
        <div class="stats-grid">
            <div class="stat-card">
                <div class="stat-number"><?php echo $stats['total'] ?? 0; ?></div>
                <div class="stat-label">Всего</div>
            </div>
            <div class="stat-card">
                <div class="stat-number" style="color: #4caf50;"><?php echo $stats['active'] ?? 0; ?></div>
                <div class="stat-label">Активных</div>
            </div>
            <div class="stat-card">
                <div class="stat-number" style="color: #999;"><?php echo $stats['inactive'] ?? 0; ?></div>
                <div class="stat-label">Неактивных</div>
            </div>
        </div>

        <!-- Панель фильтров -->
        <div class="filters-panel">
            <form method="GET" id="filterForm">
                <div class="search-box">
                    <input type="text" class="search-input" name="search"
                        placeholder="Поиск по названию или описанию..."
                        value="<?php echo htmlspecialchars($search); ?>">
                    <button type="submit" class="btn btn-primary btn-sm" style="padding: 8px 15px;">🔍</button>
                </div>

                <div class="filter-buttons">
                    <button type="button" class="filter-btn <?php echo $filterActive == 'all' ? 'active' : ''; ?>"
                        onclick="setFilter('all')">Все</button>
                    <button type="button" class="filter-btn <?php echo $filterActive == 'active' ? 'active' : ''; ?>"
                        onclick="setFilter('active')">✅ Активные</button>
                    <button type="button" class="filter-btn <?php echo $filterActive == 'inactive' ? 'active' : ''; ?>"
                        onclick="setFilter('inactive')">⛔ Неактивные</button>
                </div>

                <input type="hidden" name="filter_active" id="filter_active" value="<?php echo $filterActive; ?>">
            </form>
        </div>

        <!-- Панель действий -->
        <div class="action-bar">
            <button class="action-btn btn-add" onclick="openAddModal()">➕ Добавить событие</button>
            <button class="action-btn btn-mass-delete" onclick="massDelete()">🗑️ Массовое удаление</button>
        </div>

        <!-- Выделить все -->
        <?php if (!empty($bankEvents)): ?>
            <div class="select-all">
                <input type="checkbox" id="selectAllCheckbox" onchange="toggleSelectAll()">
                <label for="selectAllCheckbox">Выделить все</label>
                <span class="ms-auto" id="selectedCount">Выбрано: 0</span>
            </div>
        <?php endif; ?>

        <!-- Список событий -->
        <form id="massDeleteForm" method="POST">
            <input type="hidden" name="action" value="mass_delete">
            <div id="selectedIdsContainer"></div>
        </form>

        <?php if (empty($bankEvents)): ?>
            <div class="empty-state">
                <div class="empty-icon">🏦</div>
                <h5>Банк событий пуст</h5>
                <p class="text-muted small">
                    Добавьте типовые события (например, "Урок", "Контрольная", "Экзамен"),
                    чтобы быстро выбирать их при создании событий.
                </p>
                <button class="btn btn-success mt-3" onclick="openAddModal()">➕ Добавить первое событие</button>
            </div>
        <?php else: ?>
            <?php foreach ($bankEvents as $event): ?>
                <div class="event-card <?php echo $event['is_active'] ? '' : 'inactive'; ?>"
                    data-event-id="<?php echo $event['id']; ?>">
                    <div class="event-header">
                        <input type="checkbox" class="event-checkbox" data-id="<?php echo $event['id']; ?>"
                            onchange="updateSelectedCount()">
                        <div class="event-color-indicator" style="background: <?php echo htmlspecialchars($event['color']); ?>;"></div>
                        <div class="event-title">
                            <?php echo htmlspecialchars($event['title']); ?>
                            <?php if (!$event['is_active']): ?>
                                <span class="event-badge event-badge-inactive">неактивно</span>
                            <?php endif; ?>
                        </div>
                        <?php if ($event['duration']): ?>
                            <span class="event-badge">⏱️ <?php echo $event['duration']; ?> мин</span>
                        <?php endif; ?>
                    </div>

                    <div class="event-datetime">
                        <?php if ($event['sort_order']): ?>
                            <div class="event-meta">
                                🔢 Порядок: <?php echo $event['sort_order']; ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <?php if ($event['description']): ?>
                        <div class="event-description">
                            <?php echo nl2br(htmlspecialchars($event['description'])); ?>
                        </div>
                    <?php endif; ?>

                    <div class="event-actions">
                        <button class="icon-btn btn-toggle <?php echo $event['is_active'] ? 'active' : ''; ?>"
                            onclick="toggleActive(<?php echo $event['id']; ?>)"
                            title="<?php echo $event['is_active'] ? 'Деактивировать' : 'Активировать'; ?>">
                            <?php echo $event['is_active'] ? '✅' : '⛔'; ?>
                        </button>
                        <button class="icon-btn btn-edit"
                            onclick="openEditModal(<?php echo htmlspecialchars(json_encode($event)); ?>)">
                            ✏️ Редактировать
                        </button>
                        <button class="icon-btn btn-delete"
                            onclick="confirmDelete(<?php echo $event['id']; ?>, '<?php echo htmlspecialchars($event['title']); ?>')">
                            🗑️ Удалить
                        </button>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <button class="fab-button" onclick="openAddModal()">+</button>

    <!-- Модальное окно добавления/редактирования -->
    <div id="eventModal" class="modal-custom">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Добавить событие</h3>
                <button class="modal-close" onclick="closeModal()">×</button>
            </div>
            <div class="modal-body">
                <form id="eventForm" method="POST">
                    <input type="hidden" id="action" name="action" value="add">
                    <input type="hidden" id="event_id" name="event_id">

                    <div class="form-group">
                        <label class="form-label">Название события *</label>
                        <input type="text" class="form-control" id="title" name="title" required
                            placeholder="Например: Урок, Контрольная, Экзамен">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Продолжительность (минуты)</label>
                        <input type="number" class="form-control" id="duration" name="duration" value="60" min="1"
                            max="1440">
                    </div>

                    <div class="form-group">
                        <label class="form-label">Цвет</label>
                        <input type="color" class="form-control form-control-color" id="color" name="color" value="#667eea">
                        <small class="text-muted">Цвет для визуального выделения</small>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Порядок сортировки</label>
                        <input type="number" class="form-control" id="sort_order" name="sort_order" value="0">
                        <small class="text-muted">Меньше число - выше в списке</small>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Описание</label>
                        <textarea class="form-control" id="description" name="description" rows="3"
                            placeholder="Дополнительная информация о событии..."></textarea>
                    </div>

                    <button type="submit" class="btn-submit">Сохранить</button>
                </form>
            </div>
        </div>
    </div>

    <!-- Форма для удаления -->
    <form id="deleteForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" id="delete_event_id" name="event_id">
    </form>

    <!-- Форма для переключения активности -->
    <form id="toggleForm" method="POST" style="display: none;">
        <input type="hidden" name="action" value="toggle_active">
        <input type="hidden" id="toggle_event_id" name="event_id">
    </form>

    <script>
        let selectedEvents = new Set();

        function setFilter(filter) {
            document.getElementById('filter_active').value = filter;
            document.getElementById('filterForm').submit();
        }

        function openAddModal() {
            document.getElementById('modalTitle').textContent = 'Добавить событие';
            document.getElementById('action').value = 'add';
            document.getElementById('event_id').value = '';
            document.getElementById('title').value = '';
            document.getElementById('duration').value = '60';
            document.getElementById('color').value = '#667eea';
            document.getElementById('sort_order').value = '0';
            document.getElementById('description').value = '';
            document.getElementById('eventModal').classList.add('active');
        }

        function openEditModal(event) {
            document.getElementById('modalTitle').textContent = 'Редактировать событие';
            document.getElementById('action').value = 'edit';
            document.getElementById('event_id').value = event.id;
            document.getElementById('title').value = event.title;
            document.getElementById('duration').value = event.duration || '60';
            document.getElementById('color').value = event.color || '#667eea';
            document.getElementById('sort_order').value = event.sort_order || '0';
            document.getElementById('description').value = event.description || '';
            document.getElementById('eventModal').classList.add('active');
        }

        function closeModal() {
            document.getElementById('eventModal').classList.remove('active');
        }

        function confirmDelete(id, title) {
            if (confirm(`Вы уверены, что хотите удалить событие "${title}" из банка?\n\nЭто действие нельзя отменить.`)) {
                document.getElementById('delete_event_id').value = id;
                document.getElementById('deleteForm').submit();
            }
        }

        function toggleActive(id) {
            document.getElementById('toggle_event_id').value = id;
            document.getElementById('toggleForm').submit();
        }

        function massDelete() {
            const selectedIds = getSelectedIds();
            if (selectedIds.length === 0) {
                alert('Выберите события для удаления');
                return;
            }

            if (confirm(`Вы уверены, что хотите удалить ${selectedIds.length} событие(й) из банка?\n\nЭто действие нельзя отменить.`)) {
                const container = document.getElementById('selectedIdsContainer');
                container.innerHTML = '';
                selectedIds.forEach(id => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'event_ids[]';
                    input.value = id;
                    container.appendChild(input);
                });
                document.getElementById('massDeleteForm').submit();
            }
        }

        function toggleSelectAll() {
            const selectAll = document.getElementById('selectAllCheckbox');
            const checkboxes = document.querySelectorAll('.event-checkbox');
            checkboxes.forEach(checkbox => {
                checkbox.checked = selectAll.checked;
                const card = checkbox.closest('.event-card');
                if (selectAll.checked) {
                    card.classList.add('selected');
                    selectedEvents.add(checkbox.dataset.id);
                } else {
                    card.classList.remove('selected');
                    selectedEvents.delete(checkbox.dataset.id);
                }
            });
            updateSelectedCount();
        }

        function updateSelectedCount() {
            const checkboxes = document.querySelectorAll('.event-checkbox');
            selectedEvents.clear();
            checkboxes.forEach(checkbox => {
                if (checkbox.checked) {
                    selectedEvents.add(checkbox.dataset.id);
                    checkbox.closest('.event-card').classList.add('selected');
                } else {
                    checkbox.closest('.event-card').classList.remove('selected');
                }
            });
            document.getElementById('selectedCount').textContent = `Выбрано: ${selectedEvents.size}`;

            const selectAll = document.getElementById('selectAllCheckbox');
            if (selectAll) {
                selectAll.checked = selectedEvents.size === checkboxes.length && checkboxes.length > 0;
            }
        }

        function getSelectedIds() {
            return Array.from(selectedEvents);
        }

        // Закрытие модального окна по клику на фон
        document.getElementById('eventModal').addEventListener('click', function (e) {
            if (e.target === this) closeModal();
        });

        // Автоскрытие алертов
        setTimeout(() => {
            const alerts = document.querySelectorAll('.alert-custom');
            alerts.forEach(alert => {
                setTimeout(() => alert.style.display = 'none', 3000);
            });
        }, 100);

        // Горячие клавиши
        document.addEventListener('keydown', function (e) {
            if (e.ctrlKey && e.key === 'n') {
                e.preventDefault();
                openAddModal();
            }
            if (e.key === 'Escape') {
                closeModal();
            }
        });
    </script>
</body>

</html>