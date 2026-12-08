<?php
declare(strict_types=1);
require_once dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
require_admin();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save') {
        $id = (int) ($_POST['id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $summary = trim((string) ($_POST['summary'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $theme = trim((string) ($_POST['theme'] ?? ''));
        $venue = trim((string) ($_POST['venue'] ?? ''));
        $startsAt = trim((string) ($_POST['starts_at'] ?? ''));
        $endsAt = trim((string) ($_POST['ends_at'] ?? ''));
        $capacity = (int) ($_POST['capacity'] ?? 0);
        $status = (string) ($_POST['status'] ?? 'draft');
        $coverImage = trim((string) ($_POST['existing_cover_image'] ?? ''));

        if (!empty($_FILES['cover_image']['name']) && is_uploaded_file($_FILES['cover_image']['tmp_name'])) {
            $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            $mime = (string) mime_content_type($_FILES['cover_image']['tmp_name']);
            if (!isset($allowed[$mime])) {
                $error = 'Cover image must be a JPG, PNG or WebP file.';
            } elseif ($_FILES['cover_image']['size'] > 5 * 1024 * 1024) {
                $error = 'Cover image must be smaller than 5 MB.';
            } else {
                $uploadDir = dirname(dirname(__DIR__)) . '/assets/uploads';
                if (!is_dir($uploadDir)) {
                    mkdir($uploadDir, 0775, true);
                }
                $fileName = 'event-' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
                if (move_uploaded_file($_FILES['cover_image']['tmp_name'], $uploadDir . '/' . $fileName)) {
                    $coverImage = 'assets/uploads/' . $fileName;
                } else {
                    $error = 'Could not upload the cover image.';
                }
            }
        }

        if ($error === '' && ($title === '' || $startsAt === '')) {
            $error = 'Event title and start date are required.';
        }

        if ($error === '') {
            $baseSlug = strtolower(trim(preg_replace('/[^a-z0-9]+/', '-', $title), '-'));
            $slug = $baseSlug ?: 'event';
            $slug = substr($slug, 0, 190);

            if ($id > 0) {
                $stmt = db()->prepare(
                    'UPDATE events SET title = ?, slug = ?, summary = ?, description = ?, theme = ?, venue = ?, starts_at = ?, ends_at = NULLIF(?, ""), capacity = NULLIF(?, 0), cover_image = ?, status = ? WHERE id = ?'
                );
                $stmt->execute([
                    $title,
                    $slug . '-' . $id,
                    $summary,
                    $description,
                    $theme,
                    $venue,
                    str_replace('T', ' ', $startsAt),
                    $endsAt === '' ? '' : str_replace('T', ' ', $endsAt),
                    $capacity,
                    $coverImage,
                    $status,
                    $id,
                ]);
            } else {
                $stmt = db()->prepare(
                    'INSERT INTO events (title, slug, summary, description, theme, venue, starts_at, ends_at, capacity, cover_image, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, NULLIF(?, ""), NULLIF(?, 0), ?, ?)'
                );
                $stmt->execute([
                    $title,
                    $slug,
                    $summary,
                    $description,
                    $theme,
                    $venue,
                    str_replace('T', ' ', $startsAt),
                    $endsAt === '' ? '' : str_replace('T', ' ', $endsAt),
                    $capacity,
                    $coverImage,
                    $status,
                ]);
                $id = (int) db()->lastInsertId();
                if ($id > 0) {
                    $stmt = db()->prepare('UPDATE events SET slug = ? WHERE id = ?');
                    $stmt->execute([$slug . '-' . $id, $id]);
                }
            }
            $message = 'Event saved.';
        }
    }

    if ($action === 'delete') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = db()->prepare('DELETE FROM events WHERE id = ?');
            $stmt->execute([$id]);
            $message = 'Event deleted.';
        }
    }
}

$events = db()->query('SELECT * FROM events ORDER BY starts_at DESC')->fetchAll();
$editEvent = null;
if (isset($_GET['edit'])) {
    $stmt = db()->prepare('SELECT * FROM events WHERE id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $editEvent = $stmt->fetch() ?: null;
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>UIC Events</title>
    <link rel="stylesheet" href="../../assets/css/app.css">
</head>
<body>
    <div class="admin-shell">
        <aside class="sidebar">
            <a class="brand" href="../../index.php">UIC<span>.</span></a>
            <p class="side-label">WORKSPACE</p>
            <a href="../dashboard.php">Overview</a>
            <a class="active" href="./">Events</a>
            <a href="../tickets/">Ticket designer</a>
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
                    <h1>Events</h1>
                </div>
                <span class="status-pill">Administrator</span>
            </header>

            <?php if ($message): ?>
                <p class="alert success-alert"><?= e($message) ?></p>
            <?php endif; ?>
            <?php if ($error): ?>
                <p class="alert"><?= e($error) ?></p>
            <?php endif; ?>

            <div class="module-grid">
                <section class="panel">
                    <div class="panel-heading">
                        <p class="eyebrow"><?= $editEvent ? 'EDIT EVENT' : 'NEW EVENT' ?></p>
                        <h2><?= $editEvent ? 'Update event' : 'Create event' ?></h2>
                    </div>
                    <form method="post" enctype="multipart/form-data" class="designer-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="save">
                        <input type="hidden" name="id" value="<?= (int) ($editEvent['id'] ?? 0) ?>">
                        <input type="hidden" name="existing_cover_image" value="<?= e($editEvent['cover_image'] ?? '') ?>">
                        <label>
                            Event title
                            <input type="text" name="title" value="<?= e($editEvent['title'] ?? '') ?>" required>
                        </label>
                        <label>
                            Summary
                            <textarea name="summary" rows="3"><?= e($editEvent['summary'] ?? '') ?></textarea>
                        </label>
                        <label>
                            Description
                            <textarea name="description" rows="5"><?= e($editEvent['description'] ?? '') ?></textarea>
                        </label>
                        <div class="form-grid">
                            <label>
                                Theme
                                <input type="text" name="theme" value="<?= e($editEvent['theme'] ?? '') ?>">
                            </label>
                            <label>
                                Venue
                                <input type="text" name="venue" value="<?= e($editEvent['venue'] ?? '') ?>">
                            </label>
                            <label>
                                Starts
                                <input type="datetime-local" name="starts_at" value="<?= e(str_replace(' ', 'T', substr($editEvent['starts_at'] ?? '', 0, 16))) ?>" required>
                            </label>
                            <label>
                                Ends
                                <input type="datetime-local" name="ends_at" value="<?= e(str_replace(' ', 'T', substr($editEvent['ends_at'] ?? '', 0, 16))) ?>">
                            </label>
                            <label>
                                Capacity
                                <input type="number" name="capacity" min="0" value="<?= (int) ($editEvent['capacity'] ?? 0) ?>">
                            </label>
                            <label>
                                Status
                                <select name="status">
                                    <?php foreach (['draft', 'published', 'cancelled', 'completed'] as $status): ?>
                                        <option value="<?= $status ?>" <?= ($editEvent['status'] ?? 'draft') === $status ? 'selected' : '' ?>>
                                            <?= ucfirst($status) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                        </div>
                        <label>
                            Cover image
                            <input type="file" name="cover_image" accept="image/jpeg,image/png,image/webp">
                        </label>
                        <?php if (!empty($editEvent['cover_image'])): ?>
                            <img class="edit-cover-preview" src="../../<?= e($editEvent['cover_image']) ?>" alt="">
                        <?php endif; ?>
                        <div class="form-actions">
                            <button class="button" type="submit">Save event</button>
                            <?php if ($editEvent): ?>
                                <a class="secondary-button" href="./">Cancel</a>
                            <?php endif; ?>
                        </div>
                    </form>
                </section>

                <section class="panel">
                    <div class="panel-heading">
                        <p class="eyebrow">CONTENT</p>
                        <h2>All events</h2>
                    </div>
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Event</th>
                                    <th>Date</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$events): ?>
                                    <tr><td colspan="4">No events yet.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($events as $event): ?>
                                        <tr>
                                            <td><?= e($event['title']) ?></td>
                                            <td><?= e(date('d M Y', strtotime($event['starts_at']))) ?></td>
                                            <td><?= e($event['status']) ?></td>
                                            <td>
                                                <a class="text-button" href="?edit=<?= (int) $event['id'] ?>">Edit</a>
                                                <form method="post" class="inline-delete">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="delete">
                                                    <input type="hidden" name="id" value="<?= (int) $event['id'] ?>">
                                                    <button type="submit" class="text-button delete-button" onclick="return confirm('Delete this event and all linked records?')">Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </main>
    </div>
</body>
</html>
