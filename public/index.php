<?php
declare(strict_types=1);
require dirname(__DIR__).'/app/bootstrap.php';
start_session();
$r=(string)($_GET['r']??'home'); $method=$_SERVER['REQUEST_METHOD']??'GET';
$brand=(string)cfg('app_name','FormCraft');
function layout(string $title,string $body,string $theme=''): void {
    global $brand; $u=current_user();
    header('Content-Type: text/html; charset=UTF-8');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data:; style-src 'self' 'unsafe-inline'; script-src 'self'; frame-ancestors 'self'");
    header('X-Content-Type-Options: nosniff'); header('Referrer-Policy: same-origin');
    $nav='<a href="?r=home">Home</a> <a href="?r=features">Features</a> <a href="?r=pricing">Pricing</a> <a href="?r=faq">FAQ</a> ';
    if($u){ $nav.='<a href="?r=dashboard">Dashboard</a> <a href="?r=forms">My forms</a> <a href="?r=templates">Templates</a> <a href="?r=profile">Profile</a> ';
        if((int)$u['is_admin']) $nav.='<a href="?r=admin">Admin</a> ';
        $nav.='<form method="post" action="?r=logout" class="inline">'.csrf_field().'<button>Logout ('.e($u['name']).')</button></form>'; }
    else $nav.='<a href="?r=login">Login</a> <a class="btn" href="?r=register">Register</a>';
    $fl=''; foreach(flashes() as [$t,$m]) $fl.='<div class="flash '.e($t).'">'.e($m).'</div>';
    $demo=is_demo()?'<div class="demo">DEMO MODE — SQLite fallback, sample data only. Configure MySQL for production (see README / install.php).</div>':'';
    $style=$theme!==''?' style="--brand:'.e($theme).'"':'';
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">'
      .'<title>'.e($title).' · '.e($brand).'</title><meta name="description" content="Build and publish online forms, collect submissions, export CSV.">'
      .'<link rel="stylesheet" href="assets/style.css"></head><body'.$style.'><header><a class="brand" href="?r=home">'.e($brand).'</a><nav>'.$nav.'</nav></header>'
      .$demo.'<main>'.$fl.$body.'</main><footer><a href="?r=privacy">Privacy</a> · <a href="?r=terms">Terms</a> · Placeholder brand — owner to configure. Email notifications: NOT connected.</footer>'
      .'<script src="assets/app.js" defer></script></body></html>';
}
function post_csrf(): void { if(!csrf_ok()){ http_response_code(419); layout('Error','<h1>Session expired</h1><p>Invalid CSRF token. Go back and retry.</p>'); exit; } }
function redirect(string $to): void { header('Location: ?r='.$to); exit; }
function public_form_url(array $form): string { $base=rtrim((string)cfg('base_url',''),'/');
    if($base===''){ $https=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off');
        $base=($https?'https':'http').'://'.($_SERVER['HTTP_HOST']??'localhost').($_SERVER['SCRIPT_NAME']??'/index.php'); }
    return $base.'?r=f&slug='.urlencode((string)$form['slug']); }
/** Render one field for public/preview. $value = previous input, $error = message. */
function render_field(array $f,$value='',string $error='',bool $disabled=false): string {
    $id=(int)$f['id']; $name='f_'.$id; $opts=field_options($f); $v=field_validation($f);
    $req=(int)$f['required']?' required':'';
    $err=$error!==''?'<div class="ferr">'.e($error).'</div>':'';
    $help=$f['help_text']!==''?'<div class="muted">'.e($f['help_text']).'</div>':'';
    $ph=$f['placeholder']!==''?' placeholder="'.e($f['placeholder']).'"':'';
    $dis=$disabled?' disabled':'';
    switch($f['type']){
        case 'heading': return '<h3 class="section">'.e($f['label']).'</h3>'.$help;
        case 'hidden': return '<input type="hidden" name="'.$name.'" value="'.e($v['default']??'').'">';
        case 'textarea': return '<label>'.e($f['label']).((int)$f['required']?' *':'').'<textarea name="'.$name.'" rows="4"'.$ph.$req.$dis.'>'.e(is_array($value)?'':$value).'</textarea></label>'.$help.$err;
        case 'dropdown': $o='<option value="">Select…</option>';
            foreach($opts as $op) $o.='<option '.($value===$op?'selected':'').' value="'.e($op).'">'.e($op).'</option>';
            return '<label>'.e($f['label']).((int)$f['required']?' *':'').'<select name="'.$name.'"'.$req.$dis.'>'.$o.'</select></label>'.$help.$err;
        case 'radio': case 'yesno': $choices=$f['type']==='yesno'?['Yes','No']:$opts; $h='<fieldset><legend>'.e($f['label']).((int)$f['required']?' *':'').'</legend>';
            foreach($choices as $op) $h.='<label class="check"><input type="radio" name="'.$name.'" value="'.e($op).'" '.($value===$op?'checked':'').$dis.'> '.e($op).'</label>';
            return $h.'</fieldset>'.$help.$err;
        case 'checkboxes': $vals=is_array($value)?$value:[]; $h='<fieldset><legend>'.e($f['label']).((int)$f['required']?' *':'').'</legend>';
            foreach($opts as $op) $h.='<label class="check"><input type="checkbox" name="'.$name.'[]" value="'.e($op).'" '.(in_array($op,$vals,true)?'checked':'').$dis.'> '.e($op).'</label>';
            return $h.'</fieldset>'.$help.$err;
        case 'rating': $h='<fieldset><legend>'.e($f['label']).((int)$f['required']?' *':'').'</legend><div class="stars">';
            for($i=5;$i>=1;$i--) $h.='<label class="star"><input type="radio" name="'.$name.'" value="'.$i.'" '.((string)$value===(string)$i?'checked':'').$dis.'><span aria-label="'.$i.' stars">★</span></label>';
            return $h.'</div></fieldset>'.$help.$err;
        case 'file': $allowed=implode(', ',array_map(fn($x)=>'.'.$x,$v['allowed_exts']??[]));
            return '<label>'.e($f['label']).((int)$f['required']?' *':'').'<input type="file" name="'.$name.'"'.$dis.'></label><div class="muted">Allowed: '.e($allowed).' · max '.(int)($v['max_mb']??5).' MB. Stored privately.</div>'.$help.$err;
        default: $inputType=['email'=>'email','phone'=>'tel','number'=>'number','date'=>'date','text'=>'text'][$f['type']]??'text';
            $extra=$f['type']==='number'?' step="any"':'';
            return '<label>'.e($f['label']).((int)$f['required']?' *':'').'<input type="'.$inputType.'" name="'.$name.'" value="'.e(is_array($value)?'':$value).'"'.$ph.$req.$extra.$dis.'></label>'.$help.$err;
    }
}
function field_editor_form(array $f,int $formId): string {
    $v=field_validation($f);
    $typeOpts=''; foreach(FIELD_TYPES as $k=>$label) $typeOpts.='<option '.($f['type']===$k?'selected':'').' value="'.$k.'">'.e($label).'</option>';
    return '<form method="post" action="?r=field_update" class="field-card" data-field-card>'.csrf_field()
      .'<input type="hidden" name="field_id" value="'.(int)$f['id'].'"><input type="hidden" name="form_id" value="'.$formId.'">'
      .'<div class="row"><strong>#'.(int)$f['position'].' '.e(FIELD_TYPES[$f['type']]??$f['type']).'</strong>'
      .'<span><button formaction="?r=field_move" name="dir" value="-1" title="Move up">↑</button> '
      .'<button formaction="?r=field_move" name="dir" value="1" title="Move down">↓</button> '
      .'<button formaction="?r=field_duplicate">Duplicate</button> '
      .'<button formaction="?r=field_delete" class="danger" onclick="return confirm(\'Delete this field?\')">Delete</button></span></div>'
      .'<label>Type<select name="type" data-f="type">'.$typeOpts.'</select></label>'
      .'<label>Label<input name="label" data-f="label" value="'.e($f['label']).'"></label>'
      .'<label>Help text<input name="help_text" value="'.e($f['help_text']).'"></label>'
      .'<label>Placeholder<input name="placeholder" value="'.e($f['placeholder']).'"></label>'
      .'<label class="check"><input type="checkbox" name="required" value="1" '.((int)$f['required']?'checked':'').'> Required</label>'
      .'<label>Options (dropdown/radio/checkboxes, one per line)<textarea name="options" rows="3">'.e(implode("\n",field_options($f))).'</textarea></label>'
      .'<div class="grid2"><label>Min length<input type="number" name="min_len" value="'.e($v['min_len']??'').'"></label>'
      .'<label>Max length<input type="number" name="max_len" value="'.e($v['max_len']??'').'"></label>'
      .'<label>Min value (number)<input type="number" step="any" name="min_val" value="'.e($v['min_val']??'').'"></label>'
      .'<label>Max value (number)<input type="number" step="any" name="max_val" value="'.e($v['max_val']??'').'"></label></div>'
      .'<label>Regex pattern (optional, without delimiters)<input name="pattern" value="'.e($v['pattern']??'').'"></label>'
      .'<div class="grid2"><label>File max MB<input type="number" name="max_mb" value="'.e($v['max_mb']??5).'" min="1" max="10"></label>'
      .'<label>File allowed extensions<input name="allowed_exts" value="'.e(implode(',',(array)($v['allowed_exts']??['pdf','png','jpg','jpeg','txt']))).'"></label></div>'
      .'<label>Hidden field default value<input name="default_value" value="'.e($v['default']??'').'"></label>'
      .'<button class="btn">Save field</button></form>';
}

try{
switch($r){
case 'home': layout('Home','<section class="hero"><h1>Build forms, publish a link, collect responses</h1>'
  .'<p>Drag-free, fast builder with 14 field types, server-side validation, anti-spam, submissions inbox, stats and safe CSV export.</p>'
  .'<p><a class="btn" href="?r=register">Start free (demo)</a> <a class="btn ghost" href="?r=templates">See templates</a></p></section>'
  .'<div class="grid"><div class="card"><h3>14 field types</h3><p>Text, email, rating stars, file upload, choices and more.</p></div>'
  .'<div class="card"><h3>Controlled collection</h3><p>Publish/unpublish, open/close dates, response caps.</p></div>'
  .'<div class="card"><h3>Safe export</h3><p>CSV with quoting + formula-injection neutralisation.</p></div></div>'); break;
case 'features': layout('Features','<h1>Features</h1><ul class="list"><li>Builder with reorder (up/down), duplicate, delete, live preview</li><li>Public mobile-first form + iframe embed snippet</li><li>Honeypot + time-trap + rate-limit anti-spam; server validation never trusts the client</li><li>Inbox with search/filter, read/star, detail, CSV export, per-form stats</li><li>Webhook POST on submission (HMAC-signed) if owner sets a URL; <strong>email notifications NOT connected</strong></li></ul>'); break;
case 'pricing': layout('Pricing','<h1>Pricing <span class="tag">SAMPLE</span></h1><p>Sample pricing only — owner must set real prices. No payment gateway is connected.</p><div class="grid">'
  .'<div class="card"><h3>Free (sample)</h3><p class="price">₹0</p><p>3 forms, 100 responses/mo</p></div><div class="card"><h3>Pro (sample)</h3><p class="price">₹499/mo</p><p>Unlimited forms, 5,000 responses</p></div>'
  .'<div class="card"><h3>Team (sample)</h3><p class="price">₹1,499/mo</p><p>Teams + webhooks</p></div></div>'); break;
case 'faq': layout('FAQ','<h1>FAQ</h1><h3>Can respondents submit without an account?</h3><p>Yes — anyone with the public link can submit to a published, open form.</p><h3>Do I get email notifications?</h3><p>Email is not connected in this build (labeled in settings). You can set a webhook URL instead; submissions are POSTed with an HMAC signature.</p><h3>Are uploaded files public?</h3><p>No. Attachments are stored privately with random names and only the form owner can download them.</p>'); break;
case 'privacy': case 'terms': layout(ucfirst($r),'<h1>'.ucfirst($r).' <span class="tag">PLACEHOLDER — owner review required</span></h1><p>This placeholder must be reviewed and replaced by the owner before production use. Submission IP addresses are stored only as SHA-256 hashes.</p>'); break;

case 'register':
  if($method==='POST'){ post_csrf(); [$ok,$res]=register_user((string)($_POST['name']??''),(string)($_POST['email']??''),(string)($_POST['password']??''));
    if(!$ok){ flash($res,'err'); redirect('register'); }
    session_regenerate_id(true); $_SESSION['uid']=(int)$res['id']; flash('Welcome. First registered user is admin.'); redirect('dashboard'); }
  layout('Register','<h1>Register</h1><form method="post">'.csrf_field().'<label>Name<input name="name" required></label><label>Email<input type="email" name="email" required></label><label>Password (8+ chars)<input type="password" name="password" required minlength="8"></label><button class="btn">Create account</button></form>'); break;
case 'login':
  if($method==='POST'){ post_csrf(); [$ok,$res]=attempt_login((string)($_POST['email']??''),(string)($_POST['password']??''));
    if(!$ok){ flash($res,'err'); redirect('login'); }
    session_regenerate_id(true); $_SESSION['uid']=(int)$res['id']; redirect('dashboard'); }
  layout('Login','<h1>Login</h1><form method="post">'.csrf_field().'<label>Email<input type="email" name="email" required></label><label>Password<input type="password" name="password" required></label><button class="btn">Login</button></form><p><a href="?r=forgot">Forgot password?</a></p>'); break;
case 'logout': if($method==='POST'){ post_csrf(); $_SESSION=[]; session_destroy(); } redirect('home'); break;
case 'forgot': $extra='';
  if($method==='POST'){ post_csrf(); $email=strtolower(trim((string)($_POST['email']??'')));
    $u=one('SELECT * FROM users WHERE email=?',[$email]);
    if($u){ $tok=bin2hex(random_bytes(32));
      q('INSERT INTO password_resets(user_id,token_hash,expires_at,created_at) VALUES(?,?,?,?)',[(int)$u['id'],hash('sha256',$tok),gmdate('Y-m-d H:i:s',time()+3600),now()]);
      $extra=is_demo()?'<div class="flash">DEMO ONLY (email NOT connected): reset link <a href="?r=reset&token='.$tok.'">?r=reset&amp;token='.$tok.'</a></div>'
                      :'<div class="flash">Email is NOT connected in this build, so no reset email was sent.</div>'; }
    else $extra='<div class="flash">If that email exists, reset instructions would be sent (email NOT connected).</div>'; }
  layout('Forgot password','<h1>Forgot password</h1>'.$extra.'<form method="post">'.csrf_field().'<label>Email<input type="email" name="email" required></label><button class="btn">Request reset</button></form>'); break;
case 'reset': $token=(string)($_GET['token']??$_POST['token']??'');
  if($method==='POST'){ post_csrf(); $row=one('SELECT * FROM password_resets WHERE token_hash=? AND used_at IS NULL AND expires_at>?',[hash('sha256',$token),now()]);
    $pass=(string)($_POST['password']??'');
    if(!$row||strlen($pass)<8){ flash(!$row?'Invalid or expired reset link.':'Password must be 8+ characters.','err'); redirect('forgot'); }
    q('UPDATE users SET password_hash=?,updated_at=? WHERE id=?',[password_hash($pass,PASSWORD_DEFAULT),now(),(int)$row['user_id']]);
    q('UPDATE password_resets SET used_at=? WHERE id=?',[now(),(int)$row['id']]); flash('Password updated.'); redirect('login'); }
  layout('Reset password','<h1>Reset password</h1><form method="post">'.csrf_field().'<input type="hidden" name="token" value="'.e($token).'"><label>New password<input type="password" name="password" required minlength="8"></label><button class="btn">Set password</button></form>'); break;
case 'profile': $u=require_login();
  if($method==='POST'){ post_csrf(); $name=trim((string)($_POST['name']??''));
    if(mb_strlen($name)>=2){ q('UPDATE users SET name=?,updated_at=? WHERE id=?',[$name,now(),(int)$u['id']]); flash('Profile updated.'); }
    $pass=(string)($_POST['password']??''); if($pass!==''){ if(strlen($pass)<8) flash('Password must be 8+ characters.','err');
      else { q('UPDATE users SET password_hash=? WHERE id=?',[password_hash($pass,PASSWORD_DEFAULT),(int)$u['id']]); flash('Password changed.'); } }
    redirect('profile'); }
  layout('Profile','<h1>Profile</h1><form method="post">'.csrf_field().'<label>Name<input name="name" value="'.e($u['name']).'"></label><label>Email<input value="'.e($u['email']).'" disabled></label><label>New password (blank = keep)<input type="password" name="password"></label><button class="btn">Save</button></form>'); break;
case 'dashboard': $u=require_login();
  $m=one("SELECT COUNT(*) forms,SUM(CASE WHEN status='published' THEN 1 ELSE 0 END) published,COALESCE(SUM(views),0) views FROM forms WHERE owner_id=?",[(int)$u['id']]);
  $subs=(int)one('SELECT COUNT(*) c FROM submissions s JOIN forms f ON f.id=s.form_id WHERE f.owner_id=?',[(int)$u['id']])['c'];
  $unread=(int)one('SELECT COUNT(*) c FROM submissions s JOIN forms f ON f.id=s.form_id WHERE f.owner_id=? AND s.is_read=0',[(int)$u['id']])['c'];
  $recent=all_rows('SELECT f.*,(SELECT COUNT(*) FROM submissions s WHERE s.form_id=f.id) subs FROM forms f WHERE f.owner_id=? ORDER BY f.id DESC LIMIT 8',[(int)$u['id']]);
  $rows=''; foreach($recent as $f) $rows.='<tr><td><a href="?r=builder&id='.(int)$f['id'].'">'.e($f['title']).'</a></td><td>'.e($f['status']).'</td><td>'.(int)$f['views'].'</td><td>'.(int)$f['subs'].'</td><td><a href="?r=inbox&form_id='.(int)$f['id'].'">Inbox</a></td></tr>';
  layout('Dashboard','<h1>Dashboard</h1><div class="grid"><div class="card"><h3>'.(int)$m['forms'].'</h3><p>Forms ('.(int)($m['published']??0).' published)</p></div><div class="card"><h3>'.(int)$m['views'].'</h3><p>Views</p></div><div class="card"><h3>'.$subs.'</h3><p>Submissions</p></div><div class="card"><h3>'.$unread.'</h3><p>Unread</p></div></div>'
    .'<p><a class="btn" href="?r=forms">My forms</a> <a class="btn ghost" href="?r=templates">Templates</a></p>'
    .'<div class="tablewrap"><table><tr><th>Form</th><th>Status</th><th>Views</th><th>Submissions</th><th></th></tr>'.$rows.'</table></div>'); break;

case 'templates': $cards='';
  foreach(form_templates() as $key=>$t) $cards.='<div class="card"><h3>'.e($t['title']).'</h3><p>'.e($t['description']).'</p><p class="muted">'.count($t['fields']).' fields</p>'
    .(current_user()?'<form method="post" action="?r=template_use">'.csrf_field().'<input type="hidden" name="key" value="'.e($key).'"><button class="btn">Use template</button></form>'
                   :'<a class="btn" href="?r=register">Register to use</a>').'</div>';
  layout('Templates','<h1>Starter templates</h1><div class="grid">'.$cards.'</div>'); break;
case 'template_use': $u=require_login(); if($method!=='POST') redirect('templates'); post_csrf();
  [$ok,$form]=create_from_template((int)$u['id'],(string)($_POST['key']??''));
  if(!$ok){ flash((string)$form,'err'); redirect('templates'); }
  flash('Form created from template.'); redirect('builder&id='.(int)$form['id']); break;

case 'forms': $u=require_login();
  if($method==='POST'){ post_csrf(); [$ok,$form]=create_form((int)$u['id'],(string)($_POST['title']??''),(string)($_POST['description']??''),(string)($_POST['slug']??''));
    if(!$ok){ flash((string)$form,'err'); redirect('forms'); } redirect('builder&id='.(int)$form['id']); }
  $rows=''; foreach(all_rows('SELECT f.*,(SELECT COUNT(*) FROM submissions s WHERE s.form_id=f.id) subs FROM forms f WHERE f.owner_id=? ORDER BY f.id DESC',[(int)$u['id']]) as $f)
    $rows.='<tr><td><a href="?r=builder&id='.(int)$f['id'].'">'.e($f['title']).'</a><br><span class="muted">'.e($f['slug']).'</span></td><td>'.e($f['status']).'</td><td>'.(int)$f['views'].'</td><td>'.(int)$f['subs'].'</td>'
      .'<td><a href="?r=inbox&form_id='.(int)$f['id'].'">Inbox</a> · <a href="?r=stats&form_id='.(int)$f['id'].'">Stats</a> · <a href="?r=f&slug='.e($f['slug']).'" target="_blank" rel="noopener">Public</a></td></tr>';
  layout('My forms','<h1>My forms</h1><form method="post" class="card">'.csrf_field().'<h3>Create form</h3><label>Title<input name="title" required></label><label>Description<textarea name="description" rows="2"></textarea></label><label>Slug (optional)<input name="slug"></label><button class="btn">Create &amp; open builder</button></form>'
    .'<div class="tablewrap"><table><tr><th>Form</th><th>Status</th><th>Views</th><th>Submissions</th><th></th></tr>'.$rows.'</table></div>'); break;

case 'builder': $u=require_login(); $id=(int)($_GET['id']??0); $form=owned_form((int)$u['id'],$id);
  if(!$form){ http_response_code(404); layout('Not found','<h1>Form not found</h1>'); break; }
  $fields=form_fields($id);
  $editors=''; foreach($fields as $f) $editors.=field_editor_form($f,$id);
  if(!$fields) $editors='<p class="muted">No fields yet — add your first field below.</p>';
  $preview='<div class="card" id="live-preview"><h3 id="pv-title">'.e(($form['logo_text']!==''?$form['logo_text'].' — ':'').$form['title']).'</h3><p id="pv-desc">'.e($form['description']).'</p><div id="pv-fields">';
  foreach($fields as $f) $preview.=render_field($f,'','',true);
  $preview.='</div><button class="btn" disabled>Submit (preview)</button></div>';
  $typeOpts=''; foreach(FIELD_TYPES as $k=>$label) $typeOpts.='<option value="'.$k.'">'.e($label).'</option>';
  $embed='<iframe src="'.e(public_form_url($form)).'" width="100%" height="720" frameborder="0" title="'.e($form['title']).'"></iframe>';
  layout('Builder','<h1>Builder: '.e($form['title']).'</h1>'
    .'<p>Status: <strong>'.e($form['status']).'</strong> · Public link: <a href="'.e(public_form_url($form)).'" target="_blank" rel="noopener">'.e(public_form_url($form)).'</a> · <a href="?r=preview&id='.$id.'">Preview page</a> · <a href="?r=inbox&form_id='.$id.'">Inbox</a> · <a href="?r=stats&form_id='.$id.'">Stats</a></p>'
    .'<div class="builder"><div><h2>Fields</h2>'.$editors
    .'<form method="post" action="?r=field_add" class="field-card">'.csrf_field().'<input type="hidden" name="form_id" value="'.$id.'"><h3>Add field</h3>'
    .'<label>Type<select name="type">'.$typeOpts.'</select></label><label>Label<input name="label"></label>'
    .'<label>Help text<input name="help_text"></label><label>Placeholder<input name="placeholder"></label>'
    .'<label class="check"><input type="checkbox" name="required" value="1"> Required</label>'
    .'<label>Options (one per line)<textarea name="options" rows="3"></textarea></label>'
    .'<div class="grid2"><label>Min length<input type="number" name="min_len"></label><label>Max length<input type="number" name="max_len"></label>'
    .'<label>Min value<input type="number" step="any" name="min_val"></label><label>Max value<input type="number" step="any" name="max_val"></label></div>'
    .'<label>Regex pattern<input name="pattern"></label><button class="btn">Add field</button></form></div>'
    .'<div><h2>Live preview</h2>'.$preview
    .'<h2>Settings</h2><form method="post" action="?r=form_settings" class="field-card" id="settings-form">'.csrf_field().'<input type="hidden" name="form_id" value="'.$id.'">'
    .'<label>Title<input name="title" id="set-title" value="'.e($form['title']).'"></label>'
    .'<label>Description<textarea name="description" id="set-desc" rows="2">'.e($form['description']).'</textarea></label>'
    .'<label>Slug<input name="slug" value="'.e($form['slug']).'"></label>'
    .'<label>Status<select name="status"><option '.($form['status']==='draft'?'selected':'').' value="draft">Draft (unpublished)</option><option '.($form['status']==='published'?'selected':'').' value="published">Published</option></select></label>'
    .'<div class="grid2"><label>Opens at (UTC)<input type="datetime-local" name="opens_at" value="'.e($form['opens_at']?str_replace(' ','T',substr((string)$form['opens_at'],0,16)):'').'"></label>'
    .'<label>Closes at (UTC)<input type="datetime-local" name="closes_at" value="'.e($form['closes_at']?str_replace(' ','T',substr((string)$form['closes_at'],0,16)):'').'"></label></div>'
    .'<label>Response cap (0 = unlimited)<input type="number" name="response_cap" value="'.(int)$form['response_cap'].'" min="0"></label>'
    .'<label>Thank-you message<input name="thank_you" value="'.e($form['thank_you']).'"></label>'
    .'<label>Redirect URL after submit (http/https, optional)<input name="redirect_url" value="'.e($form['redirect_url']).'"></label>'
    .'<label class="check"><input type="checkbox" name="allow_multiple" value="1" '.((int)$form['allow_multiple']?'checked':'').'> Allow multiple submissions (cookie-based, best effort)</label>'
    .'<div class="grid2"><label>Theme color<input type="color" name="theme_color" id="set-theme" value="'.e($form['theme_color']).'"></label>'
    .'<label>Logo text<input name="logo_text" value="'.e($form['logo_text']).'"></label></div>'
    .'<label>Notify email <span class="tag">email NOT connected — no mail will be sent</span><input type="email" name="notify_email" value="'.e($form['notify_email']).'"></label>'
    .'<label>Webhook URL (POST on submission, HMAC-signed)<input name="webhook_url" value="'.e($form['webhook_url']).'"></label>'
    .'<label>Webhook secret<input name="webhook_secret" value="'.e($form['webhook_secret']).'"></label>'
    .'<button class="btn">Save settings</button></form>'
    .'<h2>Embed</h2><textarea readonly rows="3" onclick="this.select()">'.e($embed).'</textarea>'
    .'<form method="post" action="?r=form_delete" onsubmit="return confirm(\'Delete this form and all submissions?\')">'.csrf_field().'<input type="hidden" name="form_id" value="'.$id.'"><button class="danger">Delete form</button></form>'
    .'</div></div>',(string)$form['theme_color']); break;

case 'form_settings': $u=require_login(); if($method!=='POST') redirect('forms'); post_csrf();
  $id=(int)($_POST['form_id']??0); [$ok,$res]=update_form_settings((int)$u['id'],$id,$_POST);
  flash($ok?'Settings saved.':(string)$res,$ok?'ok':'err'); redirect('builder&id='.$id); break;
case 'form_delete': $u=require_login(); if($method!=='POST') redirect('forms'); post_csrf();
  $id=(int)($_POST['form_id']??0);
  if(owned_form((int)$u['id'],$id)){
    foreach(all_rows('SELECT a.stored_name FROM attachments a JOIN submissions s ON s.id=a.submission_id WHERE s.form_id=?',[$id]) as $a) @unlink(storage_dir().'/'.$a['stored_name']);
    q('DELETE FROM attachments WHERE submission_id IN (SELECT id FROM submissions WHERE form_id=?)',[$id]);
    q('DELETE FROM submissions WHERE form_id=?',[$id]); q('DELETE FROM form_fields WHERE form_id=?',[$id]);
    q('DELETE FROM forms WHERE id=?',[$id]); audit((int)$u['id'],'form.delete',(string)$id); flash('Form deleted.'); }
  redirect('forms'); break;
case 'field_add': $u=require_login(); if($method!=='POST') redirect('forms'); post_csrf();
  $id=(int)($_POST['form_id']??0); [$ok,$res]=add_field((int)$u['id'],$id,$_POST);
  flash($ok?'Field added.':(string)$res,$ok?'ok':'err'); redirect('builder&id='.$id); break;
case 'field_update': $u=require_login(); if($method!=='POST') redirect('forms'); post_csrf();
  [$ok,$res]=update_field((int)$u['id'],(int)($_POST['field_id']??0),$_POST);
  flash((string)$res,$ok?'ok':'err'); redirect('builder&id='.(int)($_POST['form_id']??0)); break;
case 'field_move': $u=require_login(); if($method!=='POST') redirect('forms'); post_csrf();
  move_field((int)$u['id'],(int)($_POST['field_id']??0),(int)($_POST['dir']??1));
  redirect('builder&id='.(int)($_POST['form_id']??0)); break;
case 'field_duplicate': $u=require_login(); if($method!=='POST') redirect('forms'); post_csrf();
  [$ok,$res]=duplicate_field((int)$u['id'],(int)($_POST['field_id']??0));
  flash($ok?'Field duplicated.':(string)$res,$ok?'ok':'err'); redirect('builder&id='.(int)($_POST['form_id']??0)); break;
case 'field_delete': $u=require_login(); if($method!=='POST') redirect('forms'); post_csrf();
  [$ok,$res]=delete_field((int)$u['id'],(int)($_POST['field_id']??0));
  flash((string)$res,$ok?'ok':'err'); redirect('builder&id='.(int)($_POST['form_id']??0)); break;

case 'preview': $u=require_login(); $id=(int)($_GET['id']??0); $form=owned_form((int)$u['id'],$id);
  if(!$form){ http_response_code(404); layout('Not found','<h1>Form not found</h1>'); break; }
  $h='<div class="card public-form"><h1>'.e(($form['logo_text']!==''?$form['logo_text'].' — ':'').$form['title']).'</h1><p>'.e($form['description']).'</p><p class="tag">PREVIEW — submissions disabled</p>';
  foreach(form_fields($id) as $f) $h.=render_field($f,'','',true);
  $h.='<button class="btn" disabled>Submit (preview)</button></div>';
  layout('Preview',$h,(string)$form['theme_color']); break;

/* public form */
case 'f': $slug=(string)($_GET['slug']??$_POST['slug']??'');
  $form=one('SELECT * FROM forms WHERE slug=?',[$slug]);
  if(!$form){ http_response_code(404); layout('Not found','<h1>Form not found</h1>'); break; }
  $fields=form_fields((int)$form['id']);
  if($method==='POST'){
    // public endpoint: CSRF + honeypot + time-trap + rate limit (in submit_form)
    if(!csrf_ok()){ http_response_code(419); layout('Error','<h1>Session expired</h1><p>Reload the form and retry.</p>'); break; }
    if(!(int)$form['allow_multiple']&&!empty($_COOKIE['submitted_'.$form['id']])){
      layout('Already submitted','<div class="card public-form"><h1>Already submitted</h1><p>This form allows one submission per browser (best-effort cookie check).</p></div>',(string)$form['theme_color']); break; }
    $input=[]; $files=[];
    foreach($fields as $f){ $id=(int)$f['id'];
      if($f['type']==='file'){ if(isset($_FILES['f_'.$id])) $files[$id]=$_FILES['f_'.$id]; }
      else $input[$id]=$_POST['f_'.$id]??null; }
    [$ok,$res]=submit_form($form,$input,$files,['honeypot'=>(string)($_POST['website']??''),'rendered_at'=>(int)($_POST['rendered_at']??0)]);
    if(!$ok){
      if(is_array($res)){ $h='<div class="card public-form"><h1>'.e($form['title']).'</h1><div class="flash err">Please fix the errors below.</div>'
          .'<form method="post" enctype="multipart/form-data">'.csrf_field().'<input type="hidden" name="slug" value="'.e($slug).'">'
          .'<input type="hidden" name="rendered_at" value="'.(time()-10).'">'
          .'<div class="hp"><label>Leave blank<input name="website" tabindex="-1" autocomplete="off"></label></div>';
        foreach($fields as $f) $h.=render_field($f,$input[(int)$f['id']]??'',(string)($res[(int)$f['id']]??''));
        $h.='<button class="btn">Submit</button></form></div>';
        layout($form['title'],$h,(string)$form['theme_color']); }
      else layout('Cannot submit','<div class="card public-form"><h1>'.e($form['title']).'</h1><div class="flash err">'.e($res).'</div></div>',(string)$form['theme_color']);
      break; }
    if(!(int)$form['allow_multiple']) setcookie('submitted_'.$form['id'],'1',time()+365*86400,'/','',false,true);
    if(trim((string)$form['redirect_url'])!==''){ header('Location: '.$form['redirect_url']); exit; }
    layout('Thank you','<div class="card public-form"><h1>Thank you</h1><p>'.e($form['thank_you']).'</p></div>',(string)$form['theme_color']); break; }
  [$open,$why]=form_open_state($form);
  if($open) q('UPDATE forms SET views=views+1 WHERE id=?',[(int)$form['id']]);
  $h='<div class="card public-form"><h1>'.e(($form['logo_text']!==''?$form['logo_text'].' — ':'').$form['title']).'</h1><p>'.e($form['description']).'</p>';
  if(!$open) $h.='<div class="flash err">'.e($why).'</div>';
  else { $h.='<form method="post" enctype="multipart/form-data">'.csrf_field()
      .'<input type="hidden" name="slug" value="'.e($slug).'"><input type="hidden" name="rendered_at" value="'.time().'">'
      .'<div class="hp"><label>Leave blank<input name="website" tabindex="-1" autocomplete="off"></label></div>';
    foreach($fields as $f) $h.=render_field($f);
    $h.='<button class="btn">Submit</button></form>'; }
  $h.='</div>';
  layout($form['title'],$h,(string)$form['theme_color']); break;

case 'inbox': $u=require_login(); $formId=(int)($_GET['form_id']??0); $form=owned_form((int)$u['id'],$formId);
  if(!$form){ http_response_code(404); layout('Not found','<h1>Form not found</h1>'); break; }
  $search=trim((string)($_GET['q']??'')); $filter=(string)($_GET['filter']??'');
  $sql='SELECT * FROM submissions WHERE form_id=?'; $args=[$formId];
  if($filter==='unread') $sql.=' AND is_read=0'; if($filter==='starred') $sql.=' AND is_starred=1';
  if($search!==''){ $sql.=' AND data_json LIKE ?'; $args[]='%'.$search.'%'; }
  $subs=all_rows($sql.' ORDER BY id DESC LIMIT 200',$args);
  $fields=form_fields($formId);
  $rows=''; foreach($subs as $s){ $data=json_decode((string)$s['data_json'],true)?:[];
    $summary=[]; foreach($fields as $f){ if($f['type']==='heading') continue;
      $val=$data[(int)$f['id']]??''; $summary[]=e($f['label']).': '.e(is_array($val)?implode(', ',$val):(string)$val); }
    $rows.='<tr><td><a href="?r=submission&id='.(int)$s['id'].'">#'.(int)$s['id'].'</a>'.((int)$s['is_starred']?' ★':'').((int)$s['is_read']?'':' <span class="tag">unread</span>').'</td>'
      .'<td>'.e($s['created_at']).' UTC</td><td>'.implode('<br>',array_slice($summary,0,4)).'</td></tr>'; }
  if(!$subs) $rows='<tr><td colspan="3">No submissions match.</td></tr>';
  layout('Inbox','<h1>Inbox: '.e($form['title']).'</h1>'
    .'<form method="get"><input type="hidden" name="r" value="inbox"><input type="hidden" name="form_id" value="'.$formId.'">'
    .'<label>Search<input name="q" value="'.e($search).'"></label><label>Filter<select name="filter"><option value="">All</option>'
    .'<option '.($filter==='unread'?'selected':'').' value="unread">Unread</option><option '.($filter==='starred'?'selected':'').' value="starred">Starred</option></select></label>'
    .'<button class="btn">Filter</button> <a class="btn ghost" href="?r=export_csv&form_id='.$formId.'">Export CSV</a></form>'
    .'<div class="tablewrap"><table><tr><th>Submission</th><th>Received</th><th>Summary</th></tr>'.$rows.'</table></div>'); break;

case 'submission': $u=require_login(); $id=(int)($_GET['id']??0);
  $s=one('SELECT s.*,f.title form_title,f.id fid FROM submissions s JOIN forms f ON f.id=s.form_id WHERE s.id=? AND f.owner_id=?',[$id,(int)$u['id']]);
  if(!$s){ http_response_code(404); layout('Not found','<h1>Submission not found</h1>'); break; }
  if(!(int)$s['is_read']) q('UPDATE submissions SET is_read=1 WHERE id=?',[$id]);
  $data=json_decode((string)$s['data_json'],true)?:[];
  $rows=''; foreach(form_fields((int)$s['fid']) as $f){ if($f['type']==='heading') continue;
    $val=$data[(int)$f['id']]??''; $rows.='<tr><th>'.e($f['label']).'</th><td>'.e(is_array($val)?implode(', ',$val):(string)$val).'</td></tr>'; }
  $atts=all_rows('SELECT * FROM attachments WHERE submission_id=?',[$id]);
  $attHtml=''; foreach($atts as $a) $attHtml.='<p>📎 <a href="?r=download_attachment&id='.(int)$a['id'].'">'.e($a['original_name']).'</a> ('.(int)$a['size'].' bytes)</p>';
  layout('Submission','<h1>Submission #'.$id.'</h1><p>'.e($s['form_title']).' · '.e($s['created_at']).' UTC</p>'
    .'<div class="tablewrap"><table>'.$rows.'</table></div>'.$attHtml
    .'<form method="post" action="?r=submission_star" class="inline">'.csrf_field().'<input type="hidden" name="id" value="'.$id.'"><button>'.((int)$s['is_starred']?'Unstar':'Star').'</button></form> '
    .'<form method="post" action="?r=submission_read" class="inline">'.csrf_field().'<input type="hidden" name="id" value="'.$id.'"><button>Mark unread</button></form> '
    .'<form method="post" action="?r=submission_delete" class="inline" onsubmit="return confirm(\'Delete this submission?\')">'.csrf_field().'<input type="hidden" name="id" value="'.$id.'"><button class="danger">Delete</button></form> '
    .'<p><a href="?r=inbox&form_id='.(int)$s['fid'].'">← Inbox</a></p>'); break;
case 'submission_star': case 'submission_read': case 'submission_delete':
  $u=require_login(); if($method!=='POST') redirect('forms'); post_csrf(); $id=(int)($_POST['id']??0);
  $s=one('SELECT s.*,f.id fid FROM submissions s JOIN forms f ON f.id=s.form_id WHERE s.id=? AND f.owner_id=?',[$id,(int)$u['id']]);
  if($s){ if($r==='submission_star') q('UPDATE submissions SET is_starred=1-is_starred WHERE id=?',[$id]);
    if($r==='submission_read') q('UPDATE submissions SET is_read=0 WHERE id=?',[$id]);
    if($r==='submission_delete'){ foreach(all_rows('SELECT stored_name FROM attachments WHERE submission_id=?',[$id]) as $a) @unlink(storage_dir().'/'.$a['stored_name']);
      q('DELETE FROM attachments WHERE submission_id=?',[$id]); q('DELETE FROM submissions WHERE id=?',[$id]); flash('Submission deleted.'); redirect('inbox&form_id='.(int)$s['fid']); }
    redirect('submission&id='.$id); }
  redirect('forms'); break;
case 'download_attachment': $u=require_login(); $id=(int)($_GET['id']??0);
  $a=one('SELECT a.* FROM attachments a JOIN submissions s ON s.id=a.submission_id JOIN forms f ON f.id=s.form_id WHERE a.id=? AND f.owner_id=?',[$id,(int)$u['id']]);
  if(!$a||!is_file(storage_dir().'/'.$a['stored_name'])){ http_response_code(404); echo 'Not found'; break; }
  header('Content-Type: '.$a['mime']); header('Content-Disposition: attachment; filename="'.str_replace('"','',$a['original_name']).'"');
  header('Content-Length: '.filesize(storage_dir().'/'.$a['stored_name'])); readfile(storage_dir().'/'.$a['stored_name']); break;
case 'export_csv': $u=require_login(); $formId=(int)($_GET['form_id']??0); $form=owned_form((int)$u['id'],$formId);
  if(!$form){ http_response_code(404); echo 'Not found'; break; }
  $csv=submissions_csv($form);
  header('Content-Type: text/csv; charset=UTF-8');
  header('Content-Disposition: attachment; filename="'.$form['slug'].'-submissions.csv"');
  header('Content-Length: '.strlen($csv)); echo $csv; break;
case 'stats': $u=require_login(); $formId=(int)($_GET['form_id']??0); $form=owned_form((int)$u['id'],$formId);
  if(!$form){ http_response_code(404); layout('Not found','<h1>Form not found</h1>'); break; }
  $st=form_stats($form);
  $rows=''; foreach($st['per_day'] as $d) $rows.='<tr><td>'.e($d['d']).'</td><td>'.(int)$d['c'].'</td></tr>';
  if(!$st['per_day']) $rows='<tr><td colspan="2">No submissions yet.</td></tr>';
  layout('Stats','<h1>Stats: '.e($form['title']).'</h1><div class="grid">'
    .'<div class="card"><h3>'.$st['views'].'</h3><p>Views</p></div><div class="card"><h3>'.$st['submissions'].'</h3><p>Submissions</p></div>'
    .'<div class="card"><h3>'.$st['conversion'].'%</h3><p>Conversion (submissions/views)</p></div></div>'
    .'<h2>Submissions per day (UTC, last 14 days with data)</h2><div class="tablewrap"><table><tr><th>Date</th><th>Submissions</th></tr>'.$rows.'</table></div>'); break;

case 'admin': $u=require_login(); if(!(int)$u['is_admin']){ http_response_code(403); layout('Forbidden','<h1>Admins only</h1>'); break; }
  $ur=''; foreach(all_rows('SELECT * FROM users ORDER BY id LIMIT 100') as $x)
    $ur.='<tr><td>'.(int)$x['id'].'</td><td>'.e($x['name']).'</td><td>'.e($x['email']).'</td><td>'.((int)$x['is_admin']?'admin':'user').'</td><td>'.((int)$x['is_active']?'active':'disabled').'</td><td><form method="post" action="?r=admin_user_toggle">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$x['id'].'"><button>Toggle active</button></form></td></tr>';
  $fr=''; foreach(all_rows('SELECT f.*,u.email owner_email,(SELECT COUNT(*) FROM submissions s WHERE s.form_id=f.id) subs FROM forms f JOIN users u ON u.id=f.owner_id ORDER BY f.id DESC LIMIT 50') as $x)
    $fr.='<tr><td>'.e($x['title']).'</td><td>'.e($x['slug']).'</td><td>'.e($x['owner_email']).'</td><td>'.e($x['status']).'</td><td>'.(int)$x['subs'].'</td><td>'.($x['status']==='published'?'<form method="post" action="?r=admin_unpublish">'.csrf_field().'<input type="hidden" name="id" value="'.(int)$x['id'].'"><button>Unpublish (moderation)</button></form>':'').'</td></tr>';
  $lr=''; foreach(all_rows('SELECT * FROM audit_logs ORDER BY id DESC LIMIT 50') as $x)
    $lr.='<tr><td>'.e($x['created_at']).'</td><td>'.e($x['action']).'</td><td>'.e($x['detail']).'</td></tr>';
  layout('Admin','<h1>Admin</h1><p>Email notifications: <strong>NOT connected</strong>. Payments: <strong>NOT connected</strong> (sample pricing).</p>'
    .'<h2>Users</h2><div class="tablewrap"><table><tr><th>ID</th><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th></th></tr>'.$ur.'</table></div>'
    .'<h2>Forms (moderation)</h2><div class="tablewrap"><table><tr><th>Title</th><th>Slug</th><th>Owner</th><th>Status</th><th>Subs</th><th></th></tr>'.$fr.'</table></div>'
    .'<h2>Audit log</h2><div class="tablewrap"><table><tr><th>Time (UTC)</th><th>Action</th><th>Detail</th></tr>'.$lr.'</table></div>'); break;
case 'admin_user_toggle': $u=require_login(); if(!(int)$u['is_admin']||$method!=='POST') redirect('dashboard'); post_csrf();
  $id=(int)($_POST['id']??0); if($id!==(int)$u['id']) q('UPDATE users SET is_active=1-is_active WHERE id=?',[$id]);
  audit((int)$u['id'],'admin.user_toggle',(string)$id); redirect('admin'); break;
case 'admin_unpublish': $u=require_login(); if(!(int)$u['is_admin']||$method!=='POST') redirect('dashboard'); post_csrf();
  $id=(int)($_POST['id']??0); q("UPDATE forms SET status='draft',updated_at=? WHERE id=?",[now(),$id]);
  audit((int)$u['id'],'admin.unpublish',(string)$id); redirect('admin'); break;
default: http_response_code(404); layout('Not found','<h1>Page not found</h1>');
}
}catch(Throwable $ex){ http_response_code(500); error_log((string)$ex);
  layout('Error','<h1>Something went wrong</h1><p>Please retry. (Details logged server-side.)</p>'); }
