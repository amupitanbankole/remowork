<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/bootstrap.php';

$appName = getenv('APP_NAME') ?: 'RemoWork';
$appEnv = getenv('APP_ENV') ?: 'local';
$appDebug = filter_var(getenv('APP_DEBUG') ?: 'false', FILTER_VALIDATE_BOOL);

if ($appEnv === 'production') {
    ini_set('display_errors', '0');
} elseif ($appDebug) {
    error_reporting(E_ALL);
    ini_set('display_errors', '1');
}

$categories = [
    'Software Development',
    'Web Development',
    'Customer Support',
    'Virtual Assistant',
    'Digital Marketing',
    'Data Entry',
    'Content Writing',
    'Graphic Design',
    'Data Analytics',
];

?><!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Discover paid remote job opportunities open to applicants in Nigeria.">
    <title><?= htmlspecialchars($appName, ENT_QUOTES, 'UTF-8') ?> — Find remote work that accepts you</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>
        :root { --rw-navy: #142b4a; --rw-blue: #2457a6; --rw-bg: #f5f8fc; }
        body { background: var(--rw-bg); color: #17243a; }
        .navbar-brand { font-weight: 800; letter-spacing: -.04em; color: var(--rw-navy); }
        .hero { background: linear-gradient(125deg, #122947, #2457a6); color: #fff; border-radius: 1.5rem; }
        .hero .form-control, .hero .form-select { min-height: 52px; }
        .section-card { border: 1px solid #e7edf5; border-radius: 1rem; }
        .category-link { display: block; padding: 1rem; background: #fff; border: 1px solid #e7edf5; border-radius: .9rem; color: #17243a; text-decoration: none; height: 100%; }
        .category-link:hover { border-color: #2457a6; color: #2457a6; }
    </style>
</head>
<body>
<nav class="navbar navbar-expand-lg bg-white border-bottom">
    <div class="container py-2">
        <a class="navbar-brand fs-4" href="./"><?= htmlspecialchars($appName, ENT_QUOTES, 'UTF-8') ?><span class="text-primary">.</span></a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>
        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-3">
                <li class="nav-item"><a class="nav-link" href="#categories">Browse categories</a></li>
                <li class="nav-item"><a class="nav-link" href="#how-it-works">How it works</a></li>
                <?php if ($user = current_user()): ?>
                    <li class="nav-item"><a class="btn btn-outline-primary" href="<?= htmlspecialchars(app_url(dashboard_path($user['role'])), ENT_QUOTES, 'UTF-8') ?>">My dashboard</a></li>
                    <li class="nav-item"><form method="post" action="<?= htmlspecialchars(app_url('logout.php'), ENT_QUOTES, 'UTF-8') ?>"><?= csrf_field() ?><button class="btn btn-primary" type="submit">Log out</button></form></li>
                <?php else: ?>
                    <li class="nav-item"><a class="btn btn-outline-primary" href="login.php">Log in</a></li>
                    <li class="nav-item"><a class="btn btn-primary" href="register.php">Create account</a></li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<main class="container py-4 py-lg-5">
    <section class="hero p-4 p-lg-5 mb-5">
        <div class="row align-items-center g-4">
            <div class="col-lg-8">
                <span class="badge rounded-pill text-bg-light text-primary mb-3">Remote opportunities for Nigeria and beyond</span>
                <h1 class="display-5 fw-bold mb-3">Find remote work that accepts you.</h1>
                <p class="lead text-white-50 mb-4">Explore paid international opportunities and see whether you can apply from Nigeria before spending time on an application.</p>
                <form class="row g-2" action="jobs.php" method="get">
                    <div class="col-md-6"><input class="form-control" type="search" name="q" placeholder="Job title, company or skill" aria-label="Search jobs"></div>
                    <div class="col-md-4">
                        <select class="form-select" name="eligibility" aria-label="Applicant eligibility">
                            <option value="NG">Accepts applicants in Nigeria</option>
                            <option value="worldwide">Worldwide opportunities</option>
                            <option value="all">All remote jobs</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-grid"><button class="btn btn-warning fw-semibold" type="submit">Search jobs</button></div>
                </form>
            </div>
            <div class="col-lg-4 text-center d-none d-lg-block">
                <div class="display-1">🌍</div>
                <p class="mb-0 text-white-50">Work remotely. Apply confidently.</p>
            </div>
        </div>
    </section>

    <section id="categories" class="mb-5">
        <div class="d-flex justify-content-between align-items-end mb-3">
            <div><h2 class="h3 fw-bold mb-1">Explore job categories</h2><p class="text-secondary mb-0">Find opportunities that match your skills.</p></div>
            <span class="small text-secondary">More categories coming</span>
        </div>
        <div class="row g-3">
            <?php foreach ($categories as $category): ?>
                <div class="col-6 col-md-3"><a class="category-link fw-semibold" href="jobs.php?category=<?= urlencode($category) ?>"><?= htmlspecialchars($category, ENT_QUOTES, 'UTF-8') ?><span class="d-block small text-secondary fw-normal mt-1">Explore roles →</span></a></div>
            <?php endforeach; ?>
        </div>
    </section>

    <section id="how-it-works" class="section-card bg-white p-4 p-lg-5 mb-5">
        <h2 class="h3 fw-bold mb-3">How RemoWork will help you</h2>
        <div class="row g-4">
            <div class="col-md-4"><div class="fs-3 mb-2">🔎</div><h3 class="h5">Discover opportunities</h3><p class="text-secondary mb-0">Search paid remote vacancies by role, salary, experience and employment type.</p></div>
            <div class="col-md-4"><div class="fs-3 mb-2">🌍</div><h3 class="h5">Check eligibility</h3><p class="text-secondary mb-0">Prioritise vacancies that explicitly accept applicants based in Nigeria.</p></div>
            <div class="col-md-4"><div class="fs-3 mb-2">🚀</div><h3 class="h5">Apply at the source</h3><p class="text-secondary mb-0">Follow the original employer application link and track your applications.</p></div>
        </div>
    </section>

    <section class="text-center py-4">
        <h2 class="h3 fw-bold">Your next remote opportunity starts here.</h2>
        <p class="text-secondary">Create an account to save vacancies and organise your applications.</p>
        <a href="register.php" class="btn btn-primary btn-lg">Get started</a>
    </section>
</main>

<footer class="bg-white border-top py-4">
    <div class="container d-flex flex-column flex-md-row justify-content-between gap-2">
        <span class="fw-bold"><?= htmlspecialchars($appName, ENT_QUOTES, 'UTF-8') ?></span>
        <span class="small text-secondary">A remote job discovery platform focused on applicant eligibility.</span>
        <span class="small text-secondary">© <?= date('Y') ?> <?= htmlspecialchars($appName, ENT_QUOTES, 'UTF-8') ?></span>
    </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
