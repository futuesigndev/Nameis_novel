<?php
// payment.php — หน้าแจ้งโอนเงินรวม (Premium Checkout UI)
require_once __DIR__ . '/config.php';
$member = require_login('/login.php');

$errors = [];
$ok = '';

// Fetch all active packages
$plans = get_subscription_plans();
$coin_pkgs = get_coin_packages();

// Check if buying a specific bundle
$bundle_id = (int)($_GET['bundle_id'] ?? 0);
$bundle = null;
if ($bundle_id) {
    $stmt = db()->prepare('SELECT sb.*, s.title AS series_title FROM series_bundles sb JOIN series s ON s.id=sb.series_id WHERE sb.id=? AND sb.is_active=1 LIMIT 1');
    $stmt->execute([$bundle_id]);
    $bundle = $stmt->fetch();
    if (!$bundle) redirect('/pricing.php?tab=bundle');
}

// ── POST: Upload Slip ───────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    
    $selected_pkg = $_POST['package'] ?? '';
    $amount = 0;
    $payment_type = '';
    $meta = [];
    $description = '';

    // Validate Package
    if ($bundle) {
        $payment_type = 'series_bundle';
        $amount = $bundle['price'];
        $meta['bundle_id'] = $bundle_id;
        $description = "เหมาจบเรื่อง: {$bundle['series_title']} ({$bundle['label']})";
    } elseif (strpos($selected_pkg, 'tier_') === 0) {
        $plan_id = (int)str_replace('tier_', '', $selected_pkg);
        $found = null;
        foreach ($plans as $p) { if ($p['id'] == $plan_id) { $found = $p; break; } }
        if (!$found) $errors[] = 'ไม่พบแพ็กเกจสมาชิกที่เลือก';
        else {
            $payment_type = 'tier_upgrade';
            $amount = $found['price'];
            $meta['plan_days'] = $found['days'];
            $description = "บัตรผ่าน {$found['name']} ({$found['tier']})";
        }
    } elseif (strpos($selected_pkg, 'coin_') === 0) {
        $coin_id = (int)str_replace('coin_', '', $selected_pkg);
        $found = null;
        foreach ($coin_pkgs as $c) { if ($c['id'] == $coin_id) { $found = $c; break; } }
        if (!$found) $errors[] = 'ไม่พบแพ็กเกจเหรียญที่เลือก';
        else {
            $payment_type = 'coin_topup';
            $amount = $found['price'];
            $meta['coins_granted'] = $found['coins_granted'];
            $description = "เติมเหรียญ {$found['name']}";
        }
    } else {
        $errors[] = 'กรุณาเลือกแพ็กเกจที่ต้องการสั่งซื้อ';
    }

    if (empty($_FILES['slip']) || $_FILES['slip']['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'กรุณาแนบไฟล์สลิป';
    }

    if (!$errors) {
        $file = $_FILES['slip'];
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $allowed = ['jpg', 'jpeg', 'png', 'webp'];

        if (!in_array($ext, $allowed))       $errors[] = 'รองรับเฉพาะรูปภาพ JPG/PNG/WebP';
        elseif ($file['size'] > MAX_SLIP_SIZE) $errors[] = 'ไฟล์ต้องไม่เกิน 5MB';
        elseif (!@getimagesize($file['tmp_name'])) $errors[] = 'ไฟล์ที่อัปโหลดไม่ใช่รูปภาพที่ถูกต้อง';

        if (!$errors) {
            if (!is_dir(SLIP_DIR)) @mkdir(SLIP_DIR, 0755, true);
            $fname = 'slip_' . $member['id'] . '_' . time() . '.' . $ext;
            $dest  = SLIP_DIR . $fname;

            if (move_uploaded_file($file['tmp_name'], $dest)) {
                db()->prepare(
                    'INSERT INTO payments (member_id, amount, payment_type, plan_days, coins_granted, bundle_id, slip_image)
                     VALUES (?,?,?,?,?,?,?)'
                )->execute([
                    $member['id'],
                    $amount,
                    $payment_type,
                    $meta['plan_days'] ?? null,
                    $meta['coins_granted'] ?? null,
                    $meta['bundle_id'] ?? null,
                    $fname,
                ]);
                $ok = 'ส่งสลิปเรียบร้อยแล้ว! Admin จะตรวจสอบและอัปเดตสิทธิ์ให้โดยเร็วที่สุด 🙏';
            } else {
                $errors[] = 'อัปโหลดไฟล์สลิปไม่สำเร็จ กรุณาลองใหม่';
            }
        }
    }
}

// Default selection for JS QR update
$default_amount = 0;
if ($bundle) {
    $default_amount = $bundle['price'];
} elseif ($coin_pkgs) {
    $default_amount = $coin_pkgs[0]['price'];
} elseif ($plans) {
    $default_amount = $plans[0]['price'];
}

$page_title = 'แจ้งชำระเงิน';
require_once __DIR__ . '/includes/header.php';
?>
<style>
  .checkout-container { max-width: 900px; margin: 0 auto; padding: 2rem 1.5rem; }
  
  /* Package Cards Grid */
  .pkg-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 1rem; margin-bottom: 2rem; }
  
  /* Selectable Card */
  .pkg-card {
    border: 2px solid var(--clr-border);
    border-radius: var(--r-md);
    padding: 1.25rem;
    cursor: pointer;
    background: var(--clr-surface);
    transition: all 0.2s ease;
    position: relative;
    overflow: hidden;
  }
  .pkg-card:hover { border-color: var(--clr-accent); transform: translateY(-3px); box-shadow: var(--shadow-sm); }
  .pkg-card.selected {
    border-color: var(--clr-accent);
    background: rgba(201,151,58,0.05);
    box-shadow: 0 4px 15px rgba(201,151,58,0.15);
  }
  .pkg-card.selected::after {
    content: '✓';
    position: absolute;
    top: -5px; right: -5px;
    background: var(--clr-accent);
    color: #fff;
    width: 30px; height: 30px;
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    font-weight: bold; font-size: 14px;
    box-shadow: 0 2px 5px rgba(0,0,0,0.2);
  }
  .pkg-card input[type="radio"] { display: none; }
  
  .pkg-title { font-weight: 700; font-size: 1.1rem; color: var(--clr-text); margin-bottom: 0.25rem; }
  .pkg-desc { font-size: 0.85rem; color: var(--clr-muted); margin-bottom: 0.75rem; }
  .pkg-price { font-size: 1.5rem; font-weight: 700; color: var(--clr-jade); }
  .pkg-price small { font-size: 0.9rem; font-weight: 400; color: var(--clr-muted); }

  /* Payment Section Split */
  .payment-split { display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; align-items: start; }
  @media (max-width: 768px) { .payment-split { grid-template-columns: 1fr; } }

  /* QR Box */
  .qr-box {
    background: #fff;
    border: 1px solid var(--clr-border);
    border-radius: var(--r-md);
    padding: 2rem;
    text-align: center;
    box-shadow: inset 0 0 20px rgba(0,0,0,0.02);
  }
  .qr-img-wrapper {
    width: 220px; height: 220px;
    margin: 0 auto 1.5rem;
    background: #f9f9f9;
    border: 2px dashed #ddd;
    border-radius: var(--r-sm);
    display: flex; align-items: center; justify-content: center;
    position: relative;
    overflow: hidden;
  }
  .qr-img-wrapper img {
    width: 100%; height: 100%; object-fit: contain;
    position: absolute; top: 0; left: 0;
    background: #fff;
  }

  /* File Upload Zone */
  .upload-zone {
    border: 2px dashed var(--clr-accent);
    border-radius: var(--r-md);
    padding: 2rem 1.5rem;
    text-align: center;
    background: rgba(201,151,58,0.02);
    cursor: pointer;
    transition: all 0.2s;
    position: relative;
  }
  .upload-zone:hover { background: rgba(201,151,58,0.08); }
  .upload-zone input[type="file"] {
    position: absolute; top: 0; left: 0; width: 100%; height: 100%;
    opacity: 0; cursor: pointer;
  }
  .upload-icon { font-size: 2.5rem; margin-bottom: 0.5rem; display: block; opacity: 0.8; }
</style>

<main>
<div class="checkout-container">

  <a href="<?= SITE_URL ?>/pricing.php" class="btn btn--ghost btn--sm mb-3">← กลับไปหน้ารายละเอียดแพ็กเกจ</a>

  <div class="section-title text-center" style="margin-bottom: 2.5rem;">
    <h1 style="font-size: 2.2rem; margin-bottom: 0.5rem;">💳 ยืนยันการสั่งซื้อ</h1>
    <p class="text-muted">ตรวจสอบแพ็กเกจและแนบสลิปชำระเงินเพื่อเบิกทาง</p>
  </div>

  <?php foreach ($errors as $e): ?>
    <div class="alert alert--error mb-3" style="border-radius:var(--r-md);"><?= e($e) ?></div>
  <?php endforeach; ?>

  <?php if ($ok): ?>
    <div class="alert alert--success mb-3" style="text-align:center; padding:2rem; border-radius:var(--r-lg);">
      <div style="font-size:3rem; margin-bottom:1rem;">✅</div>
      <h2 style="margin-bottom:1rem;"><?= e($ok) ?></h2>
      <a href="<?= SITE_URL ?>/member/dashboard.php" class="btn btn--primary btn--lg">เข้าสู่แดชบอร์ด</a>
    </div>
  <?php else: ?>

    <form method="post" enctype="multipart/form-data">
      <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">

      <!-- 1. Selection Section -->
      <h3 class="mb-2" style="border-bottom: 2px solid var(--clr-border); padding-bottom: 0.5rem;">1. เลือกแพ็กเกจที่ต้องการ</h3>
      
      <?php if ($bundle): ?>
        <div class="pkg-card selected mb-3" style="max-width: 400px; margin: 0 auto 2rem;">
            <input type="radio" name="package" value="bundle_<?= $bundle['id'] ?>" data-price="<?= $bundle['price'] ?>" checked>
            <div class="tier-badge tier-badge--premium mb-1" style="background:#8b5e3c;">คัมภีร์เหมาจบ</div>
            <div class="pkg-title"><?= e($bundle['series_title']) ?></div>
            <div class="pkg-desc">ปลดล็อกตอน: <?= e($bundle['label']) ?></div>
            <div class="pkg-price"><?= number_format($bundle['price'], 2) ?> <small>บาท</small></div>
        </div>
      <?php else: ?>
        
        <?php if ($coin_pkgs): ?>
        <div class="text-muted text-sm mb-1" style="font-weight:600;">🪙 แพ็กเกจเติมเหรียญ (สำหรับอ่านนิยาย)</div>
        <div class="pkg-grid">
          <?php foreach ($coin_pkgs as $i => $c): ?>
            <label class="pkg-card <?= $i===0 ? 'selected' : '' ?>" onclick="selectCard(this)">
              <input type="radio" name="package" value="coin_<?= $c['id'] ?>" data-price="<?= $c['price'] ?>" <?= $i===0 ? 'checked' : '' ?> onchange="updateQR()">
              <div class="pkg-title"><?= e($c['name']) ?></div>
              <div class="pkg-desc">รับทันที <?= number_format($c['coins_granted']) ?> เหรียญ</div>
              <div class="pkg-price"><?= number_format($c['price'], 2) ?> <small>บาท</small></div>
            </label>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if ($plans): ?>
        <div class="text-muted text-sm mb-1" style="font-weight:600;">🎬 บัตรผ่านรายเดือน (สำหรับดูวิดีโอ)</div>
        <div class="pkg-grid">
          <?php foreach ($plans as $p): ?>
            <label class="pkg-card" onclick="selectCard(this)">
              <input type="radio" name="package" value="tier_<?= $p['id'] ?>" data-price="<?= $p['price'] ?>" onchange="updateQR()">
              <div class="tier-badge tier-badge--<?= $p['tier'] ?> mb-1" style="font-size:0.65rem; padding:0.15rem 0.5rem;"><?= TIER_LABELS[$p['tier']] ?? $p['tier'] ?></div>
              <div class="pkg-title"><?= e($p['name']) ?></div>
              <div class="pkg-desc">สิทธิพิเศษ <?= $p['days'] ?> วัน</div>
              <div class="pkg-price">
                <?= number_format($p['price'], 2) ?> <small>บาท</small>
                <?php if ($p['original_price']): ?>
                  <strike class="text-sm text-muted" style="font-size:0.8rem; margin-left:0.25rem;"><?= number_format($p['original_price'], 0) ?> ฿</strike>
                <?php endif; ?>
              </div>
            </label>
          <?php endforeach; ?>
        </div>
        <?php endif; ?>

      <?php endif; ?>

      <!-- 2. Payment & Upload Section -->
      <h3 class="mb-2 mt-3" style="border-bottom: 2px solid var(--clr-border); padding-bottom: 0.5rem;">2. ชำระเงินและแจ้งโอน</h3>
      
      <div class="payment-split">
        <!-- QR PromptPay -->
        <div class="qr-box">
          <p class="text-muted mb-2">สแกน QR Code ด้วยแอปธนาคารใดก็ได้</p>
          <div class="qr-img-wrapper">
             <span class="text-muted text-sm" style="position:absolute; z-index:0;">QR Code ของสำนัก</span>
             <img id="qr_image" src="<?= SITE_URL ?>/assets/images/qr-code.jpg" alt="PromptPay QR" style="position:relative; z-index:1;">
          </div>
          <p class="text-sm mt-1">ยอดที่ต้องชำระ</p>
          <div style="font-size: 2.2rem; font-weight: 700; color: var(--clr-accent); line-height:1;">
            <span id="display_amount"><?= number_format($default_amount, 2) ?></span> <span style="font-size:1rem; color:var(--clr-muted);">บาท</span>
          </div>
          <div style="margin-top:1.5rem; padding-top:1.5rem; border-top:1px dashed #ccc;">
            <p class="text-sm text-muted">หรือโอนเข้าบัญชีโดยตรง</p>
            <p style="font-size:1.2rem; font-weight:600; letter-spacing:1px;"><?= e(PROMPTPAY_NUMBER) ?></p>
          </div>
        </div>

        <!-- File Upload -->
        <div style="display:flex; flex-direction:column; justify-content:center;">
          <div class="upload-zone mb-2" id="upload_dropzone">
            <span class="upload-icon">🧾</span>
            <div style="font-weight:600; font-size:1.1rem; color:var(--clr-text); margin-bottom:0.25rem;">คลิกเพื่ออัปโหลดสลิปโอนเงิน</div>
            <div class="text-sm text-muted">หรือลากไฟล์ภาพ (JPG, PNG) มาวางที่นี่</div>
            <input type="file" id="slip" name="slip" accept=".jpg,.jpeg,.png,.webp" required onchange="updateFileName(this)">
          </div>
          <div id="file_name_display" class="text-center text-sm text-accent mb-3" style="font-weight:600; min-height:20px;"></div>
          
          <button class="btn btn--primary btn--lg btn--full" type="submit" style="font-size:1.2rem; padding:1rem; box-shadow:0 8px 20px rgba(201,151,58,0.3);">
            ยืนยันการแจ้งโอนเงิน
          </button>
        </div>
      </div>

    </form>
  <?php endif; ?>

</div>
</main>

<script>
// จัดการ Active State ของ Card
function selectCard(element) {
  // ล้างคลาส selected ออกจากทุกการ์ด
  document.querySelectorAll('.pkg-card').forEach(card => card.classList.remove('selected'));
  // เพิ่มคลาส selected ให้การ์ดที่ถูกคลิก
  element.classList.add('selected');
}

// อัปเดตราคาตอนสลับแพ็กเกจ
function updateQR() {
    const selected = document.querySelector('input[name="package"]:checked');
    if (!selected) return;
    
    const price = parseFloat(selected.getAttribute('data-price')).toFixed(2);
    document.getElementById('display_amount').innerText = price;
}

// อัปเดตชื่อไฟล์ตอนอัปโหลด
function updateFileName(input) {
  const display = document.getElementById('file_name_display');
  if (input.files && input.files.length > 0) {
    display.innerText = "📁 ไฟล์ที่เลือก: " + input.files[0].name;
    document.getElementById('upload_dropzone').style.borderColor = 'var(--clr-jade)';
    document.getElementById('upload_dropzone').style.background = 'rgba(74, 124, 106, 0.05)';
  } else {
    display.innerText = "";
    document.getElementById('upload_dropzone').style.borderColor = 'var(--clr-accent)';
  }
}
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
