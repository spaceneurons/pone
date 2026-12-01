<?php
declare(strict_types=1);
$configFile=__DIR__.'/config.php';
if(!is_file($configFile)){http_response_code(503);exit('Configure private/config.php first');}
$config=require $configFile;
date_default_timezone_set('Europe/Minsk');
$db=new PDO($config['dsn'],$config['user'],$config['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
function e($x):string{return htmlspecialchars((string)$x,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function q($sql,$args=[]){global $db;$s=$db->prepare($sql);$s->execute($args);return $s;}
function manifest(){static $m;return $m??=json_decode(file_get_contents(__DIR__.'/manifest.json'),true,512,JSON_THROW_ON_ERROR);}
function setting($key,$fallback=''){return q('SELECT value FROM settings WHERE name=?',[$key])->fetchColumn()?:$fallback;}
function put($key,$value){q('INSERT INTO settings(name,value) VALUES(?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)',[$key,$value]);}
function overrides($kind){$out=[];foreach(q('SELECT item_key,value FROM content WHERE kind=?',[$kind]) as $r)$out[$r['item_key']]=$r['value'];return $out;}
function products(){return array_replace(manifest()['products'],array_map(fn($v)=>json_decode($v,true),overrides('product')));}
function headers_secure(){header('X-Content-Type-Options: nosniff');header('Referrer-Policy: same-origin');header('X-Frame-Options: DENY');header('X-Robots-Tag: noindex, nofollow');header('Cache-Control: no-store');}
function office_session(){headers_secure();header("Content-Security-Policy: default-src 'self'; img-src 'self' https://vkusnyi-sled.by; object-src 'none'; base-uri 'none'; frame-ancestors 'none'; form-action 'self'");ini_set('session.use_strict_mode','1');session_name('VS_OFFICE');session_set_cookie_params(['lifetime'=>0,'path'=>'/','secure'=>true,'httponly'=>true,'samesite'=>'Strict']);session_start();if(isset($_SESSION['uid'])&&time()-($_SESSION['last']??0)>1800){session_unset();session_regenerate_id(true);}$_SESSION['last']=time();$_SESSION['csrf']??=bin2hex(random_bytes(32));}
function csrf(){if(!hash_equals($_SESSION['csrf']??'',(string)($_POST['csrf']??'')))throw new RuntimeException('Неверный токен формы');}
function token(){return '<input type="hidden" name="csrf" value="'.e($_SESSION['csrf']).'">';}
function limit_attempt($key,$max,$minutes){global $db;$bucket=(int)floor(time()/($minutes*60));$id=hash('sha256',$key.'|'.$bucket);q('INSERT INTO limits(id,hits,created_at) VALUES(?,1,NOW()) ON DUPLICATE KEY UPDATE hits=hits+1',[$id]);return (int)q('SELECT hits FROM limits WHERE id=?',[$id])->fetchColumn()<=$max;}
function save_content($kind,$key,$value){q('INSERT INTO content(kind,item_key,value) VALUES(?,?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)',[$kind,$key,$value]);}
function audit($action){q('INSERT INTO audit(action,created_at) VALUES(?,NOW())',[$action]);}
function json_out($data,$status=200){http_response_code($status);header('Content-Type: application/json; charset=utf-8');echo json_encode($data,JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);exit;}
