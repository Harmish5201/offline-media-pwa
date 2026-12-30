<!-- PWA Service Worker Registration & Installation Prompt Capture -->
<?php
  // This file is responsible for the PWA Element and Bootstrapped Audio/Video Offline Support.
?>
<script>
  let deferredPrompt = null;

  window.addEventListener('beforeinstallprompt', (e) => {
    e.preventDefault();
    deferredPrompt = e;
  });

  if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
      navigator.serviceWorker.register('/sw.js')
        .then(reg => console.log('Service Worker Registered successfully', reg.scope))
        .catch(err => console.error('Service Worker registration failed:', err));
    });
  }
</script>

<!-- Dynamic Bootstrapper -->
<script type="module">
  // Scan the DOM immediately
  const hasAudio = !!document.querySelector('audio');
  const hasVideo = !!document.querySelector('iframe[src*="player.vimeo.com/video/"]');

  // Share utility functions globally so they can be read by both modules
  window.PWA_UTILS = {
    getDeferredPrompt: () => deferredPrompt,
    clearDeferredPrompt: () => { deferredPrompt = null; },
    requestPersistentStorage: async () => {
      if (navigator.storage && navigator.storage.persist) {
        return await navigator.storage.persist();
      }
      return false;
    },
    triggerPWAInstall: () => {
      if (deferredPrompt) {
        deferredPrompt.prompt();
        deferredPrompt.userChoice.then(() => {
          deferredPrompt = null;
        });
      } else {
        const isIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) && !window.MSStream;
        const isRunningStandalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone;

        if (isIOS && !isRunningStandalone) {
          alert(
            "Möchten Sie diese Seite als App auf Ihrem Home-Bildschirm speichern?\n\n" +
            "1. Tippen Sie im Safari-Browser unten auf das 'Teilen' (Viereck mit Pfeil)-Symbol.\n" +
            "2. Wählen Sie 'Zum Home-Bildschirm' (Add to Home Screen)."
          );
        }
      }
    }
  };

  // Conditionally load modules over the network only when elements are found
  if (hasAudio) {
    import('/de/app/includes/pwa-audio.js')
      .then(module => module.initAudioOfflineSupport())
      .catch(err => console.error('Failed to load audio module:', err));
  }

  if (hasVideo) {
    import('/de/app/includes/pwa-video.js')
      .then(module => module.initVimeoOfflineSupport())
      .catch(err => console.error('Failed to load video module:', err));
  }
</script>