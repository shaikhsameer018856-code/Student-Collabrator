<?php
require_once __DIR__.'/../includes/bootstrap.php';
require_login();
verify_csrf();

$userId=(int)$_SESSION['user_id'];
$action=is_string($_POST['action']??null)?$_POST['action']:'';
$groupValue=$_POST['group_id']??null;
$groupId=(is_string($groupValue)||is_int($groupValue))?(int)$groupValue:0;
if($groupId<1){
    http_response_code(422);
    exit('A valid group is required.');
}
$groupQuery=$pdo->prepare('SELECT id,name,owner_id,team_status,visibility FROM teams WHERE id=?');
$groupQuery->execute([$groupId]);
$group=$groupQuery->fetch();
if(!$group){
    flash('error','This group is no longer available.');
    redirect('../groups.php');
}
$roleQuery=$pdo->prepare('SELECT role FROM group_members WHERE group_id=? AND user_id=?');
$roleQuery->execute([$groupId,$userId]);
$currentRole=$roleQuery->fetchColumn();
$isOwner=(int)$group['owner_id']===$userId;
$isManager=$isOwner||$currentRole==='Admin';
$groupLink='group-details.php?id='.$groupId;
$groupPath='../'.$groupLink;
$maxGroupMembers=max(2,(int)app_setting($pdo,'group_max_members','12'));
$memberCountQuery=$pdo->prepare('SELECT COUNT(*) FROM group_members WHERE group_id=?');
$memberCountQuery->execute([$groupId]);
$memberCount=(int)$memberCountQuery->fetchColumn();
$deny=static function(string $message) use($groupPath): never {
    flash('error',$message);
    redirect($groupPath);
};

if($action==='join_request'){
    if($group['team_status']!=='Active'||$group['visibility']!=='Public'||$currentRole){$deny('This group is not accepting join requests.');}
    if($memberCount>=$maxGroupMembers)$deny('This group has reached its member limit.');
    $existingQuery=$pdo->prepare('SELECT id,status FROM team_join_requests WHERE team_id=? AND user_id=? ORDER BY created_at DESC LIMIT 1');
    $existingQuery->execute([$groupId,$userId]);
    $existing=$existingQuery->fetch();
    if($existing&&$existing['status']==='Pending')$deny('You already have a pending request for this group.');
    $messageValue=$_POST['message']??'';
    $message=is_string($messageValue)?trim($messageValue):'';
    if(strlen($message)>1000)$deny('The request message must be 1,000 characters or fewer.');
    if($existing){
        $pdo->prepare("UPDATE team_join_requests SET status='Pending',message=?,reviewed_by=NULL,reviewed_at=NULL,created_at=NOW() WHERE id=?")->execute([$message?:null,(int)$existing['id']]);
    }else{
        $pdo->prepare('INSERT INTO team_join_requests (team_id,user_id,message) VALUES (?,?,?)')->execute([$groupId,$userId,$message?:null]);
    }
    log_activity($pdo,$userId,'Requested to join group','group',$groupId,$group['name']);
    notify_user($pdo,(int)$group['owner_id'],'group_join_request','New group join request','A student requested to join '.$group['name'].'.',$groupLink);
    flash('success','Your join request was sent.');
    redirect($groupPath);
}

if($action==='review_join_request'){
    if(!$isManager)$deny('Only group managers can review join requests.');
    $requestId=(int)($_POST['request_id']??0);
    $decision=is_string($_POST['decision']??null)?$_POST['decision']:'';
    if($requestId<1||!in_array($decision,['Accepted','Rejected'],true))$deny('The join request review was invalid.');
    $requestQuery=$pdo->prepare("SELECT user_id FROM team_join_requests WHERE id=? AND team_id=? AND status='Pending'");
    $requestQuery->execute([$requestId,$groupId]);
    $requestUserId=(int)$requestQuery->fetchColumn();
    if(!$requestUserId)$deny('This join request has already been reviewed.');
    if($decision==='Accepted'&&$memberCount>=$maxGroupMembers)$deny('This group has reached its configured member limit.');
    $pdo->beginTransaction();
    try{
        $pdo->prepare('UPDATE team_join_requests SET status=?,reviewed_by=?,reviewed_at=NOW() WHERE id=? AND status=\'Pending\'')->execute([$decision,$userId,$requestId]);
        if($decision==='Accepted'){
            $pdo->prepare("INSERT IGNORE INTO group_members (group_id,user_id,role) VALUES (?,?, 'Member')")->execute([$groupId,$requestUserId]);
            $pdo->prepare("UPDATE group_invitations SET status='Accepted' WHERE group_id=? AND invitee_id=? AND status='Pending'")->execute([$groupId,$requestUserId]);
        }
        notify_user($pdo,$requestUserId,'group_join_request_review','Group request '.$decision,'Your request to join '.$group['name'].' was '.strtolower($decision).'.',$groupLink);
        log_activity($pdo,$userId,strtolower($decision).' group join request','group',$groupId,$group['name']);
        $pdo->commit();
    }catch(Throwable $exception){if($pdo->inTransaction())$pdo->rollBack();throw $exception;}
    flash('success','Group join request '.strtolower($decision).'.');
    redirect($groupPath);
}

if($action==='invite_member'){
    if(!$isManager||$group['team_status']!=='Active')$deny('Only managers of an active group can invite members.');
    if($memberCount>=$maxGroupMembers)$deny('This group has reached its configured member limit.');
    $inviteValue=$_POST['invitee_id']??null;
    $inviteeId=(is_string($inviteValue)||is_int($inviteValue))?(int)$inviteValue:0;
    if($inviteeId<1||$inviteeId===$userId||is_group_member($pdo,$groupId,$inviteeId))$deny('Choose a student who is not already in this group.');
    $eligible=$pdo->prepare("SELECT id,full_name FROM users WHERE id=? AND account_role='Student' AND verification_status='Approved' AND is_suspended=0");
    $eligible->execute([$inviteeId]);
    $invitee=$eligible->fetch();
    if(!$invitee)$deny('Only active, verified students can be invited.');
    $existingQuery=$pdo->prepare('SELECT id,status FROM group_invitations WHERE group_id=? AND invitee_id=? LIMIT 1');
    $existingQuery->execute([$groupId,$inviteeId]);
    $existing=$existingQuery->fetch();
    if($existing&&$existing['status']==='Pending')$deny('This student already has a pending invitation.');
    if($existing){
        $pdo->prepare("UPDATE group_invitations SET inviter_id=?,status='Pending',created_at=NOW() WHERE id=?")->execute([$userId,(int)$existing['id']]);
    }else{
        $pdo->prepare('INSERT INTO group_invitations (group_id,inviter_id,invitee_id) VALUES (?,?,?)')->execute([$groupId,$userId,$inviteeId]);
    }
    notify_user($pdo,$inviteeId,'group_invitation','Invitation to join '.$group['name'],'You have been invited to join a student collaboration group.',$groupLink);
    log_activity($pdo,$userId,'Invited a group member','group',$groupId,$invitee['full_name'].' · '.$group['name']);
    flash('success','Group invitation sent.');
    redirect($groupPath);
}

if($action==='respond_invitation'){
    $invitationId=(int)($_POST['invitation_id']??0);
    $decision=is_string($_POST['decision']??null)?$_POST['decision']:'';
    if($invitationId<1||!in_array($decision,['Accepted','Rejected'],true))$deny('The invitation response was invalid.');
    $invitationQuery=$pdo->prepare("SELECT inviter_id FROM group_invitations WHERE id=? AND group_id=? AND invitee_id=? AND status='Pending'");
    $invitationQuery->execute([$invitationId,$groupId,$userId]);
    $inviterId=(int)$invitationQuery->fetchColumn();
    if(!$inviterId)$deny('This group invitation is no longer available.');
    if($decision==='Accepted'&&$group['team_status']!=='Active')$deny('This group is not currently accepting members.');
    if($decision==='Accepted'&&!$currentRole&&$memberCount>=$maxGroupMembers)$deny('This group has reached its configured member limit.');
    $pdo->beginTransaction();
    try{
        $pdo->prepare('UPDATE group_invitations SET status=? WHERE id=? AND status=\'Pending\'')->execute([$decision,$invitationId]);
        if($decision==='Accepted'){
            $pdo->prepare("INSERT IGNORE INTO group_members (group_id,user_id,role) VALUES (?,?, 'Member')")->execute([$groupId,$userId]);
            $pdo->prepare("UPDATE team_join_requests SET status='Accepted',reviewed_by=?,reviewed_at=NOW() WHERE team_id=? AND user_id=? AND status='Pending'")->execute([$userId,$groupId,$userId]);
        }
        notify_user($pdo,$inviterId,'group_invitation_response','Group invitation '.$decision,'A student '.strtolower($decision).' your invitation to '.$group['name'].'.',$groupLink);
        log_activity($pdo,$userId,strtolower($decision).' group invitation','group',$groupId,$group['name']);
        $pdo->commit();
    }catch(Throwable $exception){if($pdo->inTransaction())$pdo->rollBack();throw $exception;}
    flash('success','You '.strtolower($decision).' the group invitation.');
    redirect($groupPath);
}

if($action==='remove_member'||$action==='leave_group'){
    $targetValue=$action==='leave_group'?$userId:($_POST['member_id']??null);
    $targetId=(is_string($targetValue)||is_int($targetValue))?(int)$targetValue:0;
    if(!$targetId)$deny('Choose a valid group member.');
    if($action==='leave_group'){
        if($targetId!==$userId||!$currentRole||$isOwner)$deny('The group owner must assign a new leader before leaving.');
    }else{
        if(!$isManager)$deny('Only group managers can remove members.');
        if($targetId===(int)$group['owner_id'])$deny('Transfer group leadership before removing the current leader.');
    }
    $targetRoleQuery=$pdo->prepare('SELECT role FROM group_members WHERE group_id=? AND user_id=?');
    $targetRoleQuery->execute([$groupId,$targetId]);
    $targetRole=$targetRoleQuery->fetchColumn();
    if(!$targetRole)$deny('This student is not a member of the group.');
    if($action==='remove_member'&&!$isOwner&&$targetRole!=='Member')$deny('Group admins can remove members, but not other admins.');
    $pdo->prepare('DELETE FROM group_members WHERE group_id=? AND user_id=?')->execute([$groupId,$targetId]);
    if($targetId!==$userId)notify_user($pdo,$targetId,'group_membership','Removed from group','You were removed from '.$group['name'].'.');
    log_activity($pdo,$userId,$action==='leave_group'?'Left group':'Removed group member','group',$groupId,$group['name']);
    flash('success',$action==='leave_group'?'You left the group.':'Group member removed.');
    redirect($action==='leave_group'?'../groups.php':$groupPath);
}

if($action==='assign_leader'){
    if(!$isOwner)$deny('Only the current group owner can assign a new leader.');
    $leaderValue=$_POST['leader_id']??null;
    $leaderId=(is_string($leaderValue)||is_int($leaderValue))?(int)$leaderValue:0;
    if($leaderId<1||$leaderId===$userId||!is_group_member($pdo,$groupId,$leaderId))$deny('Choose another current group member as the new leader.');
    $pdo->beginTransaction();
    try{
        $pdo->prepare("UPDATE group_members SET role='Admin' WHERE group_id=? AND user_id=?")->execute([$groupId,$userId]);
        $pdo->prepare("UPDATE group_members SET role='Owner' WHERE group_id=? AND user_id=?")->execute([$groupId,$leaderId]);
        $pdo->prepare('UPDATE teams SET owner_id=? WHERE id=?')->execute([$leaderId,$groupId]);
        notify_user($pdo,$leaderId,'group_leadership','You are the new group leader','You are now the leader of '.$group['name'].'.',$groupLink);
        log_activity($pdo,$userId,'Assigned group leader','group',$groupId,$group['name']);
        $pdo->commit();
    }catch(Throwable $exception){if($pdo->inTransaction())$pdo->rollBack();throw $exception;}
    flash('success','Group leadership assigned.');
    redirect($groupPath);
}

if($action==='discussion'){
    if(!$currentRole)$deny('Only group members can post in the team workspace.');
    $messageValue=$_POST['message']??null;
    $message=is_string($messageValue)?trim($messageValue):'';
    if($message===''||strlen($message)>2000)$deny('Enter a discussion message of up to 2,000 characters.');
    $pdo->prepare('INSERT INTO discussions (group_id,user_id,message) VALUES (?,?,?)')->execute([$groupId,$userId,$message]);
    log_activity($pdo,$userId,'Posted group discussion','group',$groupId,mb_substr($message,0,180));
    flash('success','Your update was posted.');
    redirect($groupPath);
}

flash('error','The group action was not recognized.');
redirect($groupPath);
