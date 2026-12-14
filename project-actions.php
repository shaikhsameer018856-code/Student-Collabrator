<?php
require_once __DIR__.'/../includes/bootstrap.php';require_login();verify_csrf();
$userId=(int)$_SESSION['user_id'];$action=$_POST['action']??'';$projectId=(int)($_POST['project_id']??0);
if($action==='join_request'&&$projectId){
  $check=$pdo->prepare("SELECT id,owner_id FROM projects WHERE id=? AND visibility='Public' AND is_published=1");$check->execute([$projectId]);$project=$check->fetch();if($project&&(int)$project['owner_id']!==$userId&&!is_project_member($pdo,$projectId,$userId)){
    $stmt=$pdo->prepare('INSERT IGNORE INTO project_join_requests (project_id,user_id,message) VALUES (?,?,?)');$stmt->execute([$projectId,$userId,trim($_POST['message']??'')]);
    if($stmt->rowCount()>0){
      log_activity($pdo,$userId,'Requested to join project','project',$projectId);
      notify_user($pdo,(int)$project['owner_id'],'join_request','New join request','A student wants to join your project','project-details.php?id='.$projectId);
    }
  }
  redirect('../project-details.php?id='.$projectId);
}
if($action==='review_request'&&$projectId){
  $requestId=(int)($_POST['request_id']??0);$decision=(string)($_POST['decision']??'');
  if($requestId<1||!in_array($decision,['Approved','Rejected'],true)){flash('error','The project request review was invalid.');redirect('../project-details.php?id='.$projectId);}
  $requestQuery=$pdo->prepare("SELECT r.user_id,r.status,p.owner_id,p.team_size,p.title FROM project_join_requests r JOIN projects p ON p.id=r.project_id WHERE r.id=? AND r.project_id=?");
  $requestQuery->execute([$requestId,$projectId]);$request=$requestQuery->fetch();
  if(!$request||(int)$request['owner_id']!==$userId||$request['status']!=='Pending'){flash('error','You cannot review this project request.');redirect('../project-details.php?id='.$projectId);}
  if($decision==='Approved'){
    $memberCount=$pdo->prepare('SELECT COUNT(*) FROM project_members WHERE project_id=?');$memberCount->execute([$projectId]);
    if((int)$memberCount->fetchColumn()>=(int)($request['team_size']??5)){flash('error','This project team is already at capacity.');redirect('../project-details.php?id='.$projectId);}
  }
  $pdo->beginTransaction();
  try{
    $update=$pdo->prepare("UPDATE project_join_requests SET status=? WHERE id=? AND status='Pending'");
    $update->execute([$decision,$requestId]);
    if($update->rowCount()===0){$pdo->rollBack();flash('error','This request has already been reviewed.');redirect('../project-details.php?id='.$projectId);}
    if($decision==='Approved')$pdo->prepare("INSERT IGNORE INTO project_members (project_id,user_id,role) VALUES (?,?,?)")->execute([$projectId,(int)$request['user_id'],'Member']);
    $message=$decision==='Approved'?'Your request to join '.$request['title'].' was approved.':'Your request to join '.$request['title'].' was declined.';
    notify_user($pdo,(int)$request['user_id'],'join_request_review','Project request '.$decision,$message,'project-details.php?id='.$projectId);
    log_activity($pdo,$userId,$decision==='Approved'?'Accepted project collaboration request':'Rejected project collaboration request','project',$projectId,$request['title']);
    $pdo->commit();
    flash('success','Project request '.$decision.'.');
  }catch(Throwable $exception){if($pdo->inTransaction())$pdo->rollBack();throw $exception;}
  redirect('../project-details.php?id='.$projectId);
}
if($action==='discussion'&&$projectId&&trim($_POST['message']??'')){
  if(is_project_member($pdo,$projectId,$userId)||is_project_owner($pdo,$projectId,$userId)){
    $message=trim($_POST['message']);
    $pdo->prepare('INSERT INTO discussions (project_id,user_id,message) VALUES (?,?,?)')->execute([$projectId,$userId,$message]);
    log_activity($pdo,$userId,'Posted project discussion','project',$projectId,mb_substr($message,0,180));
  }
  redirect('../project-details.php?id='.$projectId);
}
redirect('../projects.php');
