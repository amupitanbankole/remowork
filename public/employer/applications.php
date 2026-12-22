<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/bootstrap.php';
$user=require_role('employer');
$pdo=db();
$owner=$pdo->prepare('SELECT id FROM employers WHERE owner_user_id=? LIMIT 1');
$owner->execute([$user['id']]); $employerId=(int)$owner->fetchColumn();
if (!$employerId) { http_response_code(403); exit('Employer workspace is not linked to an organisation.'); }
$statuses=['applied'=>'Applied','reviewing'=>'Reviewing','shortlisted'=>'Shortlisted','interview'=>'Interview','offered'=>'Offer made','hired'=>'Hired','rejected'=>'Rejected','withdrawn'=>'Withdrawn'];
$jobId=filter_input(INPUT_GET,'job_id',FILTER_VALIDATE_INT) ?: filter_input(INPUT_POST,'job_id',FILTER_VALIDATE_INT);
$jobsStmt=$pdo->prepare('SELECT id,title FROM jobs WHERE employer_id=? ORDER BY created_at DESC');
$jobsStmt->execute([$employerId]); $jobs=$jobsStmt->fetchAll();
$selectedJob=null;
if ($jobId) { $check=$pdo->prepare('SELECT id,title FROM jobs WHERE id=? AND employer_id=?'); $check->execute([$jobId,$employerId]); $selectedJob=$check->fetch(); }
if ($jobId && !$selectedJob) { http_response_code(404); exit('Vacancy not found.'); }
$errors=[];
if ($_SERVER['REQUEST_METHOD']==='POST') {
    verify_csrf();
    $applicationId=filter_input(INPUT_POST,'application_id',FILTER_VALIDATE_INT);
    $status=(string)($_POST['application_status']??'');
    $notes=trim((string)($_POST['employer_notes']??''));
    $interviewRaw=trim((string)($_POST['interview_at']??''));
    $location=trim((string)($_POST['interview_location']??''));
    $message=trim((string)($_POST['interview_message']??''));
    if (!$applicationId) $errors[]='Invalid application.';
    if (!isset($statuses[$status]) || $status==='withdrawn') $errors[]='Choose a valid recruitment status.';
    if (mb_strlen($notes)>5000 || mb_strlen($location)>255 || mb_strlen($message)>3000) $errors[]='One or more fields exceed the allowed length.';
    $interviewAt=null;
    if ($interviewRaw!=='') {
        $date=DateTime::createFromFormat('Y-m-d\TH:i',$interviewRaw);
        if (!$date) $errors[]='Enter a valid interview date and time.';
        else $interviewAt=$date->format('Y-m-d H:i:s');
    }
    if ($status==='interview' && !$interviewAt) $errors[]='Set the interview date and time when selecting Interview.';
    if (!$errors) {
        $targetStmt = $pdo->prepare("SELECT a.user_id, a.application_status FROM applications a INNER JOIN jobs j ON j.id=a.job_id INNER JOIN employers e ON e.id=j.employer_id WHERE a.id=? AND j.id=? AND e.owner_user_id=? LIMIT 1");
        $targetStmt->execute([$applicationId, $jobId, $user['id']]);
        $target = $targetStmt->fetch();
        if (!$target) $errors[] = 'Application not found for this vacancy.';
    }
    if (!$errors) {
        $update=$pdo->prepare("UPDATE applications a INNER JOIN jobs j ON j.id=a.job_id INNER JOIN employers e ON e.id=j.employer_id
          SET a.application_status=?,a.employer_notes=?,a.interview_at=?,a.interview_location=?,a.interview_message=?,a.reviewed_at=NOW()
          WHERE a.id=? AND j.id=? AND e.owner_user_id=?");
        $update->execute([$status,$notes!==''?$notes:null,$interviewAt,$location!==''?$location:null,$message!==''?$message:null,$applicationId,$jobId,$user['id']]);
        if ($update->rowCount()===0) {
            $verify=$pdo->prepare('SELECT COUNT(*) FROM applications a INNER JOIN jobs j ON j.id=a.job_id INNER JOIN employers e ON e.id=j.employer_id WHERE a.id=? AND j.id=? AND e.owner_user_id=?');
            $verify->execute([$applicationId,$jobId,$user['id']]);
            if ((int)$verify->fetchColumn()===0) $errors[]='Application not found for this vacancy.';
        }
        if (!$errors) {
            if ($target['application_status'] !== $status || $status === 'interview' || $message !== '') {
                $noticeTitle = $status === 'interview' ? 'Interview scheduled / updated' : 'Application status updated';
                $noticeMessage = 'Your application for '.$selectedJob['title'].' is now '.$statuses[$status].'.';
                if ($status === 'interview' && $interviewAt) $noticeMessage .= ' Interview: '.date('M j, Y g:i a', strtotime($interviewAt)).'.';
                if ($message !== '') $noticeMessage .= ' '.$message;
                create_notification($pdo, (int) $target['user_id'], 'application_update', $noticeTitle, $noticeMessage, 'employee/applications.php');
            }
            set_flash('success','Candidate application updated.');
            redirect('employer/applications.php?job_id='.$jobId);
        }
    }
}
$filter=(string)($_GET['status']??'');
if ($filter!=='' && !isset($statuses[$filter])) $filter='';
$items=[];
if ($selectedJob) {
    $sql="SELECT a.id,a.application_status,a.applied_at,a.cover_letter,a.cv_path,a.employer_notes,a.interview_at,a.interview_location,a.interview_message,a.reviewed_at,
      u.full_name,u.email,p.professional_title,p.experience_level,p.bio,p.country_code
      FROM applications a INNER JOIN users u ON u.id=a.user_id
      LEFT JOIN user_profiles p ON p.user_id=u.id
      INNER JOIN jobs j ON j.id=a.job_id INNER JOIN employers e ON e.id=j.employer_id
      WHERE j.id=? AND e.owner_user_id=? AND a.application_status<>'withdrawn'";
    $params=[$jobId,$user['id']];
    if ($filter!=='') { $sql.=' AND a.application_status=?'; $params[]=$filter; }
    $sql.=' ORDER BY a.applied_at DESC,a.id DESC';
    $stmt=$pdo->prepare($sql); $stmt->execute($params); $items=$stmt->fetchAll();
}
page_header('Candidate applications');
?>
<div class="mb-4"><h1 class="h2 fw-bold">Candidate applications</h1><p class="text-secondary">Review applicants for vacancies owned by your organisation.</p></div>
<?php foreach($errors as $error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endforeach; ?>
<div class="page-card p-3 p-lg-4 mb-4"><form method="get" class="row g-3 align-items-end"><div class="col-md-8"><label class="form-label" for="job_id">Select vacancy</label><select class="form-select" name="job_id" id="job_id" required><option value="">Choose a vacancy</option><?php foreach($jobs as $job): ?><option value="<?= (int)$job['id'] ?>" <?= $jobId===(int)$job['id']?'selected':'' ?>><?= e($job['title']) ?></option><?php endforeach; ?></select></div><div class="col-md-4"><button class="btn btn-primary w-100">View applicants</button></div></form></div>
<?php if (!$selectedJob): ?><div class="alert alert-info">Choose one of your vacancies to view its applications.</div>
<?php else: ?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3"><h2 class="h4 fw-bold mb-0"><?= e($selectedJob['title']) ?></h2><form method="get" class="d-flex gap-2"><input type="hidden" name="job_id" value="<?= (int)$jobId ?>"><select class="form-select form-select-sm" name="status"><option value="">All statuses</option><?php foreach($statuses as $key=>$label): ?><option value="<?= e($key) ?>" <?= $filter===$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select><button class="btn btn-sm btn-outline-primary">Filter</button></form></div>
<?php if (!$items): ?><div class="page-card p-4 text-center text-secondary">No applicants found for this vacancy and filter.</div><?php endif; ?>
<?php foreach($items as $item): ?>
<div class="page-card p-4 mb-3">
<div class="d-flex flex-wrap justify-content-between gap-2"><div><h3 class="h5 fw-bold mb-1"><?= e($item['full_name']) ?></h3><div class="small text-secondary"><?= e($item['email']) ?> · <?= e($item['professional_title']??'No professional title') ?></div><div class="small text-secondary"><?= e($item['country_code']??'') ?> · <?= e(ucfirst($item['experience_level']??'entry')) ?> level · Applied <?= e($item['applied_at']??'') ?></div></div><span class="badge text-bg-primary align-self-start"><?= e($statuses[$item['application_status']]??$item['application_status']) ?></span></div>
<?php if (!empty($item['bio'])): ?><h4 class="h6 fw-bold mt-3">Professional summary</h4><p><?= nl2br(e($item['bio'])) ?></p><?php endif; ?>
<?php if (!empty($item['cover_letter'])): ?><h4 class="h6 fw-bold mt-3">Cover letter</h4><p><?= nl2br(e($item['cover_letter'])) ?></p><?php endif; ?>
<?php if (!empty($item['cv_path'])): ?><a class="btn btn-sm btn-outline-primary mb-3" href="<?= e(app_url('employee/cv-download.php?application_id='.(int)$item['id'])) ?>">Download CV</a><?php else: ?><p class="small text-warning mb-3">No CV was attached to this application.</p><?php endif; ?>
<form method="post" class="border-top pt-3"><?= csrf_field() ?><input type="hidden" name="job_id" value="<?= (int)$jobId ?>"><input type="hidden" name="application_id" value="<?= (int)$item['id'] ?>">
<div class="row g-3"><div class="col-md-4"><label class="form-label">Recruitment status</label><select class="form-select" name="application_status"><?php foreach($statuses as $key=>$label): if($key==='withdrawn') continue; ?><option value="<?= e($key) ?>" <?= $item['application_status']===$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div><div class="col-md-4"><label class="form-label">Interview date/time</label><input class="form-control" type="datetime-local" name="interview_at" value="<?= $item['interview_at']?e(date('Y-m-d\TH:i',strtotime($item['interview_at']))):'' ?>"></div><div class="col-md-4"><label class="form-label">Interview location / meeting link</label><input class="form-control" name="interview_location" maxlength="255" value="<?= e($item['interview_location']??'') ?>"></div><div class="col-12"><label class="form-label">Message to candidate (interview instructions / update)</label><textarea class="form-control" name="interview_message" rows="2" maxlength="3000"><?= e($item['interview_message']??'') ?></textarea></div><div class="col-12"><label class="form-label">Private employer notes (not visible to candidate)</label><textarea class="form-control" name="employer_notes" rows="2" maxlength="5000"><?= e($item['employer_notes']??'') ?></textarea></div></div><button class="btn btn-primary mt-3">Save candidate update</button></form>
</div>
<?php endforeach; endif; ?>
<?php page_footer(); ?>
