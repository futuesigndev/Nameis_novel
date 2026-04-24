<?php
// login.php — Register & Login (Premium Edition)
require_once __DIR__ . '/config.php';

// Redirect ถ้า login อยู่แล้ว
if (current_member()) {
  redirect('/member/dashboard.php');
}

$tab = $_GET['tab'] ?? 'login';   // login | register
$errors = [];
$ok = '';

// ── POST: LOGIN ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_login'])) {
  csrf_verify();
  $email = trim($_POST['email'] ?? '');
  $pass = $_POST['password'] ?? '';

  if (!$email || !$pass) {
    $errors[] = 'กรุณากรอกอีเมลและรหัสผ่าน';
  } else {
    $stmt = db()->prepare('SELECT id, password_hash, tier, is_admin FROM members WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $row = $stmt->fetch();

    if ($row && password_verify($pass, $row['password_hash'])) {
      $_SESSION['member_id'] = $row['id'];
      db()->prepare('UPDATE members SET last_login_at = NOW() WHERE id = ?')->execute([$row['id']]);
      redirect($row['is_admin'] ? '/admin/' : '/member/dashboard.php');
    } else {
      $errors[] = 'อีเมลหรือรหัสผ่านไม่ถูกต้อง';
    }
  }
  $tab = 'login';
}

// ── POST: REGISTER ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_register'])) {
  csrf_verify();
  $name = trim($_POST['display_name'] ?? '');
  $email = strtolower(trim($_POST['email'] ?? ''));
  $pass = $_POST['password'] ?? '';
  $pass2 = $_POST['password2'] ?? '';

  if (!$name || !$email || !$pass)
    $errors[] = 'กรุณากรอกข้อมูลให้ครบ';
  if (!filter_var($email, FILTER_VALIDATE_EMAIL))
    $errors[] = 'รูปแบบอีเมลไม่ถูกต้อง';
  if (!preg_match('/@gmail\.com$/i', $email))
    $errors[] = 'กรุณาใช้ @gmail.com เท่านั้น เพื่อสิทธิ์ดู YouTube Private';
  if (strlen($pass) < 8)
    $errors[] = 'รหัสผ่านต้องมีอย่างน้อย 8 ตัวอักษร';
  if ($pass !== $pass2)
    $errors[] = 'รหัสผ่านไม่ตรงกัน';

  if (!$errors) {
    // Check duplicate
    $stmt = db()->prepare('SELECT id FROM members WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    if ($stmt->fetch()) {
      $errors[] = 'อีเมลนี้ถูกใช้แล้ว';
    } else {
      $hash = password_hash($pass, PASSWORD_BCRYPT, ['cost' => 11]);
      $ins = db()->prepare('INSERT INTO members (email, password_hash, display_name) VALUES (?,?,?)');
      $ins->execute([$email, $hash, $name]);
      $_SESSION['member_id'] = db()->lastInsertId();
      redirect('/member/dashboard.php');
    }
  }
  $tab = 'register';
}

$page_title = 'เข้าสู่ระบบ / สมัครสมาชิก';
require_once __DIR__ . '/includes/header.php';
?>
<style>
  /* --- Auth Page Premium CSS --- */
  .auth-page {
    display: flex;
    align-items: center;
    justify-content: center;
    min-height: calc(100vh - 200px);
    padding: 4rem 1.5rem;
    background: var(--clr-bg);
    position: relative;
  }

  .auth-page::before {
    content: '';
    position: absolute;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: url('<?= SITE_URL ?>/assets/images/pattern.png') center/cover;
    opacity: 0.03;
    pointer-events: none;
  }

  .auth-card {
    width: 100%;
    max-width: 480px;
    background: var(--clr-surface);
    border-radius: 20px;
    border: 1px solid var(--clr-border);
    box-shadow: 0 10px 40px rgba(0, 0, 0, 0.08);
    overflow: hidden;
    position: relative;
    z-index: 2;
  }

  /* Auth Tabs */
  .auth-tabs {
    display: flex;
    background: var(--clr-surface2);
    border-bottom: 1px solid var(--clr-border);
  }

  .auth-tabs a {
    flex: 1;
    text-align: center;
    padding: 1.25rem 1rem;
    font-weight: 700;
    color: var(--clr-muted);
    text-decoration: none;
    font-size: 1.05rem;
    transition: all 0.2s ease;
    border-bottom: 3px solid transparent;
  }

  .auth-tabs a:hover {
    color: var(--clr-text);
    background: rgba(0, 0, 0, 0.02);
  }

  .auth-tabs a.active {
    color: var(--clr-accent);
    border-bottom-color: var(--clr-accent);
    background: var(--clr-surface);
  }

  /* Auth Body */
  .auth-card__body {
    padding: 2.5rem;
  }

  /* Forms */
  .form-group {
    margin-bottom: 1.5rem;
    text-align: left;
  }

  .form-label {
    display: block;
    font-weight: 600;
    margin-bottom: 0.5rem;
    color: var(--clr-text);
    font-size: 0.95rem;
  }

  .form-control {
    width: 100%;
    padding: 0.8rem 1rem;
    border: 1px solid var(--clr-border);
    border-radius: var(--r-sm);
    font-family: inherit;
    font-size: 1rem;
    background: var(--clr-bg);
    color: var(--clr-text);
    transition: all 0.2s ease;
  }

  .form-control:focus {
    outline: none;
    border-color: var(--clr-accent);
    box-shadow: 0 0 0 3px rgba(201, 151, 58, 0.15);
    background: var(--clr-surface);
  }

  /* Alert Boxes (Local override for Auth) */
  .alert {
    padding: 1rem 1.25rem;
    border-radius: var(--r-sm);
    margin-bottom: 1.5rem;
    font-size: 0.95rem;
    font-weight: 600;
    border-left: 4px solid transparent;
  }

  .alert--error {
    background: #fdf2f2;
    color: #c53030;
    border-left-color: #e53e3e;
  }

  .alert--success {
    background: #f0fdf4;
    color: #276749;
    border-left-color: #38a169;
  }
</style>

<main>
  <div class="auth-page">
    <div class="auth-card">

      <!-- Tabs -->
      <div class="auth-tabs">
        <a href="?tab=login" class="<?= $tab === 'login' ? 'active' : '' ?>">เข้าสู่ระบบ</a>
        <a href="?tab=register" class="<?= $tab === 'register' ? 'active' : '' ?>">สมัครสมาชิกใหม่</a>
      </div>

      <div class="auth-card__body">
          <?php foreach ($errors as $e): ?>
          <div class="alert alert--error"><?= e($e) ?></div>
          <?php endforeach; ?>
          <?php if ($ok): ?><div class="alert alert--success"><?= e($ok) ?>
          </div><?php endif; ?>

        <?php if ($tab === 'login'): ?>
          <!-- ── Login Form ── -->
          <h1 class="mb-4" style="font-size:1.8rem; text-align:center; color:var(--clr-text);">⚔️ เข้าสู่สำนัก</h1>
          <form method="post" action="?tab=login">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="action_login" value="1">

            <div class="form-group">
              <label class="form-label" for="login_email">อีเมล</label>
              <input class="form-control" type="email" id="login_email" name="email"
                value="<?= e($_POST['email'] ?? '') ?>" required autocomplete="email" placeholder="example@gmail.com">
            </div>

            <div class="form-group">
              <label class="form-label" for="login_pass">รหัสผ่าน</label>
              <input class="form-control" type="password" id="login_pass" name="password" required
                autocomplete="current-password" placeholder="••••••••">
            </div>

            <button class="btn btn--primary btn--full" type="submit"
              style="font-size:1.1rem; padding:1rem; margin-top:1rem; box-shadow: 0 4px 15px rgba(201,151,58,0.3);">
              เข้าสู่ระบบ
            </button>
          </form>

        <?php else: ?>
          <!-- ── Register Form ── -->
          <h1 class="mb-4" style="font-size:1.8rem; text-align:center; color:var(--clr-text);">🏮 สมัครเป็นศิษย์</h1>
          <form method="post" action="?tab=register">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="action_register" value="1">

            <div class="form-group">
              <label class="form-label" for="reg_name">ชื่อที่แสดงในระบบ</label>
              <input class="form-control" type="text" id="reg_name" name="display_name"
                value="<?= e($_POST['display_name'] ?? '') ?>" required maxlength="100"
                placeholder="ชื่อเล่น/ฉายาในสำนัก">
            </div>

            <div class="form-group">
              <label class="form-label" for="reg_email">อีเมล <span style="color:#e53e3e;">(ต้องเป็น @gmail ที่ใช้สมัคร
                  YouTube เท่านั้น)</span></label>
              <input class="form-control" type="email" id="reg_email" name="email" value="<?= e($_POST['email'] ?? '') ?>"
                required autocomplete="email" placeholder="yourname@gmail.com">
            </div>

            <div class="form-group">
              <label class="form-label" for="reg_pass">รหัสผ่าน</label>
              <input class="form-control" type="password" id="reg_pass" name="password" required
                autocomplete="new-password" placeholder="อย่างน้อย 8 ตัวอักษร">
            </div>

            <div class="form-group">
              <label class="form-label" for="reg_pass2">ยืนยันรหัสผ่านอีกครั้ง</label>
              <input class="form-control" type="password" id="reg_pass2" name="password2" required
                autocomplete="new-password" placeholder="พิมพ์ให้ตรงกัน">
            </div>

            <button class="btn btn--primary btn--full" type="submit"
              style="font-size:1.1rem; padding:1rem; margin-top:1rem; box-shadow: 0 4px 15px rgba(201,151,58,0.3);">
              ลงทะเบียนศิษย์สายนอก (ฟรี)
            </button>

            <p class="text-muted text-sm mt-3 text-center" style="line-height:1.5;">
              * การสมัครถือว่ายอมรับกฎของสำนัก<br>
              เป็นศิษย์สายนอกแล้วสามารถเลื่อนขั้นได้ภายหลัง
            </p>
          </form>
        <?php endif; ?>
 
         </div>
  </div>
  </div>
</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>