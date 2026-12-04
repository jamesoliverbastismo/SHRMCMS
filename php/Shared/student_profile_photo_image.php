<?php
declare(strict_types=1);

session_start();
$userId = filter_var($_SESSION['user_id'] ?? null, FILTER_VALIDATE_INT);
$role = $_SESSION['user_role'] ?? '';
if ($userId === false || $userId === null || $userId < 1 || $role !== 'Student') {
    http_response_code(404);
    exit();
}
session_write_close();

require_once __DIR__ . '/../db.php';
$conn->set_charset('utf8mb4');

$stmt = $conn->prepare(
    'SELECT profile_photo, profile_photo_mime
     FROM users
     WHERE id = ? AND role = ? AND profile_photo IS NOT NULL
     LIMIT 1'
);
$stmt->bind_param('is', $userId, $role);
$stmt->execute();
$photo = $stmt->get_result()->fetch_assoc();
$stmt->close();

$allowedTypes = ['image/jpeg', 'image/png', 'image/webp'];
if (
    !$photo ||
    !is_string($photo['profile_photo']) ||
    !is_string($photo['profile_photo_mime']) ||
    !in_array($photo['profile_photo_mime'], $allowedTypes, true)
) {
    http_response_code(404);
    exit();
}

header('Content-Type: ' . $photo['profile_photo_mime']);
header('Content-Length: ' . strlen($photo['profile_photo']));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store, max-age=0, must-revalidate');
echo $photo['profile_photo'];
