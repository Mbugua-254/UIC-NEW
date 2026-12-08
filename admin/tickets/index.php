<?php
declare(strict_types=1);
require_once dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
require_admin();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_type') {
        $eventId = (int) ($_POST['event_id'] ?? 0);
        $typeId = (int) ($_POST['type_id'] ?? 0);
        $name = trim((string) ($_POST['name'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $price = (float) ($_POST['price'] ?? 0);
        $quantity = (int) ($_POST['quantity_total'] ?? 0);
        $minPerOrder = max(1, (int) ($_POST['min_per_order'] ?? 1));
        $maxPerOrder = max($minPerOrder, (int) ($_POST['max_per_order'] ?? 10));

        if ($eventId < 1 || $name === '' || $quantity < 1 || $price < 0) {
            $error = 'Select an event and enter a valid ticket name, quantity and price.';
        } else {
            if ($typeId > 0) {
                $stmt = db()->prepare(
                    'UPDATE ticket_types SET event_id = ?, name = ?, description = ?, price = ?, quantity_total = ?, min_per_order = ?, max_per_order = ?, status = ? WHERE id = ?'
                );
                $stmt->execute([
                    $eventId,
                    $name,
                    $description,
                    $price,
                    $quantity,
                    $minPerOrder,
                    $maxPerOrder,
                    (string) ($_POST['status'] ?? 'active'),
                    $typeId,
                ]);
            } else {
                $stmt = db()->prepare(
                    'INSERT INTO ticket_types (event_id, name, description, price, quantity_total, min_per_order, max_per_order, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $stmt->execute([
                    $eventId,
                    $name,
                    $description,
                    $price,
                    $quantity,
                    $minPerOrder,
                    $maxPerOrder,
                    (string) ($_POST['status'] ?? 'active'),
                ]);
            }
            $message = 'Ticket type saved.';
        }
    }

    if ($action === 'delete_type') {
        $typeId = (int) ($_POST['type_id'] ?? 0);
        if ($typeId > 0) {
            $stmt = db()->prepare('DELETE FROM ticket_types WHERE id = ?');
            $stmt->execute([$typeId]);
            $message = 'Ticket type deleted.';
        }
    }

    if ($action === 'save_template') {
        $eventId = (int) ($_POST['event_id'] ?? 0);
        $name = trim((string) ($_POST['template_name'] ?? 'Default ticket'));
        $design = [
            'accent' => (string) ($_POST['accent'] ?? '#d6b36d'),
            'ticket_title' => trim((string) ($_POST['ticket_title'] ?? 'UNITED IN CHRIST')),
            'ticket_subtitle' => trim((string) ($_POST['ticket_subtitle'] ?? 'ADMIT ONE')),
            'date_label' => trim((string) ($_POST['date_label'] ?? '')),
        ];

        if ($eventId > 0) {
            $deleteTemplate = db()->prepare('DELETE FROM ticket_templates WHERE event_id = ?');
            $deleteTemplate->execute([$eventId]);
            $stmt = db()->prepare(
                'INSERT INTO ticket_templates (event_id, name, design_json, is_default) VALUES (?, ?, ?, 1)'
            );
            $stmt->execute([$eventId, $name, json_encode($design, JSON_UNESCAPED_SLASHES)]);
            $message = 'Ticket design saved.';
        } else {
            $error = 'Select an event before saving a ticket design.';
        }
    }
}

$events = db()->query(
    'SELECT id, title, venue, starts_at FROM events ORDER BY starts_at DESC'
)->fetchAll();

$selectedEventId = (int) ($_GET['event_id'] ?? ($events[0]['id'] ?? 0));
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selectedEventId = (int) ($_POST['event_id'] ?? $selectedEventId);
}

$ticketTypes = [];
$template = null;
$selectedEvent = null;

if ($selectedEventId > 0) {
    $stmt = db()->prepare('SELECT * FROM events WHERE id = ?');
    $stmt->execute([$selectedEventId]);
    $selectedEvent = $stmt->fetch();

    $stmt = db()->prepare(
        'SELECT * FROM ticket_types WHERE event_id = ? ORDER BY price ASC, name ASC'
    );
    $stmt->execute([$selectedEventId]);
    $ticketTypes = $stmt->fetchAll();

    $stmt = db()->prepare(
        'SELECT * FROM ticket_templates WHERE event_id = ? AND is_default = 1 ORDER BY id DESC LIMIT 1'
    );
    $stmt->execute([$selectedEventId]);
    $template = $stmt->fetch() ?: null;
}

$templateDesign = [
    'accent' => '#d6b36d',
    'ticket_title' => 'UNITED IN CHRIST',
    'ticket_subtitle' => 'ADMIT ONE',
    'date_label' => $selectedEvent
        ? date('D, d M Y · g:i A', strtotime($selectedEvent['starts_at']))
        : '',
];
if ($template) {
    $savedDesign = json_decode((string) $template['design_json'], true);
    if (is_array($savedDesign)) {
        $templateDesign = array_merge($templateDesign, $savedDesign);
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>UIC Ticket Designer</title>
    <link rel="stylesheet" href="../../assets/css/app.css">
</head>
<body>
    <div class="admin-shell">
        <aside class="sidebar">
            <a class="brand" href="../../index.php">UIC<span>.</span></a>
            <p class="side-label">WORKSPACE</p>
            <a href="../dashboard.php">Overview</a>
            <a href="../events/">Events</a>
            <a class="active" href="./">Ticket designer</a>
            <a href="../bookings/">Bookings</a>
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
                    <h1>Ticket designer</h1>
                </div>
                <span class="status-pill">Administrator</span>
            </header>

            <?php if ($message): ?>
                <p class="alert success-alert"><?= e($message) ?></p>
            <?php endif; ?>
            <?php if ($error): ?>
                <p class="alert"><?= e($error) ?></p>
            <?php endif; ?>

            <form method="get" class="event-selector">
                <label>
                    Event
                    <select name="event_id" onchange="this.form.submit()">
                        <?php foreach ($events as $event): ?>
                            <option value="<?= (int) $event['id'] ?>" <?= (int) $event['id'] === $selectedEventId ? 'selected' : '' ?>>
                                <?= e($event['title']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </label>
            </form>

            <?php if (!$events): ?>
                <section class="panel">
                    <div class="empty-state large">
                        <h2>Create an event first</h2>
                        <p>Ticket types and designs need an event to be attached to.</p>
                    </div>
                </section>
            <?php else: ?>
                <div class="ticket-designer-grid">
                    <section class="panel">
                        <div class="panel-heading">
                            <p class="eyebrow">TICKET TYPES</p>
                            <h2>Add or edit tickets</h2>
                        </div>

                        <form method="post" class="designer-form">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="save_type">
                            <input type="hidden" name="type_id" id="type_id" value="0">
                            <input type="hidden" name="event_id" value="<?= $selectedEventId ?>">

                            <label>
                                Ticket name
                                <input type="text" name="name" id="type_name" required>
                            </label>
                            <label>
                                Description
                                <textarea name="description" id="type_description" rows="3"></textarea>
                            </label>
                            <div class="form-grid">
                                <label>
                                    Price
                                    <input type="number" name="price" id="type_price" min="0" step="0.01" value="0" required>
                                </label>
                                <label>
                                    Quantity
                                    <input type="number" name="quantity_total" id="type_quantity" min="1" value="100" required>
                                </label>
                                <label>
                                    Minimum
                                    <input type="number" name="min_per_order" id="type_min" min="1" value="1" required>
                                </label>
                                <label>
                                    Maximum
                                    <input type="number" name="max_per_order" id="type_max" min="1" value="10" required>
                                </label>
                            </div>
                            <label>
                                Status
                                <select name="status" id="type_status">
                                    <option value="active">Active</option>
                                    <option value="paused">Paused</option>
                                    <option value="sold_out">Sold out</option>
                                </select>
                            </label>
                            <button class="button" type="submit">Save ticket type</button>
                        </form>

                        <div class="table-wrap ticket-type-table">
                            <table>
                                <thead>
                                    <tr>
                                        <th>Ticket</th>
                                        <th>Price</th>
                                        <th>Sold</th>
                                        <th>Status</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!$ticketTypes): ?>
                                        <tr>
                                            <td colspan="5">No ticket types yet.</td>
                                        </tr>
                                    <?php else: ?>
                                        <?php foreach ($ticketTypes as $ticketType): ?>
                                            <tr>
                                                <td><?= e($ticketType['name']) ?></td>
                                                <td><?= number_format((float) $ticketType['price'], 2) ?></td>
                                                <td><?= (int) $ticketType['quantity_sold'] ?> / <?= (int) $ticketType['quantity_total'] ?></td>
                                                <td><?= e($ticketType['status']) ?></td>
                                                <td>
                                                    <button
                                                        type="button"
                                                        class="text-button edit-ticket"
                                                        data-id="<?= (int) $ticketType['id'] ?>"
                                                        data-name="<?= e($ticketType['name']) ?>"
                                                        data-description="<?= e($ticketType['description'] ?? '') ?>"
                                                        data-price="<?= e((string) $ticketType['price']) ?>"
                                                        data-quantity="<?= (int) $ticketType['quantity_total'] ?>"
                                                        data-min="<?= (int) $ticketType['min_per_order'] ?>"
                                                        data-max="<?= (int) $ticketType['max_per_order'] ?>"
                                                        data-status="<?= e($ticketType['status']) ?>"
                                                    >
                                                        Edit
                                                    </button>
                                                    <form method="post" class="inline-delete">
                                                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                        <input type="hidden" name="action" value="delete_type">
                                                        <input type="hidden" name="type_id" value="<?= (int) $ticketType['id'] ?>">
                                                        <input type="hidden" name="event_id" value="<?= $selectedEventId ?>">
                                                        <button type="submit" class="text-button delete-button" onclick="return confirm('Delete this ticket type?')">Delete</button>
                                                    </form>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </section>

                    <section class="panel ticket-preview-panel">
                        <div class="panel-heading">
                            <p class="eyebrow">LIVE PREVIEW</p>
                            <h2>Ticket design</h2>
                        </div>

                        <div class="ticket-preview" id="ticket_preview">
                            <div class="ticket-accent" id="ticket_accent"></div>
                            <div class="ticket-main">
                                <p class="ticket-brand">UIC</p>
                                <h3 id="preview_title"><?= e($templateDesign['ticket_title']) ?></h3>
                                <p id="preview_subtitle"><?= e($templateDesign['ticket_subtitle']) ?></p>
                                <strong><?= e($selectedEvent['title']) ?></strong>
                                <span id="preview_date"><?= e($templateDesign['date_label']) ?></span>
                                <span><?= e($selectedEvent['venue'] ?? 'Venue to be announced') ?></span>
                            </div>
                            <div class="ticket-code">
                                <div class="qr-placeholder">QR</div>
                                <span>UIC-000000</span>
                            </div>
                        </div>

                        <form method="post" class="designer-form">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="save_template">
                            <input type="hidden" name="event_id" value="<?= $selectedEventId ?>">
                            <label>
                                Design name
                                <input type="text" name="template_name" value="<?= e($template['name'] ?? 'Default ticket') ?>">
                            </label>
                            <label>
                                Main title
                                <input type="text" name="ticket_title" id="ticket_title" value="<?= e($templateDesign['ticket_title']) ?>">
                            </label>
                            <label>
                                Subtitle
                                <input type="text" name="ticket_subtitle" id="ticket_subtitle" value="<?= e($templateDesign['ticket_subtitle']) ?>">
                            </label>
                            <label>
                                Date label
                                <input type="text" name="date_label" id="date_label" value="<?= e($templateDesign['date_label']) ?>">
                            </label>
                            <label>
                                Accent colour
                                <input type="color" name="accent" id="accent" value="<?= e($templateDesign['accent']) ?>">
                            </label>
                            <button class="button" type="submit">Save design</button>
                        </form>
                    </section>
                </div>
            <?php endif; ?>
        </main>
    </div>

    <script>
        document.querySelectorAll('.edit-ticket').forEach((button) => {
            button.addEventListener('click', () => {
                document.getElementById('type_id').value = button.dataset.id;
                document.getElementById('type_name').value = button.dataset.name;
                document.getElementById('type_description').value = button.dataset.description;
                document.getElementById('type_price').value = button.dataset.price;
                document.getElementById('type_quantity').value = button.dataset.quantity;
                document.getElementById('type_min').value = button.dataset.min;
                document.getElementById('type_max').value = button.dataset.max;
                document.getElementById('type_status').value = button.dataset.status;
                document.querySelector('.designer-form').scrollIntoView({ behavior: 'smooth' });
            });
        });

        const accent = document.getElementById('accent');
        const title = document.getElementById('ticket_title');
        const subtitle = document.getElementById('ticket_subtitle');
        const dateLabel = document.getElementById('date_label');

        function updatePreview() {
            document.getElementById('ticket_accent').style.background = accent.value;
            document.getElementById('preview_title').textContent = title.value;
            document.getElementById('preview_subtitle').textContent = subtitle.value;
            document.getElementById('preview_date').textContent = dateLabel.value;
        }

        if (accent) {
            updatePreview();
            [accent, title, subtitle, dateLabel].forEach((input) => {
                input.addEventListener('input', updatePreview);
            });
        }
    </script>
</body>
</html>
