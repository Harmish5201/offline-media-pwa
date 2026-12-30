import { openDB, deleteDB } from 'https://cdn.jsdelivr.net/npm/idb@8/+esm';

const AUDIO_DB_NAME = 'media-audio-downloads';
const AUDIO_STORE_NAME = 'audios';
const DB_VERSION = 2;

async function getAudioDb() {
  try {
    const db = await openDB(AUDIO_DB_NAME, DB_VERSION, {
      upgrade(db) {
        if (!db.objectStoreNames.contains(AUDIO_STORE_NAME)) {
          db.createObjectStore(AUDIO_STORE_NAME);
        }
      },
    });
    if (!db.objectStoreNames.contains(AUDIO_STORE_NAME)) {
      db.close();
      await deleteDB(AUDIO_DB_NAME);
      return await openDB(AUDIO_DB_NAME, DB_VERSION, {
        upgrade(db) {
          db.createObjectStore(AUDIO_STORE_NAME);
        },
      });
    }
    return db;
  } catch (err) {
    try {
      await deleteDB(AUDIO_DB_NAME);
      return await openDB(AUDIO_DB_NAME, DB_VERSION, {
        upgrade(db) {
          db.createObjectStore(AUDIO_STORE_NAME);
        },
      });
    } catch (e) {
      return null;
    }
  }
}

function getAudioMediaId(url) {
  try {
    const urlObj = new URL(url, window.location.origin);
    return 'audio_' + urlObj.pathname.split('/').pop().replace(/[^a-zA-Z0-9_\-\.]/g, '_');
  } catch (e) {
    return 'audio_' + encodeURIComponent(url).slice(-40);
  }
}

function getMediaTitle() {
  return document.querySelector('h1')?.innerText?.trim() || 
         document.querySelector('.page-title')?.innerText?.trim() || 
         document.title || 
         'Audio';
}

function getEndpointUrl(filename) {
  const isApp = window.location.pathname.includes('/app/');
  return isApp ? `/de/app/includes/${filename}` : `/de/includes/${filename}`;
}

async function saveMediaProgress({ mediaId, mediaType, title, position, duration, isCompleted }) {
  if (!mediaId || isNaN(position) || position <= 0) return;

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
          media_type: mediaType || 'audio',
          title: title || getMediaTitle(),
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

async function getMediaResumePosition(mediaId, title = '', mediaType = 'audio') {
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
                  title: title || getMediaTitle(),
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

function setupMediaSession(audio, title) {
  if (!('mediaSession' in navigator)) return;

  try {
    navigator.mediaSession.metadata = new MediaMetadata({
      title: title || getMediaTitle(),
      artist: window.PWA_CONFIG?.appName || 'Media Library',
      album: (window.PWA_CONFIG?.appName || 'Media Library') + ' App',
      artwork: [
        { src: '/assets/img/pwa-logo-192.png', sizes: '192x192', type: 'image/png' },
        { src: '/assets/img/pwa-logo-512.png', sizes: '512x512', type: 'image/png' }
      ]
    });

    navigator.mediaSession.setActionHandler('play', () => audio.play().catch(() => {}));
    navigator.mediaSession.setActionHandler('pause', () => audio.pause());
    navigator.mediaSession.setActionHandler('seekbackward', (details) => {
      audio.currentTime = Math.max(audio.currentTime - (details.seekOffset || 10), 0);
    });
    navigator.mediaSession.setActionHandler('seekforward', (details) => {
      audio.currentTime = Math.min(audio.currentTime + (details.seekOffset || 10), audio.duration || 0);
    });
    navigator.mediaSession.setActionHandler('seekto', (details) => {
      if (details.seekTime != null && !isNaN(details.seekTime)) {
        audio.currentTime = details.seekTime;
      }
    });
  } catch (e) {}
}

function attachAudioTracker(audio, mediaId, title) {
  audio.preload = 'metadata';
  let lastSavedTime = 0;
  let lastSaveTimestamp = 0;
  let isRestoring = false;
  let pendingSeekPosition = 0;

  const restorePosition = async () => {
    if (isRestoring) return;
    isRestoring = true;
    const savedPos = await getMediaResumePosition(mediaId, title, 'audio');
    
    if (savedPos > 3) {
      pendingSeekPosition = savedPos;

      const applyPos = () => {
        if (pendingSeekPosition > 3) {
          try {
            audio.currentTime = pendingSeekPosition;
            lastSavedTime = pendingSeekPosition;
          } catch (e) {}
        }
      };

      if (audio.readyState >= 1) {
        applyPos();
      } else {
        audio.addEventListener('loadedmetadata', applyPos, { once: true });
        audio.addEventListener('canplay', applyPos, { once: true });
      }
    }
    setTimeout(() => { isRestoring = false; }, 1000);
  };

  if (audio.readyState >= 2) {
    restorePosition();
  } else {
    audio.addEventListener('loadedmetadata', restorePosition, { once: true });
    audio.addEventListener('canplay', restorePosition, { once: true });
  }

  audio.addEventListener('play', () => {
    setupMediaSession(audio, title);
    if (pendingSeekPosition > 3 && audio.currentTime < 2) {
      try {
        audio.currentTime = pendingSeekPosition;
        lastSavedTime = pendingSeekPosition;
      } catch (e) {}
    }
  });

  const triggerSave = (force = false) => {
    if (isRestoring) return;
    const now = Date.now();
    if (!audio.duration || isNaN(audio.duration)) return;
    if (audio.currentTime < 1 && lastSavedTime > 3) return;

    if (!force && (now - lastSaveTimestamp < 5000)) return;
    if (!force && Math.abs(audio.currentTime - lastSavedTime) < 2) return;

    lastSavedTime = audio.currentTime;
    lastSaveTimestamp = now;
    const isCompleted = audio.currentTime >= (audio.duration * 0.95);

    saveMediaProgress({
      mediaId,
      mediaType: 'audio',
      title,
      position: audio.currentTime,
      duration: audio.duration,
      isCompleted
    });
  };

  audio.addEventListener('timeupdate', () => {
    triggerSave(false);
    if ('mediaSession' in navigator && audio.duration) {
      try {
        navigator.mediaSession.setPositionState({
          duration: audio.duration,
          playbackRate: audio.playbackRate || 1,
          position: audio.currentTime
        });
      } catch (e) {}
    }
  });
  audio.addEventListener('pause', () => triggerSave(true));
  audio.addEventListener('ended', () => triggerSave(true));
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
      let deleted = false;
      if (absoluteTarget) deleted = await cache.delete(absoluteTarget);
      if (!deleted) {
        const requests = await cache.keys();
        for (const request of requests) {
          if (request.url.includes(target)) await cache.delete(request);
        }
      }
    }
  } catch (e) {}
}

export async function initAudioOfflineSupport() {
  const audioElements = document.querySelectorAll('audio');

  for (const audio of audioElements) {
    let originalUrl = audio.getAttribute('src');
    if (!originalUrl) {
      const sourceEl = audio.querySelector('source');
      if (sourceEl) originalUrl = sourceEl.getAttribute('src');
    }

    if (!originalUrl) continue;

    const mediaId = getAudioMediaId(originalUrl);
    const mediaTitle = getMediaTitle();

    attachAudioTracker(audio, mediaId, mediaTitle);

    audio.setAttribute('controlsList', 'nodownload');

    const controlDiv = document.createElement('div');
    controlDiv.style.marginBottom = '15px';
    controlDiv.style.display = 'flex';
    controlDiv.style.alignItems = 'center';
    controlDiv.style.gap = '12px';

    const btn = document.createElement('button');
    btn.className = 'download-control-btn';

    const progressSpan = document.createElement('span');
    progressSpan.style.fontSize = '12px';
    progressSpan.style.color = '#64748b';

    controlDiv.appendChild(btn);
    controlDiv.appendChild(progressSpan);
    audio.after(controlDiv);

    let storedBlob = null;
    const db = await getAudioDb();
    if (db) {
      try {
        storedBlob = await db.get(AUDIO_STORE_NAME, originalUrl);
      } catch (e) {}
    }

    if (storedBlob) {
      const rawBlob = storedBlob instanceof Blob ? storedBlob : storedBlob.blob;
      setupAudioOfflinePlayback(audio, btn, rawBlob, originalUrl);
    } else {
      setupAudioOnlinePlayback(audio, btn, progressSpan, originalUrl);
    }
  }
}

function setupAudioOfflinePlayback(audio, btn, blob, originalUrl) {
  btn.disabled = false;
  const prevTime = audio.currentTime || 0;
  const wasPlaying = !audio.paused && !audio.ended && audio.currentTime > 0;
  const localUrl = URL.createObjectURL(blob);
  
  audio.src = localUrl;

  const restoreAfterLoad = () => {
    if (prevTime > 1) {
      audio.currentTime = prevTime;
    }
    if (wasPlaying) {
      audio.play().catch(() => {});
    }
  };

  if (audio.readyState >= 1) {
    restoreAfterLoad();
  } else {
    audio.addEventListener('loadedmetadata', restoreAfterLoad, { once: true });
    audio.addEventListener('canplay', restoreAfterLoad, { once: true });
  }

  audio.load();
  
  btn.textContent = 'Lokal gespeichert (Löschen)';
  btn.classList.add('is-offline');

  btn.onclick = async () => {
    if (confirm('Möchten Sie dieses Audio vom Gerät löschen?')) {
      const db = await getAudioDb();
      if (db) {
        try { await db.delete(AUDIO_STORE_NAME, originalUrl); } catch (e) {}
      }
      
      await deleteFromCache(originalUrl);
      try {
        const urlObj = new URL(originalUrl, window.location.origin);
        const filename = urlObj.pathname.split('/').pop();
        if (filename) await deleteFromCache(filename);
      } catch (e) {}
      
      URL.revokeObjectURL(localUrl);
      audio.src = originalUrl;
      audio.load();
      location.reload();
    }
  };
}

function setupAudioOnlinePlayback(audio, btn, progressSpan, originalUrl) {
  btn.textContent = 'Offline speichern';
  btn.onclick = async () => {
    btn.disabled = true;
    btn.textContent = 'Wird geladen...';

    fetch('/php/wiedergabeverlauf.php', { credentials: 'same-origin' }).catch(() => {});
    fetch('/de/app/php/wiedergabeverlauf.php', { credentials: 'same-origin' }).catch(() => {});
    
    if (window.PWA_UTILS) {
      window.PWA_UTILS.triggerPWAInstall();
      await window.PWA_UTILS.requestPersistentStorage();
    }

    try {
      const response = await fetch(originalUrl);
      if (!response.ok) throw new Error('Netzwerkfehler beim Herunterladen');

      const reader = response.body.getReader();
      const contentLength = +response.headers.get('Content-Length') || 0;
      
      let receivedLength = 0;
      let chunks = []; 

      while (true) {
        const {done, value} = await reader.read();
        if (done) break;
        chunks.push(value);
        receivedLength += value.length;
        
        if (contentLength) {
          let progress = (receivedLength / contentLength) * 100;
          progressSpan.textContent = `Ladefortschritt: ${progress.toFixed(0)}%`;
        } else {
          progressSpan.textContent = `Lade... (${(receivedLength / 1024 / 1024).toFixed(2)} MB)`;
        }
      }

      const blob = new Blob(chunks, { type: 'audio/mpeg' });
      const db = await getAudioDb();
      if (db) {
        await db.put(AUDIO_STORE_NAME, {
          blob,
          url: originalUrl,
          title: getMediaTitle(),
          pageUrl: window.location.pathname + window.location.search,
          mediaType: 'audio',
          downloadedAt: Date.now()
        }, originalUrl);
      }

      progressSpan.textContent = '';
      setupAudioOfflinePlayback(audio, btn, blob, originalUrl);
    } catch (err) {
      btn.disabled = false;
      btn.textContent = 'Erneut versuchen';
      progressSpan.textContent = 'Fehler beim Herunterladen.';
    }
  };
}