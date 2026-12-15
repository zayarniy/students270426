<?php
require_once 'db_config.php';

if (!isAuthenticated()) {
    header('Location: login.php');
    exit;
}

$lessonId = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if (!$lessonId) {
    header('Location: lessons_management.php');
    exit;
}

// Проверяем существование урока
try {
    $stmt = $pdo->prepare("
        SELECT l.*, e.title, e.event_date, e.event_time, e.duration, e.group_id,
               g.name as group_name
        FROM lessons l
        JOIN calendar_events e ON l.event_id = e.id
        LEFT JOIN `groups` g ON e.group_id = g.id
        WHERE l.id = ?
    ");
    $stmt->execute([$lessonId]);
    $lesson = $stmt->fetch();

    if (!$lesson) {
        header('Location: lessons_management.php');
        exit;
    }
} catch (PDOException $e) {
    die("Ошибка загрузки урока: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="ru">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=yes">
    <title>Урок: <?php echo htmlspecialchars($lesson['title']); ?> - Мои студенты</title>
    <link rel="icon" type="image/png" sizes="32x32" href="icon32.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: #1a1a2e;
            color: white;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            min-height: 100vh;
        }

        /* ============ ВЕРХНЯЯ ПАНЕЛЬ ============ */
        .top-bar {
            background: rgba(0, 0, 0, 0.4);
            padding: 0.75rem 1rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            position: sticky;
            top: 0;
            z-index: 100;
            backdrop-filter: blur(10px);
        }

        .top-bar-left {
            display: flex;
            align-items: center;
            gap: 15px;
            flex-wrap: wrap;
        }

        .top-bar-right {
            display: flex;
            align-items: center;
            gap: 10px;
            flex-wrap: wrap;
        }

        .back-link {
            color: #a0a0c0;
            text-decoration: none;
            font-size: 0.9rem;
        }

        .back-link:hover {
            color: white;
        }

        .lesson-info-mini {
            font-size: 0.9rem;
            color: #c0c0d0;
        }

        .status-badge {
            padding: 4px 14px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
        }

        .status-created {
            background: #ff9800;
            color: white;
        }

        .status-active {
            background: #4caf50;
            color: white;
        }

        .status-finished {
            background: #555;
            color: white;
        }

        .btn-top {
            background: rgba(255, 255, 255, 0.15);
            color: white;
            border: none;
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 0.85rem;
            cursor: pointer;
            transition: all 0.2s;
            display: inline-flex;
            align-items: center;
            gap: 5px;
        }

        .btn-top:hover {
            background: rgba(255, 255, 255, 0.25);
            color: white;
        }

        .btn-start {
            background: #4caf50;
        }

        .btn-start:hover {
            background: #388e3c;
        }

        .btn-finish {
            background: #f44336;
        }

        .btn-finish:hover {
            background: #d32f2f;
        }

        .btn-extend {
            background: #ff9800;
        }

        .btn-extend:hover {
            background: #f57c00;
        }

        /* ============ ГЛАВНАЯ ЗОНА ============ */
        .main-container {
            max-width: 1600px;
            margin: 0 auto;
            padding: 1.5rem 1rem;
        }

        /* Код урока + таймеры */
        .hero-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 1.5rem;
            margin-bottom: 1.5rem;
        }

        @media (max-width: 900px) {
            .hero-grid {
                grid-template-columns: 1fr;
            }
        }

        .hero-card {
            background: linear-gradient(135deg, rgba(102, 126, 234, 0.2), rgba(118, 75, 162, 0.2));
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 24px;
            padding: 2rem;
            text-align: center;
        }

        .hero-label {
            font-size: 0.9rem;
            color: #a0a0c0;
            text-transform: uppercase;
            letter-spacing: 2px;
            margin-bottom: 1rem;
        }

        .lesson-code {
            font-family: 'Courier New', monospace;
            font-size: clamp(80px, 14vw, 180px);
            font-weight: 900;
            letter-spacing: 0.1em;
            line-height: 1;
            background: linear-gradient(135deg, #667eea, #764ba2);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            text-shadow: 0 0 60px rgba(102, 126, 234, 0.5);
        }

        .timer-big {
            font-family: 'Courier New', monospace;
            font-size: clamp(40px, 8vw, 90px);
            font-weight: 700;
            line-height: 1.1;
        }

        .timer-big.elapsed {
            color: #4caf50;
        }

        .timer-big.remaining.green {
            color: #4caf50;
        }

        .timer-big.remaining.yellow {
            color: #ffeb3b;
        }

        .timer-big.remaining.red {
            color: #f44336;
        }

        .timer-big.remaining.neutral {
            color: #a0a0c0;
        }

        .timer-caption {
            font-size: 0.9rem;
            color: #a0a0c0;
            margin-top: 8px;
        }

        .current-time {
            font-family: 'Courier New', monospace;
            font-size: 2rem;
            font-weight: 700;
            color: #a0a0c0;
            margin-top: 1rem;
        }

        /* ============ ПАНЕЛЬ ПРОДЛЕНИЯ ============ */
        .extend-panel {
            display: flex;
            gap: 8px;
            align-items: center;
            justify-content: center;
            margin-top: 1rem;
            flex-wrap: wrap;
        }

        .extend-panel input {
            width: 90px;
            padding: 8px;
            border-radius: 10px;
            border: 1px solid rgba(255, 255, 255, 0.2);
            background: rgba(0, 0, 0, 0.3);
            color: white;
            text-align: center;
            font-size: 1rem;
        }

        /* ============ СПИСОК УЧЕНИКОВ ============ */
        .students-panel {
            background: rgba(0, 0, 0, 0.3);
            border-radius: 24px;
            padding: 1.5rem;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .students-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            flex-wrap: wrap;
            gap: 10px;
        }

        .students-title {
            font-size: 1.2rem;
            font-weight: 600;
        }

        .students-stats {
            display: flex;
            gap: 15px;
            font-size: 0.9rem;
            color: #a0a0c0;
        }

        .students-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 12px;
        }

        .student-card {
            background: rgba(255, 255, 255, 0.05);
            border: 1px solid rgba(255, 255, 255, 0.1);
            border-radius: 16px;
            padding: 12px;
            transition: all 0.2s;
            position: relative;
        }

        .student-card.connected {
            background: rgba(76, 175, 80, 0.1);
            border-color: rgba(76, 175, 80, 0.4);
        }

        .student-card.late {
            background: rgba(255, 152, 0, 0.1);
            border-color: rgba(255, 152, 0, 0.4);
        }

        .student-card.not-connected {
            opacity: 0.7;
        }

        .student-row {
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 8px;
        }

        .student-status-dot {
            width: 10px;
            height: 10px;
            border-radius: 50%;
            flex-shrink: 0;
            background: #555;
        }

        .student-card.connected .student-status-dot {
            background: #4caf50;
            box-shadow: 0 0 8px #4caf50;
        }

        .student-card.late .student-status-dot {
            background: #ff9800;
            box-shadow: 0 0 8px #ff9800;
        }

        .student-name {
            font-weight: 600;
            font-size: 0.95rem;
            flex: 1;
        }

        .student-meta {
            font-size: 0.75rem;
            color: #a0a0c0;
        }

        .student-icons {
            display: flex;
            flex-wrap: wrap;
            gap: 5px;
            margin-top: 8px;
            padding-top: 8px;
            border-top: 1px dashed rgba(255, 255, 255, 0.1);
            min-height: 32px;
            align-items: center;
        }

        .icon-badge {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            background: rgba(102, 126, 234, 0.2);
            border: 1px solid rgba(102, 126, 234, 0.5);
            border-radius: 20px;
            padding: 4px 10px;
            font-size: 1rem;
            cursor: pointer;
            transition: all 0.2s;
            position: relative;
        }

        .icon-badge:hover {
            background: rgba(244, 67, 54, 0.3);
            border-color: #f44336;
        }

        .icon-badge:active {
            transform: scale(0.95);
        }

        .add-icon-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 30px;
            height: 30px;
            background: rgba(255, 255, 255, 0.1);
            border: 1px dashed rgba(255, 255, 255, 0.3);
            border-radius: 50%;
            font-size: 1rem;
            color: #a0a0c0;
            cursor: pointer;
            transition: all 0.2s;
        }

        .add-icon-btn:hover {
            background: rgba(102, 126, 234, 0.3);
            border-color: #667eea;
            color: white;
        }

        /* ============ ЖУРНАЛ ЭМОЦИЙ ============ */
        .journal-panel {
            background: rgba(0, 0, 0, 0.3);
            border-radius: 24px;
            padding: 1.5rem;
            margin-top: 1.5rem;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .journal-title {
            font-size: 1.2rem;
            font-weight: 600;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .journal-list {
            max-height: 400px;
            overflow-y: auto;
        }

        .journal-item {
            display: flex;
            align-items: flex-start;
            gap: 10px;
            padding: 10px;
            background: rgba(255, 255, 255, 0.03);
            border-radius: 12px;
            margin-bottom: 8px;
            border-left: 3px solid #667eea;
        }

        .journal-emoji {
            font-size: 1.5rem;
            flex-shrink: 0;
        }

        .journal-content {
            flex: 1;
        }

        .journal-student {
            font-weight: 600;
            font-size: 0.9rem;
        }

        .journal-comment {
            font-size: 0.85rem;
            color: #c0c0d0;
            margin-top: 3px;
            word-wrap: break-word;
            white-space: pre-wrap;
        }

        .journal-time {
            font-size: 0.7rem;
            color: #8080a0;
            flex-shrink: 0;
        }

        /* ============ МОДАЛЬНЫЕ ОКНА ============ */
        .modal-custom {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.7);
            z-index: 2000;
            align-items: center;
            justify-content: center;
            padding: 1rem;
        }

        .modal-custom.active {
            display: flex;
        }

        .modal-content {
            background: #252540;
            border-radius: 24px;
            max-width: 500px;
            width: 100%;
            max-height: 85vh;
            overflow-y: auto;
            animation: slideUp 0.3s ease;
            border: 1px solid rgba(255, 255, 255, 0.1);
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
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
            position: sticky;
            top: 0;
            background: #252540;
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
            color: #a0a0c0;
            width: 30px;
            height: 30px;
        }

        .modal-body {
            padding: 1.2rem;
        }

        .icons-selector {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(70px, 1fr));
            gap: 10px;
        }

        .selector-icon {
            background: rgba(255, 255, 255, 0.05);
            border: 2px solid transparent;
            border-radius: 16px;
            padding: 12px 5px;
            text-align: center;
            cursor: pointer;
            transition: all 0.2s;
            position: relative;
        }

        .selector-icon:hover {
            background: rgba(102, 126, 234, 0.2);
        }

        .selector-icon.selected {
            background: rgba(102, 126, 234, 0.3);
            border-color: #667eea;
        }

        .selector-emoji {
            font-size: 2rem;
            display: block;
            color: white;
        }

        /* ============ ВСПЛЫВАЮЩИЕ УВЕДОМЛЕНИЯ О ВРЕМЕНИ ============ */
        .time-notification {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%) scale(0.8);
            padding: 2rem 3rem;
            border-radius: 24px;
            font-size: 1.5rem;
            font-weight: 700;
            text-align: center;
            z-index: 3000;
            opacity: 0;
            transition: all 0.5s ease;
            pointer-events: none;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.5);
            max-width: 90vw;
        }

        .time-notification.show {
            opacity: 1;
            transform: translate(-50%, -50%) scale(1);
        }

        .time-notification.green {
            background: linear-gradient(135deg, #4caf50, #388e3c);
            color: white;
        }

        .time-notification.yellow {
            background: linear-gradient(135deg, #ffeb3b, #fbc02d);
            color: #333;
        }

        .time-notification.red {
            background: linear-gradient(135deg, #f44336, #c62828);
            color: white;
            animation: pulseRed 1s infinite;
        }

        @keyframes pulseRed {

            0%,
            100% {
                box-shadow: 0 20px 60px rgba(244, 67, 54, 0.6);
            }

            50% {
                box-shadow: 0 20px 80px rgba(244, 67, 54, 0.9);
            }
        }

        /* ============ ТОСТЫ ============ */
        .toast-message {
            position: fixed;
            bottom: 30px;
            left: 50%;
            transform: translateX(-50%);
            background: #333;
            color: white;
            padding: 12px 24px;
            border-radius: 30px;
            font-size: 0.9rem;
            z-index: 4000;
            animation: fadeInUp 0.3s ease;
            box-shadow: 0 5px 20px rgba(0, 0, 0, 0.4);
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

        /* ============ ТАЙМЕР ОБНОВЛЕНИЯ ============ */
        .refresh-widget {
            position: fixed;
            bottom: 20px;
            right: 20px;
            background: rgba(0, 0, 0, 0.7);
            backdrop-filter: blur(10px);
            border-radius: 30px;
            padding: 10px 16px;
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 0.85rem;
            z-index: 1500;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .refresh-timer {
            font-weight: 700;
            color: #667eea;
            background: rgba(102, 126, 234, 0.2);
            padding: 3px 10px;
            border-radius: 15px;
            min-width: 40px;
            text-align: center;
        }

        .refresh-btn {
            background: #667eea;
            color: white;
            border: none;
            width: 34px;
            height: 34px;
            border-radius: 50%;
            font-size: 1rem;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
        }

        .refresh-btn:hover {
            background: #5568d3;
            transform: rotate(90deg);
        }

        .refresh-btn.spinning {
            animation: spin 1s linear infinite;
        }

        @keyframes spin {
            from {
                transform: rotate(0deg);
            }

            to {
                transform: rotate(360deg);
            }
        }

        /* ============ ПУСТОЕ СОСТОЯНИЕ ============ */
        .empty-state {
            text-align: center;
            padding: 2rem;
            color: #a0a0c0;
        }

        .empty-icon {
            font-size: 3rem;
            margin-bottom: 0.5rem;
        }

        /* ============ СКРОЛЛБАР ============ */
        ::-webkit-scrollbar {
            width: 8px;
            height: 8px;
        }

        ::-webkit-scrollbar-track {
            background: rgba(0, 0, 0, 0.2);
        }

        ::-webkit-scrollbar-thumb {
            background: #667eea;
            border-radius: 4px;
        }

        ::-webkit-scrollbar-thumb:hover {
            background: #5568d3;
        }

        /* ============ МОБИЛЬНЫЙ ============ */
        @media (max-width: 600px) {
            .top-bar {
                padding: 0.5rem;
            }

            .main-container {
                padding: 1rem 0.5rem;
            }

            .hero-card {
                padding: 1rem;
            }

            .students-panel,
            .journal-panel {
                padding: 1rem;
            }

            .students-grid {
                grid-template-columns: 1fr;
            }

            .current-time {
                font-size: 1.5rem;
            }
        }

        .student-name.clickable {
            cursor: pointer;
            user-select: none;
            border-radius: 8px;
            padding: 2px 6px;
            margin: -2px -6px;
            transition: background 0.15s;
        }

        .student-name.clickable:hover {
            background: rgba(102, 126, 234, 0.25);
        }

        .student-card.toggling {
            opacity: 0.5;
            pointer-events: none;
        }
    </style>
</head>

<body>

    <!-- ============ ВЕРХНЯЯ ПАНЕЛЬ ============ -->
    <div class="top-bar">
        <div class="top-bar-left">
            <a href="lessons_management.php" class="back-link">← К списку уроков</a>
            <span class="lesson-info-mini">
                📚 <?php echo htmlspecialchars($lesson['title']); ?> ·
                👥 <?php echo htmlspecialchars($lesson['group_name']); ?>
            </span>
            <span id="statusBadge" class="status-badge status-<?php echo $lesson['status']; ?>">
                <?php
                echo $lesson['status'] === 'created' ? '⏳ Ожидание' :
                    ($lesson['status'] === 'active' ? '🟢 Идёт' : '✅ Завершён');
                ?>
            </span>
        </div>
        <div class="top-bar-right">
            <button id="btnStart" class="btn-top btn-start" onclick="startLesson()" style="display:none;">▶ Начать
                урок</button>
            <button id="btnFinish" class="btn-top btn-finish" onclick="finishLesson()" style="display:none;">⏹
                Завершить</button>
            <button class="btn-top" onclick="openExtendModal()">➕ Продлить</button>
        </div>
    </div>

    <div class="main-container">
        <!-- ============ ГЛАВНАЯ ЗОНА ============ -->
        <div class="hero-grid">
            <!-- Код урока -->
            <div class="hero-card">
                <div class="hero-label">Код урока</div>
                <div class="lesson-code" id="lessonCode"><?php echo htmlspecialchars($lesson['code']); ?></div>
                <div class="timer-caption">Покажите этот код ученикам</div>
            </div>

            <!-- Таймеры -->
            <div class="hero-card">
                <div class="hero-label">Время</div>
                <div class="current-time" id="currentTime">--:--:--</div>
                <div style="margin-top: 1.5rem;">
                    <div class="timer-big elapsed" id="elapsedTimer">00:00</div>
                    <div class="timer-caption">Идёт урок</div>
                </div>
                <div style="margin-top: 1.5rem;">
                    <div class="timer-big remaining neutral" id="remainingTimer">--:--</div>
                    <div class="timer-caption" id="remainingCaption">До конца</div>
                </div>
            </div>
        </div>

        <!-- ============ СПИСОК УЧЕНИКОВ ============ -->
        <div class="students-panel">
            <div class="students-header">
                <div class="students-title">👨‍🎓 Ученики</div>
                <div class="students-stats">
                    <span>✅ <span id="connectedCount">0</span>/<span id="totalCount">0</span></span>
                    <span>🕐 Опоздали: <span id="lateCount">0</span></span>
                </div>
            </div>
            <div class="students-grid" id="studentsGrid">
                <div class="empty-state">
                    <div class="empty-icon">⏳</div>
                    <div>Загрузка...</div>
                </div>
            </div>
        </div>

        <!-- ============ ЖУРНАЛ ЭМОЦИЙ ============ -->
        <div class="journal-panel">
            <div class="journal-title">📖 Журнал эмоций <span id="emotionCount"
                    style="font-size:0.85rem;color:#8080a0;">(0)</span></div>
            <div class="journal-list" id="journalList">
                <div class="empty-state">
                    <div class="empty-icon">💭</div>
                    <div>Пока нет эмоций</div>
                </div>
            </div>
        </div>
    </div>

    <!-- ============ ТАЙМЕР ОБНОВЛЕНИЯ ============ -->
    <div class="refresh-widget">
        <span>Обновление через</span>
        <span class="refresh-timer" id="refreshTimer">30</span>
        <button class="refresh-btn" id="refreshBtn" onclick="forceRefresh()" title="Обновить сейчас">🔄</button>
    </div>

    <!-- ============ МОДАЛЬНОЕ ОКНО ВЫБОРА ИКОНОК ============ -->
    <div id="iconSelectorModal" class="modal-custom">
        <div class="modal-content">
            <div class="modal-header">
                <h3 id="modalTitle">Выберите иконку</h3>
                <button class="modal-close" onclick="closeIconModal()">×</button>
            </div>
            <div class="modal-body">
                <div class="icons-selector" id="iconsSelector"></div>
            </div>
        </div>
    </div>

    <!-- ============ МОДАЛЬНОЕ ОКНО ПРОДЛЕНИЯ ============ -->
    <div id="extendModal" class="modal-custom">
        <div class="modal-content" style="max-width: 400px;">
            <div class="modal-header">
                <h3>➕ Продлить урок</h3>
                <button class="modal-close" onclick="closeExtendModal()">×</button>
            </div>
            <div class="modal-body">
                <div style="margin-bottom: 1rem;">
                    <label style="display:block;margin-bottom:0.5rem;font-size:0.9rem;">На сколько минут
                        продлить?</label>
                    <input type="number" id="extendMinutes" value="10" min="1" max="120"
                        style="width:100%;padding:12px;border-radius:12px;border:1px solid rgba(255,255,255,0.2);background:rgba(0,0,0,0.3);color:white;font-size:1.1rem;text-align:center;">
                </div>
                <div style="display:flex;gap:8px;margin-bottom:1rem;">
                    <button class="btn-top" style="flex:1;" onclick="setExtend(5)">5</button>
                    <button class="btn-top" style="flex:1;" onclick="setExtend(10)">10</button>
                    <button class="btn-top" style="flex:1;" onclick="setExtend(15)">15</button>
                    <button class="btn-top" style="flex:1;" onclick="setExtend(30)">30</button>
                </div>
                <button class="btn-top btn-extend" style="width:100%;padding:12px;" onclick="doExtend()">
                    Продлить урок
                </button>
            </div>
        </div>
    </div>

    <!-- ============ УВЕДОМЛЕНИЕ О ВРЕМЕНИ ============ -->
    <div id="timeNotification" class="time-notification"></div>

    <script>
        // ============================================================
        //  ГЛОБАЛЬНЫЕ ПЕРЕМЕННЫЕ
        // ============================================================
        const LESSON_ID = <?php echo $lessonId; ?>;
        const API_URL = 'lesson_api.php';

        let lessonData = null;          // Полное состояние урока
        let serverTimeOffset = 0;       // Сдвиг между часами сервера и клиента
        let refreshIntervalSec = 30;    // Интервал автообновления
        let refreshCountdown = 30;
        let refreshTimerId = null;
        let clockTimerId = null;
        let notifTimerId = null;

        let lastNotifLevel = null;      // 'green' | 'yellow' | 'red'
        let lastNotifShownAt = 0;       // Время последнего показа уведомления

        // Модальное окно иконок
        let currentStudentId = null;

        // ============================================================
        //  AJAX
        // ============================================================
        async function apiCall(action, params = {}, method = 'GET') {
            const url = new URL(API_URL, window.location.href);

            if (method === 'GET') {
                url.searchParams.set('action', action);
                url.searchParams.set('lesson_id', LESSON_ID);
                Object.entries(params).forEach(([k, v]) => url.searchParams.set(k, v));

                const response = await fetch(url.toString());
                return await response.json();
            } else {
                const formData = new FormData();
                formData.append('action', action);
                formData.append('lesson_id', LESSON_ID);
                Object.entries(params).forEach(([k, v]) => formData.append(k, v));

                const response = await fetch(API_URL, { method: 'POST', body: formData });
                return await response.json();
            }
        }

        // ============================================================
        //  ОБНОВЛЕНИЕ СОСТОЯНИЯ
        // ============================================================
        async function refreshState() {
            try {
                const data = await apiCall('status');

                if (!data.success) {
                    showToast(data.error || 'Ошибка обновления', true);
                    return;
                }

                lessonData = data;

                // Синхронизируем время
                if (data.timings && data.timings.now) {
                    serverTimeOffset = (data.timings.now * 1000) - Date.now();
                }

                renderStatus(data.lesson);
                renderStudents(data.students, data.all_icons, data.stats);
                renderJournal(data.emotions);
                updateTimers();
            } catch (err) {
                console.error('Refresh error:', err);
                showToast('Ошибка сети', true);
            }
        }

        function forceRefresh() {
            const btn = document.getElementById('refreshBtn');
            btn.classList.add('spinning');
            refreshCountdown = refreshIntervalSec;
            updateRefreshDisplay();

            refreshState().finally(() => {
                setTimeout(() => btn.classList.remove('spinning'), 500);
            });
        }

        // ============================================================
        //  РЕНДЕР СТАТУСА
        // ============================================================
        function renderStatus(lesson) {
            const badge = document.getElementById('statusBadge');
            badge.className = 'status-badge status-' + lesson.status;
            badge.textContent = lesson.status === 'created' ? '⏳ Ожидание' :
                lesson.status === 'active' ? '🟢 Идёт' : '✅ Завершён';

            // Кнопки
            document.getElementById('btnStart').style.display =
                lesson.status === 'created' ? 'inline-flex' : 'none';
            document.getElementById('btnFinish').style.display =
                (lesson.status === 'active' || lesson.status === 'created') ? 'inline-flex' : 'none';
        }

        // ============================================================
        //  РЕНДЕР УЧЕНИКОВ
        // ============================================================
        function renderStudents(students, allIcons, stats) {
            const grid = document.getElementById('studentsGrid');

            document.getElementById('connectedCount').textContent = stats.attendance_count;
            document.getElementById('totalCount').textContent = stats.total_students;
            document.getElementById('lateCount').textContent = stats.late_count;

            if (!students || students.length === 0) {
                grid.innerHTML = `
            <div class="empty-state">
                <div class="empty-icon">👨‍🎓</div>
                <div>В группе нет учеников</div>
            </div>
        `;
                return;
            }

            // Сохраняем список иконок для модального окна
            window.allIconsData = allIcons || [];

            grid.innerHTML = students.map(s => {
                const classes = ['student-card'];
                if (s.is_connected) classes.push('connected');
                else classes.push('not-connected');
                if (s.is_late) classes.push('late');

                const connectedAt = s.first_connected_at
                    ? formatTime(s.first_connected_at)
                    : '—';

                let statusText = '';
                if (!s.is_connected) {
                    statusText = 'Не подключён';
                } else if (s.is_late) {
                    statusText = `Опоздал · ${connectedAt}`;
                } else {
                    statusText = `Подключён · ${connectedAt}`;
                }

                const iconsHtml = (s.icons || []).map(ic => `
            <span class="icon-badge" 
                  data-tooltip="${escapeHtml(ic.name)}"
                  onclick="removeIcon(${s.id}, ${ic.icon_id})">
                <span style="color: ${ic.color}">${ic.unicode_char}</span>
            </span>
        `).join('');

                return `
    <div class="${classes.join(' ')}" data-student-id="${s.id}">
        <div class="student-row">
            <div class="student-status-dot"></div>
            <div class="student-name clickable"
                 onclick="toggleAttendance(${s.id})"
                 title="Нажмите, чтобы отметить/снять присутствие">
                ${escapeHtml(s.last_name)} ${escapeHtml(s.first_name)}
                ${s.patronymic ? '<br><span class="student-meta">' + escapeHtml(s.patronymic) + '</span>' : ''}
            </div>
        </div>
        <div class="student-meta">${statusText}</div>
        <div class="student-icons">
            ${iconsHtml}
            <span class="add-icon-btn" onclick="openIconModal(${s.id})" title="Добавить иконку">+</span>
        </div>
    </div>
`;
            }
            ).join('');
        }
        // ============================================================
        //  РЕНДЕР ЖУРНАЛА
        // ============================================================
        const EMOTION_EMOJI = {
                good: '😊', bad: '😞', sleepy: '😴',
                cool: '🔥', dislike: '👎', boring: '😑'
            };
            const EMOTION_LABEL = {
                good: 'Хорошее настроение', bad: 'Плохое настроение',
                sleepy: 'Не выспался', cool: 'Классно',
                dislike: 'Не нравится', boring: 'Скучно'
            };

            function renderJournal(emotions) {
                const list = document.getElementById('journalList');
                document.getElementById('emotionCount').textContent = `(${emotions.length})`;

                if (!emotions || emotions.length === 0) {
                    list.innerHTML = `
            <div class="empty-state">
                <div class="empty-icon">💭</div>
                <div>Пока нет эмоций</div>
            </div>
        `;
                    return;
                }

                list.innerHTML = emotions.map(e => {
                    const emoji = EMOTION_EMOJI[e.emotion] || '❓';
                    const label = EMOTION_LABEL[e.emotion] || e.emotion;

                    return `
            <div class="journal-item">
                <div class="journal-emoji">${emoji}</div>
                <div class="journal-content">
                    <div class="journal-student">
                        ${escapeHtml(e.last_name)} ${escapeHtml(e.first_name)}
                        <span style="font-weight:400;color:#a0a0c0;">· ${label}</span>
                    </div>
                    ${e.comment ? `<div class="journal-comment">${escapeHtml(e.comment)}</div>` : ''}
                </div>
                <div class="journal-time">${formatTime(e.created_at)}</div>
            </div>
        `;
                }).join('');
            }

            // ============================================================
            //  ТАЙМЕРЫ
            // ============================================================
            function updateTimers() {
                if (!lessonData || !lessonData.timings) return;

                const now = Math.floor(Date.now() / 1000 + serverTimeOffset / 1000);
                const t = lessonData.timings;

                // Текущее время
                const d = new Date(now * 1000);
                document.getElementById('currentTime').textContent =
                    String(d.getHours()).padStart(2, '0') + ':' +
                    String(d.getMinutes()).padStart(2, '0') + ':' +
                    String(d.getSeconds()).padStart(2, '0');

                const lesson = lessonData.lesson;

                // Прошло времени
                let elapsed = 0;
                if (lesson.status === 'active' && t.actual_start) {
                    elapsed = Math.max(0, now - t.actual_start);
                } else if (lesson.status === 'finished' && t.actual_start && t.actual_end) {
                    elapsed = Math.max(0, t.actual_end - t.actual_start);
                }
                document.getElementById('elapsedTimer').textContent = formatDuration(elapsed);

                // Остаток
                let remaining = 0;
                if (lesson.status === 'active' || lesson.status === 'created') {
                    remaining = Math.max(0, t.planned_end_at - now);
                }
                const remainingEl = document.getElementById('remainingTimer');
                remainingEl.textContent = formatDuration(remaining);

                // Цвет
                remainingEl.classList.remove('green', 'yellow', 'red', 'neutral');
                let level = 'neutral';
                if (lesson.status === 'finished') {
                    remainingEl.classList.add('neutral');
                    document.getElementById('remainingCaption').textContent = 'Урок завершён';
                } else if (lesson.status === 'created') {
                    const secondsToStart = t.seconds_until_autostart || 0;
                    remainingEl.textContent = formatDuration(secondsToStart);
                    document.getElementById('remainingCaption').textContent = 'До автостарта';
                    if (secondsToStart > 30 * 60) level = 'green';
                    else if (secondsToStart > 15 * 60) level = 'yellow';
                    else level = 'red';
                    remainingEl.classList.add(level);
                } else {
                    const minutesRemaining = remaining / 60;
                    if (minutesRemaining > 30) {
                        level = 'green';
                        document.getElementById('remainingCaption').textContent = 'До конца';
                    } else if (minutesRemaining > 15) {
                        level = 'yellow';
                        document.getElementById('remainingCaption').textContent = '⚠️ Скоро конец';
                    } else {
                        level = 'red';
                        document.getElementById('remainingCaption').textContent = '🔴 Заканчивается';
                    }
                    remainingEl.classList.add(level);
                }

                // Проверка уведомлений
                checkTimeNotification(lesson, remaining, level);
            }

            function checkTimeNotification(lesson, remaining, level) {
                if (lesson.status !== 'active') {
                    lastNotifLevel = null;
                    return;
                }

                const minutesRemaining = remaining / 60;
                const now = Date.now();
                const minutesSinceLast = (now - lastNotifShownAt) / 60000;

                let shouldShow = false;
                let interval = 0;

                if (level === 'green') {
                    interval = 15;
                } else if (level === 'yellow') {
                    interval = 10;
                } else if (level === 'red') {
                    interval = 5;
                }

                // Уведомление показываем, когда:
                // - сменился уровень
                // - или прошло указанное число минут с последнего показа
                if (level !== lastNotifLevel) {
                    shouldShow = true;
                } else if (minutesSinceLast >= interval) {
                    shouldShow = true;
                }

                if (shouldShow) {
                    showTimeNotification(level, Math.round(minutesRemaining));
                    lastNotifLevel = level;
                    lastNotifShownAt = now;
                }
            }

            function showTimeNotification(level, minutes) {
                const notif = document.getElementById('timeNotification');
                notif.className = 'time-notification ' + level;

                let text = '';
                if (level === 'green') text = `⏱️ Осталось ${minutes} мин`;
                else if (level === 'yellow') text = `⚠️ Осталось ${minutes} мин — скоро конец!`;
                else if (level === 'red') text = `🔴 Внимание! Осталось ${minutes} мин`;

                notif.textContent = text;
                notif.classList.add('show');

                clearTimeout(notifTimerId);
                notifTimerId = setTimeout(() => {
                    notif.classList.remove('show');
                }, 8000);
            }

            // ============================================================
            //  ФОРМАТИРОВАНИЕ
            // ============================================================
            function formatDuration(seconds) {
                seconds = Math.max(0, Math.floor(seconds));
                const h = Math.floor(seconds / 3600);
                const m = Math.floor((seconds % 3600) / 60);
                const s = seconds % 60;

                if (h > 0) {
                    return `${h}:${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
                }
                return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
            }

            function formatTime(datetimeStr) {
                if (!datetimeStr) return '—';
                const d = new Date(datetimeStr.replace(' ', 'T'));
                return String(d.getHours()).padStart(2, '0') + ':' +
                    String(d.getMinutes()).padStart(2, '0');
            }

            function escapeHtml(text) {
                const div = document.createElement('div');
                div.textContent = text == null ? '' : text;
                return div.innerHTML;
            }

            // ============================================================
            //  ДЕЙСТВИЯ УЧИТЕЛЯ
            // ============================================================

            async function toggleAttendance(studentId) {
                // Не даём менять после завершения урока
                if (lessonData && lessonData.lesson.status === 'finished') {
                    showToast('Урок завершён — присутствие менять нельзя', true);
                    return;
                }

                const card = document.querySelector(`.student-card[data-student-id="${studentId}"]`);
                if (card) card.classList.add('toggling');

                try {
                    const res = await apiCall('toggle_attendance', { student_id: studentId }, 'POST');
                    if (res.success) {
                        showToast(res.is_connected ? '✓ Присутствие отмечено' : '✓ Отметка снята');
                        await refreshState();
                    } else {
                        showToast(res.error || 'Ошибка', true);
                    }
                } catch (err) {
                    console.error('toggleAttendance error:', err);
                    showToast('Ошибка сети', true);
                } finally {
                    if (card) card.classList.remove('toggling');
                }
            }

            async function startLesson() {
                if (!confirm('Начать урок?')) return;
                const res = await apiCall('start', {}, 'POST');
                if (res.success) {
                    showToast('✓ Урок запущен');
                    refreshState();
                } else {
                    showToast(res.error || 'Ошибка', true);
                }
            }

            async function finishLesson() {
                if (!confirm('Завершить урок? Ученики больше не смогут подключиться.')) return;
                const res = await apiCall('finish', {}, 'POST');
                if (res.success) {
                    showToast('✓ Урок завершён');
                    refreshState();
                } else {
                    showToast(res.error || 'Ошибка', true);
                }
            }

            function openExtendModal() {
                document.getElementById('extendModal').classList.add('active');
            }

            function closeExtendModal() {
                document.getElementById('extendModal').classList.remove('active');
            }

            function setExtend(min) {
                document.getElementById('extendMinutes').value = min;
            }

            async function doExtend() {
                const minutes = parseInt(document.getElementById('extendMinutes').value);
                if (!minutes || minutes < 1) {
                    showToast('Укажите число минут', true);
                    return;
                }

                const res = await apiCall('extend', { minutes }, 'POST');
                if (res.success) {
                    showToast(`✓ ${res.message}`);
                    closeExtendModal();
                    refreshState();
                } else {
                    showToast(res.error || 'Ошибка', true);
                }
            }

            // ============================================================
            //  ИКОНКИ
            // ============================================================
            function openIconModal(studentId) {
                currentStudentId = studentId;

                const icons = window.allIconsData || [];
                const container = document.getElementById('iconsSelector');

                // Находим уже назначенные иконки этого ученика
                const student = lessonData.students.find(s => s.id === studentId);
                const assignedIds = student ? student.icons.map(i => i.icon_id) : [];

                container.innerHTML = icons.map(ic => {
                    const selected = assignedIds.includes(ic.id);
                    return `
            <div class="selector-icon ${selected ? 'selected' : ''}"
                 data-icon-id="${ic.id}"
                 onclick="toggleStudentIcon(${ic.id})">
                <span class="selector-emoji" style="color: ${ic.color}">${ic.unicode_char}</span>
            </div>
        `;
                }).join('');

                document.getElementById('iconSelectorModal').classList.add('active');
            }

            function closeIconModal() {
                document.getElementById('iconSelectorModal').classList.remove('active');
                currentStudentId = null;
            }

            async function toggleStudentIcon(iconId) {
                if (!currentStudentId) return;

                const student = lessonData.students.find(s => s.id === currentStudentId);
                const assigned = student.icons.some(i => i.icon_id === iconId);

                let res;
                if (assigned) {
                    res = await apiCall('remove_icon', { student_id: currentStudentId, icon_id: iconId }, 'POST');
                } else {
                    res = await apiCall('assign_icon', { student_id: currentStudentId, icon_id: iconId }, 'POST');
                }

                if (res.success) {
                    // Обновляем локально, чтобы не перезагружать весь список
                    const icon = window.allIconsData.find(i => i.id === iconId);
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
                    // Обновляем визуально селектор
                    const el = document.querySelector(`.selector-icon[data-icon-id="${iconId}"]`);
                    if (el) el.classList.toggle('selected');
                    // Обновляем карточку ученика
                    renderStudents(lessonData.students, window.allIconsData, lessonData.stats);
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
                    renderStudents(lessonData.students, window.allIconsData, lessonData.stats);
                } else {
                    showToast(res.error || 'Ошибка', true);
                }
            }

            // ============================================================
            //  ТОСТЫ
            // ============================================================
            function showToast(message, isError = false) {
                const existing = document.querySelector('.toast-message');
                if (existing) existing.remove();

                const toast = document.createElement('div');
                toast.className = 'toast-message';
                toast.style.background = isError ? '#f44336' : '#4caf50';
                toast.textContent = message;
                document.body.appendChild(toast);

                setTimeout(() => {
                    if (toast.parentNode) toast.remove();
                }, 2500);
            }

            // ============================================================
            //  ТАЙМЕРЫ (циклы)
            // ============================================================
            function startClock() {
                if (clockTimerId) clearInterval(clockTimerId);
                clockTimerId = setInterval(() => {
                    updateTimers();
                }, 1000);
            }

            function startRefreshTimer() {
                if (refreshTimerId) clearInterval(refreshTimerId);

                refreshCountdown = refreshIntervalSec;
                updateRefreshDisplay();

                refreshTimerId = setInterval(() => {
                    refreshCountdown--;
                    updateRefreshDisplay();

                    if (refreshCountdown <= 0) {
                        refreshCountdown = refreshIntervalSec;
                        refreshState();
                    }
                }, 1000);
            }

            function updateRefreshDisplay() {
                document.getElementById('refreshTimer').textContent = refreshCountdown;
            }

            // ============================================================
            //  ЗАКРЫТИЕ МОДАЛЬНЫХ ОКОН ПО ФОНУ
            // ============================================================
            document.getElementById('iconSelectorModal').addEventListener('click', function (e) {
                if (e.target === this) closeIconModal();
            });
            document.getElementById('extendModal').addEventListener('click', function (e) {
                if (e.target === this) closeExtendModal();
            });

            // ============================================================
            //  СТАРТ
            // ============================================================
            document.addEventListener('DOMContentLoaded', function () {
                refreshState().then(() => {
                    startClock();
                    startRefreshTimer();
                });
            });

            // Очистка при закрытии
            window.addEventListener('beforeunload', function () {
                if (clockTimerId) clearInterval(clockTimerId);
                if (refreshTimerId) clearInterval(refreshTimerId);
            });
    </script>
</body>

</html>