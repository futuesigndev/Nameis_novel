<?php
// admin/ad_group_mail.php — YouTube Group Management (Premium Wide Edition)
require_once __DIR__ . '/../config.php';
$admin = require_login('/login.php');
if (!$admin['is_admin']) { http_response_code(403); exit('Access denied'); }

$db  = db();
$msg = '';
$msg_type = 'success';

$current_view_group = (int)($_GET['view_group'] ?? 0);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $action   = $_POST['action']   ?? '';
    $group_id = (int)($_POST['group_id'] ?? 0);
    $member_id= (int)($_POST['member_id'] ?? 0);
    $new_gid  = (int)($_POST['new_group_id'] ?? 0);

    switch ($action) {
        case 'create_group':
            $name = trim($_POST['group_name'] ?? '');
            $cap  = (int)($_POST['max_capacity'] ?? 50);
            if ($name) {
                $db->prepare("INSERT INTO youtube_groups (name, max_capacity) VALUES (?, ?)")->execute([$name, $cap]);
                $msg = "✅ สร้างกลุ่ม '{$name}' เรียบร้อยแล้ว";
            }
            break;
        case 'auto_fill':
            if ($group_id) {
                $g = $db->prepare("SELECT id, max_capacity, (SELECT COUNT(*) FROM members WHERE yt_group_id=yg.id) as current_count FROM youtube_groups yg WHERE id=?");
                $g->execute([$group_id]);
                $group_info = $g->fetch();
                if ($group_info) {
                    $needed = $group_info['max_capacity'] - $group_info['current_count'];
                    if ($needed > 0) {
                        $stmt = $db->prepare("UPDATE members SET yt_group_id = ?, yt_sync_status = 'pending' WHERE yt_group_id IS NULL AND tier != 'free' LIMIT ".(int)$needed);
                        $stmt->execute([$group_id]);
                        $msg = "✅ ดึงสมาชิกเข้ากลุ่มสำเร็จ (" . $stmt->rowCount() . " คน)";
                    } else { $msg = "❌ กลุ่มนี้เต็มแล้ว"; $msg_type = 'warning'; }
                }
            }
            break;
        case 'remove_member':
            if ($member_id) { $db->prepare("UPDATE members SET yt_group_id=NULL, yt_sync_status=NULL WHERE id=?")->execute([$member_id]); $msg = "🗑 นำสมาชิกออกจากกลุ่มแล้ว"; }
            break;
        case 'move_member':
            if ($member_id && $new_gid) { $db->prepare("UPDATE members SET yt_group_id=?, yt_sync_status='pending' WHERE id=?")->execute([$new_gid, $member_id]); $msg = "🔄 ย้ายกลุ่มเรียบร้อย"; }
            break;
    }
}

$groups = $db->query("SELECT yg.*, (SELECT COUNT(*) FROM members WHERE yt_group_id=yg.id) as total_members FROM youtube_groups yg ORDER BY yg.id ASC")->fetchAll();
if (!$current_view_group && !empty($groups)) $current_view_group = $groups[0]['id'];

$group_members = [];
$target_group_name = '';
if ($current_view_group) {
    $stmt = $db->prepare("SELECT name FROM youtube_groups WHERE id=?");
    $stmt->execute([$current_view_group]);
    $target_group_name = $stmt->fetchColumn();
    $stmt = $db->prepare("SELECT id, email, display_name, tier, tier_expires_at FROM members WHERE yt_group_id=? ORDER BY id ASC");
    $stmt->execute([$current_view_group]);
    $group_members = $stmt->fetchAll();
}

$page_title = 'Group Management — Premium Wide';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
:root {
    --p-accent: #c9973a;
    --p-bg: #f8f9fa;
    --p-surface: #ffffff;
    --p-border: #e2e8f0;
    --p-shadow: 0 10px 15px -3px rgba(0, 0, 0, 0.05), 0 4px 6px -2px rgba(0, 0, 0, 0.02);
}
body { background: var(--p-bg); }
.admin-container { max-width: 1400px; margin: 0 auto; padding: 3rem 2rem; }
.admin-header { display: flex; justify-content: space-between; align-items: flex-end; margin-bottom: 3rem; }
.admin-title { margin:0; font-size: 2.2rem; font-weight: 800; color: #1a202c; letter-spacing: -0.02em; }

.layout-grid { display: grid; grid-template-columns: 380px 1fr; gap: 2.5rem; align-items: start; }

.card-p { background: var(--p-surface); border-radius: 20px; border: 1px solid var(--p-border); box-shadow: var(--p-shadow); overflow: hidden; }
.card-p__head { padding: 1.5rem 2rem; border-bottom: 1px solid var(--p-border); background: #ffffff; display: flex; align-items: center; justify-content: space-between; }
.card-p__title { font-size: 1.1rem; font-weight: 700; color: #2d3748; display: flex; align-items: center; gap: 0.75rem; }

/* Group List */
.g-list-item { display: block; padding: 1.25rem 2rem; border-bottom: 1px solid var(--p-border); text-decoration: none; transition: all 0.2s; }
.g-list-item:last-child { border-bottom: none; }
.g-list-item:hover { background: #fcfcfc; transform: translateX(5px); }
.g-list-item.active { background: #fffcf5; border-left: 5px solid var(--p-accent); padding-left: calc(2rem - 5px); }

.g-name { display: block; font-size: 1.05rem; font-weight: 700; color: #1a202c; margin-bottom: 0.5rem; }
.g-progress-wrap { display: flex; align-items: center; gap: 1rem; }
.g-progress-bg { flex: 1; height: 8px; background: #edf2f7; border-radius: 10px; overflow: hidden; }
.g-progress-fill { height: 100%; border-radius: 10px; transition: width 0.5s ease-out; }
.g-count { font-size: 0.85rem; font-weight: 800; color: #4a5568; min-width: 45px; text-align: right; }

/* Member Table */
.table-p { width: 100%; border-collapse: collapse; }
.table-p th { padding: 1.25rem 2rem; background: #fafafa; text-align: left; font-size: 0.75rem; font-weight: 700; color: #718096; text-transform: uppercase; letter-spacing: 0.05em; border-bottom: 1px solid var(--p-border); }
.table-p td { padding: 1.5rem 2rem; border-bottom: 1px solid var(--p-border); font-size: 0.95rem; }
.table-p tr:last-child td { border-bottom: none; }
.table-p tr:hover { background: #fafafa; }

.email-txt { font-weight: 600; color: #2d3748; }
.tier-tag { padding: 0.35rem 0.8rem; border-radius: 30px; font-size: 0.7rem; font-weight: 800; letter-spacing: 0.03em; }
.tier-tag.vip { background: #fffaf0; color: #b7791f; border: 1px solid #fbd38d; }
.tier-tag.premium { background: #ebf8ff; color: #2b6cb0; border: 1px solid #90cdf4; }

.btn-p { border-radius: 12px; font-weight: 700; transition: all 0.2s; cursor: pointer; display: inline-flex; align-items: center; gap: 0.5rem; }
.btn-p--primary { background: var(--p-accent); color: white; border: none; padding: 0.8rem 1.5rem; }
.btn-p--primary:hover { filter: brightness(1.1); transform: translateY(-2px); box-shadow: 0 4px 12px rgba(201,151,58,0.25); }
.btn-p--ghost { background: #f7fafc; color: #4a5568; border: 1px solid #e2e8f0; padding: 0.6rem 1.25rem; font-size: 0.85rem; }

.modal-p { display:none; position:fixed; inset:0; background:rgba(0,0,0,0.4); backdrop-filter: blur(4px); z-index:1000; padding-top:10vh; }
.modal-p__content { background:white; max-width:500px; margin:0 auto; border-radius:24px; box-shadow: 0 25px 50px -12px rgba(0,0,0,0.25); }

.input-p { width: 100%; padding: 0.75rem 1rem; border-radius: 10px; border: 1px solid #e2e8f0; font-size: 1rem; transition: border-color 0.2s; }
.input-p:focus { border-color: var(--p-accent); outline: none; box-shadow: 0 0 0 3px rgba(201,151,58,0.1); }
</style>

<div class="admin-container">
    <header class="admin-header">
        <div>
            <div style="margin-bottom:1rem;">
                <a href="ad_index.php" class="btn-p btn-p--ghost" style="padding:0.4rem 0.8rem; font-size:0.8rem;">← กลับหน้า Admin</a>
            </div>
            <h1 class="admin-title">👥 การจัดการกลุ่มอีเมล</h1>
            <p class="text-muted" style="margin-top:0.5rem; font-size:1.1rem;">บริหารจัดการรายชื่อสมาชิกเข้ากลุ่ม YouTube Private</p>
        </div>
        <button class="btn-p btn-p--primary" onclick="document.getElementById('m-create').style.display='block'">
            <span>+ สร้างกลุ่มใหม่</span>
        </button>
    </header>

    <?php if ($msg): ?>
        <div class="alert alert--success mb-5" style="border-radius:16px; padding:1.5rem; font-weight:600;"><?= $msg ?></div>
    <?php endif; ?>

    <div class="layout-grid">
        <!-- 📂 LEFT: Groups Explorer -->
        <aside class="card-p">
            <div class="card-p__head">
                <span class="card-p__title">📂 รายการกลุ่ม (Groups)</span>
            </div>
            <div style="max-height: 700px; overflow-y: auto;">
                <?php foreach ($groups as $g): ?>
                    <a href="?view_group=<?= $g['id'] ?>" class="g-list-item <?= $current_view_group == $g['id'] ? 'active' : '' ?>">
                        <span class="g-name"><?= e($g['name']) ?></span>
                        <div class="g-progress-wrap">
                            <div class="g-progress-bg">
                                <?php $pct = ($g['total_members']/$g['max_capacity'])*100; ?>
                                <div class="g-progress-fill" style="width:<?= $pct ?>%; background:<?= $pct>=100?'#fc8181':($pct>=80?'#f6ad55':'#68d391') ?>;"></div>
                            </div>
                            <span class="g-count"><?= $g['total_members'] ?>/<?= $g['max_capacity'] ?></span>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        </aside>

        <!-- 📋 RIGHT: Member Insights -->
        <main>
            <div class="card-p">
                <div class="card-p__head" style="padding: 1.5rem 2.5rem; background:#fff;">
                    <div class="card-p__title" style="font-size:1.3rem;">
                        <span>📋 สมาชิกในกลุ่ม: <span style="color:var(--p-accent);"><?= e($target_group_name) ?></span></span>
                    </div>
                    <?php if ($current_view_group): ?>
                        <form method="post" onsubmit="return confirm('ดึงสมาชิกใหม่เข้ากลุ่มนี้อัตโนมัติ?')">
                            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                            <input type="hidden" name="action" value="auto_fill">
                            <input type="hidden" name="group_id" value="<?= $current_view_group ?>">
                            <button type="submit" class="btn-p btn-p--primary" style="padding: 0.6rem 1.2rem; font-size:0.9rem; background:#38a169;">✨ ดึงสมาชิกใหม่</button>
                        </form>
                    <?php endif; ?>
                </div>
                <div class="card-p__body" style="padding:0;">
                    <?php if ($group_members): ?>
                        <table class="table-p">
                            <thead>
                                <tr>
                                    <th>อีเมลสมาชิก</th>
                                    <th>ระดับสมาชิก</th>
                                    <th style="text-align:right;">การจัดการ</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($group_members as $m): ?>
                                    <tr>
                                        <td><span class="email-txt"><?= e($m['email']) ?></span></td>
                                        <td><span class="tier-tag <?= strtolower($m['tier']) ?>"><?= strtoupper($m['tier']) ?></span></td>
                                        <td style="text-align:right;">
                                            <div style="display:inline-flex; align-items:center; gap:0.75rem;">
                                                <form method="post">
                                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                                    <input type="hidden" name="action" value="move_member">
                                                    <input type="hidden" name="member_id" value="<?= $m['id'] ?>">
                                                    <select name="new_group_id" onchange="if(confirm('ย้ายกลุ่มสมาชิก?')) this.form.submit()" class="btn-p btn-p--ghost" style="padding: 0.3rem 0.5rem; font-size: 0.75rem;">
                                                        <option value="">ย้ายกลุ่ม...</option>
                                                        <?php foreach ($groups as $g): if($g['id'] != $current_view_group): ?>
                                                            <option value="<?= $g['id'] ?>"><?= e($g['name']) ?></option>
                                                        <?php endif; endforeach; ?>
                                                    </select>
                                                </form>
                                                <form method="post" onsubmit="return confirm('ลบสมาชิกออกจากกลุ่ม?')">
                                                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                                    <input type="hidden" name="action" value="remove_member">
                                                    <input type="hidden" name="member_id" value="<?= $m['id'] ?>">
                                                    <button type="submit" style="background:none; border:none; cursor:pointer; font-size:1.4rem; color:#e53e3e; padding:0;" title="ลบออก">🗑</button>
                                                </form>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php else: ?>
                        <div style="padding:8rem 2rem; text-align:center;">
                            <div style="font-size:4rem; margin-bottom:1.5rem; opacity:0.1;">📫</div>
                            <p style="font-size:1.1rem; color:#718096; font-style:italic;">กลุ่มนี้ยังว่างเปล่า... ลองดึงสมาชิกเข้ากลุ่มดูสิครับ</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

    <!-- 🏗 Modal: Create Group -->
    <div id="m-create" class="modal-p">
        <div class="modal-p__content">
            <div style="padding:2rem 2.5rem;">
                <h2 style="margin:0 0 1.5rem 0; font-size:1.5rem;">➕ สร้างกลุ่มใหม่</h2>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="create_group">
                    <div class="form-group mb-4">
                        <label class="form-label" style="font-weight:700;">ชื่อกลุ่ม</label>
                        <input type="text" name="group_name" class="input-p" placeholder="เช่น Group C" required>
                    </div>
                    <div class="form-group mb-5">
                        <label class="form-label" style="font-weight:700;">ความจุสมาชิก (แนะนำ 50 คน)</label>
                        <input type="number" name="max_capacity" class="input-p" value="50">
                    </div>
                    <div class="flex gap-3">
                        <button type="submit" class="btn-p btn-p--primary" style="flex:1; justify-content:center; padding:1rem;">💾 บันทึกกลุ่ม</button>
                        <button type="button" class="btn-p btn-p--ghost" onclick="document.getElementById('m-create').style.display='none'" style="padding:1rem;">ยกเลิก</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
