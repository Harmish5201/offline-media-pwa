import { openDB, deleteDB } from 'https://cdn.jsdelivr.net/npm/idb@8/+esm';

const VIDEO_DB_NAME = 'media-video-downloads';
const VIDEO_STORE_NAME = 'videos';
const DB_VERSION = 2;

async function getVideoDb() {
  try {
    const db = await openDB(VIDEO_DB_NAME, DB_VERSION, {
      upgrade(db) {
        if (!db.objectStoreNames.contains(VIDEO_STORE_NAME)) {
          db.createObjectStore(VIDEO_STORE_NAME);
        }
      },
    });
    if (!db.objectStoreNames.contains(VIDEO_STORE_NAME)) {
      db.close();
      await deleteDB(VIDEO_DB_NAME);
      return await openDB(VIDEO_DB_NAME, DB_VERSION, {
        upgrade(db) {
          db.createObjectStore(VIDEO_STORE_NAME);
        },
      });
    }
    return db;
  } catch (err) {
    try {
      await deleteDB(VIDEO_DB_NAME);
      return await openDB(VIDEO_DB_NAME, DB_VERSION, {
        upgrade(db) {
          db.createObjectStore(VIDEO_STORE_NAME);
        },
      });
    } catch (e) {
      return null;
    }
  }
}

if (!document.getElementById('pwa-video-styles')) {
  const style = document.createElement('style');
  style.id = 'pwa-video-styles';
  style.textContent = `
    @keyframes progress-shimmer {
      0% { background-position: 0% 50%; }
      50% { background-position: 100% 50%; }
      100% { background-position: 0% 50%; }
    }
    .pwa-progress-fill {
      background: linear-gradient(90deg, #3b82f6 0%, #60a5fa 50%, #3b82f6 100%);
      background-size: 200% auto;
      animation: progress-shimmer 1.5s infinite linear;
    }
  `;
  document.head.appendChild(style);
}

function getEndpointUrl(filename) {
  const isApp = window.location.pathname.includes('/app/');
  return isApp ? `/de/app/includes/${filename}` : `/de/includes/${filename}`;
}

function loadVimeoSdk() {
  return new Promise((resolve) => {
    if (window.Vimeo && window.Vimeo.Player) {
      return resolve(window.Vimeo.Player);
    }
    const script = document.createElement('script');
    script.src = 'https://player.vimeo.com/api/player.js';
    script.onload = () => resolve(window.Vimeo.Player);
    script.onerror = () => resolve(null);
    document.head.appendChild(script);
  });
}

function getVideoTitle() {
  return document.querySelector('h1')?.innerText?.trim() || 
         document.querySelector('.page-title')?.innerText?.trim() || 
         document.title || 
         'Video';
}

async function preloadVideoThumbnail(numericVideoId, videoKey) {
  try {
    const cached = localStorage.getItem(`media_thumb_${videoKey}`);
    if (!cached && navigator.onLine) {
      const res = await fetch(`${getEndpointUrl('get-vimeo-url.php')}?video_id=${numericVideoId}`);
      if (res.ok) {
        const json = await res.json();
        if (json.thumbnail) {
          localStorage.setItem(`media_thumb_${videoKey}`, json.thumbnail);
        }
      }
    }
  } catch (e) {}
}

async function saveMediaProgress({ mediaId, mediaType, title, position, duration, isCompleted }) {
  if (!mediaId || isNaN(position) || position < 0) return;

  const now = Date.now();

  try {
    localStorage.setItem(`media_progress_${mediaId}`, JSON.stringify({
      position: Number(position),
      duration: Number(duration || 0),
      isCompleted: Boolean(isCompleted),
      savedAt: now
    }));
  } catch (e) {}

  if (navigator.onLine) {
    try {
      await fetch(getEndpointUrl('save-playback-progress.php'), {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify({
          media_id: mediaId,
          media_type: mediaType || 'video',
          title: title || getVideoTitle(),
          page_url: window.location.pathname + window.location.search,
          last_position: position,
          duration: duration || 0,
          is_completed: isCompleted ? 1 : 0
        }),
        keepalive: true
      });
    } catch (err) {}
  }
}

async function getMediaResumePosition(mediaId, title = '', mediaType = 'video') {
  let localData = null;
  try {
    const raw = localStorage.getItem(`media_progress_${mediaId}`);
    if (raw) localData = JSON.parse(raw);
  } catch (e) {}

  let localPos = (localData && !localData.isCompleted) ? Number(localData.position || 0) : 0;
  let localSavedAt = (localData && localData.savedAt) ? Number(localData.savedAt) : 0;
  let localDuration = localData ? Number(localData.duration || 0) : 0;
  let localCompleted = localData ? Boolean(localData.isCompleted) : false;

  let finalPos = localPos;

  if (navigator.onLine) {
    try {
      const res = await fetch(`${getEndpointUrl('get-playback-progress.php')}?media_id=${encodeURIComponent(mediaId)}`, {
        credentials: 'same-origin'
      });
      if (res.ok) {
        const json = await res.json();
        if (json.found) {
          const dbPos = Number(json.last_position || 0);
          const dbCompleted = Boolean(json.is_completed);
          const dbDuration = Number(json.duration || 0);
          const dbSavedAt = json.updated_at ? new Date(json.updated_at.replace(' ', 'T')).getTime() : 0;

          if (dbCompleted || localCompleted) {
            finalPos = 0;
          } else {
            if (localSavedAt > dbSavedAt || localPos > dbPos) {
              finalPos = localPos;
              if (localPos > dbPos && localPos > 3) {
                saveMediaProgress({
                  mediaId,
                  mediaType,
                  title: title || getVideoTitle(),
                  position: localPos,
                  duration: localDuration || dbDuration,
                  isCompleted: false
                });
              }
            } else {
              finalPos = dbPos;
              try {
                localStorage.setItem(`media_progress_${mediaId}`, JSON.stringify({
                  position: dbPos,
                  duration: dbDuration,
                  isCompleted: dbCompleted,
                  savedAt: dbSavedAt || Date.now()
                }));
              } catch (e) {}
            }
          }
        }
      }
    } catch (e) {}
  }

  return finalPos;
}

async function attachVimeoOnlineTracker(iframe, videoKey, numericVideoId) {
  const PlayerClass = await loadVimeoSdk();
  if (!PlayerClass) return;

  preloadVideoThumbnail(numericVideoId, videoKey);

  try {
    const player = new PlayerClass(iframe);
    const mediaTitle = getVideoTitle();
    let lastSavedTime = 0;
    let lastSaveTimestamp = 0;

    player.ready().then(async () => {
      const savedPos = await getMediaResumePosition(videoKey, mediaTitle, 'video');
      const duration = await player.getDuration().catch(() => 0);
      
      if (savedPos > 5 && duration && savedPos < (duration - 5)) {
        player.setCurrentTime(savedPos).catch(() => {});
      }
    }).catch(() => {});

    const triggerSave = async (force = false) => {
      try {
        const currentTime = await player.getCurrentTime();
        const duration = await player.getDuration();
        const now = Date.now();

        if (!duration || isNaN(duration)) return;
        if (!force && (now - lastSaveTimestamp < 5000)) return;
        if (!force && Math.abs(currentTime - lastSavedTime) < 2) return;

        lastSavedTime = currentTime;
        lastSaveTimestamp = now;
        const isCompleted = currentTime >= (duration * 0.95);

        saveMediaProgress({
          mediaId: videoKey,
          mediaType: 'video',
          title: mediaTitle,
          position: currentTime,
          duration: duration,
          isCompleted
        });
      } catch (e) {}
    };

    player.on('timeupdate', () => triggerSave(false));
    player.on('pause', () => triggerSave(true));
    player.on('ended', () => triggerSave(true));
    window.addEventListener('pagehide', () => triggerSave(true));
    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'hidden') triggerSave(true);
    });
  } catch (e) {}
}

function attachNativeVideoTracker(video, videoKey) {
  const mediaTitle = getVideoTitle();
  let lastSavedTime = 0;
  let lastSaveTimestamp = 0;

  const restorePosition = async () => {
    const savedPos = await getMediaResumePosition(videoKey, mediaTitle, 'video');
    if (savedPos > 3 && video.duration && savedPos < (video.duration - 5)) {
      video.currentTime = savedPos;
    }
  };

  if (video.readyState >= 1) {
    restorePosition();
  } else {
    video.addEventListener('loadedmetadata', restorePosition, { once: true });
  }

  const triggerSave = (force = false) => {
    const now = Date.now();
    if (!video.duration || isNaN(video.duration)) return;
    if (!force && (now - lastSaveTimestamp < 5000)) return;
    if (!force && Math.abs(video.currentTime - lastSavedTime) < 2) return;

    lastSavedTime = video.currentTime;
    lastSaveTimestamp = now;
    const isCompleted = video.currentTime >= (video.duration * 0.95);

    saveMediaProgress({
      mediaId: videoKey,
      mediaType: 'video',
      title: mediaTitle,
      position: video.currentTime,
      duration: video.duration,
      isCompleted
    });
  };

  video.addEventListener('timeupdate', () => triggerSave(false));
  video.addEventListener('pause', () => triggerSave(true));
  video.addEventListener('ended', () => triggerSave(true));
  window.addEventListener('pagehide', () => triggerSave(true));
  document.addEventListener('visibilitychange', () => {
    if (document.visibilityState === 'hidden') triggerSave(true);
  });
}

async function deleteFromCache(target) {
  if (!('caches' in window)) return;
  try {
    const isUrl = target.startsWith('http') || target.startsWith('/');
    const absoluteTarget = isUrl ? new URL(target, window.location.origin).toString() : null;

    const cacheNames = await window.caches.keys();
    for (const cacheName of cacheNames) {
      const cache = await window.caches.open(cacheName);
      if (absoluteTarget) {
        await cache.delete(absoluteTarget);
      } else {
        const requests = await cache.keys();
        for (const request of requests) {
          if (request.url.includes(target)) await cache.delete(request);
        }
      }
    }
  } catch (e) {}
}

export async function initVimeoOfflineSupport() {
  const iframes = document.querySelectorAll('iframe[src*="player.vimeo.com/video/"]');

  for (const iframe of iframes) {
    const src = iframe.getAttribute('src');
    if (!src) continue;

    const match = src.match(/\/video\/(\d+)/);
    if (!match) continue;
    
    const numericVideoId = match[1];
    const videoKey = `vimeo_${numericVideoId}`;
    const onlinePlayer = iframe.parentNode;


    attachVimeoOnlineTracker(iframe, videoKey, numericVideoId);

    const offlinePlayer = document.createElement('video');
    offlinePlayer.controls = true;
    offlinePlayer.style.display = 'none';
    offlinePlayer.style.width = '100%';
    offlinePlayer.style.background = '#000';
    offlinePlayer.setAttribute('playsinline', '');
    offlinePlayer.setAttribute('controlslist', 'nodownload');

    attachNativeVideoTracker(offlinePlayer, videoKey);

    onlinePlayer.parentNode.insertBefore(offlinePlayer, onlinePlayer.nextSibling);

    const controlDiv = document.createElement('div');
    controlDiv.className = 'download-controls';
    controlDiv.style.marginTop = '15px';
    controlDiv.style.marginBottom = '15px';
    controlDiv.style.display = 'flex';
    controlDiv.style.flexDirection = 'row';
    controlDiv.style.gap = '12px';

    const buttonRow = document.createElement('div');
    buttonRow.style.display = 'flex';
    buttonRow.style.alignItems = 'center';
    buttonRow.style.gap = '10px';
    buttonRow.style.flexWrap = 'wrap';
    buttonRow.style.width = '100%';

    const downloadBtn = document.createElement('button');
    downloadBtn.className = 'btn btn-primary download-control-btn';
    downloadBtn.textContent = 'Offline verfügbar machen';
    downloadBtn.style.display = 'none';
    downloadBtn.style.width = '100%';


    const deleteBtn = document.createElement('button');
    deleteBtn.className = 'btn btn-danger download-control-btn';
    deleteBtn.textContent = 'Offline-Kopie löschen';
    deleteBtn.style.display = 'none';
    deleteBtn.style.width = '100%';

    const statusText = document.createElement('span');
    statusText.style.fontWeight = 'bold';

    buttonRow.appendChild(downloadBtn);
    buttonRow.appendChild(deleteBtn);
    buttonRow.appendChild(statusText);
    controlDiv.appendChild(buttonRow);

    const progressContainer = document.createElement('div');
    progressContainer.className = 'pwa-progress-container';
    progressContainer.style.display = 'none';
    progressContainer.style.flexDirection = 'column';
    progressContainer.style.gap = '6px';
    progressContainer.style.width = '100%';
    progressContainer.style.marginBottom = '15px';

    const progressHeader = document.createElement('div');
    progressHeader.style.display = 'flex';
    progressHeader.style.justifyContent = 'space-between';
    progressHeader.style.fontSize = '13px';
    progressHeader.style.color = '#475569';
    progressHeader.style.fontWeight = '500';

    const progressLabel = document.createElement('span');
    progressLabel.textContent = 'Herunterladen...';
    const progressPercent = document.createElement('span');
    progressPercent.textContent = '0%';

    progressHeader.appendChild(progressLabel);
    progressHeader.appendChild(progressPercent);

    const progressTrack = document.createElement('div');
    progressTrack.style.width = '100%';
    progressTrack.style.height = '10px';
    progressTrack.style.backgroundColor = '#e2e8f0';
    progressTrack.style.borderRadius = '9999px';
    progressTrack.style.overflow = 'hidden';
    progressTrack.style.boxShadow = 'inset 0 1px 2px rgba(0,0,0,0.1)';

    const progressFill = document.createElement('div');
    progressFill.className = 'pwa-progress-fill';
    progressFill.style.width = '0%';
    progressFill.style.height = '100%';
    progressFill.style.borderRadius = '9999px';
    progressFill.style.transition = 'width 0.2s cubic-bezier(0.4, 0, 0.2, 1)';

    progressTrack.appendChild(progressFill);
    progressContainer.appendChild(progressHeader);
    progressContainer.appendChild(progressTrack);
    controlDiv.appendChild(progressContainer);

    offlinePlayer.parentNode.insertBefore(controlDiv, offlinePlayer.nextSibling);

    let storedData = null;
    const db = await getVideoDb();
    if (db) {
      try {
        storedData = await db.get(VIDEO_STORE_NAME, videoKey);
      } catch (e) {}
    }

    if (storedData) {
      const blob = storedData instanceof Blob ? storedData : storedData.blob;
      const directUrl = storedData instanceof Blob ? null : storedData.url;
      setupVideoOfflinePlayback(onlinePlayer, offlinePlayer, downloadBtn, deleteBtn, statusText, blob, videoKey, directUrl, progressContainer);
    } else {
      setupVideoOnlinePlayback(onlinePlayer, offlinePlayer, downloadBtn, deleteBtn, statusText, videoKey, numericVideoId, progressContainer, progressFill, progressPercent, progressLabel);
    }

    window.addEventListener('online', () => {
      if (!offlinePlayer.src) setupVideoOnlinePlayback(onlinePlayer, offlinePlayer, downloadBtn, deleteBtn, statusText, videoKey, numericVideoId, progressContainer, progressFill, progressPercent, progressLabel);
    });
    window.addEventListener('offline', () => {
      if (!offlinePlayer.src) setupVideoOnlinePlayback(onlinePlayer, offlinePlayer, downloadBtn, deleteBtn, statusText, videoKey, numericVideoId, progressContainer, progressFill, progressPercent, progressLabel);
    });
  }
}

function setupVideoOfflinePlayback(onlinePlayer, offlinePlayer, downloadBtn, deleteBtn, statusText, blob, videoKey, directUrl, progressContainer) {
  if (progressContainer) progressContainer.style.display = 'none';
  onlinePlayer.style.display = 'none';
  offlinePlayer.style.display = 'block';

  const videoURL = URL.createObjectURL(blob);
  offlinePlayer.src = videoURL;

  downloadBtn.style.display = 'none';
  deleteBtn.style.display = 'inline-block';
  statusText.textContent = 'Offline verfügbar';

  deleteBtn.onclick = async () => {
    if (confirm('Möchten Sie dieses Video vom Gerät löschen?')) {
      const db = await getVideoDb();
      if (db) {
        try { await db.delete(VIDEO_STORE_NAME, videoKey); } catch (e) {}
      }
      
      if (directUrl) await deleteFromCache(directUrl);
      const numericId = videoKey.replace('vimeo_', '');
      await deleteFromCache(numericId);

      URL.revokeObjectURL(videoURL);
      offlinePlayer.removeAttribute('src');
      offlinePlayer.load();
      location.reload();
    }
  };
}

function setupVideoOnlinePlayback(onlinePlayer, offlinePlayer, downloadBtn, deleteBtn, statusText, videoKey, numericVideoId, progressContainer, progressFill, progressPercent, progressLabel) {
  if (navigator.onLine) {
    onlinePlayer.style.display = 'block';
    offlinePlayer.style.display = 'none';
    downloadBtn.style.display = 'inline-block';
    deleteBtn.style.display = 'none';
    statusText.textContent = '';

    downloadBtn.onclick = async () => {
      downloadBtn.disabled = true;
      statusText.style.color = '#475569';
      statusText.textContent = '';

      fetch('/php/wiedergabeverlauf.php', { credentials: 'same-origin' }).catch(() => {});
      fetch('/de/app/php/wiedergabeverlauf.php', { credentials: 'same-origin' }).catch(() => {});
      
      progressContainer.style.display = 'flex';
      progressFill.style.width = '0%';
      progressPercent.textContent = '0%';
      progressLabel.textContent = 'Verbindung mit Vimeo wird hergestellt...';

      if (window.PWA_UTILS) {
        window.PWA_UTILS.triggerPWAInstall();
        await window.PWA_UTILS.requestPersistentStorage();
      }

      try {
        const apiResponse = await fetch(`${getEndpointUrl('get-vimeo-url.php')}?video_id=${numericVideoId}`);
        if (!apiResponse.ok) {
          const errData = await apiResponse.json();
          throw new Error(errData.error || "Fehler beim Abrufen des Video-Links.");
        }
        const apiData = await apiResponse.json();
        const directVideoUrl = apiData.url;
        const thumbUrl = apiData.thumbnail;

        if (thumbUrl) {
          localStorage.setItem(`media_thumb_${videoKey}`, thumbUrl);
        }

        let thumbBlob = null;
        if (thumbUrl) {
          try {
            const tRes = await fetch(thumbUrl);
            if (tRes.ok) thumbBlob = await tRes.blob();
          } catch (e) {}
        }

        const response = await fetch(directVideoUrl);
        if (!response.ok) throw new Error("Netzwerkfehler beim Abrufen des Videos.");

        const reader = response.body.getReader();
        const contentLength = +response.headers.get('Content-Length') || 0;
        let receivedLength = 0;
        const chunks = [];

        while (true) {
          const { done, value } = await reader.read();
          if (done) break;
          chunks.push(value);
          receivedLength += value.length;

          if (contentLength) {
            const percent = Math.round((receivedLength / contentLength) * 100);
            const loadedMB = (receivedLength / 1024 / 1024).toFixed(1);
            const totalMB = (contentLength / 1024 / 1024).toFixed(1);
            
            progressFill.style.width = `${percent}%`;
            progressPercent.textContent = `${percent}%`;
            progressLabel.textContent = `Herunterladen... (${loadedMB} MB von ${totalMB} MB)`;
          } else {
            progressFill.style.width = '100%';
            progressPercent.textContent = '';
            progressLabel.textContent = `Herunterladen... ${(receivedLength / 1024 / 1024).toFixed(1)} MB`;
          }
        }

        const blob = new Blob(chunks, { type: 'video/mp4' });
        const db = await getVideoDb();
        if (db) {
          await db.put(VIDEO_STORE_NAME, { 
            blob, 
            url: directVideoUrl, 
            thumbnailBlob: thumbBlob,
            title: getVideoTitle(),
            pageUrl: window.location.pathname + window.location.search,
            mediaType: 'video',
            downloadedAt: Date.now()
          }, videoKey);
        }

        progressContainer.style.display = 'none';
        setupVideoOfflinePlayback(onlinePlayer, offlinePlayer, downloadBtn, deleteBtn, statusText, blob, videoKey, directVideoUrl, progressContainer);
      } catch (error) {
        downloadBtn.disabled = false;
        downloadBtn.textContent = 'Erneut versuchen';
        progressContainer.style.display = 'none';
        statusText.textContent = `Fehler: ${error.message || 'Fehler beim Download.'}`;
        statusText.style.color = '#dc2626';
      }
    };
  } else {
    onlinePlayer.style.display = 'none';
    offlinePlayer.style.display = 'none';
    downloadBtn.style.display = 'none';
    deleteBtn.style.display = 'none';
    if (progressContainer) progressContainer.style.display = 'none';
    statusText.style.color = '#dc2626';
    statusText.textContent = 'Dieses Video ist offline nicht verfügbar. Bitte lade es herunter, wenn du online bist.';
  }
}