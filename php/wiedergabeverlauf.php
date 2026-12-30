<?php
$configFile = dirname(__DIR__) . '/config.php';
if (is_file($configFile)) {
    require_once $configFile;
}

$appName = defined('APP_NAME') ? APP_NAME : 'Media Library';
$appDebug = defined('APP_DEBUG') ? (bool)APP_DEBUG : false;
$loginUrl = defined('LOGIN_URL') ? LOGIN_URL : '/login.php';
$faviconUrl = defined('FAVICON_URL') ? FAVICON_URL : '/assets/img/favicon.png';
$defaultVideoThumb = defined('DEFAULT_VIDEO_THUMB') ? DEFAULT_VIDEO_THUMB : '/assets/img/pwa-logo-512.png';
$defaultAudioThumb = defined('DEFAULT_AUDIO_THUMB') ? DEFAULT_AUDIO_THUMB : '/assets/img/audio-placeholder.png';

ini_set('display_errors', $appDebug ? '1' : '0');
ini_set('display_startup_errors', $appDebug ? '1' : '0');
error_reporting($appDebug ? E_ALL : 0);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!function_exists('isLoggedIn')) {
    function isLoggedIn() {
        return isset($_SESSION['id']) && !empty($_SESSION['id']);
    }
}

if (!isLoggedIn()) {
    header('Location: ' . $loginUrl);
    exit;
}

$userId = $_SESSION['user_id'] 
    ?? $_SESSION['id'] 
    ?? $_SESSION['user']['id'] 
    ?? $_SESSION['user_email'] 
    ?? null;

require_once __DIR__ . '/db-connect.php';

function formatDesktopUrl($url) {
    if (!$url) return '#';
    $url = str_replace('/de/app/', '/de/', $url);
    $url = str_replace('/app/', '/', $url);
    return $url;
}

if (isset($_POST['action']) && $_POST['action'] === 'delete_history_item') {
    header('Content-Type: application/json');
    $delMediaId = trim($_POST['media_id'] ?? '');
    if ($delMediaId && $userId && isset($conn) && $conn instanceof mysqli) {
        $delStmt = $conn->prepare("DELETE FROM `media_playback_progress` WHERE `user_id` = ? AND `media_id` = ?");
        if ($delStmt) {
            $delStmt->bind_param("ss", $userId, $delMediaId);
            $delStmt->execute();
            $delStmt->close();
            echo json_encode(['success' => true]);
            exit;
        }
    }
    echo json_encode(['success' => false]);
    exit;
}

$historyItems = [];
if (isset($conn) && $conn instanceof mysqli && $userId) {
    $stmt = $conn->prepare("
        SELECT `id`, `media_id`, `media_type`, `title`, `page_url`, `last_position`, `duration`, `is_completed`, `updated_at`
        FROM `media_playback_progress`
        WHERE `user_id` = ?
        ORDER BY `updated_at` DESC
        LIMIT 50
    ");
    
    if ($stmt) {
        $stmt->bind_param("s", $userId);
        $stmt->execute();
        
        $r_id = 0; $r_media_id = ''; $r_media_type = ''; $r_title = ''; 
        $r_page_url = ''; $r_last_pos = 0.0; $r_duration = 0.0; 
        $r_is_comp = 0; $r_updated = '';

        $stmt->bind_result($r_id, $r_media_id, $r_media_type, $r_title, $r_page_url, $r_last_pos, $r_duration, $r_is_comp, $r_updated);

        while ($stmt->fetch()) {
            $historyItems[] = [
                'id'            => $r_id,
                'media_id'      => $r_media_id,
                'media_type'    => $r_media_type,
                'title'         => $r_title,
                'page_url'      => formatDesktopUrl($r_page_url),
                'last_position' => (float)$r_last_pos,
                'duration'      => (float)$r_duration,
                'is_completed'  => (bool)$r_is_comp,
                'updated_at'    => $r_updated
            ];
        }
        $stmt->close();
    }
}

function formatTime($seconds) {
    if (!$seconds || $seconds <= 0) return '0:00';
    $hours = floor($seconds / 3600);
    $mins = floor(($seconds % 3600) / 60);
    $secs = floor($seconds % 60);
    if ($hours > 0) {
        return sprintf('%d:%02d:%02d', $hours, $mins, $secs);
    }
    return sprintf('%d:%02d', $mins, $secs);
}
?>
<!doctype html>
<html class="no-js" lang="de">
<head>
    <meta charset="utf-8">
    <meta http-equiv="x-ua-compatible" content="ie=edge">
    <title>Wiedergabeverlauf | <?= htmlspecialchars($appName) ?></title>
    <meta name="description" content="Dein persönlicher Wiedergabeverlauf, fortsetzen und heruntergeladene Inhalte">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="shortcut icon" type="image/x-icon" href="<?= htmlspecialchars($faviconUrl) ?>">

    <?php
    $stylesheetsPartial = dirname(__DIR__) . '/de/includes/stylesheets.php';
    if (is_file($stylesheetsPartial)) {
        include $stylesheetsPartial;
    }
    ?>

    <style>
        :root {
            --primary-orange: #FF9800;
            --primary-dark: #222222;
            --primary-light: #FFFFFF;
            --gray-light: #F5F5F5;
            --gray-medium: #E0E0E0;
            --gray-dark: #666666;
            --success-bg: rgba(255, 152, 0, 0.08);
        }

        .leaderboard-card {
            background: var(--primary-light);
            border-radius: 12px;
            padding: 35px;
            box-shadow: 0 8px 30px rgba(0,0,0,0.08);
            margin-bottom: 30px;
            border: 1px solid var(--gray-medium);
        }

        .history-controls {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 15px;
            margin-bottom: 25px;
            padding-bottom: 18px;
            border-bottom: 1px solid var(--gray-medium);
        }

        .filter-group {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }

        .filter-btn {
            background: var(--gray-light);
            border: 1px solid var(--gray-medium);
            color: var(--primary-dark);
            padding: 7px 16px;
            border-radius: 20px;
            font-size: 0.9rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .filter-btn:hover {
            border-color: var(--primary-orange);
            color: var(--primary-orange);
        }

        .filter-btn.active {
            background: var(--primary-orange);
            color: #fff;
            border-color: var(--primary-orange);
        }

        .download-toggle-wrap {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .toggle-label {
            font-size: 0.9rem;
            font-weight: 700;
            color: var(--primary-dark);
            cursor: pointer;
            user-select: none;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .switch {
            position: relative;
            display: inline-block;
            width: 44px;
            height: 24px;
        }

        .switch input {
            opacity: 0;
            width: 0;
            height: 0;
        }

        .slider {
            position: absolute;
            cursor: pointer;
            top: 0; left: 0; right: 0; bottom: 0;
            background-color: var(--gray-medium);
            transition: .3s;
            border-radius: 24px;
        }

        .slider:before {
            position: absolute;
            content: "";
            height: 18px;
            width: 18px;
            left: 3px;
            bottom: 3px;
            background-color: white;
            transition: .3s;
            border-radius: 50%;
        }

        input:checked + .slider {
            background-color: var(--primary-orange);
        }

        input:checked + .slider:before {
            transform: translateX(20px);
        }

        .offline-status-banner {
            display: none;
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
            padding: 12px 18px;
            border-radius: 8px;
            margin-bottom: 20px;
            font-size: 0.9rem;
            font-weight: 600;
            align-items: center;
            gap: 10px;
        }

        .history-grid {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }

        .history-card {
            display: grid;
            grid-template-columns: 140px 1fr auto;
            gap: 18px;
            background: var(--primary-light);
            border: 1px solid var(--gray-medium);
            border-radius: 10px;
            padding: 14px;
            transition: all 0.2s ease;
            position: relative;
            align-items: center;
        }

        .history-card:hover {
            border-color: var(--primary-orange);
            box-shadow: 0 4px 15px rgba(0,0,0,0.06);
        }

        .card-thumb-wrap {
            position: relative;
            width: 140px;
            height: 84px;
            border-radius: 8px;
            overflow: hidden;
            background: var(--primary-dark);
            display: flex;
            align-items: center;
            justify-content: center;
            text-decoration: none;
        }

        .card-thumb {
            width: 100%;
            height: 100%;
            object-fit: cover;
            opacity: 0.9;
            transition: transform 0.3s ease;
        }

        .history-card:hover .card-thumb {
            transform: scale(1.05);
        }

        .thumb-type-badge {
            position: absolute;
            top: 6px;
            left: 6px;
            background: rgba(0,0,0,0.7);
            color: #fff;
            font-size: 0.72rem;
            font-weight: 700;
            padding: 2px 7px;
            border-radius: 4px;
            text-transform: uppercase;
        }

        .thumb-play-overlay {
            position: absolute;
            width: 32px;
            height: 32px;
            background: var(--primary-orange);
            color: #fff;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            box-shadow: 0 2px 6px rgba(0,0,0,0.3);
        }

        .card-content {
            display: flex;
            flex-direction: column;
            gap: 6px;
            min-width: 0;
        }

        .card-title {
            font-size: 1.05rem;
            font-weight: 700;
            color: var(--primary-dark);
            text-decoration: none;
            word-break: break-word;
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
        }

        .card-title:hover {
            color: var(--primary-orange);
            text-decoration: underline;
        }

        .card-meta {
            display: flex;
            align-items: center;
            gap: 12px;
            font-size: 0.82rem;
            color: var(--gray-dark);
            flex-wrap: wrap;
        }

        .progress-bar-container {
            width: 100%;
            max-width: 280px;
            height: 6px;
            background: var(--gray-light);
            border-radius: 999px;
            overflow: hidden;
            margin-top: 4px;
        }

        .progress-bar-fill {
            height: 100%;
            background: var(--primary-orange);
            border-radius: 999px;
        }

        .offline-download-badge {
            display: none;
            align-items: center;
            gap: 5px;
            font-size: 0.75rem;
            font-weight: 700;
            color: #15803d;
            background: #dcfce7;
            padding: 3px 8px;
            border-radius: 999px;
        }

        .card-actions {
            display: flex;
            align-items: center;
            gap: 10px;
            padding-left: 10px;
        }

        .btn-action {
            width: 36px;
            height: 36px;
            border-radius: 8px;
            border: 1px solid var(--gray-medium);
            background: var(--primary-light);
            color: var(--gray-dark);
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
            transition: all 0.2s ease;
        }

        .btn-action:hover {
            background: #fee2e2;
            color: #dc2626;
            border-color: #fca5a5;
        }

        .btn-resume {
            background: var(--primary-orange);
            color: #fff !important;
            text-decoration: none;
            padding: 8px 18px;
            border-radius: 8px;
            font-size: 0.88rem;
            font-weight: 700;
            white-space: nowrap;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: background 0.2s ease;
        }

        .btn-resume:hover {
            background: #ef8c00;
        }

        .empty-box {
            padding: 35px 20px;
            text-align: center;
            border-radius: 10px;
            background: var(--success-bg);
            border: 1px solid rgba(255, 152, 0, 0.25);
            color: var(--primary-dark);
        }

        @media (max-width: 767px) {
            .history-card {
                grid-template-columns: 1fr;
                gap: 12px;
            }
            .card-thumb-wrap {
                width: 100%;
                height: 160px;
            }
            .card-actions {
                justify-content: space-between;
                padding-left: 0;
                border-top: 1px solid var(--gray-light);
                padding-top: 10px;
            }
            .btn-resume {
                flex-grow: 1;
                text-align: center;
                justify-content: center;
            }
        }
    </style>
</head>

<body>

<button class="scroll__top scroll-to-target" data-target="html">
    <i class="fas fa-angle-up"></i>
</button>

<?php
$headerPartial = dirname(__DIR__) . '/de/includes/header-all.php';
if (is_file($headerPartial)) {
    include $headerPartial;
}
?>

<main>
    <section class="stories-post-area section__hover-line pt-75 pb-40">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-lg-10">

                    <div class="section__title-wrap mb-40">
                        <div class="row align-items-end">
                            <div class="col-sm-12">
                                <div class="section__title text-center leaderboard-header">
                                    <span class="section__sub-title leaderboard-subtitle">Mediathek & Lernen</span>
                                    <h3 class="section__main-title">Wiedergabeverlauf</h3>
                                    <p class="leaderboard-intro" style="margin-top: 15px;">
                                        Hier findest du deine letzten Lektionen und Podcasts – lerne direkt weiter oder greife offline auf deine Downloads zu!
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="leaderboard-card">

                        <div class="offline-status-banner" id="offline-banner">
                            <i class="fas fa-wifi-slash"></i>
                            <span>Du bist aktuell offline. Es werden nur lokal heruntergeladene Inhalte angezeigt.</span>
                        </div>

                        <div class="history-controls">
                            <div class="filter-group">
                                <button class="filter-btn active" data-filter="all">Alle</button>
                                <button class="filter-btn" data-filter="video">🎬 Videos</button>
                                <button class="filter-btn" data-filter="audio">🎧 Audios & Podcasts</button>
                            </div>

                            <div class="download-toggle-wrap">
                                <label class="toggle-label" for="downloads-toggle">
                                    <i class="fas fa-arrow-circle-down" style="color: var(--primary-orange);"></i> Nur Downloads
                                </label>
                                <label class="switch">
                                    <input type="checkbox" id="downloads-toggle">
                                    <span class="slider"></span>
                                </label>
                            </div>
                        </div>

                        <div class="history-grid" id="history-grid">
                            <?php if (empty($historyItems)): ?>
                                <div class="empty-box" id="empty-state-db">
                                    <i class="fas fa-play-circle" style="font-size: 2.5rem; color: var(--primary-orange); margin-bottom: 12px; display: block;"></i>
                                    <strong>Noch keine Wiedergabe-Historie vorhanden.</strong>
                                    <p style="margin-top: 6px; color: var(--gray-dark); font-size: 0.95rem;">
                                        Starte ein Video oder einen Podcast in deinen Kursen, um hier weiterzulernen.
                                    </p>
                                </div>
                            <?php else: ?>
                                <?php foreach ($historyItems as $item): ?>
                                    <?php 
                                    $percent = ($item['duration'] > 0) ? min(round(($item['last_position'] / $item['duration']) * 100), 100) : 0;
                                    
                                    if ($item['media_type'] === 'video') {
                                        $numericId = preg_replace('/[^0-9]/', '', $item['media_id']);
                                        $thumbUrl = $numericId ? "/de/includes/get-vimeo-thumb.php?video_id={$numericId}" : $defaultVideoThumb;
                                    } else {
                                        $thumbUrl = $defaultAudioThumb;
                                    }
                                    ?>
                                    <div class="history-card" 
                                         id="card-<?= htmlspecialchars($item['media_id']) ?>"
                                         data-media-id="<?= htmlspecialchars($item['media_id']) ?>"
                                         data-media-type="<?= htmlspecialchars($item['media_type']) ?>"
                                         data-is-downloaded="false">
                                        
                                        <a href="<?= htmlspecialchars($item['page_url']) ?>" class="card-thumb-wrap">
                                            <img src="<?= htmlspecialchars($thumbUrl) ?>" 
                                                 alt="Cover" 
                                                 class="card-thumb"
                                                 loading="lazy"
                                                 onerror="this.src='<?= htmlspecialchars(($item['media_type'] === 'audio') ? $defaultAudioThumb : $defaultVideoThumb) ?>'">
                                            <span class="thumb-type-badge"><?= ($item['media_type'] === 'video') ? 'Video' : 'Audio' ?></span>
                                            <div class="thumb-play-overlay"><i class="fas fa-play"></i></div>
                                        </a>

                                        <div class="card-content">
                                            <a href="<?= htmlspecialchars($item['page_url']) ?>" class="card-title">
                                                <?= htmlspecialchars($item['title']) ?>
                                            </a>

                                            <div class="card-meta">
                                                <span>
                                                    <i class="far fa-clock"></i> <?= formatTime($item['last_position']) ?> / <?= formatTime($item['duration']) ?> (<?= $percent ?>%)
                                                </span>
                                                <span class="offline-download-badge" id="badge-<?= htmlspecialchars($item['media_id']) ?>">
                                                    <i class="fas fa-check-circle"></i> Offline gespeichert
                                                </span>
                                            </div>

                                            <div class="progress-bar-container">
                                                <div class="progress-bar-fill" style="width: <?= $percent ?>%;"></div>
                                            </div>
                                        </div>

                                        <div class="card-actions">
                                            <a href="<?= htmlspecialchars($item['page_url']) ?>" class="btn-resume">
                                                <i class="fas fa-play"></i> Fortsetzen
                                            </a>

                                            <button class="btn-action btn-delete-download" 
                                                    id="btn-del-dl-<?= htmlspecialchars($item['media_id']) ?>"
                                                    title="Vom Gerät löschen"
                                                    style="display: none;"
                                                    onclick="deleteLocalDownload('<?= htmlspecialchars($item['media_id']) ?>', '<?= htmlspecialchars($item['media_type']) ?>')">
                                                <i class="fas fa-trash-alt" style="color: #ea580c;"></i>
                                            </button>

                                            <button class="btn-action btn-delete-history" 
                                                    id="btn-del-hist-<?= htmlspecialchars($item['media_id']) ?>"
                                                    title="Aus Verlauf entfernen"
                                                    onclick="deleteHistoryItem('<?= htmlspecialchars($item['media_id']) ?>')">
                                                <i class="fas fa-times"></i>
                                            </button>
                                        </div>

                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>

                            <div class="empty-box" id="empty-state-filtered" style="display: none;">
                                <i class="fas fa-filter" style="font-size: 2rem; color: var(--primary-orange); margin-bottom: 10px; display: block;"></i>
                                Keine Einträge für diesen Filter gefunden.
                            </div>
                        </div>

                    </div>

                </div>
            </div>
        </div>
    </section>
</main>

<?php
$footerPartial = dirname(__DIR__) . '/de/includes/footer.php';
if (is_file($footerPartial)) {
    include $footerPartial;
}
?>

<script type="module">
import { openDB } from 'https://cdn.jsdelivr.net/npm/idb@8/+esm';

const AUDIO_DB_NAME = 'media-audio-downloads';
const VIDEO_DB_NAME = 'media-video-downloads';
const DB_VERSION = 2;

let activeTypeFilter = 'all';
let isDownloadsOnly = false;

function formatDesktopUrl(url) {
    if (!url || url === '#') return '#';
    return url.replace('/de/app/', '/de/').replace('/app/', '/');
}

async function syncOfflineDownloadsToUI() {
    const grid = document.getElementById('history-grid');
    const emptyDb = document.getElementById('empty-state-db');

    let videoDb = null;
    let audioDb = null;

    try { videoDb = await openDB(VIDEO_DB_NAME, DB_VERSION); } catch (e) {}
    try { audioDb = await openDB(AUDIO_DB_NAME, DB_VERSION); } catch (e) {}

    document.querySelectorAll('.history-card').forEach(async (card) => {
        const mediaId = card.getAttribute('data-media-id');
        const mediaType = card.getAttribute('data-media-type');
        const img = card.querySelector('.card-thumb');

        if (mediaType === 'audio' && img) {
            img.src = '/assets/img/audio-placeholder.png';
        } else if (mediaType === 'video' && img) {
            const cachedThumb = localStorage.getItem(`media_thumb_${mediaId}`);
            if (cachedThumb && !img.src.startsWith('blob:')) {
                img.src = cachedThumb;
            }

            if (videoDb) {
                try {
                    const stored = await videoDb.get('videos', mediaId);
                    if (stored) {
                        card.setAttribute('data-is-downloaded', 'true');
                        const badge = document.getElementById(`badge-${mediaId}`);
                        if (badge) badge.style.display = 'inline-flex';

                        const btnDelDl = document.getElementById(`btn-del-dl-${mediaId}`);
                        if (btnDelDl) btnDelDl.style.display = 'flex';

                        const btnDelHist = document.getElementById(`btn-del-hist-${mediaId}`);
                        if (btnDelHist) btnDelHist.style.display = 'none';

                        if (stored.thumbnailBlob) {
                            img.src = URL.createObjectURL(stored.thumbnailBlob);
                        }
                    }
                } catch (e) {}
            }
        }
    });

    if (videoDb) {
        try {
            const videoKeys = await videoDb.getAllKeys('videos');
            for (const vKey of videoKeys) {
                const data = await videoDb.get('videos', vKey);
                let card = document.getElementById(`card-${vKey}`);

                if (!card && data) {
                    const title = data.title || 'Heruntergeladenes Video';
                    const pageUrl = formatDesktopUrl(data.pageUrl || '#');
                    const thumbSrc = data.thumbnailBlob ? URL.createObjectURL(data.thumbnailBlob) : (localStorage.getItem(`media_thumb_${vKey}`) || '/assets/img/pwa-logo-512.png');

                    const newCard = document.createElement('div');
                    newCard.className = 'history-card';
                    newCard.id = `card-${vKey}`;
                    newCard.setAttribute('data-media-id', vKey);
                    newCard.setAttribute('data-media-type', 'video');
                    newCard.setAttribute('data-is-downloaded', 'true');

                    newCard.innerHTML = `
                        <a href="${pageUrl}" class="card-thumb-wrap">
                            <img src="${thumbSrc}" alt="Cover" class="card-thumb">
                            <span class="thumb-type-badge">Video</span>
                            <div class="thumb-play-overlay"><i class="fas fa-play"></i></div>
                        </a>
                        <div class="card-content">
                            <a href="${pageUrl}" class="card-title">${title}</a>
                            <div class="card-meta">
                                <span class="offline-download-badge" style="display: inline-flex;">
                                    <i class="fas fa-check-circle"></i> Offline gespeichert
                                </span>
                            </div>
                        </div>
                        <div class="card-actions">
                            <a href="${pageUrl}" class="btn-resume">
                                <i class="fas fa-play"></i> Fortsetzen
                            </a>
                            <button class="btn-action btn-delete-download" 
                                    id="btn-del-dl-${vKey}"
                                    title="Vom Gerät löschen"
                                    onclick="deleteLocalDownload('${vKey}', 'video')">
                                <i class="fas fa-trash-alt" style="color: #ea580c;"></i>
                            </button>
                        </div>
                    `;
                    grid.prepend(newCard);
                    if (emptyDb) emptyDb.style.display = 'none';
                }
            }
        } catch (e) {}
    }

    if (audioDb) {
        try {
            const audioKeys = await audioDb.getAllKeys('audios');
            for (const aKey of audioKeys) {
                const data = await audioDb.get('audios', aKey);
                const mediaId = 'audio_' + aKey.split('/').pop().replace(/[^a-zA-Z0-9_\-\.]/g, '_');
                let card = document.getElementById(`card-${mediaId}`);

                if (card) {
                    card.setAttribute('data-is-downloaded', 'true');
                    const badge = document.getElementById(`badge-${mediaId}`);
                    if (badge) badge.style.display = 'inline-flex';

                    const btnDelDl = document.getElementById(`btn-del-dl-${mediaId}`);
                    if (btnDelDl) btnDelDl.style.display = 'flex';

                    const btnDelHist = document.getElementById(`btn-del-hist-${mediaId}`);
                    if (btnDelHist) btnDelHist.style.display = 'none';
                } else if (data) {
                    const title = data.title || 'Heruntergeladener Podcast';
                    const pageUrl = formatDesktopUrl(data.pageUrl || '#');

                    const newCard = document.createElement('div');
                    newCard.className = 'history-card';
                    newCard.id = `card-${mediaId}`;
                    newCard.setAttribute('data-media-id', mediaId);
                    newCard.setAttribute('data-media-type', 'audio');
                    newCard.setAttribute('data-is-downloaded', 'true');

                    newCard.innerHTML = `
                        <a href="${pageUrl}" class="card-thumb-wrap">
                            <img src="/assets/img/audio-placeholder.png" alt="Cover" class="card-thumb">
                            <span class="thumb-type-badge">Audio</span>
                            <div class="thumb-play-overlay"><i class="fas fa-play"></i></div>
                        </a>
                        <div class="card-content">
                            <a href="${pageUrl}" class="card-title">${title}</a>
                            <div class="card-meta">
                                <span class="offline-download-badge" style="display: inline-flex;">
                                    <i class="fas fa-check-circle"></i> Offline gespeichert
                                </span>
                            </div>
                        </div>
                        <div class="card-actions">
                            <a href="${pageUrl}" class="btn-resume">
                                <i class="fas fa-play"></i> Fortsetzen
                            </a>
                            <button class="btn-action btn-delete-download" 
                                    id="btn-del-dl-${mediaId}"
                                    title="Vom Gerät löschen"
                                    onclick="deleteLocalDownload('${mediaId}', 'audio')">
                                <i class="fas fa-trash-alt" style="color: #ea580c;"></i>
                            </button>
                        </div>
                    `;
                    grid.prepend(newCard);
                    if (emptyDb) emptyDb.style.display = 'none';
                }
            }
        } catch (e) {}
    }

    applyFilters();
}

function applyFilters() {
    const cards = document.querySelectorAll('.history-card');
    let visibleCount = 0;

    cards.forEach(card => {
        const type = card.getAttribute('data-media-type');
        const isDownloaded = card.getAttribute('data-is-downloaded') === 'true';

        const matchesType = (activeTypeFilter === 'all' || type === activeTypeFilter);
        const matchesDownload = (!isDownloadsOnly || isDownloaded);

        if (matchesType && matchesDownload) {
            card.style.display = 'grid';
            visibleCount++;
        } else {
            card.style.display = 'none';
        }
    });

    const emptyFiltered = document.getElementById('empty-state-filtered');
    if (emptyFiltered) {
        emptyFiltered.style.display = (visibleCount === 0 && cards.length > 0) ? 'block' : 'none';
    }
}

document.querySelectorAll('.filter-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        activeTypeFilter = btn.getAttribute('data-filter');
        applyFilters();
    });
});

const toggle = document.getElementById('downloads-toggle');
if (toggle) {
    toggle.addEventListener('change', (e) => {
        isDownloadsOnly = e.target.checked;
        applyFilters();
    });
}

function checkOnlineStatus() {
    const banner = document.getElementById('offline-banner');
    if (!navigator.onLine) {
        if (banner) banner.style.display = 'flex';
        if (toggle) toggle.checked = true;
        isDownloadsOnly = true;
    } else {
        if (banner) banner.style.display = 'none';
    }
    applyFilters();
}

window.addEventListener('online', checkOnlineStatus);
window.addEventListener('offline', checkOnlineStatus);

window.deleteLocalDownload = async function(mediaId, mediaType) {
    if (!confirm('Möchten Sie diese Datei von deinen Offline-Downloads löschen?')) return;

    try {
        if (mediaType === 'video') {
            const db = await openDB(VIDEO_DB_NAME, DB_VERSION);
            await db.delete('videos', mediaId);
        } else {
            const db = await openDB(AUDIO_DB_NAME, DB_VERSION);
            const keys = await db.getAllKeys('audios');
            for (const k of keys) {
                if (k.includes(mediaId.replace('audio_', '')) || mediaId.includes(k)) {
                    await db.delete('audios', k);
                }
            }
        }

        const card = document.getElementById(`card-${mediaId}`);
        if (card) {
            card.setAttribute('data-is-downloaded', 'false');
            const badge = document.getElementById(`badge-${mediaId}`);
            if (badge) badge.style.display = 'none';

            const btnDelDl = document.getElementById(`btn-del-dl-${mediaId}`);
            if (btnDelDl) btnDelDl.style.display = 'none';

            const btnDelHist = document.getElementById(`btn-del-hist-${mediaId}`);
            if (btnDelHist) btnDelHist.style.display = 'flex';
        }
        applyFilters();
    } catch (err) {
        alert('Fehler beim Löschen des Downloads.');
    }
};

window.deleteHistoryItem = async function(mediaId) {
    if (!confirm('Diesen Eintrag wirklich aus deinem Wiedergabeverlauf entfernen?')) return;

    try {
        const formData = new FormData();
        formData.append('action', 'delete_history_item');
        formData.append('media_id', mediaId);

        const res = await fetch('/php/wiedergabeverlauf.php', {
            method: 'POST',
            body: formData
        });

        const json = await res.json();
        if (json.success) {
            const card = document.getElementById(`card-${mediaId}`);
            if (card) {
                card.style.opacity = '0';
                card.style.transform = 'scale(0.95)';
                setTimeout(() => {
                    card.remove();
                    applyFilters();
                }, 250);
            }
            try {
                localStorage.removeItem(`media_progress_${mediaId}`);
                localStorage.removeItem(`media_thumb_${mediaId}`);
            } catch (e) {}
        }
    } catch (e) {
        alert('Fehler beim Entfernen aus dem Verlauf.');
    }
};

syncOfflineDownloadsToUI();
checkOnlineStatus();
</script>

</body>
</html>