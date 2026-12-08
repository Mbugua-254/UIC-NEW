<?php
declare(strict_types=1);
require_once dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
require_admin();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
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
}

$settingRows = db()->query('SELECT setting_key, setting_value FROM settings')->fetchAll();
$settings = [];
foreach ($settingRows as $row) {
    $settings[$row['setting_key']] = $row['setting_value'];
}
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

            <section class="panel">
                <div class="panel-heading">
                    <p class="eyebrow">PLATFORM</p>
                    <h2>General settings</h2>
                </div>
                <form method="post" class="settings-form">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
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
        </main>
    </div>
</body>
</html>
