<?php
declare(strict_types=1);
$host='127.0.0.1';
$port='3306';
$user='root';
$pass='';

try {
    $pdo=new PDO("mysql:host={$host};port={$port};charset=utf8mb4",$user,$pass,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $sql=file_get_contents(__DIR__.'/database/student_collaborator.sql');
    if($sql===false)throw new RuntimeException('Could not read database schema.');
    $pdo->exec($sql);
    $pdo->exec('DROP TABLE IF EXISTS user_security_settings');
    $columns=$pdo->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
    if(!in_array('student_id_card',$columns,true)){
        $pdo->exec("ALTER TABLE users ADD COLUMN student_id_card VARCHAR(255) DEFAULT NULL");
    }
    if(!in_array('student_id_number',$columns,true)){
        $pdo->exec("ALTER TABLE users ADD COLUMN student_id_number VARCHAR(80) DEFAULT NULL");
    }
    $indexes=$pdo->query("SHOW INDEX FROM users")->fetchAll(PDO::FETCH_COLUMN,2);
    if(!in_array('uq_users_student_id_number',$indexes,true)){
        $pdo->exec("ALTER TABLE users ADD UNIQUE KEY uq_users_student_id_number (student_id_number)");
    }
    if(!in_array('verification_status',$columns,true)){
        $pdo->exec("ALTER TABLE users ADD COLUMN verification_status ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending'");
    }
    if(!in_array('verification_reason',$columns,true)){
        $pdo->exec("ALTER TABLE users ADD COLUMN verification_reason TEXT DEFAULT NULL");
    }
    if(!in_array('account_role',$columns,true)){
        $pdo->exec("ALTER TABLE users ADD COLUMN account_role ENUM('Student','Admin') NOT NULL DEFAULT 'Student'");
    }
    if(!in_array('must_change_password',$columns,true)){
        $pdo->exec("ALTER TABLE users ADD COLUMN must_change_password TINYINT(1) NOT NULL DEFAULT 0");
    }
    if(!in_array('profile_picture',$columns,true)){
        $pdo->exec("ALTER TABLE users ADD COLUMN profile_picture VARCHAR(255) DEFAULT NULL");
    }
    $ensureColumn=function(string $table,string $column,string $definition) use ($pdo): void {
        $existing=$pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_COLUMN);
        if(!in_array($column,$existing,true)){
            $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `{$column}` {$definition}");
        }
    };
    $ensureColumn('users','verified_by','INT UNSIGNED DEFAULT NULL');
    $ensureColumn('users','verified_at','DATETIME DEFAULT NULL');
    $ensureColumn('users','rejection_reason','TEXT DEFAULT NULL');
    $ensureColumn('users','is_suspended','TINYINT(1) NOT NULL DEFAULT 0');
    $ensureColumn('users','last_login_at','DATETIME DEFAULT NULL');
    $ensureColumn('projects','is_published','TINYINT(1) NOT NULL DEFAULT 1');
    $ensureColumn('projects','submission_status',"VARCHAR(16) NOT NULL DEFAULT 'Approved'");
    $ensureColumn('projects','team_id','INT UNSIGNED DEFAULT NULL');
    $projectIndexes=$pdo->query("SHOW INDEX FROM projects")->fetchAll(PDO::FETCH_COLUMN,2);
    if(!in_array('idx_projects_team_id',$projectIndexes,true)){
        $pdo->exec("ALTER TABLE projects ADD INDEX idx_projects_team_id (team_id)");
    }
    $teamProjectForeignKey=$pdo->prepare("SELECT CONSTRAINT_NAME FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='projects' AND COLUMN_NAME='team_id' AND REFERENCED_TABLE_NAME='teams' LIMIT 1");
    $teamProjectForeignKey->execute();
    if(!$teamProjectForeignKey->fetchColumn()){
        $invalidTeamProjects=(int)$pdo->query('SELECT COUNT(*) FROM projects p LEFT JOIN teams t ON t.id=p.team_id WHERE p.team_id IS NOT NULL AND t.id IS NULL')->fetchColumn();
        if($invalidTeamProjects>0)throw new RuntimeException('Projects contain team IDs that do not exist; correct these rows before enabling team project links.');
        $pdo->exec('ALTER TABLE projects ADD CONSTRAINT fk_projects_team_id FOREIGN KEY (team_id) REFERENCES teams(id) ON DELETE SET NULL');
    }
    $ensureColumn('teams','team_status',"VARCHAR(24) NOT NULL DEFAULT 'Active'");
    $ensureColumn('teams','visibility',"VARCHAR(16) NOT NULL DEFAULT 'Public'");
    $ensureColumn('tasks','completed_at','DATETIME DEFAULT NULL');
    $pdo->exec("UPDATE tasks SET completed_at=updated_at WHERE status='Completed' AND completed_at IS NULL");
    $privateDirectory=__DIR__.DIRECTORY_SEPARATOR.'storage'.DIRECTORY_SEPARATOR.'private';
    if(!is_dir($privateDirectory)&&!mkdir($privateDirectory,0700,true)&&!is_dir($privateDirectory)){
        throw new RuntimeException('Could not create private application storage.');
    }
    $privateRules="<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder allow,deny\nDeny from all\n</IfModule>\n";
    $rulesPath=$privateDirectory.DIRECTORY_SEPARATOR.'.htaccess';
    if(!is_file($rulesPath)&&file_put_contents($rulesPath,$privateRules,LOCK_EX)===false){
        throw new RuntimeException('Could not protect private application storage from web access.');
    }
    $encryptionKeyPath=$privateDirectory.DIRECTORY_SEPARATOR.'encryption.key';
    if(!is_file($encryptionKeyPath)&&file_put_contents($encryptionKeyPath,random_bytes(32),LOCK_EX)!==32){
        throw new RuntimeException('Could not create the private encryption key used for encrypted backups.');
    }
    echo '<!doctype html><meta charset="utf-8"><title>Setup complete</title>';
    echo '<main style="font-family:sans-serif;max-width:680px;margin:80px auto"><h1>Database setup complete</h1>';
    echo '<p>The <strong>student_collaborator</strong> database, settings tables, and private application storage are ready.</p>';
    echo '<p><a href="index.php">Open Student Collaborator</a></p>';
    echo '<p>To designate a trusted reviewer, create their account and set <code>account_role</code> to <code>Admin</code> in phpMyAdmin.</p></main>';
} catch (Throwable $e) {
    http_response_code(500);
    echo '<main style="font-family:sans-serif;max-width:680px;margin:80px auto"><h1>Setup failed</h1>';
    echo '<p>' . htmlspecialchars($e->getMessage(),ENT_QUOTES,'UTF-8') . '</p>';
    echo '<p>Ensure MySQL is running in XAMPP, then reload this page.</p></main>';
}
