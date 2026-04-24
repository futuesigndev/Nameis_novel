<?php
// admin/ad_video_clips.php — Future-Proof Video Distribution Hub
require_once __DIR__ . '/../config.php';
$admin = require_login('/login.php');
if (!$admin['is_admin']) { http_response_code(403); exit('Access denied'); }

$db  = db();
$msg = '';
$err = '';

// ── Database Setup ────────────────
$db->exec("CREATE TABLE IF NOT EXISTS video_group_links (
    id INT AUTO_INCREMENT PRIMARY KEY, 
    clip_id INT NOT NULL, 
    group_id INT NOT NULL, 
    custom_link TEXT, 
    sent_at DATETIME DEFAULT CURRENT_TIMESTAMP, 
    UNIQUE KEY uq_clip_group (clip_id, group_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");

// ── Handling Actions (POST) ────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action = $_POST['action'] ?? '';

    if ($action === 'save_clips_hybrid') {
        $sid        = (int)($_POST['series_id']??0);
        $title      = trim($_POST['title']??'');
        $main_yt_id = trim($_POST['main_yt_id']??'');
        $group_links= $_POST['group_links'] ?? []; // Array ของ [group_id => yt_id]

        if ($title && $sid && $main_yt_id) {
            $groups = $db->query("SELECT id FROM youtube_groups ORDER BY id ASC")->fetchAll(PDO::FETCH_COLUMN);
            $created_count = 0;

            // ตรรกะ Hybrid:
            // 1. ถ้ามีกลุ่ม ให้สร้างคลิปตามจำนวนกลุ่ม (ถ้ากรอก ID แยกก็นำมาใช้ ถ้าไม่กรอกให้ใช้ ID หลัก)
            if (!empty($groups)) {
                foreach ($groups as $gid) {
                    $yt_id = trim($group_links[$gid] ?? '');
                    if (!$yt_id) $yt_id = $main_yt_id; // ใช้ ID หลักถ้าไม่ได้กรอกแยก

                    $db->prepare("INSERT INTO video_clips (series_id, title, youtube_video_id, clip_date) VALUES (?, ?, ?, NOW())")->execute([$sid, $title, $yt_id]);
                    $new_clip_id = $db->lastInsertId();
                    $created_count++;

                    $custom_url = (strpos($yt_id, 'http') === 0) ? $yt_id : "https://youtu.be/" . $yt_id;
                    $db->prepare("INSERT INTO video_group_links (clip_id, group_id, custom_link) VALUES (?, ?, ?)
                                 ON DUPLICATE KEY UPDATE custom_link = VALUES(custom_link), sent_at = NOW()")
                       ->execute([$new_clip_id, $gid, $custom_url]);
                }
            } else {
                // 2. ถ้าไม่มีกลุ่มเลย (อนาคต) ให้สร้างคลิปเดียวจาก ID หลัก
                $db->prepare("INSERT INTO video_clips (series_id, title, youtube_video_id, clip_date) VALUES (?, ?, ?, NOW())")->execute([$sid, $title, $main_yt_id]);
                $created_count++;
            }
            $msg = "✅ บันทึกและกระจายคลิปเรียบร้อยแล้ว $created_count รายการ";
        } else { $err = "❌ กรุณากรอกชื่อตอนและ YouTube ID หลัก"; }
    }

    if ($action === 'save_series') {
        $sid = (int)($_POST['series_id']??0);
        $title = trim($_POST['title']??'');
        if ($title) {
            if ($sid) { $db->prepare("UPDATE series SET title=? WHERE id=?")->execute([$title, $sid]); $msg = "✅ อัปเดตแฟ้มเรียบร้อย"; }
            else { $db->prepare("INSERT INTO series (content_type, title) VALUES ('video', ?)")->execute([$title]); $msg = "✅ สร้างแฟ้มใหม่เรียบร้อย"; }
        }
    }

    if ($action === 'delete_clip') {
        $cid = (int)$_POST['clip_id'];
        $db->prepare("DELETE FROM video_clips WHERE id=?")->execute([$cid]);
        $msg = "🗑 ลบคลิปเรียบร้อย";
    }
}

// ── Fetching Data ────────────────
$video_series = $db->query("SELECT id, title, (SELECT COUNT(*) FROM video_clips WHERE series_id=series.id) as count FROM series WHERE content_type='video' ORDER BY id DESC")->fetchAll();
$all_groups   = $db->query("SELECT yg.*, (SELECT COUNT(*) FROM members WHERE yt_group_id=yg.id) as m_count, (SELECT GROUP_CONCAT(email) FROM members WHERE yt_group_id=yg.id) as emails FROM youtube_groups yg ORDER BY id ASC")->fetchAll();

$filter_sid  = (int)($_GET['series_id'] ?? ($video_series[0]['id'] ?? 0));
$page = max(1, (int)($_GET['page'] ?? 1));
$limit = 20; $offset = ($page-1)*$limit;
$total_clips = 0; $total_pages = 1; $clips = [];
if ($filter_sid) {
    $st_c = $db->prepare("SELECT COUNT(*) FROM video_clips WHERE series_id=?");
    $st_c->execute([$filter_sid]); $total_clips = (int)$st_c->fetchColumn();
    $total_pages = max(1, ceil($total_clips / $limit));
    $clips = $db->prepare("SELECT * FROM video_clips WHERE series_id=? ORDER BY id DESC LIMIT $limit OFFSET $offset");
    $clips->execute([$filter_sid]); $clips = $clips->fetchAll();
}

$page_title = 'Hybrid Video Hub — NameIsNovel';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
:root { --v-accent: #c9973a; --v-bg: #f8f9fa; --v-border: #e2e8f0; }
body { background: var(--v-bg); }
.admin-wrap { max-width: 1400px; margin: 0 auto; padding: 2rem; }
.v-card { background: #fff; border-radius: 20px; border: 1px solid var(--v-border); box-shadow: 0 4px 20px rgba(0,0,0,0.04); overflow: hidden; margin-bottom: 2rem; }
.v-card-head { padding: 1.5rem 2rem; border-bottom: 1px solid var(--v-border); font-weight: 700; display: flex; align-items: center; justify-content: space-between; }
.v-layout { display: grid; grid-template-columns: 350px 1fr; gap: 2.5rem; align-items: start; }
.v-item { display: block; padding: 1rem 1.5rem; border-bottom: 1px solid var(--v-border); text-decoration: none; color: inherit; transition: 0.2s; }
.v-item.active { background: #fffcf5; border-left: 5px solid var(--v-accent); padding-left: calc(1.5rem - 5px); }
.v-btn { border-radius: 12px; font-weight: 700; padding: 0.75rem 1.5rem; cursor: pointer; border: none; transition: 0.2s; display: inline-flex; align-items: center; gap: 0.5rem; }
.v-btn--primary { background: var(--v-accent); color: white; }
.v-btn--ghost { background: #f7fafc; color: #4a5568; border: 1px solid #e2e8f0; }
.v-table { width: 100%; border-collapse: collapse; }
.v-table th { padding: 1rem 1.5rem; background: #fafafa; text-align: left; font-size: 0.75rem; border-bottom: 1px solid var(--v-border); color: #718096; text-transform: uppercase; }
.v-table td { padding: 1.25rem 1.5rem; border-bottom: 1px solid var(--v-border); font-size: 0.95rem; }
.v-thumb { width: 80px; border-radius: 6px; }
.g-input-row { display: grid; grid-template-columns: 180px 1fr; gap: 1rem; align-items: center; margin-bottom: 1rem; padding: 1rem; background: #fcfcfc; border-radius: 12px; border: 1px solid #eee; }
.pagination { display: flex; justify-content: center; gap: 0.5rem; margin-top: 2rem; padding-bottom: 2rem; }
.page-link { padding: 0.5rem 1rem; border-radius: 8px; text-decoration: none; background: white; border: 1px solid #eee; }
.page-link.active { background: var(--v-accent); color: white; }
</style>

<div class="admin-wrap">
    <header class="flex" style="justify-content:space-between; align-items:flex-end; margin-bottom:3rem;">
        <div>
            <a href="ad_index.php" class="v-btn v-btn--ghost mb-3" style="font-size:0.75rem; padding: 0.4rem 0.8rem;">← กลับหน้า Admin</a>
            <h1 style="margin:0; font-size:2.2rem; font-weight:800; letter-spacing:-0.02em;">🎬 โรงกระจายวิดีโอ (Hybrid Hub)</h1>
        </div>
        <button class="v-btn v-btn--primary" onclick="toggleForm('f-series')">+ สร้างแฟ้มใหม่</button>
    </header>

    <?php if ($msg): ?><div class="alert alert--success mb-4" style="border-radius:15px;"><?= $msg ?></div><?php endif; ?>

    <div id="f-series" style="display:none; margin-bottom:2rem;">
        <div class="v-card" style="max-width:500px; border: 2px solid var(--v-accent);">
            <div class="v-card-head">เพิ่มแฟ้มวิดีโอใหม่</div>
            <div style="padding:1.5rem;">
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="save_series">
                    <input type="text" name="title" class="form-control mb-3" placeholder="ชื่อแฟ้ม..." required>
                    <button type="submit" class="v-btn v-btn--primary btn--full">💾 บันทึกแฟ้ม</button>
                </form>
            </div>
        </div>
    </div>

    <div class="v-layout">
        <!-- 📂 LEFT: Explorer -->
        <aside class="v-card">
            <div class="v-card-head">📂 เลือกแฟ้มวิดีโอ</div>
            <div style="max-height: 700px; overflow-y: auto;">
                <?php foreach ($video_series as $vs): ?>
                    <a href="?series_id=<?= $vs['id'] ?>" class="v-item <?= $filter_sid==$vs['id']?'active':'' ?>">
                        <strong style="font-size:1.05rem;"><?= e($vs['title']) ?></strong><br>
                        <small class="text-muted"><?= $vs['count'] ?> คลิปในระบบ</small>
                    </a>
                <?php endforeach; ?>
            </div>
        </aside>

        <!-- 🚀 MAIN: Distribution Hub -->
        <main>
            <div class="v-card" style="border: 2px solid #38a169;">
                <div class="v-card-head" style="background:#f0fff4;">
                    <span>🚀 เพิ่มคลิป & กระจายลิงก์ (Hybrid Mode)</span>
                </div>
                <div style="padding:2.5rem;">
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                        <input type="hidden" name="action" value="save_clips_hybrid">
                        <input type="hidden" name="series_id" value="<?= $filter_sid ?>">
                        
                        <div class="form-group mb-4">
                            <label class="form-label" style="font-size:1rem; font-weight:800;">1. ชื่อตอน</label>
                            <input type="text" name="title" class="form-control" placeholder="เช่น ตอนที่ 121-130" required>
                        </div>

                        <div class="form-group mb-5" style="background:#fffcf5; padding:1.5rem; border-radius:15px; border:1px dashed var(--v-accent);">
                            <label class="form-label" style="font-size:1.1rem; font-weight:800; color:var(--v-accent);">2. YouTube Video ID (หลัก)</label>
                            <input type="text" name="main_yt_id" id="main_id" class="form-control" placeholder="วาง ID หลักที่นี่ (สำหรับส่งให้ทุกกลุ่ม)" required style="font-size:1.1rem; font-family:monospace;">
                            <small class="text-muted">💡 ถ้ามีลิงก์เดียว ใส่แค่ช่องนี้จบงานเลยครับ! ระบบจะส่ง ID นี้ให้ทุกกลุ่มที่เหลืออัตโนมัติ</small>
                        </div>

                        <?php if (!empty($all_groups)): ?>
                        <div class="mb-4 flex" style="justify-content:space-between; align-items:center;">
                            <label class="form-label" style="font-size:1rem; font-weight:800; margin:0;">3. กำหนด ID แยกกลุ่ม (Optional)</label>
                            <button type="button" class="v-btn v-btn--ghost" style="font-size:0.7rem;" onclick="copyMainToGroups()">✨ ก๊อป ID หลักลงทุกกลุ่ม</button>
                        </div>
                        
                        <?php foreach ($all_groups as $g): ?>
                        <div class="g-input-row">
                            <div>
                                <strong style="font-size:1.1rem;"><?= e($g['name']) ?></strong><br>
                                <small class="text-muted"><?= $g['m_count'] ?> สมาชิก</small>
                            </div>
                            <input type="text" name="group_links[<?= $g['id'] ?>]" class="form-control yt-group-input" placeholder="เว้นว่างไว้เพื่อใช้ ID หลัก..." style="font-family:monospace;">
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>

                        <div class="flex mt-5" style="justify-content:center;">
                            <button type="submit" class="v-btn v-btn--primary" style="padding:1rem 4rem; font-size:1.2rem; background:#38a169; box-shadow: 0 10px 15px -3px rgba(56,161,105,0.2);">
                                🚀 บันทึกและกระจายลิงก์ทันที
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- 📋 History Table -->
            <div class="v-card">
                <div class="v-card-head">📋 รายการคลิปล่าสุดในแฟ้มนี้</div>
                <table class="v-table">
                    <thead><tr><th>Thumbnail</th><th>ชื่อคลิป</th><th>YouTube ID</th><th style="text-align:right;">จัดการ</th></tr></thead>
                    <tbody>
                        <?php foreach ($clips as $c): ?>
                        <tr>
                            <td><img src="https://img.youtube.com/vi/<?= e($c['youtube_video_id']) ?>/mqdefault.jpg" class="v-thumb"></td>
                            <td><strong><?= e($c['title']) ?></strong></td>
                            <td><code><?= e($c['youtube_video_id']) ?></code></td>
                            <td style="text-align:right;">
                                <form method="post" onsubmit="return confirm('ลบคลิปนี้?')">
                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                    <input type="hidden" name="action" value="delete_clip">
                                    <input type="hidden" name="clip_id" value="<?= $c['id'] ?>">
                                    <button type="submit" style="background:none; border:none; cursor:pointer; color:#ef4444; font-size:1.2rem;">🗑</button>
                                </form>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if ($total_pages > 1): ?>
                <div class="pagination">
                    <?php for($i=1;$i<=$total_pages;$i++): ?>
                        <a href="?series_id=<?= $filter_sid ?>&page=<?= $i ?>" class="page-link <?= $page==$i?'active':'' ?>"><?= $i ?></a>
                    <?php endfor; ?>
                </div>
                <?php endif; ?>
            </div>
        </main>
    </div>
</div>

<script>
function toggleForm(id) { const el = document.getElementById(id); el.style.display = el.style.display === 'none' ? 'block' : 'none'; }
function copyMainToGroups() {
    const mainId = document.getElementById('main_id').value;
    if (!mainId) { alert('กรุณากรอก ID หลักก่อนครับ'); return; }
    document.querySelectorAll('.yt-group-input').forEach(input => input.value = mainId);
}
</script>

<?php require_once __DIR__ . '/../includes/header.php'; ?>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
