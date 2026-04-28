<?php
require_once 'db_config.php';

if (!isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

$studentId = isset($_GET['id']) ? intval($_GET['id']) : 0;

if ($studentId <= 0) {
    echo json_encode([]);
    exit;
}

try {
    $stmt = $pdo->prepare("
        SELECT * FROM students_history 
        WHERE student_id = ? 
        ORDER BY changed_at DESC 
        LIMIT 50
    ");
    $stmt->execute([$studentId]);
    $history = $stmt->fetchAll();
    
    echo json_encode($history);
} catch (PDOException $e) {
    echo json_encode(['error' => $e->getMessage()]);
}
?>