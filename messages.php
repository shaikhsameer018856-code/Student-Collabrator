<?php
require_once __DIR__.'/includes/bootstrap.php';require_login();
$userId=(int)$_SESSION['user_id'];$to=(int)($_GET['to']??$_POST['receiver_id']??0);
$blockedNotice=false;
$sendAdminMessageEmail=static function(string $recipientEmail) use($pdo): bool {
 $from=app_setting($pdo,'site_contact_email');
 if(!function_exists('mail')||!is_string($from)||!filter_var($from,FILTER_VALIDATE_EMAIL)||!filter_var($recipientEmail,FILTER_VALIDATE_EMAIL))return false;
 $headers="From: Student Collaborator <{$from}>\r\nContent-Type: text/plain; charset=UTF-8";
 $body="An administrator has sent you a new direct message on Student Collaborator.\n\nSign in to your account to read and reply.";
 $mailWarning=false;
 set_error_handler(static function(int $severity) use(&$mailWarning): bool {
  if($severity===E_WARNING){$mailWarning=true;return true;}
  return false;
 });
 try{$sent=mail($recipientEmail,'New direct message from Student Collaborator',$body,$headers);}
 finally{restore_error_handler();}
 return $sent&&!$mailWarning;
};
if($_SERVER['REQUEST_METHOD']==='POST'){
 verify_csrf();$to=(int)($_POST['receiver_id']??0);$text=trim($_POST['message']??'');
 $blocked=$pdo->prepare('SELECT 1 FROM blocked_users WHERE (user_id=? AND blocked_user_id=?) OR (user_id=? AND blocked_user_id=?)');
 $blocked->execute([$userId,$to,$to,$userId]);
 if($to&&$text&&strlen($text)<=5000&&!$blocked->fetchColumn()){
  $recipientQuery=$pdo->prepare("SELECT id,email,account_role FROM users WHERE id=? AND is_suspended=0 AND (account_role='Admin' OR verification_status='Approved')");
  $recipientQuery->execute([$to]);
  $recipient=$recipientQuery->fetch();
  if($recipient){
   $pdo->prepare('INSERT INTO messages (sender_id,receiver_id,message) VALUES (?,?,?)')->execute([$userId,$to,$text]);
   notify_user($pdo,$to,'message','New message','You received a new direct message','messages.php?to='.$userId);
   if(($_SESSION['account_role']??'')==='Admin'&&$recipient['account_role']==='Student'&&!$sendAdminMessageEmail((string)$recipient['email'])){
    flash('warning','The message was sent, but its email notification could not be sent. Check the admin contact email and PHP mail/SMTP configuration.');
   }
   redirect('messages.php?to='.$to);
  }
 }
 $blockedNotice=true;
}
$students=$pdo->prepare('SELECT u.id,u.full_name,u.account_role FROM users u WHERE u.id<>? AND u.is_suspended=0 AND (u.account_role=\'Admin\' OR u.verification_status=\'Approved\') AND NOT EXISTS (SELECT 1 FROM blocked_users b WHERE (b.user_id=? AND b.blocked_user_id=u.id) OR (b.user_id=u.id AND b.blocked_user_id=?)) ORDER BY u.full_name');$students->execute([$userId,$userId,$userId]);$students=$students->fetchAll();
$conversation=[];$recipient=null;$conversationBlocked=false;
if($to){
 $blocked=$pdo->prepare('SELECT 1 FROM blocked_users WHERE (user_id=? AND blocked_user_id=?) OR (user_id=? AND blocked_user_id=?)');
 $blocked->execute([$userId,$to,$to,$userId]);
 $conversationBlocked=(bool)$blocked->fetchColumn();
 if(!$conversationBlocked){
  $v=$pdo->prepare('SELECT full_name,account_role FROM users WHERE id=? AND is_suspended=0');$v->execute([$to]);$recipient=$v->fetch();
  if($recipient){
   $q=$pdo->prepare('SELECT m.*,u.full_name FROM messages m JOIN users u ON u.id=m.sender_id WHERE (sender_id=? AND receiver_id=? ) OR (sender_id=? AND receiver_id=?) ORDER BY m.created_at');$q->execute([$userId,$to,$to,$userId]);$conversation=$q->fetchAll();$pdo->prepare('UPDATE messages SET is_read=1 WHERE sender_id=? AND receiver_id=?')->execute([$to,$userId]);
  }
 }
}
$pageTitle='Messages';require __DIR__.'/includes/layout-header.php';
?>
<div class="app-shell"><?php require __DIR__.'/includes/sidebar.php';?><main class="main-shell"><?php require __DIR__.'/includes/workspace-topbar.php'; ?><div class="page-content chat-page"><?php if($notice=flash('warning')): ?><div class="alert alert-error" role="alert"><?=e($notice)?></div><?php endif; ?><?php if($blockedNotice):?><div class="alert alert-error" role="alert">This message could not be sent. Check the recipient and your block settings.</div><?php endif;?><aside class="chat-list"><h2>Messages</h2><?php foreach($students as $u):?><a class="<?= $to==$u['id']?'active':''?>" href="messages.php?to=<?=$u['id']?>"><div class="avatar small"><?=e(strtoupper(substr($u['full_name'],0,2)))?></div><div><strong><?=e($u['full_name'])?></strong><small><?=$u['account_role']==='Admin'?'Administrator':'Student'?></small></div></a><?php endforeach;?></aside><section class="chat-window"><div class="chat-head"><?php if($recipient):?><strong><?=e($recipient['full_name'])?></strong><small><?=$recipient['account_role']==='Admin'?'Administrator':'Student'?></small><?php else:?><strong>Select a conversation</strong><?php endif;?></div><div class="chat-messages"><?php if($conversationBlocked):?><div class="empty-state"><i class="fa-solid fa-ban"></i><h3>Conversation unavailable</h3><p>Messaging is disabled because one of these accounts has blocked the other.</p></div><?php else:?><?php foreach($conversation as $m):?><article class="<?=((int)$m['sender_id']===$userId?'sent':'received')?>"><p><?=nl2br(e($m['message']))?></p><small><?=date('g:i A',strtotime($m['created_at']))?></small></article><?php endforeach;if($to&&$recipient&&!$conversation):?><div class="empty-state"><i class="fa-solid fa-comments"></i><h3>Start the conversation</h3></div><?php endif;?><?php endif;?></div><?php if($to&&$recipient&&!$conversationBlocked):?><form class="chat-compose" method="post"><?=csrf_field()?><input type="hidden" name="receiver_id" value="<?=$to?>"><input name="message" maxlength="5000" placeholder="Write a message..." required><button class="icon-btn primary" type="submit"><i class="fa-solid fa-paper-plane"></i></button></form><?php endif;?></section></div></main></div>
<?php require __DIR__.'/includes/layout-footer.php';?>
