<?php
declare(strict_types=1);
require_once __DIR__ . '/../../config/bootstrap.php';
$user = require_role('employee');
$pdo = db();
$stmt = $pdo->prepare('SELECT country_code, professional_title, experience_level, bio, cv_path FROM user_profiles WHERE user_id = ? LIMIT 1');
$stmt->execute([$user['id']]);
$profile = $stmt->fetch() ?: ['country_code'=>'NG','professional_title'=>'','experience_level'=>'entry','bio'=>'','cv_path'=>null];
$errors = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $title = trim((string)($_POST['professional_title'] ?? ''));
    $level = (string)($_POST['experience_level'] ?? 'entry');
    $bio = trim((string)($_POST['bio'] ?? ''));
    $country = strtoupper(trim((string)($_POST['country_code'] ?? 'NG')));
    if (mb_strlen($title) > 150) $errors[] = 'Professional title must be 150 characters or fewer.';
    if (!in_array($level, ['entry','junior','mid','senior','lead','executive'], true)) $errors[] = 'Select a valid experience level.';
    if (mb_strlen($bio) > 5000) $errors[] = 'Profile summary must be 5,000 characters or fewer.';
    if (!preg_match('/^[A-Z]{2}$/', $country)) $errors[] = 'Enter a valid two-letter country code.';
    $newCvPath = $profile['cv_path'];
    if (isset($_FILES['cv']) && $_FILES['cv']['error'] !== UPLOAD_ERR_NO_FILE) {
        $file = $_FILES['cv'];
        if ($file['error'] !== UPLOAD_ERR_OK || $file['size'] > 5 * 1024 * 1024) {
            $errors[] = 'CV upload failed or exceeds the 5 MB limit.';
        } else {
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
            $allowed = ['pdf'=>['application/pdf'], 'doc'=>['application/msword','application/CDFV2','application/x-ole-storage'], 'docx'=>['application/vnd.openxmlformats-officedocument.wordprocessingml.document','application/zip']];
            if (!isset($allowed[$extension]) || !in_array($mime, $allowed[$extension], true)) {
                $errors[] = 'Upload a valid PDF, DOC or DOCX CV.';
            } else {
                $directory = dirname(__DIR__, 2) . '/storage/resumes';
                if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) $errors[] = 'Private CV storage is unavailable.';
                if (!$errors) {
                    $filename = bin2hex(random_bytes(24)) . '.' . $extension;
                    if (!move_uploaded_file($file['tmp_name'], $directory . '/' . $filename)) $errors[] = 'Could not save the uploaded CV.';
                    else $newCvPath = 'storage/resumes/' . $filename;
                }
            }
        }
    }
    if (!$errors) {
        $save = $pdo->prepare('UPDATE user_profiles SET country_code=?, professional_title=?, experience_level=?, bio=?, cv_path=? WHERE user_id=?');
        $save->execute([$country,$title !== '' ? $title : null,$level,$bio !== '' ? $bio : null,$newCvPath,$user['id']]);
        set_flash('success', 'Your profile and CV have been saved.');
        redirect('employee/profile.php');
    }
    $profile = array_merge($profile, ['country_code'=>$country,'professional_title'=>$title,'experience_level'=>$level,'bio'=>$bio]);
}
page_header('My professional profile');
?>
<div class="mb-4"><h1 class="h2 fw-bold">My professional profile</h1><p class="text-secondary">Employers see this information when you apply for a job.</p></div>
<?php foreach ($errors as $error): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endforeach; ?>
<div class="page-card p-4 p-lg-5">
<form method="post" enctype="multipart/form-data">
<?= csrf_field() ?>
<div class="mb-3"><label class="form-label" for="professional_title">Professional title</label><input class="form-control" id="professional_title" name="professional_title" maxlength="150" value="<?= e($profile['professional_title']) ?>" placeholder="e.g. Customer Support Specialist"></div>
<div class="row g-3"><div class="col-md-6"><label class="form-label" for="country_code">Country code</label><input class="form-control" id="country_code" name="country_code" maxlength="2" value="<?= e($profile['country_code']) ?>" required><div class="form-text">Use NG for Nigeria.</div></div><div class="col-md-6"><label class="form-label" for="experience_level">Experience level</label><select class="form-select" id="experience_level" name="experience_level"><?php foreach (['entry'=>'Entry level','junior'=>'Junior','mid'=>'Mid-level','senior'=>'Senior','lead'=>'Lead','executive'=>'Executive'] as $key=>$label): ?><option value="<?= e($key) ?>" <?= $profile['experience_level']===$key?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select></div></div>
<div class="my-3"><label class="form-label" for="bio">Professional summary</label><textarea class="form-control" id="bio" name="bio" rows="6" maxlength="5000"><?= e($profile['bio'] ?? '') ?></textarea></div>
<div class="mb-3"><label class="form-label" for="cv">CV / Résumé (PDF, DOC or DOCX; max 5 MB)</label><input class="form-control" type="file" id="cv" name="cv" accept=".pdf,.doc,.docx"><div class="form-text">Your CV is stored privately. Only employers receiving your application can access it.</div></div>
<?php if (!empty($profile['cv_path'])): ?><p class="small">Current CV: <a href="<?= e(app_url('employee/cv-download.php')) ?>">View / download current CV</a></p><?php else: ?><p class="small text-warning">You have not uploaded a CV yet. You can still apply, but employers will see that no CV was attached.</p><?php endif; ?>
<button class="btn btn-primary" type="submit">Save profile</button>
</form></div>
<?php page_footer(); ?>
