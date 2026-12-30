<?php
header('Content-Type: application/json');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$rootPath = dirname(__DIR__, 2);
if (!file_exists($rootPath . '/php/db-connect.php')) {
    $rootPath = dirname(__DIR__, 3);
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

if (!$userId && !empty($_GET['user_id'])) {
    $userId = preg_replace('/[^a-zA-Z0-9_\-\.@]/', '', $_GET['user_id']);
}

if (!$userId) {
    echo json_encode([
        'found' => false,
        'guest' => true,
        'message' => 'Kein eingeloggter Nutzer gefunden.'
    ]);
    exit;
}

$mediaId = isset($_GET['media_id']) ? trim($_GET['media_id']) : null;
$action  = isset($_GET['action']) ? trim($_GET['action']) : '';

if ($mediaId) {
    $stmt = $conn->prepare("
        SELECT `last_position`, `duration`, `is_completed`, `updated_at` 
        FROM `media_playback_progress` 
        WHERE `user_id` = ? AND `media_id` = ?
        LIMIT 1
    ");

    if (!$stmt) {
        error_log('Playback progress query failed: ' . $conn->error);
        echo json_encode([
            'found' => false,
            'db_error' => 'Datenbankfehler.'
        ]);
        exit;
    }

    $stmt->bind_param("ss", $userId, $mediaId);
    $stmt->execute();
    
    $last_pos = 0.0;
    $dur = 0.0;
    $is_comp = 0;
    $updated = null;

    $stmt->bind_result($last_pos, $dur, $is_comp, $updated);
    
    if ($stmt->fetch()) {
        echo json_encode([
            'found' => true,
            'last_position' => (float)$last_pos,
            'duration' => (float)$dur,
            'is_completed' => (bool)$is_comp,
            'updated_at' => $updated
        ]);
    } else {
        echo json_encode([
            'found' => false,
            'last_position' => 0
        ]);
    }
    
    $stmt->close();
    $conn->close();
    exit;
}

$limit = isset($_GET['limit']) ? min((int)$_GET['limit'], 50) : 10;

$stmt = $conn->prepare("
    SELECT `media_id`, `media_type`, `title`, `page_url`, `last_position`, `duration`, `is_completed`, `updated_at`
    FROM `media_playback_progress`
    WHERE `user_id` = ?
    ORDER BY `updated_at` DESC
    LIMIT ?
");

if (!$stmt) {
    error_log('Playback history query failed: ' . $conn->error);
    echo json_encode(['success' => false, 'error' => 'Datenbankfehler.', 'history' => []]);
    exit;
}

$stmt->bind_param("si", $userId, $limit);
$stmt->execute();

$m_id = ''; $m_type = ''; $title = ''; $page_url = ''; $l_pos = 0.0; $dur = 0.0; $is_c = 0; $upd = '';
$stmt->bind_result($m_id, $m_type, $title, $page_url, $l_pos, $dur, $is_c, $upd);

$history = [];
while ($stmt->fetch()) {
    $history[] = [
        'media_id'      => $m_id,
        'media_type'    => $m_type,
        'title'         => $title,
        'page_url'      => $page_url,
        'last_position' => (float)$l_pos,
        'duration'      => (float)$dur,
        'is_completed'  => (bool)$is_c,
        'updated_at'    => $upd
    ];
}

echo json_encode([
    'success' => true,
    'count' => count($history),
    'history' => $history
]);

$stmt->close();
$conn->close();