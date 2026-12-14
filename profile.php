<?php
require_once __DIR__.'/includes/bootstrap.php';
require_login();

$current=(int)$_SESSION['user_id'];
$id=(int)($_GET['id']??$current);
$own=$id===$current;
$error='';

$userQuery=$pdo->prepare('SELECT * FROM users WHERE id=?');
$userQuery->execute([$id]);
$user=$userQuery->fetch();
if(!$user)redirect('explore.php');
if(($_SESSION['account_role']??'')!=='Admin'&&(!empty($user['is_suspended'])||($user['account_role']==='Student'&&$user['verification_status']!=='Approved')))redirect('explore.php');
if(!$own&&($_SESSION['account_role']??'')!=='Admin'){
    $visibilityQuery=$pdo->prepare("SELECT profile_visibility FROM user_preferences WHERE user_id=?");
    $visibilityQuery->execute([$id]);
    if($visibilityQuery->fetchColumn()==='Private')redirect('explore.php');
}

$isAdmin=($_SESSION['account_role']??'')==='Admin';
$showStudentIdCard=!$own&&$isAdmin&&$user['account_role']==='Student';
$canManageStudentIdCard=$own&&$user['account_role']==='Student';
$studentIdCardPath=($showStudentIdCard||$canManageStudentIdCard)?(string)($user['student_id_card']??''):'';
$studentIdCardDirectory=realpath(__DIR__.'/assets/uploads/student-ids');
$studentIdCardFile=$studentIdCardPath!==''?realpath(__DIR__.'/'.$studentIdCardPath):false;
$studentIdCardFileAvailable=(bool)($studentIdCardDirectory&&$studentIdCardFile&&strpos($studentIdCardFile,$studentIdCardDirectory.DIRECTORY_SEPARATOR)===0&&is_file($studentIdCardFile));
$studentIdCardMime='';
if($studentIdCardFileAvailable&&class_exists('finfo')){
    $studentIdCardExtension=strtolower(pathinfo($studentIdCardFile,PATHINFO_EXTENSION));
    $expectedStudentIdCardMime=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','pdf'=>'application/pdf'][$studentIdCardExtension]??'';
    if($expectedStudentIdCardMime!==''&&(new finfo(FILEINFO_MIME_TYPE))->file($studentIdCardFile)===$expectedStudentIdCardMime){
        $studentIdCardMime=$expectedStudentIdCardMime;
    }
}
$showStudentIdUpload=$canManageStudentIdCard&&app_setting_bool($pdo,'require_student_id',true)&&$studentIdCardMime==='';

if($own&&$_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')==='upload_student_id_card'){
    verify_csrf();
    if(!$showStudentIdUpload){
        http_response_code(403);
        exit('Student ID card upload is not available for this account.');
    }
    $uploadedCard=$_FILES['student_id_card']??[];
    if(!is_array($uploadedCard))$uploadedCard=[];
    $uploadError=(int)($uploadedCard['error']??UPLOAD_ERR_NO_FILE);
    if($uploadError!==UPLOAD_ERR_OK){
        $error='Choose a student ID card file to upload.';
    }elseif((int)($uploadedCard['size']??0)<1||(int)$uploadedCard['size']>2*1024*1024){
        $error='The student ID card must be 2 MB or smaller.';
    }elseif(!is_uploaded_file($uploadedCard['tmp_name']??'')){
        $error='The student ID card upload could not be verified.';
    }elseif(!class_exists('finfo')){
        $error='Server file validation is unavailable. Contact the platform administrator.';
    }else{
        $allowedStudentIdCards=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','pdf'=>'application/pdf'];
        $extension=strtolower(pathinfo((string)($uploadedCard['name']??''),PATHINFO_EXTENSION));
        $actualMime=(new finfo(FILEINFO_MIME_TYPE))->file($uploadedCard['tmp_name']);
        if(!isset($allowedStudentIdCards[$extension])||$actualMime!==$allowedStudentIdCards[$extension]){
            $error='Choose a valid JPG, PNG, or PDF student ID card.';
        }
    }
    $newCardPath=null;
    if(!$error){
        $directory=__DIR__.'/assets/uploads/student-ids';
        if(!is_dir($directory)&&!mkdir($directory,0755,true)&&!is_dir($directory)){
            $error='Secure ID card storage could not be prepared.';
        }else{
            $fileName=bin2hex(random_bytes(16)).'.'.$extension;
            if(!move_uploaded_file($uploadedCard['tmp_name'],$directory.DIRECTORY_SEPARATOR.$fileName)){
                $error='The student ID card could not be saved.';
            }else{
                $newCardPath='assets/uploads/student-ids/'.$fileName;
            }
        }
    }
    if(!$error&&$newCardPath!==null){
        try{
            $pdo->beginTransaction();
            $update=$pdo->prepare("UPDATE users SET student_id_card=?,verification_status='Pending',verification_reason=NULL,rejection_reason=NULL,verified_by=NULL,verified_at=NULL WHERE id=? AND account_role='Student'");
            $update->execute([$newCardPath,$id]);
            if($update->rowCount()!==1)throw new RuntimeException('The student ID card could not be linked to this account.');
            log_activity($pdo,$id,'Re-uploaded student ID card','student',$id);
            notify_admins($pdo,'verification_request','Student ID card submitted for review',$user['full_name'].' uploaded a student ID card for verification.','admin.php#verification');
            $pdo->commit();
        }catch(Throwable $exception){
            if($pdo->inTransaction())$pdo->rollBack();
            $newCardFile=__DIR__.'/'.$newCardPath;
            if(is_file($newCardFile))unlink($newCardFile);
            throw $exception;
        }
        if($studentIdCardFile!==false){
            if(!$studentIdCardDirectory||strpos($studentIdCardFile,$studentIdCardDirectory.DIRECTORY_SEPARATOR)!==0||!is_file($studentIdCardFile)||!unlink($studentIdCardFile)){
                flash('warning','The new card was saved, but the previous stored file could not be safely deleted.');
            }
        }
        flash('success','Your student ID card was uploaded and sent for administrator review. You can sign in again after approval.');
        clear_authentication();
        session_regenerate_id(true);
        redirect('login.php?verification=pending');
    }
    flash('error',$error);
    redirect('profile.php#student-id-upload');
}

if($own&&$_SERVER['REQUEST_METHOD']==='POST'&&($_POST['action']??'')!=='upload_student_id_card'){
    verify_csrf();
    $removePicture=($_POST['profile_picture_action']??'')==='remove';
    $fields=[
        'full_name'=>trim($_POST['full_name']??''),
        'university'=>trim($_POST['university']??''),
        'department'=>trim($_POST['department']??''),
        'degree'=>trim($_POST['degree']??''),
        'semester'=>trim($_POST['semester']??''),
        'skills'=>trim($_POST['skills']??''),
        'bio'=>trim($_POST['bio']??''),
        'github_url'=>trim($_POST['github_url']??''),
        'linkedin_url'=>trim($_POST['linkedin_url']??''),
        'interests'=>trim($_POST['interests']??'')
    ];
    $newPicture=null;
    $photo=$_FILES['profile_picture']??null;
    $uploadError=(int)($photo['error']??UPLOAD_ERR_NO_FILE);

    if(!$removePicture&&$uploadError!==UPLOAD_ERR_NO_FILE){
        if($uploadError!==UPLOAD_ERR_OK){
            $error='The profile photo could not be uploaded. Please try again.';
        }elseif((int)($photo['size']??0)<1||(int)$photo['size']>5*1024*1024){
            $error='The profile photo must be 5 MB or smaller.';
        }elseif(!is_uploaded_file($photo['tmp_name']??'')){
            $error='The profile photo upload could not be verified.';
        }elseif(!class_exists('finfo')){
            $error='Server image validation is unavailable. Contact the platform administrator.';
        }else{
            $allowedImages=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
            $fileInfo=new finfo(FILEINFO_MIME_TYPE);
            $actualMime=$fileInfo->file($photo['tmp_name']);
            $imageInfo=@getimagesize($photo['tmp_name']);
            if(!isset($allowedImages[$actualMime])){
                $error='Profile photos must be JPG, PNG, or WebP images.';
            }elseif(!$imageInfo||($imageInfo['mime']??'')!==$actualMime){
                $error='The uploaded file is not a valid image.';
            }else{
                $directory=__DIR__.'/assets/uploads/profile-pictures';
                if(!is_dir($directory)&&!mkdir($directory,0755,true)&&!is_dir($directory)){
                    $error='Profile photo storage could not be prepared.';
                }else{
                    $newPicture=bin2hex(random_bytes(16)).'.'.$allowedImages[$actualMime];
                    if(!move_uploaded_file($photo['tmp_name'],$directory.DIRECTORY_SEPARATOR.$newPicture)){
                        $newPicture=null;
                        $error='The profile photo could not be saved.';
                    }
                }
            }
        }
    }

    if(!$error){
        $oldPicture=$user['profile_picture']??null;
        try{
            $update=$pdo->prepare('UPDATE users SET full_name=?,university=?,department=?,degree=?,semester=?,skills=?,bio=?,github_url=?,linkedin_url=?,interests=?,profile_picture=CASE WHEN ?=1 THEN NULL ELSE COALESCE(?,profile_picture) END WHERE id=?');
            $update->execute([...array_values($fields),$removePicture?1:0,$newPicture,$id]);
        }catch(Throwable $exception){
            if($newPicture!==null){
                $newFile=__DIR__.'/assets/uploads/profile-pictures/'.$newPicture;
                if(is_file($newFile))unlink($newFile);
            }
            throw $exception;
        }
        if(($removePicture||$newPicture!==null)&&is_string($oldPicture)&&profile_picture_url($oldPicture)){
            $oldFile=__DIR__.'/assets/uploads/profile-pictures/'.$oldPicture;
            if(is_file($oldFile)&&!unlink($oldFile)){
                flash('warning','Your profile was saved, but the previous photo could not be removed from storage.');
            }
        }
        flash('success','Profile updated.');
        redirect('profile.php');
    }
}

$pictureUrl=profile_picture_url($user['profile_picture']??null);
$projects=$pdo->prepare('SELECT p.* FROM projects p JOIN project_members pm ON pm.project_id=p.id WHERE pm.user_id=? ORDER BY p.created_at DESC');
$projects->execute([$id]);
$projects=$projects->fetchAll();
$pageTitle=$own?'My profile':$user['full_name'];
require __DIR__.'/includes/layout-header.php';
?>
<div class="app-shell">
  <?php require __DIR__.'/includes/sidebar.php';?>
  <main class="main-shell">
    <?php require __DIR__.'/includes/workspace-topbar.php'; ?>
    <div class="page-content narrow">
      <?php if($notice=flash('success')): ?><div class="alert alert-success"><?=e($notice)?></div><?php endif; ?>
      <?php if($notice=flash('warning')): ?><div class="alert alert-error" role="alert"><?=e($notice)?></div><?php endif; ?>
      <?php if($notice=flash('error')): ?><div class="alert alert-error" role="alert"><?=e($notice)?></div><?php endif; ?>
      <div class="profile-hero">
        <div class="profile-banner"></div>
        <div class="profile-head">
          <div class="avatar profile-avatar"><?php if($pictureUrl): ?><img src="<?=e($pictureUrl)?>" alt="<?=e($user['full_name'])?> profile photo"><?php else: ?><?=e(strtoupper(substr($user['full_name'],0,2)))?><?php endif; ?></div>
          <div><h1><?=e($user['full_name'])?></h1><p><?=e($user['degree']?:'Student')?> · <?=e($user['university']?:'University')?></p></div>
          <?php if(!$own):?><a class="btn btn-primary" href="messages.php?to=<?=$id?>"><i class="fa-solid fa-comments"></i> Message</a><?php endif;?>
        </div>
      </div>
      <?php if(!$own): ?><details class="report-content-control"><summary><i class="fa-solid fa-flag"></i> Report this profile</summary><form method="post" action="actions/report-actions.php"><?=csrf_field()?><input type="hidden" name="target_type" value="Student"><input type="hidden" name="target_id" value="<?=$id?>"><label>Reason<select name="reason" required><option value="">Select a reason</option><option>Spam</option><option>Harassment</option><option>Inappropriate content</option><option>Fraud or impersonation</option><option>Other</option></select></label><label>Additional details<textarea name="details" maxlength="1000" rows="3"></textarea></label><button class="btn btn-soft" type="submit">Submit report</button></form></details><?php endif; ?>
      <div class="profile-layout <?=$own?'profile-layout-editing':($showStudentIdCard?'profile-layout-admin':'profile-layout-public')?>">
        <section class="detail-card">
          <div class="content-heading"><h2>About</h2></div>
          <p><?=nl2br(e($user['bio']?:'This student has not added a bio yet.'))?></p>
          <div class="profile-info">
            <p><i class="fa-solid fa-building-columns"></i> <?=e($user['university']?:'Not specified')?></p>
            <p><i class="fa-solid fa-graduation-cap"></i> <?=e($user['department']?:'Department not specified')?><?= $user['semester']?' · Semester '.$user['semester']:''?></p>
            <?php if($user['github_url']):?><p><i class="fa-brands fa-github"></i> <a href="<?=e($user['github_url'])?>" target="_blank" rel="noopener noreferrer">GitHub profile</a></p><?php endif;?>
            <?php if($user['linkedin_url']):?><p><i class="fa-brands fa-linkedin"></i> <a href="<?=e($user['linkedin_url'])?>" target="_blank" rel="noopener noreferrer">LinkedIn profile</a></p><?php endif;?>
          </div>
          <h3>Skills</h3>
          <div class="tag-row">
            <?php foreach(array_filter(array_map('trim',explode(',',$user['skills']??'')))as$tag):?><span class="tag"><?=e($tag)?></span><?php endforeach;?>
            <?php if(!$user['skills']):?><p class="muted">No skills listed.</p><?php endif;?>
          </div>
          <?php if(trim((string)($user['interests']??''))!==''): ?>
            <h3>Interests</h3>
            <p><?=nl2br(e($user['interests']))?></p>
          <?php endif; ?>
          <?php if($showStudentIdCard): ?>
            <div class="student-account-summary">
              <div class="content-heading"><div><span class="kicker">Admin view</span><h2>Student account details</h2></div><span class="status-tag status-<?=strtolower(e($user['verification_status']))?>"><?=e($user['verification_status'])?></span></div>
              <dl class="student-account-details">
                <div><dt>Email address</dt><dd><a href="mailto:<?=e($user['email'])?>"><?=e($user['email'])?></a></dd></div>
                <div><dt>Student ID number</dt><dd><?=e($user['student_id_number']?:'Not provided')?></dd></div>
                <div><dt>University</dt><dd><?=e($user['university']?:'Not provided')?></dd></div>
                <div><dt>Department</dt><dd><?=e($user['department']?:'Not provided')?></dd></div>
                <div><dt>Degree</dt><dd><?=e($user['degree']?:'Not provided')?></dd></div>
                <div><dt>Semester</dt><dd><?=e($user['semester']?:'Not provided')?></dd></div>
                <div><dt>Account status</dt><dd><?=$user['is_suspended']?'Suspended':'Active'?></dd></div>
                <div><dt>Registered</dt><dd><?=date('M j, Y g:i A',strtotime($user['created_at']))?></dd></div>
                <div><dt>Last sign-in</dt><dd><?=!empty($user['last_login_at'])?date('M j, Y g:i A',strtotime($user['last_login_at'])):'No sign-in recorded'?></dd></div>
                <?php if(trim((string)($user['verification_reason']??''))!==''): ?>
                  <div class="student-account-note"><dt>Verification note</dt><dd><?=nl2br(e($user['verification_reason']))?></dd></div>
                <?php endif; ?>
              </dl>
            </div>
          <?php endif; ?>
        </section>
        <aside>
          <?php if($showStudentIdCard): ?>
            <section class="detail-card student-id-card">
              <div class="content-heading"><div><span class="kicker">Identity verification</span><h2>Student ID card</h2></div><i class="fa-solid fa-shield-halved" aria-hidden="true"></i></div>
              <?php if($studentIdCardMime==='image/jpeg'||$studentIdCardMime==='image/png'): ?>
                <div class="student-id-preview"><img src="admin.php?view=<?=$id?>" alt="Student ID card for <?=e($user['full_name'])?>" loading="lazy"></div>
              <?php elseif($studentIdCardMime==='application/pdf'): ?>
                <div class="student-id-preview student-id-pdf"><iframe src="admin.php?view=<?=$id?>" title="Student ID card for <?=e($user['full_name'])?>" loading="lazy"></iframe></div>
              <?php elseif(!empty($user['student_id_card'])): ?>
                <p class="muted" role="status">The stored file is unavailable or unsupported. The student can re-upload it from their profile, or you can delete this record.</p>
              <?php else: ?>
                <p class="muted" role="status">No student ID card has been uploaded.</p>
              <?php endif; ?>
              <?php if($studentIdCardMime||!empty($user['student_id_card'])): ?>
                <div class="student-id-actions">
                  <?php if($studentIdCardMime): ?>
                  <a class="btn btn-soft" href="admin.php?view=<?=$id?>" target="_blank" rel="noopener noreferrer"><i class="fa-solid fa-arrow-up-right-from-square" aria-hidden="true"></i> Open full view</a>
                  <a class="btn btn-ghost" href="admin.php?download=<?=$id?>"><i class="fa-solid fa-download" aria-hidden="true"></i> Download</a>
                  <?php endif; ?>
                  <?php if(!empty($user['student_id_card'])): ?>
                    <form method="post" action="admin.php" data-confirm="Permanently delete this student's uploaded ID card? This cannot be undone."><?=csrf_field()?><input type="hidden" name="action" value="delete_student_id_card"><input type="hidden" name="student_id" value="<?=$id?>"><button class="btn btn-ghost student-id-delete" type="submit"><i class="fa-solid fa-trash-can" aria-hidden="true"></i> Delete ID card</button></form>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
            </section>
          <?php endif; ?>
          <?php if($showStudentIdUpload): ?>
            <section class="detail-card student-id-upload-card" id="student-id-upload">
              <div class="content-heading"><div><span class="kicker">Identity verification</span><h2>Upload student ID card</h2></div><i class="fa-solid fa-id-card" aria-hidden="true"></i></div>
              <p class="muted"><?php if(!empty($user['student_id_card'])): ?>Your previous card is unavailable.<?php else: ?>No student ID card is stored for your account.<?php endif; ?> Upload a clear JPG, PNG, or PDF (up to 2 MB). An administrator must review it before your account is approved again.</p>
              <form class="form-grid" method="post" action="profile.php#student-id-upload" enctype="multipart/form-data">
                <?=csrf_field()?><input type="hidden" name="action" value="upload_student_id_card">
                <div class="span-2 upload-field">
                  <label class="upload-label" for="student-id-card">University ID card</label>
                  <input id="student-id-card" class="id-card-file-input" type="file" name="student_id_card" accept=".jpg,.jpeg,.png,.pdf" aria-describedby="id-card-selection" required>
                  <div id="id-card-selection" class="upload-selection" hidden aria-live="polite"></div>
                </div>
                <button class="btn btn-primary span-2" type="submit">Upload for review</button>
              </form>
            </section>
          <?php endif; ?>
          <?php if($own):?>
            <div class="detail-card">
              <h2>Edit profile</h2>
              <?php if($error): ?><div class="alert alert-error" role="alert"><?=e($error)?></div><?php endif; ?>
              <form class="form-grid" method="post" enctype="multipart/form-data">
                <?=csrf_field()?>
                <div class="span-2 profile-photo-editor">
                  <div class="profile-photo-control">
                    <div class="avatar profile-photo-preview" id="profile-photo-preview" data-initials="<?=e(strtoupper(substr($user['full_name'],0,2)))?>"><?php if($pictureUrl): ?><img src="<?=e($pictureUrl)?>" alt="Current profile photo"><?php else: ?><?=e(strtoupper(substr($user['full_name'],0,2)))?><?php endif; ?></div>
                    <input class="visually-hidden profile-photo-file" id="profile-picture-input" type="file" name="profile_picture" accept="image/jpeg,image/png,image/webp" aria-describedby="profile-photo-help profile-photo-status" data-has-current-photo="<?=$pictureUrl?'true':'false'?>">
                    <label class="profile-photo-edit" for="profile-picture-input" title="Choose a profile photo"><i class="fa-solid fa-camera" aria-hidden="true"></i><span>Choose photo</span></label>
                    <button class="profile-photo-clear" type="button" data-clear-profile-picture hidden>Cancel selection</button>
                    <?php if($pictureUrl): ?><button class="profile-photo-remove" type="submit" name="profile_picture_action" value="remove" data-confirm="Remove your current profile photo?" aria-label="Remove profile photo" title="Remove profile photo"><i class="fa-solid fa-trash-can" aria-hidden="true"></i><span>Remove</span></button><?php endif; ?>
                  </div>
                  <div class="profile-photo-details">
                    <span class="profile-photo-title">Profile photo</span>
                    <small id="profile-photo-help">JPG, PNG, or WebP · up to 5 MB. Save profile to apply changes.</small>
                    <span class="profile-photo-status visually-hidden" id="profile-photo-status" aria-live="polite"><?=$pictureUrl?'Current profile photo':'No profile photo uploaded'?></span>
                  </div>
                </div>
                <label class="span-2">Full name<input name="full_name" value="<?=e($_POST['full_name']??$user['full_name'])?>" required></label>
                <label class="span-2">University<input name="university" value="<?=e($_POST['university']??$user['university'])?>"></label>
                <label>Department<input name="department" value="<?=e($_POST['department']??$user['department'])?>"></label>
                <label>Degree<input name="degree" value="<?=e($_POST['degree']??$user['degree'])?>"></label>
                <label>Semester<input name="semester" value="<?=e($_POST['semester']??$user['semester'])?>"></label>
                <label>Skills<input name="skills" value="<?=e($_POST['skills']??$user['skills'])?>" placeholder="PHP, JavaScript, AI"></label>
                <label class="span-2">Bio<textarea name="bio" rows="4"><?=e($_POST['bio']??$user['bio'])?></textarea></label>
                <label class="span-2">Interests<input name="interests" value="<?=e($_POST['interests']??$user['interests'])?>"></label>
                <label>GitHub URL<input type="url" name="github_url" value="<?=e($_POST['github_url']??$user['github_url'])?>"></label>
                <label>LinkedIn URL<input type="url" name="linkedin_url" value="<?=e($_POST['linkedin_url']??$user['linkedin_url'])?>"></label>
                <button class="btn btn-primary span-2" type="submit">Save profile</button>
              </form>
            </div>
          <?php endif;?>
        </aside>
      </div>
    </div>
  </main>
</div>
<?php require __DIR__.'/includes/layout-footer.php';?>
