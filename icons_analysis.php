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
$allIcons = [];
try {
    $stmt = $pdo->query("SELECT * FROM icons WHERE is_active = 1 ORDER BY sort_order ASC, id ASC");
    $allIcons = $stmt->fetchAll();
} catch (PDOException $e) {
    $error = "Ошибка загрузки иконок: " . $e->getMessage();
}

// Получение выбранных иконок и логики
$selectedIcons = isset($_GET['icons']) ? array_map('intval', explode(',', $_GET['icons'])) : [];
$logic = isset($_GET['logic']) ? $_GET['logic'] : 'OR'; // 'AND' или 'OR'
$selectedGroup = isset($_GET['group_id']) ? intval($_GET['group_id']) : 0;
$dateFrom = isset($_GET['date_from']) ? $_GET['date_from'] : date('Y-m-d', strtotime('-90 days'));
$dateTo = isset($_GET['date_to']) ? $_GET['date_to'] : date('Y-m-d', strtotime('+30 days'));

// Получение студентов и их иконок
$students = [];
$studentIconMap = []; // student_id => [event_icons, general_icons]

if ($selectedGroup > 0 && !empty($selectedIcons)) {
    try {
        // Получаем студентов группы
        $stmt = $pdo->prepare("
            SELECT s.*, g.name as group_name 
            FROM students s 
            LEFT JOIN `groups` g ON s.group_id = g.id 
            WHERE s.group_id = ? 
            ORDER BY s.last_name, s.first_name
        ");
        $stmt->execute([$selectedGroup]);
        $students = $stmt->fetchAll();
        
        if (!empty($students)) {
            $studentIds = array_column($students, 'id');
            $placeholders = implode(',', array_fill(0, count($studentIds), '?'));
            
            // Получаем общие иконки студентов
            $stmt = $pdo->prepare("
                SELECT sih.student_id, sih.icon_id, i.unicode_char, i.name, i.color, 'general' as type
                FROM student_icons_history sih
                JOIN icons i ON sih.icon_id = i.id
                WHERE sih.student_id IN ($placeholders) AND sih.event_id IS NULL
            ");
            $stmt->execute($studentIds);
            $generalResults = $stmt->fetchAll();
            
            // Получаем иконки за события в указанном диапазоне
            $stmt = $pdo->prepare("
                SELECT sih.student_id, sih.icon_id, i.unicode_char, i.name, i.color, 'event' as type, e.event_date
                FROM student_icons_history sih
                JOIN icons i ON sih.icon_id = i.id
                JOIN calendar_events e ON sih.event_id = e.id
                WHERE sih.student_id IN ($placeholders) 
                    AND sih.event_id IS NOT NULL 
                    AND e.event_date BETWEEN ? AND ?
            ");
            $params = array_merge($studentIds, [$dateFrom, $dateTo]);
            $stmt->execute($params);
            $eventResults = $stmt->fetchAll();
            
            // Собираем карту иконок для каждого студента
            foreach ($students as $student) {
                $studentIconMap[$student['id']] = [
                    'general' => [],
                    'event' => [],
                    'all_icon_ids' => []
                ];
            }
            
            foreach ($generalResults as $row) {
                $studentIconMap[$row['student_id']]['general'][] = $row;
                if (!in_array($row['icon_id'], $studentIconMap[$row['student_id']]['all_icon_ids'])) {
                    $studentIconMap[$row['student_id']]['all_icon_ids'][] = $row['icon_id'];
                }
            }
            
            foreach ($eventResults as $row) {
                $studentIconMap[$row['student_id']]['event'][] = $row;
                if (!in_array($row['icon_id'], $studentIconMap[$row['student_id']]['all_icon_ids'])) {
                    $studentIconMap[$row['student_id']]['all_icon_ids'][] = $row['icon_id'];
                }
            }
        }
    } catch (PDOException $e) {
        $error = "Ошибка загрузки данных: " . $e->getMessage();
    }
}

// Фильтрация студентов по выбранным иконкам
$filteredStudents = [];
foreach ($students as $student) {
    $studentIconIds = $studentIconMap[$student['id']]['all_icon_ids'] ?? [];
    
    if ($logic === 'AND') {
        // Проверяем, что у студента есть ВСЕ выбранные иконки
        $hasAll = true;
        foreach ($selectedIcons as $iconId) {
            if (!in_array($iconId, $studentIconIds)) {
                $hasAll = false;
                break;
            }
        }
        if ($hasAll) {
            $filteredStudents[] = $student;
        }
    } else { // OR
        // Проверяем, что у студента есть ХОТЯ БЫ ОДНА из выбранных иконок
        $hasAny = false;
        foreach ($selectedIcons as $iconId) {
            if (in_array($iconId, $studentIconIds)) {
                $hasAny = true;
                break;
            }
        }
        if ($hasAny) {
            $filteredStudents[] = $student;
        }
    }
}

// Получение статистики по иконкам
$iconStats = [];
foreach ($allIcons as $icon) {
    $iconStats[$icon['id']] = [
        'icon' => $icon,
        'count' => 0,
        'students' => []
    ];
}

foreach ($studentIconMap as $studentId => $icons) {
    foreach ($icons['all_icon_ids'] as $iconId) {
        if (isset($iconStats[$iconId])) {
            $iconStats[$iconId]['count']++;
            // Находим ФИО студента
            foreach ($students as $s) {
                if ($s['id'] == $studentId) {
                    $iconStats[$iconId]['students'][] = $s['last_name'] . ' ' . $s['first_name'] . ' ' . $s['patronymic'];
                    break;
                }
            }
        }
    }
}

// Сортируем иконки по популярности
usort($iconStats, function($a, $b) {
    return $b['count'] - $a['count'];
});
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover, user-scalable=yes">
    <title>Анализ иконок - Мои студенты</title>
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
            max-width: 1400px;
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
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            padding: 6px 15px;
            border-radius: 20px;
            font-size: 0.85rem;
            text-decoration: none;
        }
        
        .container-custom {
            max-width: 1400px;
            margin: 0 auto;
            padding: 1rem;
        }
        
        /* Фильтры */
        .filters-bar {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            margin-bottom: 1rem;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
            display: flex;
            flex-wrap: wrap;
            gap: 15px;
            align-items: flex-end;
        }
        
        .filter-group {
            flex: 1;
            min-width: 150px;
        }
        
        .filter-label {
            font-size: 0.75rem;
            color: #666;
            margin-bottom: 5px;
            display: block;
        }
        
        .filter-select, .filter-input {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid #ddd;
            border-radius: 10px;
            font-size: 0.9rem;
        }
        
        .logic-buttons {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        
        .logic-btn {
            padding: 8px 20px;
            border: 2px solid #667eea;
            background: white;
            border-radius: 25px;
            cursor: pointer;
            font-weight: 500;
            transition: all 0.2s;
        }
        
        .logic-btn.active {
            background: #667eea;
            color: white;
        }
        
        .submit-btn {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 8px 24px;
            border-radius: 10px;
            cursor: pointer;
            font-weight: 500;
        }
        
        /* Сетка иконок */
        .icons-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 12px;
            margin-bottom: 1.5rem;
            background: white;
            border-radius: 16px;
            padding: 1rem;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }
        
        .icon-card {
            display: inline-flex;
            flex-direction: column;
            align-items: center;
            padding: 10px 15px;
            background: #f8f9fa;
            border: 2px solid #e0e0e0;
            border-radius: 20px;
            cursor: pointer;
            transition: all 0.2s;
            position: relative;
        }
        
        .icon-card.selected {
            background: #e8eaf6;
            border-color: #667eea;
            transform: scale(1.02);
        }
        
        .icon-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        
        .icon-emoji {
            font-size: 1.8rem;
        }
        
        .icon-name {
            font-size: 0.7rem;
            color: #666;
            margin-top: 5px;
        }
        
        .icon-count {
            position: absolute;
            top: -8px;
            right: -8px;
            background: #ff9800;
            color: white;
            border-radius: 20px;
            padding: 2px 8px;
            font-size: 0.7rem;
            font-weight: bold;
        }
        
        /* Результаты */
        .results-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1rem;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .results-count {
            background: white;
            padding: 8px 16px;
            border-radius: 25px;
            font-weight: bold;
        }
        
        .students-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 12px;
        }
        
        .student-result-card {
            background: white;
            border-radius: 16px;
            padding: 1rem;
            border-left: 4px solid #667eea;
            transition: all 0.2s;
        }
        
        .student-result-card:hover {
            transform: translateX(5px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        
        .student-name-large {
            font-weight: 600;
            font-size: 1rem;
            margin-bottom: 5px;
        }
        
        .student-group-badge {
            font-size: 0.7rem;
            color: #667eea;
            background: #e8eaf6;
            padding: 2px 10px;
            border-radius: 15px;
            display: inline-block;
            margin-bottom: 8px;
        }
        
        .student-icons-list {
            display: flex;
            flex-wrap: wrap;
            gap: 6px;
            margin-top: 8px;
        }
        
        .matched-icon {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            background: #e8eaf6;
            padding: 4px 10px;
            border-radius: 20px;
            font-size: 0.8rem;
        }
        
        .student-note {
            font-size: 0.7rem;
            color: #888;
            margin-top: 8px;
            font-style: italic;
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
        
        .tooltip-text {
            visibility: hidden;
            background-color: #333;
            color: #fff;
            text-align: center;
            border-radius: 6px;
            padding: 4px 8px;
            position: absolute;
            z-index: 1000;
            bottom: 125%;
            left: 50%;
            transform: translateX(-50%);
            white-space: nowrap;
            font-size: 0.7rem;
            opacity: 0;
            transition: opacity 0.3s;
            pointer-events: none;
        }
        
        [data-tooltip]:hover .tooltip-text {
            visibility: visible;
            opacity: 1;
        }
        
        [data-tooltip] {
            position: relative;
        }
        
        @media (max-width: 768px) {
            .filters-bar {
                flex-direction: column;
            }
            .filter-group {
                width: 100%;
            }
            .students-grid {
                grid-template-columns: 1fr;
            }
            .icons-grid {
                max-height: 200px;
                overflow-y: auto;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="header-content">
            <h1>
                <span>📊</span>
                Анализ иконок
            </h1>
            <a href="index.php" class="back-btn">← Назад</a>
        </div>
    </div>
    
    <div class="container-custom">
        <!-- Фильтры -->
        <form method="GET" id="filterForm" class="filters-bar">
            <div class="filter-group">
                <label class="filter-label">Группа</label>
                <select name="group_id" class="filter-select" onchange="this.form.submit()">
                    <option value="0">-- Выберите группу --</option>
                    <?php foreach ($groups as $group): ?>
                        <option value="<?php echo $group['id']; ?>" <?php echo $selectedGroup == $group['id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($group['name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="filter-group">
                <label class="filter-label">Дата от (для событий)</label>
                <input type="date" name="date_from" class="filter-input" value="<?php echo htmlspecialchars($dateFrom); ?>">
            </div>
            <div class="filter-group">
                <label class="filter-label">Дата до (для событий)</label>
                <input type="date" name="date_to" class="filter-input" value="<?php echo htmlspecialchars($dateTo); ?>">
            </div>
            <div class="filter-group">
                <label class="filter-label">Логика фильтрации</label>
                <div class="logic-buttons">
                    <button type="button" class="logic-btn <?php echo $logic == 'OR' ? 'active' : ''; ?>" onclick="setLogic('OR')">ИЛИ (любая)</button>
                    <button type="button" class="logic-btn <?php echo $logic == 'AND' ? 'active' : ''; ?>" onclick="setLogic('AND')">И (все)</button>
                </div>
            </div>
            <button type="submit" class="submit-btn">Применить</button>
            <input type="hidden" name="icons" id="selectedIconsInput" value="<?php echo implode(',', $selectedIcons); ?>">
            <input type="hidden" name="logic" id="logicInput" value="<?php echo $logic; ?>">
        </form>
        
        <!-- Сетка иконок -->
        <div class="icons-grid">
            <?php foreach ($iconStats as $stat): ?>
                <?php $icon = $stat['icon']; ?>
                <div class="icon-card <?php echo in_array($icon['id'], $selectedIcons) ? 'selected' : ''; ?>" 
                     onclick="toggleIcon(<?php echo $icon['id']; ?>)"
                     data-tooltip="<?php echo htmlspecialchars($icon['description'] ?: $icon['name']); ?>">
                    <span class="icon-emoji" style="color: <?php echo htmlspecialchars($icon['color']); ?>">
                        <?php echo htmlspecialchars($icon['unicode_char']); ?>
                    </span>
                    <span class="icon-name"><?php echo htmlspecialchars($icon['name']); ?></span>
                    <?php if ($stat['count'] > 0): ?>
                        <span class="icon-count"><?php echo $stat['count']; ?></span>
                    <?php endif; ?>
                    <span class="tooltip-text"><?php echo htmlspecialchars($icon['description'] ?: $icon['name']); ?></span>
                </div>
            <?php endforeach; ?>
        </div>
        
        <?php if ($selectedGroup == 0): ?>
            <div class="empty-state">
                <div class="empty-icon">👥</div>
                <h5>Выберите группу</h5>
                <p class="text-muted">Выберите группу из списка выше для анализа иконок</p>
            </div>
        <?php elseif (empty($selectedIcons)): ?>
            <div class="empty-state">
                <div class="empty-icon">🏆</div>
                <h5>Выберите иконки</h5>
                <p class="text-muted">Нажмите на иконки выше, чтобы отфильтровать студентов</p>
                <p class="text-muted small">Логика "ИЛИ" - студенты с любой из выбранных иконок<br>Логика "И" - студенты со всеми выбранными иконками</p>
            </div>
        <?php elseif (empty($filteredStudents)): ?>
            <div class="empty-state">
                <div class="empty-icon">🔍</div>
                <h5>Студенты не найдены</h5>
                <p class="text-muted">Нет студентов, соответствующих выбранным критериям</p>
                <p class="text-muted small">Попробуйте изменить логику фильтрации или выбрать другие иконки</p>
            </div>
        <?php else: ?>
            <!-- Результаты -->
            <div class="results-header">
                <div class="results-count">
                    🎯 Найдено студентов: <strong><?php echo count($filteredStudents); ?></strong>
                    <?php if ($logic == 'AND'): ?>
                        (должны иметь ВСЕ выбранные иконки)
                    <?php else: ?>
                        (имеют хотя бы одну из выбранных иконок)
                    <?php endif; ?>
                </div>
                <div class="results-count">
                    📊 Выбрано иконок: <strong><?php echo count($selectedIcons); ?></strong>
                </div>
            </div>
            
            <!-- Сетка студентов -->
            <div class="students-grid">
                <?php foreach ($filteredStudents as $student): ?>
                    <?php 
                    $studentIconIds = $studentIconMap[$student['id']]['all_icon_ids'] ?? [];
                    $matchedIconIds = array_intersect($selectedIcons, $studentIconIds);
                    ?>
                    <div class="student-result-card">
                        <div class="student-name-large">
                            <?php echo htmlspecialchars($student['last_name'] . ' ' . $student['first_name']); ?>
                            <?php if ($student['patronymic']): ?>
                                <span class="student-patronymic-sm"><?php echo htmlspecialchars($student['patronymic']); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="student-group-badge">📚 <?php echo htmlspecialchars($student['group_name'] ?? 'Без группы'); ?></div>
                        
                        <div class="student-icons-list">
                            <?php 
                            // Показываем все иконки студента, выделяя те, что в фильтре
                            $allStudentIcons = array_merge(
                                $studentIconMap[$student['id']]['general'] ?? [],
                                $studentIconMap[$student['id']]['event'] ?? []
                            );
                            $displayedIconIds = [];
                            foreach ($allStudentIcons as $iconInfo):
                                if (in_array($iconInfo['icon_id'], $displayedIconIds)) continue;
                                $displayedIconIds[] = $iconInfo['icon_id'];
                                $isMatched = in_array($iconInfo['icon_id'], $matchedIconIds);
                            ?>
                                <span class="matched-icon" style="<?php echo $isMatched ? 'background: #c8e6c9; border: 1px solid #4caf50;' : ''; ?>"
                                      data-tooltip="<?php echo htmlspecialchars($iconInfo['name'] . ' (' . ($iconInfo['type'] == 'general' ? 'общая' : 'за событие') . ')'); ?>">
                                    <span style="color: <?php echo htmlspecialchars($iconInfo['color']); ?>">
                                        <?php echo htmlspecialchars($iconInfo['unicode_char']); ?>
                                    </span>
                                    <?php if ($isMatched): ?>
                                        <span style="font-size: 0.6rem;">✓</span>
                                    <?php endif; ?>
                                    <span class="tooltip-text"><?php echo htmlspecialchars($iconInfo['name']); ?></span>
                                </span>
                            <?php endforeach; ?>
                        </div>
                        
                        <?php if ($student['note']): ?>
                            <div class="student-note" data-tooltip="<?php echo htmlspecialchars($student['note']); ?>">
                                📝 <?php echo htmlspecialchars(mb_substr($student['note'], 0, 50)); ?>
                                <span class="tooltip-text"><?php echo htmlspecialchars($student['note']); ?></span>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
    
    <script>
        let selectedIcons = <?php echo json_encode($selectedIcons); ?>;
        
        function toggleIcon(iconId) {
            const index = selectedIcons.indexOf(iconId);
            if (index === -1) {
                selectedIcons.push(iconId);
            } else {
                selectedIcons.splice(index, 1);
            }
            
            // Обновляем визуальное отображение
            document.querySelectorAll('.icon-card').forEach(card => {
                const cardIconId = parseInt(card.getAttribute('onclick')?.match(/\d+/)?.[0]);
                if (cardIconId === iconId) {
                    if (selectedIcons.includes(iconId)) {
                        card.classList.add('selected');
                    } else {
                        card.classList.remove('selected');
                    }
                }
            });
            
            // Обновляем форму и отправляем
            document.getElementById('selectedIconsInput').value = selectedIcons.join(',');
            document.getElementById('filterForm').submit();
        }
        
        function setLogic(logic) {
            document.getElementById('logicInput').value = logic;
            
            // Обновляем визуальное отображение кнопок
            document.querySelectorAll('.logic-btn').forEach(btn => {
                if (btn.textContent.includes(logic === 'OR' ? 'ИЛИ' : 'И')) {
                    btn.classList.add('active');
                } else {
                    btn.classList.remove('active');
                }
            });
            
            document.getElementById('filterForm').submit();
        }
        
        // Подсветка выбранных иконок при загрузке
        document.addEventListener('DOMContentLoaded', function() {
            selectedIcons.forEach(iconId => {
                document.querySelectorAll('.icon-card').forEach(card => {
                    const cardIconId = parseInt(card.getAttribute('onclick')?.match(/\d+/)?.[0]);
                    if (cardIconId === iconId) {
                        card.classList.add('selected');
                    }
                });
            });
        });
    </script>
</body>
</html>