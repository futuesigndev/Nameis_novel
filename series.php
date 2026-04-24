<?php
// series.php — รายการตอน พร้อมสถานะ Free/Owned/Locked ต่อตอน
require_once __DIR__ . '/config.php';

$slug = $_GET['slug'] ?? '';
if (!$slug) redirect('/');

$series = db()->prepare('SELECT * FROM series WHERE slug = ? LIMIT 1');
$series->execute([$slug]);
$series = $series->fetch();
if (!$series) { http_response_code(404); echo '404 Not Found'; exit; }

$member = current_member();

// ── Sorting & Searching ──────────────────────────────────
$sort = ($_GET['sort'] ?? '') === 'desc' ? 'DESC' : 'ASC';
$search_ep = trim($_GET['search_ep'] ?? '');

// ดึงตอนทั้งหมดที่ published
$sql = 'SELECT id, episode_number, title, summary, is_premium,
               coin_price_text, coin_price_video, coin_price_both, published_at
        FROM episodes WHERE series_id = ? AND published_at IS NOT NULL';
$params = [$series['id']];

if ($search_ep) {
    $sql .= ' AND (episode_number = ? OR title LIKE ?)';
    $params[] = $search_ep;
    $params[] = "%$search_ep%";
}

$sql .= " ORDER BY episode_number $sort";
$episodes = db()->prepare($sql);
$episodes->execute($params);
$episodes = $episodes->fetchAll();

// ── ดึง unlock status ของ member ──────────────────────────
$unlock_map  = [];
$watched_ids = [];

if ($member) {
    $is_admin = ($member['is_admin'] || $member['tier'] === 'admin');
    $has_active_tier = ($member['tier'] !== 'free');
    $ep_ids = array_column($episodes, 'id') ?: [0];
    
    $stmt = db()->prepare(
        'SELECT episode_id, unlock_type FROM episode_unlocks
         WHERE member_id = ? AND episode_id IN (' .
         implode(',', array_fill(0, count($ep_ids), '?')) . ')'
    );
    $stmt->execute(array_merge([$member['id']], $ep_ids));
    foreach ($stmt->fetchAll() as $row) {
        $t = $row['unlock_type'];
        $unlock_map[$row['episode_id']]['text']  = ($t === 'text' || $t === 'both');
        $unlock_map[$row['episode_id']]['video'] = ($t === 'video'|| $t === 'both');
    }

    $bundles = db()->prepare(
        'SELECT sb.ep_from, sb.ep_to FROM series_bundle_purchases sbp
         JOIN series_bundles sb ON sb.id=sbp.bundle_id
         WHERE sbp.member_id=? AND sb.series_id=?'
    );
    $bundles->execute([$member['id'], $series['id']]);
    $owned_bundles = $bundles->fetchAll();

    $wp = db()->prepare('SELECT episode_id FROM watch_progress WHERE member_id=?');
    $wp->execute([$member['id']]);
    $watched_ids = array_column($wp->fetchAll(), 'episode_id');
}

function ep_status($member, $ep, $unlock_map, $owned_bundles, $has_active_tier): array {
    if (!$ep['is_premium'] || $ep['coin_price_text'] <= 0) return ['text'=>true,'video'=>true,'free'=>true];
    if (!$member) return ['text'=>false,'video'=>false,'free'=>false];
    if ($member['is_admin'] || $member['tier'] === 'admin') return ['text'=>true,'video'=>true,'free'=>false];
    
    // บัตรผ่าน (Tier != free) ให้สิทธิ์แค่ Video
    $tier_text  = false;
    $tier_video = ($member['tier'] !== 'free');

    $by_coin  = $unlock_map[$ep['id']] ?? ['text'=>false,'video'=>false];
    $in_bundle = false;
    foreach ($owned_bundles ?? [] as $b) {
        if ($b['ep_to'] == 0 || ($b['ep_from'] <= $ep['episode_number'] && $b['ep_to'] >= $ep['episode_number'])) {
            $in_bundle = true; break;
        }
    }
    return ['text'=>$by_coin['text']||$in_bundle||$tier_text, 'video'=>$by_coin['video']||$in_bundle||$tier_video, 'free'=>false];
}

$page_title = $series['title'];
$meta_desc  = mb_substr($series['description'] ?? 'อ่านนิยาย ' . $series['title'], 0, 155);
require_once __DIR__ . '/includes/header.php';
?>
<main>
<div class="container" style="padding-top:2rem;padding-bottom:3rem;">

  <div class="series-header" style="display:flex; gap:1.5rem; margin-bottom:2rem; flex-wrap:wrap;">
    <div style="flex:0 0 160px;">
      <?php if ($series['cover_image']): ?>
        <img src="<?= SITE_URL ?>/uploads/covers/<?= e($series['cover_image']) ?>" style="width:100%;border-radius:var(--r-md);box-shadow:var(--shadow-md);">
      <?php else: ?>
        <div style="width:100%;aspect-ratio:2/3;background:#2d1810;border-radius:var(--r-md);display:flex;align-items:center;justify-content:center;font-size:3rem;">📖</div>
      <?php endif; ?>
    </div>
    <div style="flex:1; min-width:280px;">
      <h1><?= e($series['title']) ?></h1>
      <p class="text-muted"><?= count($episodes) ?> ตอน · <?= $series['status'] ?></p>
      <p class="mt-2"><?= nl2br(e($series['description'])) ?></p>
    </div>
  </div>

  <div class="flex" style="justify-content:space-between; align-items:flex-end; margin-bottom:1rem; flex-wrap:wrap; gap:1rem;">
    <div class="flex gap-2 text-sm text-muted">
      <span>🔓 ฟรี</span> <span>📖 อ่านได้</span> <span>🔒 ล็อก</span>
    </div>
    <form method="get" class="flex gap-1">
      <input type="hidden" name="slug" value="<?= e($slug) ?>">
      <input type="text" name="search_ep" class="form-control" placeholder="ค้นตอน..." value="<?= e($search_ep) ?>" style="width:100px;">
      <select name="sort" class="form-control" onchange="this.form.submit()">
        <option value="asc" <?= $sort==='ASC'?'selected':'' ?>>เก่า → ใหม่</option>
        <option value="desc" <?= $sort==='DESC'?'selected':'' ?>>ใหม่ → เก่า</option>
      </select>
    </form>
  </div>

  <div class="card">
    <?php if ($episodes): ?>
      <?php 
      if ($search_ep) {
          foreach ($episodes as $ep) render_episode_row($ep, $member, $unlock_map, $owned_bundles ?? [], $has_active_tier ?? false, $watched_ids);
      } else {
          $groups = [];
          foreach ($episodes as $ep) {
              $group_index = ($ep['episode_number'] <= 0) ? 0 : floor(($ep['episode_number'] - 0.1) / 100);
              $groups[$group_index][] = $ep;
          }
          if ($sort === 'DESC') krsort($groups); else ksort($groups);

          $count = 0;
          foreach ($groups as $idx => $group_eps) {
              $count++;
              $is_open = ($count === 1) ? 'open' : '';
              $label = "ตอนที่ " . ($idx * 100 + 1) . " - " . (($idx + 1) * 100);
              if ($idx == 0) {
                  $has_pro = false; foreach($group_eps as $gep) if($gep['episode_number'] <= 0) $has_pro = true;
                  if ($has_pro) $label = "บทนำ และ ตอนที่ 1 - 100";
              }
              ?>
              <details class="ep-group" <?= $is_open ?>>
                <summary class="ep-group__header"><?= $label ?></summary>
                <div class="ep-group__content">
                  <?php foreach ($group_eps as $ep) render_episode_row($ep, $member, $unlock_map, $owned_bundles ?? [], $has_active_tier ?? false, $watched_ids); ?>
                </div>
              </details>
      <?php } } ?>
    <?php else: ?>
      <div class="card__body text-center text-muted">ยังไม่มีตอน</div>
    <?php endif; ?>
  </div>
</div>
</main>

<?php 
function render_episode_row($ep, $member, $unlock_map, $owned_bundles, $has_active_tier, $watched_ids) {
    $status    = ep_status($member, $ep, $unlock_map, $owned_bundles, $has_active_tier);
    $is_watched = in_array($ep['id'], $watched_ids);
    $ep_url    = SITE_URL . '/episode.php?id=' . $ep['id'];
    ?>
    <div class="ep-row">
        <?php 
          $ep_label = format_ep_number($ep['episode_number']);
        ?>
        <span class="ep-row__num"><?= $ep_label ?></span>
        <span style="min-width:4.5rem; text-align:center;">
          <?php if ($status['free']): ?> 
            <span style="background:#e8f5e9; color:#2e7d32; padding:2px 8px; border-radius:12px; font-size:0.75rem; font-weight:700;">🔓 ฟรี</span>
          <?php elseif ($status['text']): ?> 
            <span style="background:#fff8e1; color:#f57f17; padding:2px 8px; border-radius:12px; font-size:0.75rem; font-weight:700;">📖 อ่านได้</span>
          <?php else: ?> 
            <span style="background:#f5f5f5; color:#616161; padding:2px 8px; border-radius:12px; font-size:0.75rem; font-weight:700;">🪙 <?= (int)$ep['coin_price_text'] ?></span>
          <?php endif; ?>
        </span>
        <span class="ep-row__title">
          <a href="<?= $ep_url ?>" class="<?= (!$status['text'] && !$status['video']) ? 'text-muted' : '' ?>"><?= e($ep['title']) ?></a>
        </span>
        <?php if ($is_watched): ?>✅<?php endif; ?>
        <a href="<?= $ep_url ?>" class="btn btn--primary btn--sm">อ่านเนื้อหา</a>
    </div>
<?php } ?>

<style>
.ep-group { border-bottom: 1px solid var(--clr-border); }
.ep-group__header { padding: 1rem; cursor: pointer; font-weight: bold; background: #f9f9f9; display: flex; align-items: center; }
.ep-group[open] .ep-group__header { border-bottom: 1px solid var(--clr-border); color: brown; }
.ep-row { display: flex; align-items: center; padding: 0.75rem 1rem; border-bottom: 1px solid #eee; gap: 1rem; }
.ep-row:last-child { border-bottom: none; }
.ep-row__num { min-width: 2rem; font-weight: bold; color: #888; }
.ep-row__title { flex: 1; }
.text-muted { color: #aaa; }
</style>
<?php require_once __DIR__ . '/includes/footer.php'; ?>