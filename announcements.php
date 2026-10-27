<?php
require_once __DIR__ . '/includes/auth.php';
// Logged-in residents use the Services page as their home; these are public-only pages.
if (is_logged_in() && !is_internal()) redirect(role_home());
// Public page — accessible whether logged in or not.

$announcements = $conn->query("
    SELECT a.*, u.first_name, u.last_name
    FROM announcements a
    LEFT JOIN users u ON u.user_id = a.posted_by
    WHERE a.is_active = 1
    ORDER BY a.created_at DESC
")->fetch_all(MYSQLI_ASSOC);

$page_title = "Announcements";
include __DIR__ . '/includes/header.php';
?>

<div class="contact-hero text-center mb-4">
  <h1>News &amp; Announcements</h1>
  <p>Everything the barangay has posted, in one place — advisories, activities, and updates from Barangay Daang-Bakal.</p>
</div>

<?php if (count($announcements) === 0): ?>
  <div class="text-center text-muted py-5">
    <i class="bi bi-newspaper" style="font-size:2.5rem;"></i>
    <p class="mt-3 mb-0">No announcements have been posted yet.</p>
  </div>
<?php else: ?>
  <div class="announcement-list">
    <?php foreach ($announcements as $a): ?>
      <article class="announcement-card">
        <?php if ($a['image_path']): ?>
          <div class="announcement-photo">
            <img src="<?= htmlspecialchars(upload_url($a['image_path'])) ?>" alt="<?= htmlspecialchars($a['title']) ?>" class="img-fluid">
          </div>
        <?php endif; ?>
        <div class="announcement-body">
          <small class="text-muted">
            <i class="bi bi-calendar3"></i> <?= date('F d, Y', strtotime($a['created_at'])) ?>
            <?php if (!empty($a['first_name'])): ?>
              &nbsp;&middot;&nbsp; Posted by <?= htmlspecialchars($a['first_name'] . ' ' . $a['last_name']) ?>
            <?php endif; ?>
          </small>
          <h3><?= htmlspecialchars($a['title']) ?></h3>
          <p><?= nl2br(htmlspecialchars($a['content'])) ?></p>
        </div>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>

<?php include __DIR__ . '/includes/footer.php'; ?>
