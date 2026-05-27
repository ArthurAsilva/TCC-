<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../config/auth.php';

if (!isLoggedIn()) {
    header('Location: ../pages/login.php');
    exit;
}

// Verificar CSRF
if (!verifyCsrfToken($_GET['csrf_token'] ?? '')) {
    http_response_code(403);
    die('Token CSRF inválido.');
}

$workout_id = (int)($_GET['id'] ?? 0);
$user_id    = (int)$_SESSION['user_id'];

if ($workout_id > 0) {
    $stmt = $conn->prepare(
        "UPDATE workouts SET status='completed' WHERE id = ? AND user_id = ?"
    );
    $stmt->bind_param('ii', $workout_id, $user_id);
    $stmt->execute();
    $stmt->close();
}

header('Location: ../pages/calendar.php');
exit;
?>
