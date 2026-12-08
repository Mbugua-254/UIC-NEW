<?php
declare(strict_types=1);

function paywave_request(string $endpoint, array $payload): array
{
    $apiKey = env_value('PAYWAVE_API_KEY');
    $email = env_value('PAYWAVE_EMAIL');
    $baseUrl = rtrim((string) env_value('PAYWAVE_BASE_URL', 'https://paywavexpress.co.ke'), '/');

    if (!$apiKey || !$email) {
        throw new RuntimeException('Online payments are not configured. Please contact the event organizer.');
    }

    if (!function_exists('curl_init')) {
        throw new RuntimeException('The payment service is unavailable. Please contact the event organizer.');
    }

    if (parse_url($baseUrl, PHP_URL_SCHEME) !== 'https') {
        throw new RuntimeException('The payment service configuration is invalid.');
    }

    $payload['api_key'] = $apiKey;
    $payload['email'] = $email;
    $json = json_encode($payload, JSON_THROW_ON_ERROR);

    $curl = curl_init($baseUrl . $endpoint);
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $json,
        CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_SSL_VERIFYPEER => true,
        CURLOPT_SSL_VERIFYHOST => 2,
    ]);

    $response = curl_exec($curl);
    $statusCode = (int) curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $curlError = curl_error($curl);
    curl_close($curl);

    if ($response === false || $statusCode < 200 || $statusCode >= 300) {
        error_log('Paywave request failed: HTTP ' . $statusCode . '; ' . $curlError);
        throw new RuntimeException('The payment provider could not be reached. Check your payment status before trying again.');
    }

    try {
        $data = json_decode($response, true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException $exception) {
        error_log('Paywave returned invalid JSON: ' . $exception->getMessage());
        throw new RuntimeException('The payment provider returned an invalid response. Please check your payment status.');
    }

    if (!is_array($data)) {
        throw new RuntimeException('The payment provider returned an invalid response. Please check your payment status.');
    }

    return $data;
}

function issue_order_tickets(int $orderId, ?array $paymentDetails = null): void
{
    $pdo = db();
    $pdo->beginTransaction();

    try {
        $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $stmt->execute([$orderId]);
        $order = $stmt->fetch();

        if (!$order) {
            throw new RuntimeException('Order could not be found.');
        }

        if ($order['status'] === 'paid') {
            $pdo->commit();
            return;
        }

        if ($order['status'] !== 'pending') {
            throw new RuntimeException('This order is no longer awaiting payment.');
        }

        $stmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ?');
        $stmt->execute([$orderId]);
        $items = $stmt->fetchAll();

        foreach ($items as $item) {
            $stmt = $pdo->prepare(
                'UPDATE ticket_types
                 SET quantity_sold = quantity_sold + ?
                 WHERE id = ? AND quantity_sold + ? <= quantity_total'
            );
            $stmt->execute([
                (int) $item['quantity'],
                (int) $item['ticket_type_id'],
                (int) $item['quantity'],
            ]);

            if ($stmt->rowCount() !== 1) {
                throw new RuntimeException('Ticket inventory changed before payment was confirmed.');
            }
        }

        $stmt = $pdo->prepare("UPDATE orders SET status = 'paid' WHERE id = ?");
        $stmt->execute([$orderId]);

        foreach ($items as $item) {
            for ($index = 0; $index < (int) $item['quantity']; $index++) {
                $stmt = $pdo->prepare(
                    'INSERT INTO tickets (order_id, order_item_id, event_id, ticket_type_id, ticket_code, qr_token, attendee_name, attendee_email)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $orderId,
                    (int) $item['id'],
                    (int) $order['event_id'],
                    (int) $item['ticket_type_id'],
                    'UIC-' . strtoupper(bin2hex(random_bytes(6))),
                    bin2hex(random_bytes(32)),
                    $order['buyer_name'],
                    $order['buyer_email'],
                ]);
            }
        }

        if ($paymentDetails !== null) {
            $stmt = $pdo->prepare(
                "UPDATE payments
                 SET status = 'completed', provider_transaction_id = ?, provider_receipt = ?,
                     raw_response = ?, verified_at = NOW()
                 WHERE id = ?"
            );
            $stmt->execute([
                $paymentDetails['transaction_id'],
                $paymentDetails['receipt'],
                json_encode($paymentDetails['response'], JSON_UNESCAPED_SLASHES),
                $paymentDetails['payment_id'],
            ]);
        }

        $pdo->commit();
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $exception;
    }
}
