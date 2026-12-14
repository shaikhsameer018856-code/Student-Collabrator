<?php
require_once __DIR__.'/includes/bootstrap.php';
require_login();
if ($_SESSION['account_role']==='Admin') redirect('admin.php');
enforce_role('Student');
$userId=(int)$_SESSION['user_id'];
$user=$pdo->prepare('SELECT * FROM users WHERE id=?'); $user->execute([$userId]); $user=$user->fetch();
$active=$pdo->prepare("SELECT COUNT(*) FROM project_members pm JOIN projects p ON p.id=pm.project_id WHERE pm.user_id=? AND p.status NOT IN ('Completed','On Hold') AND p.is_published=1"); $active->execute([$userId]); $activeCount=(int)$active->fetchColumn();
$todo=$pdo->prepare("SELECT COUNT(*) FROM tasks WHERE assignee_id=? AND status!='Completed'"); $todo->execute([$userId]); $todoCount=(int)$todo->fetchColumn();
$done=$pdo->prepare("SELECT COUNT(*) FROM tasks WHERE assignee_id=? AND status='Completed'"); $done->execute([$userId]); $doneCount=(int)$done->fetchColumn();
$taskTotal=$todoCount+$doneCount;
$openTaskPercent=$taskTotal?(int)round($todoCount/$taskTotal*100):0;
$completedTaskPercent=$taskTotal?100-$openTaskPercent:0;
$groupCountQuery=$pdo->prepare('SELECT COUNT(*) FROM group_members WHERE user_id=?'); $groupCountQuery->execute([$userId]); $groupCount=(int)$groupCountQuery->fetchColumn();
$myTeamsQuery=$pdo->prepare('SELECT t.id,t.name,t.category,gm.role,COUNT(all_members.id) AS member_count FROM group_members gm JOIN teams t ON t.id=gm.group_id LEFT JOIN group_members all_members ON all_members.group_id=t.id WHERE gm.user_id=? GROUP BY t.id,t.name,t.category,gm.role ORDER BY t.updated_at DESC LIMIT 4'); $myTeamsQuery->execute([$userId]); $myTeams=$myTeamsQuery->fetchAll();
$deadlines=$pdo->prepare("SELECT t.id,t.title,t.due_date,p.title AS project_title FROM tasks t LEFT JOIN projects p ON p.id=t.project_id WHERE t.assignee_id=? AND t.status!='Completed' AND t.due_date IS NOT NULL AND t.due_date>=CURDATE() AND (p.id IS NULL OR p.is_published=1) ORDER BY t.due_date ASC LIMIT 5"); $deadlines->execute([$userId]); $deadlines=$deadlines->fetchAll();
$unreadQuery=$pdo->prepare("SELECT COUNT(*) FROM notifications WHERE user_id=? AND is_read=0"); $unreadQuery->execute([$userId]); $unreadCount=(int)$unreadQuery->fetchColumn();
$projectsQuery=$pdo->prepare("SELECT p.id,p.title,p.description,p.category,p.skills_required,p.team_size,u.full_name FROM projects p JOIN users u ON u.id=p.owner_id WHERE p.visibility='Public' AND p.is_published=1 AND p.owner_id<>? AND NOT EXISTS (SELECT 1 FROM project_members pm WHERE pm.project_id=p.id AND pm.user_id=?) ORDER BY p.created_at DESC LIMIT 4"); $projectsQuery->execute([$userId,$userId]); $projects=$projectsQuery->fetchAll();
$activities=$pdo->prepare('SELECT * FROM activity_logs WHERE user_id=? ORDER BY created_at DESC LIMIT 5'); $activities->execute([$userId]); $activities=$activities->fetchAll();
$teammatesQuery=$pdo->prepare("SELECT id,full_name,university,department,skills,profile_picture FROM users WHERE id<>? AND account_role='Student' AND verification_status='Approved' ORDER BY (university=?) DESC,created_at DESC LIMIT 4"); $teammatesQuery->execute([$userId,$user['university']??'']); $teammates=$teammatesQuery->fetchAll();
$profileFields=['full_name','university','department','degree','semester','skills','bio','interests','profile_picture'];
$profileFilled=count(array_filter($profileFields,static fn($field)=>!empty(trim((string)($user[$field]??'')))));
$profileCompletion=(int)round($profileFilled/count($profileFields)*100);
$pageTitle='Dashboard'; require __DIR__.'/includes/layout-header.php';
?>
<div class="app-shell"><?php require __DIR__.'/includes/sidebar.php'; ?><main class="main-shell"><?php require __DIR__.'/includes/workspace-topbar.php'; ?>
<div class="page-content">
  <div class="welcome-row">
    <div><span class="kicker">Your workspace</span><h1>Good <?=date('H')<12?'morning':(date('H')<18?'afternoon':'evening')?>, <?=e(explode(' ', $user['full_name'])[0])?></h1><p>Pick up where you left off and keep your ideas moving.</p></div>
    <div><a class="btn btn-secondary" href="create-project.php"><i class="fa-solid fa-plus"></i> New project</a><a class="btn btn-primary" href="groups.php"><i class="fa-solid fa-users"></i> Create team</a></div>
  </div>
  <?php if($success=flash('success')): ?><div class="alert alert-success"><?=e($success)?></div><?php endif; ?>
  <section class="profile-completion-card">
    <div class="profile-completion-copy"><span class="completion-icon"><i class="fa-solid fa-sparkles"></i></span><div><strong>Complete your profile</strong><p>A few details help teammates discover your skills and interests.</p></div></div>
    <div class="profile-completion-progress"><strong><?=$profileCompletion?>%</strong><div class="progress-track"><span style="width:<?=$profileCompletion?>%"></span></div><a href="profile.php">Update profile <i class="fa-solid fa-arrow-right"></i></a></div>
  </section>
  <section class="stats-grid">
    <article><span class="stat-icon blue"><i class="fa-solid fa-folder"></i></span><div><strong><?=$activeCount?></strong><span>Active projects</span></div></article>
    <article><span class="stat-icon violet"><i class="fa-solid fa-users"></i></span><div><strong><?=$groupCount?></strong><span>My teams</span></div></article>
    <article><span class="stat-icon orange"><i class="fa-solid fa-clock"></i></span><div><strong><?=$todoCount?></strong><span>Pending tasks</span></div></article>
    <article><span class="stat-icon green"><i class="fa-solid fa-circle-check"></i></span><div><strong><?=$doneCount?></strong><span>Completed tasks</span></div></article>
  </section>
  <section class="task-health-panel dashboard-panel" aria-label="Task portfolio overview">
    <div class="content-heading">
      <div><span class="kicker">Your momentum</span><h2>Task portfolio</h2><p>Live status of tasks assigned to you.</p></div>
      <a href="tasks.php">Open task board <i class="fa-solid fa-arrow-right"></i></a>
    </div>
    <div class="task-health-grid">
      <div class="task-health-total"><span>Assigned tasks</span><strong><?=$taskTotal?></strong><small>Across your current workspace</small></div>
      <div class="task-health-breakdown">
        <div class="task-health-row"><div><span class="task-health-label"><i class="task-health-dot open"></i>Open</span><strong><?=$todoCount?></strong></div><div class="progress-track" role="progressbar" aria-label="Open tasks" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?=$openTaskPercent?>"><span style="width:<?=$openTaskPercent?>%"></span></div></div>
        <div class="task-health-row"><div><span class="task-health-label"><i class="task-health-dot completed"></i>Completed</span><strong><?=$doneCount?></strong></div><div class="progress-track" role="progressbar" aria-label="Completed tasks" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?=$completedTaskPercent?>"><span style="width:<?=$completedTaskPercent?>%"></span></div></div>
      </div>
    </div>
  </section>
  <section class="dashboard-grid">
    <div class="dashboard-primary">
      <section class="dashboard-panel">
        <div class="content-heading"><div><span class="kicker">For you</span><h2>Projects to explore</h2></div><a href="projects.php">Browse projects <i class="fa-solid fa-arrow-right"></i></a></div>
        <div class="project-list">
          <?php foreach($projects as $project): ?>
            <article class="project-row"><div class="project-logo"><?=e(strtoupper(substr($project['title'],0,2)))?></div><div class="project-row-copy"><h3><?=e($project['title'])?></h3><p><?=e(mb_substr($project['description'],0,100))?><?=mb_strlen($project['description'])>100?'…':''?></p><span class="tag"><?=e($project['category'])?></span></div><a class="icon-btn" href="project-details.php?id=<?=(int)$project['id']?>" aria-label="View <?=e($project['title'])?>"><i class="fa-solid fa-arrow-right"></i></a></article>
          <?php endforeach; if(!$projects): ?><div class="empty-state"><i class="fa-solid fa-folder-open"></i><h3>No new projects to recommend</h3><p>Explore all public projects to find your next collaboration.</p><a class="btn btn-secondary" href="projects.php">Explore projects</a></div><?php endif; ?>
        </div>
      </section>
      <section class="deadlines-card"><div class="content-heading"><div><span class="kicker">Stay on track</span><h2>Upcoming deadlines</h2></div><a href="tasks.php">All tasks <i class="fa-solid fa-arrow-right"></i></a></div>
        <?php foreach($deadlines as $deadline): ?><a class="deadline-row" href="tasks.php"><span class="deadline-date"><?=date('M j',strtotime($deadline['due_date']))?></span><span class="deadline-info"><strong><?=e($deadline['title'])?></strong><small><?=e($deadline['project_title']?:'Personal task')?></small></span><i class="fa-solid fa-chevron-right"></i></a><?php endforeach; if(!$deadlines): ?><p class="muted deadline-empty">No upcoming deadlines. You’re all caught up.</p><?php endif; ?>
      </section>
      <section class="dashboard-panel teams-panel">
        <div class="content-heading"><div><span class="kicker">Together</span><h2>My teams</h2></div><a href="groups.php">All teams <i class="fa-solid fa-arrow-right"></i></a></div>
        <?php if($myTeams): ?><div class="team-shortcuts"><?php foreach($myTeams as $team): ?><a class="team-shortcut" href="group-details.php?id=<?=(int)$team['id']?>"><span class="team-shortcut-icon"><i class="fa-solid fa-users"></i></span><span><strong><?=e($team['name'])?></strong><small><?=e($team['category']?:'Collaboration')?> · <?= (int)$team['member_count']?> members</small></span><i class="fa-solid fa-chevron-right"></i></a><?php endforeach; ?></div><?php else: ?><div class="inline-empty"><p>You haven’t joined a team yet.</p><a href="groups.php">Find or create a team <i class="fa-solid fa-arrow-right"></i></a></div><?php endif; ?>
      </section>
    </div>
    <aside class="dashboard-aside">
      <section class="activity-card"><div class="content-heading"><div><span class="kicker">Updates</span><h2>Recent activity</h2></div></div><?php foreach($activities as $activity): ?><div class="activity-item"><span><i class="fa-solid fa-bolt"></i></span><div><strong><?=e($activity['action'])?></strong><small><?=date('M j, g:i A',strtotime($activity['created_at']))?></small></div></div><?php endforeach; if(!$activities): ?><p class="muted">Your recent work will appear here.</p><?php endif; ?></section>
      <section class="suggested-panel"><div class="content-heading"><div><span class="kicker">Meet your peers</span><h2>Suggested teammates</h2></div><a href="explore.php">Discover <i class="fa-solid fa-arrow-right"></i></a></div>
        <?php foreach($teammates as $teammate): $teammatePicture=profile_picture_url($teammate['profile_picture']??null); ?><a class="teammate-row" href="profile.php?id=<?=(int)$teammate['id']?>"><span class="avatar"><?php if($teammatePicture): ?><img src="<?=e($teammatePicture)?>" alt=""><?php else: ?><?=e(strtoupper(substr($teammate['full_name'],0,2)))?><?php endif; ?></span><span><strong><?=e($teammate['full_name'])?></strong><small><?=e($teammate['department']?:$teammate['university']?:'Student')?></small></span><i class="fa-solid fa-arrow-up-right-from-square"></i></a><?php endforeach; if(!$teammates): ?><p class="muted">There are no other verified student profiles yet.</p><?php endif; ?>
      </section>
    </aside>
  </section>
</div></main></div>
<?php require __DIR__.'/includes/layout-footer.php'; ?>
