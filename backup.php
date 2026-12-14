<?php
require_once __DIR__.'/../includes/bootstrap.php';
require_role('Admin');
if($_SERVER['REQUEST_METHOD']!=='POST'){
    http_response_code(405);
    exit('Method not allowed.');
}
verify_csrf();

$tables=$pdo->query("SHOW FULL TABLES WHERE Table_type='BASE TABLE'")->fetchAll(PDO::FETCH_NUM);
if(!$tables){
    http_response_code(500);
    exit('No application database tables were found.');
}

while(ob_get_level()>0)ob_end_clean();
header('Content-Type: application/sql; charset=utf-8');
header('Content-Disposition: attachment; filename="student-collaborator-backup-'.date('Y-m-d-His').'.sql"');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
echo "-- Student Collaborator database backup\n";
echo "-- Includes private account data. Store this file securely.\n";
$keyPath=__DIR__.'/../storage/private/encryption.key';
if(is_file($keyPath)){
    $applicationKey=file_get_contents($keyPath);
    if(is_string($applicationKey)&&strlen($applicationKey)===32){
        echo '-- Application encryption key (required to restore encrypted 2FA secrets): '.base64_encode($applicationKey)."\n";
    }
}
echo "SET FOREIGN_KEY_CHECKS=0;\n";

foreach($tables as $tableRow){
    $table=(string)$tableRow[0];
    $quotedTable='`'.str_replace('`','``',$table).'`';
    $createQuery=$pdo->query('SHOW CREATE TABLE '.$quotedTable);
    $createRow=$createQuery->fetch(PDO::FETCH_NUM);
    if(!$createRow||!isset($createRow[1]))throw new RuntimeException('Could not read the definition of a database table.');
    echo "\nDROP TABLE IF EXISTS ".$quotedTable.";\n".$createRow[1].";\n";
    $rows=$pdo->query('SELECT * FROM '.$quotedTable);
    $columns=[];
    $batch=[];
    while($row=$rows->fetch(PDO::FETCH_NUM)){
        if(!$columns){
            $columnRows=$pdo->query('SHOW COLUMNS FROM '.$quotedTable)->fetchAll(PDO::FETCH_NUM);
            $columns=array_map(static fn(array $column): string=>'`'.str_replace('`','``',(string)$column[0]).'`',$columnRows);
        }
        $values=[];
        foreach($row as $value)$values[]=$value===null?'NULL':$pdo->quote((string)$value);
        $batch[]='('.implode(',',$values).')';
        if(count($batch)>=100){
            echo 'INSERT INTO '.$quotedTable.' ('.implode(',',$columns).') VALUES '.implode(",\n",$batch).";\n";
            $batch=[];
        }
    }
    if($batch)echo 'INSERT INTO '.$quotedTable.' ('.implode(',',$columns).') VALUES '.implode(",\n",$batch).";\n";
}
echo "\nSET FOREIGN_KEY_CHECKS=1;\n";
