<?php
// member/gallery.php — AI Gallery (Premium + VIP only)
require_once __DIR__ . '/../config.php';
$member = require_login('/login.php');

$page_title = 'AI Gallery';
$meta_desc  = 'รวมภาพ AI Art สุดสวยจาก NameIsNovel สำหรับสมาชิก Premium';

// ดึงรูป (free members เห็นชื่อแต่ไม่เห็นรูปเต็ม)
$images = db()->query(
    'SELECT gi.*, s.title AS series_title FROM gallery_images gi
     LEFT JOIN series s ON s.id = gi.series_id ORDER BY gi.created_at DESC'
)->fetchAll();

$can_see = in_array($member['tier'], ['premium', 'vip']);

require_once __DIR__ . '/../includes/header.php';
?>
<main>
<div class="container" style="padding-top:2rem;padding-bottom:4rem;">
  <div class="section-title">
    <h1>🎨 AI Gallery</h1>
    <p class="text-muted">ภาพประกอบนิยายที่สร้างด้วย AI — ดาวน์โหลดทำวอลเปเปอร์มือถือได้เลย</p>
  </div>

  <?php if (!$can_see): ?>
    <div class="alert alert--info">
      🔒 Gallery เปิดสำหรับ <strong>ศิษย์สายใน</strong> ขึ้นไป
      — <a href="<?= SITE_URL ?>/pricing.php">อัปเกรดเลย</a>
    </div>
  <?php endif; ?>

  <div class="grid" style="grid-template-columns:repeat(auto-fill,minmax(220px,1fr));gap:1rem;">
    <?php foreach ($images as $img): ?>
    <div class="card" style="overflow:hidden;">
      <?php if ($can_see): ?>
        <a href="<?= SITE_URL ?>/uploads/gallery/<?= e($img['file_path']) ?>" download>
          <img src="<?= SITE_URL ?>/uploads/gallery/<?= e($img['file_path']) ?>"
               alt="<?= e($img['caption'] ?? 'AI Art') ?>"
               style="width:100%;aspect-ratio:1;object-fit:cover;">
        </a>
        <div class="card__body">
          <?php if ($img['caption']): ?><p class="text-sm"><?= e($img['caption']) ?></p><?php endif; ?>
          <?php if ($img['series_title']): ?><p class="text-muted text-sm"><?= e($img['series_title']) ?></p><?php endif; ?>
          <a href="<?= SITE_URL ?>/uploads/gallery/<?= e($img['file_path']) ?>"
             download class="btn btn--ghost btn--sm btn--full mt-1">⬇ ดาวน์โหลด</a>
        </div>
      <?php else: ?>
        <div style="aspect-ratio:1;background:var(--clr-surface2);display:flex;align-items:center;justify-content:center;font-size:2rem;filter:blur(8px);">🖼</div>
        <div class="card__body text-center">
          <p class="text-muted text-sm">🔒 <?= e($img['caption'] ?? 'ภาพพิเศษ') ?></p>
        </div>
      <?php endif; ?>
    </div>
    <?php endforeach; ?>
  </div>

  <?php if (empty($images)): ?>
    <p class="text-muted text-center">ยังไม่มีภาพ — เร็วๆ นี้!</p>
  <?php endif; ?>
</div>
</main>
<?php require_once __DIR__ . '/../includes/header.php'; ?>
