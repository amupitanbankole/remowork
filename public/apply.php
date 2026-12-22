<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';
$user = require_role('employee');
$pdo = db();
$jobId = filter_input(INPUT_GET, 'job_id', FILTER_VALIDATE_INT);
if ($_SERVER['REQUEST_METHOD'] === 'POST') $jobId = filter_input(INPUT_POST, 'job_id', FILTER_VALIDATE_INT);
if (!$jobId) { set_flash('danger','Invalid vacancy.'); redirect('jobs.php'); }
$stmt = $pdo->prepare("SELECT j.id,j.title,j.slug,e.name AS company_name,
 CASE WHEN j.remote_scope='worldwide' OR EXISTS(SELECT 1 FROM job_countries jc WHERE jc.job_id=j.id AND jc.country_code='NG' AND jc.eligibility_type='eligible') THEN 1 ELSE 0 END AS accepts_ng
 FROM jobs j INNER JOIN employers e ON e.id=j.employer_id
 WHERE e.owner_user_id IS NOT NULL AND j.id=? AND j.status='published' AND (j.expires_at IS NULL OR j.expires_at>=CURDATE()) LIMIT 1");
$stmt->execute([$jobId]); $job = $stmt->fetch();
if (!$job || (int)$job['accepts_ng'] !== 1) { set_flash('warning','This vacancy is unavailable or Nigeria eligibility is not confirmed.'); redirect('jobs.php'); }
$profileStmt = $pdo->prepare('SELECT cv_path FROM user_profiles WHERE user_id=?'); $profileStmt->execute([$user['id']]); $profile = $profileStmt->fetch() ?: [];
$existingStmt = $pdo->prepare("SELECT application_status FROM applications WHERE user_id=? AND job_id=?"); $existingStmt->execute([$user['id'],$jobId]); $existing = $existingStmt->fetch();
if ($existing && $existing['application_status'] !== 'withdrawn') { set_flash('info','You have already applied for this vacancy.'); redirect('employee/applications.php'); }
$errors=[]; $coverLetter='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $coverLetter=trim((string)($_POST['cover_letter']??''));
    if (mb_strlen($coverLetter)>5000) $errors[]='Cover letter must be 5,000 characters or fewer.';
    if (!$errors) {
        $insert=$pdo->prepare("INSERT INTO applications(user_id,job_id,application_status,applied_at,cover_letter,cv_path)
          VALUES(?,?,'applied',NOW(),?,?)
          ON DUPLICATE KEY UPDATE application_status='applied',applied_at=NOW(),cover_letter=VALUES(cover_letter),cv_path=VALUES(cv_path),employer_notes=NULL,interview_at=NULL,interview_location=NULL,interview_message=NULL,reviewed_at=NULL");
        $insert->execute([$user['id'],$jobId,$coverLetter!==''?$coverLetter:null,$profile['cv_path']??null]);
        create_notification($pdo, (int) $user['id'], 'application_submitted', 'Application submitted', 'Your application for '.$job['title'].' at '.$job['company_name'].' was submitted successfully.', 'employee/applications.php');
        $employerOwner = $pdo->prepare('SELECT e.owner_user_id FROM jobs j INNER JOIN employers e ON e.id = j.employer_id WHERE j.id = ? LIMIT 1');
        $employerOwner->execute([$jobId]);
        $employerUserId = (int) $employerOwner->fetchColumn();
        if ($employerUserId > 0) {
            create_notification($pdo, $employerUserId, 'new_application', 'New job application', $user['full_name'].' applied for '.$job['title'].'.', 'employer/applications.php?job_id='.$jobId);
        }
        set_flash('success','Your application has been submitted to '.$job['company_name'].'.');
        redirect('employee/applications.php');
    }
}
page_header('Apply for '.$job['title']);
?>
<div class="mb-3"><a href="<?= e(app_url('job.php?slug='.urlencode($job['slug']))) ?>">← Back to vacancy</a></div>
<div class="row justify-content-center"><div class="col-lg-8"><div class="page-card p-4 p-lg-5">
<h1 class="h3 fw-bold">Apply for <?= e($job['title']) ?></h1><p class="text-secondary"><?= e($job['company_name']) ?></p>
<?php foreach($errors as $error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endforeach; ?>
<div class="alert alert-info small">Your RemoWork profile and saved CV will be shared with this employer for recruitment purposes.</div>
<?php if (empty($profile['cv_path'])): ?><div class="alert alert-warning">You have not uploaded a CV. <a href="<?= e(app_url('employee/profile.php')) ?>">Upload your CV</a> before applying, or continue without one.</div><?php else: ?><p class="small text-success">Your current CV will be attached to this application.</p><?php endif; ?>
<form method="post"><?= csrf_field() ?><input type="hidden" name="job_id" value="<?= (int)$jobId ?>">
<div class="mb-3"><label class="form-label" for="cover_letter">Cover letter / message (optional)</label><textarea class="form-control" id="cover_letter" name="cover_letter" rows="8" maxlength="5000"><?= e($coverLetter) ?></textarea></div>
<button class="btn btn-primary btn-lg" type="submit">Submit application</button>
</form></div></div></div>
<?php page_footer(); ?>
