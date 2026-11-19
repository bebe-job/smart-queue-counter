<?php
require_once __DIR__ . '/../config/auth.php';
$signedInUser = auth_require_page();
function admin_icon(string $name): string {
    $paths = [
        'people' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2m20 0v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75"/><circle cx="9" cy="7" r="4"/>',
        'clock' => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
        'ticket' => '<path d="M9 3H5a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h4a3 3 0 0 1 6 0h4a2 2 0 0 0 2-2V5a2 2 0 0 0-2-2h-4a3 3 0 0 1-6 0Z"/><path stroke-dasharray="2 3" d="M15 6v12"/>',
        'bell' => '<path d="M18 8a6 6 0 0 0-12 0c0 7-3 7-3 9h18c0-2-3-2-3-9M10 21h4M3 6l2-3m16 3-2-3"/>',
        'recall' => '<path d="M3 10a9 9 0 1 1 0 5M3 4v6h6"/>',
        'complete' => '<circle cx="12" cy="12" r="9" stroke-dasharray="4 4"/><path d="m8 12 3 3 6-7"/>',
        'chevron' => '<path d="m5 9 7 7 7-7"/>',
    ];
    return '<svg class="icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $paths[$name] . '</svg>';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Queue Counter - Admin Panel</title>
    <link rel="stylesheet" href="../assets/styles/admin.css">
    <script src="../assets/scripts/admin.js" defer></script>
</head>
<body>
    <header class="topbar">
        <h1>Smart Queue Counter</h1>
        <time id="liveClock">Loading time...</time>
    </header>
    <main class="admin-layout" data-csrf="<?= auth_escape(auth_csrf()) ?>">
        <section class="summary" aria-label="Queue summary">
            <article class="stat-card">
                <?= admin_icon('people') ?>
                <div><h2>Total Served Today</h2><p id="totalServed">—</p></div>
            </article>
            <article class="stat-card">
                <?= admin_icon('clock') ?>
                <div><h2>Average Wait Time</h2><p id="averageWait">—</p></div>
            </article>
            <article class="stat-card">
                <?= admin_icon('ticket') ?>
                <div><h2>Current Queue Length</h2><p id="adminQueueLength">—</p></div>
            </article>
        </section>
        <div class="workspace">
            <section class="panel controls-panel" aria-labelledby="controlsHeading">
                <div>
                    <h2 id="controlsHeading">Counter Controls</h2>
                    <p class="subtitle">Registrar Office</p>
                </div>
                <div class="window-field">
                    <label for="serviceWindow">Select Your Service Window</label>
                    <div class="select-wrap">
                        <select id="serviceWindow">
                            <option value="1">Window 1</option>
                            <option value="2">Window 2</option>
                        </select>
                        <?= admin_icon('chevron') ?>
                    </div>
                </div>
                <div class="now-serving" aria-live="polite" aria-atomic="true">
                    <span>NOW SERVING:</span>
                    <strong id="adminNowServing">----</strong>
                </div>
                <div class="service-actions">
                    <button id="callNextButton" class="button primary" disabled>
                        <?= admin_icon('bell') ?><span>Call Next Customer</span>
                    </button>
                    <div class="secondary-actions">
                        <button id="recallButton" class="button secondary" disabled>
                            <?= admin_icon('recall') ?><span>Recall Current Customer</span>
                        </button>
                        <button id="completeButton" class="button secondary" disabled>
                            <?= admin_icon('complete') ?><span>Complete Service</span>
                        </button>
                    </div>
                </div>
                <p id="actionMessage" class="action-message" role="status" aria-live="polite"></p>
            </section>
            <section class="panel windows-panel" aria-labelledby="windowsHeading">
                <h2 id="windowsHeading">Service Window Status</h2>
                <div id="windowStatuses" class="window-list" aria-live="polite">
                    <?php foreach ([1, 2] as $id): ?>
                    <article class="window-card" data-window="<?= $id ?>">
                        <div class="window-card-heading">
                            <h3>Window <?= $id ?></h3>
                            <span class="status-badge unknown" data-status>Checking</span>
                        </div>
                        <p data-serving>Serving: ----</p>
                        <p class="your-window" data-owner hidden>Your Window</p>
                    </article>
                    <?php endforeach; ?>
                </div>
                <div class="window-tools">
                    <details>
                        <summary>Queue settings</summary>
                        <div class="queue-settings">
                            <p id="queueStatusLabel">Checking ticket requests...</p>
                            <button id="pauseQueueButton" class="text-button" disabled>Checking queue...</button>
                            <p class="sensor-status">IR presence sensor: <span id="adminIrStatus">Checking...</span></p>
                        </div>
                    </details>
                    <div class="account-bar">
                        <span title="<?= auth_escape($signedInUser['email']) ?>"><?= auth_escape($signedInUser['name']) ?></span>
                        <form method="post" action="../auth/logout.php">
                            <input type="hidden" name="csrf" value="<?= auth_escape(auth_csrf()) ?>">
                            <button class="text-button" type="submit">Sign out</button>
                        </form>
                    </div>
                </div>
            </section>
        </div>
    </main>
</body>
</html>
