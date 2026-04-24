<?php
// admin/ad_exec.php — Executive Dashboard (Business Intelligence)
require_once __DIR__ . '/../config.php';
$admin = require_login('/login.php');
if (!$admin['is_admin']) { http_response_code(403); exit('Access denied'); }

$db = db();

// ── Revenue Stats ──────────────────────────────────────────
$rev_month = $db->query("
    SELECT COALESCE(SUM(amount),0) FROM payments
    WHERE status='approved' AND MONTH(reviewed_at)=MONTH(NOW()) AND YEAR(reviewed_at)=YEAR(NOW())
")->fetchColumn();

$rev_total = $db->query("SELECT COALESCE(SUM(amount),0) FROM payments WHERE status='approved'")->fetchColumn();

$rev_last_month = $db->query("
    SELECT COALESCE(SUM(amount),0) FROM payments
    WHERE status='approved'
    AND MONTH(reviewed_at)=MONTH(NOW()-INTERVAL 1 MONTH)
    AND YEAR(reviewed_at)=YEAR(NOW()-INTERVAL 1 MONTH)
")->fetchColumn();

$rev_growth = $rev_last_month > 0
    ? round(($rev_month - $rev_last_month) / $rev_last_month * 100, 1)
    : ($rev_month > 0 ? 100 : 0);

// ── Member Stats ───────────────────────────────────────────
$members_total   = $db->query("SELECT COUNT(*) FROM members WHERE is_admin=0")->fetchColumn();
$members_vip     = $db->query("SELECT COUNT(*) FROM members WHERE tier='vip' AND (tier_expires_at IS NULL OR tier_expires_at>NOW())")->fetchColumn();
$members_premium = $db->query("SELECT COUNT(*) FROM members WHERE tier='premium' AND (tier_expires_at IS NULL OR tier_expires_at>NOW())")->fetchColumn();
$members_free    = $db->query("SELECT COUNT(*) FROM members WHERE tier='free' AND is_admin=0")->fetchColumn();
$members_new_month = $db->query("SELECT COUNT(*) FROM members WHERE MONTH(created_at)=MONTH(NOW()) AND YEAR(created_at)=YEAR(NOW())")->fetchColumn();

// Members expiring in 7 days
$expiring_soon = $db->query("
    SELECT COUNT(*) FROM members
    WHERE tier != 'free' AND tier_expires_at BETWEEN NOW() AND NOW()+INTERVAL 7 DAY
")->fetchColumn();

// ── Pending ────────────────────────────────────────────────
$pending_slips = $db->query("SELECT COUNT(*) FROM payments WHERE status='pending'")->fetchColumn();
$pending_yt    = $db->query("SELECT COUNT(*) FROM members WHERE yt_sync_status='pending'")->fetchColumn();

// ── Last 5 Payments ────────────────────────────────────────
$recent_payments = $db->query("
    SELECT p.*, m.display_name, m.email
    FROM payments p JOIN members m ON m.id=p.member_id
    WHERE p.status='pending'
    ORDER BY p.submitted_at DESC LIMIT 5
")->fetchAll();

// ── 30-Day Revenue Chart Data ──────────────────────────────
$chart_raw = $db->query("
    SELECT DATE(reviewed_at) AS day, SUM(amount) AS total
    FROM payments WHERE status='approved' AND reviewed_at >= NOW()-INTERVAL 30 DAY
    GROUP BY DATE(reviewed_at) ORDER BY day ASC
")->fetchAll(PDO::FETCH_KEY_PAIR);

// Fill all 30 days
$chart_labels = [];
$chart_data   = [];
for ($i = 29; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $chart_labels[] = date('d/m', strtotime($d));
    $chart_data[]   = (float)($chart_raw[$d] ?? 0);
}

// ── Top Payment Types ───────────────────────────────────────
$type_breakdown = $db->query("
    SELECT payment_type, COUNT(*) as cnt, SUM(amount) as total
    FROM payments WHERE status='approved'
    GROUP BY payment_type
")->fetchAll();

$page_title = 'Executive Dashboard';
require_once __DIR__ . '/../includes/header.php';
?>
<style>
.exec-wrap { max-width:1400px; margin:0 auto; padding:2rem 1.5rem 5rem; }

/* KPI Cards */
.kpi-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(220px,1fr)); gap:1.25rem; margin-bottom:2rem; }
.kpi-card { background:var(--clr-surface); border:1px solid var(--clr-border); border-radius:var(--r-md); padding:1.5rem 1.75rem; position:relative; overflow:hidden; transition:transform .2s; }
.kpi-card:hover { transform:translateY(-3px); border-color:var(--clr-accent); }
.kpi-card::before { content:''; position:absolute; top:0; left:0; width:4px; height:100%; background:var(--kpi-color,var(--clr-accent)); }
.kpi-label { font-size:.78rem; font-weight:700; color:var(--clr-muted); text-transform:uppercase; letter-spacing:.05em; margin-bottom:.5rem; }
.kpi-value { font-size:2.2rem; font-weight:800; color:var(--clr-text); line-height:1; margin-bottom:.4rem; }
.kpi-sub { font-size:.8rem; color:var(--clr-muted); }
.kpi-badge { display:inline-block; padding:.15rem .5rem; border-radius:999px; font-size:.75rem; font-weight:700; margin-left:.4rem; }
.kpi-up   { background:rgba(63,185,80,.15); color:#3fb950; }
.kpi-down { background:rgba(220,53,69,.15);  color:#dc3545; }

/* 2-col layout */
.exec-grid { display:grid; grid-template-columns:1fr 360px; gap:1.5rem; align-items:start; margin-bottom:1.5rem; }
@media(max-width:1100px){ .exec-grid{ grid-template-columns:1fr; } }

/* Panel */
.ex-panel { background:var(--clr-surface); border:1px solid var(--clr-border); border-radius:var(--r-md); overflow:hidden; }
.ex-panel__head { padding:1rem 1.5rem; background:var(--clr-surface2); border-bottom:1px solid var(--clr-border); font-weight:700; font-size:.95rem; display:flex; align-items:center; justify-content:space-between; }
.ex-panel__body { padding:1.5rem; }

/* Tier bars */
.tier-row { display:flex; align-items:center; gap:1rem; margin-bottom:1rem; }
.tier-row:last-child { margin-bottom:0; }
.tier-label { width:100px; font-size:.85rem; font-weight:700; flex-shrink:0; }
.tier-bar-bg { flex:1; height:10px; background:var(--clr-border); border-radius:5px; overflow:hidden; }
.tier-bar-fill { height:100%; border-radius:5px; }
.tier-count { width:60px; text-align:right; font-weight:700; font-size:.9rem; color:var(--clr-muted); }

/* Pending table */
.pending-table { width:100%; border-collapse:collapse; }
.pending-table th { background:var(--clr-surface2); padding:.7rem 1rem; text-align:left; font-size:.78rem; font-weight:700; color:var(--clr-muted); border-bottom:1px solid var(--clr-border); }
.pending-table td { padding:.75rem 1rem; border-bottom:1px solid var(--clr-border); font-size:.85rem; vertical-align:middle; }
.pending-table tr:last-child td { border-bottom:none; }
.pending-table tr:hover td { background:var(--clr-bg-alt); }

/* Alert strip */
.alert-strip { border-radius:var(--r-sm); padding:.9rem 1.25rem; margin-bottom:1.5rem; display:flex; align-items:center; gap:.75rem; font-weight:600; font-size:.9rem; }
.alert-strip--warn { background:rgba(245,158,11,.1); border:1px solid rgba(245,158,11,.4); color:#92400e; }
.alert-strip--danger { background:rgba(220,53,69,.08); border:1px solid rgba(220,53,69,.3); color:#7f1d1d; }

/* Chart */

</style>

<main>
<div class="exec-wrap">

  <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:1rem;margin-bottom:1.75rem;padding-bottom:1rem;border-bottom:1px solid var(--clr-border);">
    <div>
      <h1 style="font-size:1.8rem;margin-bottom:.2rem;">📈 Executive Dashboard</h1>
      <p class="text-muted text-sm">ภาพรวมธุรกิจ — อัปเดตแบบ Real-time</p>
    </div>
    <div style="display:flex;gap:.75rem;">
      <a href="<?= SITE_URL ?>/admin/ad_payments.php" class="btn <?= $pending_slips>0?'btn--primary':'btn--ghost' ?>">
        💰 ตรวจสลิป <?= $pending_slips>0?"($pending_slips)":'' ?>
      </a>
      <a href="<?= SITE_URL ?>/admin/ad_index.php" class="btn btn--ghost btn--sm">← Dashboard</a>
    </div>
  </div>

  <?php if ($expiring_soon > 0): ?>
  <div class="alert-strip alert-strip--warn">
    ⚠️ มีสมาชิก <strong><?= $expiring_soon ?> คน</strong> ที่บัตรผ่านจะหมดอายุในอีก 7 วัน — อาจต้องโปรโมชั่นเพื่อรักษาฐานลูกค้าครับ
  </div>
  <?php endif; ?>

  <?php if ($pending_yt > 0): ?>
  <div class="alert-strip alert-strip--warn" style="background:rgba(88,166,255,.08);border-color:rgba(88,166,255,.3);color:#1e3a5f;">
    📧 มี <strong><?= $pending_yt ?> อีเมล</strong> รอ Sync เข้า YouTube Groups —
    <a href="<?= SITE_URL ?>/admin/ad_group_mail.php" style="color:#1e6fb5;">จัดการเลย →</a>
  </div>
  <?php endif; ?>

  <!-- KPI Row -->
  <div class="kpi-grid">
    <div class="kpi-card" style="--kpi-color:#c9973a;">
      <div class="kpi-label">รายได้เดือนนี้</div>
      <div class="kpi-value"><?= number_format($rev_month, 0) ?><span style="font-size:1rem;margin-left:.3rem;color:var(--clr-muted);">฿</span></div>
      <div class="kpi-sub">
        vs เดือนที่แล้ว <?= number_format($rev_last_month, 0) ?> ฿
        <span class="kpi-badge <?= $rev_growth >= 0 ? 'kpi-up':'kpi-down' ?>">
          <?= $rev_growth >= 0 ? '▲' : '▼' ?> <?= abs($rev_growth) ?>%
        </span>
      </div>
    </div>

    <div class="kpi-card" style="--kpi-color:#3fb950;">
      <div class="kpi-label">รายได้สะสมทั้งหมด</div>
      <div class="kpi-value"><?= number_format($rev_total, 0) ?><span style="font-size:1rem;margin-left:.3rem;color:var(--clr-muted);">฿</span></div>
      <div class="kpi-sub">ทุกประเภทการชำระเงิน</div>
    </div>

    <div class="kpi-card" style="--kpi-color:#58a6ff;">
      <div class="kpi-label">สมาชิกใหม่เดือนนี้</div>
      <div class="kpi-value"><?= number_format($members_new_month) ?><span style="font-size:1rem;margin-left:.3rem;color:var(--clr-muted);">คน</span></div>
      <div class="kpi-sub">รวมทั้งหมด <?= number_format($members_total) ?> คน</div>
    </div>

    <div class="kpi-card" style="--kpi-color:#f59e0b;">
      <div class="kpi-label">สลิปรอตรวจ</div>
      <div class="kpi-value" style="color:<?= $pending_slips>0?'#f59e0b':'var(--clr-text)' ?>">
        <?= number_format($pending_slips) ?>
      </div>
      <div class="kpi-sub">
        <?= $pending_slips > 0 ? '⚠️ รอการอนุมัติ' : '✅ ไม่มีรอดำเนินการ' ?>
      </div>
    </div>
  </div>

  <!-- Chart + Tier -->
  <div class="exec-grid">
    <!-- Revenue Chart -->
    <div class="ex-panel">
      <div class="ex-panel__head">
        📊 รายได้ย้อนหลัง 30 วัน
        <span class="text-muted text-sm" style="font-weight:400;">(เฉพาะที่ Approved แล้ว)</span>
      </div>
      <div class="ex-panel__body">
        <div style="position:relative; height:220px; width:100%;">
          <canvas id="revenueChart"></canvas>
        </div>
        <div style="display:flex;gap:1.5rem;margin-top:1rem;flex-wrap:wrap;">
          <?php
          $type_labels = ['tier_upgrade'=>'🎫 บัตรผ่าน', 'coin_topup'=>'🪙 เหรียญ', 'series_bundle'=>'📦 Bundle'];
          foreach ($type_breakdown as $tb): ?>
          <div style="text-align:center;">
            <div style="font-size:.8rem;color:var(--clr-muted);"><?= $type_labels[$tb['payment_type']] ?? $tb['payment_type'] ?></div>
            <div style="font-weight:700;color:var(--clr-accent);"><?= number_format($tb['total'], 0) ?> ฿</div>
            <div style="font-size:.75rem;color:var(--clr-muted);"><?= $tb['cnt'] ?> ครั้ง</div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    </div>

    <!-- Tier Breakdown -->
    <div class="ex-panel">
      <div class="ex-panel__head">👥 สัดส่วนสมาชิก</div>
      <div class="ex-panel__body">
        <?php
        $t_total = max(1, $members_total);
        $tiers = [
            ['label'=>'🔱 VIP',     'count'=>$members_vip,     'color'=>'#c9973a', 'bg'=>'rgba(201,151,58,.8)'],
            ['label'=>'⭐ Premium', 'count'=>$members_premium,  'color'=>'#58a6ff', 'bg'=>'#58a6ff'],
            ['label'=>'🌱 Free',    'count'=>$members_free,     'color'=>'#8b949e', 'bg'=>'#8b949e'],
        ];
        foreach ($tiers as $t):
            $pct = round($t['count']/$t_total*100);
        ?>
        <div class="tier-row">
          <div class="tier-label"><?= $t['label'] ?></div>
          <div class="tier-bar-bg">
            <div class="tier-bar-fill" style="width:<?= $pct ?>%;background:<?= $t['bg'] ?>;"></div>
          </div>
          <div class="tier-count"><?= number_format($t['count']) ?></div>
        </div>
        <?php endforeach; ?>

        <hr style="margin:1.5rem 0;border-color:var(--clr-border);">

        <div style="font-size:.85rem;color:var(--clr-muted);">
          <div style="display:flex;justify-content:space-between;margin-bottom:.5rem;">
            <span>Paid (VIP+Premium)</span>
            <strong style="color:var(--clr-accent);"><?= number_format($members_vip+$members_premium) ?> คน</strong>
          </div>
          <div style="display:flex;justify-content:space-between;margin-bottom:.5rem;">
            <span>หมดอายุใน 7 วัน</span>
            <strong style="color:<?= $expiring_soon>0?'#f59e0b':'var(--clr-jade)' ?>;"><?= $expiring_soon ?> คน</strong>
          </div>
          <div style="display:flex;justify-content:space-between;">
            <span>รอ YouTube Sync</span>
            <strong style="color:<?= $pending_yt>0?'#f59e0b':'var(--clr-jade)' ?>;"><?= $pending_yt ?> คน</strong>
          </div>
        </div>
      </div>
    </div>
  </div>

  <!-- Pending Payments -->
  <div class="ex-panel">
    <div class="ex-panel__head">
      ⏳ สลิปรอตรวจล่าสุด
      <a href="<?= SITE_URL ?>/admin/ad_payments.php" class="btn btn--primary btn--sm">ไปหน้าตรวจทั้งหมด →</a>
    </div>
    <?php if ($recent_payments): ?>
    <div style="overflow-x:auto;">
      <table class="pending-table">
        <thead>
          <tr>
            <th>วันที่</th>
            <th>สมาชิก</th>
            <th>ประเภท</th>
            <th>ยอด (฿)</th>
            <th style="text-align:right;">ดำเนินการ</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($recent_payments as $p): ?>
          <tr>
            <td class="text-sm text-muted"><?= date('d/m/Y H:i', strtotime($p['submitted_at'])) ?></td>
            <td>
              <strong><?= e($p['display_name']) ?></strong><br>
              <span class="text-muted text-sm" style="font-family:monospace;"><?= e($p['email']) ?></span>
            </td>
            <td>
              <?php
              $type_map = ['tier_upgrade'=>'🎫 บัตรผ่าน', 'coin_topup'=>'🪙 เหรียญ', 'series_bundle'=>'📦 Bundle'];
              echo $type_map[$p['payment_type']] ?? e($p['payment_type']);
              ?>
            </td>
            <td style="font-weight:700;color:var(--clr-accent);"><?= number_format($p['amount'], 0) ?></td>
            <td style="text-align:right;">
              <a href="<?= SITE_URL ?>/admin/ad_payments.php#p<?= $p['id'] ?>" class="btn btn--primary btn--sm">ตรวจสลิป</a>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php else: ?>
      <div style="padding:2rem;text-align:center;color:var(--clr-muted);">✅ ไม่มีสลิปรอตรวจในขณะนี้</div>
    <?php endif; ?>
  </div>

</div>
</main>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
const labels = <?= json_encode($chart_labels) ?>;
const data   = <?= json_encode($chart_data) ?>;

const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
const gridColor = isDark ? 'rgba(255,255,255,.07)' : 'rgba(0,0,0,.07)';
const textColor = isDark ? '#8b949e' : '#666';

const ctx = document.getElementById('revenueChart').getContext('2d');
const gradient = ctx.createLinearGradient(0, 0, 0, 220);
gradient.addColorStop(0, 'rgba(201,151,58,0.4)');
gradient.addColorStop(1, 'rgba(201,151,58,0)');

new Chart(ctx, {
  type: 'line',
  data: {
    labels,
    datasets: [{
      label: 'รายได้ (฿)',
      data,
      borderColor: '#c9973a',
      backgroundColor: gradient,
      borderWidth: 2.5,
      pointRadius: 3,
      pointHoverRadius: 6,
      pointBackgroundColor: '#c9973a',
      tension: 0.4,
      fill: true,
    }]
  },
  options: {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { display: false },
      tooltip: {
        callbacks: {
          label: ctx => ' ' + ctx.raw.toLocaleString('th-TH') + ' ฿'
        }
      }
    },
    scales: {
      x: { grid: { color: gridColor }, ticks: { color: textColor, maxTicksLimit: 10, font: { size: 11 } } },
      y: {
        grid: { color: gridColor },
        ticks: {
          color: textColor,
          font: { size: 11 },
          callback: v => v >= 1000 ? (v/1000)+'k' : v
        },
        beginAtZero: true
      }
    }
  }
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
