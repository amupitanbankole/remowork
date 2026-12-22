<?php
declare(strict_types=1);

/**
 * Store an in-app notification. Email delivery is deliberately separate so a
 * missing SMTP configuration can never block an application or hiring update.
 */
function create_notification(PDO $pdo, int $userId, string $type, string $title, string $message, ?string $actionUrl = null): void
{
    if ($userId < 1) return;
    $stmt = $pdo->prepare('INSERT INTO notifications (user_id, notification_type, title, message, action_url) VALUES (?, ?, ?, ?, ?)');
    $stmt->execute([$userId, $type, mb_substr($title, 0, 180), mb_substr($message, 0, 500), $actionUrl]);
}

function unread_notification_count(PDO $pdo, int $userId): int
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0');
    $stmt->execute([$userId]);
    return (int) $stmt->fetchColumn();
}
