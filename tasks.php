<?php
require_once __DIR__.'/includes/bootstrap.php';require_login();
$userId=(int)$_SESSION['user_id'];$error='';
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$title=trim($_POST['title']??'');
 if(strlen($title)<3)$error='Task title is required.';
 else{
  $projectId=!empty($_POST['project_id'])?(int)$_POST['project_id']:null;
  $groupId=!empty($_POST['group_id'])?(int)$_POST['group_id']:null;
  $assigneeId=!empty($_POST['assignee_id'])?(int)$_POST['assignee_id']:null;
  $dueDate=!empty($_POST['due_date'])?(string)$_POST['due_date']:null;
  $priority=(string)($_POST['priority']??'Medium');
  $status=(string)($_POST['status']??'To Do');
  $groupActiveForWrite=true;
  if($groupId){
   $groupWriteQuery=$pdo->prepare("SELECT 1 FROM teams WHERE id=? AND team_status='Active'");
   $groupWriteQuery->execute([$groupId]);
   $groupActiveForWrite=(bool)$groupWriteQuery->fetchColumn();
  }
  if(!in_array($priority,['Low','Medium','High','Urgent'],true)||!in_array($status,['To Do','In Progress','Review','Completed'],true)){
   $error='Choose a valid task priority and status.';
  }elseif($groupId&&!is_group_member($pdo,$groupId,$userId)){
   $error='Only group members can create tasks for this group.';
  }elseif($groupId&&!$groupActiveForWrite){
   $error='Tasks cannot be created in a suspended group.';
  }elseif($projectId&&!is_project_member($pdo,$projectId,$userId)){
   $error='Only project members can create tasks for this project.';
  }elseif($assigneeId&&$groupId&&!is_group_member($pdo,$groupId,$assigneeId)){
   $error='Choose an assignee who belongs to this group.';
  }elseif($assigneeId&&$projectId&&!is_project_member($pdo,$projectId,$assigneeId)){
   $error='Choose an assignee who belongs to this project.';
  }else{
   $completedAt=$status==='Completed'?date('Y-m-d H:i:s'):null;
   $s=$pdo->prepare('INSERT INTO tasks (project_id,group_id,creator_id,assignee_id,title,description,priority,status,due_date,completed_at) VALUES (?,?,?,?,?,?,?,?,?,?)');
   $s->execute([$projectId,$groupId,$userId,$assigneeId,$title,trim($_POST['description']??''),$priority,$status,$dueDate,$completedAt]);
   $tid=(int)$pdo->lastInsertId();
   if($assigneeId)notify_user($pdo,$assigneeId,'task','Task assigned','You have been assigned: '.$title,'tasks.php');
   log_activity($pdo,$userId,'Created task','task',$tid,$title);
   if($status==='Completed')log_activity($pdo,$userId,'Completed task','task',$tid,$title);
   flash('success','Task created.');
   redirect('tasks.php'.($groupId?'?group_id='.$groupId:''));
  }
 }
}
$gid=(int)($_GET['group_id']??0);$groupActive=true;if($gid){$groupStatusQuery=$pdo->prepare("SELECT team_status FROM teams WHERE id=?");$groupStatusQuery->execute([$gid]);$groupActive=$groupStatusQuery->fetchColumn()==='Active';}$params=[$userId];$sql='SELECT t.*,u.full_name assignee FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id WHERE t.assignee_id=?';
if($gid&&!is_group_member($pdo,$gid,$userId)&&($_SESSION['account_role']??'')!=='Admin'){http_response_code(403);exit('Group membership required to view these tasks.');}
if($gid){$sql='SELECT t.*,u.full_name assignee FROM tasks t LEFT JOIN users u ON u.id=t.assignee_id WHERE t.group_id=?';$params=[$gid];}
$sql.=' ORDER BY t.created_at DESC';$s=$pdo->prepare($sql);$s->execute($params);$tasks=$s->fetchAll();
$users=$pdo->query("SELECT id,full_name FROM users WHERE account_role='Student' AND verification_status='Approved' AND is_suspended=0 ORDER BY full_name")->fetchAll();
$pageTitle='Tasks';require __DIR__.'/includes/layout-header.php';
?>
<div class="app-shell"><?php require __DIR__.'/includes/sidebar.php';?><main class="main-shell"><?php require __DIR__.'/includes/workspace-topbar.php'; ?><div class="page-content"><div class="welcome-row"><div><span class="kicker">Task board</span><h1>My Kanban</h1></div><?php if(!$gid||$groupActive): ?><button class="btn btn-primary" type="button" data-open-modal="taskModal"><i class="fa-solid fa-plus"></i> New task</button><?php else: ?><span class="tag">Group suspended · read only</span><?php endif; ?></div><?php if($success=flash('success')):?><div class="alert alert-success"><?=e($success)?></div><?php endif;?><?php if($error): ?><div class="alert alert-error" role="alert"><?=e($error)?></div><?php endif; ?>
<section class="kanban"><?php foreach(['To Do','In Progress','Review','Completed'] as $column):?><div class="kanban-column" data-status="<?=$column?>"><div class="kanban-heading"><h3><?=$column?></h3><span><?=count(array_filter($tasks,function($t)use($column){return $t['status']===$column;}))?></span></div><div class="kanban-list"><?php foreach($tasks as $task):if($task['status']!==$column)continue;?><article class="kanban-card" draggable="true" data-task-id="<?=$task['id']?>"><div class="task-tags"><span class="priority <?=strtolower(e($task['priority']))?>"><?=e($task['priority'])?></span><button class="more-btn"><i class="fa-solid fa-ellipsis"></i></button></div><h4><?=e($task['title'])?></h4><p><?=e(mb_substr($task['description']??'',0,75))?></p><div class="task-footer"><span><i class="fa-solid fa-calendar"></i> <?=e($task['due_date']?date('M j',strtotime($task['due_date'])):'No date')?></span><div class="avatar tiny"><?=e(strtoupper(substr($task['assignee']??'U',0,2)))?></div></div></article><?php endforeach;?></div></div><?php endforeach;?></section></div></main></div>
<div class="modal" id="taskModal"><div class="modal-backdrop" data-close-modal></div><section class="modal-card"><div class="modal-head"><h2>Create task</h2><button class="icon-btn" data-close-modal><i class="fa-solid fa-xmark"></i></button></div><?php if($error):?><div class="alert alert-error"><?=e($error)?></div><?php endif;?> <form class="form-grid" method="post"><?=csrf_field()?><input type="hidden" name="group_id" value="<?=$gid?>"><label class="span-2">Task title<input name="title" required></label><label class="span-2">Description<textarea name="description" rows="3"></textarea></label><label>Assignee<select name="assignee_id"><option value="">Unassigned</option><?php foreach($users as $u):?><option value="<?=$u['id']?>"><?=e($u['full_name'])?></option><?php endforeach;?></select></label><label>Priority<select name="priority"><option>Low</option><option selected>Medium</option><option>High</option><option>Urgent</option></select></label><label>Status<select name="status"><option>To Do</option><option>In Progress</option><option>Review</option><option>Completed</option></select></label><label>Due date<input type="date" name="due_date"></label><input type="hidden" name="project_id" value=""><button class="btn btn-primary span-2">Create task</button></form></section></div>
<?php require __DIR__.'/includes/layout-footer.php';?>
