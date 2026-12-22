<?php
declare(strict_types=1);
// Unit/integration tests on temp SQLite. Exit non-zero on any failure.
$tmp=sys_get_temp_dir().'/formcraft-test-'.bin2hex(random_bytes(4));
mkdir($tmp.'/private',0775,true);
putenv('APP_SQLITE_PATH='.$tmp.'/test.sqlite'); putenv('APP_STORAGE_PRIVATE='.$tmp.'/private');
require dirname(__DIR__).'/app/bootstrap.php';
$pass=0;$fail=0;
function check(string $name,bool $cond,string $extra=''): void { global $pass,$fail;
    if($cond){$pass++;echo "PASS $name\n";}else{$fail++;echo "FAIL $name $extra\n";} }

[$ok,$u]=register_user('Owner','owner@example.com','password123');
check('register + first is admin',$ok&&(int)$u['is_admin']===1);
[$okB,$u2]=register_user('Other','other@example.com','password123');
check('second user not admin',$okB&&(int)$u2['is_admin']===0);

[$ok,$form]=create_form((int)$u['id'],'Contact Form','Desc');
check('create form',$ok===true);
check('slug from title',$form['slug']==='contact-form');
[$ok,$formDup]=create_form((int)$u['id'],'Contact Form');
check('slug uniqueness suffix',$ok&&$formDup['slug']==='contact-form-2',$formDup['slug']??'');
check('reserved slug avoided',unique_slug('admin')==='admin-form');
check('slugify cleans',slugify('  Hello, World! 2026 ')==='hello-world-2026');

// build a form with many field types
$defs=[
 ['type'=>'text','label'=>'Name','required'=>1,'min_len'=>2,'max_len'=>10],
 ['type'=>'textarea','label'=>'Bio'],
 ['type'=>'email','label'=>'Email','required'=>1],
 ['type'=>'phone','label'=>'Phone'],
 ['type'=>'number','label'=>'Age','min_val'=>0,'max_val'=>120],
 ['type'=>'date','label'=>'DOB'],
 ['type'=>'dropdown','label'=>'City','options'=>['Pune','Nagpur'],'required'=>1],
 ['type'=>'radio','label'=>'Plan','options'=>['Free','Pro']],
 ['type'=>'checkboxes','label'=>'Interests','options'=>['A','B','C']],
 ['type'=>'yesno','label'=>'Subscribe','required'=>1],
 ['type'=>'rating','label'=>'Rating','required'=>1],
 ['type'=>'text','label'=>'Code','pattern'=>'^[A-Z]{3}[0-9]{2}$'],
 ['type'=>'heading','label'=>'Section'],
 ['type'=>'hidden','label'=>'source','default_value'=>'web'],
 ['type'=>'file','label'=>'Attachment','allowed_exts'=>'txt,pdf','max_mb'=>1],
];
$ids=[];
foreach($defs as $d){ [$okF,$fid]=add_field((int)$u['id'],(int)$form['id'],$d);
    if(!$okF){ check('add field '.$d['label'],false,(string)$fid); } $ids[$d['label']]=$fid; }
check('all field types added',count(form_fields((int)$form['id']))===count($defs));
[$okBadType]=add_field((int)$u['id'],(int)$form['id'],['type'=>'nope','label'=>'X']);
check('unknown field type rejected',$okBadType===false);
[$okNoOpts]=add_field((int)$u['id'],(int)$form['id'],['type'=>'dropdown','label'=>'X','options'=>[]]);
check('choice field needs options',$okNoOpts===false);
[$okBadPattern]=add_field((int)$u['id'],(int)$form['id'],['type'=>'text','label'=>'X','pattern'=>'([a-z']);
check('invalid regex rejected at build time',$okBadPattern===false);
[$okNested]=add_field((int)$u['id'],(int)$form['id'],['type'=>'text','label'=>'X','pattern'=>'(a+)+$']);
check('nested-quantifier pattern rejected',$okNested===false);
[$okOther]=add_field((int)$u2['id'],(int)$form['id'],['type'=>'text','label'=>'Hack']);
check('ownership: other user cannot add field',$okOther===false);
check('ownership: other user cannot see form',owned_form((int)$u2['id'],(int)$form['id'])===null);

// reorder / duplicate / delete
$first=form_fields((int)$form['id'])[0];
move_field((int)$u['id'],(int)$first['id'],1);
check('move down reorders',form_fields((int)$form['id'])[1]['label']==='Name');
move_field((int)$u['id'],(int)$first['id'],-1);
check('move up restores',form_fields((int)$form['id'])[0]['label']==='Name');
[$okDup,$dupId]=duplicate_field((int)$u['id'],(int)$first['id']);
check('duplicate field',$okDup===true);
[$okDel]=delete_field((int)$u['id'],(int)$dupId);
check('delete field',$okDel===true&&count(form_fields((int)$form['id']))===count($defs));

// validation engine
$fields=form_fields((int)$form['id']);
$good=[$ids['Name']=>'Alice',$ids['Email']=>'alice@example.com',$ids['Phone']=>'+91 98765 43210',
  $ids['Age']=>'30',$ids['DOB']=>'1995-01-15',$ids['City']=>'Nagpur',$ids['Plan']=>'Pro',
  $ids['Interests']=>['A','C'],$ids['Subscribe']=>'yes',$ids['Rating']=>'5',$ids['Code']=>'ABC12'];
[$errors,$clean]=validate_submission($fields,$good);
check('valid submission passes',$errors===[],json_encode($errors));
check('hidden field default applied',($clean[$ids['source']]??'')==='web');
check('yesno normalised',($clean[$ids['Subscribe']]??'')==='Yes');

$bad=$good; $bad[$ids['Name']]='A'; // min_len
[$e1]=validate_submission($fields,$bad); check('min_len enforced',isset($e1[$ids['Name']]));
$bad=$good; $bad[$ids['Name']]=str_repeat('x',11);
[$e2]=validate_submission($fields,$bad); check('max_len enforced',isset($e2[$ids['Name']]));
$bad=$good; unset($bad[$ids['Name']]);
[$e3]=validate_submission($fields,$bad); check('required enforced (bypass rejected)',isset($e3[$ids['Name']]));
$bad=$good; $bad[$ids['Email']]='not-an-email';
[$e4]=validate_submission($fields,$bad); check('email validated',isset($e4[$ids['Email']]));
$bad=$good; $bad[$ids['Phone']]='abc';
[$e5]=validate_submission($fields,$bad); check('phone validated',isset($e5[$ids['Phone']]));
$bad=$good; $bad[$ids['Age']]='121';
[$e6]=validate_submission($fields,$bad); check('number max range',isset($e6[$ids['Age']]));
$bad=$good; $bad[$ids['Age']]='-1';
[$e7]=validate_submission($fields,$bad); check('number min range',isset($e7[$ids['Age']]));
$bad=$good; $bad[$ids['Age']]='thirty';
[$e8]=validate_submission($fields,$bad); check('number type',isset($e8[$ids['Age']]));
$bad=$good; $bad[$ids['DOB']]='2026-02-30';
[$e9]=validate_submission($fields,$bad); check('date validated',isset($e9[$ids['DOB']]));
$bad=$good; $bad[$ids['City']]='Mumbai';
[$e10]=validate_submission($fields,$bad); check('dropdown option whitelist',isset($e10[$ids['City']]));
$bad=$good; $bad[$ids['Interests']]=['A','Z'];
[$e11]=validate_submission($fields,$bad); check('checkbox option whitelist',isset($e11[$ids['Interests']]));
$bad=$good; $bad[$ids['Rating']]='9';
[$e12]=validate_submission($fields,$bad); check('rating 1-5',isset($e12[$ids['Rating']]));
$bad=$good; $bad[$ids['Code']]='abc12';
[$e13]=validate_submission($fields,$bad); check('regex pattern enforced',isset($e13[$ids['Code']]));
$bad=$good; $bad[$ids['Subscribe']]='maybe';
[$e14]=validate_submission($fields,$bad); check('yesno validated',isset($e14[$ids['Subscribe']]));

// publish / close / cap / honeypot / time-trap
[$okDraft]=submit_form($form,$good,[],['rendered_at'=>time()-10]);
check('draft form rejects submissions',$okDraft===false);
[$okSet,$formPub]=update_form_settings((int)$u['id'],(int)$form['id'],
  ['title'=>'Contact Form','status'=>'published','slug'=>'contact-form','allow_multiple'=>1]);
check('publish form',$okSet===true&&$formPub['status']==='published');
[$okHoney]=submit_form($formPub,$good,[],['honeypot'=>'spammy','rendered_at'=>time()-10]);
check('honeypot rejected',$okHoney===false);
[$okFast]=submit_form($formPub,$good,[],['rendered_at'=>time()]);
check('time-trap rejected',$okFast===false);
[$okSub,$subId]=submit_form($formPub,$good,[],['rendered_at'=>time()-10]);
check('valid public submission stored',$okSub===true,is_string($subId)?$subId:'');

// file upload submission
$up=$tmp.'/note.txt'; file_put_contents($up,"hello attachment\n");
$files=[$ids['Attachment']=>['error'=>UPLOAD_ERR_OK,'name'=>'note.txt','tmp_name'=>$up,'size'=>filesize($up)]];
[$okFile,$sub2]=submit_form($formPub,$good,$files,['rendered_at'=>time()-10]);
check('file submission stored',$okFile===true);
$att=one('SELECT * FROM attachments WHERE submission_id=?',[(int)$sub2]);
check('attachment private random name',$att&&$att['stored_name']!=='note.txt'&&is_file(storage_dir().'/'.$att['stored_name']));
$exe=$tmp.'/evil.txt'; file_put_contents($exe,'x');
$badFiles=[$ids['Attachment']=>['error'=>UPLOAD_ERR_OK,'name'=>'evil.exe','tmp_name'=>$exe,'size'=>1]];
[$eFile]=validate_submission($fields,$good,$badFiles);
check('disallowed file extension rejected',isset($eFile[$ids['Attachment']]));

// closed + cap enforcement
[$okSet,$formClosed]=update_form_settings((int)$u['id'],(int)$form['id'],
  ['title'=>'Contact Form','status'=>'published','slug'=>'contact-form','closes_at'=>gmdate('Y-m-d H:i',time()-3600),'allow_multiple'=>1]);
[$okClosed]=submit_form($formClosed,$good,[],['rendered_at'=>time()-10]);
check('closed form rejects',$okClosed===false);
[$okSet,$formCap]=update_form_settings((int)$u['id'],(int)$form['id'],
  ['title'=>'Contact Form','status'=>'published','slug'=>'contact-form','response_cap'=>2,'allow_multiple'=>1]);
[$okCap]=submit_form($formCap,$good,[],['rendered_at'=>time()-10]);
check('response cap enforced',$okCap===false);
[$okBadRedirect]=update_form_settings((int)$u['id'],(int)$form['id'],
  ['title'=>'Contact Form','redirect_url'=>'javascript:alert(1)']);
check('redirect URL scheme validated',$okBadRedirect===false);

// CSV safety
check('csv neutralizes =',csv_neutralize('=SUM(A1:A2)')==="'=SUM(A1:A2)");
check('csv neutralizes +',csv_neutralize('+cmd')==="'+cmd");
check('csv neutralizes -',csv_neutralize('-cmd')==="'-cmd");
check('csv neutralizes @',csv_neutralize('@cmd')==="'@cmd");
check('csv leaves normal',csv_neutralize('Alice')==='Alice');
// inject a formula + quotes/comma submission directly, then export
q('INSERT INTO submissions(form_id,data_json,created_at) VALUES(?,?,?)',
  [(int)$form['id'],json_encode([$ids['Name']=>'=HYPERLINK("http://evil","x"), "quoted"']),now()]);
$csv=submissions_csv(one('SELECT * FROM forms WHERE id=?',[(int)$form['id']]));
check('csv contains submissions',str_contains($csv,'Alice')&&str_contains($csv,'submission_id'));
check('csv formula neutralized in export',str_contains($csv,"'=HYPERLINK"));
check('csv quoting escapes quotes',str_contains($csv,'""quoted""')||str_contains($csv,'\\"quoted\\"'));

// stats + templates + webhook signing
q('UPDATE forms SET views=10 WHERE id=?',[(int)$form['id']]);
$st=form_stats(one('SELECT * FROM forms WHERE id=?',[(int)$form['id']]));
check('stats conversion',$st['views']===10&&$st['submissions']===3&&$st['conversion']===30.0,json_encode($st));
foreach(['contact','feedback','registration','survey'] as $key){
    [$okT,$tf]=create_from_template((int)$u['id'],$key);
    check("template $key creates fields",$okT===true&&count(form_fields((int)$tf['id']))>=3);
}
$body='{"event":"form.submission"}';
check('webhook HMAC signature',webhook_signature('s3cret',$body)==='sha256='.hash_hmac('sha256',$body,'s3cret'));
[$okHook,$hookMsg]=send_webhook(['id'=>(int)$form['id'],'slug'=>'x','webhook_url'=>'http://127.0.0.1:9/hook','webhook_secret'=>'s'],1,[]);
check('webhook blocks localhost (SSRF guard)',$okHook===false);

echo "\n$pass passed, $fail failed\n";
exit($fail?1:0);
