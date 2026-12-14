<?php
require_once __DIR__.'/../includes/bootstrap.php';
require_login();
header('Content-Type: application/json; charset=utf-8');

if($_SERVER['REQUEST_METHOD']!=='POST'){
    http_response_code(405);
    echo json_encode(['ok'=>false,'error'=>'Method not allowed.']);
    exit;
}

verify_csrf();
$theme=$_POST['theme']??null;
if(!is_string($theme)||!in_array($theme,['dark','light'],true)){
    http_response_code(422);
    echo json_encode(['ok'=>false,'error'=>'Choose a supported theme.']);
    exit;
}

$userId=(int)$_SESSION['user_id'];
$pdo->prepare('INSERT IGNORE INTO user_preferences (user_id) VALUES (?)')->execute([$userId]);
$pdo->prepare('UPDATE user_preferences SET theme=? WHERE user_id=?')->execute([$theme,$userId]);
echo json_encode(['ok'=>true]);
