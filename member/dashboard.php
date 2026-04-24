<?php
// member/dashboard.php — หน้า Profile สมาชิก (Premium Master Dashboard)
require_once __DIR__ . '/../config.php';
$member = require_login('/login.php');

$tier_label = get_tier_label($member);
$badge_type = ($member['is_admin']) ? 'admin' : $member['tier'];

// Progress คำนวณ
$days_left  = null;
$pct        = 0;
if ($member['tier_expires_at']) {
    $expire    = strtotime($member['tier_expires_at']);
    $days_left = max(0, (int) ceil(($expire - time()) / 86400));
    // ไม่รู้วันเริ่ม ใช้ 30 วันเป็น baseline
    $pct = min(100, (int) ($days_left / 30 * 100));
}

// Payment history (เบา: 10 rows พอ)
$payments = db()->prepare('
    SELECT 
        p.amount, p.payment_type, p.bundle_id, p.status, p.note, p.submitted_at,
        sp.days AS plan_days,
        cp.coins_granted AS coins_granted
    FROM payments p
    LEFT JOIN subscription_plans sp ON p.plan_days = sp.days
    LEFT JOIN coin_packages cp ON p.coins_granted = cp.coins_granted
    WHERE p.member_id = ? 
    ORDER BY p.submitted_at DESC 
    LIMIT 10
');
$payments->execute([$member['id']]);
$payments = $payments->fetchAll();

// Fetch YouTube Group
$yt_group = null;
if (!empty($member['yt_group_id'])) {
    $stmt_g = db()->prepare('SELECT name FROM youtube_groups WHERE id = ?');
    $stmt_g->execute([$member['yt_group_id']]);
    $yt_group = $stmt_g->fetchColumn();
}

// 5 เรื่องล่าสุดที่อ่าน
$recent_reads = db()->prepare(
    'SELECT e.id, e.title, e.episode_number, s.title AS series_title, s.slug AS series_slug, s.cover_image
     FROM watch_progress wp
     JOIN episodes e ON e.id = wp.episode_id
     JOIN series s   ON s.id = e.series_id
     WHERE wp.member_id = ? ORDER BY wp.watched_at DESC LIMIT 5'
);
$recent_reads->execute([$member['id']]);
$recent_reads = $recent_reads->fetchAll();

$page_title = 'แดชบอร์ดสมาชิก';
require_once __DIR__ . '/../includes/header.php';

// Smart Notification: เช็ค expiry
$notif = null;
if ($member['tier'] !== 'free' && $member['tier_expires_at']) {
    $days_left_notif = (int)ceil((strtotime($member['tier_expires_at']) - time()) / 86400);
    if ($days_left_notif <= 0) {
        $notif = ['type'=>'danger', 'msg'=>'❌ บัตรผ่านของคุณ<strong>หมดอายุแล้ว</strong> — ต่ออายุเพื่อดูวิดีโอต่อได้เลยครับ'];
    } elseif ($days_left_notif <= 3) {
        $notif = ['type'=>'danger', 'msg'=>"⚠️ บัตรผ่านของคุณจะ<strong>หมดอายุในอีก {$days_left_notif} วัน</strong> (".date('d/m/Y',strtotime($member['tier_expires_at'])).') — ต่ออายุก่อนหมดนะครับ'];
    } elseif ($days_left_notif <= 7) {
        $notif = ['type'=>'warn', 'msg'=>"🕐 บัตรผ่านของคุณจะหมดอายุในอีก <strong>{$days_left_notif} วัน</strong> (".date('d/m/Y',strtotime($member['tier_expires_at'])).')'];
    }
}
?>
<style>
/* --- Dashboard Specific Premium CSS --- */
.dashboard-container {
  max-width: 1100px;
  margin: 0 auto;
  padding: 2rem 1.5rem 4rem;
}
.welcome-header {
  margin-bottom: 2rem;
  padding-bottom: 1rem;
  border-bottom: 1px solid var(--clr-border);
}
.welcome-header h1 {
  font-size: 2.2rem;
  margin-bottom: 0.5rem;
  display: flex;
  align-items: center;
  gap: 0.75rem;
}
.dash-grid {
  display: grid;
  grid-template-columns: 1.5fr 1fr;
  gap: 2rem;
  margin-bottom: 3rem;
}
@media (max-width: 850px) {
  .dash-grid { grid-template-columns: 1fr; }
}

.dash-card {
  background: var(--clr-surface);
  border-radius: 20px;
  border: 1px solid var(--clr-border);
  padding: 2.5rem 2rem;
  box-shadow: 0 4px 15px rgba(0,0,0,0.03);
  position: relative;
  overflow: hidden;
}
.dash-card--premium {
  background: linear-gradient(145deg, var(--clr-surface), rgba(201,151,58,0.05));
  border-color: rgba(201,151,58,0.3);
}
.dash-card h2 {
  font-size: 1.1rem;
  color: var(--clr-muted);
  text-transform: uppercase;
  letter-spacing: 1px;
  margin-bottom: 1.5rem;
}

.tier-display {
  font-size: 1.8rem;
  font-weight: 700;
  color: var(--clr-accent);
  display: block;
  margin-bottom: 1.5rem;
}

/* Progress Bar */
.dash-progress-wrap {
  margin-bottom: 1.5rem;
}
.dash-progress-bg {
  background: var(--clr-border);
  height: 8px;
  border-radius: 4px;
  overflow: hidden;
}
.dash-progress-fill {
  background: linear-gradient(90deg, var(--clr-accent), var(--clr-gold));
  height: 100%;
  border-radius: 4px;
  transition: width 1s ease-out;
}

/* History Table */
.history-wrap {
  background: var(--clr-surface);
  border-radius: 16px;
  border: 1px solid var(--clr-border);
  overflow: hidden;
  box-shadow: 0 2px 10px rgba(0,0,0,0.02);
}
.history-wrap table {
  width: 100%;
  border-collapse: collapse;
}
.history-wrap th {
  background: var(--clr-surface2);
  text-align: left;
  padding: 1rem 1.5rem;
  font-weight: 600;
  color: var(--clr-muted);
  font-size: 0.9rem;
}
.history-wrap td {
  padding: 1rem 1.5rem;
  border-bottom: 1px solid var(--clr-border);
  font-size: 0.95rem;
}
.history-wrap tr:last-child td {
  border-bottom: none;
}

.status-badge {
  display: inline-block;
  padding: 0.25rem 0.75rem;
  border-radius: 20px;
  font-size: 0.8rem;
  font-weight: 600;
}
.status-badge.pending { background: #fff3cd; color: #856404; }
.status-badge.approved { background: #d4edda; color: #155724; }
.status-badge.rejected { background: #f8d7da; color: #721c24; }
.custom-scrollbar::-webkit-scrollbar { width: 5px; }
.custom-scrollbar::-webkit-scrollbar-track { background: transparent; }
.custom-scrollbar::-webkit-scrollbar-thumb { background: var(--clr-border); border-radius: 10px; }
</style>

<main>
<div class="dashboard-container">

  <?php if ($notif): ?>
  <div style="
    background:<?= $notif['type']==='danger'?'rgba(220,53,69,.08)':'rgba(245,158,11,.08)' ?>;
    border:1px solid <?= $notif['type']==='danger'?'rgba(220,53,69,.4)':'rgba(245,158,11,.4)' ?>;
    border-radius:var(--r-sm); padding:1rem 1.5rem; margin-bottom:1.5rem;
    display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:1rem;">
    <span style="color:<?= $notif['type']==='danger'?'#7f1d1d':'#92400e' ?>; font-size:.95rem;">
      <?= $notif['msg'] ?>
    </span>
    <a href="<?= SITE_URL ?>/payment.php" class="btn btn--primary btn--sm" style="white-space:nowrap;">
      💳 ต่ออายุสมาชิกเลย
    </a>
  </div>
  <?php endif; ?>

  <header class="welcome-header">
    <h1>👤 สวัสดี, <?= e($member['display_name']) ?></h1>
    <p class="text-muted">ยินดีต้อนรับสู่หอสมุดแห่งสำนัก NameIsNovel</p>
  </header>

  <div class="dash-grid">
    <!-- 1. Status Card -->
    <div class="dash-card dash-card--premium">
      <h2>สถานะการฝึกฝน</h2>
      <span class="tier-display"><?= e($tier_label) ?></span>
      
      <?php if ($member['tier_expires_at'] && $days_left !== null): ?>
        <div class="dash-progress-wrap">
          <p class="text-sm mb-1" style="display:flex; justify-content:space-between;">
            <span>อายุบัตรผ่านวิดีโอ</span>
            <strong class="<?= $days_left <= 7 ? 'text-accent' : '' ?>">เหลือ <?= $days_left ?> วัน</strong>
          </p>
          <div class="dash-progress-bg">
            <div class="dash-progress-fill" style="width:<?= $pct ?>%;"></div>
          </div>
        </div>
      <?php elseif ($member['is_admin']): ?>
        <p class="text-muted text-sm mb-3">ยินดีต้อนรับท่านเจ้าสำนัก — ดูแลกิจการได้ที่หน้า Admin</p>
      <?php elseif ($member['tier'] === 'free'): ?>
        <p class="text-muted text-sm mb-3" style="font-size:1rem;">สิทธิ์ปัจจุบัน: <strong style="color:var(--clr-text);">ศิษย์สายนอก</strong><br>อ่านนิยายฟรี + ใช้เหรียญปลดล็อกได้</p>
      <?php endif; ?>

      <div style="display:flex; gap:1rem; margin-top:2rem;">
        <a href="<?= SITE_URL ?>/pricing.php?tab=pass" class="btn btn--primary" style="flex:1;">
          <?= $member['tier'] === 'free' ? '🎫 ซื้อบัตรผ่านวิดีโอ' : '⌛ ต่ออายุบัตรผ่าน' ?>
        </a>
        <a href="<?= SITE_URL ?>/pricing.php?tab=coins" class="btn btn--secondary" style="flex:1;">
          🪙 เติมเหรียญอ่านนิยาย
        </a>
      </div>
      
      <?php if ($yt_group): ?>
        <div style="background: rgba(212,168,67,0.1); border-left: 4px solid var(--clr-gold); padding: 1rem; margin-top: 2rem; border-radius: var(--r-sm);">
          <p class="text-sm" style="margin:0; font-weight:700; color:var(--clr-gold);">YouTube Group: <?= e($yt_group) ?></p>
          <?php if ($member['yt_sync_status'] === 'pending'): ?>
            <span class="text-xs text-muted">⏳ กำลังดำเนินการสอดประสานสิทธิ์ (ภายใน 24 ชม.)</span>
          <?php else: ?>
            <span class="text-xs" style="color:var(--clr-jade);">✅ เชื่อมต่อสิทธิ์เข้ากลุ่มลับเรียบร้อยแล้ว</span>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

    <!-- 2. Resume Reading (5 ล่าสุด) -->
    <div class="dash-card">
      <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:1.5rem;">
        <h2 style="margin:0;">วิถีที่ท่านกำลังดำเนิน</h2>
        <span class="text-muted text-sm"><?= count($recent_reads) ?> เรื่อง</span>
      </div>

      <?php if ($recent_reads): ?>
        <div style="display:flex; flex-direction:column; gap:1.25rem; max-height:450px; overflow-y:auto; padding-right:0.5rem;" class="custom-scrollbar">
          <?php foreach ($recent_reads as $read): ?>
            <div style="display:flex; gap:1rem; align-items:center; background:var(--clr-bg-alt); padding:.75rem; border-radius:var(--r-md); border:1px solid transparent; transition:var(--transition);" onmouseover="this.style.borderColor='var(--clr-accent)'" onmouseout="this.style.borderColor='transparent'">
              <div style="flex:0 0 50px;">
                <?php if ($read['cover_image']): ?>
                  <img src="<?= SITE_URL ?>/uploads/covers/<?= e($read['cover_image']) ?>" style="width:100%; aspect-ratio:2/3; object-fit:cover; border-radius:4px; box-shadow:var(--shadow-sm);">
                <?php else: ?>
                  <div style="width:100%; aspect-ratio:2/3; background:#2d1810; border-radius:4px; display:flex; align-items:center; justify-content:center; font-size:1.2rem;">📖</div>
                <?php endif; ?>
              </div>
              <div style="flex:1; overflow:hidden;">
                <p style="font-weight:700; font-size:.95rem; margin-bottom:2px; color:var(--clr-text); white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                  <?= e($read['series_title']) ?>
                </p>
                <p class="text-muted text-xs" style="margin:0;">
                  อ่านถึงตอนที่ <?= $read['episode_number'] ?>: <?= e($read['title']) ?>
                </p>
              </div>
              <div style="flex:0 0 auto;">
                <a href="<?= SITE_URL ?>/episode.php?id=<?= $read['id'] ?>" class="btn btn--primary btn--sm" style="padding:0.4rem 0.8rem; font-size:0.8rem;">อ่านต่อ</a>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php else: ?>
        <div style="text-align:center; padding:3rem 0; background:var(--clr-bg-alt); border-radius:var(--r-md); border:1px dashed var(--clr-border);">
          <div style="font-size:3rem; margin-bottom:1rem; opacity:0.3;">📜</div>
          <p class="text-muted mb-3" style="font-style:italic;">ท่านยังไม่ได้เริ่มต้นการเดินทางในคัมภีร์เรื่องใด...</p>
          <a href="<?= SITE_URL ?>/#series" class="btn btn--ghost btn--sm">ไปหานิยายอ่านกันเลย →</a>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- 3. Payment History -->
  <h2 class="mb-2" style="font-size:1.5rem;">ประวัติการแจ้งโอนเงิน</h2>
  <?php if ($payments): ?>
    <div class="history-wrap">
      <table>
        <thead>
          <tr>
            <th>วันที่ส่งแจ้งโอน</th>
            <th>ประเภท/แพ็กเกจ</th>
            <th>ยอดเงิน</th>
            <th>สถานะ</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($payments as $p): ?>
          <tr>
            <td><strong style="color:var(--clr-text);"><?= date('d/m/Y', strtotime($p['submitted_at'])) ?></strong> <span class="text-muted text-sm"><?= date('H:i', strtotime($p['submitted_at'])) ?></span></td>
            <td>
              <?php if ($p['payment_type'] === 'tier_upgrade'): ?>
                <span style="color:var(--clr-accent); font-weight:600;">🎫 บัตรผ่านวิดีโอ</span> (<?= $p['plan_days'] ?> วัน)
              <?php elseif ($p['payment_type'] === 'coin_topup'): ?>
                <span style="color:var(--clr-gold); font-weight:600;">🪙 เติมเหรียญ</span> (+<?= number_format($p['coins_granted']) ?>)
              <?php elseif ($p['payment_type'] === 'series_bundle'): ?>
                <span style="color:#8b5e3c; font-weight:600;">📦 คัมภีร์เหมาจบ</span>
              <?php else: ?>
                <?= e($p['payment_type']) ?>
              <?php endif; ?>
            </td>
            <td style="font-weight:700;"><?= number_format($p['amount'], 0) ?> ฿</td>
            <td>
              <span class="status-badge <?= e($p['status']) ?>">
                <?= ['pending'=>'⏳ รอตรวจสอบ', 'approved'=>'✅ อนุมัติแล้ว', 'rejected'=>'❌ ถูกปฏิเสธ'][$p['status']] ?? $p['status'] ?>
              </span>
              <?php if ($p['status'] === 'rejected' && $p['note']): ?>
                <div style="color:var(--clr-danger); font-size:0.8rem; margin-top:0.4rem; background:#fef0f0; padding:0.3rem 0.5rem; border-radius:4px;">
                  เหตุผล: <?= e($p['note']) ?>
                </div>
              <?php endif; ?>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php else: ?>
    <div class="history-wrap" style="padding:3rem; text-align:center;">
      <p class="text-muted">ยังไม่มีประวัติการแจ้งโอนเงิน</p>
    </div>
  <?php endif; ?>

</div>
</main>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
