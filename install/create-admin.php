<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';

$count = (int) db()->query('SELECT COUNT(*) FROM admins')->fetchColumn();
if ($count > 0) {
    http_response_code(403);
    exit('An administrator already exists. The setup page is disabled.');
}

$error = '';
$setupToken = env_value('ADMIN_SETUP_TOKEN');
$requiresSetupToken = $setupToken !== null && $setupToken !== '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $name = trim((string)($_POST['name'] ?? ''));
    $email = filter_var(trim((string)($_POST['email'] ?? '')), FILTER_VALIDATE_EMAIL);
    $password = (string)($_POST['password'] ?? '');
    $submittedToken = (string) ($_POST['setup_token'] ?? '');

    if ($requiresSetupToken && !hash_equals($setupToken, $submittedToken)) {
        $error = 'Enter the setup token configured by the administrator.';
    } elseif ($name === '' || !$email || strlen($password) < 12) {
        $error = 'Enter a name, valid email and password of at least 12 characters.';
    } else {
        $stmt = db()->prepare('INSERT INTO admins (name, email, password_hash) VALUES (?, ?, ?)');
        $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
        echo 'Administrator created. Delete install/create-admin.php now, then sign in at /admin/login.php.';
        exit;
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Create UIC Admin</title>
    <link rel="stylesheet" href="../assets/css/app.css">
</head>
<body class="auth-page">
    <main class="auth-card">
        <p class="eyebrow">UIC PLATFORM SETUP</p>
        <h1>Create administrator</h1>
        <p>This setup page works only before the first admin account is created.</p>

        <?php if ($error): ?>
            <p class="alert"><?= e($error) ?></p>
        <?php endif; ?>

        <form method="post">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
            <label>
                Full name
                <input name="name" required>
            </label>
            <label>
                Email address
                <input type="email" name="email" required>
            </label>
            <label>
                Password (12+ characters)
                <input type="password" name="password" minlength="12" required>
            </label>
            <?php if ($requiresSetupToken): ?>
                <label>
                    Setup token
                    <input type="password" name="setup_token" autocomplete="off" required>
                </label>
            <?php endif; ?>
            <button class="button" type="submit">Create administrator</button>
        </form>
    </main>
</body>
</html>
