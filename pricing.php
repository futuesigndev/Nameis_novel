<?php
// pricing.php — แผนสมาชิก (Premium SaaS Card Design)
require_once __DIR__ . '/config.php';
$member     = current_member();
$tab        = $_GET['tab'] ?? 'pass';
$series_id  = (int) ($_GET['series'] ?? 0);

$plans = get_subscription_plans();
$coin_pkgs = get_coin_packages();

// จัดกลุ่มตาม Tier เพื่อดึงแผนมาแสดง
$tier_plans = [];
foreach ($plans as $p) {
    // เก็บแผนแรกที่เจอของแต่ละ Tier
    if (!isset($tier_plans[$p['tier']])) {
        $tier_plans[$p['tier']] = $p;
    }
}

$page_title = 'เลือกแผนสมาชิก';
require_once __DIR__ . '/includes/header.php';
?>
<style>
/* --- Premium Pricing Cards CSS --- */
.pricing-wrapper {
  max-width: 1200px;
  margin: 0 auto;
  padding: 2rem 1.5rem 4rem;
}
.pricing-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
  gap: 1.5rem;
  margin-top: 3rem;
  align-items: stretch;
}
.pricing-card {
  background: var(--clr-surface);
  border-radius: 24px;
  border: 1px solid var(--clr-border);
  padding: 2.5rem 1.5rem;
  display: flex;
  flex-direction: column;
  position: relative;
  transition: all 0.3s ease;
  box-shadow: 0 4px 15px rgba(0,0,0,0.05);
}
.pricing-card:hover {
  transform: translateY(-8px);
  box-shadow: 0 12px 30px rgba(0,0,0,0.1);
  border-color: var(--clr-accent);
}
/* Highlight Card (สายตรง VIP) */
.pricing-card.is-featured {
  border: 2px solid var(--clr-gold);
  box-shadow: 0 8px 25px rgba(212, 168, 67, 0.2);
  z-index: 2;
  transform: scale(1.02);
}
.pricing-card.is-featured:hover {
  transform: scale(1.02) translateY(-8px);
}
.featured-badge {
  position: absolute;
  top: -14px;
  left: 50%;
  transform: translateX(-50%);
  background: linear-gradient(135deg, #d4a843, #b8860b);
  color: #fff;
  padding: 0.3rem 1rem;
  border-radius: 20px;
  font-size: 0.8rem;
  font-weight: 700;
  letter-spacing: 0.5px;
  box-shadow: 0 4px 10px rgba(212, 168, 67, 0.3);
}

.pc-header {
  text-align: center;
  margin-bottom: 2rem;
}
.pc-price {
  font-size: 2.8rem;
  font-weight: 700;
  color: var(--clr-accent);
  line-height: 1;
  margin: 1rem 0 0.5rem;
}
.pc-price small {
  font-size: 1rem;
  color: var(--clr-muted);
  font-weight: 400;
}
.pc-subtitle {
  font-size: 0.9rem;
  color: var(--clr-muted);
}

.pc-features {
  list-style: none;
  padding: 0;
  margin: 0 0 2rem;
  flex-grow: 1;
}
.pc-features li {
  padding: 0.6rem 0;
  font-size: 0.95rem;
  display: flex;
  align-items: flex-start;
  gap: 0.75rem;
  border-bottom: 1px solid rgba(0,0,0,0.03);
}
.pc-features li:last-child {
  border-bottom: none;
}
.pc-features li.disabled {
  color: #a0a0a0;
  text-decoration: line-through;
}
.pc-icon {
  flex-shrink: 0;
  font-size: 1.1rem;
}

.pc-action {
  margin-top: auto;
}
</style>

<main>
<div class="pricing-wrapper">

  <div class="section-title text-center">
    <h1 style="font-size:2.5rem; margin-bottom:0.5rem;">⚔️ เลือกวิถีการเป็นศิษย์</h1>
    <p class="text-muted" style="font-size:1.1rem;">เลือกเส้นทางที่เหมาะสมกับลมปราณของท่าน</p>
  </div>

  <!-- กฎของสำนัก (Business Rules) -->
  <div style="max-width:700px; margin: 0 auto 2.5rem; background: rgba(201,151,58,0.1); border: 1px solid var(--clr-gold); border-radius: var(--r-md); padding: 1.5rem; text-align: center;">
    <h3 style="color:var(--clr-accent); margin-bottom:0.5rem; font-size:1.2rem;">📌 กฎการเบิกทางของสำนัก</h3>
    <div style="display:flex; flex-direction:column; gap:0.5rem; font-size:1rem;">
      <div>🎫 <strong>บัตรผ่านรายเดือน</strong> = สำหรับปลดล็อกดู <strong>"วิดีโอ"</strong> เท่านั้น</div>
      <div>🪙 <strong>เติมเหรียญ</strong> = สำหรับปลดล็อก <strong>"อ่านนิยาย (Text)"</strong> เท่านั้น</div>
    </div>
  </div>

  <!-- Tabs -->
  <div class="flex gap-1 mb-3" style="justify-content:center;">
    <a href="?tab=pass"   class="btn <?= $tab==='pass'   ? 'btn--primary' : 'btn--secondary' ?> btn--sm" style="border-radius:20px; padding:0.6rem 1.5rem;">🎬 บัตรผ่านรายเดือน (วิดีโอ)</a>
    <a href="?tab=coins"  class="btn <?= $tab==='coins'  ? 'btn--primary' : 'btn--secondary' ?> btn--sm" style="border-radius:20px; padding:0.6rem 1.5rem;">📖 เติมเหรียญ (อ่านนิยาย)</a>
    <a href="?tab=bundle" class="btn <?= $tab==='bundle' ? 'btn--primary' : 'btn--secondary' ?> btn--sm" style="border-radius:20px; padding:0.6rem 1.5rem;">📦 เหมาจบเรื่อง (Text+Video)</a>
  </div>

  <?php if ($tab === 'pass'): ?>
  <div class="pricing-grid">
    
    <!-- 1. ศิษย์สายนอก (Free) -->
    <div class="pricing-card">
      <div class="pc-header">
        <div class="tier-badge tier-badge--free">ศิษย์สายนอก</div>
        <div class="pc-price">ฟรี</div>
        <div class="pc-subtitle">พำนักฟรีตลอดชีพ</div>
      </div>
      <ul class="pc-features">
        <li><span class="pc-icon">📖</span> อ่านตอนเปิดฟรีทุกเรื่อง</li>
        <li><span class="pc-icon">🎬</span> รับชม AI Gallery ทั่วไป</li>
        <li><span class="pc-icon">🪙</span> ใช้เหรียญปลดล็อกนิยายได้</li>
        <li class="disabled"><span class="pc-icon">❌</span> สิทธิ์ดูวิดีโอตอนพิเศษ</li>
      </ul>
      <div class="pc-action">
        <?php if (!$member): ?>
          <a href="<?= SITE_URL ?>/login.php?tab=register" class="btn btn--secondary btn--full">ลงทะเบียนฟรี</a>
        <?php else: ?>
          <button class="btn btn--secondary btn--full" disabled style="opacity:0.6;">ระดับปัจจุบัน</button>
        <?php endif; ?>
      </div>
    </div>

    <!-- 2. ศิษย์สายใน (Premium) -->
    <?php if (isset($tier_plans['premium'])): $p = $tier_plans['premium']; ?>
    <div class="pricing-card">
      <div class="pc-header">
        <div class="tier-badge tier-badge--premium">ศิษย์สายใน</div>
        <div class="pc-price"><?= number_format($p['price'], 0) ?><small> ฿</small></div>
        <div class="pc-subtitle">บัตรผ่านวิดีโอ <?= $p['days'] ?> วัน</div>
      </div>
      <ul class="pc-features">
        <li><span class="pc-icon">🎬</span> <strong>ปลดล็อกวิดีโอ</strong> ทุกตอน</li>
        <li><span class="pc-icon">🎬</span> ดูวิดีโอเขตหวงห้ามได้</li>
        <li><span class="pc-icon">✅</span> ดูวิดีโอแบบไม่มีโฆษณา</li>
        <li class="disabled"><span class="pc-icon">❌</span> ปลดล็อกอ่านนิยาย (ต้องใช้เหรียญ)</li>
      </ul>
      <div class="pc-action">
        <a href="<?= SITE_URL ?>/payment.php" class="btn btn--ghost btn--full" style="border-color:var(--clr-jade); color:var(--clr-jade);">เลื่อนขั้น (<?= number_format($p['price'],0) ?>฿)</a>
      </div>
    </div>
    <?php endif; ?>

    <!-- 3. ศิษย์สายตรง (VIP) - HERO CARD -->
    <?php if (isset($tier_plans['vip'])): $p = $tier_plans['vip']; ?>
    <div class="pricing-card is-featured">
      <div class="featured-badge">⭐ คุ้มค่าที่สุด</div>
      <div class="pc-header">
        <div class="tier-badge tier-badge--vip">ศิษย์สายตรง</div>
        <div class="pc-price"><?= number_format($p['price'], 0) ?><small> ฿</small></div>
        <div class="pc-subtitle">บัตรผ่านวิดีโอ <?= $p['days'] ?> วัน</div>
      </div>
      <ul class="pc-features">
        <li><span class="pc-icon">🎬</span> <strong>ปลดล็อกวิดีโอ</strong> ทุกเรื่อง/ทุกตอน</li>
        <li><span class="pc-icon">🎨</span> <strong>AI Gallery ลับระดับสูง</strong></li>
        <li><span class="pc-icon">📺</span> สิทธิ์เข้ากลุ่ม YouTube ลับ</li>
        <li class="disabled"><span class="pc-icon">❌</span> ปลดล็อกอ่านนิยาย (ต้องใช้เหรียญ)</li>
      </ul>
      <div class="pc-action">
        <a href="<?= SITE_URL ?>/payment.php" class="btn btn--primary btn--full" style="box-shadow: 0 4px 15px rgba(201,151,58,0.4);">เลื่อนขั้น (<?= number_format($p['price'],0) ?>฿)</a>
      </div>
    </div>
    <?php endif; ?>

    <!-- 4. ผู้อาวุโส (Master) -->
    <?php if (isset($tier_plans['master'])): $p = $tier_plans['master']; ?>
    <div class="pricing-card" style="background: linear-gradient(to bottom, #1a1a1a, #2b2b2b); border-color:#444; color:#fff;">
      <div class="pc-header">
        <div class="tier-badge tier-badge--master">ผู้อาวุโส</div>
        <div class="pc-price" style="color:#fff;"><?= number_format($p['price'], 0) ?><small style="color:#aaa;"> ฿</small></div>
        <div class="pc-subtitle" style="color:#aaa;">บัตรผ่านวิดีโอ <?= $p['days'] ?> วัน</div>
      </div>
      <ul class="pc-features">
        <li style="border-bottom-color:rgba(255,255,255,0.1);"><span class="pc-icon">👑</span> <strong>อภิสิทธิ์การดูวิดีโอสูงสุด</strong></li>
        <li style="border-bottom-color:rgba(255,255,255,0.1);"><span class="pc-icon">✅</span> ทุกสิทธิ์วิดีโอของศิษย์สายตรง</li>
        <li style="border-bottom-color:rgba(255,255,255,0.1);"><span class="pc-icon">✅</span> ป้ายผู้อาวุโสสุดพิเศษ</li>
        <li class="disabled" style="border-bottom-color:rgba(255,255,255,0.1);"><span class="pc-icon">❌</span> ปลดล็อกอ่านนิยาย (ต้องใช้เหรียญ)</li>
      </ul>
      <div class="pc-action">
        <a href="<?= SITE_URL ?>/payment.php" class="btn btn--full" style="background:#fff; color:#000;">อุปถัมภ์สำนัก</a>
      </div>
    </div>
    <?php endif; ?>

  </div>
  <p class="text-center text-muted text-sm mt-3">* ระบบจะประทานสถานะให้ทันทีที่แอดมินตรวจสอบจิตวิญญาณ (สลิป) เรียบร้อยแล้ว</p>

  <?php elseif ($tab === 'coins'): ?>
    <!-- Coin Packages (Compact) -->
    <div class="pricing-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));">
      <?php foreach ($coin_pkgs as $pkg): ?>
        <div class="pricing-card" style="padding:2rem 1.5rem;">
          <div class="pc-header" style="margin-bottom:1rem;">
            <div style="font-size:3rem; margin-bottom:0.5rem;">🪙</div>
            <div style="font-size:2rem; font-weight:700; color:var(--clr-text);"><?= number_format($pkg['coins_granted']) ?></div>
            <div class="text-muted"><?= number_format($pkg['price'], 0) ?> บาท</div>
          </div>
          <div class="pc-action">
            <a href="<?= SITE_URL ?>/payment.php" class="btn btn--primary btn--full btn--sm">เติมเหรียญ</a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

  <?php else: ?>
    <!-- Bundles (Compact) -->
    <div class="table-wrap" style="box-shadow:var(--shadow-md); border-radius:var(--r-md); overflow:hidden;">
      <table style="margin:0;">
        <thead style="background:var(--clr-surface2);">
          <tr><th>ชื่อคัมภีร์ (เรื่อง)</th><th>ตอนที่ครอบคลุม</th><th>ราคาเหมา</th><th></th></tr>
        </thead>
        <tbody style="background:var(--clr-surface);">
          <?php
            $all_bundles = db()->query('SELECT sb.*, s.title FROM series_bundles sb JOIN series s ON s.id=sb.series_id WHERE sb.is_active=1 ORDER BY s.title')->fetchAll();
            if ($all_bundles):
              foreach ($all_bundles as $b):
          ?>
          <tr>
            <td style="padding:1rem;"><strong><?= e($b['title']) ?></strong></td>
            <td style="padding:1rem;"><?= $b['ep_from'] ?> ถึง <?= $b['ep_to']?:'จบเรื่อง' ?></td>
            <td style="padding:1rem;"><strong style="font-size:1.2rem; color:var(--clr-accent);"><?= number_format($b['price'],0) ?> ฿</strong></td>
            <td style="padding:1rem; text-align:right;"><a href="<?= SITE_URL ?>/payment.php?type=bundle&bundle_id=<?= $b['id'] ?>" class="btn btn--primary btn--sm">ซื้อคัมภีร์</a></td>
          </tr>
          <?php 
              endforeach; 
            else:
          ?>
          <tr><td colspan="4" class="text-center text-muted" style="padding:2rem;">ยังไม่มีคัมภีร์บรรจุกล่องในขณะนี้</td></tr>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>

</div>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
