<?php
// api/progress.php — บันทึก/ดึง Watch Progress
require_once __DIR__ . '/../config.php';

header('Content-Type: application/json');
$member = current_member();

if (!$member) {
    echo json_encode(['ok' => false, 'error' => 'not_logged_in']);
    exit;
}

$method = $_SERVER['REQUEST_METHOD'];

// ── GET: ดึง last episode ──────────────────────────────
if ($method === 'GET') {
    $stmt = db()->prepare(
        'SELECT e.id, e.episode_number, e.title, s.slug AS series_slug, s.title AS series_title
         FROM watch_progress wp
         JOIN episodes e ON e.id = wp.episode_id
         JOIN series   s ON s.id = e.series_id
         WHERE wp.member_id = ?
         ORDER BY wp.watched_at DESC LIMIT 1'
    );
    $stmt->execute([$member['id']]);
    $row = $stmt->fetch();
    echo json_encode(['ok' => true, 'last' => $row ?: null]);
    exit;
}

// ── POST: บันทึก progress ─────────────────────────────
if ($method === 'POST') {
    $ep_id = (int) ($_POST['episode_id'] ?? 0);
    if (!$ep_id) {
        echo json_encode(['ok' => false, 'error' => 'missing episode_id']);
        exit;
    }
    // Verify episode exists (1 query)
    $exists = db()->prepare('SELECT id FROM episodes WHERE id=? LIMIT 1');
    $exists->execute([$ep_id]);
    if (!$exists->fetch()) {
        echo json_encode(['ok' => false, 'error' => 'invalid episode']);
        exit;
    }
    // INSERT or UPDATE timestamp
    db()->prepare(
        'INSERT INTO watch_progress (member_id, episode_id) VALUES (?,?)
         ON DUPLICATE KEY UPDATE watched_at = NOW()'
    )->execute([$member['id'], $ep_id]);

    echo json_encode(['ok' => true]);
    exit;
}

echo json_encode(['ok' => false, 'error' => 'method_not_allowed']);
