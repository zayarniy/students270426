<?php
require_once 'db_config.php';
// Без авторизации

$lessonId = isset($_GET['lesson_id']) ? (int)$_GET['lesson_id'] : 0;
$studentId = isset($_GET['student_id']) ? (int)$_GET['student_id'] : 0;

if (!$lessonId || !$studentId) {
    header('Location: lesson_join.php');
    exit;
}

// Проверяем, что ученик подключён
try {
    $stmt = $pdo->prepare("
        SELECT la.id, la.first_connected_at, la.is_late
        FROM lesson_attendance la
        WHERE la.lesson_id = ? AND la.student_id = ?
    ");
    $stmt->execute([$lessonId, $studentId]);
    $attendance = $stmt->fetch();

    if (!$attendance) {
        // Не подключён — отправляем на страницу подключения
        header('Location: lesson_join.php?lesson_id=' . $lessonId);
        exit;
    }
} catch (PDOException $e) {
    die("Ошибка: " . $e->getMessage());
}
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=yes">
    <title>Урок - Мои студенты</title>
    <link rel="icon" type="image/png" sizes="32x32" href="icon32.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            background: #f5f5f5;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            min-height: 100vh;
            padding-bottom: 30px;
        }

        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 1rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
        }

        .header-content {
            max-width: 700px;
            margin: 0 auto;
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
        }

        .header-title {
            font-size: 1.1rem;
            margin: 0;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .student-name-header {
            font-size: 0.85rem;
            opacity: 0.9;
        }

        .container-custom {
            max-width: 700px;
            margin: 0 auto;
            padding: 1rem;
        }

        /* Карточки */
        .card-custom {
            background: white;
            border-radius: 20px;
            padding: 1.25rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .card-title {
            font-size: 1rem;
            font-weight: 600;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 8px;
            color: #333;
        }

        /* Профиль */
        .profile-row {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 10px;
            flex-wrap: wrap;
        }

        .profile-avatar {
            width: 60px;
            height: 60px;
            border-radius: 50%;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 1.6rem;
            font-weight: 700;
            flex-shrink: 0;
        }

        .profile-info {
            flex: 1;
            min-width: 0;
        }

        .profile-name {
            font-weight: 700;
            font-size: 1.15rem;
            margin-bottom: 3px;
            word-wrap: break-word;
        }

        .profile-meta {
            font-size: 0.8rem;
            color: #666;
        }

        .status-badge {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            padding: 5px 14px;
            border-radius: 20px;
            font-size: 0.8rem;
            font-weight: 600;
            margin-top: 5px;
        }

        .status-ontime { background: #e8f5e9; color: #2e7d32; }
        .status-late { background: #fff3e0; color: #e65100; }

        /* Таймеры урока */
        .lesson-timers {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
        }

        .timer-card {
            background: #f8f9fa;
            border-radius: 16px;
            padding: 1rem;
            text-align: center;
        }

        .timer-value {
            font-family: 'Courier New', monospace;
            font-size: 1.8rem;
            font-weight: 700;
            line-height: 1.1;
        }

        .timer-value.green { color: #4caf50; }
        .timer-value.yellow { color: #fbc02d; }
        .timer-value.red { color: #f44336; }
        .timer-value.neutral { color: #667eea; }

        .timer-label {
            font-size: 0.75rem;
            color: #666;
            margin-top: 5px;
        }

        /* Иконки */
        .icons-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }

        .my-icon {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: #e8eaf6;
            border: 1px solid #667eea;
            border-radius: 20px;
            padding: 6px 14px;
            font-size: 1rem;
        }

        .my-icon .icon-emoji {
            font-size: 1.3rem;
        }

        .my-icon .icon-name {
            font-size: 0.8rem;
            color: #667eea;
        }

        .no-icons {
            color: #999;
            font-size: 0.9rem;
            font-style: italic;
        }

        /* Эмоции */
        .emotions-grid {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 10px;
            margin-bottom: 1rem;
        }

        .emotion-btn {
            background: #f8f9fa;
            border: 2px solid #e0e0e0;
            border-radius: 16px;
            padding: 12px 8px;
            cursor: pointer;
            transition: all 0.2s;
            text-align: center;
            font-family: inherit;
            color: #333;
        }

        .emotion-btn:hover:not(:disabled) {
            background: #e8eaf6;
            border-color: #667eea;
            transform: translateY(-2px);
        }

        .emotion-btn.selected {
            background: #667eea;
            border-color: #667eea;
            color: white;
        }

        .emotion-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .emotion-emoji {
            font-size: 2rem;
            display: block;
            margin-bottom: 4px;
        }

        .emotion-label {
            font-size: 0.75rem;
            font-weight: 500;
        }

        /* Поле комментария */
        .comment-field {
            width: 100%;
            padding: 12px;
            border: 2px solid #e0e0e0;
            border-radius: 12px;
            font-size: 0.95rem;
            font-family: inherit;
            resize: vertical;
            min-height: 70px;
            transition: all 0.2s;
        }

        .comment-field:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102,126,234,0.15);
        }

        .emoji-hint {
            font-size: 0.75rem;
            color: #999;
            margin-top: 5px;
            display: flex;
            align-items: center;
            gap: 5px;
            flex-wrap: wrap;
        }

        .emoji-hint .quick-emoji {
            background: #f0f0f0;
            border: none;
            padding: 2px 8px;
            border-radius: 10px;
            font-size: 1rem;
            cursor: pointer;
        }

        .emoji-hint .quick-emoji:hover {
            background: #e8eaf6;
        }

        /* Кнопки */
        .btn-submit-emotion {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 14px;
            font-size: 1rem;
            font-weight: 600;
            cursor: pointer;
            margin-top: 12px;
            transition: all 0.2s;
        }

        .btn-submit-emotion:hover:not(:disabled) {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(102,126,234,0.4);
        }

        .btn-submit-emotion:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }

        .cooldown-hint {
            text-align: center;
            font-size: 0.85rem;
            color: #ff9800;
            margin-top: 8px;
            font-weight: 600;
        }

        /* Уведомление об окончании */
        .lesson-finished {
            background: linear-gradient(135deg, #4caf50, #388e3c);
            color: white;
            border-radius: 20px;
            padding: 1.5rem;
            text-align: center;
            margin-bottom: 1rem;
        }

        .lesson-finished .big-icon {
            font-size: 3rem;
            margin-bottom: 0.5rem;
        }

        .lesson-finished h3 {
            font-size: 1.3rem;
            margin-bottom: 0.5rem;
        }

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
            box-shadow: 0 5px 20px rgba(0,0,0,0.4);
            animation: fadeInUp 0.3s ease;
            max-width: 90vw;
            text-align: center;
        }

        @keyframes fadeInUp {
            from { opacity: 0; transform: translateX(-50%) translateY(20px); }
            to { opacity: 1; transform: translateX(-50%) translateY(0); }
        }

        /* Таймер обновления */
        .refresh-widget {
            position: fixed;
            bottom: 15px;
            right: 15px;
            background: rgba(0,0,0,0.75);
            color: white;
            backdrop-filter: blur(10px);
            border-radius: 30px;
            padding: 8px 14px;
            display: flex;
            align-items: center;
            gap: 8px;
            font-size: 0.8rem;
            z-index: 1500;
            box-shadow: 0 4px 12px rgba(0,0,0,0.3);
        }

        .refresh-timer {
            font-weight: 700;
            color: #a8b4ff;
            background: rgba(102,126,234,0.3);
            padding: 2px 10px;
            border-radius: 15px;
            min-width: 35px;
            text-align: center;
        }

        .refresh-btn {
            background: #667eea;
            color: white;
            border: none;
            width: 30px;
            height: 30px;
            border-radius: 50%;
            font-size: 0.9rem;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
        }

        .refresh-btn:hover { background: #5568d3; }
        .refresh-btn.spinning { animation: spin 1s linear infinite; }

        @keyframes spin { to { transform: rotate(360deg); } }

        @media (max-width: 480px) {
            .emotions-grid { grid-template-columns: repeat(2, 1fr); }
            .timer-value { font-size: 1.5rem; }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <div class="header-title">
                <span>📚</span>
                <span id="lessonTitle">Урок</span>
            </div>
            <div class="student-name-header" id="studentNameHeader">—</div>
        </div>
    </div>

    <div class="container-custom">
        <!-- Профиль ученика -->
        <div class="card-custom">
            <div class="profile-row">
                <div class="profile-avatar" id="avatar">?</div>
                <div class="profile-info">
                    <div class="profile-name" id="profileName">—</div>
                    <div class="profile-meta" id="profileMeta">—</div>
                    <div id="statusBadgeContainer"></div>
                </div>
            </div>
        </div>

        <!-- Таймеры -->
        <div class="card-custom" id="timersCard">
            <div class="card-title">⏱️ Время урока</div>
            <div class="lesson-timers">
                <div class="timer-card">
                    <div class="timer-value neutral" id="elapsedTimer">00:00</div>
                    <div class="timer-label">Идёт урока</div>
                </div>
                <div class="timer-card">
                    <div class="timer-value neutral" id="remainingTimer">--:--</div>
                    <div class="timer-label" id="remainingLabel">До конца</div>
                </div>
            </div>
        </div>

        <!-- Мои иконки -->
        <div class="card-custom">
            <div class="card-title">🏆 Мои иконки</div>
            <div class="icons-grid" id="iconsGrid">
                <div class="no-icons">Пока нет иконок</div>
            </div>
        </div>

        <!-- Эмоции -->
        <div class="card-custom" id="emotionsCard">
            <div class="card-title">💭 Как вы себя чувствуете?</div>

            <div class="emotions-grid" id="emotionsGrid">
                <button class="emotion-btn" data-emotion="good">
                    <span class="emotion-emoji">😊</span>
                    <span class="emotion-label">Хорошее</span>
                </button>
                <button class="emotion-btn" data-emotion="bad">
                    <span class="emotion-emoji">😞</span>
                    <span class="emotion-label">Плохое</span>
                </button>
                <button class="emotion-btn" data-emotion="sleepy">
                    <span class="emotion-emoji">😴</span>
                    <span class="emotion-label">Не выспался</span>
                </button>
                <button class="emotion-btn" data-emotion="cool">
                    <span class="emotion-emoji">🔥</span>
                    <span class="emotion-label">Классно</span>
                </button>
                <button class="emotion-btn" data-emotion="dislike">
                    <span class="emotion-emoji">👎</span>
                    <span class="emotion-label">Не нравится</span>
                </button>
                <button class="emotion-btn" data-emotion="boring">
                    <span class="emotion-emoji">😑</span>
                    <span class="emotion-label">Скучно</span>
                </button>
            </div>

            <textarea class="comment-field" id="commentField"
                      placeholder="Можете добавить комментарий (необязательно)..."
                      maxlength="500"></textarea>

            <div class="emoji-hint">
                <span>Быстрые эмодзи:</span>
                <button type="button" class="quick-emoji" onclick="insertEmoji('👍')">👍</button>
                <button type="button" class="quick-emoji" onclick="insertEmoji('🔥')">🔥</button>
                <button type="button" class="quick-emoji" onclick="insertEmoji('❤️')">❤️</button>
                <button type="button" class="quick-emoji" onclick="insertEmoji('💯')">💯</button>
                <button type="button" class="quick-emoji" onclick="insertEmoji('😎')">😎</button>
                <button type="button" class="quick-emoji" onclick="insertEmoji('🤔')">🤔</button>
                <button type="button" class="quick-emoji" onclick="insertEmoji('💪')">💪</button>
                <button type="button" class="quick-emoji" onclick="insertEmoji('📚')">📚</button>
            </div>

            <button class="btn-submit-emotion" id="submitEmotionBtn" onclick="submitEmotion()" disabled>
                📤 Отправить эмоцию
            </button>
            <div class="cooldown-hint" id="cooldownHint" style="display:none;"></div>
        </div>
    </div>

    <!-- Таймер обновления -->
    <div class="refresh-widget">
        <span>Обновление</span>
        <span class="refresh-timer" id="refreshTimer">60</span>
        <button class="refresh-btn" id="refreshBtn" onclick="forceRefresh()">🔄</button>
    </div>

<script>
// ============================================================
//  КОНСТАНТЫ
// ============================================================
const LESSON_ID = <?php echo $lessonId; ?>;
const STUDENT_ID = <?php echo $studentId; ?>;
const API_URL = 'lesson_api.php';
const REFRESH_INTERVAL = 60;

// ============================================================
//  СОСТОЯНИЕ
// ============================================================
let lessonData = null;
let serverTimeOffset = 0;
let selectedEmotion = null;
let refreshCountdown = REFRESH_INTERVAL;
let refreshTimerId = null;
let clockTimerId = null;
let cooldownTimerId = null;
let canSendEmotion = true;

// ============================================================
//  AJAX
// ============================================================
async function apiCall(action, params = {}, method = 'GET') {
    const url = new URL(API_URL, window.location.href);

    if (method === 'GET') {
        url.searchParams.set('action', action);
        url.searchParams.set('lesson_id', LESSON_ID);
        Object.entries(params).forEach(([k, v]) => url.searchParams.set(k, v));
        const r = await fetch(url.toString());
        return await r.json();
    } else {
        const fd = new FormData();
        fd.append('action', action);
        fd.append('lesson_id', LESSON_ID);
        Object.entries(params).forEach(([k, v]) => fd.append(k, v));
        const r = await fetch(API_URL, { method: 'POST', body: fd });
        return await r.json();
    }
}

// ============================================================
//  ЗАГРУЗКА СОСТОЯНИЯ
// ============================================================
async function refreshState() {
    try {
        const data = await apiCall('student_state', { student_id: STUDENT_ID });

        if (!data.success) {
            showToast(data.error || 'Ошибка обновления', true);
            return;
        }

        lessonData = data;

        if (data.timings && data.timings.now) {
            serverTimeOffset = (data.timings.now * 1000) - Date.now();
        }

        renderProfile(data.student, data.lesson);
        renderIcons(data.icons);
        renderTimers();
        updateEmotionState(data.emotion);
    } catch (err) {
        console.error(err);
        showToast('Ошибка сети', true);
    }
}

function forceRefresh() {
    const btn = document.getElementById('refreshBtn');
    btn.classList.add('spinning');
    refreshCountdown = REFRESH_INTERVAL;
    updateRefreshDisplay();

    refreshState().finally(() => {
        setTimeout(() => btn.classList.remove('spinning'), 500);
    });
}

// ============================================================
//  РЕНДЕР ПРОФИЛЯ
// ============================================================
function renderProfile(student, lesson) {
    document.getElementById('lessonTitle').textContent = lesson.title;
    document.getElementById('studentNameHeader').textContent =
        `${student.last_name} ${student.first_name}`;

    document.getElementById('avatar').textContent = student.first_name.charAt(0).toUpperCase();
    document.getElementById('profileName').textContent =
        `${student.last_name} ${student.first_name}${student.patronymic ? ' ' + student.patronymic : ''}`;

    const connectedAt = student.first_connected_at ? formatTime(student.first_connected_at) : '—';
    document.getElementById('profileMeta').textContent =
        `${lesson.group_name || '—'} · Вход в ${connectedAt}`;

    const badgeContainer = document.getElementById('statusBadgeContainer');
    if (student.is_late) {
        badgeContainer.innerHTML = '<span class="status-badge status-late">🕐 Опоздал</span>';
    } else {
        badgeContainer.innerHTML = '<span class="status-badge status-ontime">✓ Вовремя</span>';
    }
}

// ============================================================
//  РЕНДЕР ИКОНОК
// ============================================================
function renderIcons(icons) {
    const grid = document.getElementById('iconsGrid');

    if (!icons || icons.length === 0) {
        grid.innerHTML = '<div class="no-icons">Пока нет иконок</div>';
        return;
    }

    grid.innerHTML = icons.map(ic => `
        <div class="my-icon" title="${escapeHtml(ic.name)}">
            <span class="icon-emoji" style="color: ${ic.color}">${ic.unicode_char}</span>
            <span class="icon-name">${escapeHtml(ic.name)}</span>
        </div>
    `).join('');
}

// ============================================================
//  ТАЙМЕРЫ
// ============================================================
function renderTimers() {
    if (!lessonData || !lessonData.timings) return;

    const now = Math.floor(Date.now() / 1000 + serverTimeOffset / 1000);
    const t = lessonData.timings;
    const lesson = lessonData.lesson;

    // Прошло
    let elapsed = 0;
    if (lesson.status === 'active' && t.actual_start) {
        elapsed = Math.max(0, now - t.actual_start);
    } else if (lesson.status === 'finished' && t.actual_start && t.actual_end) {
        elapsed = Math.max(0, t.actual_end - t.actual_start);
    }

    document.getElementById('elapsedTimer').textContent = formatDuration(elapsed);

    // Осталось
    const remainingEl = document.getElementById('remainingTimer');
    const labelEl = document.getElementById('remainingLabel');

    remainingEl.classList.remove('green', 'yellow', 'red', 'neutral');

    if (lesson.status === 'finished') {
        remainingEl.textContent = '✓';
        labelEl.textContent = 'Урок завершён';
        remainingEl.classList.add('green');
        // Скрываем карточку эмоций
        document.getElementById('emotionsCard').style.display = 'none';

        // Показываем сообщение о завершении (один раз)
        if (!document.getElementById('finishedBanner')) {
            const banner = document.createElement('div');
            banner.id = 'finishedBanner';
            banner.className = 'lesson-finished';
            banner.innerHTML = `
                <div class="big-icon">✅</div>
                <h3>Урок завершён</h3>
                <p>Спасибо за участие!</p>
            `;
            document.querySelector('.container-custom').prepend(banner);
        }
        return;
    }

    let remaining = 0;
    if (lesson.status === 'active' || lesson.status === 'created') {
        remaining = Math.max(0, t.planned_end_at - now);
    }

    const minutesRemaining = remaining / 60;
    remainingEl.textContent = formatDuration(remaining);

    if (minutesRemaining > 30) {
        remainingEl.classList.add('green');
        labelEl.textContent = 'До конца';
    } else if (minutesRemaining > 15) {
        remainingEl.classList.add('yellow');
        labelEl.textContent = '⚠️ Скоро конец';
    } else {
        remainingEl.classList.add('red');
        labelEl.textContent = '🔴 Заканчивается';
    }
}

// ============================================================
//  ЭМОЦИИ
// ============================================================
document.querySelectorAll('.emotion-btn').forEach(btn => {
    btn.addEventListener('click', function() {
        if (this.disabled || !canSendEmotion) return;

        // Снять выделение со всех
        document.querySelectorAll('.emotion-btn').forEach(b => b.classList.remove('selected'));

        // Выделить текущую
        this.classList.add('selected');
        selectedEmotion = this.dataset.emotion;

        // Включить кнопку отправки
        document.getElementById('submitEmotionBtn').disabled = !selectedEmotion;
    });
});

function insertEmoji(emoji) {
    const field = document.getElementById('commentField');
    const start = field.selectionStart;
    const end = field.selectionEnd;
    const text = field.value;

    field.value = text.slice(0, start) + emoji + text.slice(end);
    field.selectionStart = field.selectionEnd = start + emoji.length;
    field.focus();
}

async function submitEmotion() {
    if (!selectedEmotion || !canSendEmotion) return;

    const comment = document.getElementById('commentField').value.trim();
    const btn = document.getElementById('submitEmotionBtn');

    btn.disabled = true;
    btn.textContent = '⏳ Отправка...';

    try {
        const res = await apiCall('send_emotion', {
            student_id: STUDENT_ID,
            emotion: selectedEmotion,
            comment: comment
        }, 'POST');

        if (res.success) {
            showToast('✓ Эмоция отправлена!', false);

            // Сброс
            document.querySelectorAll('.emotion-btn').forEach(b => {
                b.classList.remove('selected');
                b.disabled = true;
            });
            document.getElementById('commentField').value = '';
            selectedEmotion = null;

            // Блокировка на минуту
            startCooldown(60);
        } else {
            showToast(res.error || 'Ошибка', true);
            btn.disabled = false;
            btn.textContent = '📤 Отправить эмоцию';
        }
    } catch (err) {
        console.error(err);
        showToast('Ошибка сети', true);
        btn.disabled = false;
        btn.textContent = '📤 Отправить эмоцию';
    }
}

function startCooldown(seconds) {
    canSendEmotion = false;

    const hint = document.getElementById('cooldownHint');
    const btn = document.getElementById('submitEmotionBtn');

    btn.disabled = true;
    btn.textContent = '⏳ Подождите...';

    if (cooldownTimerId) clearInterval(cooldownTimerId);

    let remaining = seconds;
    hint.style.display = 'block';
    hint.textContent = `⏱️ Следующую эмоцию можно отправить через ${remaining} сек`;

    cooldownTimerId = setInterval(() => {
        remaining--;
        if (remaining <= 0) {
            clearInterval(cooldownTimerId);
            canSendEmotion = true;
            hint.style.display = 'none';
            btn.disabled = !selectedEmotion;
            btn.textContent = '📤 Отправить эмоцию';

            document.querySelectorAll('.emotion-btn').forEach(b => b.disabled = false);
        } else {
            hint.textContent = `⏱️ Следующую эмоцию можно отправить через ${remaining} сек`;
        }
    }, 1000);
}

function updateEmotionState(emotionState) {
    if (!emotionState) return;

    if (!emotionState.can_send && emotionState.seconds_until_next > 0) {
        // Если уже на кулдауне — показываем
        if (canSendEmotion) {
            startCooldown(emotionState.seconds_until_next);
        }
    } else {
        // Можно отправлять
        if (!canSendEmotion) {
            canSendEmotion = true;
            document.getElementById('cooldownHint').style.display = 'none';
        }
    }
}

// ============================================================
//  УТИЛИТЫ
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
    if (text == null) return '';
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

function showToast(message, isError = false) {
    const existing = document.querySelector('.toast-message');
    if (existing) existing.remove();

    const toast = document.createElement('div');
    toast.className = 'toast-message';
    toast.style.background = isError ? '#f44336' : '#4caf50';
    toast.textContent = message;
    document.body.appendChild(toast);

    setTimeout(() => toast.remove(), 3000);
}

// ============================================================
//  ТАЙМЕРЫ ОБНОВЛЕНИЯ
// ============================================================
function startClock() {
    if (clockTimerId) clearInterval(clockTimerId);
    clockTimerId = setInterval(renderTimers, 1000);
}

function startRefreshTimer() {
    if (refreshTimerId) clearInterval(refreshTimerId);
    refreshCountdown = REFRESH_INTERVAL;
    updateRefreshDisplay();

    refreshTimerId = setInterval(() => {
        refreshCountdown--;
        updateRefreshDisplay();

        if (refreshCountdown <= 0) {
            refreshCountdown = REFRESH_INTERVAL;
            refreshState();
        }
    }, 1000);
}

function updateRefreshDisplay() {
    document.getElementById('refreshTimer').textContent = refreshCountdown;
}

// ============================================================
//  СТАРТ
// ============================================================
document.addEventListener('DOMContentLoaded', function () {
    refreshState().then(() => {
        startClock();
        startRefreshTimer();
    });
});

window.addEventListener('beforeunload', function () {
    if (clockTimerId) clearInterval(clockTimerId);
    if (refreshTimerId) clearInterval(refreshTimerId);
    if (cooldownTimerId) clearInterval(cooldownTimerId);
});
</script>
</body>
</html>