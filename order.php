<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/ticketing.php';

$reference = trim((string) ($_GET['ref'] ?? $_POST['reference'] ?? ''));
if (!preg_match('/^UIC-[A-F0-9]{24}$/', $reference)) {
    http_response_code(404);
    exit('Order not found.');
}

$message = '';
$error = '';
if (isset($_SESSION['checkout_notice'])) {
    $error = (string) $_SESSION['checkout_notice'];
    unset($_SESSION['checkout_notice']);
}
$stmt = db()->prepare(
    'SELECT o.*, e.title AS event_title, e.starts_at, e.venue
     FROM orders o JOIN events e ON e.id = o.event_id
     WHERE o.order_number = ?'
);
$stmt->execute([$reference]);
$order = $stmt->fetch();

if (!$order) {
    http_response_code(404);
    exit('Order not found.');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $stmt = db()->prepare(
        'SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([(int) $order['id']]);
    $payment = $stmt->fetch();

    if (!$payment || !$payment['provider_request_id']) {
        $error = 'A payment request is not available for this order. Contact the event organizer with your order reference.';
    } else {
        try {
            $response = paywave_request('/v1/tstatus', [
                'transaction_request_id' => $payment['provider_request_id'],
            ]);
            $paymentStatus = strtolower((string) ($response['TransactionStatus'] ?? ''));

            if ($paymentStatus === 'completed') {
                $verifiedAmount = number_format((float) ($response['TransactionAmount'] ?? -1), 2, '.', '');
                $expectedAmount = number_format((float) $order['total_amount'], 2, '.', '');
                $verifiedReference = (string) ($response['TransactionReference'] ?? '');
                $receipt = (string) ($response['TransactionReceipt'] ?? '');

                if ($verifiedAmount !== $expectedAmount || !hash_equals($reference, $verifiedReference) || $receipt === '') {
                    error_log('Paywave verification mismatch for order ' . $reference);
                    throw new RuntimeException('The payment details could not be matched to this order. Please contact the event organizer.');
                }

                issue_order_tickets((int) $order['id'], [
                    'payment_id' => (int) $payment['id'],
                    'transaction_id' => (string) ($response['TransactionID'] ?? $payment['provider_request_id']),
                    'receipt' => $receipt,
                    'response' => $response,
                ]);
                $message = 'Payment confirmed. Your tickets are ready.';
            } elseif (in_array($paymentStatus, ['failed', 'cancelled'], true)) {
                $orderStatus = $paymentStatus === 'failed' ? 'failed' : 'cancelled';
                $stmt = db()->prepare('UPDATE orders SET status = ? WHERE id = ? AND status = ?');
                $stmt->execute([$orderStatus, (int) $order['id'], 'pending']);
                $stmt = db()->prepare('UPDATE payments SET status = ? WHERE id = ?');
                $stmt->execute([$orderStatus, (int) $payment['id']]);
                $message = 'Payment was ' . $paymentStatus . '. You can return to the event page to place a new order.';
            } else {
                $message = 'Payment is still pending. Complete the M-Pesa prompt, then check again.';
            }
        } catch (RuntimeException $exception) {
            $error = $exception->getMessage();
        }
    }

    $stmt = db()->prepare(
        'SELECT o.*, e.title AS event_title, e.starts_at, e.venue
         FROM orders o JOIN events e ON e.id = o.event_id
         WHERE o.order_number = ?'
    );
    $stmt->execute([$reference]);
    $order = $stmt->fetch();
}

$stmt = db()->prepare(
    'SELECT t.ticket_code, t.status, ti.ticket_name_snapshot
     FROM tickets t
     JOIN order_items ti ON ti.id = t.order_item_id
     WHERE t.order_id = ?
     ORDER BY t.id ASC'
);
$stmt->execute([(int) $order['id']]);
$tickets = $stmt->fetchAll();

$stmt = db()->prepare(
    'SELECT ticket_name_snapshot, quantity, unit_price, line_total
     FROM order_items WHERE order_id = ?'
);
$stmt->execute([(int) $order['id']]);
$items = $stmt->fetchAll();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Order <?= e($reference) ?> | UIC</title>
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
    <nav class="public-nav">
        <a class="brand" href="index.php">UIC<span>.</span></a>
        <div><a href="index.php#events">Events</a><a href="index.php#about">About</a></div>
    </nav>
    <main class="checkout-page order-page">
        <p class="eyebrow">ORDER <?= e($reference) ?></p>
        <h1><?= e($order['event_title']) ?></h1>
        <p class="checkout-event-meta">
            <?= e(date('D, d M Y · g:i A', strtotime($order['starts_at']))) ?>
            <?php if ($order['venue']): ?> · <?= e($order['venue']) ?><?php endif; ?>
        </p>

        <?php if ($message): ?><p class="alert success-alert"><?= e($message) ?></p><?php endif; ?>
        <?php if ($error): ?><p class="alert"><?= e($error) ?></p><?php endif; ?>

        <section class="checkout-card">
            <div class="order-summary-heading">
                <h2>Order status</h2>
                <span class="status-pill"><?= e(ucfirst($order['status'])) ?></span>
            </div>

            <div class="order-lines">
                <?php foreach ($items as $item): ?>
                    <div class="order-line">
                        <span><?= e($item['ticket_name_snapshot']) ?> × <?= (int) $item['quantity'] ?></span>
                        <strong><?= e($order['currency']) ?> <?= number_format((float) $item['line_total'], 2) ?></strong>
                    </div>
                <?php endforeach; ?>
                <div class="order-line order-total">
                    <span>Total</span>
                    <strong><?= e($order['currency']) ?> <?= number_format((float) $order['total_amount'], 2) ?></strong>
                </div>
            </div>

            <?php if ($order['status'] === 'pending'): ?>
                <p>Order reference: <strong><?= e($reference) ?></strong>. Complete the M-Pesa prompt on your phone.</p>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="reference" value="<?= e($reference) ?>">
                    <button class="button" type="submit">Check payment status</button>
                </form>
            <?php elseif ($order['status'] === 'paid'): ?>
                <h2>Your tickets</h2>
                <p>Keep this page and show your ticket code at the event entrance.</p>
                <div class="issued-ticket-list">
                    <?php foreach ($tickets as $ticket): ?>
                        <article class="issued-ticket">
                            <div>
                                <strong><?= e($ticket['ticket_name_snapshot']) ?></strong>
                                <span><?= e($order['event_title']) ?></span>
                            </div>
                            <code><?= e($ticket['ticket_code']) ?></code>
                        </article>
                    <?php endforeach; ?>
                </div>
                <?php if (!$tickets): ?>
                    <p class="alert">Tickets could not be issued automatically. Contact the event organizer with this order reference.</p>
                <?php endif; ?>
            <?php else: ?>
                <p>This order is <?= e($order['status']) ?>. If you believe this is incorrect, contact the event organizer and provide your order reference.</p>
            <?php endif; ?>
        </section>
    </main>
</body>
</html>
