<?php
// admin/ad_series.php — Series Management (Premium UI)
require_once __DIR__ . '/../config.php';
$admin = require_login('/login.php');
if (!$admin['is_admin']) { http_response_code(403); exit('Access denied'); }

$db  = db();
$msg = '';
$err = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_save'])) {
    csrf_verify();
    $s_id   = (int)($_POST['s_id'] ?? 0);
    $title  = trim($_POST['title'] ?? '');
    $slug   = trim($_POST['slug'] ?? '');
    $desc   = trim($_POST['description'] ?? '');
    $status = $_POST['status'] ?? 'ongoing';
    $hosting_type = $_POST['hosting_type'] ?? 'youtube_group';

    if (!$slug && $title) {
        $slug = strtolower(preg_replace('/[^a-zA-Z0-9ก-๙]+/', '-', $title));
        $slug = trim($slug, '-');
    }

    $cover = null;
    if (!empty($_FILES['cover_image']['name'])) {
        $f   = $_FILES['cover_image'];
        $ext = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
        if (!in_array($ext, ['jpg','jpeg','png','webp'])) $err = 'ไฟล์รูปต้องเป็น jpg/png/webp';
        elseif ($f['size'] > 5*1024*1024) $err = 'ไฟล์รูปใหญ่เกิน 5MB';
        else {
            if (!is_dir(COVER_DIR)) mkdir(COVER_DIR, 0755, true);
            $fname = 'cover_series_'.time().'_'.rand(100,999).'.'.$ext;
            if (move_uploaded_file($f['tmp_name'], COVER_DIR.$fname)) $cover = $fname;
            else $err = 'อัปโหลดรูปไม่สำเร็จ';
        }
    }

    if (!$err) {
        if (!$title || !$slug) { $err = 'กรุณากรอกชื่อเรื่องและ Slug'; }
        else {
            try {
                if ($s_id) {
                    $sql = 'UPDATE series SET title=?,slug=?,description=?,status=?,hosting_type=?';
                    $params = [$title,$slug,$desc,$status,$hosting_type];
                    if ($cover) { $sql .= ',cover_image=?'; $params[] = $cover; }
                    $sql .= ' WHERE id=?'; $params[] = $s_id;
                    $db->prepare($sql)->execute($params);
                    $msg = '✅ อัปเดตเรื่องเรียบร้อย';
                } else {
                    $sql = 'INSERT INTO series (title,slug,description,status,hosting_type'.($cover?',cover_image':'').') VALUES (?,?,?,?,?'.($cover?',?':'').')';
                    $params = [$title,$slug,$desc,$status,$hosting_type];
                    if ($cover) $params[] = $cover;
                    $db->prepare($sql)->execute($params);
                    $msg = '✅ เพิ่มนิยายเรื่องใหม่เรียบร้อย';
                }
            } catch (PDOException $e) {
                $err = $e->getCode() == 23000 ? 'Slug นี้มีคนใช้แล้ว' : 'DB Error: '.$e->getMessage();
            }
        }
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_delete'])) {
    csrf_verify();
    $db->prepare('DELETE FROM series WHERE id=?')->execute([(int)$_POST['s_id']]);
    $msg = '🗑 ลบเรื่องเรียบร้อย';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_bulk_price'])) {
    csrf_verify();
    $s_id = (int)$_POST['series_id'];
    $text_price = (int)$_POST['bulk_text_price'];
    
    // Update all text episodes in this series
    $db->prepare('UPDATE episodes SET coin_price_text = ? WHERE series_id = ?')->execute([$text_price, $s_id]);
    
    // Since this series might also have video clips, let's update video clips too (if we want the same unified modal)
    // The user mentioned: ราคาอ่านนิยาย (Text): [ 1 ], ราคาดูวิดีโอ (Video): [ 2 ]
    $video_price = (int)$_POST['bulk_video_price'];
    $db->prepare('UPDATE video_clips SET coin_price = ? WHERE series_id = ?')->execute([$video_price, $s_id]);
    
    $msg = '✅ อัปเดตราคาเหรียญให้กับทุกตอน/คลิป ในเรื่องนี้เรียบร้อยแล้ว';
}

$search = trim($_GET['search'] ?? '');
$page   = max(1,(int)($_GET['page']??1));
$limit  = 20; $offset = ($page-1)*$limit;

$where_parts = ["content_type = 'novel'"];
$params = [];
if ($search) {
    $where_parts[] = "(title LIKE ? OR slug LIKE ?)";
    $params = ["%$search%", "%$search%"];
}
$where = " WHERE " . implode(" AND ", $where_parts);

$total_items = $db->prepare("SELECT COUNT(*) FROM series $where");
$total_items->execute($params); $total_items = $total_items->fetchColumn();
$total_pages = ceil($total_items/$limit);

$series_list = $db->prepare("SELECT * FROM series $where ORDER BY id DESC LIMIT $limit OFFSET $offset");
$series_list->execute($params); $series_list = $series_list->fetchAll();

$edit_s = null;
if (isset($_GET['edit'])) {
    $s = $db->prepare('SELECT * FROM series WHERE id=? LIMIT 1');
    $s->execute([(int)$_GET['edit']]); $edit_s = $s->fetch();
}

$page_title = 'Admin — จัดการนิยาย';
require_once __DIR__ . '/../includes/header.php';
?>
<style>
.content-container { max-width:1300px; margin:0 auto; padding:2rem 1.5rem 4rem; }
.content-layout { display:grid; grid-template-columns:380px 1fr; gap:2rem; align-items:start; }
@media(max-width:900px){ .content-layout{ grid-template-columns:1fr; } }

.form-panel { background:var(--clr-surface); border:1px solid var(--clr-border); border-radius:var(--r-md); overflow:hidden; position:sticky; top:80px; }
.form-panel__header { padding:1.25rem 1.5rem; background:var(--clr-surface2); border-bottom:1px solid var(--clr-border); font-weight:700; font-size:1.05rem; display:flex; align-items:center; gap:.5rem; }
.form-panel__body { padding:1.5rem; }

.series-table-wrap { background:var(--clr-surface); border:1px solid var(--clr-border); border-radius:var(--r-md); overflow:hidden; }
.series-table-wrap table { width:100%; border-collapse:collapse; }
.series-table-wrap th { background:var(--clr-surface2); padding:.85rem 1rem; text-align:left; font-size:.82rem; font-weight:700; color:var(--clr-muted); border-bottom:1px solid var(--clr-border); white-space:nowrap; }
.series-table-wrap td { padding:.85rem 1rem; border-bottom:1px solid var(--clr-border); font-size:.9rem; vertical-align:middle; }
.series-table-wrap tr:last-child td { border-bottom:none; }
.series-table-wrap tr:hover td { background:var(--clr-bg-alt); }

.hosting-pills { display:flex; gap:.5rem; margin-top:.5rem; }
.hosting-pill { display:flex; align-items:center; gap:.4rem; padding:.5rem .85rem; border-radius:999px; border:2px solid var(--clr-border); cursor:pointer; font-size:.85rem; font-weight:600; transition:all .2s; }
.hosting-pill input { display:none; }
.hosting-pill.checked { border-color:var(--clr-accent); background:rgba(201,151,58,.08); color:var(--clr-accent); }

.cover-preview { width:70px; height:100px; object-fit:cover; border-radius:6px; border:1px solid var(--clr-border); }
.cover-placeholder { width:70px; height:100px; background:var(--clr-surface2); border-radius:6px; display:flex; align-items:center; justify-content:center; font-size:1.5rem; border:1px solid var(--clr-border); }
</style>

<main>
<div class="content-container">

  <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:1rem; margin-bottom:2rem; padding-bottom:1rem; border-bottom:1px solid var(--clr-border);">
    <h1 style="font-size:1.8rem;">📚 จัดการนิยาย (Series)</h1>
    <div style="display:flex;gap:.75rem;">
      <a href="<?= SITE_URL ?>/admin/ad_episodes.php" class="btn btn--secondary btn--sm">📖 จัดการตอน</a>
      <a href="<?= SITE_URL ?>/admin/ad_index.php" class="btn btn--ghost btn--sm">← Dashboard</a>
    </div>
  </div>

  <?php if ($msg): ?><div class="alert alert--success" style="margin-bottom:1.5rem;"><?= e($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert alert--error"   style="margin-bottom:1.5rem;"><?= e($err) ?></div><?php endif; ?>

  <div class="content-layout">

    <!-- LEFT: Form Panel -->
    <div class="form-panel">
      <div class="form-panel__header">
        <?= $edit_s ? '✏️ แก้ไข: '.e($edit_s['title']) : '➕ เพิ่มนิยายใหม่' ?>
      </div>
      <div class="form-panel__body">
        <form method="post" enctype="multipart/form-data">
          <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
          <input type="hidden" name="action_save" value="1">
          <?php if ($edit_s): ?><input type="hidden" name="s_id" value="<?= $edit_s['id'] ?>"><?php endif; ?>

          <div class="form-group">
            <label class="form-label">ชื่อเรื่อง *</label>
            <input class="form-control" type="text" name="title" required value="<?= e($edit_s['title']??'') ?>" placeholder="ชื่อนิยาย">
          </div>
          <div class="form-group">
            <label class="form-label">Slug (URL) <span class="text-muted text-sm">เว้นว่าง = อัตโนมัติ</span></label>
            <input class="form-control" type="text" name="slug" value="<?= e($edit_s['slug']??'') ?>" placeholder="my-novel-slug">
          </div>
          <div class="form-group">
            <label class="form-label">สถานะ</label>
            <select class="form-control" name="status">
              <option value="ongoing"   <?= ($edit_s['status']??'ongoing')==='ongoing'?'selected':'' ?>>🟢 กำลังเขียน</option>
              <option value="completed" <?= ($edit_s['status']??'')==='completed'?'selected':'' ?>>✅ จบแล้ว</option>
              <option value="hiatus"    <?= ($edit_s['status']??'')==='hiatus'?'selected':'' ?>>⏸ หยุดพัก</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Hosting Mode (รูปแบบวิดีโอ)</label>
            <div class="hosting-pills" id="hosting-pills">
              <label class="hosting-pill <?= (($edit_s['hosting_type']??'youtube_group')==='youtube_group')?'checked':'' ?>">
                <input type="radio" name="hosting_type" value="youtube_group" <?= (($edit_s['hosting_type']??'youtube_group')==='youtube_group')?'checked':'' ?>>
                📺 YouTube Group
              </label>
              <label class="hosting-pill <?= (($edit_s['hosting_type']??'')==='embed_private')?'checked':'' ?>">
                <input type="radio" name="hosting_type" value="embed_private" <?= (($edit_s['hosting_type']??'')==='embed_private')?'checked':'' ?>>
                🔒 Embed Private
              </label>
            </div>
          </div>
          <div class="form-group">
            <label class="form-label">รายละเอียดเรื่อง</label>
            <textarea class="form-control" name="description" rows="3" placeholder="สรุปเรื่องย่อ..."><?= e($edit_s['description']??'') ?></textarea>
          </div>
          <div class="form-group">
            <label class="form-label">รูปปก <span class="text-muted text-sm">(400×600px แนะนำ)</span></label>
            <?php if ($edit_s && $edit_s['cover_image']): ?>
              <img src="<?= SITE_URL ?>/uploads/covers/<?= e($edit_s['cover_image']) ?>" class="cover-preview" style="margin-bottom:.5rem;">
            <?php endif; ?>
            <input class="form-control" type="file" name="cover_image" accept=".jpg,.jpeg,.png,.webp">
          </div>

          <div style="display:flex; gap:.75rem; margin-top:1.5rem;">
            <button class="btn btn--primary" type="submit" style="flex:1;"><?= $edit_s ? '💾 บันทึก' : '➕ สร้างเรื่อง' ?></button>
            <?php if ($edit_s): ?>
              <a href="ad_series.php" class="btn btn--ghost" style="flex:1;">ยกเลิก</a>
            <?php endif; ?>
          </div>
        </form>
      </div>
    </div>

    <!-- RIGHT: Series List -->
    <div>
      <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:.75rem; margin-bottom:1rem;">
        <h2 style="font-size:1.2rem; color:var(--clr-muted);">รายการทั้งหมด (<?= $total_items ?> เรื่อง)</h2>
        <form method="get" style="display:flex; gap:.5rem;">
          <input type="text" name="search" class="form-control" placeholder="ค้นหา..." value="<?= e($search) ?>" style="width:180px;">
          <button class="btn btn--secondary btn--sm" type="submit">🔍</button>
        </form>
      </div>

      <div class="series-table-wrap">
        <table>
          <thead>
            <tr>
              <th style="width:60px;"></th>
              <th>ชื่อเรื่อง</th>
              <th>Mode</th>
              <th>สถานะ</th>
              <th>ตอน</th>
              <th style="text-align:right;">จัดการ</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$series_list): ?>
              <tr><td colspan="6" style="text-align:center; padding:3rem; color:var(--clr-muted);">ยังไม่มีนิยาย</td></tr>
            <?php endif; ?>
            <?php foreach ($series_list as $s): ?>
            <?php
              $ep_count = $db->prepare("SELECT COUNT(*) FROM episodes WHERE series_id=?");
              $ep_count->execute([$s['id']]); $ep_count = $ep_count->fetchColumn();
            ?>
            <tr>
              <td>
                <?php if ($s['cover_image']): ?>
                  <img src="<?= SITE_URL ?>/uploads/covers/<?= e($s['cover_image']) ?>" class="cover-preview" style="height:60px; width:40px;">
                <?php else: ?>
                  <div class="cover-placeholder" style="height:60px; width:40px; font-size:1rem;">📖</div>
                <?php endif; ?>
              </td>
              <td>
                <strong><?= e($s['title']) ?></strong><br>
                <span class="text-muted text-sm">/<?= e($s['slug']) ?></span>
              </td>
              <td>
                <?php if ($s['hosting_type'] === 'embed_private'): ?>
                  <span style="font-size:.75rem; padding:.2rem .6rem; border-radius:999px; background:#eff6ff; color:#3b82f6; font-weight:600;">🔒 Embed</span>
                <?php else: ?>
                  <span style="font-size:.75rem; padding:.2rem .6rem; border-radius:999px; background:#fff8e1; color:#7a5c00; font-weight:600;">📺 YT Group</span>
                <?php endif; ?>
              </td>
              <td>
                <?php
                  $st_map = ['ongoing'=>['🟢','#4a7c6a','กำลังเขียน'],'completed'=>['✅','var(--clr-jade)','จบแล้ว'],'hiatus'=>['⏸','#999','หยุดพัก']];
                  [$ico,$clr,$lbl] = $st_map[$s['status']] ?? ['?','#999',$s['status']];
                ?>
                <span style="font-size:.8rem; color:<?= $clr ?>; font-weight:600;"><?= $ico ?> <?= $lbl ?></span>
              </td>
              <td style="font-weight:700; color:var(--clr-accent);"><?= $ep_count ?></td>
              <td style="text-align:right;">
                <div style="display:flex; gap:.4rem; justify-content:flex-end;">
                  <a href="?edit=<?= $s['id'] ?>" class="btn btn--ghost btn--sm">✏️ แก้ไข</a>
                  <button type="button" class="btn btn--ghost btn--sm" style="color:var(--clr-gold); border-color:var(--clr-gold);" onclick="openBulkPriceModal(<?= $s['id'] ?>, '<?= e(addslashes($s['title'])) ?>')">🪙 ตั้งราคา</button>
                  <a href="<?= SITE_URL ?>/admin/ad_episodes.php?series_id=<?= $s['id'] ?>&add=1" class="btn btn--secondary btn--sm">+ ตอน</a>

                  <form method="post" style="margin:0;" onsubmit="return confirm('⚠️ ลบเรื่อง + ตอนทั้งหมด?')">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action_delete" value="1">
                    <input type="hidden" name="s_id" value="<?= $s['id'] ?>">
                    <button class="btn btn--sm" style="background:#fef0f0;color:#c53030;border:1px solid #fca5a5;">🗑</button>
                  </form>
                </div>
              </td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ($total_pages > 1): ?>
      <div style="display:flex; justify-content:center; gap:.5rem; margin-top:1.5rem; flex-wrap:wrap;">
        <?php for($i=1;$i<=$total_pages;$i++): if($i==1||$i==$total_pages||abs($i-$page)<=2): ?>
          <a href="?page=<?= $i ?>&search=<?= urlencode($search) ?>" class="btn <?= $i==$page?'btn--primary':'btn--ghost' ?> btn--sm"><?= $i ?></a>
        <?php elseif(abs($i-$page)==3): ?><span class="text-muted">…</span><?php endif; endfor; ?>
      </div>
      <?php endif; ?>
    </div>

  </div><!-- /content-layout -->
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

<!-- Modal: Bulk Price Update -->
<dialog id="bulkPriceModal" style="padding:1.5rem; border:none; border-radius:var(--r-md); background:var(--clr-bg-alt); max-width:500px; width:100%; color:var(--clr-text);">
  <form method="post">
    <h2 id="bulkPriceTitle" class="mb-2">ตั้งราคาเหรียญทั้งซีรีส์</h2>
    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
    <input type="hidden" name="action_bulk_price" value="1">
    <input type="hidden" name="series_id" id="bulk_series_id" value="">
    
    <div style="background:var(--clr-surface2); padding:1rem; border-radius:var(--r-sm); margin-bottom:1.25rem;">
        <p class="text-sm text-muted mb-2">อัปเดตราคาเหรียญให้กับ <strong>ทุกตอน</strong> ในซีรีส์นี้พร้อมกัน เพื่อความสะดวกในการจัดการ</p>
        <div class="grid grid--2" style="gap:1rem;">
            <div class="form-group" style="margin:0;">
                <label class="form-label">ราคาอ่านนิยาย (Text)</label>
                <div class="flex gap-1" style="align-items:center;">
                    <input type="number" name="bulk_text_price" class="form-control" value="1" min="0" required> เหรียญ
                </div>
            </div>
            <div class="form-group" style="margin:0;">
                <label class="form-label">ราคาดูวิดีโอ (Video)</label>
                <div class="flex gap-1" style="align-items:center;">
                    <input type="number" name="bulk_video_price" class="form-control" value="2" min="0" required> เหรียญ
                </div>
            </div>
        </div>
    </div>
    
    <div class="flex gap-1 mt-2" style="justify-content:flex-end;">
      <button type="button" class="btn btn--ghost" onclick="document.getElementById('bulkPriceModal').close()">ยกเลิก</button>
      <button type="submit" class="btn btn--primary">💾 บันทึกราคาทุกตอน</button>
    </div>
  </form>
</dialog>

<script>
function openBulkPriceModal(id, title) {
    document.getElementById('bulk_series_id').value = id;
    document.getElementById('bulkPriceTitle').innerText = 'ตั้งราคาเหรียญ: ' + title;
    document.getElementById('bulkPriceModal').showModal();
}

// Hosting pill toggle
document.querySelectorAll('.hosting-pill input').forEach(r => {
  r.addEventListener('change', () => {
    document.querySelectorAll('.hosting-pill').forEach(p => p.classList.remove('checked'));
    r.closest('.hosting-pill').classList.add('checked');
  });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
