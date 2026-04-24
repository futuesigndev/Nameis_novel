<?php
// includes/header.php
// รับ: $page_title (string), $meta_desc (string|optional)
require_once __DIR__ . '/../config.php';
$member    = current_member();
$meta_desc = $meta_desc ?? 'NameIsNovel — อ่านและฟังนิยายพร้อมกัน คุณภาพระดับสายใน';

// Tier display (ดึงชื่อเรียกจากอาคมที่วางไว้ใน config.php)
$tier_label = $member ? get_tier_label($member) : null;
$badge_type = ($member && $member['is_admin']) ? 'admin' : ($member['tier'] ?? 'free');

// Countdown days
$days_left = null;
if ($member && $member['tier_expires_at']) {
    $days_left = (int) ceil((strtotime($member['tier_expires_at']) - time()) / 86400);
}
?>
<!DOCTYPE html>
<html lang="th" data-theme="light">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($page_title ?? SITE_NAME) ?> | <?= e(SITE_NAME) ?></title>
  <meta name="description" content="<?= e($meta_desc) ?>">
  <meta property="og:title"       content="<?= e($page_title ?? SITE_NAME) ?>">
  <meta property="og:description" content="<?= e($meta_desc) ?>">
  <meta property="og:site_name"   content="<?= e(SITE_NAME) ?>">
  <link rel="stylesheet" href="<?= SITE_URL ?>/assets/css/main.css?v=<?= time() ?>">
  <!-- Dark mode ก่อน render เพื่อกัน flash -->
  <script>
    (function(){var t=localStorage.getItem('nin_theme')||'light';document.documentElement.setAttribute('data-theme',t);})();
  </script>
</head>
<body>

<nav class="navbar">
  <div class="container navbar__inner">
    <a href="<?= SITE_URL ?>/" class="navbar__brand">Name<span>Is</span>Novel</a>

    <ul class="navbar__nav">
      <li><a href="<?= SITE_URL ?>/" <?= (($_SERVER['PHP_SELF'] ?? '') === '/index.php') ? 'class="active"' : '' ?>>หน้าแรก</a></li>
      <li><a href="<?= SITE_URL ?>/series.php">นิยาย</a></li>
      <?php if ($member && $member['tier'] !== 'free'): ?>
        <li><a href="<?= SITE_URL ?>/member/gallery.php">Gallery</a></li>
      <?php endif; ?>
      <li><a href="<?= SITE_URL ?>/watch.php" <?= str_contains($_SERVER['PHP_SELF']??'','watch')? 'class="active"':'' ?>>🎬 ดูวิดีโอ</a></li>

      <?php if ($member && $member['is_admin']): ?>
        <li><a href="<?= SITE_URL ?>/admin/ad_index.php" style="color:var(--clr-gold);">⚙️ Admin</a></li>
      <?php endif; ?>
    </ul>

    <div class="navbar__actions">
      <?php if ($member): ?>
        <?php if ($days_left !== null): ?>
          <span class="countdown <?= $days_left <= 7 ? 'expiring' : '' ?>" style="font-size:0.8rem; font-weight:700;">
            🕐 <?= $days_left ?> วัน
          </span>
        <?php endif; ?>
        <a href="<?= SITE_URL ?>/member/dashboard.php" class="tier-badge tier-badge--<?= e($badge_type) ?>">
          <?= e($tier_label) ?>
        </a>
        <a href="<?= SITE_URL ?>/logout.php" class="btn btn--secondary btn--sm">ออกจากระบบ</a>
      <?php else: ?>
        <a href="<?= SITE_URL ?>/login.php" class="btn btn--ghost btn--sm">เข้าสู่ระบบ</a>
        <a href="<?= SITE_URL ?>/login.php?tab=register" class="btn btn--primary btn--sm">สมัครสมาชิก</a>
      <?php endif; ?>
      <button class="btn btn--secondary btn--sm" id="btn-theme-toggle" style="padding:0.4rem;">🌙</button>
    </div>
  </div>
</nav>
