// assets/js/progress.js — AJAX progress tracker
// เรียกใช้ใน episode.php เพื่อบันทึก progress อัตโนมัติ
(function () {
  var epId = document.getElementById('yt-player') ? window.__EP_ID__ : null;
  if (!epId) return;

  // บันทึกทันทีที่โหลดหน้า (ตรงนี้ Server-side ทำแล้ว แต่ AJAX backup ไว้กันกรณีพิเศษ)
  fetch('/api/progress.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body: 'episode_id=' + encodeURIComponent(epId)
  }).catch(function () {
    // ถ้า InfinityFree ช้า ก็ไม่ได้เสียหายอะไร server-side บันทึกไว้แล้ว
  });
})();
