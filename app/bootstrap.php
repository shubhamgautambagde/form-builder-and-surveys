<?php
declare(strict_types=1);
/* 038 Online Form Builder — Core PHP + MySQL (SQLite DEMO fallback, no config).
   Email notifications NOT connected (labeled). Webhook POST is implemented
   (HMAC-signed) but only fires if the owner sets a webhook URL. */
define('APP_ROOT', dirname(__DIR__));

function app_config(): array {
    static $cfg=null; if($cfg!==null) return $cfg;
    $d=['app_name'=>'FormCraft','driver'=>'sqlite','sqlite_path'=>APP_ROOT.'/storage/demo.sqlite',
      'db_host'=>'127.0.0.1','db_port'=>3306,'db_name'=>'','db_user'=>'','db_pass'=>'','demo_mode'=>true,'base_url'=>'','mail_from'=>''];
    $f=APP_ROOT.'/config/config.php';
    if(is_file($f)){ $l=require $f; if(is_array($l)) $d=array_merge($d,$l);
        if(($d['driver']??'')==='mysql') $d['demo_mode']=(bool)($l['demo_mode']??false); }
    if(getenv('APP_SQLITE_PATH')){ $d['driver']='sqlite'; $d['sqlite_path']=getenv('APP_SQLITE_PATH'); $d['demo_mode']=true; }
    if(getenv('APP_STORAGE_PRIVATE')) $d['storage_private']=getenv('APP_STORAGE_PRIVATE');
    return $cfg=$d;
}
function cfg(string $k,$def=null){ $c=app_config(); return $c[$k]??$def; }
function is_demo(): bool { return (bool)cfg('demo_mode',true); }
function storage_dir(): string { $d=(string)cfg('storage_private',APP_ROOT.'/storage/private'); if(!is_dir($d)) mkdir($d,0775,true); return $d; }
function db(): PDO {
    static $pdo=null; if($pdo) return $pdo; $c=app_config();
    if(($c['driver']??'sqlite')==='mysql')
        $pdo=new PDO(sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4',$c['db_host'],(int)$c['db_port'],$c['db_name']),$c['db_user'],$c['db_pass']);
    else { $dir=dirname((string)$c['sqlite_path']); if(!is_dir($dir)) mkdir($dir,0775,true);
        $pdo=new PDO('sqlite:'.$c['sqlite_path']); $pdo->exec('PRAGMA foreign_keys=ON'); }
    $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
    $pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES,false);
    create_tables($pdo); return $pdo;
}
function driver(PDO $p): string { return (string)$p->getAttribute(PDO::ATTR_DRIVER_NAME); }
function create_tables(PDO $pdo): void {
    $my=driver($pdo)==='mysql'; $id=$my?'INT UNSIGNED AUTO_INCREMENT PRIMARY KEY':'INTEGER PRIMARY KEY AUTOINCREMENT';
    $eng=$my?' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4':'';
    $t=[
    "users(id $id,name VARCHAR(120) NOT NULL,email VARCHAR(190) NOT NULL UNIQUE,password_hash VARCHAR(255) NOT NULL,is_admin INT NOT NULL DEFAULT 0,is_active INT NOT NULL DEFAULT 1,created_at VARCHAR(19) NOT NULL,updated_at VARCHAR(19) NOT NULL)",
    "password_resets(id $id,user_id INT NOT NULL,token_hash VARCHAR(64) NOT NULL,expires_at VARCHAR(19) NOT NULL,used_at VARCHAR(19) NULL,created_at VARCHAR(19) NOT NULL)",
    "login_attempts(id $id,email VARCHAR(190) NOT NULL,ip_hash VARCHAR(64) NOT NULL DEFAULT '',success INT NOT NULL DEFAULT 0,created_at VARCHAR(19) NOT NULL)",
    "audit_logs(id $id,actor_id INT NULL,action VARCHAR(80) NOT NULL,detail VARCHAR(255) NOT NULL DEFAULT '',created_at VARCHAR(19) NOT NULL)",
    "forms(id $id,owner_id INT NOT NULL,title VARCHAR(200) NOT NULL,description TEXT NOT NULL,slug VARCHAR(120) NOT NULL UNIQUE,status VARCHAR(20) NOT NULL DEFAULT 'draft',opens_at VARCHAR(19) NULL,closes_at VARCHAR(19) NULL,response_cap INT NOT NULL DEFAULT 0,thank_you VARCHAR(500) NOT NULL DEFAULT 'Thank you! Your response was recorded.',redirect_url VARCHAR(500) NOT NULL DEFAULT '',allow_multiple INT NOT NULL DEFAULT 1,theme_color VARCHAR(9) NOT NULL DEFAULT '#6d28d9',logo_text VARCHAR(80) NOT NULL DEFAULT '',notify_email VARCHAR(190) NOT NULL DEFAULT '',webhook_url VARCHAR(500) NOT NULL DEFAULT '',webhook_secret VARCHAR(120) NOT NULL DEFAULT '',views INT NOT NULL DEFAULT 0,created_at VARCHAR(19) NOT NULL,updated_at VARCHAR(19) NOT NULL)",
    "form_fields(id $id,form_id INT NOT NULL,position INT NOT NULL,type VARCHAR(30) NOT NULL,label VARCHAR(200) NOT NULL,help_text VARCHAR(500) NOT NULL DEFAULT '',placeholder VARCHAR(200) NOT NULL DEFAULT '',required INT NOT NULL DEFAULT 0,options_json TEXT NOT NULL,validation_json TEXT NOT NULL,created_at VARCHAR(19) NOT NULL,updated_at VARCHAR(19) NOT NULL)",
    "submissions(id $id,form_id INT NOT NULL,data_json TEXT NOT NULL,ip_hash VARCHAR(64) NOT NULL DEFAULT '',user_agent VARCHAR(500) NOT NULL DEFAULT '',is_read INT NOT NULL DEFAULT 0,is_starred INT NOT NULL DEFAULT 0,created_at VARCHAR(19) NOT NULL)",
    "attachments(id $id,submission_id INT NOT NULL,field_id INT NOT NULL,original_name VARCHAR(255) NOT NULL,stored_name VARCHAR(120) NOT NULL,mime VARCHAR(100) NOT NULL,size INT NOT NULL,created_at VARCHAR(19) NOT NULL)",
    "webhook_logs(id $id,form_id INT NOT NULL,submission_id INT NULL,url VARCHAR(500) NOT NULL,status_code INT NOT NULL DEFAULT 0,detail VARCHAR(255) NOT NULL DEFAULT '',created_at VARCHAR(19) NOT NULL)",
    "settings(id $id,skey VARCHAR(80) NOT NULL UNIQUE,svalue TEXT NOT NULL)",
    ];
    foreach($t as $s) $pdo->exec("CREATE TABLE IF NOT EXISTS $s$eng");
    foreach([['idx_forms_owner','forms','owner_id,status'],['idx_fields_form','form_fields','form_id,position'],['idx_subs_form','submissions','form_id,created_at'],['idx_attach_sub','attachments','submission_id']] as [$n,$tb,$cols]){
        if($my){ $q=$pdo->prepare("SELECT COUNT(*) c FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND INDEX_NAME=?"); $q->execute([$n]); if(!(int)$q->fetch()['c']) $pdo->exec("CREATE INDEX $n ON $tb($cols)"); }
        else $pdo->exec("CREATE INDEX IF NOT EXISTS $n ON $tb($cols)");
    }
}
function now(): string { return gmdate('Y-m-d H:i:s'); }
function e($v): string { return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8'); }
function q(string $sql,array $a=[]): PDOStatement { $s=db()->prepare($sql); $s->execute($a); return $s; }
function one(string $sql,array $a=[]): ?array { $r=q($sql,$a)->fetch(); return $r?:null; }
function all_rows(string $sql,array $a=[]): array { return q($sql,$a)->fetchAll(); }
function audit(?int $actor,string $action,string $detail=''): void { try{ q('INSERT INTO audit_logs(actor_id,action,detail,created_at) VALUES(?,?,?,?)',[$actor,$action,mb_substr($detail,0,255),now()]); }catch(Throwable){} }
function ip_hash(): string { return hash('sha256','ip:'.(string)($_SERVER['REMOTE_ADDR']??'127.0.0.1')); }
function start_session(): void {
    if(session_status()===PHP_SESSION_ACTIVE) return;
    $https=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off');
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>$https,'httponly'=>true,'samesite'=>'Lax']);
    session_name('formcraft_sess'); session_start();
}
function csrf_token(): string { start_session(); if(empty($_SESSION['csrf'])) $_SESSION['csrf']=bin2hex(random_bytes(32)); return $_SESSION['csrf']; }
function csrf_field(): string { return '<input type="hidden" name="_csrf" value="'.e(csrf_token()).'">'; }
function csrf_ok(): bool { start_session(); return isset($_POST['_csrf'],$_SESSION['csrf'])&&hash_equals((string)$_SESSION['csrf'],(string)$_POST['_csrf']); }
function flash(string $m,string $type='ok'): void { start_session(); $_SESSION['flash'][]=[$type,$m]; }
function flashes(): array { start_session(); $f=$_SESSION['flash']??[]; unset($_SESSION['flash']); return $f; }
function current_user(): ?array { start_session(); if(empty($_SESSION['uid'])) return null;
    return one('SELECT * FROM users WHERE id=? AND is_active=1',[(int)$_SESSION['uid']]); }
function require_login(): array { $u=current_user(); if(!$u){ header('Location: ?r=login'); exit; } return $u; }
function register_user(string $name,string $email,string $pass): array {
    $name=trim($name); $email=strtolower(trim($email));
    if(mb_strlen($name)<2) return [false,'Name is too short.'];
    if(!filter_var($email,FILTER_VALIDATE_EMAIL)) return [false,'Enter a valid email.'];
    if(strlen($pass)<8) return [false,'Password must be at least 8 characters.'];
    if(one('SELECT id FROM users WHERE email=?',[$email])) return [false,'An account with this email already exists.'];
    $first=(int)(one('SELECT COUNT(*) c FROM users')['c']??0)===0;
    q('INSERT INTO users(name,email,password_hash,is_admin,created_at,updated_at) VALUES(?,?,?,?,?,?)',
      [$name,$email,password_hash($pass,PASSWORD_DEFAULT),$first?1:0,now(),now()]);
    $id=(int)db()->lastInsertId(); audit($id,'user.register',$email);
    return [true,one('SELECT * FROM users WHERE id=?',[$id])];
}
function attempt_login(string $email,string $pass): array {
    $email=strtolower(trim($email));
    $since=gmdate('Y-m-d H:i:s',time()-900);
    if((int)(one('SELECT COUNT(*) c FROM login_attempts WHERE email=? AND success=0 AND created_at>=?',[$email,$since])['c']??0)>=8)
        return [false,'Too many failed attempts. Try again in 15 minutes.'];
    $u=one('SELECT * FROM users WHERE email=?',[$email]);
    $ok=$u&&(int)$u['is_active']===1&&password_verify($pass,(string)$u['password_hash']);
    q('INSERT INTO login_attempts(email,ip_hash,success,created_at) VALUES(?,?,?,?)',[$email,ip_hash(),$ok?1:0,now()]);
    return $ok?[true,$u]:[false,'Invalid email or password.'];
}

/* ---------- forms domain ---------- */
const FIELD_TYPES=['text'=>'Short text','textarea'=>'Long text','email'=>'Email','phone'=>'Phone','number'=>'Number',
  'date'=>'Date','dropdown'=>'Dropdown','radio'=>'Radio choice','checkboxes'=>'Checkboxes','yesno'=>'Yes / No',
  'rating'=>'Rating (stars)','file'=>'File upload','hidden'=>'Hidden field','heading'=>'Section heading'];
const RESERVED_SLUGS=['admin','login','register','dashboard','api','form','forms','public','install','home','pricing','faq','privacy','terms','embed','f'];
function slugify(string $s): string {
    $s=strtolower(trim($s)); $s=preg_replace('/[^a-z0-9]+/','-',$s)??''; $s=trim($s,'-');
    return mb_substr($s!==''?$s:'form',0,100);
}
function unique_slug(string $base,?int $excludeFormId=null): string {
    $slug=slugify($base); if(in_array($slug,RESERVED_SLUGS,true)) $slug.='-form';
    $candidate=$slug; $i=2;
    while(true){ $row=one('SELECT id FROM forms WHERE slug=?',[$candidate]);
        if(!$row||($excludeFormId&&(int)$row['id']===$excludeFormId)) return $candidate;
        $candidate=$slug.'-'.$i; $i++; }
}
function create_form(int $ownerId,string $title,string $description='',string $slug=''): array {
    $title=trim($title); if($title==='') return [false,'Title is required.'];
    $finalSlug=unique_slug($slug!==''?$slug:$title);
    q('INSERT INTO forms(owner_id,title,description,slug,created_at,updated_at) VALUES(?,?,?,?,?,?)',
      [$ownerId,$title,$description,$finalSlug,now(),now()]);
    $id=(int)db()->lastInsertId(); audit($ownerId,'form.create',$finalSlug);
    return [true,one('SELECT * FROM forms WHERE id=?',[$id])];
}
function owned_form(int $ownerId,int $formId): ?array { return one('SELECT * FROM forms WHERE id=? AND owner_id=?',[$formId,$ownerId]); }
function form_fields(int $formId): array { return all_rows('SELECT * FROM form_fields WHERE form_id=? ORDER BY position,id',[$formId]); }
function field_options(array $f): array { $o=json_decode((string)$f['options_json'],true); return is_array($o)?$o:[]; }
function field_validation(array $f): array { $v=json_decode((string)$f['validation_json'],true); return is_array($v)?$v:[]; }

/** Validate + normalise a field definition. Returns [true, clean] or [false,error]. */
function clean_field_def(array $in): array {
    $type=(string)($in['type']??'text');
    if(!isset(FIELD_TYPES[$type])) return [false,'Unknown field type.'];
    $label=trim((string)($in['label']??''));
    if($label===''&&$type!=='hidden') return [false,'Field label is required.'];
    if($type==='hidden'&&$label==='') $label='hidden';
    $options=[];
    if(in_array($type,['dropdown','radio','checkboxes'],true)){
        $raw=$in['options']??[];
        if(is_string($raw)) $raw=preg_split('/\r\n|\r|\n/',$raw)?:[];
        foreach((array)$raw as $o){ $o=trim((string)$o); if($o!=='') $options[]=mb_substr($o,0,200); }
        if(!$options) return [false,'Choice fields need at least one option (one per line).'];
    }
    $v=[];
    foreach(['min_len','max_len'] as $k) if(isset($in[$k])&&$in[$k]!==''&&is_numeric($in[$k])) $v[$k]=max(0,(int)$in[$k]);
    foreach(['min_val','max_val'] as $k) if(isset($in[$k])&&$in[$k]!==''&&is_numeric($in[$k])) $v[$k]=(float)$in[$k];
    if(isset($v['min_len'],$v['max_len'])&&$v['min_len']>$v['max_len']) return [false,'Min length exceeds max length.'];
    if(isset($v['min_val'],$v['max_val'])&&$v['min_val']>$v['max_val']) return [false,'Min value exceeds max value.'];
    $pattern=trim((string)($in['pattern']??''));
    if($pattern!==''){
        if(strlen($pattern)>200) return [false,'Pattern too long (max 200 chars).'];
        // safe handling: must compile, no nested-quantifier bombs (basic guard)
        if(@preg_match('/'.str_replace('/','\/',$pattern).'/','')===false) return [false,'Invalid regex pattern.'];
        if(preg_match('/(\([^)]*[+*][^)]*\))[+*]/',$pattern)) return [false,'Pattern rejected: nested quantifiers are not allowed.'];
        $v['pattern']=$pattern;
    }
    if($type==='file'){
        $v['max_mb']=max(1,min(10,(int)($in['max_mb']??5)));
        $exts=array_filter(array_map(fn($x)=>strtolower(trim($x)),explode(',',(string)($in['allowed_exts']??'pdf,png,jpg,jpeg,txt'))));
        $exts=array_values(array_intersect($exts,['pdf','png','jpg','jpeg','txt','csv','doc','docx','xls','xlsx']));
        $v['allowed_exts']=$exts?:['pdf','png','jpg','jpeg','txt'];
    }
    if($type==='hidden') $v['default']=mb_substr((string)($in['default_value']??''),0,500);
    return [true,['type'=>$type,'label'=>mb_substr($label,0,200),
      'help_text'=>mb_substr(trim((string)($in['help_text']??'')),0,500),
      'placeholder'=>mb_substr(trim((string)($in['placeholder']??'')),0,200),
      'required'=>!empty($in['required'])&&!in_array($type,['heading','hidden'],true)?1:0,
      'options'=>$options,'validation'=>$v]];
}
function add_field(int $ownerId,int $formId,array $in): array {
    if(!owned_form($ownerId,$formId)) return [false,'Form not found.'];
    [$ok,$clean]=clean_field_def($in); if(!$ok) return [false,$clean];
    $pos=(int)(one('SELECT COALESCE(MAX(position),0) m FROM form_fields WHERE form_id=?',[$formId])['m']??0)+1;
    q('INSERT INTO form_fields(form_id,position,type,label,help_text,placeholder,required,options_json,validation_json,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)',
      [$formId,$pos,$clean['type'],$clean['label'],$clean['help_text'],$clean['placeholder'],$clean['required'],
       json_encode($clean['options']),json_encode($clean['validation']),now(),now()]);
    return [true,(int)db()->lastInsertId()];
}
function update_field(int $ownerId,int $fieldId,array $in): array {
    $f=one('SELECT ff.* FROM form_fields ff JOIN forms fm ON fm.id=ff.form_id WHERE ff.id=? AND fm.owner_id=?',[$fieldId,$ownerId]);
    if(!$f) return [false,'Field not found.'];
    [$ok,$clean]=clean_field_def($in); if(!$ok) return [false,$clean];
    q('UPDATE form_fields SET type=?,label=?,help_text=?,placeholder=?,required=?,options_json=?,validation_json=?,updated_at=? WHERE id=?',
      [$clean['type'],$clean['label'],$clean['help_text'],$clean['placeholder'],$clean['required'],
       json_encode($clean['options']),json_encode($clean['validation']),now(),$fieldId]);
    return [true,'Field updated.'];
}
function move_field(int $ownerId,int $fieldId,int $dir): array {
    $f=one('SELECT ff.* FROM form_fields ff JOIN forms fm ON fm.id=ff.form_id WHERE ff.id=? AND fm.owner_id=?',[$fieldId,$ownerId]);
    if(!$f) return [false,'Field not found.'];
    $other=one('SELECT * FROM form_fields WHERE form_id=? AND position '.($dir<0?'<':' >').' ? ORDER BY position '.($dir<0?'DESC':'ASC').' LIMIT 1',
        [(int)$f['form_id'],(int)$f['position']]);
    if(!$other) return [true,'Already at the '.($dir<0?'top':'bottom').'.'];
    q('UPDATE form_fields SET position=? WHERE id=?',[(int)$other['position'],$fieldId]);
    q('UPDATE form_fields SET position=? WHERE id=?',[(int)$f['position'],(int)$other['id']]);
    return [true,'Moved.'];
}
function duplicate_field(int $ownerId,int $fieldId): array {
    $f=one('SELECT ff.* FROM form_fields ff JOIN forms fm ON fm.id=ff.form_id WHERE ff.id=? AND fm.owner_id=?',[$fieldId,$ownerId]);
    if(!$f) return [false,'Field not found.'];
    $pos=(int)(one('SELECT COALESCE(MAX(position),0) m FROM form_fields WHERE form_id=?',[(int)$f['form_id']])['m']??0)+1;
    q('INSERT INTO form_fields(form_id,position,type,label,help_text,placeholder,required,options_json,validation_json,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?)',
      [(int)$f['form_id'],$pos,$f['type'],$f['label'].' (copy)',$f['help_text'],$f['placeholder'],(int)$f['required'],$f['options_json'],$f['validation_json'],now(),now()]);
    return [true,(int)db()->lastInsertId()];
}
function delete_field(int $ownerId,int $fieldId): array {
    $f=one('SELECT ff.id FROM form_fields ff JOIN forms fm ON fm.id=ff.form_id WHERE ff.id=? AND fm.owner_id=?',[$fieldId,$ownerId]);
    if(!$f) return [false,'Field not found.'];
    q('DELETE FROM form_fields WHERE id=?',[$fieldId]); return [true,'Field deleted.'];
}
function valid_http_url(string $url): bool {
    if($url==='') return true;
    $p=parse_url($url);
    return $p&&in_array(strtolower((string)($p['scheme']??'')),['http','https'],true)&&!empty($p['host']);
}
function update_form_settings(int $ownerId,int $formId,array $in): array {
    $form=owned_form($ownerId,$formId); if(!$form) return [false,'Form not found.'];
    $title=trim((string)($in['title']??'')); if($title==='') return [false,'Title is required.'];
    $redirect=trim((string)($in['redirect_url']??''));
    if(!valid_http_url($redirect)) return [false,'Redirect URL must be http(s).'];
    $webhook=trim((string)($in['webhook_url']??''));
    if(!valid_http_url($webhook)) return [false,'Webhook URL must be http(s).'];
    $theme=(string)($in['theme_color']??'#6d28d9');
    if(!preg_match('/^#[0-9a-fA-F]{6}$/',$theme)) $theme='#6d28d9';
    $slug=unique_slug((string)($in['slug']??$form['slug']),$formId);
    $opens=trim((string)($in['opens_at']??''))?:null; $closes=trim((string)($in['closes_at']??''))?:null;
    foreach([$opens,$closes] as $d) if($d!==null&&strtotime($d)===false) return [false,'Invalid open/close date.'];
    if($opens&&$closes&&strtotime($opens)>strtotime($closes)) return [false,'Open date is after close date.'];
    $status=in_array(($in['status']??'draft'),['draft','published'],true)?$in['status']:'draft';
    q('UPDATE forms SET title=?,description=?,slug=?,status=?,opens_at=?,closes_at=?,response_cap=?,thank_you=?,redirect_url=?,allow_multiple=?,theme_color=?,logo_text=?,notify_email=?,webhook_url=?,webhook_secret=?,updated_at=? WHERE id=?',
      [$title,(string)($in['description']??''),$slug,$status,
       $opens?gmdate('Y-m-d H:i:s',strtotime($opens)):null,$closes?gmdate('Y-m-d H:i:s',strtotime($closes)):null,
       max(0,(int)($in['response_cap']??0)),mb_substr(trim((string)($in['thank_you']??'Thank you!')),0,500),
       $redirect,!empty($in['allow_multiple'])?1:0,$theme,mb_substr(trim((string)($in['logo_text']??'')),0,80),
       mb_substr(trim((string)($in['notify_email']??'')),0,190),$webhook,
       mb_substr(trim((string)($in['webhook_secret']??'')),0,120),now(),$formId]);
    audit($ownerId,'form.update',$slug);
    return [true,owned_form($ownerId,$formId)];
}
/** Is the form open for public submissions right now? [bool, reason] */
function form_open_state(array $form): array {
    if($form['status']!=='published') return [false,'This form is not published.'];
    $t=time();
    if($form['opens_at']&&strtotime((string)$form['opens_at'])>$t) return [false,'This form opens at '.$form['opens_at'].' UTC.'];
    if($form['closes_at']&&strtotime((string)$form['closes_at'])<$t) return [false,'This form closed at '.$form['closes_at'].' UTC.'];
    if((int)$form['response_cap']>0){
        $c=(int)one('SELECT COUNT(*) c FROM submissions WHERE form_id=?',[(int)$form['id']])['c'];
        if($c>=(int)$form['response_cap']) return [false,'This form has reached its response limit.'];
    }
    return [true,''];
}
/** Server-side validation mirroring builder rules. $input: fieldId=>value, $files: fieldId=>$_FILES entry.
    Returns [errors(fieldId=>msg), clean(fieldId=>value; file fields => ['file'=>...] marker)]. */
function validate_submission(array $fields,array $input,array $files=[]): array {
    $errors=[]; $clean=[];
    foreach($fields as $f){
        $id=(int)$f['id']; $type=$f['type']; $v=field_validation($f); $opts=field_options($f);
        if($type==='heading') continue;
        if($type==='hidden'){ $clean[$id]=(string)($v['default']??''); continue; }
        if($type==='file'){
            $file=$files[$id]??null; $has=$file&&($file['error']??UPLOAD_ERR_NO_FILE)===UPLOAD_ERR_OK;
            if(!$has){ if((int)$f['required']) $errors[$id]=$f['label'].' is required.'; $clean[$id]=''; continue; }
            $ext=strtolower(pathinfo((string)$file['name'],PATHINFO_EXTENSION));
            $allowed=$v['allowed_exts']??['pdf','png','jpg','jpeg','txt'];
            if(!in_array($ext,$allowed,true)){ $errors[$id]=$f['label'].': file type .'.$ext.' not allowed.'; continue; }
            $maxMb=(int)($v['max_mb']??5);
            if((int)$file['size']>$maxMb*1024*1024){ $errors[$id]=$f['label'].': file exceeds '.$maxMb.' MB.'; continue; }
            $mime=(string)(new finfo(FILEINFO_MIME_TYPE))->file((string)$file['tmp_name']);
            $bad=['application/x-executable','application/x-php','text/x-php','application/x-sh'];
            if(in_array($mime,$bad,true)){ $errors[$id]=$f['label'].': file content rejected.'; continue; }
            $clean[$id]=['file'=>true,'original'=>basename((string)$file['name']),'mime'=>$mime,'size'=>(int)$file['size'],'ext'=>$ext];
            continue;
        }
        $raw=$input[$id]??($input[(string)$id]??null);
        if($type==='checkboxes'){
            $vals=is_array($raw)?array_map(fn($x)=>trim((string)$x),$raw):[];
            $vals=array_values(array_filter($vals,fn($x)=>$x!==''));
            foreach($vals as $x) if(!in_array($x,$opts,true)){ $errors[$id]=$f['label'].': invalid option.'; break; }
            if(!isset($errors[$id])&&(int)$f['required']&&!$vals) $errors[$id]=$f['label'].' is required.';
            $clean[$id]=$vals; continue;
        }
        $val=is_array($raw)?'':trim((string)($raw??''));
        if($val===''){ if((int)$f['required']) $errors[$id]=$f['label'].' is required.'; $clean[$id]=''; continue; }
        switch($type){
            case 'email': if(!filter_var($val,FILTER_VALIDATE_EMAIL)) $errors[$id]=$f['label'].': enter a valid email.'; break;
            case 'phone': if(!preg_match('/^\+?[0-9][0-9 \-()]{6,19}$/',$val)) $errors[$id]=$f['label'].': enter a valid phone number.'; break;
            case 'number':
                if(!is_numeric($val)) $errors[$id]=$f['label'].': enter a number.';
                else { $n=(float)$val;
                    if(isset($v['min_val'])&&$n<$v['min_val']) $errors[$id]=$f['label'].' must be at least '.$v['min_val'].'.';
                    if(isset($v['max_val'])&&$n>$v['max_val']) $errors[$id]=$f['label'].' must be at most '.$v['max_val'].'.'; }
                break;
            case 'date': $d=DateTimeImmutable::createFromFormat('Y-m-d',$val);
                if(!$d||$d->format('Y-m-d')!==$val) $errors[$id]=$f['label'].': enter a valid date.'; break;
            case 'dropdown': case 'radio':
                if(!in_array($val,$opts,true)) $errors[$id]=$f['label'].': invalid option.'; break;
            case 'yesno': if(!in_array(strtolower($val),['yes','no'],true)) $errors[$id]=$f['label'].': choose yes or no.';
                else $val=ucfirst(strtolower($val)); break;
            case 'rating': if(!preg_match('/^[1-5]$/',$val)) $errors[$id]=$f['label'].': rating must be 1–5.'; break;
        }
        if(!isset($errors[$id])&&in_array($type,['text','textarea','email','phone'],true)){
            $len=mb_strlen($val);
            if(isset($v['min_len'])&&$len<$v['min_len']) $errors[$id]=$f['label'].' must be at least '.$v['min_len'].' characters.';
            if(isset($v['max_len'])&&$len>$v['max_len']) $errors[$id]=$f['label'].' must be at most '.$v['max_len'].' characters.';
            if(!isset($errors[$id])&&!empty($v['pattern'])){
                $res=@preg_match('/'.str_replace('/','\/',(string)$v['pattern']).'/u',$val);
                if($res!==1) $errors[$id]=$f['label'].': format is invalid.';
            }
        }
        $clean[$id]=$val;
    }
    return [$errors,$clean];
}
function submission_rate_limited(int $formId): bool {
    $since=gmdate('Y-m-d H:i:s',time()-3600);
    $c=(int)one('SELECT COUNT(*) c FROM submissions WHERE form_id=? AND ip_hash=? AND created_at>=?',[$formId,ip_hash(),$since])['c'];
    return $c>=20;
}
/** Full public submission. $meta: honeypot, rendered_at (unix). Returns [true, submissionId] or [false, errors|msg]. */
function submit_form(array $form,array $input,array $files,array $meta=[]): array {
    [$open,$why]=form_open_state($form); if(!$open) return [false,$why];
    if(!empty($meta['honeypot'])) return [false,'Submission rejected (anti-spam).'];
    $rendered=(int)($meta['rendered_at']??0);
    if($rendered>0){ $age=time()-$rendered;
        if($age<2) return [false,'Submission rejected (submitted too fast).'];
        if($age>7200) return [false,'Form session expired. Reload and retry.']; }
    if(submission_rate_limited((int)$form['id'])) return [false,'Too many submissions. Try again later.'];
    $fields=form_fields((int)$form['id']);
    [$errors,$clean]=validate_submission($fields,$input,$files);
    if($errors) return [false,$errors];
    // store files first (private, random names)
    $storedFiles=[];
    foreach($clean as $fid=>$val){
        if(is_array($val)&&!empty($val['file'])){
            $stored=bin2hex(random_bytes(16)).'.'.$val['ext'];
            $src=(string)$files[$fid]['tmp_name'];
            if(!@copy($src,storage_dir().'/'.$stored)&&!@move_uploaded_file($src,storage_dir().'/'.$stored)){
                foreach($storedFiles as $sf) @unlink(storage_dir().'/'.$sf['stored']);
                return [false,'Could not store uploaded file.'];
            }
            $storedFiles[$fid]=['stored'=>$stored,'original'=>$val['original'],'mime'=>$val['mime'],'size'=>$val['size']];
            $clean[$fid]=$val['original'];
        }
    }
    q('INSERT INTO submissions(form_id,data_json,ip_hash,user_agent,created_at) VALUES(?,?,?,?,?)',
      [(int)$form['id'],json_encode($clean),ip_hash(),mb_substr((string)($_SERVER['HTTP_USER_AGENT']??'cli'),0,500),now()]);
    $subId=(int)db()->lastInsertId();
    foreach($storedFiles as $fid=>$sf)
        q('INSERT INTO attachments(submission_id,field_id,original_name,stored_name,mime,size,created_at) VALUES(?,?,?,?,?,?,?)',
          [$subId,(int)$fid,$sf['original'],$sf['stored'],$sf['mime'],$sf['size'],now()]);
    if(trim((string)$form['webhook_url'])!=='') send_webhook($form,$subId,$clean);
    return [true,$subId];
}
function webhook_signature(string $secret,string $body): string { return 'sha256='.hash_hmac('sha256',$body,$secret); }
function send_webhook(array $form,int $subId,array $data): array {
    $url=(string)$form['webhook_url'];
    $body=json_encode(['event'=>'form.submission','form_slug'=>$form['slug'],'submission_id'=>$subId,'data'=>$data,'created_at'=>now()]);
    $headers="Content-Type: application/json\r\n";
    if(trim((string)$form['webhook_secret'])!=='') $headers.='X-Signature: '.webhook_signature((string)$form['webhook_secret'],$body)."\r\n";
    // SSRF guard: reject localhost / private IP literals
    $host=strtolower((string)parse_url($url,PHP_URL_HOST));
    if($host==='localhost'||(filter_var($host,FILTER_VALIDATE_IP)&&!filter_var($host,FILTER_VALIDATE_IP,FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))){
        q('INSERT INTO webhook_logs(form_id,submission_id,url,status_code,detail,created_at) VALUES(?,?,?,?,?,?)',
          [(int)$form['id'],$subId,$url,0,'Blocked: private/localhost destination',now()]);
        return [false,'Blocked private destination'];
    }
    $ctx=stream_context_create(['http'=>['method'=>'POST','header'=>$headers,'content'=>$body,'timeout'=>3,'ignore_errors'=>true]]);
    $resp=@file_get_contents($url,false,$ctx);
    $code=0; foreach(($http_response_header??[]) as $h) if(preg_match('#^HTTP/\S+ (\d+)#',$h,$m)) $code=(int)$m[1];
    q('INSERT INTO webhook_logs(form_id,submission_id,url,status_code,detail,created_at) VALUES(?,?,?,?,?,?)',
      [(int)$form['id'],$subId,$url,$code,$resp===false?'Request failed / timed out':'Delivered',now()]);
    return [$code>=200&&$code<300,'HTTP '.$code];
}
/* CSV: proper quoting + spreadsheet formula-injection neutralisation */
function csv_neutralize(string $v): string {
    if($v!==''&&in_array($v[0],['=','+','-','@',"\t","\r"],true)) return "'".$v;
    return $v;
}
function submissions_csv(array $form): string {
    $fields=array_values(array_filter(form_fields((int)$form['id']),fn($f)=>$f['type']!=='heading'));
    $subs=all_rows('SELECT * FROM submissions WHERE form_id=? ORDER BY id',[(int)$form['id']]);
    $fh=fopen('php://temp','r+');
    $header=['submission_id','submitted_at_utc']; foreach($fields as $f) $header[]=$f['label'];
    fputcsv($fh,array_map('csv_neutralize',$header));
    foreach($subs as $s){ $data=json_decode((string)$s['data_json'],true)?:[];
        $row=[(string)$s['id'],(string)$s['created_at']];
        foreach($fields as $f){ $val=$data[(int)$f['id']]??($data[(string)$f['id']]??'');
            $row[]=csv_neutralize(is_array($val)?implode('; ',$val):(string)$val); }
        fputcsv($fh,$row); }
    rewind($fh); $csv=stream_get_contents($fh); fclose($fh);
    return (string)$csv;
}
function form_stats(array $form): array {
    $subs=(int)one('SELECT COUNT(*) c FROM submissions WHERE form_id=?',[(int)$form['id']])['c'];
    $views=(int)$form['views'];
    $perDay=all_rows('SELECT substr(created_at,1,10) d,COUNT(*) c FROM submissions WHERE form_id=? GROUP BY substr(created_at,1,10) ORDER BY d DESC LIMIT 14',[(int)$form['id']]);
    return ['views'=>$views,'submissions'=>$subs,
      'conversion'=>$views>0?round($subs*100/$views,1):0.0,'per_day'=>$perDay];
}
function form_templates(): array {
    return [
    'contact'=>['title'=>'Contact Us','description'=>'Send us a message.','fields'=>[
        ['type'=>'text','label'=>'Your name','required'=>1],['type'=>'email','label'=>'Email','required'=>1],
        ['type'=>'phone','label'=>'Phone'],['type'=>'textarea','label'=>'Message','required'=>1,'min_len'=>5]]],
    'feedback'=>['title'=>'Customer Feedback','description'=>'Tell us how we did.','fields'=>[
        ['type'=>'rating','label'=>'Overall rating','required'=>1],
        ['type'=>'radio','label'=>'Would you recommend us?','options'=>['Yes','Maybe','No'],'required'=>1],
        ['type'=>'textarea','label'=>'Comments']]],
    'registration'=>['title'=>'Event Registration','description'=>'Register for the event.','fields'=>[
        ['type'=>'text','label'=>'Full name','required'=>1],['type'=>'email','label'=>'Email','required'=>1],
        ['type'=>'dropdown','label'=>'Ticket type','options'=>['General','Student','VIP'],'required'=>1],
        ['type'=>'number','label'=>'Guests','min_val'=>0,'max_val'=>10],
        ['type'=>'date','label'=>'Preferred date']]],
    'survey'=>['title'=>'Quick Survey','description'=>'A short survey.','fields'=>[
        ['type'=>'heading','label'=>'About you'],
        ['type'=>'checkboxes','label'=>'Interests','options'=>['Sports','Music','Tech','Travel','Food']],
        ['type'=>'yesno','label'=>'Subscribe to updates?','required'=>1],
        ['type'=>'textarea','label'=>'Anything else?']]],
    ];
}
function create_from_template(int $ownerId,string $key): array {
    $tpl=form_templates()[$key]??null; if(!$tpl) return [false,'Unknown template.'];
    [$ok,$form]=create_form($ownerId,$tpl['title'],$tpl['description']);
    if(!$ok) return [false,$form];
    foreach($tpl['fields'] as $f) add_field($ownerId,(int)$form['id'],$f);
    return [true,owned_form($ownerId,(int)$form['id'])];
}
