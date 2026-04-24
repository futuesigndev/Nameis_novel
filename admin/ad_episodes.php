<?php
// admin/ad_episodes.php — Episode Management (Premium Content Factory UI)
require_once __DIR__ . '/../config.php';
$admin = require_login('/login.php');
if (!$admin['is_admin']) { http_response_code(403); exit('Access denied'); }

$db  = db();
$msg = '';
$err = '';

// Migration: ensure episode_number allows negative
try {
    $res = $db->query("SHOW COLUMNS FROM episodes LIKE 'episode_number'")->fetch();
    if ($res && strpos(strtolower($res['Type']), 'unsigned') !== false) {
        $db->exec("ALTER TABLE episodes MODIFY COLUMN episode_number INT NOT NULL DEFAULT 0");
    }
} catch (Exception $e) {}

$all_series  = $db->query("SELECT id, title FROM series WHERE content_type='novel' ORDER BY title")->fetchAll();
$def_cp_text = (int)get_system_setting('default_text_price',1);
$def_cp_video= (int)get_system_setting('default_video_price',2);
$def_cp_both = (int)get_system_setting('default_both_price',3);

// ── POST: Save Episode ──────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_save'])) {
    csrf_verify();
    $ep_id    = (int)($_POST['ep_id']??0);
    $series_id= (int)$_POST['series_id'];
    $epnum    = (int)$_POST['episode_number'];
    $title    = trim($_POST['title']??'');
    $yt_id    = trim($_POST['youtube_video_id']??'');
    $summary  = trim($_POST['summary']??'');
    $content  = $_POST['text_content']??'';
    $premium  = isset($_POST['is_premium'])?1:0;
    $pub      = $_POST['published_at']?:null;
    $cp_text  = max(0,(int)($_POST['coin_price_text']??$def_cp_text));
    $cp_video = max(0,(int)($_POST['coin_price_video']??$def_cp_video));
    $cp_both  = max(0,(int)($_POST['coin_price_both']??$def_cp_both));

    if (!$title||!$series_id) { $err = 'กรุณากรอกชื่อตอนและเลือกนิยาย'; }
    else {
        try {
            if ($ep_id) {
                $db->prepare('UPDATE episodes SET series_id=?,episode_number=?,title=?,youtube_video_id=?,summary=?,text_content=?,is_premium=?,published_at=?,coin_price_text=?,coin_price_video=?,coin_price_both=? WHERE id=?')
                   ->execute([$series_id,$epnum,$title,$yt_id,$summary,$content,$premium,$pub,$cp_text,$cp_video,$cp_both,$ep_id]);
                $msg = '✅ อัปเดตตอนเรียบร้อย';
            } else {
                $db->prepare('INSERT INTO episodes (series_id,episode_number,title,youtube_video_id,summary,text_content,is_premium,published_at,coin_price_text,coin_price_video,coin_price_both) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                   ->execute([$series_id,$epnum,$title,$yt_id,$summary,$content,$premium,$pub,$cp_text,$cp_video,$cp_both]);
                $msg = '✅ เพิ่มตอนใหม่เรียบร้อย';
            }
        } catch (PDOException $e) {
            $err = $e->getCode()==23000 ? "❌ ตอนที่ {$epnum} ของเรื่องนี้มีอยู่แล้ว" : 'DB Error: '.$e->getMessage();
        }
    }
}

// ── POST: Delete ──────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_delete'])) {
    csrf_verify();
    $db->prepare('DELETE FROM episodes WHERE id=?')->execute([(int)$_POST['ep_id']]);
    $msg = '🗑 ลบตอนแล้ว';
}

// ── POST: Bulk TXT Import ─────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action_bulk_import_txt'])) {
    csrf_verify();
    $series_id  = (int)$_POST['bulk_series_id'];
    $is_premium = isset($_POST['bulk_is_premium'])?1:0;

    if (empty($_FILES['bulk_txt_files']['name'][0])) { $err = 'กรุณาเลือกไฟล์ .txt อย่างน้อย 1 ไฟล์'; }
    else {
        $inserted=$dup=$bad=0;
        $stmt = $db->prepare('INSERT INTO episodes (series_id,episode_number,title,text_content,is_premium,published_at,coin_price_text,coin_price_video,coin_price_both) VALUES (?,?,?,?,?,NOW(),?,?,?)');
        foreach ($_FILES['bulk_txt_files']['tmp_name'] as $tmp) {
            $content = file_get_contents($tmp);
            $parts   = preg_split('/(?:\r?\n|^)\s*((?:บทนำ|ตอนที่|ตอน)\s*\d*.*?(?:\r?\n|$))/u',$content,-1,PREG_SPLIT_DELIM_CAPTURE|PREG_SPLIT_NO_EMPTY);
            $cur_hdr = '';
            foreach ($parts as $p) {
                $p = trim($p); if (!$p) continue;
                if (preg_match('/^(บทนำ|ตอนที่|ตอน)/u',$p)) { $cur_hdr = $p; }
                elseif ($cur_hdr) {
                    preg_match('/\d+/',$cur_hdr,$nm);
                    $raw = $nm[0]??'';
                    $ep_num = strpos($cur_hdr,'บทนำ')!==false ? ($raw!==''?(int)$raw-100:-100) : ($raw!==''?(int)$raw:0);
                    $ep_title = trim(preg_replace('/^(บทนำ|ตอนที่|ตอน)\s*\d*\s*[:\-\s.]*/u','',$cur_hdr));
                    try {
                        $stmt->execute([$series_id,$ep_num,$ep_title?:"ตอนที่ $ep_num",$p,$is_premium,$def_cp_text,$def_cp_video,$def_cp_both]);
                        $inserted++;
                    } catch (PDOException $e) { $e->getCode()==23000?$dup++:$bad++; }
                    $cur_hdr='';
                }
            }
        }
        $msg = "✅ นำเข้า {$inserted} ตอน".($dup?" (ข้าม {$dup} ซ้ำ)":'').($bad?" (ข้าม {$bad} format ผิด)":'');
    }
}

// ── Filter & Pagination ───────────────────────────────────
$filter_series = (int)($_GET['series_id']??0);
$search = trim($_GET['search']??'');
$page   = max(1,(int)($_GET['page']??1));
$limit  = 50; $offset = ($page-1)*$limit;

$wheres=[]; $params=[];
if ($filter_series) { $wheres[]='e.series_id=?'; $params[]=$filter_series; }
if ($search)        { $wheres[]='(e.title LIKE ? OR e.episode_number=?)'; $params[]="%$search%"; $params[]=$search; }
$where_sql = $wheres ? ' WHERE '.implode(' AND ',$wheres) : '';

$total_items = $db->prepare("SELECT COUNT(*) FROM episodes e$where_sql");
$total_items->execute($params); $total_items=$total_items->fetchColumn();
$total_pages = ceil($total_items/$limit);

$episodes = $db->prepare("SELECT e.*,s.title AS series_title FROM episodes e JOIN series s ON s.id=e.series_id{$where_sql} ORDER BY e.series_id ASC, e.episode_number DESC LIMIT $limit OFFSET $offset");
$episodes->execute($params); $episodes=$episodes->fetchAll();

$edit_ep = null;
if (isset($_GET['edit'])) {
    $s = $db->prepare('SELECT * FROM episodes WHERE id=? LIMIT 1');
    $s->execute([(int)$_GET['edit']]); $edit_ep = $s->fetch();
}

$page_title = 'Admin — จัดการตอน';
require_once __DIR__ . '/../includes/header.php';
?>
<style>
.ep-container { max-width:1400px; margin:0 auto; padding:2rem 1.5rem 4rem; }
.ep-layout { display:grid; grid-template-columns:420px 1fr; gap:2rem; align-items:start; }
@media(max-width:1000px){ .ep-layout{ grid-template-columns:1fr; } }

.ep-form-panel { background:var(--clr-surface); border:1px solid var(--clr-border); border-radius:var(--r-md); overflow:hidden; position:sticky; top:80px; max-height:calc(100vh - 120px); overflow-y:auto; }
.ep-form-panel__header { padding:1.25rem 1.5rem; background:var(--clr-surface2); border-bottom:1px solid var(--clr-border); font-weight:700; display:flex; align-items:center; gap:.5rem; position:sticky; top:0; z-index:1; }
.ep-form-panel__body { padding:1.5rem; }

.price-grid { display:grid; grid-template-columns:1fr 1fr 1fr; gap:.75rem; }
.price-box { background:var(--clr-bg-alt); border:1px solid var(--clr-border); border-radius:var(--r-sm); padding:.75rem; text-align:center; }
.price-box label { display:block; font-size:.75rem; color:var(--clr-muted); font-weight:600; margin-bottom:.4rem; }
.price-box input { width:100%; text-align:center; border:none; background:transparent; font-size:1.2rem; font-weight:700; color:var(--clr-accent); outline:none; }

.ep-table-wrap { background:var(--clr-surface); border:1px solid var(--clr-border); border-radius:var(--r-md); overflow:hidden; }
.ep-table-wrap table { width:100%; border-collapse:collapse; }
.ep-table-wrap th { background:var(--clr-surface2); padding:.8rem .85rem; text-align:left; font-size:.8rem; font-weight:700; color:var(--clr-muted); border-bottom:1px solid var(--clr-border); white-space:nowrap; }
.ep-table-wrap td { padding:.8rem .85rem; border-bottom:1px solid var(--clr-border); font-size:.88rem; vertical-align:middle; }
.ep-table-wrap tr:last-child td { border-bottom:none; }
.ep-table-wrap tr:hover td { background:var(--clr-bg-alt); }

.publish-toggle { display:flex; gap:.5rem; }
.publish-pill { flex:1; text-align:center; padding:.5rem; border-radius:var(--r-sm); border:2px solid var(--clr-border); cursor:pointer; font-size:.85rem; font-weight:600; transition:all .2s; }
.publish-pill input { display:none; }
.publish-pill.draft { }
.publish-pill.draft.checked { border-color:#f59e0b; background:#fff8e1; color:#7a5c00; }
.publish-pill.live.checked { border-color:var(--clr-jade); background:#f0fdf4; color:var(--clr-jade); }

.bulk-panel { background:var(--clr-surface); border:1px solid var(--clr-border); border-radius:var(--r-md); margin-bottom:1.5rem; overflow:hidden; }
.bulk-panel summary { padding:1rem 1.5rem; cursor:pointer; font-weight:700; font-size:.95rem; background:var(--clr-surface2); border-bottom:1px solid transparent; }
.bulk-panel[open] summary { border-bottom-color:var(--clr-border); }
.bulk-panel__body { padding:1.5rem; }
</style>

<main>
<div class="ep-container">

  <div style="display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:1rem; margin-bottom:2rem; padding-bottom:1rem; border-bottom:1px solid var(--clr-border);">
    <h1 style="font-size:1.8rem;">📖 จัดการตอนนิยาย</h1>
    <div style="display:flex; gap:.75rem;">
      <a href="<?= SITE_URL ?>/admin/ad_series.php" class="btn btn--secondary btn--sm">📚 จัดการ Series</a>
      <a href="<?= SITE_URL ?>/admin/ad_index.php" class="btn btn--ghost btn--sm">← Dashboard</a>
    </div>
  </div>

  <?php if ($msg): ?><div class="alert alert--success" style="margin-bottom:1.5rem;"><?= e($msg) ?></div><?php endif; ?>
  <?php if ($err): ?><div class="alert alert--error"   style="margin-bottom:1.5rem;"><?= e($err) ?></div><?php endif; ?>

  <!-- Bulk Import -->
  <details class="bulk-panel">
    <summary>📦 Bulk Import จากไฟล์ .txt (คลิกเพื่อเปิด)</summary>
    <div class="bulk-panel__body">
      <form method="post" enctype="multipart/form-data">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="action_bulk_import_txt" value="1">
        <div style="display:grid; grid-template-columns:1fr 1fr; gap:1rem; align-items:end;">
          <div class="form-group" style="margin:0;">
            <label class="form-label">เลือกนิยาย</label>
            <select class="form-control" name="bulk_series_id" required>
              <option value="">-- เลือก Series --</option>
              <?php foreach ($all_series as $s): ?>
                <option value="<?= $s['id'] ?>" <?= $filter_series==$s['id']?'selected':'' ?>><?= e($s['title']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="form-group" style="margin:0;">
            <label class="form-label">เลือกไฟล์ .txt (เลือกหลายไฟล์ได้)</label>
            <input type="file" name="bulk_txt_files[]" class="form-control" accept=".txt" multiple required>
          </div>
        </div>
        <div style="display:flex; align-items:center; justify-content:space-between; margin-top:1rem;">
          <label style="display:flex; align-items:center; gap:.5rem; cursor:pointer;">
            <input type="checkbox" name="bulk_is_premium" value="1" checked>
            <span>นำเข้าเป็นตอน Premium (ล็อก)</span>
          </label>
          <button class="btn btn--primary" type="submit">🚀 เริ่มนำเข้า</button>
        </div>
      </form>
    </div>
  </details>

  <!-- Main Layout -->
  <div class="ep-layout">

    <!-- LEFT: Episode Form -->
    <div class="ep-form-panel">
      <div class="ep-form-panel__header">
        <?= $edit_ep ? '✏️ แก้ไขตอน #'.$edit_ep['id'] : '➕ เพิ่มตอนใหม่' ?>
      </div>
      <div class="ep-form-panel__body">
        <form method="post">
          <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
          <input type="hidden" name="action_save" value="1">
          <?php if ($edit_ep): ?><input type="hidden" name="ep_id" value="<?= $edit_ep['id'] ?>"><?php endif; ?>

          <div class="form-group">
            <label class="form-label">นิยาย (Series) *</label>
            <select class="form-control" name="series_id" required>
              <option value="">-- เลือก --</option>
              <?php foreach ($all_series as $s): ?>
                <option value="<?= $s['id'] ?>" <?= ($edit_ep['series_id']??$filter_series)==$s['id']?'selected':'' ?>><?= e($s['title']) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div style="display:grid; grid-template-columns:1fr 2fr; gap:.75rem;">
            <div class="form-group">
              <label class="form-label">ลำดับตอน</label>
              <input class="form-control" type="number" name="episode_number" value="<?= e($edit_ep['episode_number']??'1') ?>" style="text-align:center;">
            </div>
            <div class="form-group">
              <label class="form-label">ชื่อตอน *</label>
              <input class="form-control" type="text" name="title" required value="<?= e($edit_ep['title']??'') ?>" placeholder="ชื่อตอน...">
            </div>
          </div>

          <!-- Pricing -->
          <div class="form-group">
            <label class="form-label" style="margin-bottom:.6rem;">ราคาปลดล็อก (เหรียญ)</label>
            <div class="price-grid">
              <div class="price-box">
                <label>📖 Text</label>
                <input type="number" name="coin_price_text" value="<?= $edit_ep['coin_price_text']??$def_cp_text ?>" min="0">
              </div>
              <!-- Hidden prices since episodes are strictly text-based -->
              <input type="hidden" name="coin_price_video" value="0">
              <input type="hidden" name="coin_price_both" value="0">
            </div>
            <p class="text-muted text-sm" style="margin-top:.4rem;">ใส่ 0 = ฟรี, ใส่ราคา = ต้องซื้อด้วยเหรียญ</p>
          </div>

          <div class="form-group" style="display:none;">
            <label class="form-label">YouTube Video ID (ยกเลิกใช้แล้ว)</label>
            <input class="form-control" type="hidden" name="youtube_video_id" value="">
          </div>


          <div class="form-group">
            <label class="form-label">สถานะการเผยแพร่</label>
            <div class="publish-toggle">
              <label class="publish-pill draft <?= !($edit_ep['published_at']??null)?'checked':'' ?>">
                <input type="radio" name="published_at" value="" <?= !($edit_ep['published_at']??null)?'checked':'' ?>>
                📝 Draft
              </label>
              <label class="publish-pill live <?= ($edit_ep['published_at']??null)?'checked':'' ?>" id="live-pill">
                <input type="radio" name="published_at" value="<?= $edit_ep['published_at'] ? date('Y-m-d\TH:i',strtotime($edit_ep['published_at'])) : date('Y-m-d\TH:i') ?>" <?= ($edit_ep['published_at']??null)?'checked':'' ?>>
                🟢 เผยแพร่แล้ว
              </label>
            </div>
          </div>

          <div class="form-group">
            <label style="display:flex; align-items:center; gap:.5rem; cursor:pointer; font-weight:600;">
              <input type="checkbox" name="is_premium" value="1" <?= ($edit_ep['is_premium']??1)?'checked':'' ?>>
              🔒 ล็อก (ต้องซื้อปลดล็อก)
            </label>
          </div>

          <div class="form-group">
            <label class="form-label">เนื้อหานิยาย (Text)</label>
            <textarea class="form-control" name="text_content" rows="10" style="font-family:monospace; font-size:.9rem; line-height:1.7;"><?= e($edit_ep['text_content']??'') ?></textarea>
          </div>

          <div style="display:flex; gap:.75rem; margin-top:1rem; position:sticky; bottom:0; background:var(--clr-surface); padding:.75rem 0; border-top:1px solid var(--clr-border);">
            <button class="btn btn--primary" type="submit" style="flex:1;"><?= $edit_ep?'💾 บันทึก':'➕ เพิ่มตอน' ?></button>
            <?php if ($edit_ep): ?>
              <a href="ad_episodes.php?series_id=<?= $edit_ep['series_id'] ?>" class="btn btn--ghost" style="flex:0 0 auto;">ยกเลิก</a>
            <?php endif; ?>
          </div>
        </form>
      </div>
    </div>

    <!-- RIGHT: Episode List -->
    <div>
      <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:.75rem; margin-bottom:1rem;">
        <h2 style="font-size:1.1rem; color:var(--clr-muted);">รายการตอน (<?= $total_items ?> ตอน)</h2>
        <form method="get" style="display:flex; gap:.5rem; flex-wrap:wrap;">
          <input type="text" name="search" class="form-control" placeholder="ค้นหา..." value="<?= e($search) ?>" style="width:150px;">
          <select name="series_id" class="form-control" style="width:auto;" onchange="this.form.submit()">
            <option value="">ทุกเรื่อง</option>
            <?php foreach ($all_series as $s): ?>
              <option value="<?= $s['id'] ?>" <?= $filter_series==$s['id']?'selected':'' ?>><?= e($s['title']) ?></option>
            <?php endforeach; ?>
          </select>
          <button class="btn btn--secondary btn--sm" type="submit">🔍</button>
        </form>
      </div>

      <div class="ep-table-wrap">
        <table>
          <thead>
            <tr>
              <th>ตอนที่</th>
              <th>ชื่อตอน</th>
              <th>Series</th>
              <th>Text (เหรียญ)</th>
              <th>สถานะ</th>
              <th style="text-align:right;">จัดการ</th>
            </tr>
          </thead>
          <tbody>
            <?php if (!$episodes): ?>
              <tr><td colspan="8" style="text-align:center; padding:3rem; color:var(--clr-muted);">ยังไม่มีตอน — กรอกฟอร์มด้านซ้ายเพื่อเพิ่ม</td></tr>
            <?php endif; ?>
            <?php foreach ($episodes as $ep): ?>
            <tr>
              <td style="font-weight:700; color:var(--clr-accent);"><?= format_ep_number($ep['episode_number']) ?></td>
              <td>
                <strong><?= e($ep['title']) ?></strong>
                <?= $ep['is_premium'] ? '<span style="font-size:.7rem;margin-left:.25rem;">🔒</span>' : '<span style="font-size:.7rem;margin-left:.25rem;">🔓</span>' ?>
              </td>
              <td class="text-muted text-sm"><?= e($ep['series_title']) ?></td>
              <td style="font-size:.8rem; font-weight:600; color:var(--clr-jade);"><?= $ep['coin_price_text'] ? $ep['coin_price_text'].'🪙' : '฿0' ?></td>
              <td>
                <?php if ($ep['published_at'] && strtotime($ep['published_at']) <= time()): ?>
                  <span class="badge badge--approved" style="font-size:.72rem;">🟢 Live</span>
                <?php else: ?>
                  <span class="badge badge--pending" style="font-size:.72rem;">📝 Draft</span>
                <?php endif; ?>
              </td>
              <td style="text-align:right;">
                <div style="display:flex; gap:.4rem; justify-content:flex-end;">
                  <a href="?edit=<?= $ep['id'] ?>&series_id=<?= $ep['series_id'] ?>" class="btn btn--ghost btn--sm">✏️</a>
                  <form method="post" style="margin:0;" onsubmit="return confirm('ลบตอนนี้?')">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action_delete" value="1">
                    <input type="hidden" name="ep_id" value="<?= $ep['id'] ?>">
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
          <a href="?page=<?= $i ?>&series_id=<?= $filter_series ?>&search=<?= urlencode($search) ?>" class="btn <?= $i==$page?'btn--primary':'btn--ghost' ?> btn--sm"><?= $i ?></a>
        <?php elseif(abs($i-$page)==3): ?><span class="text-muted">…</span><?php endif; endfor; ?>
      </div>
      <?php endif; ?>
    </div>

  </div><!-- /ep-layout -->
</div>
</main>

<script>
// Publish toggle pills
document.querySelectorAll('.publish-toggle .publish-pill input').forEach(r => {
  r.addEventListener('change', () => {
    document.querySelectorAll('.publish-pill').forEach(p => p.classList.remove('checked'));
    r.closest('.publish-pill').classList.add('checked');
  });
});
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>