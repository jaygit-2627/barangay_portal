<?php if (!empty($use_admin_sidebar)): ?>
    </div><!-- /.admin-content -->
    <footer class="admin-footer">
      &copy; <?= date('Y') ?> <?= SITE_NAME ?> &middot; Admin Panel
    </footer>
  </div><!-- /.admin-main -->
</div><!-- /.admin-shell -->
<?php else: ?>
</div><!-- /.container -->

<footer class="bg-brand text-light py-4 mt-auto">
  <div class="container text-center small">
    <p class="mb-1"><strong><?= SITE_NAME ?></strong></p>
    <p class="mb-2">&copy; <?= date('Y') ?> Barangay Government. All rights reserved. | This portal does not process any online payments — all fees are settled on-site.</p>
    <p class="mb-0 footer-links">
      <?php if (!is_logged_in()): ?>
      <a href="<?= BASE_URL ?>about.php">About</a>
      <span>&middot;</span>
      <a href="<?= BASE_URL ?>our_services.php">Services</a>
      <span>&middot;</span>
      <a href="<?= BASE_URL ?>announcements.php">Announcements</a>
      <span>&middot;</span>
      <a href="<?= BASE_URL ?>contact.php">Contact</a>
      <span>&middot;</span>
      <?php endif; ?>
      <a href="<?= BASE_URL ?>terms.php">Terms &amp; Conditions</a>
    </p>
  </div>
</footer>
<?php endif; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="<?= BASE_URL ?>assets/js/script.js"></script>
<?php if (is_logged_in()): ?>
<script>
window.NOTIF = {
  feed: <?= json_encode(BASE_URL . 'notifications_feed.php') ?>,
  csrf: <?= json_encode(csrf_token()) ?>,
  latestId: <?= (int) notif_latest_id($conn, (int) $_SESSION['user_id']) ?>,
  interval: 30000
};
</script>
<script src="<?= BASE_URL ?>assets/js/notifications.js?v=<?= asset_version('assets/js/notifications.js') ?>"></script>
<?php endif; ?>
</body>
</html>
