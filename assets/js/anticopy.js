// anticopy.js — ป้องกัน copy/right-click ใน Text Zone ของนิยาย
// (ใส่เฉพาะ .novel-text zone ไม่ block ทั้งหน้า)
document.addEventListener('DOMContentLoaded', function () {
  var zones = document.querySelectorAll('.novel-text, .anticopy-zone');
  if (!zones.length) return;

  zones.forEach(function (el) {
    el.classList.add('no-select');

    el.addEventListener('contextmenu', function (e) {
      e.preventDefault();
      return false;
    });

    el.addEventListener('copy', function (e) {
      e.preventDefault();
      if (e.clipboardData) {
        e.clipboardData.setData('text/plain', 'กรุณาสมัครสมาชิก NameIsNovel เพื่ออ่านเนื้อหาเต็ม 🙏');
      }
      return false;
    });

    el.addEventListener('selectstart', function (e) {
      e.preventDefault();
      return false;
    });
  });
});
