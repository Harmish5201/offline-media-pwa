<?php
$configPath = dirname(__DIR__, 2) . '/config.php';
if (!is_file($configPath)) {
    $configPath = dirname(__DIR__, 3) . '/config.php';
}
if (is_file($configPath)) {
    require_once $configPath;
}

$fallbackThumb = defined('DEFAULT_VIDEO_THUMB') ? DEFAULT_VIDEO_THUMB : '/assets/img/pwa-logo-512.png';
$videoId = isset($_GET['video_id']) ? preg_replace('/[^0-9]/', '', $_GET['video_id']) : '';

if (empty($videoId)) {
    header('Location: ' . $fallbackThumb);
    exit;
}

$cacheDir = sys_get_temp_dir() . '/vimeo_thumbs';
if (!is_dir($cacheDir)) {
    @mkdir($cacheDir, 0755, true);
}
$cacheFile = $cacheDir . '/' . $videoId . '.txt';

if (file_exists($cacheFile) && (time() - filemtime($cacheFile) < 86400 * 7)) {
    $cachedUrl = file_get_contents($cacheFile);
    if (!empty($cachedUrl)) {
        header("Location: $cachedUrl");
        exit;
    }
}

$vimeoAccessToken = defined('VIMEO_ACCESS_TOKEN')
    ? VIMEO_ACCESS_TOKEN
    : (getenv('VIMEO_ACCESS_TOKEN') ?: '');

if ($vimeoAccessToken === '' || $vimeoAccessToken === 'your_vimeo_access_token') {
    header('Location: ' . $fallbackThumb);
    exit;
}

$url = "https://api.vimeo.com/videos/{$videoId}";

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_TIMEOUT, 3);
curl_setopt($ch, CURLOPT_HTTPHEADER, [
    "Authorization: Bearer {$vimeoAccessToken}",
    "Accept: application/vnd.vimeo.*+json;version=3.4"
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

$thumbUrl = null;
if ($httpCode === 200) {
    $data = json_decode($response, true);
    if (!empty($data['pictures']['sizes'])) {
        $sizes = $data['pictures']['sizes'];
        $best = end($sizes);
        $thumbUrl = $best['link'] ?? null;
    }
}

if ($thumbUrl) {
    @file_put_contents($cacheFile, $thumbUrl);
    header("Location: $thumbUrl");
} else {
    header('Location: ' . $fallbackThumb);
}
exit;