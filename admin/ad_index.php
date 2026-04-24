<?php
// admin/index.php — Admin Dashboard + Stats (Premium Edition)
require_once __DIR__ . '/../config.php';
$admin = require_login('/login.php');
if (!$admin['is_admin']) { http_response_code(403); exit('Access denied'); }

$db = db();

// Stats — queries เบาๆ
$total_members  = $db->query('SELECT COUNT(*) FROM members WHERE is_admin=0')->fetchColumn();
$active_premium = $db->query("SELECT COUNT(*) FROM members WHERE tier IN ('premium','vip') AND (tier_expires_at IS NULL OR tier_expires_at > NOW())")->fetchColumn();
$pending_slips  = $db->query("SELECT COUNT(*) FROM payments WHERE status='pending'")->fetchColumn();
$total_series   = $db->query('SELECT COUNT(*) FROM series WHERE content_type="novel"')->fetchColumn();
$total_v_series = $db->query('SELECT COUNT(*) FROM series WHERE content_type="video"')->fetchColumn();
$total_v_clips  = $db->query('SELECT COUNT(*) FROM video_clips')->fetchColumn();
$pending_yt_sync = $db->query("SELECT COUNT(*) FROM members WHERE yt_sync_status='pending' AND yt_group_id IS NOT NULL")->fetchColumn();

// Top series by watch count
$top_series = $db->query(
    'SELECT s.title, COUNT(wp.id) AS cnt
     FROM watch_progress wp JOIN episodes e ON e.id=wp.episode_id JOIN series s ON s.id=e.series_id
     GROUP BY s.id ORDER BY cnt DESC LIMIT 5'
)->fetchAll();

$page_title = 'Admin Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<style>
/* --- Admin Dashboard Specific CSS --- */
.admin-container {
  max-width: 1200px;
  margin: 0 auto;
  padding: 2rem 1.5rem 4rem;
}
.admin-header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 2rem;
  padding-bottom: 1rem;
  border-bottom: 1px solid var(--clr-border);
}
.admin-header h1 {
  font-size: 2rem;
  color: var(--clr-text);
  display: flex;
  align-items: center;
  gap: 0.5rem;
}

/* Stats Grid */
.admin-stats-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(220px, 1fr));
  gap: 1.5rem;
  margin-bottom: 2rem;
}
.admin-stat-card {
  background: var(--clr-surface);
  border: 1px solid var(--clr-border);
  border-radius: var(--r-md);
  padding: 1.5rem;
  display: flex;
  flex-direction: column;
  align-items: center;
  justify-content: center;
  box-shadow: 0 4px 15px rgba(0,0,0,0.03);
  transition: transform 0.2s;
}
.admin-stat-card:hover {
  transform: translateY(-3px);
  border-color: var(--clr-accent);
}
.admin-stat-num {
  font-size: 2.5rem;
  font-weight: 700;
  color: var(--clr-text);
  line-height: 1;
  margin-bottom: 0.5rem;
}
.admin-stat-label {
  font-size: 0.95rem;
  color: var(--clr-muted);
  font-weight: 600;
}

/* Warning Stat */
.stat-warning .admin-stat-num { color: #e67e22; }
.stat-warning { border-color: rgba(230, 126, 34, 0.3); background: rgba(230, 126, 34, 0.05); }

/* Quick Links */
.admin-links {
  display: flex;
  flex-wrap: wrap;
  gap: 1rem;
  margin-bottom: 3rem;
  background: var(--clr-surface2);
  padding: 1.5rem;
  border-radius: var(--r-md);
  border: 1px solid var(--clr-border);
}
.admin-links .btn {
  flex: 1;
  min-width: 180px;
  text-align: center;
}

/* Table */
.admin-table-wrap {
  background: var(--clr-surface);
  border-radius: var(--r-md);
  border: 1px solid var(--clr-border);
  overflow: hidden;
  box-shadow: 0 4px 15px rgba(0,0,0,0.02);
}
.admin-table-wrap table {
  width: 100%;
  border-collapse: collapse;
}
.admin-table-wrap th {
  background: rgba(0,0,0,0.03);
  text-align: left;
  padding: 1.2rem 1.5rem;
  font-weight: 600;
  color: var(--clr-muted);
  border-bottom: 1px solid var(--clr-border);
}
.admin-table-wrap td {
  padding: 1.2rem 1.5rem;
  border-bottom: 1px solid var(--clr-border);
  color: var(--clr-text);
}
.admin-table-wrap tr:last-child td { border-bottom: none; }
.admin-table-wrap tbody tr:hover { background: rgba(0,0,0,0.01); }

/* Alerts */
.admin-alert {
  background: #fff8e1;
  border: 1px solid #ffe082;
  border-left: 5px solid #ffb300;
  padding: 1.2rem 1.5rem;
  border-radius: var(--r-sm);
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin-bottom: 2rem;
}
@media (max-width: 768px) {
  .admin-alert { flex-direction: column; gap: 1rem; align-items: flex-start; }
}
</style>

<main>
<div class="admin-container">
  
  <div class="admin-header">
    <h1>⚙️ แผงควบคุมระบบ (Admin)</h1>
  </div>

  <?php if ($pending_yt_sync > 0): ?>
  <div class="admin-alert">
    <div>
      <span style="font-size:1.2rem; margin-right:0.5rem;">⚠️</span>
      <strong>สิ่งที่ต้องทำ (To-Do):</strong> มี <strong><?= $pending_yt_sync ?></strong> อีเมลใหม่ที่รอคุณก๊อปปี้ไปแอดลงใน YouTube
    </div>
    <a href="<?= SITE_URL ?>/admin/ad_group_mail.php" class="btn btn--primary btn--sm" style="background:#ffb300; color:#000;">จัดการ Group Mail</a>
  </div>
  <?php endif; ?>

  <!-- Stats Grid -->
  <div class="admin-stats-grid">
    <div class="admin-stat-card">
      <div class="admin-stat-num"><?= number_format($total_members) ?></div>
      <div class="admin-stat-label">สมาชิกทั้งหมด</div>
    </div>
    <div class="admin-stat-card">
      <div class="admin-stat-num" style="color:var(--clr-accent);"><?= number_format($active_premium) ?></div>
      <div class="admin-stat-label">Active Premium/VIP</div>
    </div>
    <div class="admin-stat-card <?= $pending_slips > 0 ? 'stat-warning' : '' ?>">
      <div class="admin-stat-num"><?= number_format($pending_slips) ?></div>
      <div class="admin-stat-label">สลิปรอตรวจ</div>
    </div>
    <div class="admin-stat-card">
      <div class="admin-stat-num"><?= number_format($total_series) ?></div>
      <div class="admin-stat-label">คัมภีร์นิยาย (Novel)</div>
    </div>
    <div class="admin-stat-card">
      <div class="admin-stat-num" style="color:#58a6ff;"><?= number_format($total_v_series) ?></div>
      <div class="admin-stat-label">วิดีโอซีรีส์ (Cinema)</div>
    </div>
    <div class="admin-stat-card">
      <div class="admin-stat-num" style="color:#3fb950;"><?= number_format($total_v_clips) ?></div>
      <div class="admin-stat-label">คลิปวิดีโอทั้งหมด</div>
    </div>
  </div>

  <!-- Quick Links -->
  <h2 class="mb-2" style="font-size:1.2rem;">ทางลัดการจัดการ</h2>
  <div class="admin-links">
    <a href="<?= SITE_URL ?>/admin/ad_exec.php" class="btn btn--primary" style="background:linear-gradient(135deg,#1a2332,#0d1117);border:1px solid #30363d;color:#58a6ff;">📈 Executive Dashboard</a>
    <a href="<?= SITE_URL ?>/admin/ad_payments.php" class="btn <?= $pending_slips > 0 ? 'btn--primary' : 'btn--ghost' ?>" style="<?= $pending_slips > 0 ? 'box-shadow:0 4px 15px rgba(201,151,58,0.3);' : '' ?>">
      💰 ตรวจสลิป <?= $pending_slips > 0 ? "($pending_slips)" : '' ?>
    </a>
    <a href="<?= SITE_URL ?>/admin/ad_series.php"   class="btn btn--secondary">📚 จัดการเรื่อง (Novel)</a>
    <a href="<?= SITE_URL ?>/admin/ad_episodes.php" class="btn btn--secondary">📖 จัดการตอนอ่าน</a>
    <a href="<?= SITE_URL ?>/admin/ad_video_clips.php" class="btn" style="background:#161b22; color:#58a6ff; border:1px solid #30363d;">🎬 จัดการวิดีโอ (Cinema)</a>
    <a href="<?= SITE_URL ?>/admin/ad_packages.php" class="btn btn--secondary">💳 ตั้งค่าราคา & แพ็กเกจ</a>
    <a href="<?= SITE_URL ?>/admin/ad_gallery.php"  class="btn btn--secondary">🎨 AI Gallery</a>
    <a href="<?= SITE_URL ?>/admin/ad_group_mail.php" class="btn btn--secondary">✉️ จัดการ Group Mail</a>

  </div>

  <!-- Top Series -->
  <?php if ($top_series): ?>
  <h2 class="mb-2" style="font-size:1.5rem;">🏆 นิยายยอดนิยม (Top Watched)</h2>
  <div class="admin-table-wrap">
    <table>
      <thead>
        <tr>
          <th style="width: 50px;">#</th>
          <th>ชื่อเรื่อง</th>
          <th style="text-align:right;">ยอดเข้าชม (ตอน)</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($top_series as $i => $row): ?>
        <tr>
          <td style="color:var(--clr-muted); font-weight:600;"><?= $i+1 ?></td>
          <td style="font-weight:600; color:var(--clr-text);"><?= e($row['title']) ?></td>
          <td style="text-align:right; color:var(--clr-accent); font-weight:700;"><?= number_format($row['cnt']) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <?php endif; ?>

</div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
