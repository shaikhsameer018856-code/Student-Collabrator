<?php
require_once __DIR__.'/../includes/bootstrap.php';require_login();
header('Content-Type: application/json');
if(($_SERVER['REQUEST_METHOD']??'')==='POST'){
 $data=json_decode(file_get_contents('php://input'),true)?:$_POST;
 if(!hash_equals($_SESSION['csrf_token']??'',(string)($data['csrf_token']??''))){http_response_code(403);echo json_encode(['error'=>'Invalid security token']);exit;}
 $id=(int)($data['task_id']??0);$status=is_string($data['status']??null)?$data['status']:'';$allowed=['To Do','In Progress','Review','Completed'];
 if(!$id||!in_array($status,$allowed,true)){http_response_code(422);echo json_encode(['error'=>'Invalid task update']);exit;}
 $userId=(int)$_SESSION['user_id'];
 $taskQuery=$pdo->prepare("SELECT title,status FROM tasks WHERE id=? AND (creator_id=? OR assignee_id=?) AND (group_id IS NULL OR EXISTS (SELECT 1 FROM group_members gm JOIN teams tm ON tm.id=gm.group_id WHERE gm.group_id=tasks.group_id AND gm.user_id=? AND tm.team_status='Active')) AND (project_id IS NULL OR EXISTS (SELECT 1 FROM project_members WHERE project_id=tasks.project_id AND user_id=?) OR EXISTS (SELECT 1 FROM projects p JOIN group_members gm ON gm.group_id=p.team_id JOIN teams tm ON tm.id=gm.group_id WHERE p.id=tasks.project_id AND gm.user_id=? AND tm.team_status='Active'))");
 $taskQuery->execute([$id,$userId,$userId,$userId,$userId,$userId]);
 $task=$taskQuery->fetch();
 if(!$task){http_response_code(404);echo json_encode(['error'=>'Task not found or access denied']);exit;}
 if($task['status']!==$status){
  $completedAt=$status==='Completed'?date('Y-m-d H:i:s'):null;
  $pdo->prepare('UPDATE tasks SET status=?,completed_at=? WHERE id=?')->execute([$status,$completedAt,$id]);
  log_activity($pdo,$userId,$status==='Completed'?'Completed task':'Updated task status','task',$id,$task['title'].' · '.$status);
  if($status==='Completed'&&$task['status']!=='Completed'){
   $creatorQuery=$pdo->prepare('SELECT creator_id FROM tasks WHERE id=?');
   $creatorQuery->execute([$id]);
   $creatorId=(int)$creatorQuery->fetchColumn();
   if($creatorId!==$userId)notify_user($pdo,$creatorId,'task','Task completed',$task['title'].' was marked complete.','tasks.php');
  }
 }
 echo json_encode(['ok'=>true]);exit;
}
