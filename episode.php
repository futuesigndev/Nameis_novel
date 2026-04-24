<?php
// episode.php — Two-in-One: Video + Text พร้อม Tier-based Coin Unlock
require_once __DIR__ . '/config.php';

$ep_id = (int) ($_GET['id'] ?? 0);
if (!$ep_id) redirect('/');

$stmt = db()->prepare(
    'SELECT e.*, s.title AS series_title, s.slug AS series_slug, s.id AS series_id, s.hosting_type
     FROM episodes e JOIN series s ON s.id = e.series_id
     WHERE e.id = ? AND e.published_at IS NOT NULL LIMIT 1'
);
$stmt->execute([$ep_id]);
$ep = $stmt->fetch();
if (!$ep) { http_response_code(404); echo '404 Not Found'; exit; }

$member = current_member();

// ── ตรวจสิทธิ์แยกตาม content_type ─────────────────────────
$can_text  = !$ep['is_premium'];
$can_video = !$ep['is_premium'];
if ($member) {
    $can_text  = member_can_access_episode($member, $ep, 'text');
    $can_video = member_can_access_episode($member, $ep, 'video');
}

// ── POST: ใช้เหรียญปลดล็อก (AJAX-friendly — รับ JSON ด้วย) ────
$unlock_msg  = '';
$unlock_ok   = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_unlock']) && $member) {
    csrf_verify();
    $req_type = $_POST['unlock_type'] ?? 'text';   // text | video | both
    if (!in_array($req_type, ['text', 'video', 'both'])) $req_type = 'text';

    $cost = get_coin_price($ep, $req_type);

    if ($member['coins'] < $cost) {
        $unlock_msg = "error:เหรียญไม่พอ — มี {$member['coins']} เหรียญ ต้องใช้ {$cost} เหรียญ";
    } elseif (spend_coins($member['id'], $ep['id'], $cost, $req_type)) {
        $member['coins'] -= $cost;
        if ($req_type === 'text' || $req_type === 'both') $can_text  = true;
        if ($req_type === 'video'|| $req_type === 'both') $can_video = true;
        $unlock_ok  = true;
        $unlock_msg = "ok:ปลดล็อก [{$req_type}] สำเร็จ! ใช้ {$cost} เหรียญ";
    }
}

// บันทึก progress ถ้าเข้าถึงได้อย่างน้อยหนึ่ง type
if ($member && ($can_text || $can_video)) {
    db()->prepare(
        'INSERT INTO watch_progress (member_id, episode_id) VALUES (?,?)
         ON DUPLICATE KEY UPDATE watched_at = NOW()'
    )->execute([$member['id'], $ep['id']]);

    // ── ระบบ "รวยน้ำใจ" (Kindness Logic) ──
    // ถ้ามีบัตรผ่าน (Tier != free) และดูวิดีโอได้ -> ปลดล็อกวิดีโอถาวรให้ทันที
    if ($member['tier'] !== 'free' && $can_video && !empty($ep['youtube_video_id'])) {
        db()->prepare(
            'INSERT IGNORE INTO episode_unlocks (member_id, episode_id, unlock_type, coins_spent)
             VALUES (?, ?, "video", 0)'
        )->execute([$member['id'], $ep['id']]);
    }
}

// ดึงตอนก่อน/หลัง
$prev = db()->prepare('SELECT id, episode_number FROM episodes WHERE series_id=? AND episode_number<? AND published_at IS NOT NULL ORDER BY episode_number DESC LIMIT 1');
$prev->execute([$ep['series_id'], $ep['episode_number']]);
$prev = $prev->fetch();

$next = db()->prepare('SELECT id, episode_number FROM episodes WHERE series_id=? AND episode_number>? AND published_at IS NOT NULL ORDER BY episode_number ASC LIMIT 1');
$next->execute([$ep['series_id'], $ep['episode_number']]);
$next = $next->fetch();

// SEO
$ep_label_seo = format_ep_number($ep['episode_number']);
$page_title = $ep['series_title'] . ' ' . $ep_label_seo . ' — ' . $ep['title'];
$meta_desc  = $ep['summary'] ? mb_substr($ep['summary'], 0, 155)
    : mb_substr($ep['series_title'] . ' ตอน ' . $ep['episode_number'] . ' ที่ NameIsNovel', 0, 155);

require_once __DIR__ . '/includes/header.php';
?>
<main>
<div class="container--narrow" style="padding-top:1.5rem;padding-bottom:4rem;">

  <!-- Breadcrumb -->
  <p class="text-muted text-sm mb-2">
    <a href="<?= SITE_URL ?>/">หน้าแรก</a> /
    <a href="<?= SITE_URL ?>/series.php?slug=<?= e($ep['series_slug']) ?>"><?= e($ep['series_title']) ?></a> /
    <?= format_ep_number($ep['episode_number']) ?>
  </p>

  <?php 
    $prefix = format_ep_number($ep['episode_number']) . " : ";
  ?>
  <h1 style="font-size:1.5rem;margin-bottom:.25rem;"><?= $prefix . e($ep['title']) ?></h1>

  <?php if ($member): ?>
    <p class="text-muted text-sm mb-3">🪙 เหรียญคงเหลือ: <strong><?= number_format($member['coins']) ?></strong></p>
  <?php else: ?>
    <p class="text-muted text-sm mb-3">ตอนที่ <?= $ep['episode_number'] ?></p>
  <?php endif; ?>

  <?php if ($unlock_msg): ?>
    <div class="alert alert--<?= $unlock_ok ? 'success' : 'error' ?>">
      🪙 <?= e(substr($unlock_msg, strpos($unlock_msg,':')+1)) ?>
    </div>
  <?php endif; ?>

  <!-- ════ VIDEO ZONE ════ -->
  <?php if (!empty($ep['youtube_video_id'])): ?>
    <?php if ($can_video): ?>
      <div class="video-wrapper mb-1" id="video-zone">
        <?php if (($ep['hosting_type'] ?? '') === 'youtube_group'): ?>
          <div style="background:#0d0a07;border-radius:var(--r-md);aspect-ratio:16/9;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:.75rem;padding:2rem;text-align:center;">
            <span style="font-size:3rem;">📺</span>
            <p style="color:#fff;font-size:1.1rem;line-height:1.6;">วิดีโอ YouTube Private<br>สามารถรับชมได้ผ่านอีเมล Gmail ของคุณครับ</p>
            <a href="https://youtu.be/<?= e($ep['youtube_video_id']) ?>" target="_blank" class="btn btn--primary mt-1">▶️ คลิกเพื่อเปิดดูใน YouTube</a>
          </div>
        <?php else: ?>
          <iframe id="yt-player"
                  src="<?= yt_embed_url($ep['youtube_video_id']) ?>"
                  title="<?= e($ep['title']) ?>"
                  frameborder="0"
                  allow="accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture"
                  allowfullscreen></iframe>
        <?php endif; ?>
      </div>
    <?php else: ?>
    <!-- Video Locked -->
    <div id="video-lock" style="background:#0d0a07;border-radius:var(--r-md);aspect-ratio:16/9;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:.75rem;margin-bottom:.25rem;">
      <span style="font-size:2rem;">🎬🔒</span>
      <p style="color:#c0b8ae;font-size:.9rem;">Video ล็อกอยู่</p>
      <?php if ($member): ?>
        <?php $price_v = get_coin_price($ep, 'video'); $price_b = get_coin_price($ep, 'both'); ?>
        <div class="flex gap-1">
          <button class="btn btn--primary btn--sm" onclick="confirmUnlock('video',<?= $price_v ?>)">
            🪙 <?= $price_v ?> ปลด Video
          </button>
          <?php if (!$can_text): ?>
          <button class="btn btn--ghost btn--sm" style="color:#ffe082;border-color:#ffe082;" onclick="confirmUnlock('both',<?= $price_b ?>)">
            🪙 <?= $price_b ?> ปลด Text+Video
          </button>
          <?php endif; ?>
        </div>
      <?php else: ?>
        <a href="<?= SITE_URL ?>/login.php" class="btn btn--ghost btn--sm" style="color:#fff;border-color:#fff;">Login เพื่อปลดล็อก</a>
      <?php endif; ?>
    </div>
    <?php endif; ?>
    <hr class="divider">
  <?php endif; ?>

  <!-- ════ TEXT ZONE ════ -->
  <?php if ($can_text): ?>
  <!-- Tools Bar -->
  <div class="flex" style="justify-content:flex-end; gap:0.5rem; margin-bottom:1rem;">
    <button class="btn btn--secondary btn--sm" onclick="changeFontSize(-1)" title="ลดขนาดตัวอักษร">A-</button>
    <button class="btn btn--secondary btn--sm" onclick="changeFontSize(1)" title="เพิ่มขนาดตัวอักษร">A+</button>
    <button class="btn btn--ghost btn--sm" onclick="resetFontSize()" title="คืนค่าเดิม">รีเซ็ต</button>
  </div>

  <div class="novel-text anticopy-zone" id="text-content" style="padding: 0 1rem;">
    <?php
      $txt = $ep['text_content'] ?? '';
      
      // ลายน้ำล่องหน (Selenium มองเห็น แต่คนอ่านมองไม่เห็น)
      $poisons = [
          '<span style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;"> [อ่านนิยายฟรีได้ที่ NameIsNovel] </span>',
          '<span style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;"> (ห้ามคัดลอกเนื้อหาเด็ดขาด) </span>',
          '<span style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;"> [Source: NameIsNovel] </span>',
          '<span style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;"> (ถ้าบอทดูดไปขอให้เซิร์ฟเวอร์บึ้ม) </span>'
      ];

      if (strpos($txt, '<p>') === false && strpos($txt, '<br') === false) {
          // คำที่ใช้แทรกลายน้ำ (Level 1.5)
          $target_words = ['และ', 'เป็น', 'เขา', 'ที่', 'ว่า', 'ได้', 'มี'];
          $word_watermark = '<span style="font-size:0;position:absolute;left:-9999px;">(@NameIsNovel)</span>';

          $paragraphs = preg_split('/\n\s*\n/', trim($txt));
          
          // สุ่มตำแหน่งย่อหน้าที่จะวางกับดักหนู (Honeypot) 1 จุดต่อ 1 ตอน
          $trap_index = rand(0, count($paragraphs) - 1);

          foreach ($paragraphs as $i => $p) {
              $clean_p = e(trim($p));
              
              // Level 1.5: แทรกจดหมายรัก (ลายน้ำ) หลังคำทั่วไป
              foreach ($target_words as $w) {
                  $clean_p = str_replace($w, $w . $word_watermark, $clean_p);
              }

              // Level 1: วางยาพิษท้าย/หัวประโยค (50%)
              if (rand(1, 100) <= 50) {
                  $poison = $poisons[array_rand($poisons)];
                  if (rand(0, 1) === 1) {
                      $clean_p = $poison . $clean_p;
                  } else {
                      $clean_p = $clean_p . $poison;
                  }
              }

              // Level 2: วางกับดักหนู (Honeypot) ในย่อหน้าที่สุ่มไว้
              if ($i === $trap_index) {
                  $trap_link = '<a href="' . SITE_URL . '/trap.php" style="position:absolute;left:-9999px;width:1px;height:1px;overflow:hidden;">อ่านตอนต่อไปฟรี</a>';
                  $clean_p .= $trap_link;
              }

              // จัดย่อหน้าให้เหมือนหนังสือนิยาย
              echo '<p style="text-indent:2.5em; margin-bottom:1.5em; text-align:justify;">' . nl2br($clean_p) . '</p>';
          }
      } else {
          echo $txt;
      }
    ?>
  </div>
  <?php else: ?>
  <!-- Text Locked -->
  <div id="text-lock" style="position:relative; border-radius:var(--r-md); overflow:hidden; margin-bottom:2rem; border:1px solid var(--clr-border); background:var(--clr-surface); box-shadow:0 4px 20px rgba(0,0,0,0.05);">
    <div style="filter:blur(6px); opacity:0.6; pointer-events:none; padding:2.5rem; max-height:400px; overflow:hidden; font-family:'Noto Serif Thai',serif; line-height:2; color:var(--clr-text); font-size:1.1rem; text-align:justify;">
      <?= nl2br(e(mb_substr(strip_tags($ep['text_content'] ?? str_repeat('เนื้อหานิยายตอนสมมติเพื่อการแสดงผลในส่วนที่ถูกล็อก ', 50)), 0, 1000))) ?>...
    </div>
    <div style="position:absolute; inset:0; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:1.25rem; background:linear-gradient(to bottom, transparent 0%, var(--clr-surface) 75%); padding:2.5rem; text-align:center;">
      <span style="font-size:3rem; filter: drop-shadow(0 2px 5px rgba(0,0,0,0.1));">🔒</span>
      <h3 style="font-weight:700; margin:0; font-size:1.6rem; color:var(--clr-text);">ปลดล็อกเพื่ออ่านเนื้อหาฉบับเต็ม</h3>
      <p class="text-muted" style="max-width:400px; line-height:1.5;">เนื้อหาตอนนี้สงวนสิทธิ์เฉพาะผู้ที่เป็นสมาชิกเท่านั้น กรุณาเข้าสู่ระบบหรือใช้เหรียญเพื่อปลดล็อก</p>
      
      <?php if ($member): ?>
        <?php $price_t = get_coin_price($ep, 'text'); $price_b = get_coin_price($ep, 'both'); ?>
        <div class="flex gap-1" style="margin-top:1rem; flex-wrap:wrap; justify-content:center;">
          <button class="btn btn--primary" onclick="confirmUnlock('text',<?= $price_t ?>)" style="padding:.75rem 2rem;">
            🪙 ใช้ <?= $price_t ?> เหรียญ ปลดล็อกตอน
          </button>
          <?php if (!$can_video && !empty($ep['youtube_video_id'])): ?>
          <button class="btn btn--ghost" onclick="confirmUnlock('both',<?= $price_b ?>)">
            🪙 <?= $price_b ?> ปลดล็อกทั้ง Text + Video
          </button>
          <?php endif; ?>
        </div>
        <p class="text-muted text-sm mt-1">หรือ <a href="<?= SITE_URL ?>/pricing.php?tab=pass" style="color:var(--clr-accent);font-weight:600;">สมัครแพ็กเกจบัตรผ่าน</a> เพื่ออ่านได้ไม่จำกัด</p>
      <?php else: ?>
        <a href="<?= SITE_URL ?>/login.php" class="btn btn--primary" style="padding:.75rem 2.5rem; font-size:1.1rem; margin-top:.5rem;">เข้าสู่ระบบเพื่อปลดล็อก</a>
      <?php endif; ?>
    </div>
  </div>

  <?php endif; ?>

  <!-- ── NAVIGATION ── -->
  <hr class="divider" style="margin: 2rem 0;">
  <div class="flex" style="justify-content:space-between; gap:1rem; flex-wrap:wrap; background:var(--clr-surface); padding:1rem 1.5rem; border-radius:var(--r-md); border:1px solid var(--clr-border);">
    <div style="flex:1;">
      <?php if ($prev): ?>
        <a href="<?= SITE_URL ?>/episode.php?id=<?= $prev['id'] ?>" class="btn btn--ghost">← ตอนที่ <?= format_ep_number($prev['episode_number']) ?></a>
      <?php endif; ?>
    </div>
    
    <div style="flex:1; text-align:center;">
      <a href="<?= SITE_URL ?>/series.php?slug=<?= e($ep['series_slug']) ?>" class="btn btn--secondary">📚 สารบัญทุกตอน</a>
    </div>

    <div style="flex:1; text-align:right;">
      <?php if ($next): ?>
        <a href="<?= SITE_URL ?>/episode.php?id=<?= $next['id'] ?>" class="btn btn--primary">ตอนที่ <?= format_ep_number($next['episode_number']) ?> →</a>
      <?php endif; ?>
    </div>
  </div>


</div>

<!-- ── Unlock Confirm Form (hidden) ── -->
<?php if ($member && $ep['is_premium']): ?>
<form id="unlock-form" method="post" style="display:none;">
  <input type="hidden" name="csrf_token"   value="<?= csrf_token() ?>">
  <input type="hidden" name="action_unlock" value="1">
  <input type="hidden" name="unlock_type"   id="unlock-type-input" value="">
</form>

<script>
function confirmUnlock(type, cost) {
  var labels = {text:'Text (อ่านนิยาย)', video:'Video (ดูวิดีโอ)', both:'Text + Video'};
  var balance = <?= (int)$member['coins'] ?>;
  if (balance < cost) {
    alert('เหรียญไม่พอ! ท่านมี ' + balance + ' เหรียญ ต้องใช้ ' + cost + ' เหรียญ\nคลิก OK เพื่อไปเติมเหรียญ');
    window.location.href = '<?= SITE_URL ?>/pricing.php?tab=coins';
    return;
  }
  if (confirm('ใช้ ' + cost + ' เหรียญ เพื่อปลดล็อก\n"' + labels[type] + '"\nตอนที่ <?= $ep['episode_number'] ?>: <?= addslashes($ep['title']) ?>\n\nอ่านได้ตลอดกาล ✅')) {
    document.getElementById('unlock-type-input').value = type;
    document.getElementById('unlock-form').submit();
  }
}
</script>
<?php endif; ?>

<script>
// ── ระบบปรับขนาดตัวอักษร ──
const contentDiv = document.getElementById('text-content');
let currentScale = parseFloat(localStorage.getItem('novelFontSize')) || 1.1;

function applyFontSize() {
  if(contentDiv) contentDiv.style.fontSize = currentScale + 'rem';
}

function changeFontSize(step) {
  currentScale += (step * 0.1);
  if(currentScale < 0.8) currentScale = 0.8;
  if(currentScale > 2.0) currentScale = 2.0;
  localStorage.setItem('novelFontSize', currentScale.toFixed(2));
  applyFontSize();
}

function resetFontSize() {
  currentScale = 1.1;
  localStorage.setItem('novelFontSize', currentScale.toFixed(2));
  applyFontSize();
}

// โหลดค่าตอนเปิดหน้า
document.addEventListener('DOMContentLoaded', applyFontSize);

// ── ระบบป้องกันการ Copy (Anti-Copy) ──
const isPremium = <?= $ep['is_premium'] ? 'true' : 'false' ?>;

// บล็อก Right Click (Context Menu)
document.addEventListener('contextmenu', event => event.preventDefault());

// บล็อกลากคลุมข้อความ
document.addEventListener('selectstart', event => event.preventDefault());

// บล็อก Keyboard Shortcuts (Ctrl+C, Ctrl+A, Ctrl+X, Ctrl+P, F12, Ctrl+Shift+I)
document.addEventListener('keydown', event => {
    // F12 หรือ Ctrl+Shift+I (DevTools)
    if (event.key === 'F12' || (event.ctrlKey && event.shiftKey && event.key === 'I')) {
        event.preventDefault();
        return false;
    }
    // Ctrl+C, Ctrl+A, Ctrl+X, Ctrl+P, Ctrl+S
    if (event.ctrlKey || event.metaKey) {
        const blockedKeys = ['c', 'a', 'x', 'p', 's'];
        if (blockedKeys.includes(event.key.toLowerCase())) {
            event.preventDefault();
            return false;
        }
    }
});

// เคลียร์ Clipboard ถ้ามีการกด Copy ติดมาได้
document.addEventListener('copy', event => {
    event.clipboardData.setData('text/plain', '❌ ไม่อนุญาตให้คัดลอกเนื้อหานิยายจาก NameIsNovel ครับ');
    event.preventDefault();
});
</script>

<style>
/* CSS ป้องกันการคลุมดำสำหรับมือถือและ PC */
body {
    -webkit-touch-callout: none; /* iOS Safari */
    -webkit-user-select: none;   /* Safari */
    -khtml-user-select: none;    /* Konqueror HTML */
    -moz-user-select: none;      /* Old versions of Firefox */
    -ms-user-select: none;       /* Internet Explorer/Edge */
    user-select: none;           /* Non-prefixed version */
}
/* ยกเว้นให้กล่องข้อความ input ใช้งานได้ปกติ */
input, textarea {
    -webkit-user-select: text;
    user-select: text;
}
</style>

</main>
<?php require_once __DIR__ . '/includes/footer.php'; ?>
