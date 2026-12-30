<?php
header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$rootPath = dirname(__DIR__, 3);
if (!file_exists($rootPath . '/php/db-connect.php')) {
    $rootPath = dirname(__DIR__, 2);
}

$dbPath = $rootPath . '/php/db-connect.php';

if (!file_exists($dbPath)) {
    http_response_code(500);
    echo json_encode(['error' => 'Datenbankkonfiguration nicht gefunden.']);
    exit;
}

require_once $dbPath;

if (!isset($conn) || !($conn instanceof mysqli)) {
    http_response_code(500);
    echo json_encode(['error' => 'Keine aktive MySQLi $conn Verbindung vorhanden.']);
    exit;
}

$userId = $_SESSION['user_id'] 
    ?? $_SESSION['id'] 
    ?? $_SESSION['user']['id'] 
    ?? $_SESSION['user_email'] 
    ?? null;

$rawInput = file_get_contents('php://input');
$data = json_decode($rawInput, true);

if (!$data) {
    $data = $_POST;
}

if (!$userId && !empty($data['user_id'])) {
    $userId = preg_replace('/[^a-zA-Z0-9_\-\.@]/', '', $data['user_id']);
}

if (!$userId) {
    echo json_encode(['success' => false, 'guest' => true, 'message' => 'Gast-Modus, keine DB-Speicherung.']);
    exit;
}

$mediaId      = isset($data['media_id']) ? trim($data['media_id']) : '';
$mediaType    = isset($data['media_type']) && in_array($data['media_type'], ['audio', 'video']) ? $data['media_type'] : 'video';
$title        = isset($data['title']) ? trim($data['title']) : 'Unbenanntes Medium';
$pageUrl      = isset($data['page_url']) ? trim($data['page_url']) : '';
$lastPosition = isset($data['last_position']) ? (float)$data['last_position'] : 0.0;
$duration     = isset($data['duration']) ? (float)$data['duration'] : 0.0;
$isDownloaded = !empty($data['is_downloaded']);
$isCompleted  = (!empty($data['is_completed'])) || ($duration > 0 && ($lastPosition / $duration) >= 0.95) ? 1 : 0;

if (empty($mediaId)) {
    http_response_code(400);
    echo json_encode(['error' => 'Fehlende media_id']);
    exit;
}

if ($lastPosition < 2 && !$isDownloaded && !$isCompleted) {
    echo json_encode(['success' => true, 'skipped' => true, 'message' => 'Position < 2s wird nicht in DB gespeichert.']);
    exit;
}

$stmt = $conn->prepare("
    INSERT INTO `media_playback_progress` 
        (`user_id`, `media_id`, `media_type`, `title`, `page_url`, `last_position`, `duration`, `is_completed`)
    VALUES 
        (?, ?, ?, ?, ?, ?, ?, ?)
    ON DUPLICATE KEY UPDATE
        `title` = VALUES(`title`),
        `page_url` = VALUES(`page_url`),
        `last_position` = VALUES(`last_position`),
        `duration` = VALUES(`duration`),
        `is_completed` = VALUES(`is_completed`),
        `updated_at` = CURRENT_TIMESTAMP
");

if (!$stmt) {
    error_log('Playback progress save failed: ' . $conn->error);
    echo json_encode(['success' => false, 'db_error' => 'Datenbankfehler.']);
    exit;
}

$stmt->bind_param(
    "sssssddi",
    $userId,
    $mediaId,
    $mediaType,
    $title,
    $pageUrl,
    $lastPosition,
    $duration,
    $isCompleted
);

$success = $stmt->execute();
$stmt->close();

if ($success) {
    $pruneStmt = $conn->prepare("
        DELETE FROM `media_playback_progress` 
        WHERE `user_id` = ? 
          AND `id` NOT IN (
              SELECT `id` FROM (
                  SELECT `id` FROM `media_playback_progress` 
                  WHERE `user_id` = ? 
                  ORDER BY `updated_at` DESC 
                  LIMIT 50
              ) AS keep_rows
          )
    ");
    if ($pruneStmt) {
        $pruneStmt->bind_param("ss", $userId, $userId);
        $pruneStmt->execute();
        $pruneStmt->close();
    }
}

echo json_encode([
    'success' => $success,
    'media_id' => $mediaId,
    'position' => $lastPosition,
    'is_completed' => (bool)$isCompleted
]);

$conn->close();