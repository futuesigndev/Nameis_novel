<?php
// admin/ad_packages.php — จัดการแพ็กเกจราคา (Unified Pricing Management)
require_once __DIR__ . '/../config.php';
$admin = require_login('/login.php');
if (!$admin['is_admin']) { http_response_code(403); exit('Access denied'); }

$db = db();
$msg = '';
$err = '';

// ── POST: บันทึก System Settings (Coin Default Prices) ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_save_settings'])) {
    csrf_verify();
    $t_price = max(0, (int)$_POST['default_text_price']);
    $v_price = max(0, (int)$_POST['default_video_price']);
    $b_price = max(0, (int)$_POST['default_both_price']);

    $db->prepare("UPDATE system_settings SET setting_value=? WHERE setting_key='default_text_price'")->execute([$t_price]);
    $db->prepare("UPDATE system_settings SET setting_value=? WHERE setting_key='default_video_price'")->execute([$v_price]);
    $db->prepare("UPDATE system_settings SET setting_value=? WHERE setting_key='default_both_price'")->execute([$b_price]);
    $msg = '✅ บันทึกราคาเหรียญพื้นฐานเรียบร้อย';
}

// ── POST: เพิ่ม/แก้ไข Subscription Plan ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_save_plan'])) {
    csrf_verify();
    $id = (int)($_POST['plan_id'] ?? 0);
    $name = trim($_POST['name']);
    $price = (float)$_POST['price'];
    $orig_price = (float)$_POST['original_price'];
    if ($orig_price <= 0) $orig_price = null;
    $days = (int)$_POST['days'];
    $tier = $_POST['tier'] ?? 'vip';
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id) {
        $db->prepare("UPDATE subscription_plans SET name=?, price=?, original_price=?, days=?, tier=?, is_active=? WHERE id=?")
           ->execute([$name, $price, $orig_price, $days, $tier, $is_active, $id]);
        $msg = '✅ อัปเดตแพ็กเกจสมาชิกเรียบร้อย';
    } else {
        $db->prepare("INSERT INTO subscription_plans (name, price, original_price, days, tier, is_active) VALUES (?,?,?,?,?,?)")
           ->execute([$name, $price, $orig_price, $days, $tier, $is_active]);
        $msg = '✅ เพิ่มแพ็กเกจสมาชิกใหม่เรียบร้อย';
    }
}

// ── POST: เพิ่ม/แก้ไข Coin Package ──
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_save_coin'])) {
    csrf_verify();
    $id = (int)($_POST['coin_id'] ?? 0);
    $name = trim($_POST['name']);
    $price = (float)$_POST['price'];
    $coins = (int)$_POST['coins_granted'];
    $is_active = isset($_POST['is_active']) ? 1 : 0;

    if ($id) {
        $db->prepare("UPDATE coin_packages SET name=?, price=?, coins_granted=?, is_active=? WHERE id=?")
           ->execute([$name, $price, $coins, $is_active, $id]);
        $msg = '✅ อัปเดตแพ็กเกจเหรียญเรียบร้อย';
    } else {
        $db->prepare("INSERT INTO coin_packages (name, price, coins_granted, is_active) VALUES (?,?,?,?)")
           ->execute([$name, $price, $coins, $is_active]);
        $msg = '✅ เพิ่มแพ็กเกจเหรียญใหม่เรียบร้อย';
    }
}

// ── Fetch Data ──
$def_text = get_system_setting('default_text_price', 1);
$def_video = get_system_setting('default_video_price', 2);
$def_both = get_system_setting('default_both_price', 3);

$plans = get_subscription_plans(false);
$coin_pkgs = get_coin_packages(false);

$page_title = 'Admin — Package & Pricing';
require_once __DIR__ . '/../includes/header.php';
?>
<main>
<div class="container" style="padding-top:2rem;padding-bottom:4rem;">
  <div class="flex" style="justify-content:space-between;align-items:center;margin-bottom:1.5rem;flex-wrap:wrap;gap:1rem;">
    <h1>💰 จัดการแพ็กเกจราคา (Pricing Management)</h1>
    <a href="<?= SITE_URL ?>/admin/ad_index.php" class="btn btn--secondary btn--sm">← Dashboard</a>
  </div>

  <?php if ($msg): ?><div class="alert alert--success mb-3"><?= e($msg) ?></div><?php endif; ?>

  <!-- ส่วนที่ 1: การจัดการราคาอ่านนิยาย (Coin System) -->
  <div class="card mb-3">
    <div class="card__body">
      <h2>ส่วนที่ 1: ตั้งค่าราคาเริ่มต้นต่อตอน (Default Coin Price)</h2>
      <p class="text-sm text-muted mb-2">เมื่อสร้างตอนใหม่ ระบบจะดึงค่าเหล่านี้ไปใช้เป็นราคาเริ่มต้น</p>
      <form method="post" class="flex gap-2" style="flex-wrap:wrap; align-items:flex-end;">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action_save_settings" value="1">
        
        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label">อ่านนิยาย (Text)</label>
          <div class="flex gap-1" style="align-items:center;">
             <input type="number" name="default_text_price" class="form-control" style="width:100px;" value="<?= $def_text ?>" min="0"> เหรียญ
          </div>
        </div>
        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label">ดูวิดีโอ (Video)</label>
          <div class="flex gap-1" style="align-items:center;">
             <input type="number" name="default_video_price" class="form-control" style="width:100px;" value="<?= $def_video ?>" min="0"> เหรียญ
          </div>
        </div>
        <div class="form-group" style="margin-bottom:0;">
          <label class="form-label">เหมาทั้งคู่ (Both)</label>
          <div class="flex gap-1" style="align-items:center;">
             <input type="number" name="default_both_price" class="form-control" style="width:100px;" value="<?= $def_both ?>" min="0"> เหรียญ
          </div>
        </div>
        <button class="btn btn--primary" type="submit">💾 บันทึกการตั้งค่า</button>
      </form>
    </div>
  </div>

  <!-- ส่วนที่ 2: แพ็กเกจสมาชิกรายเดือน -->
  <div class="card mb-3">
    <div class="card__body">
      <div class="flex" style="justify-content:space-between; align-items:center; margin-bottom:1rem;">
        <h2>ส่วนที่ 2: แพ็กเกจสมาชิกรายเดือน (สำหรับดูวิดีโอเท่านั้น)</h2>
        <button type="button" class="btn btn--secondary btn--sm" onclick="openPlanModal()">➕ เพิ่มแพ็กเกจใหม่</button>
      </div>
      
      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>ID</th><th>ชื่อแพ็กเกจ</th><th>ราคา(บาท)</th><th>ราคาเดิม(ขีดฆ่า)</th><th>ประหยัด</th><th>ระยะเวลา</th><th>Tier</th><th>สถานะ</th><th>จัดการ</th></tr>
          </thead>
          <tbody>
            <?php foreach ($plans as $p): ?>
            <tr>
              <td><?= $p['id'] ?></td>
              <td><?= e($p['name']) ?></td>
              <td style="color:var(--clr-jade); font-weight:bold;"><?= number_format($p['price'], 2) ?></td>
              <td class="text-muted"><strike><?= $p['original_price'] ? number_format($p['original_price'], 2) : '-' ?></strike></td>
              <td style="color:var(--clr-accent); font-weight:bold;">
                <?php 
                if ($p['original_price'] > 0 && $p['original_price'] > $p['price']) {
                    $save = (($p['original_price'] - $p['price']) / $p['original_price']) * 100;
                    echo "ลด " . round($save) . "%";
                } else {
                    echo "-";
                }
                ?>
              </td>
              <td><?= $p['days'] ?> วัน</td>
              <td><?= TIER_LABELS[$p['tier']] ?? $p['tier'] ?></td>
              <td>
                <span class="badge <?= $p['is_active'] ? 'badge--approved' : 'badge--rejected' ?>">
                  <?= $p['is_active'] ? 'เปิดใช้งาน' : 'ปิด' ?>
                </span>
              </td>
              <td>
                <button type="button" class="btn btn--ghost btn--sm" onclick='openPlanModal(<?= json_encode($p) ?>)'>✏️ แก้ไข</button>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- ส่วนที่ 3: แพ็กเกจเติมเหรียญ -->
  <div class="card mb-3">
    <div class="card__body">
      <div class="flex" style="justify-content:space-between; align-items:center; margin-bottom:1rem;">
        <h2>ส่วนที่ 3: แพ็กเกจเติมเหรียญ (สำหรับอ่านนิยายเท่านั้น)</h2>
        <button type="button" class="btn btn--secondary btn--sm" onclick="openCoinModal()">➕ เพิ่มแพ็กเกจเติมเงิน</button>
      </div>
      
      <div class="table-wrap">
        <table>
          <thead>
            <tr><th>ID</th><th>ชื่อแพ็กเกจ</th><th>ราคา(บาท)</th><th>เหรียญที่ได้รับ</th><th>สถานะ</th><th>จัดการ</th></tr>
          </thead>
          <tbody>
            <?php foreach ($coin_pkgs as $c): ?>
            <tr>
              <td><?= $c['id'] ?></td>
              <td><?= e($c['name']) ?></td>
              <td style="color:var(--clr-jade); font-weight:bold;"><?= number_format($c['price'], 2) ?></td>
              <td><?= number_format($c['coins_granted']) ?> 🪙</td>
              <td>
                <span class="badge <?= $c['is_active'] ? 'badge--approved' : 'badge--rejected' ?>">
                  <?= $c['is_active'] ? 'เปิดใช้งาน' : 'ปิด' ?>
                </span>
              </td>
              <td>
                <button type="button" class="btn btn--ghost btn--sm" onclick='openCoinModal(<?= json_encode($c) ?>)'>✏️ แก้ไข</button>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
  </div>

  <!-- ส่วนที่ 4: ลิงก์ไป Series Bundle -->
  <div class="card">
    <div class="card__body flex" style="justify-content:space-between; align-items:center;">
        <div>
            <h2>ส่วนที่ 4: ระบบเหมาตอน (Series Bundle)</h2>
            <p class="text-sm text-muted">แพ็กเกจเหมาซื้อนิยายเป็นช่วงตอน (เช่น เหมาตอนที่ 1-100)</p>
        </div>
        <a href="<?= SITE_URL ?>/admin/ad_bundles.php" class="btn btn--primary">ไปที่หน้าจัดการ Series Bundle →</a>
    </div>
  </div>

</div>
</main>

<style>
dialog {
    margin: auto;
    box-shadow: 0 10px 25px rgba(0,0,0,0.2);
}
dialog::backdrop {
    background: rgba(0, 0, 0, 0.5);
    backdrop-filter: blur(4px);
}
</style>

<!-- Modal: Plan -->
<dialog id="planModal" style="padding:1.5rem; border:none; border-radius:var(--r-md); background:var(--clr-bg-alt); max-width:500px; width:100%; color:var(--clr-text);">
  <form method="post">
    <h2 id="planModalTitle" class="mb-2">เพิ่มแพ็กเกจสมาชิก</h2>
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <input type="hidden" name="action_save_plan" value="1">
    <input type="hidden" name="plan_id" id="plan_id" value="">
    
    <div class="form-group">
      <label class="form-label">ชื่อแพ็กเกจ</label>
      <input type="text" name="name" id="plan_name" class="form-control" required>
    </div>
    
    <div class="grid grid--2" style="gap:1rem;">
        <div class="form-group">
          <label class="form-label">ราคาขายจริง (บาท)</label>
          <input type="number" name="price" id="plan_price" class="form-control" step="0.01" required>
        </div>
        <div class="form-group">
          <label class="form-label">ราคาเดิม (สำหรับขีดฆ่า) *เว้นว่างได้</label>
          <input type="number" name="original_price" id="plan_orig_price" class="form-control" step="0.01">
        </div>
    </div>
    
    <div class="grid grid--2" style="gap:1rem;">
        <div class="form-group">
          <label class="form-label">ระยะเวลา (วัน)</label>
          <input type="number" name="days" id="plan_days" class="form-control" required>
        </div>
        <div class="form-group">
          <label class="form-label">Tier ที่ได้รับ</label>
          <select name="tier" id="plan_tier" class="form-control">
            <option value="master">ผู้อาวุโส (Master)</option>
            <option value="vip">ศิษย์สายตรง (VIP)</option>
            <option value="premium">ศิษย์สายใน (Premium)</option>
            <option value="free">ศิษย์สายนอก (Free)</option>
          </select>
        </div>
    </div>
    
    <div class="form-group flex gap-1" style="align-items:center;">
        <input type="checkbox" name="is_active" id="plan_active" value="1" checked>
        <label for="plan_active">เปิดใช้งานให้ User ซื้อได้ทันที</label>
    </div>
    
    <div class="flex gap-1 mt-2" style="justify-content:flex-end;">
      <button type="button" class="btn btn--ghost" onclick="document.getElementById('planModal').close()">ยกเลิก</button>
      <button type="submit" class="btn btn--primary">💾 บันทึก</button>
    </div>
  </form>
</dialog>

<!-- Modal: Coin Package -->
<dialog id="coinModal" style="padding:1.5rem; border:none; border-radius:var(--r-md); background:var(--clr-bg-alt); max-width:400px; width:100%; color:var(--clr-text);">
  <form method="post">
    <h2 id="coinModalTitle" class="mb-2">เพิ่มแพ็กเกจเติมเหรียญ</h2>
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <input type="hidden" name="action_save_coin" value="1">
    <input type="hidden" name="coin_id" id="coin_id" value="">
    
    <div class="form-group">
      <label class="form-label">ชื่อแพ็กเกจ (เช่น ถุงเงิน, หีบสมบัติ)</label>
      <input type="text" name="name" id="coin_name" class="form-control" required>
    </div>
    
    <div class="grid grid--2" style="gap:1rem;">
        <div class="form-group">
          <label class="form-label">ราคา (บาท)</label>
          <input type="number" name="price" id="coin_price" class="form-control" step="0.01" required>
        </div>
        <div class="form-group">
          <label class="form-label">เหรียญที่ได้</label>
          <input type="number" name="coins_granted" id="coin_granted" class="form-control" required>
        </div>
    </div>
    
    <div class="form-group flex gap-1" style="align-items:center;">
        <input type="checkbox" name="is_active" id="coin_active" value="1" checked>
        <label for="coin_active">เปิดใช้งาน</label>
    </div>
    
    <div class="flex gap-1 mt-2" style="justify-content:flex-end;">
      <button type="button" class="btn btn--ghost" onclick="document.getElementById('coinModal').close()">ยกเลิก</button>
      <button type="submit" class="btn btn--primary">💾 บันทึก</button>
    </div>
  </form>
</dialog>

<script>
function openPlanModal(data = null) {
    const d = document.getElementById('planModal');
    if(data) {
        document.getElementById('planModalTitle').innerText = 'แก้ไขแพ็กเกจสมาชิก';
        document.getElementById('plan_id').value = data.id;
        document.getElementById('plan_name').value = data.name;
        document.getElementById('plan_price').value = data.price;
        document.getElementById('plan_orig_price').value = data.original_price || '';
        document.getElementById('plan_days').value = data.days;
        document.getElementById('plan_tier').value = data.tier;
        document.getElementById('plan_active').checked = (data.is_active == 1);
    } else {
        document.getElementById('planModalTitle').innerText = 'เพิ่มแพ็กเกจสมาชิก';
        document.getElementById('plan_id').value = '';
        document.getElementById('plan_name').value = '';
        document.getElementById('plan_price').value = '';
        document.getElementById('plan_orig_price').value = '';
        document.getElementById('plan_days').value = 30;
        document.getElementById('plan_tier').value = 'vip';
        document.getElementById('plan_active').checked = true;
    }
    d.showModal();
}

function openCoinModal(data = null) {
    const d = document.getElementById('coinModal');
    if(data) {
        document.getElementById('coinModalTitle').innerText = 'แก้ไขแพ็กเกจเติมเหรียญ';
        document.getElementById('coin_id').value = data.id;
        document.getElementById('coin_name').value = data.name;
        document.getElementById('coin_price').value = data.price;
        document.getElementById('coin_granted').value = data.coins_granted;
        document.getElementById('coin_active').checked = (data.is_active == 1);
    } else {
        document.getElementById('coinModalTitle').innerText = 'เพิ่มแพ็กเกจเติมเหรียญ';
        document.getElementById('coin_id').value = '';
        document.getElementById('coin_name').value = '';
        document.getElementById('coin_price').value = '';
        document.getElementById('coin_granted').value = '';
        document.getElementById('coin_active').checked = true;
    }
    d.showModal();
}
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
