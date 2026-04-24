<?php
// admin/gallery.php — จัดการ AI Gallery
require_once __DIR__ . '/../config.php';
$admin = require_login('/login.php');
if (!$admin['is_admin']) { http_response_code(403); exit('Access denied'); }

$db  = db();
$msg = '';
$err = '';

// ── POST: Upload ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_upload'])) {
    csrf_verify();
    $series_id = (int) ($_POST['series_id'] ?? 0) ?: null;
    $caption   = trim($_POST['caption'] ?? '');
    $is_premium= isset($_POST['is_premium']) ? 1 : 0;

    if (empty($_FILES['image']['name']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
        $err = 'กรุณาเลือกไฟล์';
    } else {
        $f   = $_FILES['image'];
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg','jpeg','png','webp'])) $err = 'รองรับเฉพาะ JPG/PNG/WebP';
        elseif ($f['size'] > 10*1024*1024) $err = 'ไฟล์ไม่เกิน 10MB';
        else {
            if (!is_dir(GALLERY_DIR)) mkdir(GALLERY_DIR, 0755, true);
            $fname = 'art_' . time() . '_' . mt_rand(100,999) . '.' . $ext;
            if (move_uploaded_file($f['tmp_name'], GALLERY_DIR . $fname)) {
                $db->prepare('INSERT INTO gallery_images (series_id, file_path, caption, is_premium) VALUES (?,?,?,?)')
                   ->execute([$series_id, $fname, $caption ?: null, $is_premium]);
                $msg = '✅ อัปโหลดรูปเรียบร้อย';
            } else { $err = 'อัปโหลดไฟล์ไม่สำเร็จ'; }
        }
    }
}

// ── POST: Delete ─────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_delete'])) {
    csrf_verify();
    $img_id = (int) $_POST['img_id'];
    $row = $db->prepare('SELECT file_path FROM gallery_images WHERE id=? LIMIT 1');
    $row->execute([$img_id]);
    $row = $row->fetch();
    if ($row) {
        @unlink(GALLERY_DIR . $row['file_path']);
        $db->prepare('DELETE FROM gallery_images WHERE id=?')->execute([$img_id]);
        $msg = '🗑 ลบรูปแล้ว';
    }
}

// ── Pagination & Filter Setup ────────────────────────────
$filter_series = (int) ($_GET['series_id'] ?? 0);
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 30; // แสดงหน้าละ 30 รูป
$offset = ($page - 1) * $limit;

// นับจำนวนทั้งหมด
$count_sql = 'SELECT COUNT(*) FROM gallery_images';
$count_params = [];
if ($filter_series) {
    $count_sql .= ' WHERE series_id=?';
    $count_params[] = $filter_series;
}
$total_items = $db->prepare($count_sql);
$total_items->execute($count_params);
$total_items = $total_items->fetchColumn();
$total_pages = ceil($total_items / $limit);

// ดึงข้อมูลตามหน้า
$g_sql = 'SELECT gi.*, s.title AS series_title FROM gallery_images gi
          LEFT JOIN series s ON s.id=gi.series_id';
$g_params = [];
if ($filter_series) {
    $g_sql .= ' WHERE gi.series_id=?';
    $g_params[] = $filter_series;
}
$g_sql .= ' ORDER BY gi.created_at DESC LIMIT ' . $limit . ' OFFSET ' . $offset;
$images = $db->prepare($g_sql);
$images->execute($g_params);
$images = $images->fetchAll();

$all_series = $db->query('SELECT id, title FROM series ORDER BY title')->fetchAll();

$page_title = 'Admin — AI Gallery';
require_once __DIR__ . '/../includes/header.php';
?>
<main>
<div class="container" style="padding-top:2rem;padding-bottom:4rem;">
  <div class="flex" style="justify-content:space-between;align-items:center;margin-bottom:1.5rem;flex-wrap:wrap;gap:1rem;">
    <h1>🎨 จัดการ AI Gallery</h1>
    <a href="<?= SITE_URL ?>/admin/ad_index.php" class="btn btn--secondary btn--sm">← Dashboard</a>
  </div>

  <?php if ($msg): ?><div class="alert alert--success"><?= e($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert alert--error"><?= e($err) ?></div><?php endif; ?>

  <!-- Upload Form (Collapsible) -->
  <details class="card mb-3" <?= isset($_GET['add']) ? 'open' : '' ?>>
    <summary class="card__body" style="cursor:pointer; font-weight:bold;">
      ➕ อัปโหลดรูปใหม่ (คลิกเพื่อเปิด)
    </summary>
    <div class="card__body" style="border-top: 1px solid var(--clr-border);">
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action_upload" value="1">
        <div class="grid grid--2" style="gap:1rem;">
          <div class="form-group">
            <label class="form-label">ไฟล์รูป (JPG/PNG/WebP ≤ 10MB)</label>
            <input class="form-control" type="file" name="image" accept=".jpg,.jpeg,.png,.webp" required>
          </div>
          <div class="form-group">
            <label class="form-label">ผูกกับ Series (optional)</label>
            <select class="form-control" name="series_id">
              <option value="">-- ไม่ผูก --</option>
              <?php foreach ($all_series as $s): ?>
                <option value="<?= $s['id'] ?>" <?= $filter_series == $s['id'] ? 'selected' : '' ?>><?= e($s['title']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group" style="grid-column:1/-1;">
            <label class="form-label">Caption</label>
            <input class="form-control" type="text" name="caption" placeholder="คำอธิบายภาพ">
          </div>
          <div class="form-group" style="display:flex;align-items:center;gap:.5rem;">
            <input type="checkbox" id="gal_premium" name="is_premium" value="1" checked>
            <label for="gal_premium">Premium only (เฉพาะสมาชิกที่ปลดล็อก)</label>
          </div>
        </div>
        <button class="btn btn--primary" type="submit">⬆️ อัปโหลด</button>
      </form>
    </div>
  </details>

  <!-- Gallery List Header -->
  <div class="flex" style="justify-content:space-between;align-items:center;margin-bottom:1rem;flex-wrap:wrap;gap:0.5rem;">
    <h2>คลังรูปภาพ (พบ <?= $total_items ?> รูป)</h2>
    <form method="get" class="flex gap-1">
      <select class="form-control" name="series_id" style="width:auto;">
        <option value="">ทุกเรื่อง</option>
        <?php foreach ($all_series as $s): ?>
          <option value="<?= $s['id'] ?>" <?= $filter_series == $s['id'] ? 'selected' : '' ?>><?= e($s['title']) ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn--secondary btn--sm" type="submit">กรอง</button>
    </form>
  </div>
  <div class="grid" style="grid-template-columns:repeat(auto-fill,minmax(180px,1fr));gap:1rem;">
    <?php foreach ($images as $img): ?>
    <div class="card" style="overflow:hidden;">
      <img src="<?= SITE_URL ?>/uploads/gallery/<?= e($img['file_path']) ?>"
           alt="<?= e($img['caption'] ?? '') ?>"
           style="width:100%;aspect-ratio:1;object-fit:cover;">
      <div class="card__body" style="padding:.75rem;">
        <p class="text-sm"><?= e($img['caption'] ?? '(ไม่มี caption)') ?></p>
        <p class="text-muted" style="font-size:.75rem;"><?= e($img['series_title'] ?? 'ไม่ผูก') ?> · <?= $img['is_premium'] ? '🔒' : '🔓' ?></p>
        <form method="post" style="margin-top:.5rem;" onsubmit="return confirm('ลบรูปนี้?')">
          <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
          <input type="hidden" name="action_delete" value="1">
          <input type="hidden" name="img_id" value="<?= $img['id'] ?>">
          <button class="btn btn--danger btn--sm btn--full" type="submit">🗑 ลบ</button>
        </form>
      </div>
    </div>
    <?php endforeach; ?>
  </div>

  <!-- ── Pagination UI ── -->
  <?php if ($total_pages > 1): ?>
  <div class="flex" style="justify-content:center; gap:.5rem; margin-top:1.5rem; flex-wrap:wrap;">
    <?php 
    $range = 2;
    for($i=1; $i<=$total_pages; $i++): 
      if ($i == 1 || $i == $total_pages || ($i >= $page - $range && $i <= $page + $range)):
    ?>
      <a href="?page=<?= $i ?>&series_id=<?= $filter_series ?>" 
         class="btn <?= $i==$page ? 'btn--primary' : 'btn--ghost' ?> btn--sm">
        <?= $i ?>
      </a>
    <?php elseif ($i == $page - $range - 1 || $i == $page + $range + 1): ?>
      <span class="text-muted">...</span>
    <?php endif; endfor; ?>
  </div>
  <?php endif; ?>
</div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
