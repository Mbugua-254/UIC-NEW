<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/includes/bootstrap.php';
require_admin();

$stats = [
    'events' => (int) db()->query('SELECT COUNT(*) FROM events')->fetchColumn(),
    'tickets' => (int) db()->query("SELECT COUNT(*) FROM tickets WHERE status = 'valid'")->fetchColumn(),
    'orders' => (int) db()->query('SELECT COUNT(*) FROM orders')->fetchColumn(),
    'photos' => (int) db()->query('SELECT COUNT(*) FROM gallery_images')->fetchColumn(),
];
$recent = db()->query('SELECT id, title, starts_at, status FROM events ORDER BY starts_at DESC LIMIT 5')->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>UIC Admin</title>
    <link rel="stylesheet" href="../assets/css/app.css">
</head>
<body>
    <div class="admin-shell">
        <aside class="sidebar">
            <a class="brand" href="../index.php">UIC<span>.</span></a>
            <p class="side-label">WORKSPACE</p>
            <a class="active" href="dashboard.php">Overview</a>
            <a href="events/">Events</a>
            <a href="tickets/">Ticket designer</a>
            <a href="bookings/">Bookings</a>
            <a href="gallery/">Gallery</a>
            <a href="settings/">Settings</a>
            <form method="post" action="logout.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <button class="nav-button">Sign out</button>
            </form>
        </aside>

        <main class="admin-main">
            <header class="topbar">
                <div>
                    <p class="eyebrow">ADMINISTRATION</p>
                    <h1>Good day, <?= e($_SESSION['admin_name'] ?? 'Administrator') ?></h1>
                </div>
                <span class="status-pill">Administrator</span>
            </header>

            <p class="intro">Here is an overview of your UIC platform. Management modules will be added in the next build stages.</p>

            <section class="stat-grid">
                <article class="stat-card"><span>Events</span><strong><?= $stats['events'] ?></strong></article>
                <article class="stat-card"><span>Valid tickets</span><strong><?= $stats['tickets'] ?></strong></article>
                <article class="stat-card"><span>Orders</span><strong><?= $stats['orders'] ?></strong></article>
                <article class="stat-card"><span>Gallery photos</span><strong><?= $stats['photos'] ?></strong></article>
            </section>

            <section class="panel">
                <div class="panel-heading">
                    <div>
                        <p class="eyebrow">CONTENT</p>
                        <h2>Recent events</h2>
                    </div>
                </div>

                <?php if (!$recent): ?>
                    <p class="empty-state">No events yet. The event creation module is the next implementation stage.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Event</th>
                                    <th>Date</th>
                                    <th>Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($recent as $event): ?>
                                    <tr>
                                        <td><?= e($event['title']) ?></td>
                                        <td><?= e($event['starts_at']) ?></td>
                                        <td><?= e($event['status']) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>
        </main>
    </div>
</body>
</html>
