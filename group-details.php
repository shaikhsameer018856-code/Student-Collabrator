<?php
require_once __DIR__.'/includes/bootstrap.php';
require_login();
$id=(int)($_GET['id']??0);
$groupQuery=$pdo->prepare('SELECT t.*,u.full_name AS owner_name FROM teams t JOIN users u ON u.id=t.owner_id WHERE t.id=?');
$groupQuery->execute([$id]);
$group=$groupQuery->fetch();
if(!$group)redirect('groups.php');

$userId=(int)$_SESSION['user_id'];
$memberQuery=$pdo->prepare('SELECT role FROM group_members WHERE group_id=? AND user_id=?');
$memberQuery->execute([$id,$userId]);
$memberRole=$memberQuery->fetchColumn();
$isMember=$memberRole!==false;
$isOwner=(int)$group['owner_id']===$userId;
$isManager=$isOwner||$memberRole==='Admin';
$isAdmin=($_SESSION['account_role']??'')==='Admin';

$pendingRequestQuery=$pdo->prepare("SELECT id,status FROM team_join_requests WHERE team_id=? AND user_id=? ORDER BY created_at DESC LIMIT 1");
$pendingRequestQuery->execute([$id,$userId]);
$myJoinRequest=$pendingRequestQuery->fetch();
$invitationQuery=$pdo->prepare("SELECT gi.id,gi.created_at,u.full_name AS inviter_name FROM group_invitations gi JOIN users u ON u.id=gi.inviter_id WHERE gi.group_id=? AND gi.invitee_id=? AND gi.status='Pending' LIMIT 1");
$invitationQuery->execute([$id,$userId]);
$myInvitation=$invitationQuery->fetch();
if(($group['team_status']!=='Active'||($group['visibility']??'Public')!=='Public')&&!$isMember&&!$isAdmin&&!$myInvitation&&!($myJoinRequest&&$myJoinRequest['status']==='Pending'))redirect('groups.php');

$memberCountQuery=$pdo->prepare('SELECT COUNT(*) FROM group_members WHERE group_id=?');
$memberCountQuery->execute([$id]);
$memberCount=(int)$memberCountQuery->fetchColumn();
$maxGroupMembers=max(2,(int)app_setting($pdo,'group_max_members','12'));
$membersQuery=$pdo->prepare('SELECT u.id,u.full_name,u.university,u.profile_picture,gm.role FROM group_members gm JOIN users u ON u.id=gm.user_id WHERE gm.group_id=? ORDER BY FIELD(gm.role,\'Owner\',\'Admin\',\'Member\'),u.full_name');
$membersQuery->execute([$id]);
$members=$membersQuery->fetchAll();
$joinRequests=[];
$inviteCandidates=[];
if($isManager){
    $joinRequestsQuery=$pdo->prepare("SELECT r.id,r.message,r.created_at,u.id AS user_id,u.full_name,u.university FROM team_join_requests r JOIN users u ON u.id=r.user_id WHERE r.team_id=? AND r.status='Pending' ORDER BY r.created_at ASC");
    $joinRequestsQuery->execute([$id]);
    $joinRequests=$joinRequestsQuery->fetchAll();
    if($group['team_status']==='Active'&&$memberCount<$maxGroupMembers){
        $inviteCandidatesQuery=$pdo->prepare("SELECT id,full_name,university FROM users WHERE account_role='Student' AND verification_status='Approved' AND is_suspended=0 AND id<>? AND NOT EXISTS (SELECT 1 FROM group_members WHERE group_id=? AND user_id=users.id) AND NOT EXISTS (SELECT 1 FROM group_invitations WHERE group_id=? AND invitee_id=users.id AND status='Pending') ORDER BY full_name");
        $inviteCandidatesQuery->execute([$userId,$id,$id]);
        $inviteCandidates=$inviteCandidatesQuery->fetchAll();
    }
}
$tasks=$projects=$discussions=$activities=[];
if($isMember||$isAdmin){
    $tasksQuery=$pdo->prepare('SELECT t.*,u.full_name AS assignee_name FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id WHERE t.group_id=? ORDER BY t.created_at DESC');
    $tasksQuery->execute([$id]);
    $tasks=$tasksQuery->fetchAll();
    $projectsQuery=$pdo->prepare('SELECT id,title,category,status,created_at FROM projects WHERE team_id=? ORDER BY created_at DESC');
    $projectsQuery->execute([$id]);
    $projects=$projectsQuery->fetchAll();
    $discussionQuery=$pdo->prepare('SELECT d.message,d.created_at,u.full_name FROM discussions d JOIN users u ON u.id=d.user_id WHERE d.group_id=? ORDER BY d.created_at DESC LIMIT 30');
    $discussionQuery->execute([$id]);
    $discussions=$discussionQuery->fetchAll();
    $activityQuery=$pdo->prepare("
        SELECT action,details,created_at FROM activity_logs WHERE entity_type='group' AND entity_id=?
        UNION ALL
        SELECT a.action,a.details,a.created_at FROM activity_logs a JOIN tasks t ON t.id=a.entity_id WHERE a.entity_type='task' AND t.group_id=?
        ORDER BY created_at DESC LIMIT 20
    ");
    $activityQuery->execute([$id,$id]);
    $activities=$activityQuery->fetchAll();
}
$pageTitle=$group['name'];
require __DIR__.'/includes/layout-header.php';
?>
<div class="app-shell">
  <?php require __DIR__.'/includes/sidebar.php'; ?>
  <main class="main-shell">
    <?php require __DIR__.'/includes/workspace-topbar.php'; ?>
    <div class="page-content">
      <?php if($notice=flash('success')): ?><div class="alert alert-success"><?=e($notice)?></div><?php endif; ?>
      <?php if($notice=flash('error')): ?><div class="alert alert-error" role="alert"><?=e($notice)?></div><?php endif; ?>
      <div class="detail-hero">
        <div><a class="back-link" href="groups.php"><i class="fa-solid fa-arrow-left"></i> Groups</a><span class="tag"><?=e($group['team_status'])?></span><span class="tag"><?=e($group['visibility']??'Public')?></span><h1><?=e($group['name'])?></h1><p><?=e($group['description']??'A student collaboration team.')?></p><small>Led by <?=e($group['owner_name'])?> · <?=count($members)?> / <?=$maxGroupMembers?> members</small></div>
        <?php if($isMember&&$memberRole!=='Owner'): ?><form method="post" action="actions/group-actions.php"><?=csrf_field()?><input type="hidden" name="action" value="leave_group"><input type="hidden" name="group_id" value="<?=$id?>"><button class="btn btn-soft" type="submit" data-confirm="Leave this group?">Leave group</button></form><?php endif; ?>
        <?php if(!$isMember&&!$isAdmin&&$group['team_status']==='Active'&&($group['visibility']??'Public')==='Public'&&!$myInvitation): ?>
          <?php if($myJoinRequest&&$myJoinRequest['status']==='Pending'): ?><span class="btn btn-soft" aria-disabled="true">Request pending</span><?php else: ?><form method="post" action="actions/group-actions.php"><?=csrf_field()?><input type="hidden" name="action" value="join_request"><input type="hidden" name="group_id" value="<?=$id?>"><label class="visually-hidden" for="group-join-message">Optional join request message</label><input id="group-join-message" name="message" maxlength="1000" placeholder="Add a short message"><button class="btn btn-primary" type="submit">Request to join</button></form><?php endif; ?>
        <?php endif; ?>
      </div>
      <?php if($myInvitation): ?><section class="detail-card group-invitation-card"><div><span class="kicker">Team invitation</span><h2><?=e($myInvitation['inviter_name'])?> invited you to join this group</h2><small><?=date('M j, Y',strtotime($myInvitation['created_at']))?></small><?php if($group['team_status']!=='Active'): ?><small>This group is suspended. You can decline this invitation, but cannot join it.</small><?php endif; ?></div><div class="request-review-actions"><?php foreach(['Accepted'=>'Accept','Rejected'=>'Decline'] as $decision=>$label): ?><form method="post" action="actions/group-actions.php"><?=csrf_field()?><input type="hidden" name="action" value="respond_invitation"><input type="hidden" name="group_id" value="<?=$id?>"><input type="hidden" name="invitation_id" value="<?=(int)$myInvitation['id']?>"><button class="btn <?=$decision==='Accepted'?'btn-primary':'btn-soft'?>" name="decision" value="<?=e($decision)?>" <?=($decision==='Accepted'&&$group['team_status']!=='Active')?'disabled':''?>><?=$label?></button></form><?php endforeach; ?></div></section><?php endif; ?>
      <?php if(!$isOwner): ?><details class="report-content-control"><summary><i class="fa-solid fa-flag"></i> Report this group</summary><form method="post" action="actions/report-actions.php"><?=csrf_field()?><input type="hidden" name="target_type" value="Group"><input type="hidden" name="target_id" value="<?=$id?>"><label>Reason<select name="reason" required><option value="">Select a reason</option><option>Spam</option><option>Harassment</option><option>Inappropriate content</option><option>Fraud or impersonation</option><option>Other</option></select></label><label>Additional details<textarea name="details" maxlength="1000" rows="3"></textarea></label><button class="btn btn-soft" type="submit">Submit report</button></form></details><?php endif; ?>
      <div class="detail-grid">
        <section>
          <?php if(!$isMember&&!$isAdmin): ?><div class="detail-card"><span class="kicker">Member workspace</span><h2>Join to unlock this team's workspace</h2><p class="muted">Team projects, tasks, discussions and activity are visible to group members only.</p></div><?php else: ?>
          <div class="detail-card">
            <div class="content-heading"><div><span class="kicker">Team workspace</span><h2>Projects</h2></div><?php if($isMember&&$group['team_status']==='Active'): ?><a class="btn btn-primary" href="create-project.php?group_id=<?=$id?>"><i class="fa-solid fa-plus"></i> Create team project</a><?php endif; ?></div>
            <div class="project-list"><?php foreach($projects as $project): ?><a class="project-row" href="project-details.php?id=<?=(int)$project['id']?>"><div class="project-logo"><i class="fa-solid fa-folder-open"></i></div><div><h3><?=e($project['title'])?></h3><p><?=e($project['category'])?> · <?=e($project['status'])?></p></div></a><?php endforeach; if(!$projects): ?><p class="muted">No projects are linked to this team yet.</p><?php endif; ?></div>
          </div>
          <div class="detail-card">
            <div class="content-heading"><div><span class="kicker">Delivery</span><h2>Team tasks</h2></div><?php if($isMember): ?><a class="btn btn-soft" href="tasks.php?group_id=<?=$id?>">Open Kanban</a><?php endif; ?></div>
            <div class="project-list"><?php foreach(array_slice($tasks,0,8) as $task): ?><article class="project-row"><div class="project-logo"><i class="fa-solid fa-list-check"></i></div><div><h3><?=e($task['title'])?></h3><p><?=e($task['status'])?> · <?=e($task['priority'])?> priority · <?=e($task['assignee_name']?:'Unassigned')?></p></div></article><?php endforeach; if(!$tasks): ?><p class="muted">No group tasks yet.</p><?php endif; ?></div>
          </div>
          <div class="detail-card">
            <div class="content-heading"><div><span class="kicker">Team activity</span><h2>Discussion</h2></div></div>
            <?php if($isMember&&$group['team_status']==='Active'): ?><form class="reply-form" method="post" action="actions/group-actions.php"><?=csrf_field()?><input type="hidden" name="action" value="discussion"><input type="hidden" name="group_id" value="<?=$id?>"><input name="message" maxlength="2000" placeholder="Share an update with your team" required><button class="btn btn-primary">Post</button></form><?php endif; ?>
            <?php foreach($discussions as $discussion): ?><article class="discussion-item"><div class="avatar small"><?=e(strtoupper(substr($discussion['full_name'],0,2)))?></div><div><strong><?=e($discussion['full_name'])?></strong><small><?=date('M j, Y g:i A',strtotime($discussion['created_at']))?></small><p><?=nl2br(e($discussion['message']))?></p></div></article><?php endforeach; if(!$discussions): ?><p class="muted">No team updates yet.</p><?php endif; ?>
          </div>
          <div class="detail-card">
            <div class="content-heading"><div><span class="kicker">Audit trail</span><h2>Team activity timeline</h2></div></div>
            <?php foreach($activities as $activity): ?><article class="activity-item"><span><i class="fa-solid fa-bolt"></i></span><div><strong><?=e($activity['action'])?></strong><small><?=date('M j, Y g:i A',strtotime($activity['created_at']))?></small><?php if($activity['details']): ?><p><?=e($activity['details'])?></p><?php endif; ?></div></article><?php endforeach; if(!$activities): ?><p class="muted">Team activity will appear here as members collaborate.</p><?php endif; ?>
          </div>
          <?php endif; ?>
        </section>
        <aside>
          <div class="detail-card">
            <div class="content-heading"><h2>Members</h2><span class="tag"><?=count($members)?></span></div>
            <?php foreach($members as $teamMember): ?><div class="member-row"><div class="avatar small"><?=e(strtoupper(substr($teamMember['full_name'],0,2)))?></div><div><strong><?=e($teamMember['full_name'])?></strong><small><?=e($teamMember['role'])?><?= $teamMember['university']?' · '.e($teamMember['university']):'' ?></small></div>
              <?php if($isOwner&&(int)$teamMember['id']!==$userId): ?><form method="post" action="actions/group-actions.php"><?=csrf_field()?><input type="hidden" name="action" value="assign_leader"><input type="hidden" name="group_id" value="<?=$id?>"><input type="hidden" name="leader_id" value="<?=(int)$teamMember['id']?>"><button class="icon-btn" type="submit" aria-label="Assign <?=e($teamMember['full_name'])?> as team leader" title="Assign team leader"><i class="fa-solid fa-crown"></i></button></form><?php endif; ?>
              <?php if($isManager&&(int)$teamMember['id']!==$group['owner_id']&&($isOwner||$teamMember['role']==='Member')): ?><form method="post" action="actions/group-actions.php"><?=csrf_field()?><input type="hidden" name="action" value="remove_member"><input type="hidden" name="group_id" value="<?=$id?>"><input type="hidden" name="member_id" value="<?=(int)$teamMember['id']?>"><button class="icon-btn" type="submit" data-confirm="Remove this member from the group?" aria-label="Remove <?=e($teamMember['full_name'])?>" title="Remove member"><i class="fa-solid fa-user-minus"></i></button></form><?php endif; ?>
            </div><?php endforeach; ?>
            <?php if($isOwner&&count($members)>1): ?><p class="muted">Use the crown control to transfer team leadership. Your account becomes a group admin.</p><?php endif; ?>
          </div>
          <?php if($isManager): ?>
            <div class="detail-card"><div class="content-heading"><h2>Join requests</h2><span class="tag"><?=count($joinRequests)?></span></div>
              <?php foreach($joinRequests as $joinRequest): ?><article class="project-row"><div><strong><?=e($joinRequest['full_name'])?></strong><small><?=e($joinRequest['university']?:'Student')?> · <?=date('M j, Y',strtotime($joinRequest['created_at']))?></small><?php if($joinRequest['message']): ?><p><?=e($joinRequest['message'])?></p><?php endif; ?></div><div class="request-review-actions"><?php foreach(['Accepted'=>'Accept','Rejected'=>'Decline'] as $decision=>$label): ?><form method="post" action="actions/group-actions.php"><?=csrf_field()?><input type="hidden" name="action" value="review_join_request"><input type="hidden" name="group_id" value="<?=$id?>"><input type="hidden" name="request_id" value="<?=(int)$joinRequest['id']?>"><button class="btn <?=$decision==='Accepted'?'btn-primary':'btn-soft'?>" name="decision" value="<?=e($decision)?>"><?=$label?></button></form><?php endforeach; ?></div></article><?php endforeach; if(!$joinRequests): ?><p class="muted">No pending join requests.</p><?php endif; ?>
            </div>
            <?php if($group['team_status']==='Active'): ?><div class="detail-card"><h2>Invite a student</h2><?php if($memberCount>=$maxGroupMembers): ?><p class="muted">This group has reached its configured member limit.</p><?php else: ?><form class="form-grid" method="post" action="actions/group-actions.php"><?=csrf_field()?><input type="hidden" name="action" value="invite_member"><input type="hidden" name="group_id" value="<?=$id?>"><label class="span-2">Verified student<select name="invitee_id" required><option value="">Select a student</option><?php foreach($inviteCandidates as $candidate): ?><option value="<?=(int)$candidate['id']?>"><?=e($candidate['full_name'])?><?= $candidate['university']?' · '.e($candidate['university']):'' ?></option><?php endforeach; ?></select></label><button class="btn btn-primary span-2" type="submit" <?=$inviteCandidates?'':'disabled'?>>Send invitation</button></form><?php if(!$inviteCandidates): ?><p class="muted">No eligible students to invite right now.</p><?php endif; ?><?php endif; ?></div><?php endif; ?>
          <?php endif; ?>
        </aside>
      </div>
    </div>
  </main>
</div>
<?php require __DIR__.'/includes/layout-footer.php'; ?>
