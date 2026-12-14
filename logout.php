<?php
require_once __DIR__.'/includes/bootstrap.php';
if(!empty($_SESSION['user_id'])){
  $sessionHash=hash('sha256',session_id());
  $pdo->prepare('UPDATE auth_sessions SET revoked_at=NOW() WHERE session_hash=? AND user_id=? AND revoked_at IS NULL')
    ->execute([$sessionHash,(int)$_SESSION['user_id']]);
}
$_SESSION=[];
if (ini_get('session.use_cookies')) {
  $params=session_get_cookie_params();
  setcookie(session_name(),'',time()-42000,$params['path'],$params['domain'],$params['secure'],$params['httponly']);
}
session_destroy();
header('Location: index.php');
exit;
