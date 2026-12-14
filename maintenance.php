<?php
require_once __DIR__.'/includes/bootstrap.php';
if(!app_setting_bool($pdo,'maintenance_mode'))redirect(is_logged_in()?user_home_path():'index.php');
if(is_logged_in()&&($_SESSION['account_role']??'')==='Admin')redirect('admin.php');
http_response_code(503);
$pageTitle='Maintenance';
require __DIR__.'/includes/layout-header.php';
?>
<main class="auth-page single">
  <section class="auth-panel maintenance-panel">
    <span class="brand-mark"><i class="fa-solid fa-screwdriver-wrench"></i></span>
    <div class="auth-copy"><span class="kicker">Brief pause</span><h1>We’ll be back soon</h1><p>The student workspace is temporarily unavailable while an administrator performs maintenance. Your account information remains stored.</p></div>
    <a class="btn btn-soft" href="login.php">Administrator sign in</a>
  </section>
</main>
<?php require __DIR__.'/includes/layout-footer.php'; ?>
