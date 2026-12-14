<?php
require_once __DIR__.'/../includes/bootstrap.php';
require_login();
if($_SERVER['REQUEST_METHOD']!=='POST'){
    http_response_code(405);
    exit('Method not allowed.');
}
verify_csrf();

$userId=(int)$_SESSION['user_id'];
$action=is_string($_POST['action']??null)?$_POST['action']:'';
if(!empty($_SESSION['must_change_password'])&&$action!=='change_password'){
    redirect('../settings.php?force=1');
}
$tab=is_string($_POST['tab']??null)?$_POST['tab']:'account';
$allowedTabs=['account','preferences','security','admin'];
if(!in_array($tab,$allowedTabs,true))$tab='account';
$done=static function(string $message,string $kind='success') use($tab): never {
    flash($kind,$message);
    redirect('../settings.php#'.$tab);
};
$adminOnly=static function(): void {
    if(($_SESSION['account_role']??'')!=='Admin'){
        http_response_code(403);
        exit('Administrator access is required.');
    }
};
$string=static function(string $key,string $default=''): string {
    return is_string($_POST[$key]??null)?trim($_POST[$key]):$default;
};
$saveCategories=static function(string $input,string $label): string {
    $values=preg_split('/\R/u',$input)?:[];
    $values=array_values(array_filter(array_map('trim',$values),static fn(string $value): bool=>$value!==''));
    if(!$values||count($values)>30)throw new InvalidArgumentException($label.' must contain between 1 and 30 categories.');
    $seen=[];
    foreach($values as $value){
        if(mb_strlen($value)>80)throw new InvalidArgumentException('Each '.$label.' category must be 80 characters or fewer.');
        $normalized=mb_strtolower($value);
        if(isset($seen[$normalized]))throw new InvalidArgumentException($label.' categories must be unique.');
        $seen[$normalized]=true;
    }
    return json_encode($values,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
};

if($action==='save_account'){
    $name=$string('full_name');
    $email=strtolower($string('email'));
    $university=$string('university');
    $department=$string('department');
    if(mb_strlen($name)<2||mb_strlen($name)>120)$done('Name must be between 2 and 120 characters.','error');
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)||strlen($email)>190)$done('Enter a valid email address.','error');
    $duplicate=$pdo->prepare('SELECT id FROM users WHERE email=? AND id<>? LIMIT 1');
    $duplicate->execute([$email,$userId]);
    if($duplicate->fetchColumn())$done('That email address is already associated with another account.','error');
    $accountQuery=$pdo->prepare('SELECT profile_picture FROM users WHERE id=?');
    $accountQuery->execute([$userId]);
    $oldPicture=$accountQuery->fetchColumn();
    $removePicture=($_POST['remove_profile_picture']??'')==='1';
    try{
        $newPicture=$removePicture?null:store_uploaded_image($_FILES['profile_picture']??null,__DIR__.'/../assets/uploads/profile-pictures');
    }catch(InvalidArgumentException $exception){
        $done($exception->getMessage(),'error');
    }
    $picture=$removePicture?null:($newPicture??(is_string($oldPicture)?$oldPicture:null));
    try{
        $pdo->prepare('UPDATE users SET full_name=?,email=?,university=?,department=?,profile_picture=? WHERE id=?')
            ->execute([$name,$email,$university?:null,$department?:null,$picture,$userId]);
    }catch(Throwable $exception){
        if(isset($newPicture)&&$newPicture){
            $newFile=__DIR__.'/../assets/uploads/profile-pictures/'.$newPicture;
            if(is_file($newFile))unlink($newFile);
        }
        throw $exception;
    }
    if(($removePicture||!empty($newPicture))&&is_string($oldPicture)&&profile_picture_url($oldPicture)){
        $oldFile=__DIR__.'/../assets/uploads/profile-pictures/'.$oldPicture;
        if(is_file($oldFile)&&!unlink($oldFile))flash('warning','Your account was updated, but the previous picture could not be removed from storage.');
    }
    $done($removePicture?'Profile photo removed.':'Account information updated.');
}

if($action==='change_password'){
    $current=$string('current_password');
    $password=is_string($_POST['password']??null)?$_POST['password']:'';
    $confirm=is_string($_POST['confirm_password']??null)?$_POST['confirm_password']:'';
    $query=$pdo->prepare('SELECT password_hash FROM users WHERE id=?');
    $query->execute([$userId]);
    $hash=$query->fetchColumn();
    if(!is_string($hash)||!password_verify($current,$hash))$done('Current password is incorrect.','error');
    if(strlen($password)<8||strlen($password)>4096)$done('New password must be at least 8 characters.','error');
    if($password!==$confirm)$done('New password and confirmation do not match.','error');
    $pdo->prepare('UPDATE users SET password_hash=?,must_change_password=0 WHERE id=?')->execute([password_hash($password,PASSWORD_DEFAULT),$userId]);
    $_SESSION['must_change_password']=false;
    $pdo->prepare('UPDATE auth_sessions SET revoked_at=NOW() WHERE user_id=? AND session_hash<>? AND revoked_at IS NULL')
        ->execute([$userId,hash('sha256',session_id())]);
    log_activity($pdo,$userId,'Changed account password','security',null,'Other active sessions were signed out.');
    $done('Password updated. Other active sessions were signed out.');
}

if($action==='save_preferences'){
    $theme=$string('theme');
    $language=$string('language');
    if(!in_array($theme,['dark','light'],true))$done('Choose a supported appearance theme.','error');
    if(!in_array($language,['en','ur'],true))$done('Choose a supported language preference.','error');
    $pdo->prepare("INSERT INTO user_preferences (user_id,theme,language,profile_visibility) VALUES (?,?,?,'Students') ON DUPLICATE KEY UPDATE theme=VALUES(theme),language=VALUES(language)")
        ->execute([$userId,$theme,$language]);
    $done('Appearance and language preferences saved.');
}

if($action==='save_connected_accounts'){
    $github=$string('github_url');
    $linkedin=$string('linkedin_url');
    foreach(['GitHub'=>$github,'LinkedIn'=>$linkedin] as $label=>$url){
        if($url!==''&&(!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true)||strlen($url)>255)){
            $done($label.' must be a valid HTTP or HTTPS profile URL.','error');
        }
    }
    $pdo->prepare('UPDATE users SET github_url=?,linkedin_url=? WHERE id=?')->execute([$github?:null,$linkedin?:null,$userId]);
    $done('Connected profile links saved.');
}

if($action==='save_notifications'){
    $categories=['messages','projects','groups','tasks','system'];
    $submitted=is_array($_POST['notifications']??null)?$_POST['notifications']:[];
    $pdo->beginTransaction();
    try{
        $save=$pdo->prepare('INSERT INTO user_notification_preferences (user_id,category,enabled) VALUES (?,?,?) ON DUPLICATE KEY UPDATE enabled=VALUES(enabled)');
        foreach($categories as $category)$save->execute([$userId,$category,isset($submitted[$category])?1:0]);
        $pdo->commit();
    }catch(Throwable $exception){
        if($pdo->inTransaction())$pdo->rollBack();
        throw $exception;
    }
    $done('Notification preferences saved.');
}

if($action==='block_user'){
    $email=strtolower($string('blocked_email'));
    if(!filter_var($email,FILTER_VALIDATE_EMAIL))$done('Enter the email address of the student to block.','error');
    $targetQuery=$pdo->prepare("SELECT id,full_name FROM users WHERE email=? AND account_role='Student' AND verification_status='Approved' AND is_suspended=0");
    $targetQuery->execute([$email]);
    $target=$targetQuery->fetch();
    if(!$target||(int)$target['id']===$userId)$done('That verified student could not be blocked.','error');
    $pdo->prepare('INSERT IGNORE INTO blocked_users (user_id,blocked_user_id) VALUES (?,?)')->execute([$userId,(int)$target['id']]);
    log_activity($pdo,$userId,'Blocked a student','student',(int)$target['id'],$target['full_name']);
    $done('Student blocked. Messages between these accounts are disabled.');
}

if($action==='unblock_user'){
    $targetId=filter_var($_POST['blocked_user_id']??null,FILTER_VALIDATE_INT);
    if(!$targetId||$targetId<1)$done('Choose a valid blocked account.','error');
    $pdo->prepare('DELETE FROM blocked_users WHERE user_id=? AND blocked_user_id=?')->execute([$userId,$targetId]);
    $done('Student unblocked.');
}

if($action==='request_deletion'){
    $reason=$string('reason');
    if(mb_strlen($reason)>1000)$done('The deletion request reason must be 1,000 characters or fewer.','error');
    $pending=$pdo->prepare("SELECT id FROM account_deletion_requests WHERE user_id=? AND status='Pending' LIMIT 1");
    $pending->execute([$userId]);
    if($pending->fetchColumn())$done('You already have a pending account deletion request.','error');
    $userQuery=$pdo->prepare('SELECT email,full_name FROM users WHERE id=?');
    $userQuery->execute([$userId]);
    $user=$userQuery->fetch();
    $pdo->prepare('INSERT INTO account_deletion_requests (user_id,email_snapshot,reason) VALUES (?,?,?)')
        ->execute([$userId,$user['email'],$reason?:null]);
    notify_admins($pdo,'account_deletion','Account deletion request',$user['full_name'].' requested account deletion.','settings.php#admin');
    log_activity($pdo,$userId,'Requested account deletion','account',$userId);
    $done('Your request was sent to an administrator for review.');
}

if($action==='cancel_deletion'){
    $pdo->prepare("UPDATE account_deletion_requests SET status='Cancelled' WHERE user_id=? AND status='Pending'")->execute([$userId]);
    $done('Your pending account deletion request was cancelled.');
}

if($action==='save_general'){
    $adminOnly();
    $name=$string('site_name');
    $description=$string('site_description');
    $email=strtolower($string('site_contact_email'));
    $url=rtrim($string('site_url'),'/');
    if(mb_strlen($name)<2||mb_strlen($name)>80)$done('Website name must be between 2 and 80 characters.','error');
    if(mb_strlen($description)>500)$done('Website description must be 500 characters or fewer.','error');
    if($email!==''&&!filter_var($email,FILTER_VALIDATE_EMAIL))$done('Enter a valid contact email address or leave it blank.','error');
    if($url!==''&&(!filter_var($url,FILTER_VALIDATE_URL)||!in_array(strtolower((string)parse_url($url,PHP_URL_SCHEME)),['http','https'],true)))$done('Website URL must be a valid HTTP or HTTPS address.','error');
    $oldLogo=site_logo_url($pdo);
    $removeLogo=($_POST['remove_logo']??'')==='1';
    if($removeLogo&&isset($_FILES['site_logo'])&&(int)($_FILES['site_logo']['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_NO_FILE)$done('Choose either a new logo or removal, not both.','error');
    try{
        $newLogo=$removeLogo?null:store_uploaded_image($_FILES['site_logo']??null,__DIR__.'/../assets/uploads/site-logo',2097152);
    }catch(InvalidArgumentException $exception){
        $done($exception->getMessage(),'error');
    }
    $logoValue=$removeLogo?'':($newLogo?'assets/uploads/site-logo/'.$newLogo:($oldLogo??''));
    try{
        foreach([
            'site_name'=>$name,
            'site_description'=>$description,
            'site_contact_email'=>$email,
            'site_url'=>$url,
            'site_logo'=>$logoValue
        ] as $key=>$value)save_app_setting($pdo,$key,$value,$userId);
    }catch(Throwable $exception){
        if($newLogo&&is_file(__DIR__.'/../'.$logoValue))unlink(__DIR__.'/../'.$logoValue);
        throw $exception;
    }
    if(($removeLogo||$newLogo)&&$oldLogo&&is_file(__DIR__.'/../'.$oldLogo)&&!unlink(__DIR__.'/../'.$oldLogo))flash('warning','Website settings were saved, but the previous logo could not be removed.');
    log_activity($pdo,$userId,'Updated general website settings','settings');
    $done('General website settings saved.');
}

if($action==='save_verification'){
    $adminOnly();
    $rules=$string('verification_rules');
    if(mb_strlen($rules)>2000)$done('Verification rules must be 2,000 characters or fewer.','error');
    save_app_setting($pdo,'registration_enabled',isset($_POST['registration_enabled'])?'1':'0',$userId);
    save_app_setting($pdo,'require_student_id',isset($_POST['require_student_id'])?'1':'0',$userId);
    save_app_setting($pdo,'verification_rules',$rules,$userId);
    log_activity($pdo,$userId,'Updated student verification settings','settings');
    $done('Registration and verification settings saved.');
}

if($action==='save_admin_notifications'){
    $adminOnly();
    $keys=['admin_notify_registrations','admin_notify_verifications','admin_notify_project_reports','admin_notify_group_reports','admin_notify_account_reports','admin_notify_project_submissions','admin_notify_system'];
    foreach($keys as $key)save_app_setting($pdo,$key,isset($_POST[$key])?'1':'0',$userId);
    log_activity($pdo,$userId,'Updated administrator notification preferences','settings');
    $done('Administrator notification preferences saved.');
}

if($action==='save_project_settings'){
    $adminOnly();
    try{$categories=$saveCategories($string('project_categories'),'Project');}
    catch(InvalidArgumentException $exception){$done($exception->getMessage(),'error');}
    $rules=$string('project_submission_rules');
    if(mb_strlen($rules)>2000)$done('Project submission rules must be 2,000 characters or fewer.','error');
    save_app_setting($pdo,'project_categories',$categories,$userId);
    save_app_setting($pdo,'project_approval_required',isset($_POST['project_approval_required'])?'1':'0',$userId);
    save_app_setting($pdo,'project_submission_rules',$rules,$userId);
    log_activity($pdo,$userId,'Updated project settings','settings');
    $done('Project categories and submission settings saved.');
}

if($action==='save_group_settings'){
    $adminOnly();
    try{$categories=$saveCategories($string('group_categories'),'Group');}
    catch(InvalidArgumentException $exception){$done($exception->getMessage(),'error');}
    $maxMembers=filter_var($_POST['group_max_members']??null,FILTER_VALIDATE_INT);
    $permission=$string('group_creation_permission');
    $visibility=$string('group_default_visibility');
    if($maxMembers===false||$maxMembers<2||$maxMembers>100)$done('Maximum group size must be between 2 and 100.','error');
    if(!in_array($permission,['students','admins'],true))$done('Choose a valid group creation permission.','error');
    if(!in_array($visibility,['Public','Members'],true))$done('Choose a valid default group privacy.','error');
    save_app_setting($pdo,'group_categories',$categories,$userId);
    save_app_setting($pdo,'group_max_members',(string)$maxMembers,$userId);
    save_app_setting($pdo,'group_creation_permission',$permission,$userId);
    save_app_setting($pdo,'group_default_visibility',$visibility,$userId);
    log_activity($pdo,$userId,'Updated group settings','settings');
    $done('Group creation and privacy settings saved.');
}

if($action==='save_privacy_settings'){
    $adminOnly();
    $days=filter_var($_POST['data_retention_days']??null,FILTER_VALIDATE_INT);
    if($days===false||$days<90||$days>3650)$done('Data retention must be between 90 and 3,650 days.','error');
    save_app_setting($pdo,'data_retention_days',(string)$days,$userId);
    log_activity($pdo,$userId,'Updated data retention settings','settings',null,'Retention set to '.$days.' days.');
    $done('Privacy and retention settings saved.');
}

if($action==='save_maintenance'){
    $adminOnly();
    save_app_setting($pdo,'maintenance_mode',isset($_POST['maintenance_mode'])?'1':'0',$userId);
    log_activity($pdo,$userId,'Changed maintenance mode','settings',null,isset($_POST['maintenance_mode'])?'Enabled':'Disabled');
    $done(isset($_POST['maintenance_mode'])?'Maintenance mode enabled. Student access is paused.':'Maintenance mode disabled.');
}

if($action==='purge_history'){
    $adminOnly();
    $days=(int)app_setting($pdo,'data_retention_days','365');
    $cutoff=(new DateTimeImmutable('now'))->modify('-'.$days.' days')->format('Y-m-d H:i:s');
    $pdo->beginTransaction();
    try{
        $activity=$pdo->prepare('DELETE FROM activity_logs WHERE created_at<?');
        $activity->execute([$cutoff]);
        $activityCount=$activity->rowCount();
        $logins=$pdo->prepare('DELETE FROM login_history WHERE created_at<?');
        $logins->execute([$cutoff]);
        $loginCount=$logins->rowCount();
        $pdo->commit();
    }catch(Throwable $exception){
        if($pdo->inTransaction())$pdo->rollBack();
        throw $exception;
    }
    log_activity($pdo,$userId,'Purged expired audit history','settings',null,$activityCount.' activity entries and '.$loginCount.' login records older than '.$days.' days.');
    $done('Removed '.$activityCount.' activity entries and '.$loginCount.' login records older than '.$days.' days.');
}

if($action==='review_deletion'){
    $adminOnly();
    $requestId=filter_var($_POST['request_id']??null,FILTER_VALIDATE_INT);
    $decision=$string('decision');
    if(!$requestId||!in_array($decision,['Approved','Rejected'],true))$done('The deletion review was invalid.','error');
    $requestQuery=$pdo->prepare("SELECT id,user_id,email_snapshot FROM account_deletion_requests WHERE id=? AND status='Pending'");
    $requestQuery->execute([$requestId]);
    $request=$requestQuery->fetch();
    if(!$request||empty($request['user_id']))$done('This deletion request is no longer pending.','error');
    $targetId=(int)$request['user_id'];
    if($targetId===$userId)$done('You cannot review your own account deletion request.','error');
    $targetQuery=$pdo->prepare('SELECT full_name,account_role FROM users WHERE id=?');
    $targetQuery->execute([$targetId]);
    $target=$targetQuery->fetch();
    if(!$target)$done('The requested account no longer exists.','error');
    if($decision==='Approved'&&$target['account_role']==='Admin'){
        $adminCount=(int)$pdo->query("SELECT COUNT(*) FROM users WHERE account_role='Admin' AND is_suspended=0")->fetchColumn();
        if($adminCount<=1)$done('The last active administrator cannot be deleted.','error');
    }
    if($decision==='Rejected'){
        $pdo->prepare("UPDATE account_deletion_requests SET status='Rejected',reviewed_by=?,reviewed_at=NOW() WHERE id=?")->execute([$userId,$requestId]);
        notify_user($pdo,$targetId,'account_moderation','Account deletion request declined','Your account deletion request was not approved. Contact an administrator if you need more information.','settings.php');
        log_activity($pdo,$userId,'Rejected account deletion request','account',$targetId,$request['email_snapshot']);
        $done('Account deletion request rejected.');
    }
    $pdo->beginTransaction();
    try{
        $pdo->prepare("UPDATE account_deletion_requests SET user_id=NULL,status='Approved',reviewed_by=?,reviewed_at=NOW() WHERE id=?")->execute([$userId,$requestId]);
        $pdo->prepare('DELETE FROM users WHERE id=?')->execute([$targetId]);
        $pdo->commit();
    }catch(Throwable $exception){
        if($pdo->inTransaction())$pdo->rollBack();
        throw $exception;
    }
    log_activity($pdo,$userId,'Approved account deletion request','account',null,$request['email_snapshot']);
    $done('The account was deleted and the request was recorded.');
}

if($action==='moderate_project'){
    $adminOnly();
    $projectId=filter_var($_POST['project_id']??null,FILTER_VALIDATE_INT);
    $decision=$string('decision');
    if(!$projectId||!in_array($decision,['approve','reject'],true))$done('The project moderation request was invalid.','error');
    $projectQuery=$pdo->prepare("SELECT id,title,owner_id,is_published,submission_status FROM projects WHERE id=?");
    $projectQuery->execute([$projectId]);
    $project=$projectQuery->fetch();
    if(!$project)$done('The project could not be found.','error');
    if($project['submission_status']!=='Pending')$done('This submission has already been reviewed.','error');
    if($decision==='approve'){
        $pdo->prepare("UPDATE projects SET is_published=1,submission_status='Approved' WHERE id=?")->execute([$projectId]);
        notify_user($pdo,(int)$project['owner_id'],'project_review','Project approved','Your project is now published: '.$project['title'],'project-details.php?id='.$projectId);
        log_activity($pdo,$userId,'Approved project','project',$projectId,$project['title']);
        $done('Project approved and published.');
    }
    $pdo->prepare("UPDATE projects SET is_published=0,submission_status='Rejected' WHERE id=?")->execute([$projectId]);
    notify_user($pdo,(int)$project['owner_id'],'project_review','Project not approved','Your project needs changes before it can be published: '.$project['title'],'project-details.php?id='.$projectId);
    log_activity($pdo,$userId,'Rejected project submission','project',$projectId,$project['title']);
    $done('Project remains unpublished. The owner was notified.');
}

if($action==='revoke_session'){
    $sessionHash=$string('session_hash');
    if(!preg_match('/\A[a-f0-9]{64}\z/i',$sessionHash))$done('Choose a valid session.','error');
    $stmt=$pdo->prepare('UPDATE auth_sessions SET revoked_at=NOW() WHERE session_hash=? AND user_id=? AND revoked_at IS NULL');
    $stmt->execute([$sessionHash,$userId]);
    if(!$stmt->rowCount())$done('That session was already signed out.','error');
    log_activity($pdo,$userId,'Signed out an active session','security');
    $done(hash_equals(hash('sha256',session_id()),$sessionHash)?'This session was signed out.':'Selected session was signed out.');
}

if($action==='revoke_other_sessions'){
    $stmt=$pdo->prepare('UPDATE auth_sessions SET revoked_at=NOW() WHERE user_id=? AND session_hash<>? AND revoked_at IS NULL');
    $stmt->execute([$userId,hash('sha256',session_id())]);
    log_activity($pdo,$userId,'Signed out other sessions','security',null,$stmt->rowCount().' session(s) revoked.');
    $done($stmt->rowCount().' other session(s) signed out.');
}

http_response_code(400);
exit('The settings action was not recognized.');
