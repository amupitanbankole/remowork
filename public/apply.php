<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';
$user=require_role('employee');
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('Method not allowed.');}
verify_csrf();$id=filter_input(INPUT_POST,'job_id',FILTER_VALIDATE_INT);
if(!$id){set_flash('danger','Invalid vacancy.');redirect('jobs.php');}
$pdo=db();
$s=$pdo->prepare("SELECT j.application_url FROM jobs j WHERE j.id=? AND j.status='published' AND (j.expires_at IS NULL OR j.expires_at>=CURDATE()) AND (j.remote_scope='worldwide' OR EXISTS(SELECT 1 FROM job_countries jc WHERE jc.job_id=j.id AND jc.country_code='NG' AND jc.eligibility_type='eligible')) LIMIT 1");
$s->execute([$id]);$job=$s->fetch();
if(!$job||!filter_var($job['application_url'],FILTER_VALIDATE_URL)){set_flash('warning','Vacancy unavailable or Nigeria eligibility is unconfirmed.');redirect('jobs.php');}
$s=$pdo->prepare("INSERT INTO applications(user_id,job_id,application_status,applied_at) VALUES(?,?,'applied',NOW()) ON DUPLICATE KEY UPDATE application_status=IF(application_status='saved','applied',application_status),applied_at=COALESCE(applied_at,VALUES(applied_at))");
$s->execute([$user['id'],$id]);
header('Location: '.$job['application_url'],true,303);exit;
