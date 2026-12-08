<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
$events = db()->query("SELECT id, title, slug, summary, starts_at, venue, cover_image FROM events WHERE status = 'published' AND starts_at >= NOW() ORDER BY starts_at ASC LIMIT 6")->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title><?= e(APP_NAME) ?> | Events</title>
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
    <nav class="public-nav">
        <a class="brand" href="index.php">UIC<span>.</span></a>
        <div>
            <a href="#events">Events</a>
            <a href="#about">About</a>
            <a href="admin/login.php">Admin</a>
        </div>
    </nav>

    <header class="hero">
        <div class="hero-content">
            <p class="eyebrow">UNITED IN CHRIST</p>
            <h1>
                One faith.<br>
                <em>One family.</em><br>
                One purpose.
            </h1>
            <p>A generation united by Christ, growing together in faith, fellowship and purpose.</p>
            <a class="button" href="#events">Explore events</a>
        </div>
        <div class="hero-mark">UIC<span>.</span></div>
    </header>

    <main class="public-content">
        <section id="events">
            <div class="section-heading">
                <div>
                    <p class="eyebrow">GATHER WITH US</p>
                    <h2>Upcoming events</h2>
                </div>
                <p>Find your next UIC experience.</p>
            </div>

            <?php if (!$events): ?>
                <div class="empty-state large">
                    <h3>Something meaningful is coming.</h3>
                    <p>Our next gathering will appear here as soon as it is announced.</p>
                </div>
            <?php else: ?>
                <div class="event-grid">
                    <?php foreach ($events as $event): ?>
                        <article class="event-card">
                            <?php if ($event['cover_image']): ?>
                                <img src="<?= e($event['cover_image']) ?>" alt="<?= e($event['title']) ?>">
                            <?php else: ?>
                                <div class="event-placeholder">UIC</div>
                            <?php endif; ?>

                            <div class="event-card-body">
                                <p class="eyebrow"><?= e(date('D, d M Y · g:i A', strtotime($event['starts_at']))) ?></p>
                                <h3><?= e($event['title']) ?></h3>
                                <p><?= e($event['summary'] ?? '') ?></p>
                                <span><?= e($event['venue'] ?? 'Venue to be announced') ?></span>
                                <a class="button" href="checkout.php?event=<?= (int) $event['id'] ?>">Get tickets</a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <section id="about" class="about-section">
            <p class="eyebrow">OUR HEART</p>
            <h2>Faith is better when we grow together.</h2>
            <p>United in Christ exists to create meaningful spaces for young people to encounter God, build genuine friendships and live out their faith.</p>
        </section>
    </main>

    <footer>
        <span>© <?= date('Y') ?> United in Christ</span>
        <span>One faith. One family. One purpose.</span>
    </footer>
</body>
</html>
