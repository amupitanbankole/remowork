<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';
$user = require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = (string) ($_POST['action'] ?? '');
    $notificationId = filter_input(INPUT_POST, 'notification_id', FILTER_VALIDATE_INT);
    if ($action === 'read_all') {
        $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE user_id = ? AND is_read = 0');
        $stmt->execute([$user['id']]);
        set_flash('success', 'All notifications marked as read.');
    } elseif ($action === 'read_one' && $notificationId) {
        $stmt = $pdo->prepare('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE id = ? AND user_id = ?');
        $stmt->execute([$notificationId, $user['id']]);
        set_flash('success', 'Notification marked as read.');
    }
    redirect('notifications.php');
}

$stmt = $pdo->prepare('SELECT id, notification_type, title, message, action_url, is_read, created_at FROM notifications WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 100');
$stmt->execute([$user['id']]);
$items = $stmt->fetchAll();
$unread = unread_notification_count($pdo, (int) $user['id']);

page_header('Notifications');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
  <div><h1 class="h2 fw-bold mb-1">Notifications</h1><p class="text-secondary mb-0"><?= number_format($unread) ?> unread notification<?= $unread === 1 ? '' : 's' ?>.</p></div>
  <?php if ($unread > 0): ?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="read_all"><button class="btn btn-outline-primary">Mark all as read</button></form><?php endif; ?>
</div>
<?php if (!$items): ?>
  <div class="page-card p-5 text-center"><h2 class="h5 fw-bold">You're all caught up</h2><p class="text-secondary mb-0">New application and recruitment updates will appear here.</p></div>
<?php else: foreach ($items as $item): ?>
  <article class="page-card p-3 p-lg-4 mb-3 <?= (int)$item['is_read'] === 0 ? 'border-primary' : '' ?>">
    <div class="d-flex justify-content-between gap-3">
      <div class="flex-grow-1">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-1"><h2 class="h6 fw-bold mb-0"><?= e($item['title']) ?></h2><?php if ((int)$item['is_read'] === 0): ?><span class="badge text-bg-primary">New</span><?php endif; ?></div>
        <p class="mb-2"><?= e($item['message']) ?></p>
        <div class="small text-secondary"><?= e(date('M j, Y · g:i a', strtotime($item['created_at']))) ?></div>
        <?php if (!empty($item['action_url'])): ?><a class="btn btn-sm btn-link px-0" href="<?= e(app_url(ltrim($item['action_url'], '/'))) ?>">View details →</a><?php endif; ?>
      </div>
      <?php if ((int)$item['is_read'] === 0): ?><form method="post" class="flex-shrink-0"><?= csrf_field() ?><input type="hidden" name="action" value="read_one"><input type="hidden" name="notification_id" value="<?= (int)$item['id'] ?>"><button class="btn btn-sm btn-outline-secondary">Mark read</button></form><?php endif; ?>
    </div>
  </article>
<?php endforeach; endif; ?>
<?php page_footer(); ?>
