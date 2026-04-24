<?php
// watch.php — Video Library (User-facing)
require_once __DIR__ . '/config.php';
$member = require_login('/login.php');
$member = current_member(true); // บังคับรีเฟรชข้อมูลล่าสุดจาก DB
$db = db();

// ── Access check ──────────────────────────────────────────
$has_access = $member['is_admin']
    || ($member['tier'] !== 'free'
        && (!$member['tier_expires_at'] || strtotime($member['tier_expires_at']) > time()));

// ── Fetch all video series (Filtered by Group) ───────────
$is_admin = !empty($member['is_admin']);
$yt_group_id = (int)($member['yt_group_id'] ?? 0);


if ($is_admin) {
  $video_series = $db->query('SELECT id, title, slug FROM series WHERE content_type="video" ORDER BY id ASC')->fetchAll();
} elseif ($yt_group_id > 0) {
  // สมาชิกที่อยู่ในกลุ่ม: เห็นเฉพาะคลิปที่กลุ่มตัวเองมีสิทธิ์
  $sql_s = "SELECT DISTINCT s.id, s.title, s.slug 
        FROM series s 
        JOIN video_clips vc ON vc.series_id = s.id 
        JOIN group_video_links gvl ON gvl.clip_id = vc.id 
        WHERE s.content_type='video' AND vc.is_published = 1 AND gvl.group_id = ?
        ORDER BY s.id ASC";
  $stmt_s = $db->prepare($sql_s);
  $stmt_s->execute([$yt_group_id]);
  $video_series = $stmt_s->fetchAll();
} else {
  // ไม่มีสิทธิ์ (free หรือยังไม่ถูกจัดกลุ่ม): ไม่เห็นคลิปใดเลย (หรือจะเพิ่ม group public/demo ก็ได้)
  $video_series = [];
}

$filter_sid = (int)($_GET['series_id'] ?? 0);

// ── Fetch clips (Filtered by Group) ──────────────────────
$where_parts = ['vc.is_published = 1'];
$params      = [];


if (!$is_admin) {
  if ($yt_group_id > 0) {
    // สมาชิกที่อยู่ในกลุ่ม: เห็นเฉพาะคลิปที่กลุ่มตัวเองมีสิทธิ์
    $where_parts[] = "EXISTS (SELECT 1 FROM group_video_links gvl WHERE gvl.clip_id = vc.id AND gvl.group_id = ?)";
    $params[] = $yt_group_id;
  } else {
    // ไม่มีสิทธิ์: ไม่เห็นคลิปใดเลย (หรือจะเพิ่ม group public/demo ก็ได้)
    $where_parts[] = "0"; // always false
  }
}

if ($filter_sid) {
    $where_parts[] = 'vc.series_id = ?';
    $params[]      = $filter_sid;
}
$where_sql = 'WHERE ' . implode(' AND ', $where_parts);

$sort   = in_array($_GET['sort']??'', ['asc','title']) ? $_GET['sort'] : 'desc';
$order  = match($sort) {
    'asc'   => 'vc.clip_date ASC, vc.id ASC',
    'title' => 'vc.title ASC',
    default => 'vc.id DESC',
};
$page   = max(1,(int)($_GET['page']??1));
$limit  = 20;

// Count
$cnt = $db->prepare("SELECT COUNT(*) FROM video_clips vc {$where_sql}");
$cnt->execute($params); $total = (int)$cnt->fetchColumn();
$total_pages = max(1, ceil($total/$limit));
$page = min($page, $total_pages);
$offset = ($page-1)*$limit;

$clips = $db->prepare("
    SELECT vc.*, s.title AS series_title, s.slug AS series_slug
    FROM video_clips vc
    JOIN series s ON s.id = vc.series_id
    {$where_sql}
    ORDER BY {$order}
    LIMIT $limit OFFSET $offset
");
$clips->execute($params);
$clips = $clips->fetchAll();

// ── Single clip view ──────────────────────────────────────
$view_clip = null;
if (isset($_GET['v']) && $has_access) {
    $vc = $db->prepare('SELECT vc.*, s.title AS series_title FROM video_clips vc JOIN series s ON s.id=vc.series_id WHERE vc.id=? AND vc.is_published=1 LIMIT 1');
    $vc->execute([(int)$_GET['v']]);
    $view_clip = $vc->fetch();
}

$page_title = 'ดูวิดีโอ — Video Library';
$meta_desc  = 'คลังวิดีโอสำหรับสมาชิก — ดูคลิปนิยายเรียงตามวันที่';
require_once __DIR__ . '/includes/header.php';
?>
<style>
.wl-container { max-width:1100px; margin:0 auto; padding:2rem 1.5rem 5rem; }

/* Player Modal */
.wl-player-wrap { background:var(--clr-surface); border:1px solid var(--clr-border); border-radius:var(--r-md); overflow:hidden; margin-bottom:2rem; }
.wl-player-head { padding:1.25rem 1.5rem; background:var(--clr-surface2); border-bottom:1px solid var(--clr-border); display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:.75rem; }
.wl-player-head h2 { font-size:1.2rem; }
.wl-player-body { padding:1.5rem; }
.wl-iframe-wrap { position:relative; padding-bottom:56.25%; height:0; border-radius:var(--r-sm); overflow:hidden; background:#000; margin-bottom:1.25rem; }
.wl-iframe-wrap iframe { position:absolute; inset:0; width:100%; height:100%; }
.wl-gmail-note { background:rgba(201,151,58,.08); border:1px solid rgba(201,151,58,.25); border-radius:var(--r-sm); padding:1rem 1.25rem; font-size:.88rem; }
.wl-gmail-note strong { color:var(--clr-accent); }

/* Library Table */
.wl-filter { display:flex; align-items:center; gap:.75rem; flex-wrap:wrap; margin-bottom:1.25rem; }
.wl-pill { padding:.45rem 1rem; border-radius:999px; border:1.5px solid var(--clr-border); font-size:.85rem; font-weight:600; cursor:pointer; text-decoration:none; color:var(--clr-text); transition:all .2s; }
.wl-pill:hover { border-color:var(--clr-accent); color:var(--clr-accent); }
.wl-pill.active { background:var(--clr-accent); border-color:var(--clr-accent); color:#fff; }

.wl-table-wrap { background:var(--clr-surface); border:1px solid var(--clr-border); border-radius:var(--r-md); overflow:hidden; }
.wl-table { width:100%; border-collapse:collapse; }
.wl-table th { background:var(--clr-surface2); padding:.85rem 1.25rem; text-align:left; font-size:.8rem; font-weight:700; color:var(--clr-muted); border-bottom:1px solid var(--clr-border); }
.wl-table td { padding:.9rem 1.25rem; border-bottom:1px solid var(--clr-border); vertical-align:middle; }
.wl-table tr:last-child td { border-bottom:none; }
.wl-table tr:hover td { background:var(--clr-bg-alt); }

.wl-thumb { width:160px; height:90px; object-fit:cover; border-radius:6px; background:#111; display:block; }

/* Lock overlay */
.wl-locked-banner { background:linear-gradient(135deg,#1a0e00,#2d1a00); border:1px solid rgba(201,151,58,.3); border-radius:var(--r-md); padding:3rem 2rem; text-align:center; margin-bottom:2rem; }
.wl-locked-banner h2 { color:var(--clr-accent); margin-bottom:.75rem; }

/* Empty */
.wl-empty { text-align:center; padding:4rem 2rem; color:var(--clr-muted); }
.wl-empty .emoji { font-size:3rem; margin-bottom:1rem; }
</style>

<main>
<div class="wl-container">

  <div style="margin-bottom:2rem; padding-bottom:1rem; border-bottom:1px solid var(--clr-border);">
    <h1 style="font-size:1.8rem; margin-bottom:.25rem;">🎬 คลังวิดีโอของฉัน</h1>
    <p class="text-muted text-sm">รายการคลิปทั้งหมดที่พร้อมให้รับชม</p>
  </div>

  <?php if (!$has_access): ?>
  <!-- ══ ไม่มีสิทธิ์ ══ -->
  <div class="wl-locked-banner">
    <div style="font-size:3rem; margin-bottom:1rem;">🔒</div>
    <h2>สิทธิ์รับชมหมดอายุแล้ว</h2>
    <p style="color:#aaa; margin-bottom:1.5rem;">ต่ออายุสมาชิกเพื่อดูคลิปวิดีโอทั้งหมด</p>
    <a href="<?= SITE_URL ?>/payment.php" class="btn btn--primary" style="font-size:1rem; padding:.75rem 2rem;">💳 ต่ออายุสมาชิก</a>
  </div>

  <!-- ยังแสดงรายการ แต่ปุ่มดูถูกล็อก -->
  <?php endif; ?>

  <!-- ══ Single Clip Player ══ -->
  <?php if ($view_clip): ?>
  <div class="wl-player-wrap">
    <div class="wl-player-head">
      <div>
        <h2><?= e($view_clip['title']) ?></h2>
        <span class="text-muted text-sm"><?= e($view_clip['series_title']) ?> · <?= date('d/m/Y', strtotime($view_clip['clip_date'])) ?></span>
      </div>
      <a href="watch.php<?= $filter_sid ? '?series_id='.$filter_sid : '' ?>" class="btn btn--ghost btn--sm">✕ ปิด</a>
    </div>
    <div class="wl-player-body">
      <?php 
        $display_video_id = get_group_video_id($member, $view_clip['id'], $view_clip['youtube_video_id']);
        
        if (empty($member['yt_group_id'])): 
      ?>
        <!-- Locked View (Unassigned Group) -->
        <div style="background:#0d0a07; border-radius:var(--r-md); aspect-ratio:16/9; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:1.25rem; padding:2.5rem; text-align:center; margin-bottom:1.25rem; border:1px solid rgba(201,151,58,0.2);">
          <span style="font-size:3.5rem; filter:drop-shadow(0 0 10px rgba(201,151,58,0.3));">🔒</span>
          <div>
            <h3 style="color:#fff; font-size:1.4rem; margin-bottom:0.5rem;">รอการจัดกลุ่มรับชม</h3>
            <p style="color:#c0b8ae; font-size:0.95rem; max-width:450px; line-height:1.6;">
              คุณมีสิทธิ์รับชมแล้ว แต่แอดมินยังไม่ได้ดึงคุณเข้ากลุ่ม YouTube <br>
              กรุณาแจ้ง Gmail ของคุณในหน้า <a href="<?= SITE_URL ?>/member/dashboard.php" style="color:var(--clr-accent); font-weight:700;">แดชบอร์ด</a> เพื่อรับสิทธิ์ครับ
            </p>
          </div>
        </div>
      <?php elseif ($member['yt_sync_status'] === 'pending'): ?>
        <!-- Pending Case -->
        <div style="background:#0d0a07; border-radius:var(--r-md); aspect-ratio:16/9; display:flex; flex-direction:column; align-items:center; justify-content:center; gap:1.25rem; padding:2.5rem; text-align:center; margin-bottom:1.25rem; border:1px solid rgba(201,151,58,0.2);">
          <span style="font-size:3.5rem;">🕒</span>
          <div>
            <h3 style="color:#fff; font-size:1.4rem; margin-bottom:0.5rem;">กำลังดำเนินการเพิ่มสิทธิ์</h3>
            <p style="color:#c0b8ae; font-size:0.95rem;">แอดมินได้รับข้อมูลแล้ว กำลังดำเนินการภายใน 24 ชม. ครับ</p>
          </div>
        </div>
      <?php elseif ($display_video_id): ?>
        <div class="wl-iframe-wrap">
          <iframe src="<?= yt_embed_url($display_video_id) ?>"
                  allowfullscreen referrerpolicy="strict-origin-when-cross-origin"
                  allow="accelerometer; autoplay; encrypted-media; gyroscope; picture-in-picture"></iframe>
        </div>
      <?php endif; ?>

      <?php if ($view_clip['description']): ?>
        <p style="margin-bottom:1rem; line-height:1.7;"><?= nl2br(e($view_clip['description'])) ?></p>
      <?php endif; ?>

      <div class="wl-gmail-note">
        📧 <strong>วิดีโอนี้ต้องรับชมด้วย Gmail:</strong> <?= e($member['email']) ?><br>
        <span style="color:var(--clr-muted); font-size:.82rem;">หากดูไม่ได้ให้ตรวจสอบว่าล็อกอิน Google ด้วยอีเมลนี้ หรือ
          <a href="<?= SITE_URL ?>/member/dashboard.php" style="color:var(--clr-accent);">ติดต่อ Admin</a>
        </span>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <!-- ══ Series Filter Pills ══ -->
  <div class="wl-filter">
    <a href="watch.php" class="wl-pill <?= !$filter_sid?'active':'' ?>">🎬 ทั้งหมด</a>
    <?php foreach ($video_series as $vs): ?>
      <a href="watch.php?series_id=<?= $vs['id'] ?>" class="wl-pill <?= $filter_sid==$vs['id']?'active':'' ?>">
        <?= e($vs['title']) ?>
      </a>
    <?php endforeach; ?>
  </div>

  <!-- Sort Bar -->
  <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.75rem;margin-bottom:1rem;">
    <span class="text-muted text-sm">แสดง <?= $total ?> คลิป<?= $filter_sid?' ในซีรีส์นี้':'' ?></span>
    <form method="get" style="display:flex;gap:.5rem;align-items:center;">
      <?php if ($filter_sid): ?><input type="hidden" name="series_id" value="<?= $filter_sid ?>"><?php endif; ?>
      <select name="sort" class="form-control" style="padding:.35rem .7rem;font-size:.82rem;height:auto;" onchange="this.form.submit()">
        <option value="desc"  <?= $sort==='desc' ?'selected':'' ?>>📅 ใหม่ → เก่า</option>
        <option value="asc"   <?= $sort==='asc'  ?'selected':'' ?>>📅 เก่า → ใหม่</option>
        <option value="title" <?= $sort==='title'?'selected':'' ?>>🔤 ชื่อ A→Z</option>
      </select>
    </form>
  </div>

  <!-- ══ Clip Library Table ══ -->
  <?php if (empty($clips)): ?>
    <div class="wl-empty">
      <div class="emoji">🎬</div>
      <p>ยังไม่มีคลิปในขณะนี้ — Admin กำลังอัปโหลดอยู่ครับ</p>
    </div>
  <?php else: ?>
  <div class="wl-table-wrap">
    <table class="wl-table">
      <thead>
        <tr>
          <th style="width:175px;"></th>
          <th>ชื่อคลิป</th>
          <th>ซีรีส์</th>
          <th>วันที่</th>
          <th style="text-align:right;">รับชม</th>
        </tr>
      </thead>
      <tbody>
        <?php foreach ($clips as $c): ?>
        <tr>
          <td>
            <?php $thumb_vid = get_group_video_id($member, $c['id'], $c['youtube_video_id']); ?>
            <img src="https://img.youtube.com/vi/<?= e($thumb_vid) ?>/mqdefault.jpg"
                 class="wl-thumb" alt="" loading="lazy"
                 onerror="this.style.opacity='.3'">
          </td>
          <td>
            <strong><?= e($c['title']) ?></strong>
            <?php if ($c['description']): ?>
              <div class="text-muted text-sm" style="margin-top:.2rem;"><?= e(mb_strimwidth($c['description'],0,60,'…')) ?></div>
            <?php endif; ?>
          </td>
          <td class="text-muted text-sm"><?= e($c['series_title']) ?></td>
          <td class="text-sm" style="white-space:nowrap; color:var(--clr-muted);"><?= date('d/m/Y', strtotime($c['clip_date'])) ?></td>
          <td style="text-align:right;">
            <?php if ($has_access): ?>
              <?php if (empty($member['yt_group_id'])): ?>
                <a href="watch.php?v=<?= $c['id'] ?><?= $filter_sid?'&series_id='.$filter_sid:'' ?>#player"
                   class="btn btn--sm" style="background:var(--clr-surface2); color:var(--clr-muted); border:1px solid var(--clr-border);">
                  ⏳ รอเข้ากลุ่ม
                </a>
              <?php else: ?>
                <a href="watch.php?v=<?= $c['id'] ?><?= $filter_sid?'&series_id='.$filter_sid:'' ?>#player"
                   class="btn btn--primary btn--sm">
                  ▶ ดูคลิป
                </a>
              <?php endif; ?>
            <?php else: ?>
              <a href="<?= SITE_URL ?>/payment.php" class="btn btn--sm" style="background:#fef0f0;color:#c53030;border:1px solid #fca5a5;">
                🔒 ต่ออายุ
              </a>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
<?php endif; ?>

  <!-- Pagination -->
  <?php if ($total_pages > 1): ?>
  <div style="display:flex;align-items:center;justify-content:center;gap:.5rem;margin-top:1.5rem;flex-wrap:wrap;">
    <?php if ($page > 1): ?>
      <a href="?<?= http_build_query(array_merge($_GET,['page'=>$page-1])) ?>" class="btn btn--ghost btn--sm">&laquo; หน้าแรก</a>
    <?php endif; ?>
    <?php
    $start = max(1,$page-2); $end = min($total_pages,$page+2);
    for($i=$start;$i<=$end;$i++): ?>
      <a href="?<?= http_build_query(array_merge($_GET,['page'=>$i])) ?>"
         class="btn btn--sm <?= $i==$page?'btn--primary':'btn--ghost' ?>"
         style="min-width:38px;text-align:center;"><?= $i ?></a>
    <?php endfor; ?>
    <?php if ($page < $total_pages): ?>
      <a href="?<?= http_build_query(array_merge($_GET,['page'=>$page+1])) ?>" class="btn btn--ghost btn--sm">หน้าถัดไป &raquo;</a>
    <?php endif; ?>
  </div>
  <div style="text-align:center;font-size:.78rem;color:var(--clr-muted);margin-top:.4rem;">
    หน้า <?= $page ?>/<?= $total_pages ?> — ทั้งหมด <?= $total ?> คลิป
  </div>
  <?php endif; ?>

  <!-- ══ Gmail Info Box ══ -->
  <?php if ($has_access): ?>
  <div style="margin-top:2rem; background:var(--clr-surface2); border:1px solid var(--clr-border); border-radius:var(--r-sm); padding:1rem 1.25rem; display:flex; align-items:center; gap:.75rem; flex-wrap:wrap;">
    <span style="font-size:1.2rem;">📧</span>
    <div>
      <div style="font-size:.85rem; color:var(--clr-muted);">Gmail ที่ใช้รับชมวิดีโอของคุณ</div>
      <strong style="color:var(--clr-accent); font-family:monospace;"><?= e($member['email']) ?></strong>
    </div>
    <div style="margin-left:auto; font-size:.8rem; color:var(--clr-muted);">
      <?php if ($member['tier_expires_at']): ?>
        บัตรผ่านหมดอายุ <?= date('d/m/Y', strtotime($member['tier_expires_at'])) ?>
        <?php $dl = ceil((strtotime($member['tier_expires_at'])-time())/86400); ?>
        <span style="color:<?= $dl<=7?'var(--clr-danger)':'var(--clr-jade)' ?>;font-weight:700;">(<?= $dl ?> วัน)</span>
      <?php else: ?>
        <span style="color:var(--clr-jade);">✅ ไม่มีวันหมดอายุ</span>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>

</div>
</main>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
