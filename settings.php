<?php
require_once __DIR__.'/includes/bootstrap.php';
require_login();

$userId=(int)$_SESSION['user_id'];
$isAdmin=($_SESSION['account_role']??'')==='Admin';
$userQuery=$pdo->prepare('SELECT id,full_name,email,university,department,profile_picture,github_url,linkedin_url FROM users WHERE id=?');
$userQuery->execute([$userId]);
$user=$userQuery->fetch();
if(!$user)redirect('login.php');
$preferenceQuery=$pdo->prepare('SELECT theme,language FROM user_preferences WHERE user_id=?');
$preferenceQuery->execute([$userId]);
$preferences=$preferenceQuery->fetch()?:['theme'=>'dark','language'=>'en'];
$notificationQuery=$pdo->prepare('SELECT category,enabled FROM user_notification_preferences WHERE user_id=?');
$notificationQuery->execute([$userId]);
$notificationPreferences=[];
foreach($notificationQuery->fetchAll() as $row)$notificationPreferences[$row['category']]=(bool)$row['enabled'];
$blockedQuery=$pdo->prepare('SELECT u.id,u.full_name,u.email,b.created_at FROM blocked_users b JOIN users u ON u.id=b.blocked_user_id WHERE b.user_id=? ORDER BY b.created_at DESC');
$blockedQuery->execute([$userId]);
$blockedUsers=$blockedQuery->fetchAll();
$currentSessionHash=hash('sha256',session_id());
$sessionsQuery=$pdo->prepare('SELECT session_hash,ip_address,user_agent,created_at,last_seen_at FROM auth_sessions WHERE user_id=? AND revoked_at IS NULL ORDER BY last_seen_at DESC LIMIT 20');
$sessionsQuery->execute([$userId]);
$sessions=$sessionsQuery->fetchAll();
$deletionQuery=$pdo->prepare("SELECT id,status,reason,created_at FROM account_deletion_requests WHERE user_id=? AND status='Pending' ORDER BY created_at DESC LIMIT 1");
$deletionQuery->execute([$userId]);
$ownDeletionRequest=$deletionQuery->fetch();

if($isAdmin){
    $siteName=app_setting($pdo,'site_name','Student Collaborator')??'Student Collaborator';
    $siteDescription=app_setting($pdo,'site_description','')??'';
    $siteContact=app_setting($pdo,'site_contact_email','')??'';
    $siteUrl=app_setting($pdo,'site_url','')??'';
    $siteLogo=site_logo_url($pdo);
    $verificationRules=app_setting($pdo,'verification_rules','')??'';
    $projectCategories=app_setting_list($pdo,'project_categories');
    $groupCategories=app_setting_list($pdo,'group_categories');
    $projectRules=app_setting($pdo,'project_submission_rules','')??'';
    $projectApprovalRequired=app_setting_bool($pdo,'project_approval_required');
    $registrationEnabled=app_setting_bool($pdo,'registration_enabled',true);
    $requireStudentId=app_setting_bool($pdo,'require_student_id',true);
    $adminSettingKeys=['admin_notify_registrations','admin_notify_verifications','admin_notify_project_reports','admin_notify_group_reports','admin_notify_account_reports','admin_notify_project_submissions','admin_notify_system'];
    $adminNotificationSettings=[];
    foreach($adminSettingKeys as $key)$adminNotificationSettings[$key]=app_setting_bool($pdo,$key,true);
    $pendingProjects=$pdo->query("SELECT p.id,p.title,p.category,p.created_at,u.full_name FROM projects p JOIN users u ON u.id=p.owner_id WHERE p.submission_status='Pending' ORDER BY p.created_at ASC LIMIT 30")->fetchAll();
    $pendingDeletionRequests=$pdo->query("SELECT r.id,r.email_snapshot,r.reason,r.created_at,u.full_name FROM account_deletion_requests r LEFT JOIN users u ON u.id=r.user_id WHERE r.status='Pending' ORDER BY r.created_at ASC LIMIT 30")->fetchAll();
    $mysqlVersion=(string)$pdo->query('SELECT VERSION()')->fetchColumn();
    $retentionDays=(int)app_setting($pdo,'data_retention_days','365');
    $maintenanceEnabled=app_setting_bool($pdo,'maintenance_mode');
}

$pageTitle='Settings';
require __DIR__.'/includes/layout-header.php';
?>
<div class="app-shell">
  <?php require __DIR__.'/includes/sidebar.php'; ?>
  <main class="main-shell">
    <?php require __DIR__.'/includes/workspace-topbar.php'; ?>
    <div class="page-content settings-page">
      <?php if($notice=flash('success')): ?><div class="alert alert-success" role="status"><?=e($notice)?></div><?php endif; ?>
      <?php if($notice=flash('warning')): ?><div class="alert alert-error" role="alert"><?=e($notice)?></div><?php endif; ?>
      <?php if($notice=flash('error')): ?><div class="alert alert-error" role="alert"><?=e($notice)?></div><?php endif; ?>
      <?php if(($_GET['force']??'')==='1'): ?><div class="alert alert-success">For your security, set a new password before continuing.</div><?php endif; ?>
      <div class="welcome-row"><div><span class="kicker"><?=$isAdmin?'Administrator workspace':'Student workspace'?></span><h1><?=$isAdmin?'Admin settings':'Student settings'?></h1><p><?=$isAdmin?'Manage your account, security, and administrator-only platform controls.':'Manage your account, notifications, and sign-in security.'?></p></div></div>
      <?php if(!empty($_SESSION['must_change_password'])): ?>
      <section class="settings-section" id="security">
        <div class="content-heading"><div><span class="kicker">Required security update</span><h2>Change your password to continue</h2><p>Choose a new password of at least eight characters. Other account settings remain unavailable until this is done.</p></div></div>
        <form class="form-grid settings-form" method="post" action="actions/settings-actions.php"><?=csrf_field()?><input type="hidden" name="action" value="change_password"><input type="hidden" name="tab" value="security"><label class="span-2">Current password<input type="password" name="current_password" required autocomplete="current-password"></label><label>New password<input type="password" name="password" minlength="8" required autocomplete="new-password"></label><label>Confirm new password<input type="password" name="confirm_password" minlength="8" required autocomplete="new-password"></label><button class="btn btn-primary span-2" type="submit">Update password</button></form>
        <a class="btn btn-soft" href="logout.php">Log out</a>
      </section>
      <?php else: ?>
      <nav class="settings-nav" aria-label="Settings sections">
        <a href="#account">Account</a><a href="#preferences">Preferences</a><a href="#security">Security</a>
        <?php if($isAdmin): ?><a href="#admin">Administration</a><?php endif; ?>
      </nav>

      <section class="settings-section" id="account">
        <div class="content-heading"><div><span class="kicker">Personal details</span><h2>Account information</h2><p>Update your account name, sign-in email, university, and profile photo.</p></div></div>
        <form class="form-grid settings-form" method="post" action="actions/settings-actions.php" enctype="multipart/form-data">
          <?=csrf_field()?><input type="hidden" name="action" value="save_account"><input type="hidden" name="tab" value="account">
          <div class="span-2 profile-photo-editor">
            <div class="profile-photo-control">
              <div class="avatar profile-photo-preview" id="profile-photo-preview" data-initials="<?=e(strtoupper(substr($user['full_name'],0,2)))?>"><?php if($picture=profile_picture_url($user['profile_picture']??null)): ?><img src="<?=e($picture)?>" alt="Current profile photo"><?php else: ?><?=e(strtoupper(substr($user['full_name'],0,2)))?><?php endif; ?></div>
              <input class="visually-hidden profile-photo-file" id="profile-picture-input" type="file" name="profile_picture" accept="image/jpeg,image/png,image/webp" aria-describedby="profile-photo-help profile-photo-status" data-has-current-photo="<?=profile_picture_url($user['profile_picture']??null)?'true':'false'?>">
              <label class="profile-photo-edit" for="profile-picture-input" title="Choose a profile photo"><i class="fa-solid fa-camera" aria-hidden="true"></i><span>Choose photo</span></label>
              <button class="profile-photo-clear" type="button" data-clear-profile-picture hidden>Cancel selection</button>
              <?php if(profile_picture_url($user['profile_picture']??null)): ?><button class="profile-photo-remove" type="submit" name="remove_profile_picture" value="1" data-confirm="Remove your current profile photo?" aria-label="Remove profile photo"><i class="fa-solid fa-trash-can" aria-hidden="true"></i><span>Remove</span></button><?php endif; ?>
            </div>
            <div class="profile-photo-details"><span class="profile-photo-title">Profile picture</span><small id="profile-photo-help">JPG, PNG, or WebP · up to 5 MB. Save account information to apply changes.</small><span class="profile-photo-status visually-hidden" id="profile-photo-status" aria-live="polite"><?=profile_picture_url($user['profile_picture']??null)?'Current profile photo':'No profile photo uploaded'?></span></div>
          </div>
          <label>Full name<input name="full_name" value="<?=e($user['full_name'])?>" maxlength="120" required></label>
          <label>Email address<input type="email" name="email" value="<?=e($user['email'])?>" maxlength="190" required></label>
          <label>University<input name="university" value="<?=e($user['university']??'')?>" maxlength="190"></label>
          <label>Department<input name="department" value="<?=e($user['department']??'')?>" maxlength="190"></label>
          <button class="btn btn-primary span-2" type="submit">Save account information</button>
        </form>
      </section>

      <section class="settings-section" id="preferences">
        <div class="content-heading"><div><span class="kicker">Personalize</span><h2>Preferences & notifications</h2><p>Choose your preferred interface theme and language, and manage your notifications.</p></div></div>
        <form class="form-grid settings-form" method="post" action="actions/settings-actions.php">
          <?=csrf_field()?><input type="hidden" name="action" value="save_preferences"><input type="hidden" name="tab" value="preferences">
          <label>Appearance theme<select name="theme"><option value="dark" <?=$preferences['theme']==='dark'?'selected':''?>>Dark</option><option value="light" <?=$preferences['theme']==='light'?'selected':''?>>Light</option></select></label>
          <label>Preferred language<select name="language"><option value="en" <?=$preferences['language']==='en'?'selected':''?>>English</option><option value="ur" <?=$preferences['language']==='ur'?'selected':''?>>Urdu</option></select><small>The selection updates document language metadata; application translations are currently English.</small></label>
          <button class="btn btn-primary span-2" type="submit">Save preferences</button>
        </form>
        <div class="settings-subsection">
          <div class="content-heading"><div><h3>Connected profile links</h3><p>These are public profile links, not third-party OAuth connections.</p></div></div>
          <form class="form-grid settings-form" method="post" action="actions/settings-actions.php">
            <?=csrf_field()?><input type="hidden" name="action" value="save_connected_accounts"><input type="hidden" name="tab" value="preferences">
            <label>GitHub profile URL<input type="url" name="github_url" value="<?=e($user['github_url']??'')?>" maxlength="255" placeholder="https://github.com/username"></label>
            <label>LinkedIn profile URL<input type="url" name="linkedin_url" value="<?=e($user['linkedin_url']??'')?>" maxlength="255" placeholder="https://linkedin.com/in/username"></label>
            <button class="btn btn-soft span-2" type="submit">Save profile links</button>
          </form>
        </div>
        <div class="settings-subsection">
          <div class="content-heading"><div><h3>Notifications</h3><p>Messages, invitations and reminders.</p></div></div>
          <form class="settings-toggle-list" method="post" action="actions/settings-actions.php">
            <?=csrf_field()?><input type="hidden" name="action" value="save_notifications"><input type="hidden" name="tab" value="preferences">
            <?php foreach(['messages'=>'Direct messages','projects'=>'Project collaboration','groups'=>'Group activity','tasks'=>'Task updates','system'=>'General system notices'] as $category=>$label): ?>
              <label class="settings-toggle"><span><strong><?=e($label)?></strong><small>Receive these notices in the in-app notification center.</small></span><input type="checkbox" name="notifications[<?=e($category)?>]" value="1" <?=($notificationPreferences[$category]??true)?'checked':''?>></label>
            <?php endforeach; ?>
            <button class="btn btn-primary" type="submit">Save notification preferences</button>
          </form>
        </div>
        <div class="settings-subsection">
          <div class="content-heading"><div><h3>Blocked students</h3><p>Blocked accounts cannot message you, and you cannot message them.</p></div></div>
          <form class="form-grid settings-form" method="post" action="actions/settings-actions.php">
            <?=csrf_field()?><input type="hidden" name="action" value="block_user"><input type="hidden" name="tab" value="preferences">
            <label class="span-2">Verified student email<input type="email" name="blocked_email" required placeholder="student@university.edu"></label>
            <button class="btn btn-soft span-2" type="submit">Block student</button>
          </form>
          <div class="settings-record-list">
            <?php foreach($blockedUsers as $blocked): ?><article class="settings-record"><span><strong><?=e($blocked['full_name'])?></strong><small><?=e($blocked['email'])?> · Blocked <?=date('M j, Y',strtotime($blocked['created_at']))?></small></span><form method="post" action="actions/settings-actions.php"><?=csrf_field()?><input type="hidden" name="action" value="unblock_user"><input type="hidden" name="tab" value="preferences"><input type="hidden" name="blocked_user_id" value="<?=(int)$blocked['id']?>"><button class="btn btn-soft" type="submit">Unblock</button></form></article><?php endforeach; ?>
            <?php if(!$blockedUsers): ?><p class="muted">You have not blocked any students.</p><?php endif; ?>
          </div>
        </div>
      </section>

      <section class="settings-section" id="security">
        <div class="content-heading"><div><span class="kicker">Protect your account</span><h2>Password & security</h2><p>Change your password, review active sessions, and manage account deletion.</p></div></div>
        <form class="form-grid settings-form" method="post" action="actions/settings-actions.php">
          <?=csrf_field()?><input type="hidden" name="action" value="change_password"><input type="hidden" name="tab" value="security">
          <label class="span-2">Current password<input type="password" name="current_password" autocomplete="current-password" required></label>
          <label>New password<input type="password" name="password" minlength="8" autocomplete="new-password" required></label>
          <label>Confirm new password<input type="password" name="confirm_password" minlength="8" autocomplete="new-password" required></label>
          <button class="btn btn-primary span-2" type="submit">Change password</button>
        </form>
        <div class="settings-subsection">
          <div class="content-heading"><div><h3>Active sessions</h3><p>Sign out devices you no longer use.</p></div><form method="post" action="actions/settings-actions.php" data-confirm="Sign out all other active sessions?"><?=csrf_field()?><input type="hidden" name="action" value="revoke_other_sessions"><input type="hidden" name="tab" value="security"><button class="btn btn-soft" type="submit">Sign out other sessions</button></form></div>
          <div class="settings-record-list">
            <?php foreach($sessions as $session): ?><article class="settings-record"><span><strong><?=hash_equals($currentSessionHash,$session['session_hash'])?'This device':'Signed-in device'?></strong><small><?=e($session['ip_address']??'IP unavailable')?> · <?=e(mb_substr($session['user_agent']??'Unknown device',0,100))?><br>Last active <?=date('M j, Y g:i A',strtotime($session['last_seen_at']))?></small></span><form method="post" action="actions/settings-actions.php" data-confirm="Sign out this device?"><?=csrf_field()?><input type="hidden" name="action" value="revoke_session"><input type="hidden" name="tab" value="security"><input type="hidden" name="session_hash" value="<?=e($session['session_hash'])?>"><button class="btn btn-soft" type="submit">Sign out</button></form></article><?php endforeach; ?>
            <?php if(!$sessions): ?><p class="muted">No active session records were found.</p><?php endif; ?>
          </div>
        </div>
        <div class="settings-subsection settings-danger-zone">
          <div class="content-heading"><div><h3>Account deletion</h3><p>Deletion requests require administrator review. Approved requests permanently remove your account and associated records.</p></div></div>
          <?php if($ownDeletionRequest): ?><p class="muted">Request submitted <?=date('M j, Y',strtotime($ownDeletionRequest['created_at']))?>. It is awaiting review.</p><form method="post" action="actions/settings-actions.php"><?=csrf_field()?><input type="hidden" name="action" value="cancel_deletion"><input type="hidden" name="tab" value="security"><button class="btn btn-soft" type="submit">Cancel request</button></form>
          <?php else: ?><form class="form-grid settings-form" method="post" action="actions/settings-actions.php" data-confirm="Send an account deletion request to an administrator?"><?=csrf_field()?><input type="hidden" name="action" value="request_deletion"><input type="hidden" name="tab" value="security"><label class="span-2">Optional reason<textarea name="reason" maxlength="1000" rows="3"></textarea></label><button class="btn btn-soft span-2" type="submit">Request account deletion</button></form><?php endif; ?>
        </div>
      </section>

      <?php if($isAdmin): ?>
      <section class="settings-section" id="admin">
        <div class="content-heading"><div><span class="kicker">Administrator controls</span><h2>Platform settings</h2><p>Administrator-only controls are enforced by server-side role checks.</p></div><span class="tag">Admin</span></div>
        <form class="form-grid settings-form" method="post" action="actions/settings-actions.php" enctype="multipart/form-data">
          <?=csrf_field()?><input type="hidden" name="action" value="save_general"><input type="hidden" name="tab" value="admin">
          <h3 class="span-2">General settings</h3>
          <label>Website name<input name="site_name" value="<?=e($siteName)?>" maxlength="80" required></label>
          <label>Contact email<input type="email" name="site_contact_email" value="<?=e($siteContact)?>" maxlength="190"></label>
          <label class="span-2">Website URL<input type="url" name="site_url" value="<?=e($siteUrl)?>" placeholder="https://example.edu"></label>
          <label class="span-2">Website description<textarea name="site_description" maxlength="500" rows="3"><?=e($siteDescription)?></textarea></label>
          <div class="span-2 site-logo-field"><?php if($siteLogo): ?><img src="<?=e($siteLogo)?>" alt="Current website logo"><?php else: ?><span class="muted">No custom logo uploaded.</span><?php endif; ?><label>Website logo<input type="file" name="site_logo" accept="image/jpeg,image/png,image/webp"><small>JPG, PNG, or WebP · maximum 2 MB. This logo appears in the platform branding.</small></label><?php if($siteLogo): ?><label class="inline-check"><input type="checkbox" name="remove_logo" value="1"> Remove current logo</label><?php endif; ?></div>
          <button class="btn btn-primary span-2" type="submit">Save general settings</button>
        </form>

        <div class="settings-subsection">
          <div class="content-heading"><div><h3>Student verification & registration</h3><p>When student ID is not required, new accounts are automatically approved.</p></div><a href="admin.php#verification">Review applications</a></div>
          <form class="settings-toggle-list" method="post" action="actions/settings-actions.php"><?=csrf_field()?><input type="hidden" name="action" value="save_verification"><input type="hidden" name="tab" value="admin">
            <label class="settings-toggle"><span><strong>Allow new registrations</strong><small>Close the registration form when disabled.</small></span><input type="checkbox" name="registration_enabled" value="1" <?=$registrationEnabled?'checked':''?>></label>
            <label class="settings-toggle"><span><strong>Require student ID upload</strong><small>Require student number and ID card, and keep new accounts pending until review.</small></span><input type="checkbox" name="require_student_id" value="1" <?=$requireStudentId?'checked':''?>></label>
            <label>Verification rules<textarea name="verification_rules" rows="3" maxlength="2000"><?=e($verificationRules)?></textarea></label>
            <button class="btn btn-primary" type="submit">Save verification settings</button>
          </form>
        </div>

        <div class="settings-subsection">
          <div class="content-heading"><div><h3>Administrator notifications</h3><p>Choose which platform events create admin notifications.</p></div></div>
          <form class="settings-toggle-list" method="post" action="actions/settings-actions.php"><?=csrf_field()?><input type="hidden" name="action" value="save_admin_notifications"><input type="hidden" name="tab" value="admin">
            <?php foreach(['admin_notify_registrations'=>'New student registrations','admin_notify_verifications'=>'Student verification requests','admin_notify_project_reports'=>'Reported projects','admin_notify_group_reports'=>'Reported groups','admin_notify_account_reports'=>'Reported accounts','admin_notify_project_submissions'=>'Project submissions awaiting review','admin_notify_system'=>'System and account deletion requests'] as $key=>$label): ?>
              <label class="settings-toggle"><span><strong><?=e($label)?></strong><small>Send in-app administrator notifications for this event.</small></span><input type="checkbox" name="<?=e($key)?>" value="1" <?=$adminNotificationSettings[$key]?'checked':''?>></label>
            <?php endforeach; ?><button class="btn btn-primary" type="submit">Save admin alerts</button>
          </form>
        </div>

        <div class="settings-subsection">
          <div class="content-heading"><div><h3>Project categories & submission rules</h3><p>One category per line; existing project records are retained when categories change.</p></div></div>
          <form class="form-grid settings-form" method="post" action="actions/settings-actions.php"><?=csrf_field()?><input type="hidden" name="action" value="save_project_settings"><input type="hidden" name="tab" value="admin">
            <label class="span-2">Project categories<textarea name="project_categories" rows="6" required><?=e(implode("\n",$projectCategories))?></textarea></label>
            <label class="settings-toggle span-2"><span><strong>Require administrator approval</strong><small>New project submissions remain hidden until an administrator approves them.</small></span><input type="checkbox" name="project_approval_required" value="1" <?=$projectApprovalRequired?'checked':''?>></label>
            <label class="span-2">Submission rules<textarea name="project_submission_rules" rows="3" maxlength="2000"><?=e($projectRules)?></textarea></label>
            <button class="btn btn-primary span-2" type="submit">Save project settings</button>
          </form>
          <div class="content-heading settings-list-heading"><div><h4>Projects awaiting approval</h4></div><span class="tag"><?=count($pendingProjects)?></span></div>
          <div class="settings-record-list">
            <?php foreach($pendingProjects as $project): ?><article class="settings-record"><span><strong><?=e($project['title'])?></strong><small><?=e($project['category'])?> · <?=e($project['full_name'])?> · <?=date('M j, Y',strtotime($project['created_at']))?></small></span><div class="request-review-actions"><a class="btn btn-soft" href="project-details.php?id=<?=(int)$project['id']?>">Review</a><?php foreach(['approve'=>'Approve','reject'=>'Reject'] as $decision=>$label): ?><form method="post" action="actions/settings-actions.php" data-confirm="<?=$decision==='approve'?'Publish this project?':'Reject this project submission?'?>"><?=csrf_field()?><input type="hidden" name="action" value="moderate_project"><input type="hidden" name="tab" value="admin"><input type="hidden" name="project_id" value="<?=(int)$project['id']?>"><button class="btn <?=$decision==='approve'?'btn-primary':'btn-soft'?>" name="decision" value="<?=e($decision)?>" type="submit"><?=$label?></button></form><?php endforeach; ?></div></article><?php endforeach; ?>
            <?php if(!$pendingProjects): ?><p class="muted">No project submissions are waiting for review.</p><?php endif; ?>
          </div>
        </div>

        <div class="settings-subsection">
          <div class="content-heading"><div><h3>Group creation & privacy</h3><p>Changes apply to new groups and all join/invitation acceptance checks.</p></div></div>
          <form class="form-grid settings-form" method="post" action="actions/settings-actions.php"><?=csrf_field()?><input type="hidden" name="action" value="save_group_settings"><input type="hidden" name="tab" value="admin">
            <label class="span-2">Group categories<textarea name="group_categories" rows="5" required><?=e(implode("\n",$groupCategories))?></textarea></label>
            <label>Maximum members per group<input type="number" name="group_max_members" min="2" max="100" value="<?=e(app_setting($pdo,'group_max_members','12')??'12')?>" required></label>
            <label>Who may create groups<select name="group_creation_permission"><option value="students" <?=app_setting($pdo,'group_creation_permission','students')==='students'?'selected':''?>>Verified students and administrators</option><option value="admins" <?=app_setting($pdo,'group_creation_permission','students')==='admins'?'selected':''?>>Administrators only</option></select></label>
            <label>Default group privacy<select name="group_default_visibility"><option value="Public" <?=app_setting($pdo,'group_default_visibility','Public')==='Public'?'selected':''?>>Public (discoverable)</option><option value="Members" <?=app_setting($pdo,'group_default_visibility','Public')==='Members'?'selected':''?>>Members only (invite required)</option></select></label>
            <button class="btn btn-primary span-2" type="submit">Save group settings</button>
          </form>
        </div>

        <div class="settings-subsection">
          <div class="content-heading"><div><h3>Privacy, retention & deletion requests</h3><p>Retention cleanup applies to activity audit entries and login history.</p></div></div>
          <form class="form-grid settings-form" method="post" action="actions/settings-actions.php"><?=csrf_field()?><input type="hidden" name="action" value="save_privacy_settings"><input type="hidden" name="tab" value="admin"><label>Audit and login history retention (days)<input type="number" name="data_retention_days" min="90" max="3650" value="<?=$retentionDays?>" required></label><button class="btn btn-primary" type="submit">Save retention policy</button></form>
          <form method="post" action="actions/settings-actions.php" data-confirm="Permanently remove activity and login history older than the configured retention period?"><?=csrf_field()?><input type="hidden" name="action" value="purge_history"><input type="hidden" name="tab" value="admin"><button class="btn btn-soft" type="submit">Purge expired history now</button></form>
          <div class="content-heading settings-list-heading"><div><h4>Account deletion requests</h4></div><span class="tag"><?=count($pendingDeletionRequests)?></span></div>
          <div class="settings-record-list">
            <?php foreach($pendingDeletionRequests as $request): ?><article class="settings-record"><span><strong><?=e($request['full_name']?:$request['email_snapshot'])?></strong><small><?=e($request['email_snapshot'])?> · <?=date('M j, Y',strtotime($request['created_at']))?><?= $request['reason']?' · '.e($request['reason']):'' ?></small></span><div class="request-review-actions"><?php foreach(['Rejected'=>'Decline','Approved'=>'Delete account'] as $decision=>$label): ?><form method="post" action="actions/settings-actions.php" data-confirm="<?=$decision==='Approved'?'Permanently delete this account and associated data?':'Decline this deletion request?'?>"><?=csrf_field()?><input type="hidden" name="action" value="review_deletion"><input type="hidden" name="tab" value="admin"><input type="hidden" name="request_id" value="<?=(int)$request['id']?>"><button class="btn <?=$decision==='Approved'?'btn-soft':'btn-primary'?>" name="decision" value="<?=e($decision)?>" type="submit"><?=$label?></button></form><?php endforeach; ?></div></article><?php endforeach; ?>
            <?php if(!$pendingDeletionRequests): ?><p class="muted">There are no pending account deletion requests.</p><?php endif; ?>
          </div>
        </div>

        <div class="settings-subsection">
          <div class="content-heading"><div><h3>Backup, maintenance & system status</h3><p>Backups stream directly to your browser; no backup file is stored in the public web directory.</p></div></div>
          <form method="post" action="actions/backup.php" data-confirm="Download a full SQL backup of the current application database?"><?=csrf_field()?><button class="btn btn-soft" type="submit"><i class="fa-solid fa-download"></i> Download database backup</button></form>
          <form class="settings-toggle-list" method="post" action="actions/settings-actions.php" data-confirm="<?=$maintenanceEnabled?'Disable maintenance mode and restore student access?':'Enable maintenance mode and pause student access?'?>"><?=csrf_field()?><input type="hidden" name="action" value="save_maintenance"><input type="hidden" name="tab" value="admin"><label class="settings-toggle"><span><strong>Maintenance mode</strong><small>Pause non-administrator workspace access while maintaining the administrator control panel.</small></span><input type="checkbox" name="maintenance_mode" value="1" <?=$maintenanceEnabled?'checked':''?>></label><button class="btn btn-primary" type="submit">Save maintenance status</button></form>
          <div class="settings-status-grid"><article><span>PHP</span><strong><?=e(PHP_VERSION)?></strong></article><article><span>Database</span><strong><?=e($mysqlVersion)?></strong></article><article><span>Upload storage</span><strong><?=is_writable(__DIR__.'/assets/uploads')?'Writable':'Not writable'?></strong></article><article><span>Backup encryption key</span><strong><?=is_file(__DIR__.'/storage/private/encryption.key')?'Available':'Run setup.php'?></strong></article><article><span>Maintenance</span><strong><?=$maintenanceEnabled?'Enabled':'Disabled'?></strong></article><article><span>Access roles</span><strong>Admin · Student</strong></article></div>
        </div>
      </section>
      <?php endif; ?>
      <?php endif; ?>
      <div class="settings-footer"><a class="btn btn-soft" href="logout.php" data-confirm="Log out of this device?"><i class="fa-solid fa-right-from-bracket"></i> Log out</a></div>
    </div>
  </main>
</div>
<?php require __DIR__.'/includes/layout-footer.php'; ?>
