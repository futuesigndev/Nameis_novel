<?php
// index.php — หน้าแรก (Premium Edition)
require_once __DIR__ . '/config.php';

$member = current_member();

// ดึง Series ทั้งหมดเฉพาะนิยาย (Novel) พร้อมจำนวนตอน
$series_list = db()->query(
    "SELECT s.id, s.slug, s.title, s.description, s.cover_image, s.status, 
            COUNT(e.id) as ep_count
     FROM series s
     LEFT JOIN episodes e ON e.series_id = s.id AND e.published_at IS NOT NULL
     WHERE s.content_type='novel' 
     GROUP BY s.id
     ORDER BY s.created_at DESC"
)->fetchAll();

// ดึง last-watched episode ถ้า login
$last_ep = null;
if ($member) {
    $stmt = db()->prepare(
        'SELECT e.id, e.title, e.episode_number, s.title AS series_title, s.slug
         FROM watch_progress wp
         JOIN episodes e ON e.id = wp.episode_id
         JOIN series s   ON s.id = e.series_id
         WHERE wp.member_id = ?
         ORDER BY wp.watched_at DESC LIMIT 1'
    );
    $stmt->execute([$member['id']]);
    $last_ep = $stmt->fetch();
}

// คำนวณสรุปผล
$total_series = count($series_list);
$total_episodes = array_sum(array_column($series_list, 'ep_count'));

$page_title = 'หน้าแรก';
$meta_desc  = 'NameIsNovel — อ่านและฟังนิยายไปพร้อมกัน ระบบสมาชิกสายใน สายตรง คุณภาพเหนือชั้น';
require_once __DIR__ . '/includes/header.php';
?>
<style>
/* --- Home Page Premium CSS --- */
.hero {
  background: linear-gradient(135deg, #1a0e05 0%, #2d1810 50%, #0d0c0a 100%);
  color: #f0ece6;
  padding: 6rem 1.5rem;
  text-align: center;
  position: relative;
  overflow: hidden;
}
.hero::after {
  content: ''; position: absolute; top: 0; left: 0; width: 100%; height: 100%;
  background: url('<?= SITE_URL ?>/assets/images/pattern.png') center/cover;
  opacity: 0.05; pointer-events: none;
}
.hero__title {
  font-family: 'Noto Serif Thai', serif;
  font-size: 3.5rem;
  color: #fff;
  margin-bottom: 1rem;
  text-shadow: 0 4px 20px rgba(0,0,0,0.5);
}
.hero__title span { color: var(--clr-gold); }
.hero__subtitle {
  font-size: 1.2rem;
  opacity: 0.9;
  margin-bottom: 2.5rem;
  max-width: 600px;
  margin-left: auto; margin-right: auto;
}

.home-section { padding: 5rem 0; }
.home-section--alt { background: var(--clr-surface2); }
.section-title { text-align: center; margin-bottom: 3rem; }
.section-title h2 { font-family: 'Noto Serif Thai', serif; font-size: 2.2rem; margin-bottom: 0.5rem; color: var(--clr-text); }

/* Tier Cards */
.tier-grid {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
  gap: 1.5rem;
  max-width: 900px;
  margin: 0 auto;
}
.tier-card {
  background: var(--clr-surface);
  border-radius: 16px;
  border: 1px solid var(--clr-border);
  padding: 2rem;
  box-shadow: 0 4px 15px rgba(0,0,0,0.05);
  transition: transform 0.3s ease, box-shadow 0.3s ease;
}
.tier-card:hover {
  transform: translateY(-5px);
  box-shadow: 0 10px 25px rgba(0,0,0,0.1);
  border-color: var(--clr-accent);
}

/* Series Grid */
.series-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
  gap: 1.5rem;
}
.series-card {
  background: var(--clr-surface);
  border-radius: 12px;
  border: 1px solid var(--clr-border);
  overflow: hidden;
  box-shadow: 0 2px 8px rgba(0,0,0,0.05);
  transition: all 0.3s ease;
  height: 100%;
  display: flex;
  flex-direction: column;
}
.series-card:hover {
  transform: translateY(-8px);
  box-shadow: 0 12px 24px rgba(0,0,0,0.15);
  border-color: var(--clr-accent);
}
.series-card__cover {
  width: 100%;
  aspect-ratio: 2/3;
  object-fit: cover;
  background: var(--clr-bg-alt);
  border-bottom: 1px solid var(--clr-border);
}
.series-card__body {
  padding: 1rem;
  flex-grow: 1;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
}
.series-card__title {
  font-weight: 700;
  font-size: 1.05rem;
  color: var(--clr-text);
  line-height: 1.3;
  margin-bottom: 0.5rem;
  display: -webkit-box;
  -webkit-line-clamp: 2;
  -webkit-box-orient: vertical;
  overflow: hidden;
}
.series-card__meta {
  font-size: 0.8rem;
  color: var(--clr-muted);
  font-weight: 600;
}

@media (max-width: 768px) {
  .hero__title { font-size: 2.5rem; }
  .series-grid { grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); }
}
</style>

<main>

<!-- Hero Section -->
<section class="hero">
  <div class="container" style="position:relative; z-index:2;">
    <h1 class="hero__title">Name<span>Is</span>Novel</h1>
    <p class="hero__subtitle">อ่านนิยาย ฟังนิยาย ในหน้าเดียว — ประสบการณ์ที่สายนอกไม่เคยสัมผัส</p>
    
    <div style="display:flex; gap:1rem; justify-content:center; flex-wrap:wrap;">
      <?php if ($last_ep): ?>
        <a href="<?= SITE_URL ?>/episode.php?id=<?= $last_ep['id'] ?>" class="btn btn--primary" style="font-size:1.1rem; padding:1rem 2rem; box-shadow:0 4px 15px rgba(201,151,58,0.4);">
          ▶ อ่านต่อ: <?= e($last_ep['series_title']) ?> ตอน <?= $last_ep['episode_number'] ?>
        </a>
      <?php else: ?>
        <a href="#series" class="btn btn--primary" style="font-size:1.1rem; padding:1rem 2rem; box-shadow:0 4px 15px rgba(201,151,58,0.4);">เริ่มอ่านเลย →</a>
      <?php endif; ?>
      
      <?php if (!$member): ?>
        <a href="<?= SITE_URL ?>/pricing.php" class="btn btn--ghost" style="font-size:1.1rem; padding:1rem 2rem; border-color:rgba(255,255,255,0.3); color:#fff;">ดูแผนสมาชิก</a>
      <?php endif; ?>
    </div>
  </div>
</section>

<!-- Tier Info -->
<?php if (!$member): ?>
<section class="home-section home-section--alt">
  <div class="container text-center">
    <div class="section-title">
      <h2>3 ระดับแห่งวิทยายุทธ์</h2>
      <p class="text-muted">เลือกเส้นทางที่เหมาะสมกับลมปราณของท่าน</p>
    </div>
    
    <div class="tier-grid">
      <div class="tier-card text-center">
        <div class="tier-badge tier-badge--free" style="margin-bottom:1rem; font-size:0.85rem;">ศิษย์สายนอก</div>
        <p class="text-sm text-muted">สมัครฟรี ดูตอนเปิดได้บางส่วน</p>
      </div>
      <div class="tier-card text-center">
        <div class="tier-badge tier-badge--premium" style="margin-bottom:1rem; font-size:0.85rem;">ศิษย์สายใน</div>
        <p class="text-sm text-muted">Premium — ปลดล็อกวิดีโอทุกตอน</p>
      </div>
      <div class="tier-card text-center" style="border-color:var(--clr-gold);">
        <div class="tier-badge tier-badge--vip" style="margin-bottom:1rem; font-size:0.85rem;">ศิษย์สายตรง</div>
        <p class="text-sm text-muted">VIP — ทุกสิทธิ์ + AI Gallery ลับ</p>
      </div>
    </div>
    
    <div style="margin-top:2.5rem;">
      <a href="<?= SITE_URL ?>/pricing.php" class="btn btn--primary">ดูราคาและสิทธิประโยชน์ทั้งหมด →</a>
    </div>
  </div>
</section>
<?php endif; ?>

<!-- Series List -->
<section class="home-section" id="series">
  <div class="container">
    <div class="section-title">
      <h2>📚 รายการคัมภีร์ (นิยาย)</h2>
      <p class="text-muted">
        ขณะนี้มีทั้งหมด <strong><?= number_format($total_series) ?></strong> เรื่อง 
        รวม <strong><?= number_format($total_episodes) ?></strong> ตอน — เลือกเรื่องที่ชอบและเริ่มอ่านได้เลย
      </p>
    </div>

    <?php if ($series_list): ?>
    <div class="series-grid">
      <?php foreach ($series_list as $s): ?>
      <a href="<?= SITE_URL ?>/series.php?slug=<?= e($s['slug']) ?>" style="text-decoration:none; color:inherit; display:block;">
        <div class="series-card">
          <?php if ($s['cover_image']): ?>
            <img src="<?= SITE_URL ?>/uploads/covers/<?= e($s['cover_image']) ?>" alt="<?= e($s['title']) ?>" class="series-card__cover">
          <?php else: ?>
            <div class="series-card__cover" style="display:flex; align-items:center; justify-content:center; background:linear-gradient(135deg,#2d1810,#1a1205);">
              <span style="font-size:3rem; opacity:0.5;">📖</span>
            </div>
          <?php endif; ?>
          
          <div class="series-card__body">
            <p class="series-card__title"><?= e($s['title']) ?></p>
            <p class="series-card__meta">
              <span style="display:block; margin-bottom:0.25rem;">📝 <?= number_format($s['ep_count']) ?> ตอน</span>
              <?php if ($s['status'] === 'ongoing'): ?>
                <span style="color:var(--clr-jade);">🟢 กำลังเขียน</span>
              <?php elseif ($s['status'] === 'completed'): ?>
                <span style="color:var(--clr-accent);">✅ จบแล้ว</span>
              <?php else: ?>
                <span style="color:var(--clr-muted);">⏸ หยุดพัก</span>
              <?php endif; ?>
            </p>
          </div>
        </div>
      </a>
      <?php endforeach; ?>
    </div>
    <?php else: ?>
      <div style="text-align:center; padding:3rem; background:var(--clr-surface); border-radius:12px; border:1px dashed var(--clr-border);">
        <p class="text-muted" style="font-size:1.1rem;">ยังไม่มีคัมภีร์บรรจุในหอสมุด — โปรดรอการอัปเดตเร็วๆ นี้!</p>
      </div>
    <?php endif; ?>
    
  </div>
</section>

</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
