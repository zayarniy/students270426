<?php
require_once 'db_config.php';

// ============================================================
//  API МОДУЛЯ "УРОК"
//  Все ответы в формате JSON
// ============================================================

header('Content-Type: application/json; charset=utf-8');

// ---------- ВСПОМОГАТЕЛЬНЫЕ ФУНКЦИИ ----------

/**
 * Ответ в JSON и выход
 */
function jsonResponse($data, $code = 200)
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Ответ с ошибкой
 */
function jsonError($message, $code = 400)
{
    jsonResponse(['success' => false, 'error' => $message], $code);
}

/**
 * Ленивая проверка статусов всех уроков
 * - Автозапуск: created → active
 * - Автозавершение: active → finished
 */
function checkLessonStatuses($pdo)
{
    try {
        // Автозапуск
        $stmt = $pdo->query("
            SELECT l.id,
                   CONCAT(e.event_date, ' ', IFNULL(e.event_time, '00:00:00')) as event_start,
                   l.auto_start_minutes
            FROM lessons l
            JOIN calendar_events e ON l.event_id = e.id
            WHERE l.status = 'created'
        ");
        foreach ($stmt->fetchAll() as $row) {
            $startDT = strtotime($row['event_start']) + $row['auto_start_minutes'] * 60;
            if (time() >= $startDT) {
                $upd = $pdo->prepare("
                    UPDATE lessons 
                    SET status = 'active', actual_start = NOW() 
                    WHERE id = ? AND status = 'created'
                ");
                $upd->execute([$row['id']]);
            }
        }

        // Автозавершение
        $stmt = $pdo->query("
            SELECT l.id, l.extended_minutes, e.duration,
                   CONCAT(e.event_date, ' ', IFNULL(e.event_time, '00:00:00')) as event_start
            FROM lessons l
            JOIN calendar_events e ON l.event_id = e.id
            WHERE l.status = 'active'
        ");
        foreach ($stmt->fetchAll() as $row) {
            $endDT = strtotime($row['event_start'])
                + ($row['duration'] + $row['extended_minutes']) * 60;
            if (time() >= $endDT) {
                $upd = $pdo->prepare("
                    UPDATE lessons 
                    SET status = 'finished', actual_end = NOW() 
                    WHERE id = ? AND status = 'active'
                ");
                $upd->execute([$row['id']]);
            }
        }
    } catch (PDOException $e) {
        // Игнорируем
    }
}

/**
 * Получить урок по ID
 */
function getLesson($pdo, $lessonId)
{
    $stmt = $pdo->prepare("
        SELECT l.*, 
               e.title, e.description, e.event_date, e.event_time, e.duration, e.group_id,
               g.name as group_name,
               CONCAT(e.event_date, ' ', IFNULL(e.event_time, '00:00:00')) as event_start
        FROM lessons l
        JOIN calendar_events e ON l.event_id = e.id
        LEFT JOIN `groups` g ON e.group_id = g.id
        WHERE l.id = ?
    ");
    $stmt->execute([$lessonId]);
    return $stmt->fetch();
}

/**
 * Получить список учеников группы с иконками и посещаемостью
 */
function getLessonStudents($pdo, $lesson)
{
    $stmt = $pdo->prepare("
        SELECT s.id, s.last_name, s.first_name, s.patronymic, s.note,
               la.first_connected_at, la.last_seen_at, la.is_late
        FROM students s
        LEFT JOIN lesson_attendance la ON la.student_id = s.id AND la.lesson_id = ?
        WHERE s.group_id = ?
        ORDER BY s.last_name, s.first_name
    ");
    $stmt->execute([$lesson['id'], $lesson['group_id']]);
    $students = $stmt->fetchAll();

    if (empty($students))
        return [];

    $studentIds = array_column($students, 'id');
    $placeholders = implode(',', array_fill(0, count($studentIds), '?'));

    // Иконки учеников за это событие
    $stmt = $pdo->prepare("
        SELECT sih.student_id, sih.icon_id, i.unicode_char, i.name, i.color
        FROM student_icons_history sih
        JOIN icons i ON sih.icon_id = i.id
        WHERE sih.student_id IN ($placeholders) AND sih.event_id = ?
    ");
    $params = array_merge($studentIds, [$lesson['event_id']]);
    $stmt->execute($params);
    $icons = $stmt->fetchAll();

    $iconsByStudent = [];
    foreach ($icons as $icon) {
        $iconsByStudent[$icon['student_id']][] = [
            'icon_id' => $icon['icon_id'],
            'unicode_char' => $icon['unicode_char'],
            'name' => $icon['name'],
            'color' => $icon['color'],
        ];
    }

    // Собираем результат
    $result = [];
    foreach ($students as $s) {
        $result[] = [
            'id' => (int) $s['id'],
            'last_name' => $s['last_name'],
            'first_name' => $s['first_name'],
            'patronymic' => $s['patronymic'],
            'note' => $s['note'],
            'first_connected_at' => $s['first_connected_at'],
            'last_seen_at' => $s['last_seen_at'],
            'is_late' => (bool) $s['is_late'],
            'is_connected' => !empty($s['first_connected_at']),
            'icons' => $iconsByStudent[$s['id']] ?? [],
        ];
    }

    return $result;
}

/**
 * Получить журнал эмоций урока
 */
function getLessonEmotions($pdo, $lessonId, $limit = 100)
{
    $stmt = $pdo->prepare("
        SELECT le.id, le.student_id, le.emotion, le.comment, le.created_at,
               s.last_name, s.first_name, s.patronymic
        FROM lesson_emotions le
        JOIN students s ON le.student_id = s.id
        WHERE le.lesson_id = ?
        ORDER BY le.created_at DESC
        LIMIT ?
    ");
    $stmt->bindValue(1, $lessonId, PDO::PARAM_INT);
    $stmt->bindValue(2, $limit, PDO::PARAM_INT);
    $stmt->execute();
    return $stmt->fetchAll();
}

/**
 * Получить список всех активных иконок
 */
function getAllIcons($pdo)
{
    $stmt = $pdo->query("
        SELECT id, unicode_char, name, color
        FROM icons
        WHERE is_active = 1
        ORDER BY sort_order ASC, id ASC
    ");
    return $stmt->fetchAll();
}

/**
 * Рассчитать тайминги урока
 */
function getLessonTimings($lesson)
{
    $now = time();
    $eventStart = strtotime($lesson['event_start']);
    $duration = (int) $lesson['duration'];
    $extended = (int) $lesson['extended_minutes'];

    $autoStartAt = $eventStart + (int) $lesson['auto_start_minutes'] * 60;
    $plannedEndAt = $eventStart + ($duration + $extended) * 60;
    $lateThresholdAt = null;
    if ($lesson['actual_start']) {
        $lateThresholdAt = strtotime($lesson['actual_start']) + (int) $lesson['late_minutes'] * 60;
    }

    $result = [
        'now' => $now,
        'event_start' => $eventStart,
        'auto_start_at' => $autoStartAt,
        'planned_end_at' => $plannedEndAt,
        'actual_start' => $lesson['actual_start'] ? strtotime($lesson['actual_start']) : null,
        'actual_end' => $lesson['actual_end'] ? strtotime($lesson['actual_end']) : null,
        'late_threshold_at' => $lateThresholdAt,
        'duration_minutes' => $duration,
        'extended_minutes' => $extended,
        'late_minutes' => (int) $lesson['late_minutes'],
        'auto_start_minutes' => (int) $lesson['auto_start_minutes'],
    ];

    // Расчёт остатка времени
    if ($lesson['status'] === 'active' && $lesson['actual_start']) {
        $result['elapsed_seconds'] = $now - strtotime($lesson['actual_start']);
        $result['remaining_seconds'] = max(0, $plannedEndAt - $now);
    } elseif ($lesson['status'] === 'created') {
        $result['seconds_until_autostart'] = max(0, $autoStartAt - $now);
    } elseif ($lesson['status'] === 'finished') {
        $result['remaining_seconds'] = 0;
    }

    return $result;
}


// ============================================================
//  МАРШРУТИЗАЦИЯ
// ============================================================

$action = $_REQUEST['action'] ?? '';
$lessonId = isset($_REQUEST['lesson_id']) ? (int) $_REQUEST['lesson_id'] : 0;

// ---------- ПУБЛИЧНЫЕ (без авторизации) ----------

// Список активных/ожидающих уроков для страницы ученика
if ($action === 'list_active') {
    checkLessonStatuses($pdo);

    $stmt = $pdo->query("
        SELECT l.id, l.code, l.status,
               e.title, e.event_date, e.event_time, e.duration, e.group_id,
               g.name as group_name,
               (SELECT COUNT(*) FROM students s WHERE s.group_id = e.group_id) as total_students
        FROM lessons l
        JOIN calendar_events e ON l.event_id = e.id
        LEFT JOIN `groups` g ON e.group_id = g.id
        WHERE l.status IN ('created','active')
          AND e.event_date >= CURDATE() - INTERVAL 1 DAY
        ORDER BY e.event_date ASC, e.event_time ASC
    ");
    $lessons = $stmt->fetchAll();

    // Преобразуем типы
    foreach ($lessons as &$l) {
        $l['id'] = (int) $l['id'];
        $l['duration'] = (int) $l['duration'];
        $l['group_id'] = (int) $l['group_id'];
        $l['total_students'] = (int) $l['total_students'];
    }

    jsonResponse(['success' => true, 'lessons' => $lessons]);
}

// Список учеников группы (для страницы подключения)
if ($action === 'list_students') {
    $groupId = (int) ($_GET['group_id'] ?? 0);
    if (!$groupId)
        jsonError('Нет group_id');

    try {
        $stmt = $pdo->prepare("
            SELECT id, last_name, first_name, patronymic
            FROM students
            WHERE group_id = ?
            ORDER BY last_name, first_name
        ");
        $stmt->execute([$groupId]);
        $students = $stmt->fetchAll();

        foreach ($students as &$s) {
            $s['id'] = (int) $s['id'];
        }

        jsonResponse(['success' => true, 'students' => $students]);
    } catch (PDOException $e) {
        jsonError('Ошибка БД: ' . $e->getMessage(), 500);
    }
}

// Ученик подключается к уроку
if ($action === 'student_join') {
    checkLessonStatuses($pdo);

    $studentId = (int) ($_POST['student_id'] ?? 0);
    $code = strtoupper(trim($_POST['code'] ?? ''));

    if (!$lessonId || !$studentId || !$code) {
        jsonError('Заполните все поля');
    }

    $lesson = getLesson($pdo, $lessonId);
    if (!$lesson)
        jsonError('Урок не найден', 404);

    if ($lesson['code'] !== $code) {
        jsonError('Неверный код урока');
    }

    if ($lesson['status'] === 'finished') {
        jsonError('Урок уже завершён');
    }

    // Проверяем, что ученик из нужной группы
    $stmt = $pdo->prepare("SELECT id FROM students WHERE id = ? AND group_id = ?");
    $stmt->execute([$studentId, $lesson['group_id']]);
    if (!$stmt->fetch()) {
        jsonError('Вы не из этой группы');
    }

    // Определяем опоздание
    $isLate = false;
    if ($lesson['status'] === 'active' && $lesson['actual_start']) {
        $lateThreshold = strtotime($lesson['actual_start']) + (int) $lesson['late_minutes'] * 60;
        if (time() > $lateThreshold) {
            $isLate = true;
        }
    }

    // Проверяем, есть ли уже запись
    $stmt = $pdo->prepare("
        SELECT id, is_late FROM lesson_attendance 
        WHERE lesson_id = ? AND student_id = ?
    ");
    $stmt->execute([$lessonId, $studentId]);
    $existing = $stmt->fetch();

    if ($existing) {
        // Обновляем только last_seen_at (первое подключение сохраняется)
        $stmt = $pdo->prepare("
            UPDATE lesson_attendance 
            SET last_seen_at = NOW() 
            WHERE id = ?
        ");
        $stmt->execute([$existing['id']]);
        $isLate = (bool) $existing['is_late'];
    } else {
        // Первое подключение
        $stmt = $pdo->prepare("
            INSERT INTO lesson_attendance (lesson_id, student_id, first_connected_at, last_seen_at, is_late)
            VALUES (?, ?, NOW(), NOW(), ?)
        ");
        $stmt->execute([$lessonId, $studentId, $isLate ? 1 : 0]);

        // Если опоздал — назначаем иконку "late"
        if ($isLate) {
            $stmt = $pdo->prepare("
                INSERT IGNORE INTO student_icons_history (student_id, icon_id, event_id, assigned_by)
                SELECT ?, i.id, ?, 'Auto'
                FROM icons i
                WHERE i.code = 'late' AND i.is_active = 1
            ");
            $stmt->execute([$studentId, $lesson['event_id']]);
        }
    }

    // Сохраняем в сессию (чтобы ученик видел свой статус)
    if (!isset($_SESSION['lesson_student'])) {
        $_SESSION['lesson_student'] = [];
    }
    $_SESSION['lesson_student'][$lessonId] = $studentId;

    jsonResponse([
        'success' => true,
        'is_late' => $isLate,
        'status' => $lesson['status'],
    ]);
}

// Состояние урока для ученика
if ($action === 'student_state') {
    checkLessonStatuses($pdo);

    $studentId = (int) ($_REQUEST['student_id'] ?? 0);
    if (!$lessonId || !$studentId) {
        jsonError('Нет параметров');
    }

    $lesson = getLesson($pdo, $lessonId);
    if (!$lesson)
        jsonError('Урок не найден', 404);

    // Обновляем last_seen_at
    $stmt = $pdo->prepare("
        UPDATE lesson_attendance SET last_seen_at = NOW()
        WHERE lesson_id = ? AND student_id = ?
    ");
    $stmt->execute([$lessonId, $studentId]);

    // Данные ученика
    $stmt = $pdo->prepare("
        SELECT s.id, s.last_name, s.first_name, s.patronymic,
               la.first_connected_at, la.is_late
        FROM students s
        LEFT JOIN lesson_attendance la ON la.student_id = s.id AND la.lesson_id = ?
        WHERE s.id = ?
    ");
    $stmt->execute([$lessonId, $studentId]);
    $student = $stmt->fetch();

    if (!$student)
        jsonError('Ученик не найден', 404);

    // Иконки ученика за событие
    $stmt = $pdo->prepare("
        SELECT i.unicode_char, i.name, i.color
        FROM student_icons_history sih
        JOIN icons i ON sih.icon_id = i.id
        WHERE sih.student_id = ? AND sih.event_id = ?
        ORDER BY i.sort_order ASC
    ");
    $stmt->execute([$studentId, $lesson['event_id']]);
    $icons = $stmt->fetchAll();

    // Последняя эмоция ученика (для блокировки кнопки на 1 минуту)
    $stmt = $pdo->prepare("
        SELECT emotion, comment, created_at,
               TIMESTAMPDIFF(SECOND, created_at, NOW()) as seconds_ago
        FROM lesson_emotions
        WHERE lesson_id = ? AND student_id = ?
        ORDER BY created_at DESC
        LIMIT 1
    ");
    $stmt->execute([$lessonId, $studentId]);
    $lastEmotion = $stmt->fetch();

    $canSendEmotion = true;
    $secondsUntilNext = 0;
    if ($lastEmotion && $lastEmotion['seconds_ago'] < 60) {
        $canSendEmotion = false;
        $secondsUntilNext = 60 - (int) $lastEmotion['seconds_ago'];
    }

    jsonResponse([
        'success' => true,
        'student' => [
            'id' => (int) $student['id'],
            'last_name' => $student['last_name'],
            'first_name' => $student['first_name'],
            'patronymic' => $student['patronymic'],
            'first_connected_at' => $student['first_connected_at'],
            'is_late' => (bool) $student['is_late'],
        ],
        'icons' => $icons,
        'lesson' => [
            'id' => (int) $lesson['id'],
            'title' => $lesson['title'],
            'status' => $lesson['status'],
            'group_name' => $lesson['group_name'],
        ],
        'timings' => getLessonTimings($lesson),
        'emotion' => [
            'can_send' => $canSendEmotion,
            'seconds_until_next' => $secondsUntilNext,
            'last_emotion' => $lastEmotion ? [
                'emotion' => $lastEmotion['emotion'],
                'comment' => $lastEmotion['comment'],
                'created_at' => $lastEmotion['created_at'],
            ] : null,
        ],
    ]);
}

// Отправка эмоции
if ($action === 'send_emotion') {
    checkLessonStatuses($pdo);

    $studentId = (int) ($_POST['student_id'] ?? 0);
    $emotion = trim($_POST['emotion'] ?? '');
    $comment = trim($_POST['comment'] ?? '');

    if (!$lessonId || !$studentId || !$emotion) {
        jsonError('Заполните все поля');
    }

    // Разрешённые эмоции
    $allowed = ['good', 'bad', 'sleepy', 'cool', 'dislike', 'boring'];
    if (!in_array($emotion, $allowed)) {
        jsonError('Недопустимая эмоция');
    }

    // Ограничение комментария
    if (mb_strlen($comment) > 500) {
        $comment = mb_substr($comment, 0, 500);
    }

    $lesson = getLesson($pdo, $lessonId);
    if (!$lesson)
        jsonError('Урок не найден', 404);
    if ($lesson['status'] === 'finished')
        jsonError('Урок завершён');

    // Проверка: не отправлял ли эмоцию за последнюю минуту
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM lesson_emotions
        WHERE lesson_id = ? AND student_id = ?
          AND created_at > NOW() - INTERVAL 1 MINUTE
    ");
    $stmt->execute([$lessonId, $studentId]);
    if ($stmt->fetchColumn() > 0) {
        jsonError('Можно отправлять не чаще одной эмоции в минуту');
    }

    // Сохраняем
    $stmt = $pdo->prepare("
        INSERT INTO lesson_emotions (lesson_id, student_id, emotion, comment)
        VALUES (?, ?, ?, ?)
    ");
    $stmt->execute([$lessonId, $studentId, $emotion, $comment ?: null]);

    jsonResponse(['success' => true]);
}


// ---------- ТОЛЬКО ДЛЯ УЧИТЕЛЯ ----------

// Все действия ниже требуют авторизации
if (!isAuthenticated()) {
    jsonError('Не авторизован', 401);
}

// ============================================================
//  УПРАВЛЕНИЕ УРОКАМИ (просмотр/редактирование/удаление)
// ============================================================
  // Ручное переключение присутствия ученика (клик по имени)
if ($action === 'toggle_attendance') {
    $studentId = (int) ($_POST['student_id'] ?? 0);
    if (!$lessonId || !$studentId) {
        jsonError('Нет параметров');
    }

    $lesson = getLesson($pdo, $lessonId);
    if (!$lesson) {
        jsonError('Урок не найден', 404);
    }
    if ($lesson['status'] === 'finished') {
        jsonError('Урок завершён — нельзя менять присутствие');
    }

    // Проверяем, что ученик из группы урока
    $stmt = $pdo->prepare("SELECT id FROM students WHERE id = ? AND group_id = ?");
    $stmt->execute([$studentId, $lesson['group_id']]);
    if (!$stmt->fetch()) {
        jsonError('Ученик не из этой группы');
    }

    try {
        $stmt = $pdo->prepare("
            SELECT id, is_late FROM lesson_attendance
            WHERE lesson_id = ? AND student_id = ?
        ");
        $stmt->execute([$lessonId, $studentId]);
        $existing = $stmt->fetch();

        if ($existing) {
            // Был отмечен — снимаем отметку
            $stmt = $pdo->prepare("DELETE FROM lesson_attendance WHERE id = ?");
            $stmt->execute([$existing['id']]);

            // Убираем авто-иконку "late", если она была назначена автоматически
            $stmt = $pdo->prepare("
                DELETE FROM student_icons_history
                WHERE student_id = ? AND event_id = ?
                  AND assigned_by = 'Auto'
                  AND icon_id = (SELECT id FROM icons WHERE code = 'late' LIMIT 1)
            ");
            $stmt->execute([$studentId, $lesson['event_id']]);

            jsonResponse(['success' => true, 'is_connected' => false]);
        } else {
            // Отмечаем присутствие вручную
            $stmt = $pdo->prepare("
                INSERT INTO lesson_attendance
                    (lesson_id, student_id, first_connected_at, last_seen_at, is_late)
                VALUES (?, ?, NOW(), NOW(), 0)
            ");
            $stmt->execute([$lessonId, $studentId]);

            jsonResponse(['success' => true, 'is_connected' => true]);
        }
    } catch (PDOException $e) {
        jsonError('Ошибка БД: ' . $e->getMessage(), 500);
    }
}
// Получить полную информацию об уроке для просмотра
if ($action === 'view_full') {
    if (!$lessonId)
        jsonError('Нет ID урока');

    $lesson = getLesson($pdo, $lessonId);
    if (!$lesson)
        jsonError('Урок не найден', 404);

    $students = getLessonStudents($pdo, $lesson);
    $emotions = getLessonEmotions($pdo, $lessonId, 500);
    $icons = getAllIcons($pdo);

    // Статистика по эмоциям
    $emotionStats = [];
    $stmt = $pdo->prepare("
        SELECT emotion, COUNT(*) as cnt
        FROM lesson_emotions
        WHERE lesson_id = ?
        GROUP BY emotion
    ");
    $stmt->execute([$lessonId]);
    foreach ($stmt->fetchAll() as $row) {
        $emotionStats[$row['emotion']] = (int) $row['cnt'];
    }

    $attendanceCount = 0;
    $lateCount = 0;
    foreach ($students as $s) {
        if ($s['is_connected'])
            $attendanceCount++;
        if ($s['is_late'])
            $lateCount++;
    }

    jsonResponse([
        'success' => true,
        'lesson' => [
            'id' => (int) $lesson['id'],
            'event_id' => (int) $lesson['event_id'],
            'code' => $lesson['code'],
            'title' => $lesson['title'],
            'description' => $lesson['description'],
            'group_name' => $lesson['group_name'],
            'group_id' => (int) $lesson['group_id'],
            'status' => $lesson['status'],
            'event_date' => $lesson['event_date'],
            'event_time' => $lesson['event_time'],
            'duration' => (int) $lesson['duration'],
            'late_minutes' => (int) $lesson['late_minutes'],
            'auto_start_minutes' => (int) $lesson['auto_start_minutes'],
            'extended_minutes' => (int) $lesson['extended_minutes'],
            'actual_start' => $lesson['actual_start'],
            'actual_end' => $lesson['actual_end'],
            'created_at' => $lesson['created_at'],
        ],
        'students' => $students,
        'emotions' => $emotions,
        'emotion_stats' => $emotionStats,
        'all_icons' => $icons,
        'stats' => [
            'attendance_count' => $attendanceCount,
            'late_count' => $lateCount,
            'total_students' => count($students),
            'emotion_count' => count($emotions),
        ],
    ]);
}

// Редактирование урока
if ($action === 'update_lesson') {
    if (!$lessonId)
        jsonError('Нет ID урока');

    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $event_date = $_POST['event_date'] ?? '';
    $event_time = $_POST['event_time'] ?? '';
    $duration = (int) ($_POST['duration'] ?? 80);
    $group_id = (int) ($_POST['group_id'] ?? 0);
    $auto_start_minutes = (int) ($_POST['auto_start_minutes'] ?? 5);
    $late_minutes = (int) ($_POST['late_minutes'] ?? 10);

    if (!$title || !$event_date || !$event_time || !$group_id) {
        jsonError('Заполните обязательные поля');
    }

    if ($duration < 1 || $duration > 1440)
        jsonError('Неверная продолжительность');
    if ($auto_start_minutes < 0 || $auto_start_minutes > 120)
        jsonError('Неверное время автозапуска');
    if ($late_minutes < 0 || $late_minutes > 120)
        jsonError('Неверное время опоздания');

    try {
        $pdo->beginTransaction();

        $lesson = getLesson($pdo, $lessonId);
        if (!$lesson) {
            $pdo->rollBack();
            jsonError('Урок не найден', 404);
        }

        // Обновляем событие
        $stmt = $pdo->prepare("
            UPDATE calendar_events
            SET title = ?, description = ?, event_date = ?, event_time = ?, duration = ?, group_id = ?
            WHERE id = ?
        ");
        $stmt->execute([$title, $description, $event_date, $event_time, $duration, $group_id, $lesson['event_id']]);

        // Обновляем параметры урока
        $stmt = $pdo->prepare("
            UPDATE lessons
            SET auto_start_minutes = ?, late_minutes = ?
            WHERE id = ?
        ");
        $stmt->execute([$auto_start_minutes, $late_minutes, $lessonId]);

        $pdo->commit();
        jsonResponse(['success' => true, 'message' => 'Урок обновлён']);
    } catch (PDOException $e) {
        $pdo->rollBack();
        jsonError('Ошибка БД: ' . $e->getMessage(), 500);
    }
}

// Удаление урока (с событием)
if ($action === 'delete_lesson') {
    if (!$lessonId)
        jsonError('Нет ID урока');

    try {
        $lesson = getLesson($pdo, $lessonId);
        if (!$lesson)
            jsonError('Урок не найден', 404);

        $pdo->beginTransaction();

        // Удаляем урок (каскадно удалит attendance и emotions)
        $stmt = $pdo->prepare("DELETE FROM lessons WHERE id = ?");
        $stmt->execute([$lessonId]);

        // Удаляем событие
        $stmt = $pdo->prepare("DELETE FROM calendar_events WHERE id = ?");
        $stmt->execute([$lesson['event_id']]);

        $pdo->commit();
        jsonResponse(['success' => true, 'message' => 'Урок удалён']);
    } catch (PDOException $e) {
        $pdo->rollBack();
        jsonError('Ошибка БД: ' . $e->getMessage(), 500);
    }
}

// Сброс статуса урока (для тестирования или повторного запуска)
if ($action === 'reset_lesson') {
    if (!$lessonId)
        jsonError('Нет ID урока');

    try {
        // Очищаем attendance и emotions
        $stmt = $pdo->prepare("DELETE FROM lesson_attendance WHERE lesson_id = ?");
        $stmt->execute([$lessonId]);

        $stmt = $pdo->prepare("DELETE FROM lesson_emotions WHERE lesson_id = ?");
        $stmt->execute([$lessonId]);

        // Сбрасываем статус
        $stmt = $pdo->prepare("
            UPDATE lessons
            SET status = 'created', actual_start = NULL, actual_end = NULL, extended_minutes = 0
            WHERE id = ?
        ");
        $stmt->execute([$lessonId]);

        jsonResponse(['success' => true, 'message' => 'Урок сброшен']);
    } catch (PDOException $e) {
        jsonError('Ошибка БД: ' . $e->getMessage(), 500);
    }
}

// Генерация нового кода
if ($action === 'regenerate_code') {
    if (!$lessonId)
        jsonError('Нет ID урока');

    try {
        $newCode = generateLessonCode($pdo);
        $stmt = $pdo->prepare("UPDATE lessons SET code = ? WHERE id = ?");
        $stmt->execute([$newCode, $lessonId]);

        jsonResponse(['success' => true, 'code' => $newCode]);
    } catch (Exception $e) {
        jsonError('Ошибка: ' . $e->getMessage(), 500);
    }
}

// Экспорт эмоций урока в CSV
if ($action === 'export_emotions') {
    if (!$lessonId)
        jsonError('Нет ID урока');

    $lesson = getLesson($pdo, $lessonId);
    if (!$lesson)
        jsonError('Урок не найден', 404);

    $emotions = getLessonEmotions($pdo, $lessonId, 5000);

    $filename = 'lesson_' . $lessonId . '_emotions_' . date('Y-m-d_H-i-s') . '.csv';

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Pragma: no-cache');
    header('Expires: 0');

    $fp = fopen('php://output', 'w');
    fwrite($fp, "\xEF\xBB\xBF"); // BOM

    // Заголовок
    fputcsv($fp, ['Дата/время', 'Ученик', 'Эмоция', 'Комментарий'], ';');

    $labels = [
        'good' => 'Хорошее настроение',
        'bad' => 'Плохое настроение',
        'sleepy' => 'Не выспался',
        'cool' => 'Классно',
        'dislike' => 'Не нравится',
        'boring' => 'Скучно',
    ];

    foreach ($emotions as $e) {
        fputcsv($fp, [
            $e['created_at'],
            trim($e['last_name'] . ' ' . $e['first_name'] . ' ' . $e['patronymic']),
            $labels[$e['emotion']] ?? $e['emotion'],
            $e['comment'] ?? '',
        ], ';');
    }

    fclose($fp);
    exit;
}
// Обновление/получение состояния урока (главный polling для учителя)
if ($action === 'status') {
    checkLessonStatuses($pdo);

    if (!$lessonId)
        jsonError('Нет ID урока');

    $lesson = getLesson($pdo, $lessonId);
    if (!$lesson)
        jsonError('Урок не найден', 404);

    $students = getLessonStudents($pdo, $lesson);
    $emotions = getLessonEmotions($pdo, $lessonId, 100);
    $icons = getAllIcons($pdo);

    // Активные иконки учеников для подсветки в селекторе
    $attendanceCount = 0;
    $lateCount = 0;
    foreach ($students as $s) {
        if ($s['is_connected'])
            $attendanceCount++;
        if ($s['is_late'])
            $lateCount++;
    }

    jsonResponse([
        'success' => true,
        'lesson' => [
            'id' => (int) $lesson['id'],
            'event_id' => (int) $lesson['event_id'],
            'code' => $lesson['code'],
            'title' => $lesson['title'],
            'description' => $lesson['description'],
            'group_name' => $lesson['group_name'],
            'group_id' => (int) $lesson['group_id'],
            'status' => $lesson['status'],
            'duration' => (int) $lesson['duration'],
            'late_minutes' => (int) $lesson['late_minutes'],
            'auto_start_minutes' => (int) $lesson['auto_start_minutes'],
            'extended_minutes' => (int) $lesson['extended_minutes'],
            'actual_start' => $lesson['actual_start'],
            'actual_end' => $lesson['actual_end'],
        ],
        'timings' => getLessonTimings($lesson),
        'students' => $students,
        'emotions' => $emotions,
        'all_icons' => $icons,
        'stats' => [
            'attendance_count' => $attendanceCount,
            'late_count' => $lateCount,
            'total_students' => count($students),
        ],
    ]);
}

// Ручной старт урока
if ($action === 'start') {
    $lesson = getLesson($pdo, $lessonId);
    if (!$lesson)
        jsonError('Урок не найден', 404);
    if ($lesson['status'] === 'active')
        jsonResponse(['success' => true, 'message' => 'Уже идёт']);
    if ($lesson['status'] === 'finished')
        jsonError('Урок уже завершён');

    $stmt = $pdo->prepare("
        UPDATE lessons SET status = 'active', actual_start = NOW()
        WHERE id = ? AND status = 'created'
    ");
    $stmt->execute([$lessonId]);

    jsonResponse(['success' => true, 'message' => 'Урок запущен']);
}

// Ручное завершение
if ($action === 'finish') {
    $lesson = getLesson($pdo, $lessonId);
    if (!$lesson)
        jsonError('Урок не найден', 404);
    if ($lesson['status'] === 'finished')
        jsonResponse(['success' => true, 'message' => 'Уже завершён']);

    $stmt = $pdo->prepare("
        UPDATE lessons SET status = 'finished', actual_end = NOW()
        WHERE id = ? AND status IN ('created','active')
    ");
    $stmt->execute([$lessonId]);

    jsonResponse(['success' => true, 'message' => 'Урок завершён']);
}

// Продление урока
if ($action === 'extend') {
    $minutes = (int) ($_POST['minutes'] ?? 10);
    if ($minutes < 1 || $minutes > 120)
        jsonError('Недопустимое число минут');

    $lesson = getLesson($pdo, $lessonId);
    if (!$lesson)
        jsonError('Урок не найден', 404);
    if ($lesson['status'] === 'finished')
        jsonError('Урок завершён');

    $stmt = $pdo->prepare("
        UPDATE lessons SET extended_minutes = extended_minutes + ?
        WHERE id = ?
    ");
    $stmt->execute([$minutes, $lessonId]);

    jsonResponse([
        'success' => true,
        'message' => "Урок продлён на {$minutes} мин",
        'extended_minutes' => (int) $lesson['extended_minutes'] + $minutes,
    ]);
}

// Назначить иконку ученику
if ($action === 'assign_icon') {
    $studentId = (int) ($_POST['student_id'] ?? 0);
    $iconId = (int) ($_POST['icon_id'] ?? 0);

    if (!$lessonId || !$studentId || !$iconId)
        jsonError('Нет параметров');

    $lesson = getLesson($pdo, $lessonId);
    if (!$lesson)
        jsonError('Урок не найден', 404);

    try {
        // Проверяем дубликат
        $stmt = $pdo->prepare("
            SELECT id FROM student_icons_history
            WHERE student_id = ? AND icon_id = ? AND event_id = ?
        ");
        $stmt->execute([$studentId, $iconId, $lesson['event_id']]);
        if ($stmt->fetch()) {
            jsonError('Иконка уже назначена');
        }

        $stmt = $pdo->prepare("
            INSERT INTO student_icons_history (student_id, icon_id, event_id, assigned_by)
            VALUES (?, ?, ?, ?)
        ");
        $stmt->execute([$studentId, $iconId, $lesson['event_id'], $_SESSION['user_name'] ?? 'Teacher']);

        jsonResponse(['success' => true]);
    } catch (PDOException $e) {
        jsonError('Ошибка БД: ' . $e->getMessage(), 500);
    }
}

// Удалить иконку
if ($action === 'remove_icon') {
    $studentId = (int) ($_POST['student_id'] ?? 0);
    $iconId = (int) ($_POST['icon_id'] ?? 0);

    if (!$lessonId || !$studentId || !$iconId)
        jsonError('Нет параметров');

    $lesson = getLesson($pdo, $lessonId);
    if (!$lesson)
        jsonError('Урок не найден', 404);

    try {
        $stmt = $pdo->prepare("
            DELETE FROM student_icons_history
            WHERE student_id = ? AND icon_id = ? AND event_id = ?
        ");
        $stmt->execute([$studentId, $iconId, $lesson['event_id']]);

        jsonResponse(['success' => true]);
    } catch (PDOException $e) {
        jsonError('Ошибка БД: ' . $e->getMessage(), 500);
    }
}

// Получить журнал эмоций (отдельно)
if ($action === 'emotions') {
    if (!$lessonId)
        jsonError('Нет ID урока');
    $emotions = getLessonEmotions($pdo, $lessonId, 200);
    jsonResponse(['success' => true, 'emotions' => $emotions]);
}

// Неизвестное действие
jsonError('Неизвестное действие: ' . $action, 404);