<?php
session_start();

// Проверка авторизации
if (!isset($_SESSION['authenticated']) || $_SESSION['authenticated'] !== true) {
    header('Location: index.php');
    exit;
}

// Подключение к базе данных
$host = '127.0.0.1';
$port = '3206';
$dbname = 'students270426';
$user = 'root';
$password = '';

try {
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4", $user, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch(PDOException $e) {
    die("Ошибка подключения: " . $e->getMessage());
}

// Обработка действий
$message = '';
$message_type = '';

// Добавление группы
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add') {
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        
        if (empty($name)) {
            $message = 'Название группы обязательно';
            $message_type = 'danger';
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO `groups` (name, description) VALUES (?, ?)");
                $stmt->execute([$name, $description]);
                $message = 'Группа успешно добавлена';
                $message_type = 'success';
            } catch(PDOException $e) {
                if ($e->errorInfo[1] == 1062) {
                    $message = 'Группа с таким названием уже существует';
                    $message_type = 'danger';
                } else {
                    $message = 'Ошибка при добавлении группы';
                    $message_type = 'danger';
                }
            }
        }
    }
    
    // Редактирование группы
    elseif ($_POST['action'] === 'edit') {
        $id = (int)$_POST['id'];
        $name = trim($_POST['name'] ?? '');
        $description = trim($_POST['description'] ?? '');
        
        if (empty($name)) {
            $message = 'Название группы обязательно';
            $message_type = 'danger';
        } else {
            try {
                $stmt = $pdo->prepare("UPDATE `groups` SET name = ?, description = ? WHERE id = ?");
                $stmt->execute([$name, $description, $id]);
                $message = 'Группа успешно обновлена';
                $message_type = 'success';
            } catch(PDOException $e) {
                $message = 'Ошибка при обновлении группы';
                $message_type = 'danger';
            }
        }
    }
    
    // Удаление группы
    elseif ($_POST['action'] === 'delete') {
        $id = (int)$_POST['id'];
        
        try {
            // Проверяем, есть ли студенты в группе
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE group_id = ?");
            $stmt->execute([$id]);
            $student_count = $stmt->fetchColumn();
            
            if ($student_count > 0) {
                $message = "Невозможно удалить группу, в ней есть $student_count студент(ов). Сначала переместите или удалите студентов.";
                $message_type = 'danger';
            } else {
                $stmt = $pdo->prepare("DELETE FROM `groups` WHERE id = ?");
                $stmt->execute([$id]);
                $message = 'Группа успешно удалена';
                $message_type = 'success';
            }
        } catch(PDOException $e) {
            $message = 'Ошибка при удалении группы';
            $message_type = 'danger';
        }
    }
    
    // Групповое удаление
    elseif ($_POST['action'] === 'delete_selected') {
        if (isset($_POST['selected_ids']) && is_array($_POST['selected_ids'])) {
            $deleted_count = 0;
            $error_count = 0;
            
            foreach ($_POST['selected_ids'] as $id) {
                $id = (int)$id;
                try {
                    // Проверяем наличие студентов
                    $stmt = $pdo->prepare("SELECT COUNT(*) FROM students WHERE group_id = ?");
                    $stmt->execute([$id]);
                    $student_count = $stmt->fetchColumn();
                    
                    if ($student_count == 0) {
                        $stmt = $pdo->prepare("DELETE FROM `groups` WHERE id = ?");
                        $stmt->execute([$id]);
                        $deleted_count++;
                    } else {
                        $error_count++;
                    }
                } catch(PDOException $e) {
                    $error_count++;
                }
            }
            
            if ($deleted_count > 0) {
                $message = "Удалено групп: $deleted_count";
                if ($error_count > 0) {
                    $message .= ". Не удалось удалить $error_count групп (есть студенты)";
                    $message_type = 'warning';
                } else {
                    $message_type = 'success';
                }
            } else {
                $message = 'Не выбрано ни одной группы для удаления или все группы содержат студентов';
                $message_type = 'warning';
            }
        } else {
            $message = 'Не выбрано ни одной группы';
            $message_type = 'warning';
        }
    }
}

// Получение списка групп
$stmt = $pdo->query("SELECT g.*, COUNT(s.id) as student_count 
                      FROM `groups` g 
                      LEFT JOIN students s ON g.id = s.group_id 
                      GROUP BY g.id 
                      ORDER BY g.name");
$groups = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Получение группы для редактирования
$edit_group = null;
if (isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $stmt = $pdo->prepare("SELECT * FROM `groups` WHERE id = ?");
    $stmt->execute([$id]);
    $edit_group = $stmt->fetch(PDO::FETCH_ASSOC);
}
?>

<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, user-scalable=yes">
    <title>Управление группами - Мои студенты</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
            font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Oxygen, Ubuntu, sans-serif;
        }

        .container-custom {
            max-width: 1200px;
            margin: 0 auto;
        }

        /* Карточки */
        .card {
            border: none;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
            margin-bottom: 20px;
            overflow: hidden;
        }

        .card-header {
            background: white;
            border-bottom: 2px solid #f0f0f0;
            padding: 20px 25px;
            font-weight: 600;
        }

        .card-header h4 {
            margin: 0;
            font-size: 20px;
            color: #333;
        }

        .card-body {
            padding: 25px;
        }

        /* Кнопки */
        .btn-primary-custom {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            padding: 10px 20px;
            border-radius: 10px;
            font-weight: 500;
            transition: transform 0.2s;
        }

        .btn-primary-custom:active {
            transform: scale(0.98);
        }

        .btn-outline-custom {
            border: 2px solid #667eea;
            background: white;
            color: #667eea;
            padding: 8px 16px;
            border-radius: 10px;
            font-weight: 500;
            transition: all 0.2s;
        }

        .btn-outline-custom:active {
            transform: scale(0.98);
        }

        /* Таблица */
        .table-responsive {
            border-radius: 15px;
            overflow-x: auto;
        }

        .table {
            margin-bottom: 0;
            min-width: 600px;
        }

        .table th {
            background: #f8f9fa;
            color: #495057;
            font-weight: 600;
            border-bottom: 2px solid #dee2e6;
            padding: 15px;
        }

        .table td {
            padding: 12px 15px;
            vertical-align: middle;
        }

        /* Групповые действия */
        .group-actions {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 15px;
            margin-bottom: 20px;
            display: flex;
            gap: 10px;
            flex-wrap: wrap;
            align-items: center;
        }

        /* Модальное окно */
        .modal-content {
            border-radius: 20px;
            border: none;
        }

        .modal-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            border-radius: 20px 20px 0 0;
        }

        .btn-close-white {
            filter: brightness(0) invert(1);
        }

        /* Формы */
        .form-control, .form-select {
            border-radius: 10px;
            border: 2px solid #e0e0e0;
            padding: 10px 15px;
        }

        .form-control:focus, .form-select:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }

        /* Бейджи */
        .badge-student {
            background: #667eea;
            color: white;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
        }

        /* Адаптивность */
        @media (max-width: 768px) {
            body {
                padding: 10px;
            }
            
            .card-header {
                padding: 15px 20px;
            }
            
            .card-body {
                padding: 20px;
            }
            
            .btn-primary-custom, .btn-outline-custom {
                padding: 8px 16px;
                font-size: 14px;
            }
            
            .table td, .table th {
                padding: 10px;
                font-size: 14px;
            }
        }

        /* Анимации */
        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }
        
        .card {
            animation: fadeIn 0.3s ease-out;
        }

        /* Чекбоксы */
        .form-check-input {
            width: 20px;
            height: 20px;
            cursor: pointer;
        }
        
        .form-check-input:checked {
            background-color: #667eea;
            border-color: #667eea;
        }

        /* Навигация */
        .nav-back {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: white;
            text-decoration: none;
            margin-bottom: 20px;
            padding: 10px 20px;
            background: rgba(255,255,255,0.2);
            border-radius: 25px;
            transition: all 0.2s;
        }
        
        .nav-back:active {
            transform: scale(0.95);
        }
    </style>
</head>
<body>
    <div class="container-custom">
        <a href="../index.php" class="nav-back">
            <i class="bi bi-arrow-left"></i> 
            <span>Назад к модулям</span>
        </a>

        <?php if ($message): ?>
            <div class="alert alert-<?php echo $message_type; ?> alert-dismissible fade show" role="alert">
                <i class="bi bi-<?php echo $message_type === 'success' ? 'check-circle-fill' : ($message_type === 'danger' ? 'exclamation-triangle-fill' : 'info-circle-fill'); ?>"></i>
                <?php echo htmlspecialchars($message); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Форма добавления/редактирования группы -->
        <div class="card">
            <div class="card-header">
                <h4>
                    <i class="bi bi-<?php echo $edit_group ? 'pencil-square' : 'plus-circle'; ?>"></i>
                    <?php echo $edit_group ? 'Редактирование группы' : 'Добавление новой группы'; ?>
                </h4>
            </div>
            <div class="card-body">
                <form method="POST" action="" id="groupForm">
                    <input type="hidden" name="action" value="<?php echo $edit_group ? 'edit' : 'add'; ?>">
                    <?php if ($edit_group): ?>
                        <input type="hidden" name="id" value="<?php echo $edit_group['id']; ?>">
                    <?php endif; ?>
                    
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Название группы <span class="text-danger">*</span></label>
                            <input type="text" 
                                   class="form-control" 
                                   name="name" 
                                   required
                                   value="<?php echo $edit_group ? htmlspecialchars($edit_group['name']) : ''; ?>"
                                   placeholder="Например: Группа А, ПМ-1, 1 курс">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label class="form-label">Описание</label>
                            <input type="text" 
                                   class="form-control" 
                                   name="description" 
                                   value="<?php echo $edit_group ? htmlspecialchars($edit_group['description']) : ''; ?>"
                                   placeholder="Дополнительная информация о группе">
                        </div>
                    </div>
                    
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn-primary-custom">
                            <i class="bi bi-save"></i> 
                            <?php echo $edit_group ? 'Обновить группу' : 'Добавить группу'; ?>
                        </button>
                        <?php if ($edit_group): ?>
                            <a href="groups.php" class="btn-outline-custom">
                                <i class="bi bi-x-circle"></i> Отмена
                            </a>
                        <?php endif; ?>
                    </div>
                </form>
            </div>
        </div>

        <!-- Список групп -->
        <div class="card">
            <div class="card-header">
                <h4>
                    <i class="bi bi-people"></i>
                    Список групп
                </h4>
            </div>
            <div class="card-body">
                <?php if (empty($groups)): ?>
                    <div class="text-center py-5">
                        <i class="bi bi-inbox" style="font-size: 64px; color: #ccc;"></i>
                        <p class="text-muted mt-3">Пока нет ни одной группы</p>
                        <p class="text-muted small">Добавьте первую группу с помощью формы выше</p>
                    </div>
                <?php else: ?>
                    <!-- Групповые действия -->
                    <div class="group-actions">
                        <div class="form-check">
                            <input type="checkbox" class="form-check-input" id="selectAll">
                            <label class="form-check-label" for="selectAll">
                                Выбрать все
                            </label>
                        </div>
                        <button class="btn-outline-custom" id="deleteSelectedBtn" style="border-color: #dc3545; color: #dc3545;">
                            <i class="bi bi-trash"></i> Удалить выбранные
                        </button>
                        <span class="text-muted small ms-auto">
                            <i class="bi bi-info-circle"></i> Группы со студентами нельзя удалить
                        </span>
                    </div>

                    <form method="POST" action="" id="deleteSelectedForm">
                        <input type="hidden" name="action" value="delete_selected">
                        <div id="selectedIdsContainer"></div>
                    </form>

                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th width="50">
                                        <i class="bi bi-check-square"></i>
                                    </th>
                                    <th>Название группы</th>
                                    <th>Описание</th>
                                    <th>Студентов</th>
                                    <th>Дата создания</th>
                                    <th width="120">Действия</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($groups as $group): ?>
                                <tr>
                                    <td>
                                        <input type="checkbox" 
                                               class="form-check-input group-checkbox" 
                                               data-id="<?php echo $group['id']; ?>">
                                    </td>
                                    <td>
                                        <strong><?php echo htmlspecialchars($group['name']); ?></strong>
                                    </td>
                                    <td>
                                        <?php echo $group['description'] ? htmlspecialchars($group['description']) : '<span class="text-muted">—</span>'; ?>
                                    </td>
                                    <td>
                                        <span class="badge-student">
                                            <i class="bi bi-person"></i> 
                                            <?php echo $group['student_count']; ?>
                                        </span>
                                    </td>
                                    <td>
                                        <small class="text-muted">
                                            <?php echo date('d.m.Y', strtotime($group['created_at'])); ?>
                                        </small>
                                    </td>
                                    <td>
                                        <div class="btn-group btn-group-sm" role="group">
                                            <a href="?edit=<?php echo $group['id']; ?>" 
                                               class="btn btn-outline-primary"
                                               title="Редактировать">
                                                <i class="bi bi-pencil"></i>
                                            </a>
                                            <button type="button" 
                                                    class="btn btn-outline-danger delete-single" 
                                                    data-id="<?php echo $group['id']; ?>"
                                                    data-name="<?php echo htmlspecialchars($group['name']); ?>"
                                                    data-student-count="<?php echo $group['student_count']; ?>"
                                                    title="Удалить">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Модальное окно подтверждения удаления -->
    <div class="modal fade" id="deleteModal" tabindex="-1">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-exclamation-triangle-fill"></i> Подтверждение удаления
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body" id="deleteModalBody">
                    
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Отмена</button>
                    <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Удалить</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Переменные для модального окна
        let deleteId = null;
        let deleteName = '';
        let deleteStudentCount = 0;
        let isBulkDelete = false;
        let selectedIds = [];
        
        const deleteModal = new bootstrap.Modal(document.getElementById('deleteModal'));
        
        // Обработка одиночного удаления
        document.querySelectorAll('.delete-single').forEach(button => {
            button.addEventListener('click', function() {
                deleteId = this.dataset.id;
                deleteName = this.dataset.name;
                deleteStudentCount = parseInt(this.dataset.studentCount);
                isBulkDelete = false;
                
                const modalBody = document.getElementById('deleteModalBody');
                if (deleteStudentCount > 0) {
                    modalBody.innerHTML = `
                        <div class="alert alert-danger">
                            <i class="bi bi-exclamation-triangle-fill"></i>
                            <strong>Внимание!</strong><br>
                            В группе "${deleteName}" есть ${deleteStudentCount} студент(ов).<br>
                            Группу нельзя удалить, пока в ней есть студенты.
                        </div>
                    `;
                    document.getElementById('confirmDeleteBtn').disabled = true;
                } else {
                    modalBody.innerHTML = `
                        <p>Вы действительно хотите удалить группу <strong>"${deleteName}"</strong>?</p>
                        <p class="text-danger small">Это действие невозможно отменить.</p>
                    `;
                    document.getElementById('confirmDeleteBtn').disabled = false;
                }
                
                deleteModal.show();
            });
        });
        
        // Подтверждение удаления
        document.getElementById('confirmDeleteBtn').addEventListener('click', function() {
            if (isBulkDelete) {
                // Массовое удаление
                const container = document.getElementById('selectedIdsContainer');
                container.innerHTML = '';
                selectedIds.forEach(id => {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'selected_ids[]';
                    input.value = id;
                    container.appendChild(input);
                });
                document.getElementById('deleteSelectedForm').submit();
            } else if (deleteId && !deleteStudentCount) {
                // Одиночное удаление
                const form = document.createElement('form');
                form.method = 'POST';
                form.action = '';
                
                const actionInput = document.createElement('input');
                actionInput.type = 'hidden';
                actionInput.name = 'action';
                actionInput.value = 'delete';
                
                const idInput = document.createElement('input');
                idInput.type = 'hidden';
                idInput.name = 'id';
                idInput.value = deleteId;
                
                form.appendChild(actionInput);
                form.appendChild(idInput);
                document.body.appendChild(form);
                form.submit();
            }
        });
        
        // Выделение всех чекбоксов
        const selectAllCheckbox = document.getElementById('selectAll');
        if (selectAllCheckbox) {
            selectAllCheckbox.addEventListener('change', function() {
                document.querySelectorAll('.group-checkbox').forEach(checkbox => {
                    checkbox.checked = this.checked;
                });
            });
        }
        
        // Массовое удаление
        const deleteSelectedBtn = document.getElementById('deleteSelectedBtn');
        if (deleteSelectedBtn) {
            deleteSelectedBtn.addEventListener('click', function() {
                selectedIds = [];
                let hasStudents = false;
                let groupNames = [];
                
                document.querySelectorAll('.group-checkbox:checked').forEach(checkbox => {
                    const id = checkbox.dataset.id;
                    const row = checkbox.closest('tr');
                    const nameCell = row.cells[1];
                    const studentCountCell = row.cells[3];
                    
                    const name = nameCell ? nameCell.textContent.trim() : '';
                    const studentCount = studentCountCell ? parseInt(studentCountCell.querySelector('.badge-student').textContent.match(/\d+/)[0]) : 0;
                    
                    if (studentCount > 0) {
                        hasStudents = true;
                        groupNames.push(`${name} (${studentCount} студ.)`);
                    } else {
                        selectedIds.push(id);
                    }
                });
                
                if (selectedIds.length === 0) {
                    if (hasStudents) {
                        alert('Выбранные группы содержат студентов и не могут быть удалены:\n' + groupNames.join('\n'));
                    } else {
                        alert('Пожалуйста, выберите хотя бы одну группу для удаления');
                    }
                    return;
                }
                
                isBulkDelete = true;
                const modalBody = document.getElementById('deleteModalBody');
                
                let message = `<p>Вы действительно хотите удалить следующие группы (${selectedIds.length} шт.)?</p><ul>`;
                document.querySelectorAll('.group-checkbox:checked').forEach(checkbox => {
                    const row = checkbox.closest('tr');
                    const nameCell = row.cells[1];
                    const name = nameCell ? nameCell.textContent.trim() : '';
                    const studentCount = parseInt(row.cells[3].querySelector('.badge-student').textContent.match(/\d+/)[0]);
                    if (studentCount === 0) {
                        message += `<li>${name}</li>`;
                    }
                });
                message += `</ul><p class="text-danger small">Это действие невозможно отменить.</p>`;
                
                modalBody.innerHTML = message;
                deleteModal.show();
            });
        }
        
        // Обновление состояния "Выбрать все"
        document.querySelectorAll('.group-checkbox').forEach(checkbox => {
            checkbox.addEventListener('change', function() {
                if (selectAllCheckbox) {
                    const allChecked = document.querySelectorAll('.group-checkbox:checked').length === document.querySelectorAll('.group-checkbox').length;
                    selectAllCheckbox.checked = allChecked;
                }
            });
        });
        
        // Валидация формы
        const groupForm = document.getElementById('groupForm');
        if (groupForm) {
            groupForm.addEventListener('submit', function(e) {
                const nameInput = this.querySelector('input[name="name"]');
                if (nameInput && !nameInput.value.trim()) {
                    e.preventDefault();
                    alert('Пожалуйста, введите название группы');
                }
            });
        }
        
        // Адаптация для мобильных устройств
        if ('ontouchstart' in window) {
            const buttons = document.querySelectorAll('button, .btn, .nav-back');
            buttons.forEach(button => {
                button.addEventListener('touchstart', function() {
                    this.style.transform = 'scale(0.98)';
                });
                button.addEventListener('touchend', function() {
                    this.style.transform = '';
                });
            });
        }
    </script>
</body>
</html>