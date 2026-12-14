<?php
require_once __DIR__.'/includes/bootstrap.php'; require_login();
$errors=[];$userId=(int)$_SESSION['user_id'];
$projectCategories=app_setting_list($pdo,'project_categories');
$projectApprovalRequired=app_setting_bool($pdo,'project_approval_required');
$projectSubmissionRules=app_setting($pdo,'project_submission_rules','')??'';
$groupIdValue=$_SERVER['REQUEST_METHOD']==='POST'?($_POST['team_id']??0):($_GET['group_id']??0);
$groupId=(is_string($groupIdValue)||is_int($groupIdValue))?(int)$groupIdValue:0;
$groupContext=null;
if($groupId>0){
  $groupQuery=$pdo->prepare("SELECT id,name,team_status FROM teams WHERE id=? AND EXISTS (SELECT 1 FROM group_members WHERE group_id=teams.id AND user_id=?)");
  $groupQuery->execute([$groupId,$userId]);
  $groupContext=$groupQuery->fetch();
  if(!$groupContext||$groupContext['team_status']!=='Active'){
    $errors[]='You can create a team project only in an active group where you are a member.';
    $groupId=0;
  }
}
if($_SERVER['REQUEST_METHOD']==='POST'){
  verify_csrf();
  $title=trim($_POST['title']??'');$description=trim($_POST['description']??'');
  if(strlen($title)<3||strlen($description)<20)$errors[]='Add a descriptive title and project description.';
  $category=is_string($_POST['category']??null)?trim($_POST['category']):'';
  $projectStatus=is_string($_POST['status']??null)?$_POST['status']:'';
  $visibility=is_string($_POST['visibility']??null)?$_POST['visibility']:'';
  $teamSize=filter_var($_POST['team_size']??null,FILTER_VALIDATE_INT);
  if(!in_array($category,$projectCategories,true))$errors[]='Choose a valid project category.';
  if(!in_array($projectStatus,['Idea','Planning','In Progress','Completed','On Hold'],true))$errors[]='Choose a valid project status.';
  if(!in_array($visibility,['Public','Members Only'],true))$errors[]='Choose a valid project visibility.';
  if($teamSize===false||$teamSize<1||$teamSize>100)$errors[]='Team size must be between 1 and 100.';
  if(!$errors){
    $published=$projectApprovalRequired?0:1;
    $stmt=$pdo->prepare('INSERT INTO projects (owner_id,team_id,title,description,category,project_type,university,skills_required,status,visibility,is_published,submission_status,team_size,deadline) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
    $stmt->execute([$userId,$groupId?:null,$title,$description,$category,$_POST['project_type']??'Academic project',trim($_POST['university']??''),trim($_POST['skills_required']??''),$projectStatus,$visibility,$published,$projectApprovalRequired?'Pending':'Approved',$teamSize,$_POST['deadline']?:null]);
    $id=(int)$pdo->lastInsertId();$pdo->prepare('INSERT INTO project_members (project_id,user_id,role) VALUES (?,?,?)')->execute([$id,$userId,'Owner']);
    log_activity($pdo,$userId,'Created project','project',$id,$title);
    if($groupId)log_activity($pdo,$userId,'Created team project','group',$groupId,$title);
    if($projectApprovalRequired)notify_admins($pdo,'project_pending','Project awaiting review',$title.' was submitted for administrator review.','admin.php#projects');
    flash('success',$projectApprovalRequired?'Project submitted for administrator review.':'Project created successfully.');
    redirect('project-details.php?id='.$id);
  }
}
$pageTitle='Create project';require __DIR__.'/includes/layout-header.php';
?>
<div class="app-shell"><?php require __DIR__.'/includes/sidebar.php';?><main class="main-shell"><?php require __DIR__.'/includes/workspace-topbar.php'; ?><div class="page-content narrow"><div class="welcome-row"><div><a class="back-link" href="<?= $groupContext?'group-details.php?id='.(int)$groupContext['id']:'projects.php' ?>"><i class="fa-solid fa-arrow-left"></i> <?= $groupContext?'Team workspace':'Projects' ?></a><h1>Create a project</h1><?php if($groupContext): ?><p>Project will be shared with <?=e($groupContext['name'])?> members.</p><?php endif; ?></div></div>
<?php foreach($errors as $error):?><div class="alert alert-error"><?=e($error)?></div><?php endforeach;?>
<?php if($projectSubmissionRules):?><p class="form-note"><?=e($projectSubmissionRules)?></p><?php endif;?>
<?php if($projectApprovalRequired):?><div class="alert alert-success">New projects are reviewed by an administrator before appearing in discovery.</div><?php endif;?>
<form class="form-card form-grid" method="post"><?=csrf_field()?><input type="hidden" name="team_id" value="<?=$groupId?>"><label class="span-2">Project title<input name="title" value="<?=e($_POST['title']??'')?>" required placeholder="e.g. Smart campus resource planner"></label><label class="span-2">Description<textarea name="description" rows="5" required placeholder="Describe the problem, goals, and expected outcomes"><?=e($_POST['description']??'')?></textarea></label><label>Category<select name="category"><?php foreach($projectCategories as $v):?><option value="<?=e($v)?>" <?=($_POST['category']??'')===$v?'selected':''?>><?=e($v)?></option><?php endforeach;?></select></label><label>Project type<select name="project_type"><?php foreach(['Academic project','Final Year Project','Research project','Hackathon project','Personal project','Open-source project'] as $v):?><option><?=e($v)?></option><?php endforeach;?></select></label><label>University<input name="university" placeholder="University name"></label><label>Skills required<input name="skills_required" placeholder="PHP, MySQL, Figma"></label><label>Status<select name="status"><?php foreach(['Idea','Planning','In Progress','Completed','On Hold'] as $v):?><option><?=e($v)?></option><?php endforeach;?></select></label><label>Visibility<select name="visibility"><option>Public</option><option>Members Only</option></select></label><label>Team size<input type="number" name="team_size" min="1" max="100" value="<?=e((string)($_POST['team_size']??5))?>"></label><label>Deadline<input type="date" name="deadline"></label><div class="form-actions span-2"><a class="btn btn-ghost" href="<?= $groupContext?'group-details.php?id='.(int)$groupContext['id']:'projects.php' ?>">Cancel</a><button class="btn btn-primary" type="submit">Create project</button></div></form></div></main></div>
<?php require __DIR__.'/includes/layout-footer.php';?>
