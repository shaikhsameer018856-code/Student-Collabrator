<?php
require_once __DIR__.'/includes/bootstrap.php';
if (is_logged_in()) {
  require_login();
  redirect(user_home_path());
}
$error='';
$verificationState=null;
$verificationReason='';
if (!empty($_SESSION['verification_notice'])) {
  $verificationState=$_SESSION['verification_notice']['status']??null;
  $verificationReason=$_SESSION['verification_notice']['reason']??'';
  unset($_SESSION['verification_notice']);
}
if (($_GET['verification']??'')==='pending' && !$verificationState) $verificationState='Pending';
if (!empty($_SESSION['auth_error'])) {
  $error=(string)$_SESSION['auth_error'];
  unset($_SESSION['auth_error']);
}
$completeLogin=static function(array $user) use ($pdo): void {
  $pdo->prepare('UPDATE users SET last_login_at=NOW() WHERE id=?')->execute([(int)$user['id']]);
  session_regenerate_id(true);
  $_SESSION['user_id']=(int)$user['id'];
  $_SESSION['account_role']=$user['account_role'];
  $_SESSION['verification_status']=$user['verification_status'];
  $_SESSION['must_change_password']=(bool)($user['must_change_password']??false);
  record_auth_session($pdo,(int)$user['id']);
  log_login_attempt($pdo,(int)$user['id'],(string)$user['email'],true);
  if($_SESSION['must_change_password']) redirect('settings.php?force=1');
  flash('success','Welcome back, '.explode(' ',(string)$user['full_name'])[0].'!');
  redirect(user_home_path());
};

if ($_SERVER['REQUEST_METHOD']==='POST') {
  verify_csrf();
  $email=strtolower(trim($_POST['email']??'')); $password=$_POST['password']??'';
  $stmt=$pdo->prepare('SELECT * FROM users WHERE email=?'); $stmt->execute([$email]); $user=$stmt->fetch();
  if ($user && password_verify($password,$user['password_hash'])) {
    $status=$user['verification_status']??'';
    if ($status==='Pending') {
      $verificationState='Pending';
    } elseif ($status==='Rejected') {
      $verificationState='Rejected';
      $verificationReason=(string)($user['verification_reason']??'');
    } elseif ($status!=='Approved') {
      $error='Your account verification status is unavailable. Contact the platform administrator.';
    } elseif (!empty($user['is_suspended'])) {
      $error='This account is currently suspended. Contact the platform administrator.';
    } elseif (!in_array($user['account_role']??'', ['Admin','Student'], true)) {
      $error='Your account role is unavailable. Contact the platform administrator.';
    } else {
      $completeLogin($user);
    }
  } else {
    log_login_attempt($pdo,$user?(int)$user['id']:null,$email,false);
    $error='The email or password is incorrect.';
  }
}
$pageTitle='Sign in';
$brandName=app_setting($pdo,'site_name','Student Collaborator')??'Student Collaborator';
$brandLogo=site_logo_url($pdo);
require __DIR__.'/includes/layout-header.php';
?>
<main class="auth-page single"><section class="auth-panel"><a class="brand" href="index.php"><span class="brand-mark"><?php if($brandLogo): ?><img src="<?=e($brandLogo)?>" alt=""><?php else: ?><i class="fa-solid fa-diagram-project"></i><?php endif; ?></span><span class="brand-name"><?=e($brandName)?></span></a><div class="auth-copy"><span class="kicker">Welcome back</span><h1>Sign in to your workspace</h1></div>
<?php if($notice=flash('success')): ?><div class="alert alert-success"><?=e($notice)?></div><?php endif; ?>
<?php if($notice=flash('warning')): ?><div class="alert alert-error" role="alert"><?=e($notice)?></div><?php endif; ?>
<?php if($verificationState==='Pending'): ?>
  <section class="application-status pending" role="status"><span class="application-status-icon"><i class="fa-solid fa-hourglass-half"></i></span><h2>Application pending verification</h2><p>Your student ID is awaiting review. You can sign in once an administrator approves your account.</p><a class="btn btn-soft" href="login.php">Back to sign in</a></section>
<?php elseif($verificationState==='Rejected'): ?>
  <section class="application-status rejected" role="status"><span class="application-status-icon"><i class="fa-solid fa-circle-exclamation"></i></span><h2>Student ID verification rejected</h2><p><?=e($verificationReason ?: 'No reason was recorded. Contact the platform administrator for help.')?></p><a class="btn btn-soft" href="login.php">Back to sign in</a></section>
<?php elseif($verificationState==='Unavailable'): ?>
  <section class="application-status rejected" role="status"><span class="application-status-icon"><i class="fa-solid fa-circle-exclamation"></i></span><h2>Account verification unavailable</h2><p>Contact the platform administrator for help.</p><a class="btn btn-soft" href="login.php">Back to sign in</a></section>
<?php else: ?>
  <?php if($error): ?><div class="alert alert-error" role="alert"><?=e($error)?></div><?php endif; ?>
  <form class="form-grid" method="post"><?=csrf_field()?><label class="span-2">Email address<input type="email" name="email" value="<?=e($_POST['email']??'')?>" required autocomplete="username"></label><label class="span-2">Password<input type="password" name="password" required autocomplete="current-password"></label><button class="btn btn-primary btn-lg span-2" type="submit">Sign in <i class="fa-solid fa-arrow-right"></i></button></form>
<?php endif; ?>
<p class="auth-switch">New to Student Collaborator? <a href="register.php">Create account</a></p></section></main>
<?php require __DIR__.'/includes/layout-footer.php'; ?>
