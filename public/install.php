<?php
declare(strict_types=1);
// Installer: checks environment; writes config/config.php once (MySQL), then lock by deleting this file.
$root=dirname(__DIR__); $configFile=$root.'/config/config.php'; $msg='';
$checks=['PHP >= 8.1'=>version_compare(PHP_VERSION,'8.1','>='),'pdo_mysql'=>extension_loaded('pdo_mysql'),
 'pdo_sqlite (demo)'=>extension_loaded('pdo_sqlite'),'zip'=>extension_loaded('zip'),'openssl'=>extension_loaded('openssl'),
 'mbstring'=>extension_loaded('mbstring'),'fileinfo'=>extension_loaded('fileinfo'),
 'storage/private writable'=>is_writable($root.'/storage/private')||@mkdir($root.'/storage/private',0775,true)];
if(is_file($configFile)) $msg='config/config.php already exists — installer locked. Delete public/install.php now.';
elseif(($_SERVER['REQUEST_METHOD']??'GET')==='POST'){
  $cfg=['app_name'=>trim((string)($_POST['app_name']??'FormCraft'))?:'FormCraft','driver'=>'mysql',
    'db_host'=>trim((string)($_POST['db_host']??'127.0.0.1')),'db_port'=>(int)($_POST['db_port']??3306),
    'db_name'=>trim((string)($_POST['db_name']??'')),'db_user'=>trim((string)($_POST['db_user']??'')),
    'db_pass'=>(string)($_POST['db_pass']??''),'demo_mode'=>false,'base_url'=>trim((string)($_POST['base_url']??'')),
    'mail_from'=>''];
  try{ $pdo=new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',$cfg['db_host'],$cfg['db_port'],$cfg['db_name']),$cfg['db_user'],$cfg['db_pass']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    if(file_put_contents($configFile,"<?php\nreturn ".var_export($cfg,true).";\n")===false) throw new RuntimeException('Could not write config/config.php (check permissions).');
    require $root.'/app/bootstrap.php'; db(); // creates tables
    $msg='Installed. Tables created. DELETE public/install.php, then register — first user becomes admin.';
  }catch(Throwable $ex){ $msg='Install failed: '.$ex->getMessage(); }
}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Install</title><link rel="stylesheet" href="assets/style.css"></head><body><main>
<h1>Install — Online Form Builder</h1>
<p>Email notifications are NOT connected in this build (labeled in settings); webhook POST is available per form.</p>
<?php if($msg) echo '<div class="flash">'.htmlspecialchars($msg,ENT_QUOTES,'UTF-8').'</div>'; ?>
<ul><?php foreach($checks as $k=>$v) echo '<li>'.htmlspecialchars($k).': '.($v?'OK':'MISSING').'</li>'; ?></ul>
<p>Without config, the app runs in labeled SQLite DEMO mode. For production, create a MySQL database/user, submit below, then delete this file. Point the document root at <code>public/</code>.</p>
<?php if(!is_file($configFile)): ?><form method="post">
<label>App name<input name="app_name" value="FormCraft"></label>
<label>DB host<input name="db_host" value="127.0.0.1"></label><label>DB port<input name="db_port" value="3306"></label>
<label>DB name<input name="db_name" required></label><label>DB user<input name="db_user" required></label>
<label>DB password<input type="password" name="db_pass"></label>
<label>Base URL (optional)<input name="base_url" placeholder="https://example.com"></label>
<button class="btn">Install (MySQL)</button></form><?php endif; ?>
</main></body></html>
