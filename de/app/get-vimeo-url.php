<?php
header('Content-Type: application/json');

$videoId = isset($_GET['video_id']) ? preg_replace('/[^0-9]/', '', $_GET['video_id']) : '';

if (empty($videoId)) {
    http_response_code(400);
    echo json_encode(['error' => 'Fehlende Video-ID']);
    exit;
}

$configPath = dirname(__DIR__, 2) . '/config.php';
if (!is_file($configPath)) {
    $configPath = dirname(__DIR__, 3) . '/config.php';
}
if (is_file($configPath)) {
    require_once $configPath;
}

$vimeoAccessToken = defined('VIMEO_ACCESS_TOKEN')
    ? VIMEO_ACCESS_TOKEN
    : (getenv('VIMEO_ACCESS_TOKEN') ?: '');

if ($vimeoAccessToken === '' || $vimeoAccessToken === 'your_vimeo_access_token') {
    http_response_code(500);
    echo json_encode(['error' => 'Vimeo-Zugangsdaten sind nicht konfiguriert.']);
    exit;
}

$url = "https://api.vimeo.com/videos/{$videoId}";

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Authorization: Bearer {$vimeoAccessToken}",
    "Accept: application/vnd.vimeo.*+json;version=3.4"
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

if ($httpCode !== 200) {
    http_response_code(502);
    echo json_encode(['error' => 'Fehler beim Abrufen der Videodaten von Vimeo.']);
    exit;
}

$data = json_decode($response, true);

if (!isset($data['files']) || !is_array($data['files']) || empty($data['files'])) {
    http_response_code(404);
    echo json_encode(['error' => 'Keine MP4-Dateien verfügbar.']);
    exit;
}

$targetRendition = defined('VIMEO_DEFAULT_RENDITION')
    ? VIMEO_DEFAULT_RENDITION
    : (getenv('VIMEO_DEFAULT_RENDITION') ?: '720p');
$fallbackUrl = null;
$selectedUrl = null;

foreach ($data['files'] as $file) {
    if (isset($file['type']) && $file['type'] === 'video/mp4') {
        if (!$fallbackUrl) {
            $fallbackUrl = $file['link'];
        }
        if (isset($file['rendition']) && $file['rendition'] === $targetRendition) {
            $selectedUrl = $file['link'];
            break;
        }
    }
}

$finalUrl = $selectedUrl ? $selectedUrl : $fallbackUrl;

$thumbnailUrl = null;
if (!empty($data['pictures']['sizes'])) {
    $sizes = $data['pictures']['sizes'];
    $bestSize = end($sizes);
    $thumbnailUrl = $bestSize['link'] ?? null;
} elseif (!empty($data['pictures']['base_link'])) {
    $thumbnailUrl = $data['pictures']['base_link'];
}

if ($finalUrl) {
    echo json_encode([
        'url' => $finalUrl,
        'thumbnail' => $thumbnailUrl
    ]);
} else {
    http_response_code(404);
    echo json_encode(['error' => 'Keine MP4-Datei für dieses Video gefunden.']);
}