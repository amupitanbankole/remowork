<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/bootstrap.php';
page_header('Browse remote jobs');
?>
<div class="row justify-content-center"><div class="col-lg-8">
  <div class="page-card p-4 p-lg-5 text-center">
    <div class="display-3 mb-3">🌍</div>
    <span class="badge text-bg-info mb-3">Coming in Phase 2</span>
    <h1 class="h2 fw-bold">The job directory is being prepared.</h1>
    <p class="text-secondary">The Phase 1 foundation is now focused on secure employee, employer and administrator accounts. Job listings, search filters and Nigeria eligibility matching will be added in Phase 2.</p>
    <a class="btn btn-primary" href="<?= e(app_url('index.php')) ?>">Return to homepage</a>
  </div>
</div></div>
<?php page_footer(); ?>
