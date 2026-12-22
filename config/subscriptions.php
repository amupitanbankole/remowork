<?php
declare(strict_types=1);

/** Ensure every employer always has a usable free or paid subscription. */
function get_employer_subscription(PDO $pdo, int $employerId): array
{
    $pdo->prepare("UPDATE employer_subscriptions SET status='expired' WHERE employer_id=? AND status='active' AND ends_at IS NOT NULL AND ends_at<=NOW()")->execute([$employerId]);
    $stmt=$pdo->prepare("SELECT es.*,sp.name AS plan_name,sp.code AS plan_code,sp.price_ngn,sp.interval_months,sp.active_job_limit
        FROM employer_subscriptions es INNER JOIN subscription_plans sp ON sp.id=es.plan_id
        WHERE es.employer_id=? AND es.status='active' AND (es.ends_at IS NULL OR es.ends_at>NOW())
        ORDER BY es.starts_at DESC,es.id DESC LIMIT 1");
    $stmt->execute([$employerId]); $current=$stmt->fetch();
    if ($current) return $current;

    $free=$pdo->query("SELECT id FROM subscription_plans WHERE code='free' AND is_active=1 LIMIT 1")->fetchColumn();
    if (!$free) throw new RuntimeException('The Free subscription plan is not configured. Run the Module 7 database migration.');
    $insert=$pdo->prepare("INSERT INTO employer_subscriptions (employer_id,plan_id,status,starts_at,ends_at) VALUES (?,?,'active',NOW(),NULL)");
    $insert->execute([$employerId,(int)$free]);
    $stmt->execute([$employerId]);
    $current=$stmt->fetch();
    if (!$current) throw new RuntimeException('Could not load the employer subscription.');
    return $current;
}

function count_employer_active_jobs(PDO $pdo, int $employerId): int
{
    $stmt=$pdo->prepare("SELECT COUNT(*) FROM jobs WHERE employer_id=? AND status IN ('draft','pending','published')");
    $stmt->execute([$employerId]);
    return (int)$stmt->fetchColumn();
}

function employer_can_post_job(PDO $pdo, int $employerId): bool
{
    $subscription=get_employer_subscription($pdo,$employerId);
    $limit=$subscription['active_job_limit'];
    return $limit===null || count_employer_active_jobs($pdo,$employerId)<(int)$limit;
}
