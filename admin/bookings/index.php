<?php
declare(strict_types=1);
require_once dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
require_admin();

$message = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $orderId = (int) ($_POST['order_id'] ?? 0);
    $status = (string) ($_POST['status'] ?? '');
    $allowed = ['pending', 'paid', 'failed', 'cancelled', 'refunded', 'expired'];
    if ($orderId > 0 && in_array($status, $allowed, true)) {
        $stmt = db()->prepare('UPDATE orders SET status = ? WHERE id = ?');
        $stmt->execute([$status, $orderId]);
        $message = 'Booking status updated.';
    }
}

$orders = db()->query(
    'SELECT o.*, e.title AS event_title
     FROM orders o
     LEFT JOIN events e ON e.id = o.event_id
     ORDER BY o.created_at DESC'
)->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>UIC Bookings</title>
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
            <a class="active" href="./">Bookings</a>
            <a href="../gallery/">Gallery</a>
            <a href="../settings/">Settings</a>
            <form method="post" action="../logout.php">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <button class="nav-button">Sign out</button>
            </form>
        </aside>
        <main class="admin-main">
            <header class="topbar">
                <div>
                    <p class="eyebrow">ADMINISTRATION</p>
                    <h1>Bookings</h1>
                </div>
                <span class="status-pill">Administrator</span>
            </header>

            <?php if ($message): ?>
                <p class="alert success-alert"><?= e($message) ?></p>
            <?php endif; ?>

            <section class="panel">
                <div class="panel-heading">
                    <p class="eyebrow">ORDERS</p>
                    <h2>Booking management</h2>
                </div>
                <div class="table-wrap">
                    <table>
                        <thead>
                            <tr>
                                <th>Order</th>
                                <th>Buyer</th>
                                <th>Event</th>
                                <th>Quantity</th>
                                <th>Total</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!$orders): ?>
                                <tr><td colspan="6">No bookings yet.</td></tr>
                            <?php else: ?>
                                <?php foreach ($orders as $order): ?>
                                    <tr>
                                        <td>
                                            <strong><?= e($order['order_number']) ?></strong>
                                            <br>
                                            <span class="table-muted"><?= e(date('d M Y', strtotime($order['created_at']))) ?></span>
                                        </td>
                                        <td>
                                            <?= e($order['buyer_name']) ?>
                                            <br>
                                            <span class="table-muted"><?= e($order['buyer_email']) ?></span>
                                        </td>
                                        <td><?= e($order['event_title'] ?? 'Unknown event') ?></td>
                                        <td><?= (int) $order['quantity'] ?></td>
                                        <td><?= e($order['currency']) ?> <?= number_format((float) $order['total_amount'], 2) ?></td>
                                        <td>
                                            <form method="post" class="status-form">
                                                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                <input type="hidden" name="order_id" value="<?= (int) $order['id'] ?>">
                                                <select name="status" onchange="this.form.submit()">
                                                    <?php foreach (['pending', 'paid', 'failed', 'cancelled', 'refunded', 'expired'] as $status): ?>
                                                        <option value="<?= $status ?>" <?= $order['status'] === $status ? 'selected' : '' ?>>
                                                            <?= ucfirst($status) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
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
