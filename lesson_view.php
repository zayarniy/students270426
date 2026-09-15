<?php
require_once 'db_config.php';

if (!isAuthenticated()) {
    header('Location: login.php');
    exit;
}

$lessonId = isset($_GET['id']) ? (int)$_GET['id'] : 0;

// Если ID не указан — покажем список уроков для выбора
$showList = !$lessonId;

// Список всех уроков
$lessons = [];
if ($showList) {
    try {
        $stmt = $pdo->query("
            SELECT l.*, e.title, e.event_date, e.event_time, e.duration,
                   g.name as group_name,
                   (SELECT COUNT(*) FROM lesson_attendance la WHERE la.lesson_id = l.id) as attendance_count,
                   (SELECT COUNT(*) FROM lesson_emotions le WHERE le.lesson_id = l.id) as emotion_count
            FROM lessons l
            JOIN calendar_events e ON l.event_id = e.id
            LEFT JOIN `groups` g ON e.group_id = g.id
            ORDER BY e.event_date DESC, e.event_time DESC
            LIMIT 200
        ");
        $lessons = $stmt->fetchAll();
    } catch (PDOException $e) {
        $error = "Ошибка загрузки уроков: " . $e->getMessage();
    }
}

// Список групп для редактирования
$groups = [];
if ($lessonId) {
    try {
        $stmt = $pdo->query("SELECT * FROM `groups` ORDER BY name");
        $groups = $stmt->fetchAll();
    } catch (PDOException $e) {
        // Игнорируем
    }
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=yes">
    <title><?php echo $lessonId ? 'Просмотр урока' : 'Все уроки'; ?> - Мои студенты</title>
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

        .header h1 { font-size: 1.3rem; margin: 0; display: flex; align-items: center; gap: 8px; }

        .back-btn {
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            padding: 6px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            text-decoration: none;
            transition: all 0.2s;
        }

        .back-btn:hover { background: rgba(255,255,255,0.3); color: white; }

        .container-custom { max-width: 1200px; margin: 0 auto; padding: 1rem; }

        /* Список уроков */
        .lesson-list-item {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            margin-bottom: 0.75rem;
            border-left: 4px solid #667eea;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
            color: inherit;
            flex-wrap: wrap;
        }

        .lesson-list-item:hover {
            background: #f8f9fa;
            transform: translateX(4px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        }

        .lesson-list-item.status-created { border-left-color: #ff9800; }
        .lesson-list-item.status-active { border-left-color: #4caf50; }
        .lesson-list-item.status-finished { border-left-color: #999; }

        .lesson-list-info { flex: 1; min-width: 0; }

        .lesson-list-title {
            font-weight: 600;
            font-size: 1rem;
            margin-bottom: 6px;
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .lesson-list-meta {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            font-size: 0.8rem;
            color: #666;
        }

        .lesson-code-badge {
            font-family: 'Courier New', monospace;
            font-weight: bold;
            background: #e8eaf6;
            color: #667eea;
            padding: 3px 10px;
            border-radius: 8px;
            letter-spacing: 2px;
            font-size: 0.9rem;
        }

        .status-pill {
            padding: 3px 10px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .status-pill.created { background: #fff3e0; color: #e65100; }
        .status-pill.active { background: #e8f5e9; color: #2e7d32; }
        .status-pill.finished { background: #eeeeee; color: #616161; }

        .lesson-list-arrow {
            font-size: 1.5rem;
            color: #ccc;
        }

        /* Карточки деталей */
        .info-card {
            background: white;
            border-radius: 16px;
            padding: 1.25rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }

        .info-card-title {
            font-size: 1rem;
            font-weight: 600;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 8px;
            color: #333;
        }

        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 12px;
        }

        .info-item {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 10px 12px;
        }

        .info-label {
            font-size: 0.7rem;
            color: #888;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 4px;
        }

        .info-value {
            font-size: 0.95rem;
            font-weight: 600;
            color: #333;
            word-wrap: break-word;
        }

        .info-value.code {
            font-family: 'Courier New', monospace;
            font-size: 1.2rem;
            letter-spacing: 3px;
            color: #667eea;
        }

        /* Кнопки действий */
        .actions-bar {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 1rem;
        }

        .btn-action {
            padding: 10px 18px;
            border: none;
            border-radius: 12px;
            font-weight: 600;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            text-decoration: none;
            color: inherit;
        }

        .btn-action:active { transform: scale(0.97); }

        .btn-primary { background: linear-gradient(135deg, #667eea, #764ba2); color: white; }
        .btn-success { background: #4caf50; color: white; }
        .btn-warning { background: #ff9800; color: white; }
        .btn-info { background: #e3f2fd; color: #1976d2; }
        .btn-danger { background: #f44336; color: white; }
        .btn-secondary { background: #e0e0e0; color: #333; }

        /* Список учеников */
        .students-list {
            display: flex;
            flex-direction: column;
            gap: 8px;
        }

        .student-row {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 12px;
            display: flex;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            border: 1px solid #e0e0e0;
        }

        .student-row.connected { background: #e8f5e9; border-color: #c8e6c9; }
        .student-row.late { background: #fff3e0; border-color: #ffe0b2; }

        .student-row-info { flex: 1; min-width: 200px; }

        .student-row-name {
            font-weight: 600;
            font-size: 0.95rem;
            margin-bottom: 3px;
        }

        .student-row-meta {
            font-size: 0.75rem;
            color: #666;
        }

        .student-row-icons {
            display: flex;
            gap: 4px;
            flex-wrap: wrap;
            align-items: center;
        }

        .icon-pill {
            display: inline-flex;
            align-items: center;
            gap: 4px;
            background: #e8eaf6;
            border: 1px solid #667eea;
            border-radius: 20px;
            padding: 3px 10px;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.2s;
        }

        .icon-pill:hover {
            background: #ffebee;
            border-color: #f44336;
        }

        .btn-add-icon {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 28px;
            height: 28px;
            background: #fff;
            border: 1px dashed #667eea;
            border-radius: 50%;
            color: #667eea;
            cursor: pointer;
            font-size: 1rem;
            transition: all 0.2s;
        }

        .btn-add-icon:hover { background: #e8eaf6; }

        /* Журнал эмоций */
        .emotion-stats {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 1rem;
        }

        .emotion-stat {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 8px 14px;
            text-align: center;
            min-width: 90px;
        }

        .emotion-stat .emoji {
            font-size: 1.5rem;
            display: block;
        }

        .emotion-stat .count {
            font-size: 1.2rem;
            font-weight: 700;
            color: #667eea;
        }

        .emotion-stat .label {
            font-size: 0.7rem;
            color: #666;
        }

        .emotion-log {
            max-height: 500px;
            overflow-y: auto;
        }

        .emotion-log-item {
            display: flex;
            gap: 10px;
            padding: 10px;
            background: #f8f9fa;
            border-radius: 10px;
            margin-bottom: 6px;
            border-left: 3px solid #667eea;
        }

        .emotion-log-emoji {
            font-size: 1.5rem;
            flex-shrink: 0;
        }

        .emotion-log-content { flex: 1; min-width: 0; }

        .emotion-log-name {
            font-weight: 600;
            font-size: 0.9rem;
        }

        .emotion-log-comment {
            font-size: 0.85rem;
            color: #555;
            margin-top: 3px;
            word-wrap: break-word;
            white-space: pre-wrap;
        }

        .emotion-log-time {
            font-size: 0.75rem;
            color: #999;
            flex-shrink: 0;
        }

        /* Модальные окна */
        .modal-custom {
            display: none;
            position: fixed;
            top: 0; left: 0; right: 0; bottom: 0;
            background: rgba(0,0,0,0.5);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }

        .modal-custom.active { display: flex; }

        .modal-content {
            background: white;
            border-radius: 24px;
            max-width: 550px;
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
            box-shadow: 0 0 0 3px rgba(102,126,234,0.1);
        }

        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 10px; }

        .btn-submit {
            width: 100%;
            padding: 12px;
            background: linear-gradient(135deg, #667eea, #764ba2);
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
            border: 2px solid transparent;
            border-radius: 16px;
            padding: 12px 5px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
        }

        .selector-icon:hover { background: #e8eaf6; }
        .selector-icon.selected {
            background: #e8eaf6;
            border-color: #667eea;
        }

        .selector-emoji { font-size: 2rem; display: block; }

        /* Пустое состояние */
        .empty-state {
            text-align: center;
            padding: 3rem;
            background: white;
            border-radius: 20px;
        }

        .empty-icon { font-size: 4rem; margin-bottom: 1rem; }

        /* Тост */
        .toast-message {
            position: fixed;
            bottom: 20px;
            left: 50%;
            transform: translateX(-50%);
            background: #333;
            color: white;
            padding: 12px 24px;
            border-radius: 30px;
            font-size: 0.9rem;
            z-index: 4000;
            animation: fadeInUp 0.3s ease;
            box-shadow: 0 5px 20px rgba(0,0,0,0.4);
        }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateX(-50%) translateY(20px); }
            to { opacity: 1; transform: translateX(-50%) translateY(0); }
        }

        /* Фильтры */
        .filter-bar {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            align-items: center;
        }

        .filter-btn {
            padding: 8px 16px;
            background: #f0f0f0;
            border: none;
            border-radius: 20px;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.2s;
            text-decoration: none;
            color: #333;
        }

        .filter-btn.active {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
        }

        .search-input {
            flex: 1;
            min-width: 180px;
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 10px;
            font-size: 0.9rem;
        }

        @media (max-width: 768px) {
            .form-row { grid-template-columns: 1fr; }
            .lesson-list-item { flex-direction: column; align-items: flex-start; }
            .lesson-list-arrow { display: none; }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <h1>
                <span>📋</span>
                <?php echo $lessonId ? 'Просмотр урока' : 'Все уроки'; ?>
            </h1>
            <a href="<?php echo $lessonId ? 'lesson_view.php' : 'lessons_management.php'; ?>" class="back-btn">
                ← <?php echo $lessonId ? 'К списку уроков' : 'Назад'; ?>
            </a>
        </div>
    </div>

    <div class="container-custom">
        <?php if ($showList): ?>

            <!-- ============ СПИСОК ВСЕХ УРОКОВ ============ -->
            <div class="filter-bar">
                <a href="lesson_view.php" class="filter-btn active">Все</a>
                <a href="lesson_view.php?status=created" class="filter-btn">⏳ Ожидание</a>
                <a href="lesson_view.php?status=active" class="filter-btn">🟢 Идут</a>
                <a href="lesson_view.php?status=finished" class="filter-btn">✅ Завершены</a>
            </div>

            <?php if (empty($lessons)): ?>
                <div class="empty-state">
                    <div class="empty-icon">📚</div>
                    <h5>Уроков нет</h5>
                    <p class="text-muted">Создайте первый урок в разделе управления</p>
                    <a href="lessons_management.php" class="btn btn-primary mt-3">➕ К созданию уроков</a>
                </div>
            <?php else: ?>
                <?php foreach ($lessons as $lesson): ?>
                    <a href="lesson_view.php?id=<?php echo $lesson['id']; ?>" class="lesson-list-item status-<?php echo $lesson['status']; ?>">
                        <div class="lesson-list-info">
                            <div class="lesson-list-title">
                                <?php echo htmlspecialchars($lesson['title']); ?>
                                <span class="status-pill <?php echo $lesson['status']; ?>">
                                    <?php
                                        echo $lesson['status'] === 'created' ? '⏳ Ожидание' :
                                            ($lesson['status'] === 'active' ? '🟢 Идёт' : '✅ Завершён');
                                    ?>
                                </span>
                            </div>
                            <div class="lesson-list-meta">
                                <span>📅 <?php echo date('d.m.Y', strtotime($lesson['event_date'])); ?>
                                    <?php if ($lesson['event_time']): ?>
                                        ⏰ <?php echo date('H:i', strtotime($lesson['event_time'])); ?>
                                    <?php endif; ?>
                                </span>
                                <span>⏱️ <?php echo $lesson['duration']; ?> мин</span>
                                <span>👥 <?php echo htmlspecialchars($lesson['group_name'] ?? '—'); ?></span>
                                <span>✅ <?php echo $lesson['attendance_count']; ?> подключений</span>
                                <span>💭 <?php echo $lesson['emotion_count']; ?> эмоций</span>
                            </div>
                        </div>
                        <div class="lesson-code-badge"><?php echo htmlspecialchars($lesson['code']); ?></div>
                        <div class="lesson-list-arrow">→</div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>

        <?php else: ?>

            <!-- ============ ДЕТАЛЬНЫЙ ПРОСМОТР УРОКА ============ -->
            <div id="lessonContainer">
                <div class="empty-state">
                    <div class="spinner-border text-primary"></div>
                    <p class="mt-3">Загрузка урока...</p>
                </div>
            </div>

            <!-- Модальное окно редактирования -->
            <div id="editModal" class="modal-custom">
                <div class="modal-content">
                    <div class="modal-header">
                        <h3>✏️ Редактировать урок</h3>
                        <button class="modal-close" onclick="closeEditModal()">×</button>
                    </div>
                    <div class="modal-body">
                        <form id="editForm" onsubmit="saveEdit(event)">
                            <div class="form-group">
                                <label class="form-label">Название *</label>
                                <input type="text" class="form-control" name="title" id="editTitle" required>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Группа *</label>
                                <select class="form-select" name="group_id" id="editGroupId" required>
                                    <?php foreach ($groups as $g): ?>
                                        <option value="<?php echo $g['id']; ?>">
                                            <?php echo htmlspecialchars($g['name']); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Дата *</label>
                                    <input type="date" class="form-control" name="event_date" id="editEventDate" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Время *</label>
                                    <input type="time" class="form-control" name="event_time" id="editEventTime" required>
                                </div>
                            </div>

                            <div class="form-row">
                                <div class="form-group">
                                    <label class="form-label">Продолжительность (мин)</label>
                                    <input type="number" class="form-control" name="duration" id="editDuration" min="1" max="1440" required>
                                </div>
                                <div class="form-group">
                                    <label class="form-label">Автозапуск через (мин)</label>
                                    <input type="number" class="form-control" name="auto_start_minutes" id="editAutoStart" min="0" max="120" required>
                                </div>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Опоздание через (мин)</label>
                                <input type="number" class="form-control" name="late_minutes" id="editLateMinutes" min="0" max="120" required>
                            </div>

                            <div class="form-group">
                                <label class="form-label">Описание</label>
                                <textarea class="form-control" name="description" id="editDescription" rows="2"></textarea>
                            </div>

                            <button type="submit" class="btn-submit">💾 Сохранить изменения</button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Модальное окно выбора иконок -->
            <div id="iconModal" class="modal-custom">
                <div class="modal-content">
                    <div class="modal-header">
                        <h3 id="iconModalTitle">Выберите иконку</h3>
                        <button class="modal-close" onclick="closeIconModal()">×</button>
                    </div>
                    <div class="modal-body">
                        <div class="icons-selector" id="iconsSelector"></div>
                    </div>
                </div>
            </div>

        <?php endif; ?>
    </div>

<script>
// ============================================================
//  КОНСТАНТЫ
// ============================================================
const LESSON_ID = <?php echo $lessonId; ?>;
const API_URL = 'lesson_api.php';

const EMOTION_EMOJI = {
    good: '😊', bad: '😞', sleepy: '😴',
    cool: '🔥', dislike: '👎', boring: '😑'
};
const EMOTION_LABEL = {
    good: 'Хорошее', bad: 'Плохое', sleepy: 'Не выспался',
    cool: 'Классно', dislike: 'Не нравится', boring: 'Скучно'
};

let lessonData = null;
let currentStudentId = null;

// ============================================================
//  AJAX
// ============================================================
async function apiCall(action, params = {}, method = 'GET') {
    const url = new URL(API_URL, window.location.href);

    if (method === 'GET') {
        url.searchParams.set('action', action);
        if (LESSON_ID) url.searchParams.set('lesson_id', LESSON_ID);
        Object.entries(params).forEach(([k, v]) => url.searchParams.set(k, v));
        const r = await fetch(url.toString());
        return await r.json();
    } else {
        const fd = new FormData();
        fd.append('action', action);
        if (LESSON_ID) fd.append('lesson_id', LESSON_ID);
        Object.entries(params).forEach(([k, v]) => fd.append(k, v));
        const r = await fetch(API_URL, { method: 'POST', body: fd });
        return await r.json();
    }
}

// ============================================================
//  ЗАГРУЗКА УРОКА
// ============================================================
async function loadLesson() {
    if (!LESSON_ID) return;

    try {
        const data = await apiCall('view_full');
        if (!data.success) {
            showToast(data.error || 'Ошибка загрузки', true);
            return;
        }
        lessonData = data;
        renderLesson(data);
    } catch (err) {
        console.error(err);
        showToast('Ошибка сети', true);
    }
}

// ============================================================
//  РЕНДЕР УРОКА
// ============================================================
function renderLesson(data) {
    const container = document.getElementById('lessonContainer');
    const lesson = data.lesson;
    const stats = data.stats;
    const students = data.students;
    const emotions = data.emotions;
    const emotionStats = data.emotion_stats;

    let html = '';

    // ============ ШАПКА ============
    html += `
        <div class="info-card">
            <div class="actions-bar">
                <button class="btn-action btn-primary" onclick="openEditModal()">✏️ Редактировать</button>
                <button class="btn-action btn-info" onclick="regenerateCode()">🔁 Новый код</button>
                <button class="btn-action btn-warning" onclick="resetLesson()">♻️ Сбросить</button>
                <a class="btn-action btn-success" href="lesson_teacher.php?id=${lesson.id}" target="_blank">🎓 Открыть урок</a>
                <a class="btn-action btn-info" href="lesson_api.php?action=export_emotions&lesson_id=${lesson.id}">📥 Экспорт эмоций (CSV)</a>
                <button class="btn-action btn-danger" onclick="deleteLesson()">🗑️ Удалить</button>
            </div>

            <div class="info-card-title">📋 Основная информация</div>
            <div class="info-grid">
                <div class="info-item">
                    <div class="info-label">Название</div>
                    <div class="info-value">${escapeHtml(lesson.title)}</div>
                </div>
                <div class="info-item">
                    <div class="info-label">Код урока</div>
                    <div class="info-value code">${escapeHtml(lesson.code)}</div>
                </div>
                <div class="info-item">
                    <div class="info-label">Статус</div>
                    <div class="info-value">
                        ${lesson.status === 'created' ? '⏳ Ожидание' :
                          lesson.status === 'active' ? '🟢 Идёт' : '✅ Завершён'}
                    </div>
                </div>
                <div class="info-item">
                    <div class="info-label">Группа</div>
                    <div class="info-value">${escapeHtml(lesson.group_name || '—')}</div>
                </div>
                <div class="info-item">
                    <div class="info-label">Начало</div>
                    <div class="info-value">${formatDateTime(lesson.event_date, lesson.event_time)}</div>
                </div>
                <div class="info-item">
                    <div class="info-label">Длительность</div>
                    <div class="info-value">${lesson.duration} мин${lesson.extended_minutes > 0 ? ' (+' + lesson.extended_minutes + ')' : ''}</div>
                </div>
                <div class="info-item">
                    <div class="info-label">Фактический старт</div>
                    <div class="info-value">${lesson.actual_start ? formatDateTimeFromStr(lesson.actual_start) : '—'}</div>
                </div>
                <div class="info-item">
                    <div class="info-label">Фактическое завершение</div>
                    <div class="info-value">${lesson.actual_end ? formatDateTimeFromStr(lesson.actual_end) : '—'}</div>
                </div>
                <div class="info-item">
                    <div class="info-label">Автозапуск</div>
                    <div class="info-value">через ${lesson.auto_start_minutes} мин</div>
                </div>
                <div class="info-item">
                    <div class="info-label">Опоздание</div>
                    <div class="info-value">через ${lesson.late_minutes} мин</div>
                </div>
                <div class="info-item">
                    <div class="info-label">Создан</div>
                    <div class="info-value">${lesson.created_at ? formatDateTimeFromStr(lesson.created_at) : '—'}</div>
                </div>
                <div class="info-item">
                    <div class="info-label">Посещаемость</div>
                    <div class="info-value">${stats.attendance_count} / ${stats.total_students}${stats.late_count > 0 ? ' · 🕐 ' + stats.late_count : ''}</div>
                </div>
            </div>
            ${lesson.description ? `<div style="margin-top:1rem;padding:10px;background:#f8f9fa;border-radius:10px;font-size:0.9rem;color:#555;">${escapeHtml(lesson.description)}</div>` : ''}
        </div>
    `;

    // ============ УЧЕНИКИ ============
    html += `
        <div class="info-card">
            <div class="info-card-title">👨‍🎓 Ученики (${students.length})</div>
            <div class="students-list" id="studentsList"></div>
        </div>
    `;

    // ============ ЖУРНАЛ ЭМОЦИЙ ============
    html += `
        <div class="info-card">
            <div class="info-card-title">💭 Журнал эмоций (${stats.emotion_count})</div>
    `;

    // Статистика по эмоциям
    if (Object.keys(emotionStats).length > 0) {
        html += '<div class="emotion-stats">';
        const order = ['good', 'cool', 'bad', 'sleepy', 'dislike', 'boring'];
        order.forEach(key => {
            if (emotionStats[key]) {
                html += `
                    <div class="emotion-stat">
                        <span class="emoji">${EMOTION_EMOJI[key] || '❓'}</span>
                        <div class="count">${emotionStats[key]}</div>
                        <div class="label">${EMOTION_LABEL[key] || key}</div>
                    </div>
                `;
            }
        });
        html += '</div>';
    }

    // Список эмоций
    if (emotions.length === 0) {
        html += `
            <div class="empty-state" style="padding:2rem;">
                <div class="empty-icon">💭</div>
                <div>Эмоций пока нет</div>
            </div>
        `;
    } else {
        html += '<div class="emotion-log">';
        emotions.forEach(e => {
            html += `
                <div class="emotion-log-item">
                    <div class="emotion-log-emoji">${EMOTION_EMOJI[e.emotion] || '❓'}</div>
                    <div class="emotion-log-content">
                        <div class="emotion-log-name">
                            ${escapeHtml(e.last_name)} ${escapeHtml(e.first_name)}
                            <span style="font-weight:400;color:#888;font-size:0.8rem;">· ${EMOTION_LABEL[e.emotion] || e.emotion}</span>
                        </div>
                        ${e.comment ? `<div class="emotion-log-comment">${escapeHtml(e.comment)}</div>` : ''}
                    </div>
                    <div class="emotion-log-time">${formatDateTimeFromStr(e.created_at)}</div>
                </div>
            `;
        });
        html += '</div>';
    }

    html += '</div>';

    container.innerHTML = html;

    // Рендерим учеников отдельно
    renderStudentsList(students);
}

function renderStudentsList(students) {
    const container = document.getElementById('studentsList');
    if (!container) return;

    if (students.length === 0) {
        container.innerHTML = '<div class="text-muted text-center py-3">В группе нет учеников</div>';
        return;
    }

    container.innerHTML = students.map(s => {
        const classes = ['student-row'];
        if (s.is_connected) classes.push('connected');
        if (s.is_late) classes.push('late');

        const iconsHtml = (s.icons || []).map(ic => `
            <span class="icon-pill" 
                  data-tooltip="${escapeHtml(ic.name)}"
                  onclick="removeIcon(${s.id}, ${ic.icon_id})">
                <span style="color:${ic.color}">${ic.unicode_char}</span>
            </span>
        `).join('');

        return `
            <div class="${classes.join(' ')}">
                <div class="student-row-info">
                    <div class="student-row-name">
                        ${escapeHtml(s.last_name)} ${escapeHtml(s.first_name)}
                        ${s.patronymic ? '<span style="font-weight:400;color:#888;font-size:0.8rem;"> ' + escapeHtml(s.patronymic) + '</span>' : ''}
                    </div>
                    <div class="student-row-meta">
                        ${s.is_connected 
                            ? `✓ Вход: ${formatDateTimeFromStr(s.first_connected_at)}` 
                            : 'Не подключён'}
                        ${s.is_late ? ' · 🕐 Опоздал' : ''}
                    </div>
                </div>
                <div class="student-row-icons">
                    ${iconsHtml}
                    <span class="btn-add-icon" onclick="openIconModal(${s.id})" title="Добавить иконку">+</span>
                </div>
            </div>
        `;
    }).join('');
}

// ============================================================
//  РЕДАКТИРОВАНИЕ
// ============================================================
function openEditModal() {
    if (!lessonData) return;
    const lesson = lessonData.lesson;

    document.getElementById('editTitle').value = lesson.title || '';
    document.getElementById('editGroupId').value = lesson.group_id;
    document.getElementById('editEventDate').value = lesson.event_date;
    document.getElementById('editEventTime').value = lesson.event_time ? lesson.event_time.substring(0, 5) : '';
    document.getElementById('editDuration').value = lesson.duration;
    document.getElementById('editAutoStart').value = lesson.auto_start_minutes;
    document.getElementById('editLateMinutes').value = lesson.late_minutes;
    document.getElementById('editDescription').value = lesson.description || '';

    document.getElementById('editModal').classList.add('active');
}

function closeEditModal() {
    document.getElementById('editModal').classList.remove('active');
}

async function saveEdit(event) {
    event.preventDefault();

    const formData = new FormData(event.target);
    const params = {};
    formData.forEach((v, k) => params[k] = v);

    const res = await apiCall('update_lesson', params, 'POST');
    if (res.success) {
        showToast('✓ ' + res.message);
        closeEditModal();
        loadLesson();
    } else {
        showToast(res.error || 'Ошибка', true);
    }
}

// ============================================================
//  УДАЛЕНИЕ
// ============================================================
async function deleteLesson() {
    if (!confirm('Удалить урок? Всё связанное (посещения, эмоции, иконки события) будет удалено безвозвратно.')) return;

    const res = await apiCall('delete_lesson', {}, 'POST');
    if (res.success) {
        showToast('✓ Урок удалён');
        setTimeout(() => window.location.href = 'lesson_view.php', 1000);
    } else {
        showToast(res.error || 'Ошибка', true);
    }
}

// ============================================================
//  СБРОС / ПЕРЕГЕНЕРАЦИЯ
// ============================================================
async function resetLesson() {
    if (!confirm('Сбросить урок?\n\nВсе посещения и эмоции будут удалены, статус вернётся в "Ожидание".\nИконки, назначенные ученикам за это событие, останутся.')) return;

    const res = await apiCall('reset_lesson', {}, 'POST');
    if (res.success) {
        showToast('✓ Урок сброшен');
        loadLesson();
    } else {
        showToast(res.error || 'Ошибка', true);
    }
}

async function regenerateCode() {
    if (!confirm('Сгенерировать новый код урока?')) return;

    const res = await apiCall('regenerate_code', {}, 'POST');
    if (res.success) {
        showToast('✓ Новый код: ' + res.code);
        loadLesson();
    } else {
        showToast(res.error || 'Ошибка', true);
    }
}

// ============================================================
//  ИКОНКИ
// ============================================================
function openIconModal(studentId) {
    currentStudentId = studentId;
    if (!lessonData) return;

    const icons = lessonData.all_icons || [];
    const student = lessonData.students.find(s => s.id === studentId);
    const assignedIds = student ? student.icons.map(i => i.icon_id) : [];

    const container = document.getElementById('iconsSelector');
    container.innerHTML = icons.map(ic => {
        const selected = assignedIds.includes(ic.id);
        return `
            <div class="selector-icon ${selected ? 'selected' : ''}"
                 data-icon-id="${ic.id}"
                 onclick="toggleIcon(${ic.id})">
                <span class="selector-emoji" style="color:${ic.color}">${ic.unicode_char}</span>
            </div>
        `;
    }).join('');

    document.getElementById('iconModal').classList.add('active');
}

function closeIconModal() {
    document.getElementById('iconModal').classList.remove('active');
    currentStudentId = null;
}

async function toggleIcon(iconId) {
    if (!currentStudentId) return;

    const student = lessonData.students.find(s => s.id === currentStudentId);
    const assigned = student.icons.some(i => i.icon_id === iconId);

    const res = assigned
        ? await apiCall('remove_icon', { student_id: currentStudentId, icon_id: iconId }, 'POST')
        : await apiCall('assign_icon', { student_id: currentStudentId, icon_id: iconId }, 'POST');

    if (res.success) {
        const icon = lessonData.all_icons.find(i => i.id === iconId);
        if (assigned) {
            student.icons = student.icons.filter(i => i.icon_id !== iconId);
        } else {
            student.icons.push({
                icon_id: icon.id,
                unicode_char: icon.unicode_char,
                name: icon.name,
                color: icon.color
            });
        }
        // Обновляем визуально
        document.querySelector(`.selector-icon[data-icon-id="${iconId}"]`).classList.toggle('selected');
        renderStudentsList(lessonData.students);
    } else {
        showToast(res.error || 'Ошибка', true);
    }
}

async function removeIcon(studentId, iconId) {
    if (!confirm('Удалить иконку у ученика?')) return;

    const res = await apiCall('remove_icon', { student_id: studentId, icon_id: iconId }, 'POST');
    if (res.success) {
        const student = lessonData.students.find(s => s.id === studentId);
        if (student) student.icons = student.icons.filter(i => i.icon_id !== iconId);
        renderStudentsList(lessonData.students);
        showToast('✓ Иконка удалена');
    } else {
        showToast(res.error || 'Ошибка', true);
    }
}

// ============================================================
//  УТИЛИТЫ
// ============================================================
function escapeHtml(text) {
    if (text == null) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function formatDateTime(date, time) {
    if (!date) return '—';
    const [y, m, d] = date.split('-');
    return `${d}.${m}.${y}${time ? ' ' + time.substring(0, 5) : ''}`;
}

function formatDateTimeFromStr(datetimeStr) {
    if (!datetimeStr) return '—';
    const d = new Date(datetimeStr.replace(' ', 'T'));
    if (isNaN(d)) return datetimeStr;
    return String(d.getDate()).padStart(2, '0') + '.' +
           String(d.getMonth() + 1).padStart(2, '0') + '.' +
           d.getFullYear() + ' ' +
           String(d.getHours()).padStart(2, '0') + ':' +
           String(d.getMinutes()).padStart(2, '0');
}

function showToast(message, isError = false) {
    const existing = document.querySelector('.toast-message');
    if (existing) existing.remove();

    const toast = document.createElement('div');
    toast.className = 'toast-message';
    toast.style.background = isError ? '#f44336' : '#4caf50';
    toast.textContent = message;
    document.body.appendChild(toast);

    setTimeout(() => toast.remove(), 2500);
}

// ============================================================
//  ЗАКРЫТИЕ МОДАЛЬНЫХ ОКОН ПО ФОНУ
// ============================================================
document.getElementById('editModal')?.addEventListener('click', function (e) {
    if (e.target === this) closeEditModal();
});
document.getElementById('iconModal')?.addEventListener('click', function (e) {
    if (e.target === this) closeIconModal();
});

// ============================================================
//  СТАРТ
// ============================================================
document.addEventListener('DOMContentLoaded', function () {
    if (LESSON_ID) loadLesson();
});
</script>
</body>
</html>