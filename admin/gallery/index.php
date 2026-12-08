<?php
declare(strict_types=1);
require_once dirname(dirname(__DIR__)) . '/includes/bootstrap.php';
require_admin();

$message = '';
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'save_album') {
        $id = (int) ($_POST['id'] ?? 0);
        $title = trim((string) ($_POST['title'] ?? ''));
        $description = trim((string) ($_POST['description'] ?? ''));
        $eventId = (int) ($_POST['event_id'] ?? 0);
        $eventDate = trim((string) ($_POST['event_date'] ?? ''));
        $status = (string) ($_POST['status'] ?? 'draft');

        if ($title === '') {
            $error = 'Album title is required.';
        } elseif ($id > 0) {
            $stmt = db()->prepare(
                'UPDATE gallery_albums SET event_id = NULLIF(?, 0), title = ?, description = ?, event_date = NULLIF(?, ""), status = ? WHERE id = ?'
            );
            $stmt->execute([$eventId, $title, $description, $eventDate, $status, $id]);
            $message = 'Album updated.';
        } else {
            $stmt = db()->prepare(
                'INSERT INTO gallery_albums (event_id, title, description, event_date, status)
                 VALUES (NULLIF(?, 0), ?, ?, NULLIF(?, ""), ?)'
            );
            $stmt->execute([$eventId, $title, $description, $eventDate, $status]);
            $message = 'Album created.';
        }
    }

    if ($action === 'delete_album') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = db()->prepare('DELETE FROM gallery_albums WHERE id = ?');
            $stmt->execute([$id]);
            $message = 'Album deleted.';
        }
    }

    if ($action === 'upload_images') {
        $albumId = (int) ($_POST['album_id'] ?? 0);
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        $uploadDir = dirname(dirname(__DIR__)) . '/assets/uploads';
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }
        $count = 0;

        foreach ($_FILES['images']['tmp_name'] ?? [] as $index => $tmpName) {
            if (!is_uploaded_file($tmpName)) {
                continue;
            }
            $mime = (string) mime_content_type($tmpName);
            if (!isset($allowed[$mime]) || $_FILES['images']['size'][$index] > 8 * 1024 * 1024) {
                continue;
            }
            $fileName = 'gallery-' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
            if (move_uploaded_file($tmpName, $uploadDir . '/' . $fileName)) {
                $caption = trim((string) ($_POST['captions'][$index] ?? ''));
                $stmt = db()->prepare(
                    'INSERT INTO gallery_images (album_id, image_path, caption) VALUES (?, ?, ?)'
                );
                $stmt->execute([$albumId, 'assets/uploads/' . $fileName, $caption]);
                $count++;
            }
        }
        $message = $count > 0 ? $count . ' image(s) uploaded.' : 'No valid images were uploaded.';
    }

    if ($action === 'delete_image') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $stmt = db()->prepare('SELECT image_path FROM gallery_images WHERE id = ?');
            $stmt->execute([$id]);
            $image = $stmt->fetch();
            $stmt = db()->prepare('DELETE FROM gallery_images WHERE id = ?');
            $stmt->execute([$id]);
            if ($image && str_starts_with($image['image_path'], 'assets/uploads/')) {
                $file = dirname(dirname(__DIR__)) . '/' . str_replace('/', DIRECTORY_SEPARATOR, $image['image_path']);
                if (is_file($file)) {
                    unlink($file);
                }
            }
            $message = 'Image deleted.';
        }
    }
}

$events = db()->query('SELECT id, title FROM events ORDER BY starts_at DESC')->fetchAll();
$albums = db()->query(
    'SELECT ga.*, e.title AS event_title,
            (SELECT COUNT(*) FROM gallery_images gi WHERE gi.album_id = ga.id) AS image_count
     FROM gallery_albums ga
     LEFT JOIN events e ON e.id = ga.event_id
     ORDER BY ga.created_at DESC'
)->fetchAll();
$editAlbum = null;
if (isset($_GET['edit'])) {
    $stmt = db()->prepare('SELECT * FROM gallery_albums WHERE id = ?');
    $stmt->execute([(int) $_GET['edit']]);
    $editAlbum = $stmt->fetch() ?: null;
}
$selectedAlbumId = (int) ($_GET['album'] ?? ($albums[0]['id'] ?? 0));
$albumImages = [];
if ($selectedAlbumId > 0) {
    $stmt = db()->prepare('SELECT * FROM gallery_images WHERE album_id = ? ORDER BY sort_order ASC, id ASC');
    $stmt->execute([$selectedAlbumId]);
    $albumImages = $stmt->fetchAll();
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>UIC Gallery</title>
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
            <a class="active" href="./">Gallery</a>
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
                    <h1>Gallery</h1>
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
                        <p class="eyebrow"><?= $editAlbum ? 'EDIT ALBUM' : 'NEW ALBUM' ?></p>
                        <h2><?= $editAlbum ? 'Update album' : 'Create album' ?></h2>
                    </div>
                    <form method="post" class="designer-form">
                        <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="save_album">
                        <input type="hidden" name="id" value="<?= (int) ($editAlbum['id'] ?? 0) ?>">
                        <label>
                            Album title
                            <input type="text" name="title" value="<?= e($editAlbum['title'] ?? '') ?>" required>
                        </label>
                        <label>
                            Description
                            <textarea name="description" rows="3"><?= e($editAlbum['description'] ?? '') ?></textarea>
                        </label>
                        <div class="form-grid">
                            <label>
                                Linked event
                                <select name="event_id">
                                    <option value="0">No linked event</option>
                                    <?php foreach ($events as $event): ?>
                                        <option value="<?= (int) $event['id'] ?>" <?= (int) ($editAlbum['event_id'] ?? 0) === (int) $event['id'] ? 'selected' : '' ?>>
                                            <?= e($event['title']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>
                                Event date
                                <input type="date" name="event_date" value="<?= e($editAlbum['event_date'] ?? '') ?>">
                            </label>
                            <label>
                                Status
                                <select name="status">
                                    <option value="draft" <?= ($editAlbum['status'] ?? 'draft') === 'draft' ? 'selected' : '' ?>>Draft</option>
                                    <option value="published" <?= ($editAlbum['status'] ?? '') === 'published' ? 'selected' : '' ?>>Published</option>
                                </select>
                            </label>
                        </div>
                        <button class="button" type="submit">Save album</button>
                    </form>

                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>Album</th>
                                    <th>Images</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (!$albums): ?>
                                    <tr><td colspan="4">No albums yet.</td></tr>
                                <?php else: ?>
                                    <?php foreach ($albums as $album): ?>
                                        <tr>
                                            <td><?= e($album['title']) ?></td>
                                            <td><?= (int) $album['image_count'] ?></td>
                                            <td><?= e($album['status']) ?></td>
                                            <td>
                                                <a class="text-button" href="?album=<?= (int) $album['id'] ?>&edit=<?= (int) $album['id'] ?>">Edit</a>
                                                <a class="text-button" href="?album=<?= (int) $album['id'] ?>">View</a>
                                                <form method="post" class="inline-delete">
                                                    <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                                    <input type="hidden" name="action" value="delete_album">
                                                    <input type="hidden" name="id" value="<?= (int) $album['id'] ?>">
                                                    <button type="submit" class="text-button delete-button" onclick="return confirm('Delete this album and its images?')">Delete</button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-heading">
                        <p class="eyebrow">ALBUM CONTENT</p>
                        <h2>Images</h2>
                    </div>
                    <?php if (!$albums): ?>
                        <div class="empty-state">Create an album before uploading images.</div>
                    <?php else: ?>
                        <form method="post" enctype="multipart/form-data" class="designer-form">
                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="action" value="upload_images">
                            <label>
                                Select album
                                <select name="album_id" onchange="window.location='?album=' + this.value">
                                    <?php foreach ($albums as $album): ?>
                                        <option value="<?= (int) $album['id'] ?>" <?= (int) $album['id'] === $selectedAlbumId ? 'selected' : '' ?>>
                                            <?= e($album['title']) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label>
                                Images
                                <input type="hidden" name="album_id" value="<?= $selectedAlbumId ?>">
                                <input type="file" name="images[]" accept="image/jpeg,image/png,image/webp" multiple required>
                            </label>
                            <button class="button" type="submit">Upload images</button>
                        </form>

                        <?php if (!$albumImages): ?>
                            <div class="empty-state">This album has no images.</div>
                        <?php else: ?>
                            <div class="gallery-grid">
                                <?php foreach ($albumImages as $image): ?>
                                    <article class="gallery-item">
                                        <img src="../../<?= e($image['image_path']) ?>" alt="<?= e($image['caption'] ?? '') ?>">
                                        <?php if (!empty($image['caption'])): ?>
                                            <p><?= e($image['caption']) ?></p>
                                        <?php endif; ?>
                                        <form method="post">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">
                                            <input type="hidden" name="action" value="delete_image">
                                            <input type="hidden" name="id" value="<?= (int) $image['id'] ?>">
                                            <button type="submit" class="text-button delete-button" onclick="return confirm('Delete this image?')">Delete</button>
                                        </form>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </section>
            </div>
            <section class="panel">
                <div class="empty-state large">
                    <h2>Gallery management</h2>
                    <p>Album and image management tools will be available in the next implementation stage.</p>
                </div>
            </section>
        </main>
    </div>
</body>
</html>
