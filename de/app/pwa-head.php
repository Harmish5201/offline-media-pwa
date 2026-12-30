<!-- PWA Manifest & Theme Color -->
<?php
// Simple app detection based on the URL path
$current_uri = $_SERVER['REQUEST_URI'];

if (strpos($current_uri, '/app/') !== false) {
    echo '<link rel="manifest" href="/de/includes/manifest-app.json">';
}

else {
    echo '<link rel="manifest" href="/de/includes/manifest.json">';
}

echo '<meta name="theme-color" content="#ff9800">';
?>


<!-- PWA Offline Audio Button Styles -->
<style>
    .download-control-btn {
        padding: 6px 14px;
        border-radius: 8px;
        border: 1px solid #ff9800;
        background: #fff;
        color: #ff9800;
        font-size: 13px;
        cursor: pointer;
        font-weight: 600;
        transition: all 0.2s ease-in-out;
        margin-top: 10px;
    }
    .download-control-btn:hover {
        background: #ff9800;
        color: #fff;
    }
    .download-control-btn.is-offline {
        background: #e2e8f0;
        color: #475569;
        border-color: #cbd5e1;
    }
</style>