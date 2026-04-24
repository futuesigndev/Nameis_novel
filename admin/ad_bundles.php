<?php
// admin/bundles.php — จัดการ Series Bundle (เหมาจบเรื่อง)
require_once __DIR__ . '/../config.php';
$admin = require_login('/login.php');
if (!$admin['is_admin']) { http_response_code(403); exit('Access denied'); }

$db  = db();
$msg = '';
$err = '';

// ── POST: เพิ่ม Bundle ────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_save'])) {
    csrf_verify();
    $series_id = (int) $_POST['series_id'];
    $label     = trim($_POST['label'] ?? '');
    $ep_from   = max(1, (int) $_POST['ep_from']);
    $ep_to     = (int) $_POST['ep_to'];  // 0 = ทุกตอน
    $price     = (float) $_POST['price'];
    $active    = isset($_POST['is_active']) ? 1 : 0;

    if (!$series_id || !$label || $price <= 0) {
        $err = 'กรุณากรอกข้อมูลให้ครบ';
    } else {
        $db->prepare(
            'INSERT INTO series_bundles (series_id, label, ep_from, ep_to, price, is_active) VALUES (?,?,?,?,?,?)'
        )->execute([$series_id, $label, $ep_from, $ep_to, $price, $active]);
        $msg = '✅ เพิ่ม Bundle เรียบร้อย';
    }
}

// ── POST: Toggle Active ───────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_toggle'])) {
    csrf_verify();
    $bundle_id = (int) $_POST['bundle_id'];
    $db->prepare('UPDATE series_bundles SET is_active = 1 - is_active WHERE id=?')->execute([$bundle_id]);
    $msg = '✅ อัปเดตสถานะแล้ว';
}

// ── POST: Delete ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_delete'])) {
    csrf_verify();
    $bundle_id = (int) $_POST['bundle_id'];
    $db->prepare('DELETE FROM series_bundles WHERE id=?')->execute([$bundle_id]);
    $msg = '🗑 ลบ Bundle แล้ว';
}

// ── Pagination & Filter Setup ────────────────────────────
$filter_series = (int) ($_GET['series_id'] ?? 0);
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 20;
$offset = ($page - 1) * $limit;

// นับจำนวนทั้งหมด
$count_sql = 'SELECT COUNT(*) FROM series_bundles sb';
$count_params = [];
if ($filter_series) {
    $count_sql .= ' WHERE sb.series_id=?';
    $count_params[] = $filter_series;
}
$total_items = $db->prepare($count_sql);
$total_items->execute($count_params);
$total_items = $total_items->fetchColumn();
$total_pages = ceil($total_items / $limit);

// ดึงข้อมูลตามหน้า
$b_sql = 'SELECT sb.*, s.title AS series_title,
                (SELECT COUNT(*) FROM series_bundle_purchases WHERE bundle_id=sb.id) AS buyer_count
         FROM series_bundles sb JOIN series s ON s.id=sb.series_id';
$b_params = [];
if ($filter_series) {
    $b_sql .= ' WHERE sb.series_id=?';
    $b_params[] = $filter_series;
}
$b_sql .= ' ORDER BY s.title, sb.ep_from LIMIT ' . $limit . ' OFFSET ' . $offset;
$bundles = $db->prepare($b_sql);
$bundles->execute($b_params);
$bundles = $bundles->fetchAll();

$all_series = $db->query('SELECT id, title FROM series ORDER BY title')->fetchAll();

$page_title = 'Admin — Series Bundle';
require_once __DIR__ . '/../includes/header.php';
?>
<main>
<div class="container" style="padding-top:2rem;padding-bottom:4rem;">
  <div class="flex" style="justify-content:space-between;align-items:center;margin-bottom:1.5rem;flex-wrap:wrap;gap:1rem;">
    <h1>📦 จัดการแพ็กเหมาจบเรื่อง</h1>
    <a href="<?= SITE_URL ?>/admin/ad_index.php" class="btn btn--secondary btn--sm">← Dashboard</a>
  </div>

  <?php if ($msg): ?><div class="alert alert--success"><?= e($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert alert--error"><?= e($err) ?></div><?php endif; ?>

  <!-- Add Form (Collapsible) -->
  <details class="card mb-3" <?= isset($_GET['add']) ? 'open' : '' ?>>
    <summary class="card__body" style="cursor:pointer; font-weight:bold;">
      ➕ เพิ่ม Bundle ใหม่ (คลิกเพื่อเปิด)
    </summary>
    <div class="card__body" style="border-top: 1px solid var(--clr-border);">
      <form method="post">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action_save" value="1">
        <div class="grid grid--3" style="gap:1rem;">
          <div class="form-group">
            <label class="form-label">นิยาย</label>
            <select class="form-control" name="series_id" required>
              <option value="">-- เลือก --</option>
              <?php foreach ($all_series as $s): ?>
                <option value="<?= $s['id'] ?>" <?= $filter_series == $s['id'] ? 'selected' : '' ?>><?= e($s['title']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group" style="grid-column:span 2;">
            <label class="form-label">ชื่อ Bundle (แสดงหน้าเว็บ)</label>
            <input class="form-control" type="text" name="label" placeholder="เช่น เหมาตอน 1-500" required>
          </div>
          <div class="form-group">
            <label class="form-label">ตอนเริ่ม</label>
            <input class="form-control" type="number" name="ep_from" value="1" min="1">
          </div>
          <div class="form-group">
            <label class="form-label">ตอนสุดท้าย (0 = ทุกตอน)</label>
            <input class="form-control" type="number" name="ep_to" value="0" min="0">
          </div>
          <div class="form-group">
            <label class="form-label">ราคา (บาท)</label>
            <input class="form-control" type="number" name="price" min="1" step="0.01" placeholder="399" required>
          </div>
          <div class="form-group" style="display:flex;align-items:center;gap:.5rem;padding-top:1.5rem;">
            <input type="checkbox" id="bndl_active" name="is_active" value="1" checked>
            <label for="bndl_active">เปิดขายทันที</label>
          </div>
        </div>
        <button class="btn btn--primary" type="submit">➕ เพิ่ม Bundle</button>
      </form>
    </div>
  </details>

  <!-- Bundle List Header -->
  <div class="flex" style="justify-content:space-between;align-items:center;margin-bottom:1rem;flex-wrap:wrap;gap:0.5rem;">
    <h2>รายการแพ็กเกจ (พบ <?= $total_items ?> รายการ)</h2>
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
  <div class="table-wrap">
    <table>
      <thead><tr><th>นิยาย</th><th>ชื่อ Bundle</th><th>ตอน</th><th>ราคา</th><th>ยอดซื้อ</th><th>สถานะ</th><th>Action</th></tr></thead>
      <tbody>
        <?php foreach ($bundles as $b): ?>
        <tr>
          <td><?= e($b['series_title']) ?></td>
          <td><?= e($b['label']) ?></td>
          <td class="text-sm"><?= $b['ep_from'] ?>–<?= $b['ep_to'] ?: 'ทุกตอน' ?></td>
          <td><?= number_format($b['price'], 0) ?> ฿</td>
          <td><?= $b['buyer_count'] ?> คน</td>
          <td>
            <span class="badge <?= $b['is_active'] ? 'badge--approved' : 'badge--pending' ?>">
              <?= $b['is_active'] ? 'เปิด' : 'ปิด' ?>
            </span>
          </td>
          <td class="flex gap-1">
            <form method="post" style="display:inline;">
              <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
              <input type="hidden" name="bundle_id"  value="<?= $b['id'] ?>">
              <button name="action_toggle" value="1" class="btn btn--ghost btn--sm">
                <?= $b['is_active'] ? '⏸ ปิด' : '▶ เปิด' ?>
              </button>
            </form>
            <form method="post" style="display:inline;" onsubmit="return confirm('ลบ Bundle นี้?')">
              <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
              <input type="hidden" name="bundle_id"  value="<?= $b['id'] ?>">
              <button name="action_delete" value="1" class="btn btn--danger btn--sm">🗑</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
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
