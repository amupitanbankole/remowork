<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/bootstrap.php';
$user = require_role('employee','employer');
$pdo = db();
if ($user['role'] === 'employee') {
    $stmt=$pdo->prepare('SELECT cv_path FROM user_profiles WHERE user_id=?'); $stmt->execute([$user['id']]); $path=$stmt->fetchColumn();
} else {
    $applicationId=filter_input(INPUT_GET,'application_id',FILTER_VALIDATE_INT);
    if (!$applicationId) { http_response_code(404); exit('CV not found.'); }
    $stmt=$pdo->prepare("SELECT a.cv_path FROM applications a INNER JOIN jobs j ON j.id=a.job_id INNER JOIN employers e ON e.id=j.employer_id WHERE a.id=? AND e.owner_user_id=? LIMIT 1");
    $stmt->execute([$applicationId,$user['id']]); $path=$stmt->fetchColumn();
}
if (!$path || !preg_match('#^storage/resumes/[a-f0-9]{48}\.(pdf|doc|docx)$#', $path)) { http_response_code(404); exit('CV not found.'); }
$file=dirname(__DIR__,2).'/'.$path;
if (!is_file($file)) { http_response_code(404); exit('CV file is unavailable.'); }
$extension=strtolower(pathinfo($file,PATHINFO_EXTENSION));
$mime=['pdf'=>'application/pdf','doc'=>'application/msword','docx'=>'application/vnd.openxmlformats-officedocument.wordprocessingml.document'][$extension];
header('Content-Type: '.$mime); header('Content-Length: '.(string)filesize($file)); header('Content-Disposition: attachment; filename="candidate-cv.'.$extension.'"'); header('X-Content-Type-Options: nosniff');
readfile($file); exit;
