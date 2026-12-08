<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/devotional.php';

$events = db()->query("SELECT id, title, slug, summary, starts_at, venue, cover_image FROM events WHERE status = 'published' AND starts_at >= NOW() ORDER BY starts_at ASC LIMIT 6")->fetchAll();
$today = date('Y-m-d');
$stmt = db()->prepare('SELECT title, devotion_text FROM daily_devotions WHERE devotion_date = ?');
$stmt->execute([$today]);
$dailyDevotion = $stmt->fetch() ?: null;
$verseError = '';
try {
    $dailyVerse = daily_bible_verse();
} catch (RuntimeException $exception) {
    error_log('Unable to display daily Bible verse: ' . $exception->getMessage());
    $dailyVerse = null;
    $verseError = 'Today’s Bible verse is temporarily unavailable. Please try again later.';
}

$communityError = '';
if (isset($_SESSION['community_notice'])) {
    $communityError = (string) $_SESSION['community_notice'];
    unset($_SESSION['community_notice']);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'community_post') {
    verify_csrf();
    $displayName = trim((string) ($_POST['display_name'] ?? ''));
    $messageType = (string) ($_POST['message_type'] ?? '');
    $messageText = trim((string) ($_POST['message_text'] ?? ''));
    $honeypot = trim((string) ($_POST['website'] ?? ''));

    if ($honeypot !== '') {
        $communityError = 'Your message could not be submitted.';
    } elseif (strlen($displayName) < 1 || strlen($displayName) > 80) {
        $communityError = 'Enter a display name of up to 80 characters.';
    } elseif (!in_array($messageType, ['encouragement', 'bible_verse'], true)) {
        $communityError = 'Choose encouragement or Bible verse.';
    } elseif ($messageText === '' || strlen($messageText) > 2000) {
        $communityError = 'Enter a message of up to 2,000 characters.';
    } elseif (isset($_SESSION['community_last_post']) && time() - (int) $_SESSION['community_last_post'] < 30) {
        $communityError = 'Please wait a little before sharing another message.';
    } else {
        $stmt = db()->prepare(
            'INSERT INTO community_posts (display_name, message_type, message_text) VALUES (?, ?, ?)'
        );
        $stmt->execute([$displayName, $messageType, $messageText]);
        $_SESSION['community_last_post'] = time();
        $_SESSION['community_notice'] = 'Your message has been shared with the community.';
        header('Location: index.php#community');
        exit;
    }
}

$communityPosts = db()->query(
    'SELECT display_name, message_type, message_text, created_at
     FROM community_posts ORDER BY created_at DESC LIMIT 12'
)->fetchAll();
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
            <a href="#daily-devotion">Daily devotion</a>
            <a href="#community">Community</a>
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

        <section class="daily-devotion-section" id="daily-devotion">
            <div class="section-heading">
                <div>
                    <p class="eyebrow">A MOMENT IN THE WORD</p>
                    <h2>Today’s verse</h2>
                </div>
                <p><?= e(date('l, d F Y')) ?></p>
            </div>

            <?php if ($dailyVerse): ?>
                <article class="verse-card">
                    <blockquote><?= e($dailyVerse['verse_text']) ?></blockquote>
                    <p><?= e($dailyVerse['reference']) ?> <span>· King James Version (Public Domain)</span></p>
                    <a class="muted-link" href="https://bible-api.com/" target="_blank" rel="noopener noreferrer">Verse source: Bible API</a>
                </article>
            <?php else: ?>
                <p class="alert"><?= e($verseError) ?></p>
            <?php endif; ?>

            <article class="devotion-card">
                <?php if ($dailyDevotion): ?>
                    <p class="eyebrow">TODAY’S DEVOTION</p>
                    <h3><?= e($dailyDevotion['title']) ?></h3>
                    <p><?= nl2br(e($dailyDevotion['devotion_text'])) ?></p>
                <?php else: ?>
                    <p class="eyebrow">TODAY’S DEVOTION</p>
                    <h3>Coming soon</h3>
                    <p>Today’s devotion is being prepared. Please check back soon.</p>
                <?php endif; ?>
            </article>
        </section>

        <section class="community-section" id="community">
            <div class="section-heading">
                <div>
                    <p class="eyebrow">SHARE HOPE</p>
                    <h2>Community encouragement</h2>
                </div>
                <p>Encouragement and verses shared by our community.</p>
            </div>

            <?php if ($communityError): ?>
                <p class="alert"><?= e($communityError) ?></p>
            <?php endif; ?>

            <div class="community-grid">
                <form method="post" class="community-form">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="community_post">
                    <div class="honeypot" aria-hidden="true">
                        <label>
                            Leave this field empty
                            <input type="text" name="website" tabindex="-1" autocomplete="off">
                        </label>
                    </div>
                    <label>
                        Display name
                        <input type="text" name="display_name" maxlength="80" required>
                    </label>
                    <label>
                        Message type
                        <select name="message_type" required>
                            <option value="encouragement">Encouragement</option>
                            <option value="bible_verse">Bible verse</option>
                        </select>
                    </label>
                    <label>
                        Your message
                        <textarea name="message_text" rows="5" maxlength="2000" required></textarea>
                    </label>
                    <p class="community-note">Messages are public and appear immediately. Please be kind and avoid sharing private information.</p>
                    <button class="button" type="submit">Share message</button>
                </form>

                <div class="community-posts">
                    <?php if (!$communityPosts): ?>
                        <p class="empty-state">No messages yet. Be the first to share encouragement.</p>
                    <?php else: ?>
                        <?php foreach ($communityPosts as $post): ?>
                            <article class="community-post">
                                <div class="community-post-meta">
                                    <strong><?= e($post['display_name']) ?></strong>
                                    <span><?= $post['message_type'] === 'bible_verse' ? 'Bible verse' : 'Encouragement' ?></span>
                                </div>
                                <p><?= nl2br(e($post['message_text'])) ?></p>
                                <time datetime="<?= e(date(DATE_ATOM, strtotime($post['created_at']))) ?>">
                                    <?= e(date('d M Y, g:i A', strtotime($post['created_at']))) ?>
                                </time>
                            </article>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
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
