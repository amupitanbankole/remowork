<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';
$user=require_role('employee');
if($_SERVER['REQUEST_METHOD']!=='POST'){http_response_code(405);exit('Method not allowed.');}
verify_csrf();$id=filter_input(INPUT_POST,'job_id',FILTER_VALIDATE_INT);$action=(string)($_POST['action']??'');
if(!$id||!in_array($action,['save','remove'],true)){set_flash('danger','Invalid saved-job request.');redirect('jobs.php');}
$pdo=db();$s=$pdo->prepare("SELECT slug FROM jobs WHERE id=? AND status='published'");$s->execute([$id]);$job=$s->fetch();
if(!$job){set_flash('warning','That vacancy is no longer available.');redirect('jobs.php');}
if($action==='save'){$s=$pdo->prepare('INSERT IGNORE INTO saved_jobs(user_id,job_id) VALUES(?,?)');$s->execute([$user['id'],$id]);set_flash('success','Vacancy saved.');}
else{$s=$pdo->prepare('DELETE FROM saved_jobs WHERE user_id=? AND job_id=?');$s->execute([$user['id'],$id]);set_flash('success','Vacancy removed from saved jobs.');}
redirect('job.php?slug='.rawurlencode($job['slug']));
