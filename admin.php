<?php
require_once __DIR__.'/includes/bootstrap.php';
require_role('Admin');

if(isset($_GET['view']) || isset($_GET['download'])){
    $isPreview=isset($_GET['view']);
    $userId=(int)($_GET['view']??$_GET['download']);
    $query=$pdo->prepare("SELECT student_id_card FROM users WHERE id=?");
    $query->execute([$userId]);
    $relativePath=$query->fetchColumn();
    $uploadDirectory=realpath(__DIR__.'/assets/uploads/student-ids');
    $filePath=$relativePath ? realpath(__DIR__.'/'.$relativePath) : false;
    if(!$uploadDirectory || !$filePath || strpos($filePath,$uploadDirectory.DIRECTORY_SEPARATOR)!==0 || !is_file($filePath)){
        http_response_code(404);
        exit('Student ID card not found.');
    }
    $extension=strtolower(pathinfo($filePath,PATHINFO_EXTENSION));
    $mimeTypes=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','pdf'=>'application/pdf'];
    if(!isset($mimeTypes[$extension]) || !class_exists('finfo')){
        http_response_code(415);
        exit('Unsupported student ID card type.');
    }
    $fileInfo=new finfo(FILEINFO_MIME_TYPE);
    if($fileInfo->file($filePath)!==$mimeTypes[$extension]){
        http_response_code(415);
        exit('Student ID card contents do not match the stored file type.');
    }
    header('Content-Type: '.$mimeTypes[$extension]);
    header('Content-Disposition: '.($isPreview?'inline':'attachment').'; filename="student-id-'.$userId.'.'.$extension.'"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    header('Content-Length: '.(string)filesize($filePath));
    readfile($filePath);
    exit;
}

if($_SERVER['REQUEST_METHOD']==='POST'){
    verify_csrf();
    if(($_POST['action']??'')==='delete_student_id_card'){
        $studentId=filter_var($_POST['student_id']??null,FILTER_VALIDATE_INT);
        if(!$studentId||$studentId<1){
            flash('error','The student ID card deletion request was invalid.');
            redirect('admin.php#verification');
        }
        $studentQuery=$pdo->prepare("SELECT student_id_card FROM users WHERE id=? AND account_role='Student'");
        $studentQuery->execute([$studentId]);
        $relativePath=$studentQuery->fetchColumn();
        if(!is_string($relativePath)||$relativePath===''){
            flash('error','This student does not have an ID card to delete.');
            redirect('profile.php?id='.$studentId);
        }
        $pdo->prepare("UPDATE users SET student_id_card=NULL WHERE id=? AND account_role='Student'")->execute([$studentId]);
        $fileRemovalFailed=false;
        $uploadDirectory=realpath(__DIR__.'/assets/uploads/student-ids');
        $filePath=realpath(__DIR__.'/'.$relativePath);
        if($filePath!==false&&(!$uploadDirectory||strpos($filePath,$uploadDirectory.DIRECTORY_SEPARATOR)!==0||!is_file($filePath))){
            $fileRemovalFailed=true;
        }elseif($filePath!==false&&!unlink($filePath)){
            $fileRemovalFailed=true;
        }
        log_activity($pdo,(int)$_SESSION['user_id'],'Deleted student ID card','student',(int)$studentId);
        if($fileRemovalFailed){
            flash('warning','The ID card was removed from the student profile, but its stored file could not be safely deleted.');
        }else{
            flash('success','The student ID card was deleted.');
        }
        redirect('profile.php?id='.$studentId);
    }
    if(($_POST['action']??'')==='moderate_report'){
        $reportId=(int)($_POST['report_id']??0);
        $decision=(string)($_POST['moderation_decision']??'');
        $allowedDecisions=['reviewing','dismiss','resolve','hide_project','suspend_group','suspend_account','restore_project','restore_group','restore_account'];
        if($reportId<1||!in_array($decision,$allowedDecisions,true)){
            flash('error','The moderation request was invalid.');
        }else{
            $reportQuery=$pdo->prepare("SELECT id,target_type,target_id,status FROM reports WHERE id=? AND status IN ('Open','Reviewing')");
            $reportQuery->execute([$reportId]);
            $report=$reportQuery->fetch();
            if(!$report){
                flash('error','This report has already been reviewed or no longer exists.');
            }else{
                $targetId=(int)$report['target_id'];
                $targetType=(string)$report['target_type'];
                $moderationSql=[
                    'hide_project'=>['Project','projects','UPDATE projects SET is_published=0 WHERE id=?'],
                    'suspend_group'=>['Group','teams','UPDATE teams SET team_status=? WHERE id=?'],
                    'suspend_account'=>['Student','users','UPDATE users SET is_suspended=1 WHERE id=? AND account_role=\'Student\''],
                    'restore_project'=>['Project','projects','UPDATE projects SET is_published=1 WHERE id=?'],
                    'restore_group'=>['Group','teams','UPDATE teams SET team_status=? WHERE id=?'],
                    'restore_account'=>['Student','users','UPDATE users SET is_suspended=0 WHERE id=? AND account_role=\'Student\'']
                ];
                $decisionStatus=$decision==='reviewing'?'Reviewing':($decision==='dismiss'?'Dismissed':'Resolved');
                if(isset($moderationSql[$decision])){
                    [$expectedType,$targetTable,$sql]=$moderationSql[$decision];
                    if($targetType!==$expectedType){
                        flash('error','The moderation action does not match the reported content.');
                        redirect('admin.php#reports');
                    }
                    $exists=$pdo->prepare("SELECT 1 FROM {$targetTable} WHERE id=?");
                    $exists->execute([$targetId]);
                    if(!$exists->fetchColumn()){
                        flash('error','The reported content no longer exists.');
                        redirect('admin.php#reports');
                    }
                }
                $pdo->beginTransaction();
                try{
                    if(isset($moderationSql[$decision])){
                        $targetQuery=$pdo->prepare($moderationSql[$decision][2]);
                        if(in_array($decision,['suspend_group','restore_group'],true)){
                            $targetQuery->execute([$decision==='suspend_group'?'Suspended':'Active',$targetId]);
                        }else{
                            $targetQuery->execute([$targetId]);
                        }
                    }
                    if(in_array($decision,['suspend_account','restore_account'],true)){
                        $accountMessage=$decision==='suspend_account'
                            ?'An administrator suspended this account after reviewing a report. Contact support if you believe this is an error.'
                            :'An administrator restored this account.';
                        notify_user($pdo,$targetId,'account_moderation','Account moderation update',$accountMessage);
                    }
                    $pdo->prepare('UPDATE reports SET status=?,reviewed_by=?,reviewed_at=NOW() WHERE id=?')->execute([$decisionStatus,(int)$_SESSION['user_id'],$reportId]);
                    log_activity($pdo,(int)$_SESSION['user_id'],'Moderated report','report',$reportId,$decision.' '.$targetType.' #'.$targetId);
                    $pdo->commit();
                }catch(Throwable $exception){
                    if($pdo->inTransaction())$pdo->rollBack();
                    throw $exception;
                }
                flash('success','Report moderation saved.');
            }
        }
        redirect('admin.php#reports');
    }
    $targetId=(int)($_POST['user_id']??0);
    $decision=$_POST['decision']??'';
    $reason=trim($_POST['verification_reason']??'');
    if($targetId<1 || !in_array($decision,['Approved','Rejected'],true)){
        flash('error','The review request was invalid.');
    }elseif($decision==='Rejected' && $reason===''){
        flash('error','Enter a reason before rejecting this student ID.');
    }elseif(strlen($reason)>1000){
        flash('error','The rejection reason must be 1,000 characters or fewer.');
    }else{
        $storedReason=$decision==='Rejected'?$reason:null;
        $pdo->beginTransaction();
        try{
            $update=$pdo->prepare("UPDATE users SET verification_status=?,verification_reason=?,rejection_reason=?,verified_by=?,verified_at=NOW() WHERE id=? AND verification_status='Pending'");
            $update->execute([$decision,$storedReason,$storedReason,(int)$_SESSION['user_id'],$targetId]);
            if($update->rowCount()>0){
                $pdo->prepare('INSERT INTO verification_history (user_id,reviewer_id,decision,reason) VALUES (?,?,?,?)')->execute([$targetId,(int)$_SESSION['user_id'],$decision,$storedReason]);
                $message=$decision==='Approved'
                    ?'Your student ID has been verified by the administrator. You can now sign in.'
                    :'Your student ID was rejected. Reason: '.$reason;
                $notificationTitle=$decision==='Approved'?'Student ID verified':'Student ID review: Rejected';
                notify_user($pdo,$targetId,'student_verification',$notificationTitle,$message);
                log_activity($pdo,(int)$_SESSION['user_id'],'Reviewed student verification','student',$targetId,$decision);
                $pdo->commit();
                flash('success','Student ID review saved.');
            }else{
                $pdo->rollBack();
                flash('error','This application is no longer waiting for review.');
            }
        }catch(Throwable $exception){
            if($pdo->inTransaction())$pdo->rollBack();
            throw $exception;
        }
    }
    redirect('admin.php');
}

$verificationFilter=(string)($_GET['verification_status']??'Pending');
if(!in_array($verificationFilter,['All','Pending','Approved','Rejected'],true))$verificationFilter='Pending';
$verificationSql="SELECT id,full_name,email,university,department,degree,semester,student_id_number,student_id_card,verification_status,verification_reason,verified_at,created_at FROM users WHERE account_role='Student'";
if($verificationFilter!=='All')$verificationSql.=' AND verification_status=?';
$verificationSql.=" ORDER BY CASE verification_status WHEN 'Pending' THEN 0 WHEN 'Rejected' THEN 1 ELSE 2 END,created_at ASC";
$verificationQuery=$pdo->prepare($verificationSql);
$verificationQuery->execute($verificationFilter==='All'?[]:[$verificationFilter]);
$pending=$verificationQuery->fetchAll();
$studentStatusCounts=['Approved'=>0,'Pending'=>0,'Rejected'=>0];
$statusQuery=$pdo->query("SELECT verification_status,COUNT(*) AS total FROM users WHERE account_role='Student' GROUP BY verification_status");
foreach($statusQuery->fetchAll() as $statusRow){$studentStatusCounts[$statusRow['verification_status']]=(int)$statusRow['total'];}
$counts=[
  'students'=>$studentStatusCounts['Approved'],
  'pending'=>$studentStatusCounts['Pending'],
  'teams'=>(int)$pdo->query('SELECT COUNT(*) FROM teams')->fetchColumn(),
  'projects'=>(int)$pdo->query('SELECT COUNT(*) FROM projects')->fetchColumn(),
  'tasks'=>(int)$pdo->query('SELECT COUNT(*) FROM tasks')->fetchColumn(),
  'discussions'=>(int)$pdo->query('SELECT COUNT(*) FROM discussions')->fetchColumn(),
  'universities'=>(int)$pdo->query("SELECT COUNT(DISTINCT NULLIF(TRIM(university),'')) FROM users WHERE account_role='Student'")->fetchColumn()
];
$recentRegistrations=$pdo->query("SELECT id,full_name,email,profile_picture,university,department,verification_status,created_at FROM users WHERE account_role='Student' ORDER BY created_at DESC LIMIT 8")->fetchAll();
$universities=$pdo->query("SELECT COALESCE(NULLIF(TRIM(university),''),'Not provided') AS university,COUNT(*) AS student_count,SUM(verification_status='Approved') AS approved_count,SUM(verification_status='Pending') AS pending_count FROM users WHERE account_role='Student' GROUP BY COALESCE(NULLIF(TRIM(university),''),'Not provided') ORDER BY student_count DESC LIMIT 8")->fetchAll();
$teams=$pdo->query('SELECT t.id,t.name,t.category,t.team_status,t.created_at,u.full_name AS owner_name,COUNT(gm.id) AS member_count FROM teams t JOIN users u ON u.id=t.owner_id LEFT JOIN group_members gm ON gm.group_id=t.id GROUP BY t.id,t.name,t.category,t.team_status,t.created_at,u.full_name ORDER BY t.created_at DESC LIMIT 8')->fetchAll();
$projects=$pdo->query('SELECT p.id,p.title,p.category,p.status,p.visibility,p.is_published,p.created_at,u.full_name AS owner_name FROM projects p JOIN users u ON u.id=p.owner_id ORDER BY p.created_at DESC LIMIT 8')->fetchAll();
$tasks=$pdo->query('SELECT t.id,t.title,t.status,t.priority,t.due_date,u.full_name AS assignee_name,p.title AS project_title FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id LEFT JOIN projects p ON p.id=t.project_id ORDER BY t.created_at DESC LIMIT 8')->fetchAll();
$discussions=$pdo->query('SELECT d.id,d.message,d.created_at,u.full_name,COALESCE(p.title,t.name) AS context_title FROM discussions d JOIN users u ON u.id=d.user_id LEFT JOIN projects p ON p.id=d.project_id LEFT JOIN teams t ON t.id=d.group_id ORDER BY d.created_at DESC LIMIT 8')->fetchAll();
$activity=$pdo->query('SELECT a.action,a.details,a.created_at,u.full_name FROM activity_logs a JOIN users u ON u.id=a.user_id ORDER BY a.created_at DESC LIMIT 10')->fetchAll();
require __DIR__.'/includes/admin-analytics.php';
$pageTitle='Admin control center';
require __DIR__.'/includes/layout-header.php';
?>
<div class="app-shell"><?php require __DIR__.'/includes/sidebar.php'; ?><main class="main-shell">
  <?php require __DIR__.'/includes/workspace-topbar.php'; ?>
  <div class="page-content admin-content">
    <div class="welcome-row" id="overview"><div><span class="kicker">Platform overview</span><h1>Admin control center</h1><p>Review applications and monitor real platform activity.</p></div><a class="btn btn-primary" href="#verification"><i class="fa-solid fa-id-card"></i> Review applications <span class="admin-pending-count"><?=$counts['pending']?></span></a></div>
    <?php if($success=flash('success')): ?><div class="alert alert-success"><?=e($success)?></div><?php endif; ?>
    <?php if($error=flash('error')): ?><div class="alert alert-error"><?=e($error)?></div><?php endif; ?>
    <section class="stats-grid admin-stats" aria-label="Live platform metrics">
      <?php foreach($analyticsStatCards as [$label,$key,$icon,$tone]): ?>
        <article><span class="stat-icon <?=e($tone)?>"><i class="fa-solid <?=e($icon)?>" aria-hidden="true"></i></span><div><strong><?=number_format($analyticsStats[$key])?></strong><span><?=e($label)?></span></div></article>
      <?php endforeach; ?>
    </section>
    <section class="admin-section admin-analytics" id="analytics">
      <div class="content-heading"><div><span class="kicker">Reports & analytics</span><h2>Platform health</h2><p>Counts use current database records; charts use the selected date range.</p></div><span class="admin-data-note">No sample data</span></div>
      <form class="analytics-date-filter" method="get" action="admin.php#analytics">
        <label>From month<input type="month" name="from" value="<?=e($analyticsFrom)?>" required></label>
        <label>To month<input type="month" name="to" value="<?=e($analyticsTo)?>" required></label>
        <button class="btn btn-primary" type="submit"><i class="fa-solid fa-filter"></i> Apply range</button>
        <span>Choose up to 24 months · counts remain all-time</span>
      </form>
      <div class="analytics-rate-grid">
        <?php foreach([
          ['Student verification rate','verification','verified_students','registered_students','approved students'],
          ['Project completion rate','project_completion','completed_projects','projects','completed projects'],
          ['Task completion rate','task_completion','completed_tasks','tasks','completed tasks'],
          ['Group formation rate','group_formation','verified_group_members','verified_students','verified students in a group'],
          ['Collaboration acceptance rate','collaboration_acceptance','accepted_collaboration_requests','collaboration_requests','accepted requests']
        ] as [$rateLabel,$rateKey,$numeratorKey,$denominatorKey,$rateDescription]): $rate=$analyticsRates[$rateKey]; ?>
          <article class="analytics-rate-card">
            <div class="analytics-rate-heading"><span><?=e($rateLabel)?></span><strong><?=number_format($rate,1)?>%</strong></div>
            <div class="progress-track" role="progressbar" aria-label="<?=e($rateLabel)?>" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?=e((string)$rate)?>"><span style="width:<?=$rate?>%"></span></div>
            <small><?=number_format($analyticsStats[$numeratorKey])?> <?=e($rateDescription)?> / <?=number_format($analyticsStats[$denominatorKey])?> total</small>
          </article>
        <?php endforeach; ?>
      </div>
      <div class="analytics-highlight-grid">
        <article><span>Registrations this month</span><strong><?=number_format($analyticsStats['registrations_this_month'])?></strong><small>vs. <?=number_format((int)$currentMonthStats['previous_registrations'])?> last month · <?=number_format($analyticsStats['registration_growth'],1)?>% growth</small></article>
        <article><span>Groups created this month</span><strong><?=number_format($analyticsStats['groups_created_this_month'])?></strong><small><?=number_format($analyticsStats['groups_no_activity'])?> groups with no activity in selected range</small></article>
        <article><span>Average group members</span><strong><?=number_format($analyticsStats['average_group_members'],1)?></strong><small><?=number_format($analyticsStats['team_members'])?> team memberships across <?=number_format($analyticsStats['groups_total'])?> groups</small></article>
        <article><span>Pending project requests</span><strong><?=number_format($analyticsStats['pending_project_requests'])?></strong><small><?=number_format($analyticsStats['open_reports'])?> open moderation reports</small></article>
      </div>
      <div class="analytics-chart-grid">
        <article class="analytics-chart-card analytics-chart-wide"><h3>Monthly registrations, projects & groups</h3><?php if(array_sum($analyticsMonthly['registrations'])+array_sum($analyticsMonthly['projects'])+array_sum($analyticsMonthly['groups'])>0): ?><div class="analytics-chart"><canvas id="platform-growth-chart" aria-label="Monthly registrations, project creation, and group creation chart"></canvas></div><?php else: ?><div class="analytics-empty">No registration, project, or group records in this range.</div><?php endif; ?></article>
        <article class="analytics-chart-card"><h3>University-wise student distribution</h3><?php if($analyticsUniversities): ?><div class="analytics-chart"><canvas id="university-chart" aria-label="Students by university chart"></canvas></div><?php else: ?><div class="analytics-empty">No student university records in this range.</div><?php endif; ?></article>
        <article class="analytics-chart-card"><h3>Projects by category</h3><?php if($analyticsProjectCategories): ?><div class="analytics-chart"><canvas id="project-category-chart" aria-label="Projects by category chart"></canvas></div><?php else: ?><div class="analytics-empty">No projects in this range.</div><?php endif; ?></article>
        <article class="analytics-chart-card"><h3>Task completion trend</h3><?php if(array_sum($analyticsMonthly['completed_tasks'])>0): ?><div class="analytics-chart"><canvas id="task-completion-chart" aria-label="Completed tasks by month chart"></canvas></div><?php else: ?><div class="analytics-empty">No completed tasks in this range.</div><?php endif; ?></article>
      </div>
      <div class="analytics-data-grid">
        <article class="analytics-data-card"><h3>Projects by university</h3><?php if($analyticsProjectUniversities): ?><div class="table-wrap"><table><thead><tr><th>University</th><th>Projects</th></tr></thead><tbody><?php foreach($analyticsProjectUniversities as $row): ?><tr><td><?=e($row['label'])?></td><td><?=(int)$row['total']?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="analytics-empty">No project records in this range.</div><?php endif; ?></article>
        <article class="analytics-data-card"><h3>Groups by category</h3><?php if($analyticsGroupCategories): ?><div class="table-wrap"><table><thead><tr><th>Category</th><th>Groups</th></tr></thead><tbody><?php foreach($analyticsGroupCategories as $row): ?><tr><td><?=e($row['label'])?></td><td><?=(int)$row['total']?></td></tr><?php endforeach; ?></tbody></table></div><?php else: ?><div class="analytics-empty">No group records in this range.</div><?php endif; ?></article>
        <article class="analytics-data-card"><h3>Groups with highest activity</h3><?php if($analyticsMostActiveGroups): ?><div class="admin-record-list"><?php foreach($analyticsMostActiveGroups as $group): ?><div class="admin-record-row"><span class="record-icon"><i class="fa-solid fa-users"></i></span><span><strong><?=e($group['name'])?></strong><small>Activity in selected date range</small></span><span class="record-meta"><?=(int)$group['activity_count']?> events</span></div><?php endforeach; ?></div><?php else: ?><div class="analytics-empty">No groups have activity in this range.</div><?php endif; ?></article>
        <article class="analytics-data-card"><h3>Task status & workload</h3><?php foreach(['To Do','In Progress','Review','Completed'] as $taskStatus): $taskTotal=$analyticsTaskStatus[$taskStatus]??0; $taskShare=$analyticsStats['tasks']?(int)round($taskTotal/$analyticsStats['tasks']*100):0; ?><div class="status-metric"><span><?=e($taskStatus)?></span><div class="progress-track"><span style="width:<?=$taskShare?>%"></span></div><strong><?=number_format($taskTotal)?></strong></div><?php endforeach; ?><div class="analytics-overdue"><?=number_format($analyticsStats['overdue_tasks'])?> overdue tasks</div></article>
      </div>
    </section>
    <section class="admin-section" id="reports">
      <div class="content-heading"><div><span class="kicker">Trust & safety</span><h2>Reported content</h2><p>Review reports and hide or restore content when needed.</p></div><span class="admin-section-count"><?=$analyticsStats['open_reports']?> open · <?=$analyticsStats['reported_projects']?> projects · <?=$analyticsStats['reported_groups']?> groups · <?=$analyticsStats['reported_accounts']?> accounts</span></div>
      <div class="report-review-list">
        <?php foreach($analyticsReports as $report): $targetType=(string)$report['target_type']; ?>
          <?php $reportTargetUrl=['Project'=>'project-details.php?id=','Group'=>'group-details.php?id=','Student'=>'profile.php?id=','Account'=>'profile.php?id='][$targetType]??null; ?>
          <article class="report-review-card">
            <div class="report-review-heading"><div><span class="status-tag"><?=e($report['status'])?></span><h3><?=e($targetType)?>: <?php if($reportTargetUrl&&$report['target_name']): ?><a href="<?=e($reportTargetUrl.(int)$report['target_id'])?>"><?=e($report['target_name'])?></a><?php else: ?><?=e($report['target_name']?:'Reported item unavailable')?><?php endif; ?></h3></div><small>Reported by <?=e($report['reporter_name'])?> · <?=date('M j, Y g:i A',strtotime($report['created_at']))?></small></div>
            <p><strong><?=e($report['reason'])?></strong><?php if($report['details']): ?> · <?=e($report['details'])?><?php endif; ?></p>
            <?php
              $moderationChoices=[
                'Project'=>['reviewing'=>'Mark reviewing','resolve'=>'Resolve report','dismiss'=>'Dismiss report','hide_project'=>'Hide project','restore_project'=>'Restore project'],
                'Group'=>['reviewing'=>'Mark reviewing','resolve'=>'Resolve report','dismiss'=>'Dismiss report','suspend_group'=>'Suspend group','restore_group'=>'Restore group'],
                'Student'=>['reviewing'=>'Mark reviewing','resolve'=>'Resolve report','dismiss'=>'Dismiss report','suspend_account'=>'Suspend student account','restore_account'=>'Restore student account'],
                'Account'=>['reviewing'=>'Mark reviewing','resolve'=>'Resolve report','dismiss'=>'Dismiss report','suspend_account'=>'Suspend student account','restore_account'=>'Restore student account']
              ];
              $choices=$moderationChoices[$targetType]??['reviewing'=>'Mark reviewing','resolve'=>'Resolve report','dismiss'=>'Dismiss report'];
            ?>
            <form method="post" class="report-moderation-form">
              <?=csrf_field()?><input type="hidden" name="action" value="moderate_report"><input type="hidden" name="report_id" value="<?=(int)$report['id']?>">
              <label class="visually-hidden" for="report-decision-<?=(int)$report['id']?>">Moderation action</label><select id="report-decision-<?=(int)$report['id']?>" name="moderation_decision"><?php foreach($choices as $choice=>$choiceLabel): ?><option value="<?=e($choice)?>"><?=e($choiceLabel)?></option><?php endforeach; ?></select>
              <button class="btn btn-primary" type="submit" data-confirm="Apply this moderation action?">Apply action</button>
            </form>
          </article>
        <?php endforeach; ?>
        <?php if(!$analyticsReports): ?><div class="empty-state"><i class="fa-solid fa-shield-check"></i><h3>No open reports</h3><p>Reported accounts, projects, and groups will appear here for review.</p></div><?php endif; ?>
      </div>
    </section>
    <section class="admin-section" id="verification">
      <div class="content-heading"><div><span class="kicker">Identity verification</span><h2>Student applications</h2><p>Review the submitted student ID before approving or rejecting an account.</p></div><form class="admin-filter-form" method="get" action="admin.php#verification"><label class="visually-hidden" for="verification-status-filter">Filter applications</label><select id="verification-status-filter" name="verification_status"><?php foreach(['Pending','Approved','Rejected','All'] as $statusFilter): ?><option value="<?=e($statusFilter)?>" <?=$verificationFilter===$statusFilter?'selected':''?>><?=e($statusFilter)?></option><?php endforeach; ?></select><button class="btn btn-soft" type="submit">Filter</button></form></div>
      <div class="verification-list">
      <?php foreach($pending as $student): ?>
        <?php
          $cardExtension=strtolower(pathinfo((string)$student['student_id_card'],PATHINFO_EXTENSION));
          $cardMime=['jpg'=>'image/jpeg','jpeg'=>'image/jpeg','png'=>'image/png','pdf'=>'application/pdf'][$cardExtension]??'';
        ?>
        <article class="verification-card">
          <div class="verification-card-heading">
            <span class="verification-avatar"><i class="fa-solid fa-user-graduate"></i></span>
            <div class="verification-student">
              <span class="kicker"><?=e($student['verification_status'])?> verification</span>
              <h2><?=e($student['full_name'])?></h2>
              <p><?=e($student['email'])?> · Submitted <?=date('M j, Y',strtotime($student['created_at']))?></p>
            </div>
            <span class="status-tag status-<?=strtolower(e($student['verification_status']))?>"><?=e($student['verification_status'])?></span>
          </div>
          <dl class="verification-details">
            <div><dt>Student ID</dt><dd><?=e($student['student_id_number'])?></dd></div>
            <div><dt>University</dt><dd><?=e($student['university'])?></dd></div>
            <div><dt>Department</dt><dd><?=e($student['department'])?></dd></div>
            <div><dt>Degree & semester</dt><dd><?=e($student['degree'])?> · <?=e($student['semester'])?></dd></div>
          </dl>
          <div class="verification-card-footer">
            <div class="verification-file-actions">
              <a class="btn btn-ghost" href="profile.php?id=<?=(int)$student['id']?>"><i class="fa-solid fa-user" aria-hidden="true"></i> View full profile</a>
              <?php if($cardMime): ?>
                <button class="btn btn-soft" type="button" data-preview-id="<?=(int)$student['id']?>" data-preview-mime="<?=e($cardMime)?>" data-preview-name="<?=e($student['full_name'])?>">
                  <i class="fa-solid fa-eye"></i> Preview student ID
                </button>
                <a class="btn btn-ghost" href="admin.php?download=<?=(int)$student['id']?>"><i class="fa-solid fa-download"></i> Download</a>
              <?php else: ?>
                <?php if(!empty($student['student_id_card'])): ?>
                  <span class="alert alert-error">ID card file unavailable or unsupported.</span>
                <?php else: ?>
                  <span class="muted">No student ID card has been uploaded.</span>
                <?php endif; ?>
              <?php endif; ?>
            </div>
            <?php if($student['verification_status']==='Pending'): ?>
              <form method="post" class="verification-actions">
                <?=csrf_field()?><input type="hidden" name="user_id" value="<?=(int)$student['id']?>">
                <label class="review-reason">Rejection reason <small>Required only when rejecting</small><textarea name="verification_reason" maxlength="1000" rows="2" placeholder="Explain what needs correction"></textarea></label>
                <button class="btn btn-primary" name="decision" value="Approved" formnovalidate><i class="fa-solid fa-check"></i> Approve student</button>
                <button class="btn btn-soft" name="decision" value="Rejected"><i class="fa-solid fa-xmark"></i> Reject</button>
              </form>
            <?php else: ?>
              <div class="verification-reviewed"><span><i class="fa-solid fa-clock-rotate-left"></i> <?= $student['verified_at']?date('M j, Y g:i A',strtotime($student['verified_at'])):'Review timestamp unavailable' ?></span><?php if($student['verification_reason']): ?><p><?=e($student['verification_reason'])?></p><?php endif; ?></div>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
      <?php if(!$pending): ?><div class="empty-state"><i class="fa-solid fa-circle-check"></i><h3>All caught up</h3><p>There are no student ID applications waiting for review.</p></div><?php endif; ?>
      </div>
    </section>
    <section class="admin-section" id="registrations">
      <div class="content-heading"><div><span class="kicker">User management</span><h2>Recent registrations</h2></div><span class="admin-section-count"><?=$studentStatusCounts['Approved']?> approved · <?=$studentStatusCounts['Pending']?> pending</span></div>
      <div class="table-wrap"><table><thead><tr><th>Student</th><th>University</th><th>Department</th><th>Status</th><th>Registered</th></tr></thead><tbody>
      <?php foreach($recentRegistrations as $student): $studentPicture=profile_picture_url($student['profile_picture']??null); ?><tr><td><a class="admin-person" href="profile.php?id=<?=(int)$student['id']?>"><span class="avatar"><?php if($studentPicture): ?><img src="<?=e($studentPicture)?>" alt=""><?php else: ?><?=e(strtoupper(substr($student['full_name'],0,2)))?><?php endif; ?></span><span><strong><?=e($student['full_name'])?></strong><small><?=e($student['email'])?></small></span></a></td><td><?=e($student['university']?:'Not provided')?></td><td><?=e($student['department']?:'—')?></td><td><span class="status-tag status-<?=strtolower(e($student['verification_status']))?>"><?=e($student['verification_status'])?></span></td><td><?=date('M j, Y',strtotime($student['created_at']))?></td></tr><?php endforeach; if(!$recentRegistrations): ?><tr><td colspan="5">No student registrations yet.</td></tr><?php endif; ?>
      </tbody></table></div>
    </section>
    <section class="admin-section" id="universities">
      <div class="content-heading"><div><span class="kicker">Community</span><h2>Universities</h2></div><span class="admin-section-count"><?=$counts['universities']?> represented</span></div>
      <div class="table-wrap"><table><thead><tr><th>University</th><th>Students</th><th>Approved</th><th>Pending</th></tr></thead><tbody>
      <?php foreach($universities as $university): ?><tr><td><?=e($university['university'])?></td><td><?=(int)$university['student_count']?></td><td><?=(int)$university['approved_count']?></td><td><?=(int)$university['pending_count']?></td></tr><?php endforeach; if(!$universities): ?><tr><td colspan="4">No university information has been added.</td></tr><?php endif; ?>
      </tbody></table></div>
    </section>
    <section class="admin-section" id="teams">
      <div class="content-heading"><div><span class="kicker">Collaboration</span><h2>Team management</h2></div><a href="groups.php">Open teams <i class="fa-solid fa-arrow-right"></i></a></div>
      <div class="admin-record-list"><?php foreach($teams as $team): ?><a class="admin-record-row" href="group-details.php?id=<?=(int)$team['id']?>"><span class="record-icon"><i class="fa-solid fa-users"></i></span><span><strong><?=e($team['name'])?></strong><small><?=e($team['category']?:'Team')?> · Led by <?=e($team['owner_name'])?> · <?=e($team['team_status'])?></small></span><span class="record-meta"><?=(int)$team['member_count']?> members</span><i class="fa-solid fa-arrow-up-right-from-square"></i></a><?php endforeach; if(!$teams): ?><p class="admin-empty">No teams have been created yet.</p><?php endif; ?></div>
    </section>
    <section class="admin-section" id="projects">
      <div class="content-heading"><div><span class="kicker">Workspaces</span><h2>Project management</h2></div><a href="projects.php">Browse projects <i class="fa-solid fa-arrow-right"></i></a></div>
      <div class="table-wrap"><table><thead><tr><th>Project</th><th>Category</th><th>Status</th><th>Visibility</th><th>Owner</th></tr></thead><tbody>
      <?php foreach($projects as $project): ?><tr><td><a href="project-details.php?id=<?=(int)$project['id']?>"><?=e($project['title'])?></a><small class="table-secondary"><?=date('M j, Y',strtotime($project['created_at']))?></small></td><td><?=e($project['category'])?></td><td><?=e($project['status'])?></td><td><?=empty($project['is_published'])?'Hidden':e($project['visibility'])?></td><td><?=e($project['owner_name'])?></td></tr><?php endforeach; if(!$projects): ?><tr><td colspan="5">No projects have been created yet.</td></tr><?php endif; ?>
      </tbody></table></div>
    </section>
    <section class="admin-section" id="tasks">
      <div class="content-heading"><div><span class="kicker">Delivery</span><h2>Task monitoring</h2></div><a href="tasks.php">Open task board <i class="fa-solid fa-arrow-right"></i></a></div>
      <div class="table-wrap"><table><thead><tr><th>Task</th><th>Project</th><th>Assignee</th><th>Priority</th><th>Status</th><th>Due</th></tr></thead><tbody>
      <?php foreach($tasks as $task): ?><tr><td><?=e($task['title'])?></td><td><?=e($task['project_title']?:'—')?></td><td><?=e($task['assignee_name']?:'Unassigned')?></td><td><?=e($task['priority'])?></td><td><?=e($task['status'])?></td><td><?=$task['due_date']?date('M j, Y',strtotime($task['due_date'])):'—'?></td></tr><?php endforeach; if(!$tasks): ?><tr><td colspan="6">No tasks have been created yet.</td></tr><?php endif; ?>
      </tbody></table></div>
    </section>
    <section class="admin-section" id="discussions">
      <div class="content-heading"><div><span class="kicker">Community conversations</span><h2>Recent discussion activity</h2></div><span class="admin-section-count"><?=$counts['discussions']?> total posts</span></div>
      <div class="admin-record-list"><?php foreach($discussions as $discussion): ?><article class="discussion-record"><span class="avatar"><?=e(strtoupper(substr($discussion['full_name'],0,2)))?></span><div><strong><?=e($discussion['full_name'])?></strong><small><?=e($discussion['context_title']?:'Community discussion')?> · <?=date('M j, Y g:i A',strtotime($discussion['created_at']))?></small><p><?=e(mb_substr($discussion['message'],0,220))?><?=mb_strlen($discussion['message'])>220?'…':''?></p></div></article><?php endforeach; if(!$discussions): ?><p class="admin-empty">No discussion posts have been added.</p><?php endif; ?></div>
    </section>
    <section class="admin-section" id="activity">
      <div class="content-heading"><div><span class="kicker">Audit trail</span><h2>Recent activity logs</h2></div></div>
      <div class="admin-record-list"><?php foreach($activity as $item): ?><article class="activity-item"><span><i class="fa-solid fa-bolt"></i></span><div><strong><?=e($item['action'])?></strong><small><?=e($item['full_name'])?> · <?=date('M j, Y g:i A',strtotime($item['created_at']))?></small><?php if($item['details']): ?><p><?=e($item['details'])?></p><?php endif; ?></div></article><?php endforeach; if(!$activity): ?><p class="admin-empty">No activity has been recorded yet.</p><?php endif; ?></div>
    </section>
  </div>
</main></div>
<div class="modal" id="id-card-modal" aria-hidden="true">
  <div class="modal-backdrop" data-close-id-modal></div>
  <section class="modal-card id-preview-card" role="dialog" aria-modal="true" aria-labelledby="id-preview-title">
    <header class="modal-head"><div><span class="kicker">Identity verification</span><h2 id="id-preview-title">Student ID card</h2></div><button class="icon-btn" type="button" data-close-id-modal aria-label="Close preview"><i class="fa-solid fa-xmark"></i></button></header>
    <div id="id-card-preview-stage" class="id-preview-stage"></div>
    <p class="id-preview-note"><i class="fa-solid fa-lock"></i> This document is visible only to authorized administrators.</p>
  </section>
</div>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" defer></script>
<script>
  window.addEventListener('load',()=>{
    if(typeof Chart==='undefined')return;
    const palette=['#e86543','#7960d8','#2b9b7a','#d98a50','#536fe0','#ce5d84','#43a7a1','#9a7a55','#8292ad','#ba8c35'];
    const rangeLabels=<?=json_encode($analyticsMonthlyLabels,JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>;
    const createChart=(id,type,labels,datasets,options={})=>{
      const element=document.getElementById(id);
      if(!element)return;
      new Chart(element,{type,data:{labels,datasets},options:{responsive:true,maintainAspectRatio:false,plugins:{legend:{display:true,labels:{color:'#a09d99',usePointStyle:true,boxWidth:8}}},scales:type==='doughnut'?{}:{x:{ticks:{color:'#a09d99'},grid:{color:'rgba(150,150,150,.12)'}},y:{beginAtZero:true,ticks:{color:'#a09d99',precision:0},grid:{color:'rgba(150,150,150,.12)'}}},...options}});
    };
    createChart('platform-growth-chart','line',rangeLabels,[
      {label:'Registrations',data:<?=json_encode($analyticsMonthly['registrations'])?>,borderColor:palette[0],backgroundColor:'rgba(232,101,67,.12)',fill:true,tension:.35},
      {label:'Projects',data:<?=json_encode($analyticsMonthly['projects'])?>,borderColor:palette[1],backgroundColor:'rgba(121,96,216,.08)',fill:false,tension:.35},
      {label:'Groups',data:<?=json_encode($analyticsMonthly['groups'])?>,borderColor:palette[2],backgroundColor:'rgba(43,155,122,.08)',fill:false,tension:.35}
    ]);
    createChart('university-chart','bar',<?=json_encode(array_column($analyticsUniversities,'label'),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>,[
      {label:'Students',data:<?=json_encode(array_map('intval',array_column($analyticsUniversities,'total')))?>,backgroundColor:palette,borderRadius:6}
    ],{indexAxis:'y',plugins:{legend:{display:false}}});
    createChart('project-category-chart','doughnut',<?=json_encode(array_column($analyticsProjectCategories,'label'),JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)?>,[
      {label:'Projects',data:<?=json_encode(array_map('intval',array_column($analyticsProjectCategories,'total')))?>,backgroundColor:palette,borderWidth:0}
    ],{plugins:{legend:{position:'bottom',labels:{color:'#a09d99',usePointStyle:true,boxWidth:8}}}});
    createChart('task-completion-chart','line',rangeLabels,[
      {label:'Completed tasks',data:<?=json_encode($analyticsMonthly['completed_tasks'])?>,borderColor:palette[2],backgroundColor:'rgba(43,155,122,.12)',fill:true,tension:.35}
    ],{plugins:{legend:{display:false}}});
  });
</script>
<?php require __DIR__.'/includes/layout-footer.php'; ?>
