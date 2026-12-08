<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/ticketing.php';

$eventId = (int) ($_GET['event'] ?? $_POST['event_id'] ?? 0);
$stmt = db()->prepare(
    "SELECT * FROM events
     WHERE id = ? AND status = 'published' AND starts_at > NOW()
       AND (sales_start IS NULL OR sales_start <= NOW())
       AND (sales_end IS NULL OR sales_end >= NOW())"
);
$stmt->execute([$eventId]);
$event = $stmt->fetch();

if (!$event) {
    http_response_code(404);
    exit('This event is unavailable for ticket sales.');
}

$error = '';
$selectedQuantities = [];
$buyerName = '';
$buyerEmail = '';
$buyerPhone = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $buyerName = trim((string) ($_POST['buyer_name'] ?? ''));
    $buyerEmail = trim((string) ($_POST['buyer_email'] ?? ''));
    $buyerPhone = trim((string) ($_POST['buyer_phone'] ?? ''));
    $selectedQuantities = is_array($_POST['quantity'] ?? null) ? $_POST['quantity'] : [];

    if ($buyerName === '' || strlen($buyerName) > 160) {
        $error = 'Enter your name (up to 160 characters).';
    } elseif (!filter_var($buyerEmail, FILTER_VALIDATE_EMAIL) || strlen($buyerEmail) > 190) {
        $error = 'Enter a valid email address.';
    } elseif (!preg_match('/^(?:\+?254|0)?[17]\d{8}$/', preg_replace('/[\s-]/', '', $buyerPhone))) {
        $error = 'Enter a valid Kenyan mobile number.';
    }

    if ($error === '') {
        $currencySetting = db()->prepare("SELECT setting_value FROM settings WHERE setting_key = 'payment_currency'");
        $currencySetting->execute();
        $currency = strtoupper((string) ($currencySetting->fetchColumn() ?: 'KES'));

        try {
            $pdo = db();
            $pdo->beginTransaction();

            $stmt = $pdo->prepare(
                "SELECT * FROM events WHERE id = ? AND status = 'published' AND starts_at > NOW()
                   AND (sales_start IS NULL OR sales_start <= NOW())
                   AND (sales_end IS NULL OR sales_end >= NOW()) FOR UPDATE"
            );
            $stmt->execute([$eventId]);
            $lockedEvent = $stmt->fetch();
            if (!$lockedEvent) {
                throw new RuntimeException('Ticket sales for this event are closed.');
            }

            $lines = [];
            $totalCents = 0;
            $totalQuantity = 0;
            $quantities = [];
            foreach ($selectedQuantities as $typeId => $rawQuantity) {
                $typeId = (int) $typeId;
                $quantity = filter_var($rawQuantity, FILTER_VALIDATE_INT);
                if ($typeId < 1 || $quantity === false || $quantity < 0) {
                    throw new RuntimeException('Choose a valid ticket quantity.');
                }
                if ($quantity === 0) {
                    continue;
                }

                $quantities[$typeId] = (int) $quantity;
            }
            ksort($quantities);

            foreach ($quantities as $typeId => $quantity) {
                $stmt = $pdo->prepare(
                    "SELECT * FROM ticket_types
                     WHERE id = ? AND event_id = ? AND status = 'active'
                       AND (sales_start IS NULL OR sales_start <= NOW())
                       AND (sales_end IS NULL OR sales_end >= NOW())
                     FOR UPDATE"
                );
                $stmt->execute([$typeId, $eventId]);
                $type = $stmt->fetch();

                if (!$type) {
                    throw new RuntimeException('One of the selected ticket types is no longer available.');
                }
                if ($quantity < (int) $type['min_per_order'] || $quantity > (int) $type['max_per_order']) {
                    throw new RuntimeException('The quantity selected for ' . $type['name'] . ' is outside its order limits.');
                }

                $stmt = $pdo->prepare(
                    "SELECT COALESCE(SUM(oi.quantity), 0)
                     FROM order_items oi
                     JOIN orders o ON o.id = oi.order_id
                     WHERE oi.ticket_type_id = ? AND o.status = 'pending'"
                );
                $stmt->execute([$typeId]);
                $reserved = (int) $stmt->fetchColumn();
                $available = (int) $type['quantity_total'] - (int) $type['quantity_sold'] - $reserved;
                if ($quantity > $available) {
                    throw new RuntimeException('There are not enough ' . $type['name'] . ' tickets left.');
                }

                $unitCents = (int) round((float) $type['price'] * 100);
                $lineCents = $unitCents * $quantity;
                $totalCents += $lineCents;
                $totalQuantity += $quantity;
                $lines[] = [
                    'type' => $type,
                    'quantity' => $quantity,
                    'unit_cents' => $unitCents,
                    'line_cents' => $lineCents,
                ];
            }

            if (!$lines) {
                throw new RuntimeException('Select at least one ticket.');
            }

            if (!preg_match('/^[A-Z]{3}$/', $currency)) {
                throw new RuntimeException('The event currency is configured incorrectly. Please contact the organizer.');
            }

            if ($totalCents > 0 && (!env_value('PAYWAVE_API_KEY') || !env_value('PAYWAVE_EMAIL'))) {
                throw new RuntimeException('Online payments are not configured yet. Please contact the event organizer.');
            }

            if ($lockedEvent['capacity'] !== null) {
                $stmt = $pdo->prepare(
                    "SELECT COALESCE(SUM(quantity), 0) FROM orders
                     WHERE event_id = ? AND (status = 'paid' OR status = 'pending')"
                );
                $stmt->execute([$eventId]);
                if ($totalQuantity > (int) $lockedEvent['capacity'] - (int) $stmt->fetchColumn()) {
                    throw new RuntimeException('There are not enough places left at this event.');
                }
            }

            $orderNumber = 'UIC-' . strtoupper(bin2hex(random_bytes(12)));
            $amount = number_format($totalCents / 100, 2, '.', '');
            $stmt = $pdo->prepare(
                'INSERT INTO orders (order_number, event_id, buyer_name, buyer_email, buyer_phone, quantity, subtotal, total_amount, currency, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $orderNumber,
                $eventId,
                $buyerName,
                $buyerEmail,
                preg_replace('/[\s-]/', '', $buyerPhone),
                $totalQuantity,
                $amount,
                $amount,
                $currency,
                'pending',
            ]);
            $orderId = (int) $pdo->lastInsertId();

            foreach ($lines as $line) {
                $stmt = $pdo->prepare(
                    'INSERT INTO order_items (order_id, ticket_type_id, ticket_name_snapshot, unit_price, quantity, line_total)
                     VALUES (?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $orderId,
                    (int) $line['type']['id'],
                    $line['type']['name'],
                    number_format($line['unit_cents'] / 100, 2, '.', ''),
                    $line['quantity'],
                    number_format($line['line_cents'] / 100, 2, '.', ''),
                ]);
            }

            if ($totalCents > 0) {
                $stmt = $pdo->prepare(
                    "INSERT INTO payments (order_id, amount, phone, status) VALUES (?, ?, ?, 'initiated')"
                );
                $stmt->execute([$orderId, $amount, preg_replace('/[\s-]/', '', $buyerPhone)]);
                $paymentId = (int) $pdo->lastInsertId();
            }

            $pdo->commit();

            if ($totalCents === 0) {
                issue_order_tickets($orderId);
                header('Location: order.php?ref=' . rawurlencode($orderNumber));
                exit;
            }

            try {
                $response = paywave_request('/v1/stkpush', [
                    'amount' => $amount,
                    'msisdn' => preg_replace('/[\s-]/', '', $buyerPhone),
                    'reference' => $orderNumber,
                ]);

                $requestId = (string) ($response['transaction_request_id'] ?? '');
                if ($requestId === '' || (string) ($response['ResponseCode'] ?? '') !== '0') {
                    error_log('Paywave STK push was not accepted for order ' . $orderNumber);
                    throw new RuntimeException('The payment request was not accepted. Please contact the event organizer with your order reference.');
                }

                $stmt = db()->prepare(
                    "UPDATE payments
                     SET provider_request_id = ?, merchant_request_id = ?, checkout_request_id = ?,
                         status = 'pending', raw_response = ?
                     WHERE id = ?"
                );
                $stmt->execute([
                    $requestId,
                    (string) ($response['MerchantRequestID'] ?? ''),
                    (string) ($response['CheckoutRequestID'] ?? ''),
                    json_encode($response, JSON_UNESCAPED_SLASHES),
                    $paymentId,
                ]);

                header('Location: order.php?ref=' . rawurlencode($orderNumber));
                exit;
            } catch (RuntimeException $exception) {
                $_SESSION['checkout_notice'] = $exception->getMessage()
                    . ' Your order reference is ' . $orderNumber . '.';
                header('Location: order.php?ref=' . rawurlencode($orderNumber));
                exit;
            }
        } catch (RuntimeException $exception) {
            if (isset($pdo) && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $error = $exception->getMessage();
        }
    }
}

$stmt = db()->prepare(
    "SELECT tt.*,
        tt.quantity_total - tt.quantity_sold -
        (SELECT COALESCE(SUM(oi.quantity), 0)
         FROM order_items oi JOIN orders o ON o.id = oi.order_id
         WHERE oi.ticket_type_id = tt.id AND o.status = 'pending') AS available
     FROM ticket_types tt
     WHERE tt.event_id = ? AND tt.status = 'active'
       AND (tt.sales_start IS NULL OR tt.sales_start <= NOW())
       AND (tt.sales_end IS NULL OR tt.sales_end >= NOW())
     ORDER BY tt.price ASC, tt.name ASC"
);
$stmt->execute([$eventId]);
$ticketTypes = $stmt->fetchAll();

$currencySetting = db()->prepare("SELECT setting_value FROM settings WHERE setting_key = 'payment_currency'");
$currencySetting->execute();
$currency = strtoupper((string) ($currencySetting->fetchColumn() ?: 'KES'));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>Get tickets | <?= e($event['title']) ?></title>
    <link rel="stylesheet" href="assets/css/app.css">
</head>
<body>
    <nav class="public-nav">
        <a class="brand" href="index.php">UIC<span>.</span></a>
        <div><a href="index.php#events">Events</a><a href="index.php#about">About</a></div>
    </nav>

    <main class="checkout-page">
        <a class="muted-link" href="index.php#events">&larr; Back to events</a>
        <p class="eyebrow">BOOK YOUR PLACE</p>
        <h1><?= e($event['title']) ?></h1>
        <p class="checkout-event-meta">
            <?= e(date('D, d M Y · g:i A', strtotime($event['starts_at']))) ?>
            <?php if ($event['venue']): ?> · <?= e($event['venue']) ?><?php endif; ?>
        </p>

        <?php if ($error): ?>
            <p class="alert"><?= e($error) ?></p>
        <?php endif; ?>

        <?php if (!$ticketTypes): ?>
            <section class="panel">
                <p class="empty-state">Tickets are not currently available for this event.</p>
            </section>
        <?php else: ?>
            <form method="post" class="checkout-card">
                <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="event_id" value="<?= $eventId ?>">

                <h2>Select tickets</h2>
                <div class="checkout-ticket-list">
                    <?php foreach ($ticketTypes as $type): ?>
                        <?php $available = max(0, (int) $type['available']); ?>
                        <article class="checkout-ticket">
                            <div>
                                <h3><?= e($type['name']) ?></h3>
                                <?php if ($type['description']): ?>
                                    <p><?= e($type['description']) ?></p>
                                <?php endif; ?>
                                <strong><?= e($currency) ?> <?= number_format((float) $type['price'], 2) ?></strong>
                                <small>
                                    <?= $available ?> available
                                    · <?= (int) $type['min_per_order'] ?>–<?= (int) $type['max_per_order'] ?> per order
                                </small>
                            </div>
                            <input
                                type="number"
                                name="quantity[<?= (int) $type['id'] ?>]"
                                min="0"
                                max="<?= min($available, (int) $type['max_per_order']) ?>"
                                value="<?= (int) ($selectedQuantities[$type['id']] ?? 0) ?>"
                                aria-label="Quantity for <?= e($type['name']) ?>"
                                <?= $available === 0 ? 'disabled' : '' ?>
                            >
                        </article>
                    <?php endforeach; ?>
                </div>

                <h2>Your details</h2>
                <div class="form-grid">
                    <label>
                        Full name
                        <input type="text" name="buyer_name" maxlength="160" autocomplete="name" value="<?= e($buyerName) ?>" required>
                    </label>
                    <label>
                        Email address
                        <input type="email" name="buyer_email" maxlength="190" autocomplete="email" value="<?= e($buyerEmail) ?>" required>
                    </label>
                    <label>
                        M-Pesa phone number
                        <input type="tel" name="buyer_phone" autocomplete="tel" placeholder="0712345678" value="<?= e($buyerPhone) ?>" required>
                    </label>
                </div>
                <p class="checkout-payment-note">Paid tickets are charged through a secure M-Pesa prompt. Free tickets are confirmed immediately.</p>
                <button class="button" type="submit">Continue to payment</button>
            </form>
        <?php endif; ?>
    </main>
</body>
</html>
