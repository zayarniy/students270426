<?php
require_once 'db_config.php';
// ВАЖНО: не требуем авторизации
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=yes">
    <title>Подключение к уроку - Мои студенты</title>
    <link rel="icon" type="image/png" sizes="32x32" href="icon32.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
            min-height: 100vh;
            padding: 1rem;
        }

        .join-container {
            max-width: 500px;
            margin: 0 auto;
        }

        .join-header {
            text-align: center;
            color: white;
            padding: 2rem 1rem;
        }

        .join-header .icon {
            font-size: 4rem;
            margin-bottom: 0.5rem;
        }

        .join-header h1 {
            font-size: 1.6rem;
            margin-bottom: 0.3rem;
        }

        .join-header p {
            font-size: 0.9rem;
            opacity: 0.85;
        }

        .card-glass {
            background: rgba(255,255,255,0.98);
            border-radius: 24px;
            padding: 1.5rem;
            box-shadow: 0 20px 60px rgba(0,0,0,0.25);
            margin-bottom: 1rem;
        }

        .step-title {
            font-weight: 600;
            font-size: 1rem;
            color: #667eea;
            margin-bottom: 1rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        /* Список уроков */
        .lessons-list {
            display: flex;
            flex-direction: column;
            gap: 10px;
            max-height: 400px;
            overflow-y: auto;
        }

        .lesson-item {
            background: #f8f9fa;
            border: 2px solid #e0e0e0;
            border-radius: 16px;
            padding: 12px 16px;
            cursor: pointer;
            transition: all 0.2s;
            position: relative;
        }

        .lesson-item:hover {
            background: #e8eaf6;
            border-color: #667eea;
            transform: translateY(-2px);
        }

        .lesson-item.selected {
            background: #e8eaf6;
            border-color: #667eea;
            box-shadow: 0 4px 12px rgba(102,126,234,0.3);
        }

        .lesson-item .title {
            font-weight: 600;
            font-size: 1rem;
            color: #333;
            margin-bottom: 5px;
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }

        .lesson-item .meta {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            font-size: 0.8rem;
            color: #666;
        }

        .status-pill {
            padding: 2px 10px;
            border-radius: 12px;
            font-size: 0.7rem;
            font-weight: 600;
        }

        .status-created { background: #ff9800; color: white; }
        .status-active { background: #4caf50; color: white; }

        /* Список студентов */
        .students-list {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
            gap: 8px;
            max-height: 350px;
            overflow-y: auto;
        }

        .student-btn {
            background: #f8f9fa;
            border: 2px solid #e0e0e0;
            border-radius: 12px;
            padding: 10px 12px;
            cursor: pointer;
            transition: all 0.2s;
            text-align: left;
            font-size: 0.9rem;
            font-family: inherit;
            color: #333;
        }

        .student-btn:hover {
            background: #e8eaf6;
            border-color: #667eea;
        }

        .student-btn.selected {
            background: #667eea;
            border-color: #667eea;
            color: white;
        }

        /* Ввод кода */
        .code-input-wrapper {
            display: flex;
            gap: 10px;
            justify-content: center;
            margin: 1rem 0;
        }

        .code-input {
            width: 60px;
            height: 70px;
            border: 2px solid #ddd;
            border-radius: 12px;
            font-size: 2rem;
            font-weight: 700;
            text-align: center;
            text-transform: uppercase;
            font-family: 'Courier New', monospace;
            color: #667eea;
            transition: all 0.2s;
        }

        .code-input:focus {
            outline: none;
            border-color: #667eea;
            box-shadow: 0 0 0 4px rgba(102,126,234,0.15);
        }

        .code-input.filled {
            background: #e8eaf6;
            border-color: #667eea;
        }

        /* Кнопки */
        .btn-primary-custom {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 14px;
            font-size: 1.05rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }

        .btn-primary-custom:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 20px rgba(102,126,234,0.4);
            color: white;
        }

        .btn-primary-custom:disabled {
            opacity: 0.5;
            cursor: not-allowed;
            transform: none;
            box-shadow: none;
        }

        .btn-secondary-custom {
            width: 100%;
            padding: 10px;
            background: transparent;
            color: #667eea;
            border: 2px solid #667eea;
            border-radius: 14px;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s;
            margin-top: 8px;
        }

        .btn-secondary-custom:hover {
            background: #e8eaf6;
        }

        /* Индикатор загрузки */
        .loading {
            text-align: center;
            padding: 2rem;
            color: #999;
        }

        .spinner {
            display: inline-block;
            width: 32px;
            height: 32px;
            border: 3px solid #e0e0e0;
            border-top-color: #667eea;
            border-radius: 50%;
            animation: spin 1s linear infinite;
        }

        @keyframes spin { to { transform: rotate(360deg); } }

        /* Пустое состояние */
        .empty-state {
            text-align: center;
            padding: 2rem 1rem;
            color: #999;
        }

        .empty-state .icon { font-size: 3rem; margin-bottom: 0.5rem; }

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

        .hidden { display: none !important; }

        @media (max-width: 480px) {
            .code-input {
                width: 55px;
                height: 65px;
                font-size: 1.8rem;
            }
            .students-list {
                grid-template-columns: 1fr;
            }
        }
    </style>
</head>
<body>
    <div class="join-container">
        <div class="join-header">
            <div class="icon">📚</div>
            <h1>Подключение к уроку</h1>
            <p>Выберите урок, себя и введите код</p>
        </div>

        <!-- ШАГ 1: Выбор урока -->
        <div class="card-glass" id="step1">
            <div class="step-title">1️⃣ Выберите урок</div>
            <div id="lessonsContainer">
                <div class="loading"><div class="spinner"></div></div>
            </div>
        </div>

        <!-- ШАГ 2: Выбор ученика -->
        <div class="card-glass hidden" id="step2">
            <div class="step-title">2️⃣ Кто вы?</div>
            <div class="students-list" id="studentsContainer"></div>
            <button class="btn-secondary-custom" onclick="backToStep1()">← Назад к урокам</button>
        </div>

        <!-- ШАГ 3: Ввод кода -->
        <div class="card-glass hidden" id="step3">
            <div class="step-title">3️⃣ Введите код урока</div>
            <div style="text-align:center;margin-bottom:1rem;">
                <div style="font-size:0.85rem;color:#666;">
                    Урок: <strong id="selectedLessonTitle"></strong>
                </div>
                <div style="font-size:0.85rem;color:#666;">
                    Ученик: <strong id="selectedStudentName"></strong>
                </div>
            </div>
            <div class="code-input-wrapper">
                <input type="text" class="code-input" maxlength="1" data-index="0" inputmode="text" autocomplete="off">
                <input type="text" class="code-input" maxlength="1" data-index="1" inputmode="text" autocomplete="off">
                <input type="text" class="code-input" maxlength="1" data-index="2" inputmode="text" autocomplete="off">
                <input type="text" class="code-input" maxlength="1" data-index="3" inputmode="text" autocomplete="off">
            </div>
            <div style="text-align:center;font-size:0.8rem;color:#999;margin-bottom:1rem;">
                Код покажет учитель на экране
            </div>
            <button class="btn-primary-custom" id="joinBtn" onclick="doJoin()" disabled>
                🚀 Подключиться к уроку
            </button>
            <button class="btn-secondary-custom" onclick="backToStep2()">← Назад к выбору ученика</button>
        </div>
    </div>

<script>
// ============================================================
//  СОСТОЯНИЕ
// ============================================================
let lessons = [];
let students = [];
let selectedLesson = null;
let selectedStudent = null;
let autoRefreshId = null;

const API_URL = 'lesson_api.php';

// ============================================================
//  ЗАГРУЗКА СПИСКА УРОКОВ
// ============================================================
async function loadLessons() {
    try {
        const response = await fetch(`${API_URL}?action=list_active`);
        const data = await response.json();

        if (!data.success) {
            showError('Ошибка загрузки уроков');
            return;
        }

        lessons = data.lessons;
        renderLessons();
    } catch (err) {
        console.error(err);
        showError('Ошибка сети');
    }
}

function renderLessons() {
    const container = document.getElementById('lessonsContainer');

    if (lessons.length === 0) {
        container.innerHTML = `
            <div class="empty-state">
                <div class="icon">📭</div>
                <div>Нет активных уроков</div>
                <div style="font-size:0.8rem;margin-top:5px;">Страница обновляется автоматически</div>
            </div>
        `;
        return;
    }

    container.innerHTML = '<div class="lessons-list">' + lessons.map(l => {
        const statusClass = l.status === 'active' ? 'status-active' : 'status-created';
        const statusText = l.status === 'active' ? '🟢 Идёт' : '⏳ Ожидание';

        const dateStr = l.event_date;
        const timeStr = l.event_time ? l.event_time.substring(0, 5) : '';
        const [y, m, d] = dateStr.split('-');
        const displayDate = `${d}.${m}.${y}`;

        return `
            <div class="lesson-item" onclick="selectLesson(${l.id})">
                <div class="title">
                    ${escapeHtml(l.title)}
                    <span class="status-pill ${statusClass}">${statusText}</span>
                </div>
                <div class="meta">
                    <span>📅 ${displayDate}${timeStr ? ' ⏰ ' + timeStr : ''}</span>
                    <span>⏱️ ${l.duration} мин</span>
                    <span>👥 ${escapeHtml(l.group_name || '—')}</span>
                </div>
            </div>
        `;
    }).join('') + '</div>';
}

// ============================================================
//  ВЫБОР УРОКА → ЗАГРУЗКА УЧЕНИКОВ
// ============================================================
async function selectLesson(lessonId) {
    selectedLesson = lessons.find(l => l.id === lessonId);
    if (!selectedLesson) return;

    // Загружаем учеников группы
    try {
        const response = await fetch(`lesson_api.php?action=list_active`); // уже есть
        // Проще: отдельный эндпоинт. Но у нас нет. Используем student_join логику отдельно.
        // Загружаем учеников через отдельный AJAX — добавим в API позже.
        // А пока используем прямой запрос:
        const r2 = await fetch(`lesson_api.php?action=list_students&group_id=${selectedLesson.group_id}`);
        // ^ так как у нас нет list_students в API, оставим fallback на встроенный скрипт
        // Здесь мы отобразим учеников через встроенный вызов
        // См. ниже: добавлен эндпоинт list_students
        const data = await r2.json();

        if (!data.success) {
            showError(data.error || 'Ошибка загрузки учеников');
            return;
        }

        students = data.students;
        renderStudents();
        showStep(2);
    } catch (err) {
        console.error(err);
        showError('Ошибка сети');
    }
}

function renderStudents() {
    const container = document.getElementById('studentsContainer');

    if (students.length === 0) {
        container.innerHTML = `
            <div class="empty-state">
                <div class="icon">👨‍🎓</div>
                <div>В группе нет учеников</div>
            </div>
        `;
        return;
    }

    container.innerHTML = students.map(s => `
        <button class="student-btn" onclick="selectStudent(${s.id})">
            ${escapeHtml(s.last_name)} ${escapeHtml(s.first_name)}
            ${s.patronymic ? '<br><small style="opacity:0.7;">' + escapeHtml(s.patronymic) + '</small>' : ''}
        </button>
    `).join('');
}

// ============================================================
//  ВЫБОР УЧЕНИКА → ШАГ 3
// ============================================================
function selectStudent(studentId) {
    selectedStudent = students.find(s => s.id === studentId);
    if (!selectedStudent) return;

    // Подсвечиваем выбранного
    document.querySelectorAll('.student-btn').forEach(btn => btn.classList.remove('selected'));
    event.target.closest('.student-btn').classList.add('selected');

    // Заполняем данные
    document.getElementById('selectedLessonTitle').textContent = selectedLesson.title;
    document.getElementById('selectedStudentName').textContent =
        `${selectedStudent.last_name} ${selectedStudent.first_name}`;

    // Небольшая задержка для визуального эффекта
    setTimeout(() => {
        showStep(3);
        clearCodeInputs();
        document.querySelector('.code-input[data-index="0"]').focus();
    }, 200);
}

// ============================================================
//  ВВОД КОДА
// ============================================================
const codeInputs = document.querySelectorAll('.code-input');

codeInputs.forEach((input, idx) => {
    // Только заглавные латинские буквы
    input.addEventListener('input', function(e) {
        let val = this.value.toUpperCase().replace(/[^A-Z]/g, '');
        this.value = val.slice(0, 1);

        if (this.value) {
            this.classList.add('filled');
            if (idx < 3) codeInputs[idx + 1].focus();
            else this.blur();
        } else {
            this.classList.remove('filled');
        }
        checkCodeComplete();
    });

    // Обработка Backspace
    input.addEventListener('keydown', function(e) {
        if (e.key === 'Backspace' && !this.value && idx > 0) {
            codeInputs[idx - 1].focus();
            codeInputs[idx - 1].value = '';
            codeInputs[idx - 1].classList.remove('filled');
            checkCodeComplete();
        }
        if (e.key === 'Enter') {
            checkCodeComplete();
            if (!document.getElementById('joinBtn').disabled) doJoin();
        }
    });

    // Вставка из буфера
    input.addEventListener('paste', function(e) {
        e.preventDefault();
        const text = (e.clipboardData || window.clipboardData).getData('text')
            .toUpperCase().replace(/[^A-Z]/g, '').slice(0, 4);
        for (let i = 0; i < 4; i++) {
            codeInputs[i].value = text[i] || '';
            if (text[i]) codeInputs[i].classList.add('filled');
            else codeInputs[i].classList.remove('filled');
        }
        checkCodeComplete();
        const nextIdx = Math.min(text.length, 3);
        codeInputs[nextIdx].focus();
    });

    // Автофокус следующего при клике
    input.addEventListener('click', function() {
        this.select();
    });
});

function checkCodeComplete() {
    const code = Array.from(codeInputs).map(i => i.value).join('');
    document.getElementById('joinBtn').disabled = code.length !== 4;
}

function clearCodeInputs() {
    codeInputs.forEach(i => {
        i.value = '';
        i.classList.remove('filled');
    });
    checkCodeComplete();
}

function getCode() {
    return Array.from(codeInputs).map(i => i.value).join('');
}

// ============================================================
//  ПОДКЛЮЧЕНИЕ
// ============================================================
async function doJoin() {
    const code = getCode();
    if (code.length !== 4 || !selectedLesson || !selectedStudent) return;

    const btn = document.getElementById('joinBtn');
    btn.disabled = true;
    btn.innerHTML = '<span class="spinner" style="width:20px;height:20px;border-width:2px;"></span> Подключение...';

    try {
        const formData = new FormData();
        formData.append('action', 'student_join');
        formData.append('lesson_id', selectedLesson.id);
        formData.append('student_id', selectedStudent.id);
        formData.append('code', code);

        const response = await fetch(API_URL, {
            method: 'POST',
            body: formData
        });

        const data = await response.json();

        if (data.success) {
            // Переходим на страницу ученика
            window.location.href = `lesson_student.php?lesson_id=${selectedLesson.id}&student_id=${selectedStudent.id}`;
        } else {
            showToast(data.error || 'Не удалось подключиться', true);
            clearCodeInputs();
            codeInputs[0].focus();
            btn.disabled = false;
            btn.innerHTML = '🚀 Подключиться к уроку';
        }
    } catch (err) {
        console.error(err);
        showToast('Ошибка сети', true);
        btn.disabled = false;
        btn.innerHTML = '🚀 Подключиться к уроку';
    }
}

// ============================================================
//  НАВИГАЦИЯ ПО ШАГАМ
// ============================================================
function showStep(n) {
    document.getElementById('step1').classList.toggle('hidden', n !== 1);
    document.getElementById('step2').classList.toggle('hidden', n !== 2);
    document.getElementById('step3').classList.toggle('hidden', n !== 3);
    window.scrollTo({ top: 0, behavior: 'smooth' });
}

function backToStep1() {
    selectedLesson = null;
    selectedStudent = null;
    showStep(1);
    loadLessons();
}

function backToStep2() {
    selectedStudent = null;
    clearCodeInputs();
    showStep(2);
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

function showError(msg) {
    showToast(msg, true);
}

// ============================================================
//  СТАРТ
// ============================================================
document.addEventListener('DOMContentLoaded', function () {
    loadLessons();

    // Автообновление списка уроков раз в 30 сек (только на шаге 1)
    autoRefreshId = setInterval(() => {
        if (!document.getElementById('step1').classList.contains('hidden')) {
            loadLessons();
        }
    }, 30000);
});

// ============================================================
//  ЕСЛИ УРОК ПЕРЕДАН В URL — СРАЗУ ВЫБРАТЬ
// ============================================================
const urlParams = new URLSearchParams(window.location.search);
const preselectedLessonId = urlParams.get('lesson_id');

if (preselectedLessonId) {
    // Дождёмся загрузки уроков и выберем
    const checkInterval = setInterval(() => {
        if (lessons.length > 0) {
            clearInterval(checkInterval);
            const found = lessons.find(l => l.id == preselectedLessonId);
            if (found) selectLesson(found.id);
        }
    }, 200);
    // Таймаут на всякий случай
    setTimeout(() => clearInterval(checkInterval), 5000);
}
</script>
</body>
</html>