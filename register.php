<?php
require_once __DIR__ . '/includes/bootstrap.php';
if (is_logged_in()) {
  require_login();
  redirect(user_home_path());
}
$errors=[];
$maintenanceEnabled=app_setting_bool($pdo,'maintenance_mode');
$registrationEnabled=app_setting_bool($pdo,'registration_enabled',true)&&!$maintenanceEnabled;
$requireStudentId=app_setting_bool($pdo,'require_student_id',true);
$verificationRules=app_setting($pdo,'verification_rules','')??'';
if(!$registrationEnabled)$errors[]='New student registration is currently disabled by the administrator.';
if ($_SERVER['REQUEST_METHOD']==='POST') {
  verify_csrf();
  $name=trim($_POST['full_name']??''); $email=strtolower(trim($_POST['email']??''));
  $password=$_POST['password']??''; $confirm=$_POST['confirm_password']??'';
  $university=trim($_POST['university']??''); $department=trim($_POST['department']??'');
  $degree=trim($_POST['degree']??''); $semester=trim($_POST['semester']??'');
  $studentId=trim($_POST['student_id_number']??'');
  $cardPath='';
  if (strlen($name)<2) $errors[]='Enter your full name.';
  if (!filter_var($email,FILTER_VALIDATE_EMAIL)) $errors[]='Enter a valid email address.';
  if (strlen($password)<8) $errors[]='Password must be at least 8 characters.';
  if ($password!==$confirm) $errors[]='Passwords do not match.';
  if (!$university || !$department || !$degree) $errors[]='University, department, and degree are required.';
  if ($requireStudentId&&!$studentId) $errors[]='Student ID number is required.';
  if ($requireStudentId&&empty($_FILES['student_id_card']['name'])) $errors[]='A clear photo or PDF of your student ID card is required.';
  elseif($requireStudentId) {
    $allowed=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','pdf'=>'application/pdf'];
    $extension=strtolower(pathinfo($_FILES['student_id_card']['name'],PATHINFO_EXTENSION));
    $uploadError=$_FILES['student_id_card']['error'] ?? UPLOAD_ERR_NO_FILE;
    $uploadSize=(int)($_FILES['student_id_card']['size'] ?? 0);
    if ($uploadError!==UPLOAD_ERR_OK) $errors[]='The student ID card could not be uploaded.';
    if (!isset($allowed[$extension])) $errors[]='Student ID card must be JPG, PNG, or PDF.';
    if ($uploadSize<1 || $uploadSize>2*1024*1024) $errors[]='Student ID card must be 2 MB or smaller.';
    if ($uploadError===UPLOAD_ERR_OK && isset($allowed[$extension])) {
      if (!is_uploaded_file($_FILES['student_id_card']['tmp_name'])) {
        $errors[]='The student ID card upload could not be verified.';
      } elseif (!class_exists('finfo')) {
        $errors[]='Server file validation is unavailable. Contact the platform administrator.';
      } else {
        $fileInfo=new finfo(FILEINFO_MIME_TYPE);
        $actualMime=$fileInfo->file($_FILES['student_id_card']['tmp_name']);
        if ($actualMime!==$allowed[$extension]) $errors[]='The file contents do not match the selected JPG, PNG, or PDF format.';
      }
    }
  }
  if (!$errors&&$studentId!=='') {
    $check=$pdo->prepare('SELECT id FROM users WHERE email=?'); $check->execute([$email]);
    if ($check->fetch()) $errors[]='An account already exists with that email.';
  }
  if (!$errors&&$requireStudentId) {
    try {
      $check=$pdo->prepare('SELECT id FROM users WHERE student_id_number=?');
      $check->execute([$studentId]);
      if ($check->fetch()) $errors[]='This student ID number is already registered.';
    } catch (PDOException $e) {
      if ($e->getCode()==='42S22') {
        $errors[]='Database update required. Open setup.php once, then try registering again.';
      } else {
        throw $e;
      }
    }
  }
  if (!$errors&&$requireStudentId) {
    $directory=__DIR__.'/assets/uploads/student-ids';
    if (!is_dir($directory) && !mkdir($directory,0755,true)) $errors[]='Could not prepare secure ID upload storage.';
    if (!$errors) {
      $extension=strtolower(pathinfo($_FILES['student_id_card']['name'],PATHINFO_EXTENSION));
      $safeName=bin2hex(random_bytes(16)).'.'.$extension;
      if (!move_uploaded_file($_FILES['student_id_card']['tmp_name'],$directory.'/'.$safeName)) {
        $errors[]='Could not save the student ID card.';
      } else {
        $cardPath='assets/uploads/student-ids/'.$safeName;
      }
    }
  }
  if (!$errors) {
    $pdo->beginTransaction();
    try {
      $verificationStatus=$requireStudentId?'Pending':'Approved';
      $stmt=$pdo->prepare('INSERT INTO users (full_name,email,password_hash,university,department,degree,semester,student_id_number,student_id_card,verification_status) VALUES (?,?,?,?,?,?,?,?,?,?)');
      $passwordHash=password_hash($password,PASSWORD_DEFAULT);
      $stmt->execute([$name,$email,$passwordHash,$university,$department,$degree,$semester,$studentId?:null,$cardPath?:null,$verificationStatus]);
      $registeredUserId=(int)$pdo->lastInsertId();
      log_activity($pdo,$registeredUserId,'Registered student','student',$registeredUserId,$name);
      notify_admins($pdo,'new_registration','New student registration',$name.' created a student account.','admin.php#registrations');
      if($requireStudentId)notify_admins($pdo,'verification_request','New student verification application',$name.' submitted a student ID for review.','admin.php#verification');
      $pdo->commit();
      if($requireStudentId){
        flash('success','Registration received. Your account is pending student ID verification. You can sign in after an administrator approves it.');
        redirect('login.php?verification=pending');
      }
      flash('success','Your account is ready. Sign in to start collaborating.');
      redirect('login.php');
    } catch (PDOException $e) {
      if($pdo->inTransaction())$pdo->rollBack();
      if ($cardPath && is_file(__DIR__.'/'.$cardPath)) unlink(__DIR__.'/'.$cardPath);
      if ($e->getCode()==='42S22') {
        $errors[]='Database update required. Open setup.php once, then try registering again.';
      } elseif ($e->getCode()==='23000') {
        $errors[]='This email address or student ID number is already registered.';
      } else {
        throw $e;
      }
    }
  }
}
$pageTitle='Create account';
$brandName=app_setting($pdo,'site_name','Student Collaborator')??'Student Collaborator';
$brandLogo=site_logo_url($pdo);
require __DIR__.'/includes/layout-header.php';
?>
<main class="auth-page"><section class="auth-panel"><a class="brand" href="index.php"><span class="brand-mark"><?php if($brandLogo): ?><img src="<?=e($brandLogo)?>" alt=""><?php else: ?><i class="fa-solid fa-diagram-project"></i><?php endif; ?></span><span class="brand-name"><?=e($brandName)?></span></a><div class="auth-copy"><span class="kicker">Join the community</span><h1>Create your account</h1><p>Start building your student network and academic projects.</p></div>
<?php foreach($errors as $error): ?><div class="alert alert-error"><?=e($error)?></div><?php endforeach; ?>
<?php if($requireStudentId&&$verificationRules): ?><p class="form-note"><?=e($verificationRules)?></p><?php endif; ?>
<?php if($registrationEnabled): ?><form class="form-grid" method="post" enctype="multipart/form-data"><?=csrf_field()?>
  <label class="span-2">Full name<input name="full_name" value="<?=e($_POST['full_name']??'')?>" required></label>
  <label class="span-2">Email address<input type="email" name="email" value="<?=e($_POST['email']??'')?>" required></label>
  <label>Password<input type="password" name="password" minlength="8" autocomplete="new-password" required><small>Use at least 8 characters.</small></label><label>Confirm password<input type="password" name="confirm_password" minlength="8" autocomplete="new-password" required></label>
  <label class="span-2">University<input name="university" value="<?=e($_POST['university']??'')?>" required></label>
  <?php if($requireStudentId): ?><label>Student ID number<input name="student_id_number" value="<?=e($_POST['student_id_number']??'')?>" required></label>
  <div class="span-2 upload-field">
    <label class="upload-label" for="student-id-card">University ID card (JPG, PNG or PDF, up to 2 MB)</label>
    <input id="student-id-card" class="id-card-file-input" type="file" name="student_id_card" accept=".jpg,.jpeg,.png,.pdf" aria-describedby="id-card-selection" required>
    <div id="id-card-selection" class="upload-selection" hidden aria-live="polite"></div>
  </div>
  <?php endif; ?>
  <label>Department<input name="department" value="<?=e($_POST['department']??'')?>" required></label><label>Degree<input name="degree" value="<?=e($_POST['degree']??'')?>" required></label>
  <label class="span-2">Semester<select name="semester"><option value="">Select semester</option><?php for($i=1;$i<=12;$i++): ?><option><?=e((string)$i)?></option><?php endfor; ?></select></label>
  <button class="btn btn-primary btn-lg span-2" type="submit">Create account <i class="fa-solid fa-arrow-right"></i></button>
</form><?php else: ?><div class="alert alert-error" role="status"><?=$maintenanceEnabled?'Registration is temporarily unavailable while the platform is in maintenance mode.':'New student registration is currently closed. Please check back later.'?></div><?php endif; ?><p class="auth-switch">Already have an account? <a href="login.php">Sign in</a></p></section>
<aside class="auth-art"><div class="auth-art-grid"></div><div class="auth-quote"><span class="quote-mark">“</span><p>Great projects begin when the right people find each other.</p><b>Build something meaningful.</b></div></aside></main>
<?php require __DIR__.'/includes/layout-footer.php'; ?>
