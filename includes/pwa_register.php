<?php
/**
 * IvoryPOS - Progressive Web App / offline registration.
 *
 * Included near the end of every page (includes/footer.php and the login page).
 * Registers the service worker and shows a small banner when the browser is
 * offline. The local PHP + MariaDB server keeps working regardless.
 */
if (!defined('BASE_URL')) {
    return;
}
?>
<script>
(function () {
    // --- Service worker registration (offline shell / installable app) -----
    if ('serviceWorker' in navigator) {
        window.addEventListener('load', function () {
            navigator.serviceWorker
                .register('<?php echo BASE_URL; ?>/sw.js', { scope: '<?php echo BASE_URL; ?>/' })
                .catch(function (error) {
                    console.warn('[IvoryPOS] Service worker registration failed:', error);
                });
        });
    }

    // --- Online / offline indicator ----------------------------------------
    function updateStatus() {
        var banner = document.getElementById('ivorypos-offline-banner');
        if (!navigator.onLine) {
            if (!banner) {
                banner = document.createElement('div');
                banner.id = 'ivorypos-offline-banner';
                banner.setAttribute('role', 'status');
                banner.style.cssText = 'position:fixed;bottom:0;left:0;right:0;z-index:9999;' +
                    'background:#b45309;color:#fff;text-align:center;padding:8px 12px;' +
                    'font:600 13px/1.4 "Segoe UI",Tahoma,sans-serif;';
                banner.textContent = 'Offline mode - the local IvoryPOS server is still running on this device.';
                document.body.appendChild(banner);
            }
        } else if (banner) {
            banner.parentNode.removeChild(banner);
        }
    }

    window.addEventListener('online', updateStatus);
    window.addEventListener('offline', updateStatus);
    document.addEventListener('DOMContentLoaded', updateStatus);
})();
</script>