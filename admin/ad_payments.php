<?php
require_once __DIR__ . '/../config.php';
$admin = require_login('/login.php');
if (!$admin['is_admin']) { http_response_code(403); exit('Access denied'); }

$db  = db();
$msg = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $pay_id = (int) $_POST['payment_id'];
    $action = $_POST['action'] ?? '';
    $note   = trim($_POST['note'] ?? '');

    $pay = $db->prepare('SELECT * FROM payments WHERE id=? LIMIT 1');
    $pay->execute([$pay_id]);
    $pay = $pay->fetch();

    if ($pay && $pay['status'] === 'pending') {
        if ($action === 'approve') {
            switch ($pay['payment_type']) {
                case 'tier_upgrade':
                    $m = $db->prepare('SELECT tier, tier_expires_at FROM members WHERE id=? LIMIT 1');
                    $m->execute([$pay['member_id']]);
                    $m = $m->fetch();
                    $base    = ($m['tier_expires_at'] && strtotime($m['tier_expires_at']) > time()) ? strtotime($m['tier_expires_at']) : time();
                    $expires = date('Y-m-d H:i:s', strtotime("+{$pay['plan_days']} days", $base));
                    $plans   = get_subscription_plans(false);
                    $new_tier = 'premium';
                    foreach ($plans as $p) { if ($p['days'] == $pay['plan_days']) { $new_tier = $p['tier']; break; } }
                    $db->prepare("UPDATE members SET tier=?, tier_expires_at=? WHERE id=?")->execute([$new_tier, $expires, $pay['member_id']]);
                    $chk = $db->prepare("SELECT yt_group_id FROM members WHERE id=?");
                    $chk->execute([$pay['member_id']]);
                    $curr_yt = $chk->fetchColumn();
                    if (!$curr_yt) {
                        $grp = $db->query("SELECT yg.id FROM youtube_groups yg LEFT JOIN members m ON m.yt_group_id=yg.id GROUP BY yg.id,yg.max_capacity HAVING COUNT(m.id)<yg.max_capacity ORDER BY yg.id ASC LIMIT 1")->fetchColumn();
                        if (!$grp) {
                            $next_num = $db->query("SELECT COUNT(*)+1 FROM youtube_groups")->fetchColumn();
                            $new_name = "Group ".chr(64+($next_num<=26?$next_num:26));
                            if ($next_num>26) $new_name .= ($next_num-26);
                            $db->prepare("INSERT INTO youtube_groups (name) VALUES (?)")->execute([$new_name]);
                            $grp = $db->lastInsertId();
                        }
                        $db->prepare("UPDATE members SET yt_group_id=?,yt_sync_status='pending' WHERE id=?")->execute([$grp,$pay['member_id']]);
                    } else {
                        $db->prepare("UPDATE members SET yt_sync_status='pending' WHERE id=?")->execute([$pay['member_id']]);
                    }
                    $msg = "✅ อนุมัติแล้ว — Tier [{$new_tier}] ถึง ".date('d/m/Y',strtotime($expires));
                    break;
                case 'coin_topup':
                    $coins = (int) $pay['coins_granted'];
                    $db->prepare('UPDATE members SET coins=coins+? WHERE id=?')->execute([$coins,$pay['member_id']]);
                    $bal = $db->prepare('SELECT coins FROM members WHERE id=? LIMIT 1');
                    $bal->execute([$pay['member_id']]);
                    $bal = $bal->fetch();
                    $db->prepare('INSERT INTO coin_transactions (member_id,delta,reason,ref_id,balance) VALUES (?,?,?,?,?)')->execute([$pay['member_id'],$coins,'topup',$pay['id'],$bal['coins']]);
                    $msg = "✅ เติมเหรียญแล้ว {$coins} เหรียญ";
                    break;
                case 'series_bundle':
                    $db->prepare('INSERT IGNORE INTO series_bundle_purchases (member_id,bundle_id,payment_id) VALUES (?,?,?)')->execute([$pay['member_id'],$pay['bundle_id'],$pay['id']]);
                    $msg = "✅ Bundle ปลดล็อกแล้ว";
                    break;
            }
            $db->prepare("UPDATE payments SET status='approved',note=?,reviewed_at=NOW(),reviewed_by=? WHERE id=?")->execute([$note,$admin['id'],$pay_id]);
            $db->prepare("INSERT INTO admin_logs (admin_id,action,details,ip_address) VALUES (?,?,?,?)")->execute([$admin['id'],'approve_payment',"Approved payment ID:$pay_id Type:{$pay['payment_type']} Amount:{$pay['amount']}",$_SERVER['REMOTE_ADDR']??'']);
        } elseif ($action === 'reject') {
            $db->prepare("UPDATE payments SET status='rejected',note=?,reviewed_at=NOW(),reviewed_by=? WHERE id=?")->execute([$note?:'ไม่ผ่านการตรวจสอบ',$admin['id'],$pay_id]);
            $db->prepare("INSERT INTO admin_logs (admin_id,action,details,ip_address) VALUES (?,?,?,?)")->execute([$admin['id'],'reject_payment',"Rejected payment ID:$pay_id Note:$note",$_SERVER['REMOTE_ADDR']??'']);
            $msg = '❌ ปฏิเสธสลิปแล้ว';
        }
    }
}

$type_labels = ['tier_upgrade'=>'🎫 บัตรผ่าน','coin_topup'=>'🪙 เติมเหรียญ','series_bundle'=>'📦 Bundle'];

$search = trim($_GET['search'] ?? '');
$filter_status = $_GET['status'] ?? 'pending';
$page = max(1,(int)($_GET['page']??1));
$limit = 50; $offset = ($page-1)*$limit;

$wheres=[]; $params=[];
if ($filter_status) { $wheres[]='p.status=?'; $params[]=$filter_status; }
if ($search) { $wheres[]='(m.display_name LIKE ? OR m.email LIKE ?)'; $params[]="%$search%"; $params[]="%$search%"; }
$where_sql = $wheres ? ' WHERE '.implode(' AND ',$wheres) : '';

$total_items = $db->prepare("SELECT COUNT(*) FROM payments p JOIN members m ON m.id=p.member_id".$where_sql);
$total_items->execute($params);
$total_items = $total_items->fetchColumn();
$total_pages = ceil($total_items/$limit);

$payments = $db->prepare("SELECT p.*,m.display_name,m.email,m.tier FROM payments p JOIN members m ON m.id=p.member_id{$where_sql} ORDER BY FIELD(p.status,'pending','approved','rejected'),p.submitted_at ASC LIMIT $limit OFFSET $offset");
$payments->execute($params);
$payments = $payments->fetchAll();

$page_title = 'Admin — จัดการสลิป';
require_once __DIR__ . '/../includes/header.php';
?>
<style>
.pay-container { max-width:1400px; margin:0 auto; padding:2rem 1.5rem 4rem; }
.pay-toolbar { display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:1rem; margin-bottom:1.5rem; }
.pay-toolbar h1 { font-size:1.6rem; }
.filter-bar { display:flex; gap:.5rem; flex-wrap:wrap; align-items:center; }
.status-tabs { display:flex; gap:.5rem; margin-bottom:1.5rem; flex-wrap:wrap; }
.status-tab { padding:.5rem 1.25rem; border-radius:999px; font-weight:600; font-size:.85rem; border:2px solid var(--clr-border); background:var(--clr-surface); color:var(--clr-muted); text-decoration:none; transition:all .2s; }
.status-tab.active,.status-tab:hover { border-color:var(--clr-accent); color:var(--clr-accent); background:rgba(201,151,58,.08); }
.pay-table { background:var(--clr-surface); border-radius:var(--r-md); border:1px solid var(--clr-border); overflow:hidden; }
.pay-table table { width:100%; border-collapse:collapse; }
.pay-table th { background:var(--clr-surface2); padding:.9rem 1rem; text-align:left; font-size:.82rem; font-weight:700; color:var(--clr-muted); border-bottom:1px solid var(--clr-border); white-space:nowrap; }
.pay-table td { padding:.85rem 1rem; border-bottom:1px solid var(--clr-border); font-size:.9rem; vertical-align:middle; }
.pay-table tbody tr:last-child td { border-bottom:none; }
.pay-table tbody tr:hover { background:var(--clr-bg-alt); }
.pay-table tbody tr.row-pending { border-left:3px solid #ffb300; }
.copy-btn { background:none; border:1px solid var(--clr-border); border-radius:4px; padding:.2rem .4rem; cursor:pointer; font-size:.75rem; color:var(--clr-muted); transition:all .15s; }
.copy-btn:hover { border-color:var(--clr-jade); color:var(--clr-jade); }
.amount-cell { font-size:1.1rem; font-weight:700; color:var(--clr-accent); }
/* Modal */
.modal-overlay { display:none; position:fixed; inset:0; background:rgba(0,0,0,.7); z-index:9999; align-items:center; justify-content:center; padding:1rem; }
.modal-overlay.open { display:flex; }
.modal-box { background:var(--clr-surface); border-radius:var(--r-lg); width:100%; max-width:700px; max-height:90vh; overflow-y:auto; box-shadow:var(--shadow-lg); }
.modal-header { display:flex; align-items:center; justify-content:space-between; padding:1.5rem 2rem; border-bottom:1px solid var(--clr-border); }
.modal-header h3 { font-size:1.2rem; }
.modal-close { background:none; border:none; font-size:1.5rem; cursor:pointer; color:var(--clr-muted); line-height:1; }
.modal-body { padding:1.5rem 2rem; }
.slip-img-wrap { background:#f5f5f5; border-radius:var(--r-md); overflow:hidden; text-align:center; margin-bottom:1.5rem; min-height:200px; display:flex; align-items:center; justify-content:center; }
.slip-img-wrap img { max-width:100%; max-height:60vh; object-fit:contain; }
.modal-actions { display:flex; gap:.75rem; flex-wrap:wrap; }
.modal-actions .btn { flex:1; min-width:120px; }
.reject-box { margin-top:1rem; display:none; }
.reject-box.show { display:block; }
.history-table { width:100%; border-collapse:collapse; margin-top:.5rem; }
.history-table th,.history-table td { padding:.5rem .75rem; text-align:left; font-size:.82rem; border-bottom:1px solid var(--clr-border); }
.history-table th { color:var(--clr-muted); font-weight:600; background:var(--clr-surface2); }
</style>

<main>
<div class="pay-container">

  <div class="pay-toolbar">
    <h1>💰 จัดการสลิปโอนเงิน</h1>
    <div class="filter-bar">
      <form method="get" class="filter-bar">
        <input type="hidden" name="status" value="<?= e($filter_status) ?>">
        <input type="text" name="search" class="form-control" placeholder="ค้นหา Email/ชื่อ..." value="<?= e($search) ?>" style="width:200px;">
        <button type="submit" class="btn btn--secondary btn--sm">🔍 ค้นหา</button>
      </form>
      <a href="<?= SITE_URL ?>/admin/ad_index.php" class="btn btn--ghost btn--sm">← Dashboard</a>
    </div>
  </div>

  <?php if ($msg): ?>
    <div class="alert alert--success"><?= e($msg) ?></div>
  <?php endif; ?>

  <!-- Status Tabs -->
  <div class="status-tabs">
    <?php
    $tab_counts = [];
    foreach (['pending','approved','rejected',''] as $s) {
        $cnt = $db->prepare("SELECT COUNT(*) FROM payments p JOIN members m ON m.id=p.member_id".($s?" WHERE p.status='$s'":''));
        $cnt->execute(); $tab_counts[$s] = $cnt->fetchColumn();
    }
    $tabs = [['','ทั้งหมด'],['pending','⏳ รอตรวจ'],['approved','✅ อนุมัติ'],['rejected','❌ ปฏิเสธ']];
    foreach ($tabs as [$val,$label]):
    ?>
      <a href="?status=<?= $val ?>&search=<?= urlencode($search) ?>" class="status-tab <?= $filter_status===$val?'active':'' ?>">
        <?= $label ?> (<?= $tab_counts[$val] ?>)
      </a>
    <?php endforeach; ?>
  </div>

  <!-- Table -->
  <div class="pay-table">
    <table>
      <thead>
        <tr>
          <th>วันที่ส่ง</th>
          <th>สมาชิก</th>
          <th>ประเภท / รายละเอียด</th>
          <th>ยอดเงิน</th>
          <th>สลิป</th>
          <th>สถานะ</th>
          <th>การดำเนินการ</th>
        </tr>
      </thead>
      <tbody>
        <?php if (!$payments): ?>
          <tr><td colspan="7" style="text-align:center;padding:3rem;color:var(--clr-muted);">ไม่มีรายการ</td></tr>
        <?php endif; ?>
        <?php foreach ($payments as $p): ?>
        <?php
          $detail = match($p['payment_type']) {
            'tier_upgrade'  => "บัตรผ่าน {$p['plan_days']} วัน",
            'coin_topup'    => number_format($p['coins_granted']).' เหรียญ',
            'series_bundle' => "Bundle #{$p['bundle_id']}",
            default         => $p['payment_type']
          };
          $history = $db->prepare("SELECT payment_type,plan_days,coins_granted,amount,status,submitted_at FROM payments WHERE member_id=? AND id!=? ORDER BY submitted_at DESC LIMIT 5");
          $history->execute([$p['member_id'],$p['id']]);
          $history = $history->fetchAll();
          $hist_json = htmlspecialchars(json_encode($history),ENT_QUOTES);
          $slip_url  = $p['slip_image'] ? SITE_URL.'/admin/slip_view.php?f='.urlencode($p['slip_image']) : '';
        ?>
        <tr class="<?= $p['status']==='pending'?'row-pending':'' ?>"
            data-id="<?= $p['id'] ?>"
            data-member="<?= $p['member_id'] ?>"
            data-name="<?= htmlspecialchars($p['display_name'], ENT_QUOTES) ?>"
            data-slip="<?= htmlspecialchars($slip_url, ENT_QUOTES) ?>"
            data-type="<?= htmlspecialchars($p['payment_type'], ENT_QUOTES) ?>"
            data-detail="<?= htmlspecialchars($detail, ENT_QUOTES) ?>"
            data-amount="<?= $p['amount'] ?>"
            data-status="<?= $p['status'] ?>"
            data-note="<?= htmlspecialchars($p['note']??'', ENT_QUOTES) ?>"
            data-history="<?= $hist_json ?>">
          <td style="white-space:nowrap;">
            <strong><?= date('d/m/Y',strtotime($p['submitted_at'])) ?></strong><br>
            <span class="text-muted text-sm"><?= date('H:i',strtotime($p['submitted_at'])) ?></span>
          </td>
          <td>
            <strong><?= e($p['display_name']) ?></strong><br>
            <span class="text-muted text-sm"><?= e($p['email']) ?></span>
            <button class="copy-btn" onclick="copyText('<?= e($p['email']) ?>',this)" title="ก๊อปปี้อีเมล">📋</button>
          </td>
          <td>
            <span style="font-weight:600;"><?= $type_labels[$p['payment_type']] ?? $p['payment_type'] ?></span><br>
            <span class="text-muted text-sm"><?= $detail ?></span>
          </td>
          <td class="amount-cell"><?= number_format($p['amount'],0) ?> ฿</td>
          <td>
            <?php if ($slip_url): ?>
              <button class="btn btn--ghost btn--sm open-modal-btn">🖼 ดูสลิป</button>
            <?php else: ?>
              <span class="text-muted text-sm">ไม่มี</span>
            <?php endif; ?>
          </td>
          <td>
            <span class="badge badge--<?= $p['status'] ?>">
              <?= ['pending'=>'⏳ รอตรวจ','approved'=>'✅ อนุมัติ','rejected'=>'❌ ปฏิเสธ'][$p['status']] ?? $p['status'] ?>
            </span>
            <?php if ($p['status']==='rejected' && $p['note']): ?>
              <div style="font-size:.75rem;color:var(--clr-danger);margin-top:.25rem;"><?= e($p['note']) ?></div>
            <?php endif; ?>
          </td>
          <td>
            <?php if ($p['status']==='pending'): ?>
              <div style="display:flex;gap:.4rem;flex-wrap:wrap;">
                <button class="btn btn--primary btn--sm open-modal-btn">✅ อนุมัติ</button>
                <button class="btn btn--sm open-modal-btn" style="background:#fef0f0;color:#c53030;border:1px solid #fca5a5;">❌ ปฏิเสธ</button>
              </div>
            <?php else: ?>
              <span class="text-muted text-sm"><?= e($p['note']?:'-') ?></span>
            <?php endif; ?>
          </td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>

  <!-- Pagination -->
  <?php if ($total_pages > 1): ?>
  <div class="flex" style="justify-content:center;gap:.5rem;margin-top:1.5rem;flex-wrap:wrap;">
    <?php for($i=1;$i<=$total_pages;$i++): if($i==1||$i==$total_pages||abs($i-$page)<=2): ?>
      <a href="?page=<?= $i ?>&status=<?= $filter_status ?>&search=<?= urlencode($search) ?>" class="btn <?= $i==$page?'btn--primary':'btn--ghost' ?> btn--sm"><?= $i ?></a>
    <?php elseif(abs($i-$page)==3): ?><span class="text-muted">…</span><?php endif; endfor; ?>
  </div>
  <?php endif; ?>

</div>
</main>

<!-- Modal -->
<div class="modal-overlay" id="slipModal" onclick="if(event.target===this)closeModal()">
  <div class="modal-box">
    <div class="modal-header">
      <div>
        <h3 id="modal-title">ดูสลิป</h3>
        <span class="text-muted text-sm" id="modal-detail"></span>
      </div>
      <button class="modal-close" onclick="closeModal()">✕</button>
    </div>
    <div class="modal-body">
      <!-- Slip Image -->
      <div class="slip-img-wrap" id="slip-img-wrap">
        <img id="modal-slip-img" src="" alt="สลิป">
      </div>

      <!-- Payment Info -->
      <div style="display:flex;gap:1rem;margin-bottom:1.5rem;background:var(--clr-surface2);padding:1rem;border-radius:var(--r-sm);">
        <div style="flex:1;text-align:center;">
          <div class="text-muted text-sm">ยอดเงิน</div>
          <div style="font-size:1.5rem;font-weight:700;color:var(--clr-accent);" id="modal-amount">-</div>
        </div>
        <div style="flex:1;text-align:center;">
          <div class="text-muted text-sm">ประเภท</div>
          <div style="font-weight:600;" id="modal-type">-</div>
        </div>
        <div style="flex:1;text-align:center;">
          <div class="text-muted text-sm">อีเมล</div>
          <div id="modal-email-wrap" style="font-size:.85rem;word-break:break-all;"></div>
        </div>
      </div>

      <!-- History -->
      <details style="margin-bottom:1.5rem;">
        <summary style="cursor:pointer;font-weight:600;font-size:.9rem;color:var(--clr-muted);">📋 ประวัติการโอนก่อนหน้า (คลิกดู)</summary>
        <div id="modal-history" style="margin-top:.75rem;"></div>
      </details>

      <!-- Actions -->
      <form method="post" id="modal-form">
        <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
        <input type="hidden" name="payment_id" id="modal-payment-id">
        <div class="modal-actions" id="modal-pending-actions">
          <button name="action" value="approve" class="btn btn--primary">✅ อนุมัติรายการนี้</button>
          <button type="button" class="btn btn--sm" style="background:#fef0f0;color:#c53030;border:1px solid #fca5a5;flex:1;" onclick="toggleReject()">❌ ปฏิเสธ (ใส่เหตุผล)</button>
        </div>
        <div class="reject-box" id="reject-box">
          <label class="form-label" style="margin-top:1rem;">เหตุผลที่ปฏิเสธ</label>
          <input type="text" name="note" id="reject-note" class="form-control" placeholder="เช่น สลิปซ้ำ, ยอดเงินไม่ตรง">
          <button name="action" value="reject" class="btn btn--full" style="background:#e53935;color:#fff;margin-top:.75rem;">ยืนยันการปฏิเสธ</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
// ดึงข้อมูลจาก data-attributes ของ <tr> เพื่อหลีกเลี่ยงปัญหา JS string escape
document.addEventListener('DOMContentLoaded', function() {
  document.querySelectorAll('.open-modal-btn').forEach(btn => {
    btn.addEventListener('click', function() {
      const row = this.closest('tr');
      openModal(
        row.dataset.id, row.dataset.member, row.dataset.name,
        row.dataset.slip, row.dataset.type, row.dataset.detail,
        row.dataset.amount, row.dataset.status, row.dataset.note,
        row.dataset.history
      );
    });
  });
});

function openModal(payId,memberId,name,slipUrl,type,detail,amount,status,note,histJson) {
  document.getElementById('modal-payment-id').value = payId;
  document.getElementById('modal-title').textContent = 'ดูสลิป: '+name;
  document.getElementById('modal-detail').textContent = detail+' / '+parseFloat(amount).toLocaleString()+' ฿';
  document.getElementById('modal-amount').textContent = parseFloat(amount).toLocaleString()+' ฿';
  document.getElementById('modal-type').textContent = detail;

  // Slip Image
  const imgEl = document.getElementById('modal-slip-img');
  const wrap   = document.getElementById('slip-img-wrap');
  if (slipUrl) {
    imgEl.src = slipUrl;
    wrap.style.display = 'flex';
  } else {
    wrap.style.display = 'none';
  }

  // Actions
  document.getElementById('modal-pending-actions').style.display = (status==='pending') ? 'flex' : 'none';
  document.getElementById('reject-box').classList.remove('show');
  document.getElementById('reject-note').value = '';

  // History
  let hist = [];
  try { hist = JSON.parse(histJson); } catch(e){ console.warn('hist parse err',e); }
  const histEl = document.getElementById('modal-history');
  if (!hist.length) {
    histEl.innerHTML = '<p class="text-muted text-sm" style="padding:.5rem 0;">ไม่มีประวัติก่อนหน้า</p>';
  } else {
    const typeMap = {tier_upgrade:'🎫 บัตรผ่าน', coin_topup:'🪙 เติมเหรียญ', series_bundle:'📦 Bundle'};
    let rows = hist.map(h => `<tr><td>${(h.submitted_at||'').slice(0,10)}</td><td>${typeMap[h.payment_type]||h.payment_type}</td><td style="font-weight:700;color:var(--clr-accent);">${parseFloat(h.amount).toLocaleString()} ฿</td><td><span class="badge badge--${h.status}">${{pending:'⏳ รอ',approved:'✅',rejected:'❌'}[h.status]||h.status}</span></td></tr>`).join('');
    histEl.innerHTML = `<table class="history-table"><thead><tr><th>วันที่</th><th>ประเภท</th><th>ยอด</th><th>สถานะ</th></tr></thead><tbody>${rows}</tbody></table>`;
  }

  document.getElementById('slipModal').classList.add('open');
  document.body.style.overflow = 'hidden';
}

function closeModal() {
  document.getElementById('slipModal').classList.remove('open');
  document.body.style.overflow = '';
}

function toggleReject() {
  document.getElementById('reject-box').classList.toggle('show');
}

function copyText(text, btn) {
  navigator.clipboard.writeText(text).then(()=>{
    const orig = btn.textContent;
    btn.textContent = '✅';
    setTimeout(()=>btn.textContent=orig, 1500);
  });
}

document.addEventListener('keydown', e => { if(e.key==='Escape') closeModal(); });
</script>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
