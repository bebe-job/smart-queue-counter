<?php
header('Cache-Control: no-store');
$styleVersion = filemtime(__DIR__ . '/../assets/styles/style.css');
$scriptVersion = filemtime(__DIR__ . '/../assets/scripts/public.js');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Smart Queue Counter - Public Display</title>
    <link rel="stylesheet" href="../assets/styles/style.css?v=<?= $styleVersion ?>">
    <script src="../assets/scripts/public.js?v=<?= $scriptVersion ?>" defer></script>
</head>
<body>
    <header class="topbar">
        <h1>Smart Queue Counter</h1>
        <time id="liveClock">Loading time...</time>
    </header>
    <main class="public-layout">
        <section id="publicWindows" class="public-windows" aria-label="Service windows" aria-live="polite" tabindex="0">
            <p class="empty-message">Loading service windows...</p>
        </section>
        <section class="waiting-panel" aria-labelledby="waitingHeading">
            <h2 id="waitingHeading">Next in Line</h2>
            <div id="waitingList" class="waiting-list" role="region" aria-labelledby="waitingHeading" aria-live="polite" tabindex="0">
                <p class="empty-message">Loading waiting list...</p>
            </div>
        </section>
    </main>
    <template id="publicWindowTemplate">
        <article class="public-window">
            <h2></h2>
            <p class="window-ticket">-----</p>
            <span class="window-status unavailable">Unavailable</span>
        </article>
    </template>
</body>
</html>
