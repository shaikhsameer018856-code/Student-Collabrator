<?php
require_once __DIR__.'/../includes/bootstrap.php';
require_login();

if(($_SERVER['REQUEST_METHOD']??'')!=='POST'){
    http_response_code(405);
    exit('Method not allowed.');
}

verify_csrf();
$typeValue=$_POST['target_type']??null;
$targetValue=$_POST['target_id']??null;
$reasonValue=$_POST['reason']??null;
$detailsValue=$_POST['details']??'';
$type=is_string($typeValue)?$typeValue:'';
$targetId=(is_string($targetValue)||is_int($targetValue))?(int)$targetValue:0;
$reason=is_string($reasonValue)?$reasonValue:'';
$details=is_string($detailsValue)?trim($detailsValue):'';
$targets=[
    'Project'=>['projects','project-details.php?id='],
    'Group'=>['teams','group-details.php?id='],
    'Student'=>['users','profile.php?id=']
];
$allowedReasons=['Spam','Harassment','Inappropriate content','Fraud or impersonation','Other'];

if(!isset($targets[$type])||$targetId<1||!in_array($reason,$allowedReasons,true)||!is_string($detailsValue)||strlen($details)>1000){
    flash('error','The report details were invalid.');
    redirect('explore.php');
}
[$table,$returnPath]=$targets[$type];
if($type==='Student'&&$targetId===(int)$_SESSION['user_id']){
    flash('error','You cannot report your own profile.');
    redirect('profile.php');
}
$targetColumns=$type==='Student'?'id':'id,owner_id';
$targetQuery=$pdo->prepare("SELECT {$targetColumns} FROM {$table} WHERE id=?".($type==='Student'?" AND account_role='Student'":''));
$targetQuery->execute([$targetId]);
$target=$targetQuery->fetch();
if(!$target){
    flash('error','The reported content could not be found.');
    redirect($type==='Student'?'explore.php':'projects.php');
}
if($type!=='Student'&&(int)$target['owner_id']===(int)$_SESSION['user_id']){
    flash('error','You cannot report your own content.');
    redirect($returnPath.$targetId);
}
$duplicate=$pdo->prepare("SELECT id FROM reports WHERE reporter_id=? AND target_type=? AND target_id=? AND status IN ('Open','Reviewing') LIMIT 1");
$duplicate->execute([(int)$_SESSION['user_id'],$type,$targetId]);
if($duplicate->fetchColumn()){
    flash('error','You have already reported this item. An administrator will review it.');
    redirect($returnPath.$targetId);
}

$reporterQuery=$pdo->prepare('SELECT full_name FROM users WHERE id=?');
$reporterQuery->execute([(int)$_SESSION['user_id']]);
$reporterName=(string)$reporterQuery->fetchColumn();
$pdo->beginTransaction();
try{
    $reportInsert=$pdo->prepare('INSERT INTO reports (reporter_id,target_type,target_id,reason,details) VALUES (?,?,?,?,?)');
    $reportInsert->execute([(int)$_SESSION['user_id'],$type,$targetId,$reason,$details?:null]);
    $reportId=(int)$pdo->lastInsertId();
    log_activity($pdo,(int)$_SESSION['user_id'],'Reported content','report',$reportId,$type.' #'.$targetId);
    $notificationType=match($type){
        'Project'=>'project_report',
        'Group'=>'group_report',
        'Student','Account'=>'account_report',
        default=>'content_report'
    };
    notify_admins($pdo,$notificationType,'New content report',$reporterName.' reported a '.$type.'.','admin.php#reports');
    $pdo->commit();
}catch(Throwable $exception){
    if($pdo->inTransaction())$pdo->rollBack();
    throw $exception;
}

flash('success','Report submitted. An administrator will review it.');
redirect($returnPath.$targetId);
