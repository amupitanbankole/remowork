<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';
$pdo = db();
$q = trim((string)($_GET['q'] ?? ''));
$category = trim((string)($_GET['category'] ?? ''));
$type = trim((string)($_GET['type'] ?? ''));
$experience = trim((string)($_GET['experience'] ?? ''));
$eligibility = (string)($_GET['eligibility'] ?? 'NG');
if (!in_array($eligibility, ['NG', 'worldwide', 'all'], true)) $eligibility = 'NG';
$where = ["j.status = 'published'", "(j.expires_at IS NULL OR j.expires_at >= CURDATE())"];
$params = [];
if ($q !== '') { $where[] = '(j.title LIKE ? OR j.description LIKE ? OR e.name LIKE ?)'; $term = '%' . $q . '%'; array_push($params, $term, $term, $term); }
if ($category !== '') { $where[] = 'c.name = ?'; $params[] = $category; }
if ($type !== '' && in_array($type, ['full_time','part_time','contract','temporary','internship','freelance'], true)) { $where[] = 'j.employment_type = ?'; $params[] = $type; }
if ($experience !== '' && in_array($experience, ['entry','junior','mid','senior','lead','executive'], true)) { $where[] = 'j.experience_level = ?'; $params[] = $experience; }
if ($eligibility === 'NG') { $where[] = "(j.remote_scope = 'worldwide' OR EXISTS (SELECT 1 FROM job_countries jc WHERE jc.job_id = j.id AND jc.country_code = 'NG' AND jc.eligibility_type = 'eligible'))"; }
elseif ($eligibility === 'worldwide') { $where[] = "j.remote_scope = 'worldwide'"; }
$sql = "SELECT j.id,j.title,j.slug,j.description,j.employment_type,j.experience_level,j.remote_scope,j.salary_min,j.salary_max,j.salary_currency,j.salary_period,j.published_at,e.name AS company_name,c.name AS category_name,
CASE WHEN j.remote_scope='worldwide' OR EXISTS (SELECT 1 FROM job_countries jc WHERE jc.job_id=j.id AND jc.country_code='NG' AND jc.eligibility_type='eligible') THEN 1 ELSE 0 END AS accepts_ng
FROM jobs j INNER JOIN employers e ON e.id=j.employer_id LEFT JOIN categories c ON c.id=j.category_id WHERE ".implode(' AND ',$where)." ORDER BY j.published_at DESC,j.id DESC LIMIT 100";
$stmt=$pdo->prepare($sql); $stmt->execute($params); $jobs=$stmt->fetchAll();
$categories=$pdo->query('SELECT name FROM categories WHERE is_active=1 ORDER BY name')->fetchAll();
page_header('Browse remote jobs');
?>
<div class="mb-4"><span class="badge text-bg-primary mb-2">Remote jobs</span><h1 class="h2 fw-bold mb-1">Find your next remote opportunity</h1><p class="text-secondary mb-0">Search published vacancies and check whether applicants in Nigeria are eligible.</p></div>
<div class="page-card p-3 p-lg-4 mb-4"><form method="get" class="row g-3">
<div class="col-lg-4"><label class="form-label" for="q">Search</label><input class="form-control" type="search" id="q" name="q" value="<?= e($q) ?>" placeholder="Job title, company or keyword"></div>
<div class="col-md-6 col-lg-2"><label class="form-label" for="category">Category</label><select class="form-select" id="category" name="category"><option value="">All categories</option><?php foreach($categories as $item): ?><option value="<?= e($item['name']) ?>" <?= $category===$item['name']?'selected':'' ?>><?= e($item['name']) ?></option><?php endforeach; ?></select></div>
<div class="col-md-6 col-lg-2"><label class="form-label" for="type">Employment</label><select class="form-select" id="type" name="type"><option value="">Any type</option><?php foreach(['full_time'=>'Full-time','part_time'=>'Part-time','contract'=>'Contract','temporary'=>'Temporary','internship'=>'Internship','freelance'=>'Freelance'] as $k=>$v): ?><option value="<?= e($k) ?>" <?= $type===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
<div class="col-md-6 col-lg-2"><label class="form-label" for="experience">Experience</label><select class="form-select" id="experience" name="experience"><option value="">Any level</option><?php foreach(['entry'=>'Entry','junior'=>'Junior','mid'=>'Mid-level','senior'=>'Senior','lead'=>'Lead','executive'=>'Executive'] as $k=>$v): ?><option value="<?= e($k) ?>" <?= $experience===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
<div class="col-md-6 col-lg-2"><label class="form-label" for="eligibility">Eligibility</label><select class="form-select" id="eligibility" name="eligibility"><option value="NG" <?= $eligibility==='NG'?'selected':'' ?>>Accepts Nigeria</option><option value="worldwide" <?= $eligibility==='worldwide'?'selected':'' ?>>Worldwide</option><option value="all" <?= $eligibility==='all'?'selected':'' ?>>All published jobs</option></select></div>
<div class="col-12 d-flex gap-2"><button class="btn btn-primary">Search jobs</button><a class="btn btn-outline-secondary" href="<?= e(app_url('jobs.php')) ?>">Clear filters</a></div>
</form></div>
<div class="d-flex justify-content-between mb-3"><h2 class="h5 fw-bold"><?= count($jobs) ?> vacancies found</h2><span class="small text-secondary">Up to 100 recent listings</span></div>
<div class="row g-3"><?php foreach($jobs as $job): ?><div class="col-12"><article class="page-card p-3 p-lg-4 d-flex flex-wrap justify-content-between gap-3"><div class="flex-grow-1"><div class="small text-secondary"><?= e($job['company_name']) ?><?= $job['category_name']?' · '.e($job['category_name']):'' ?></div><h3 class="h5 fw-bold"><a class="text-decoration-none" href="<?= e(app_url('job.php?slug='.urlencode($job['slug']))) ?>"><?= e($job['title']) ?></a></h3><div class="d-flex flex-wrap gap-2 small mb-2"><span class="badge text-bg-light"><?= e(str_replace('_',' ',ucfirst($job['employment_type']))) ?></span><span class="badge text-bg-light"><?= e(ucfirst($job['experience_level'])) ?></span><span class="badge text-bg-<?= (int)$job['accepts_ng']===1?'success':'warning' ?>"><?= (int)$job['accepts_ng']===1?'Nigeria eligible':'Eligibility not confirmed' ?></span></div><p class="text-secondary mb-0"><?= e(mb_strimwidth(trim(strip_tags($job['description'])),0,230,'…')) ?></p></div><div class="text-lg-end"><div class="fw-semibold mb-2"><?php if($job['salary_min']!==null || $job['salary_max']!==null): ?><?= e($job['salary_currency']??'') ?> <?= e($job['salary_min']??'—') ?> – <?= e($job['salary_max']??'—') ?><div class="small text-secondary">per <?= e($job['salary_period']??'') ?></div><?php else: ?><span class="text-secondary">Salary not disclosed</span><?php endif; ?></div><a class="btn btn-outline-primary btn-sm" href="<?= e(app_url('job.php?slug='.urlencode($job['slug']))) ?>">View vacancy</a></div></article></div><?php endforeach; ?>
<?php if(!$jobs): ?><div class="col-12"><div class="page-card p-5 text-center"><h2 class="h5">No matching vacancies yet</h2><p class="text-secondary">Try another keyword or broaden the eligibility filter.</p></div></div><?php endif; ?></div>
<?php page_footer(); ?>