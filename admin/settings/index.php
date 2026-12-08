<?php
declare(strict_types=1);
require_once dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
require_admin();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? 'save_settings');

    if ($action === 'save_settings') {
        $allowedKeys = [
            'site_name',
            'contact_email',
            'contact_phone',
            'public_address',
            'social_facebook',
            'social_instagram',
            'payment_currency',
        ];

        $stmt = db()->prepare(
            'INSERT INTO settings (setting_key, setting_value) VALUES (?, ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
        );

        foreach ($allowedKeys as $key) {
            $stmt->execute([$key, trim((string) ($_POST[$key] ?? ''))]);
        }
        $message = 'Settings saved.';
    } elseif ($action === 'save_devotion') {
        $date = (string) ($_POST['devotion_date'] ?? '');
        $dateParts = explode('-', $date);
        $title = trim((string) ($_POST['devotion_title'] ?? ''));
        $text = trim((string) ($_POST['devotion_text'] ?? ''));

        if (
            count($dateParts) !== 3
            || !checkdate((int) ($dateParts[1] ?? 0), (int) ($dateParts[2] ?? 0), (int) ($dateParts[0] ?? 0))
            || $title === ''
            || strlen($title) > 180
            || $text === ''
            || strlen($text) > 10000
        ) {
            $error = 'Enter a valid date, title, and devotional text (up to 10,000 characters).';
        } else {
            $stmt = db()->prepare(
                'INSERT INTO daily_devotions (devotion_date, title, devotion_text, created_by)
                 VALUES (?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE title = VALUES(title), devotion_text = VALUES(devotion_text), created_by = VALUES(created_by)'
            );
            $stmt->execute([
                $date,
                $title,
                $text,
                (int) ($_SESSION['admin_id'] ?? 0) ?: null,
            ]);
            $message = 'Daily devotion saved.';
        }
    } elseif ($action === 'delete_devotion') {
        $date = (string) ($_POST['devotion_date'] ?? '');
        $stmt = db()->prepare('DELETE FROM daily_devotions WHERE devotion_date = ?');
        $stmt->execute([$date]);
        $message = 'Daily devotion deleted.';
    } elseif ($action === 'delete_community_post') {
        $postId = (int) ($_POST['post_id'] ?? 0);
        if ($postId > 0) {
            $stmt = db()->prepare('DELETE FROM community_posts WHERE id = ?');
            $stmt->execute([$postId]);
            $message = 'Community message deleted.';
        }
    }
}

$settingRows = db()->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
$settings = [];
foreach ($settingRows as $row) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

$devotionDate = (string) ($_GET['edit_devotion'] ?? date('Y-m-d'));
$dateParts = explode('-', $devotionDate);
if (
    count($dateParts) !== 3
    || !checkdate((int) ($dateParts[1] ?? 0), (int) ($dateParts[2] ?? 0), (int) ($dateParts[0] ?? 0))
) {
    $devotionDate = date('Y-m-d');
}
$stmt = db()->prepare('SELECT * FROM daily_devotions WHERE devotion_date = ?');
$stmt->execute([$devotionDate]);
$selectedDevotion = $stmt->fetch() ?: null;
$devotions = db()->query(
    'SELECT devotion_date, title FROM daily_devotions
     WHERE devotion_date >= CURDATE() - INTERVAL 14 DAY
     ORDER BY devotion_date ASC LIMIT 30'
)->fetchAll();
$communityPosts = db()->query(
    'SELECT id, display_name, message_type, message_text, created_at
     FROM community_posts ORDER BY created_at DESC LIMIT 50'
)->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>UIC Settings</title>
    <link rel="stylesheet" href="../../assets/css/app.css">
</head>
<body>
    <div class="admin-shell">
        <aside class="sidebar">
            <a class="brand" href="../../index.php">UIC<span>.</span></a>
            <p class="side-label">WORKSPACE</p>
            <a href="../dashboard.php">Overview</a>
            <a href="../events/">Events</a>
            <a href="../tickets/">Ticket designer</a>
            <a href="../bookings/">Bookings</a>
            <a href="../gallery/">Gallery</a>
            <a class="active" href="./">Settings</a>
            <form method="post" action="../logout.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <button class="nav-button">Sign out</button>
            </form>
        </aside>
        <main class="admin-main">
            <header class="topbar">
                <div>
                    <p class="eyebrow">ADMINISTRATION</p>
                    <h1>Settings</h1>
                </div>
                <span class="status-pill">Administrator</span>
            </header>

            <?php if ($message): ?>
                <p class="alert success-alert"><?= e($message) ?></p>
            <?php endif; ?>
            <?php if ($error): ?>
                <p class="alert"><?= e($error) ?></p>
            <?php endif; ?>

            <section class="panel">
                <div class="panel-heading">
                    <p class="eyebrow">PLATFORM</p>
                    <h2>General settings</h2>
                </div>
                <form method="post" class="settings-form">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="save_settings">
                    <div class="form-grid">
                        <label>
                            Site name
                            <input type="text" name="site_name" value="<?= e($settings['site_name'] ?? APP_NAME) ?>">
                        </label>
                        <label>
                            Contact email
                            <input type="email" name="contact_email" value="<?= e($settings['contact_email'] ?? '') ?>">
                        </label>
                        <label>
                            Contact phone
                            <input type="text" name="contact_phone" value="<?= e($settings['contact_phone'] ?? '') ?>">
                        </label>
                        <label>
                            Currency
                            <input type="text" name="payment_currency" maxlength="3" value="<?= e($settings['payment_currency'] ?? 'KES') ?>">
                        </label>
                    </div>
                    <label>
                        Public address
                        <textarea name="public_address" rows="3"><?= e($settings['public_address'] ?? '') ?></textarea>
                    </label>
                    <div class="form-grid">
                        <label>
                            Facebook URL
                            <input type="url" name="social_facebook" value="<?= e($settings['social_facebook'] ?? '') ?>">
                        </label>
                        <label>
                            Instagram URL
                            <input type="url" name="social_instagram" value="<?= e($settings['social_instagram'] ?? '') ?>">
                        </label>
                    </div>
                    <button class="button" type="submit">Save settings</button>
                </form>
            </section>

            <section class="panel devotion-admin-panel" id="devotions">
                <div class="panel-heading">
                    <p class="eyebrow">DAILY CONTENT</p>
                    <h2><?= $selectedDevotion ? 'Edit daily devotion' : 'Write daily devotion' ?></h2>
                </div>
                <p class="intro">The King James Version verse loads automatically each day. Write and schedule the accompanying devotion here.</p>
                <form method="post" class="settings-form">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="save_devotion">
                    <label>
                        Date
                        <input type="date" name="devotion_date" value="<?= e($devotionDate) ?>" required>
                    </label>
                    <label>
                        Devotion title
                        <input type="text" name="devotion_title" maxlength="180" value="<?= e($selectedDevotion['title'] ?? '') ?>" required>
                    </label>
                    <label>
                        Devotion
                        <textarea name="devotion_text" rows="7" maxlength="10000" required><?= e($selectedDevotion['devotion_text'] ?? '') ?></textarea>
                    </label>
                    <button class="button" type="submit">Save devotion</button>
                </form>

                <div class="table-wrap devotion-list">
                    <table>
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>Devotion</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$devotions): ?>
                                <tr><td colspan="3">No daily devotions scheduled yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($devotions as $devotion): ?>
                                    <tr>
                                        <td><?= e(date('d M Y', strtotime($devotion['devotion_date']))) ?></td>
                                        <td><?= e($devotion['title']) ?></td>
                                        <td>
                                            <a class="text-button" href="?edit_devotion=<?= e($devotion['devotion_date']) ?>#devotions">Edit</a>
                                            <form method="post" class="inline-delete">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="delete_devotion">
                                                <input type="hidden" name="devotion_date" value="<?= e($devotion['devotion_date']) ?>">
                                                <button type="submit" class="text-button delete-button" onclick="return confirm('Delete this daily devotion?')">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="panel devotion-admin-panel" id="community-messages">
                <div class="panel-heading">
                    <p class="eyebrow">COMMUNITY</p>
                    <h2>Recent public messages</h2>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Author</th>
                                <th>Type</th>
                                <th>Message</th>
                                <th>Date</th>
                                <th>Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$communityPosts): ?>
                                <tr><td colspan="5">No community messages yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($communityPosts as $post): ?>
                                    <tr>
                                        <td><?= e($post['display_name']) ?></td>
                                        <td><?= $post['message_type'] === 'bible_verse' ? 'Bible verse' : 'Encouragement' ?></td>
                                        <td class="admin-message-text"><?= e($post['message_text']) ?></td>
                                        <td><?= e(date('d M Y, g:i A', strtotime($post['created_at']))) ?></td>
                                        <td>
                                            <form method="post">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="action" value="delete_community_post">
                                                <input type="hidden" name="post_id" value="<?= (int) $post['id'] ?>">
                                                <button type="submit" class="text-button delete-button" onclick="return confirm('Remove this public message?')">Delete</button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>
</body>
</html>
