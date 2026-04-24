<?php // includes/footer.php ?>
</main><!-- /.main closed in layout -->
<footer class="footer">
  <div class="container">
    <p>© <?= date('Y') ?> <strong><?= e(SITE_NAME) ?></strong> — อ่านนิยาย ฟังนิยาย สไตล์สายใน</p>
    <p class="mt-1 text-sm"><a href="<?= SITE_URL ?>/pricing.php">สมัครสมาชิก</a> · <a href="<?= SITE_URL ?>/series.php">รายการนิยาย</a></p>
  </div>
</footer>
<script src="<?= SITE_URL ?>/assets/js/darkmode.js"></script>
<script src="<?= SITE_URL ?>/assets/js/anticopy.js"></script>
<?php if (!empty($extra_js)): ?>
  <?= $extra_js ?>
<?php endif; ?>
</body>
</html>
