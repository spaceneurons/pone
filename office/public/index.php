<?php
declare(strict_types=1);
require dirname(__DIR__).'/private/bootstrap.php';
office_session();
$msg='';$tab=(string)($_GET['tab']??'dashboard');
$tabs=['dashboard'=>'Обзор','orders'=>'Заказы и заявки','texts'=>'Тексты страниц','ui'=>'Кнопки и интерфейс','images'=>'Изображения','products'=>'Каталог','settings'=>'Контакты и Telegram','audit'=>'Журнал'];
if(!isset($tabs[$tab]))$tab='dashboard';
try{
 if($_SERVER['REQUEST_METHOD']==='POST'){
  csrf();$action=$_POST['action']??'';
  if($action==='login'){
   if(!limit_attempt('login:'.($_SERVER['REMOTE_ADDR']??''),8,15))throw new RuntimeException('Слишком много попыток. Попробуйте через 15 минут.');
   $u=q('SELECT * FROM users WHERE login=?',[trim($_POST['login']??'')])->fetch();
   if(!$u||!password_verify($_POST['password']??'',$u['password']))throw new RuntimeException('Неверный логин или пароль');
   session_regenerate_id(true);$_SESSION['uid']=$u['id'];$_SESSION['csrf']=bin2hex(random_bytes(32));header('Location: index.php');exit;
  }
  if(!isset($_SESSION['uid']))throw new RuntimeException('Войдите в систему');
  if($action==='logout'){session_unset();session_destroy();header('Location: index.php');exit;}
  if($action==='password'){ $u=q('SELECT password FROM users WHERE id=?',[$_SESSION['uid']])->fetch();$new=$_POST['new_password']??'';if(!$u||!password_verify($_POST['old_password']??'',$u['password'])||strlen($new)<14||strlen($new)>200)throw new RuntimeException('Проверьте текущий пароль и длину нового (14–200 символов)');q('UPDATE users SET password=? WHERE id=?',[password_hash($new,PASSWORD_DEFAULT),$_SESSION['uid']]);audit('password changed');session_unset();session_destroy();header('Location: index.php');exit;}
  $key=(string)($_POST['key']??'');$m=manifest();
  if(in_array($action,['texts','ui'],true)){
   if(!array_key_exists($key,$m[$action]))throw new RuntimeException('Неизвестное поле');
   $v=(string)($_POST['value']??'');if(strlen($v)>4000)throw new RuntimeException('Слишком длинный текст');
   save_content($action,$key,$v);
  }elseif($action==='image'){
   if(!isset($m['images'][$key]))throw new RuntimeException('Неизвестное изображение');
   $f=$_FILES['image']??null;if(!$f||$f['error']!==UPLOAD_ERR_OK||$f['size']>8*1024*1024)throw new RuntimeException('Файл до 8 МБ');
   $mime=(new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);$ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;
   if(!$ext||!getimagesize($f['tmp_name']))throw new RuntimeException('Допустимы JPG, PNG, WebP');
   $dir=__DIR__.'/media';if(!is_dir($dir))mkdir($dir,0755);$name=bin2hex(random_bytes(20)).'.'.$ext;
   if(!move_uploaded_file($f['tmp_name'],$dir.'/'.$name))throw new RuntimeException('Не удалось загрузить файл');
   save_content('images',$key,rtrim($config['office_url'],'/').'/media/'.$name);
  }elseif($action==='reset'){
   if(!in_array($_POST['kind']??'',['texts','ui','images','product'],true))throw new RuntimeException('Неверный раздел');
   q('DELETE FROM content WHERE kind=? AND item_key=?',[$_POST['kind'],$key]);
  }elseif($action==='product'){
   $p=products()[$key]??null;if(!$p)throw new RuntimeException('Неизвестный товар');
   $name=trim($_POST['name']??'');$price=filter_var($_POST['price']??null,FILTER_VALIDATE_FLOAT);$min=filter_var($_POST['min']??null,FILTER_VALIDATE_INT);
   if(!$name||strlen($name)>250||$price===false||$price<0||$price>100000||$min===false||$min<1||$min>999)throw new RuntimeException('Проверьте название, цену и минимум');
   $p['name']=$name;$p['price']=$price;$p['min']=$min;$p['kind']=trim($_POST['kind']??$p['kind']);$p['tags']=array_values(array_filter(array_map('trim',explode(',',$_POST['tags']??''))));$p['tag']=$p['tags'][0]??'';$p['demoMetadata']=false;$p['demoKinds']=[];$p['demoTags']=[];$p['description']=trim($_POST['description']??'');$p['weight']=trim($_POST['weight']??'');
   save_content('product',$key,json_encode($p,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
  }elseif($action==='status'){
   $status=$_POST['status']??'';if(!in_array($status,['new','accepted','completed','cancelled'],true))throw new RuntimeException('Неверный статус');
   q('UPDATE submissions SET status=? WHERE id=?',[$status,(int)$key]);
  }elseif($action==='settings'){
   foreach(['phone','email','address','hours','telegram_chat','telegram_token'] as $k){
    $v=trim($_POST[$k]??'');if(strlen($v)>500)throw new RuntimeException('Слишком длинное значение');
    if($k==='telegram_token'&&$v==='')continue;
    if($k==='phone'&&$v&&!preg_match('/^[+0-9 ()-]{7,30}$/',$v))throw new RuntimeException('Некорректный телефон');
    if($k==='email'&&$v&&!filter_var($v,FILTER_VALIDATE_EMAIL))throw new RuntimeException('Некорректная почта');
    if($k==='telegram_token'&&$v!=='-'&&!preg_match('/^[0-9]+:[A-Za-z0-9_-]{20,}$/',$v))throw new RuntimeException('Некорректный токен');
    put($k,$k==='telegram_token'&&$v==='-'?'':$v);
   }
  }else throw new RuntimeException('Неизвестное действие');
  audit($action.' '.substr($key,0,180));$msg='Сохранено';
 }
}catch(Throwable $ex){$msg=$ex instanceof RuntimeException&&!($ex instanceof PDOException)?$ex->getMessage():'Ошибка операции. Проверьте настройки сервера.';}
?><!doctype html><html lang="ru"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Вкусный След — управление</title><link rel="stylesheet" href="style.css"></head><body>
<?php if(!isset($_SESSION['uid'])): ?><main class="login"><h1>ВКУСНЫЙ СЛЕД</h1><p>Панель управления</p><?php if($msg):?><p class="notice"><?=e($msg)?></p><?php endif;?><form method="post"><?=token()?><input type="hidden" name="action" value="login"><label>Логин<input name="login" autocomplete="username" required></label><label>Пароль<input type="password" name="password" autocomplete="current-password" required></label><button>Войти</button></form></main><?php exit;endif;?>
<header><strong>ВКУСНЫЙ СЛЕД</strong><form method="post"><?=token()?><button class="secondary" name="action" value="logout">Выйти</button></form></header><main><nav><?php foreach($tabs as $k=>$v):?><a class="<?=$tab===$k?'active':''?>" href="?tab=<?=e($k)?>"><?=e($v)?></a><?php endforeach;?></nav><h1><?=e($tabs[$tab])?></h1><?php if($msg):?><p class="notice"><?=e($msg)?></p><?php endif;?>
<?php if($tab==='dashboard'):?><div class="grid"><?php foreach(['Просмотры сегодня'=>(int)q('SELECT COALESCE(SUM(hits),0) FROM visits WHERE day=CURDATE()')->fetchColumn(),'Новые заявки и заказы'=>(int)q("SELECT COUNT(*) FROM submissions WHERE status='new'")->fetchColumn(),'Заказы сегодня'=>(int)q("SELECT COUNT(*) FROM submissions WHERE type='order' AND DATE(created_at)=CURDATE()")->fetchColumn(),'Сумма выполненных заказов'=>(float)q("SELECT COALESCE(SUM(total),0) FROM submissions WHERE type='order' AND status='completed'")->fetchColumn()] as $k=>$v):?><div class="card"><div class="muted"><?=e($k)?></div><div class="metric"><?=e($v)?></div></div><?php endforeach;?></div><h2>Посещения за 30 дней (просмотры, не уникальные люди)</h2><div class="card scroll"><table><tr><th>Дата</th><th>Страница</th><th>Просмотры</th></tr><?php foreach(q('SELECT * FROM visits WHERE day>=CURDATE()-INTERVAL 30 DAY ORDER BY day DESC,hits DESC') as $r):?><tr><td><?=e($r['day'])?></td><td><?=e($r['page'])?></td><td><?=e($r['hits'])?></td></tr><?php endforeach;?></table></div>
<?php elseif($tab==='orders'):?><div class="card scroll"><table><tr><th>№ / дата</th><th>Клиент</th><th>Комментарий / позиции</th><th>Сумма</th><th>Статус</th></tr><?php foreach(q('SELECT * FROM submissions ORDER BY id DESC LIMIT 300') as $r):?><tr><td><?=e($r['id'])?> / <?=e($r['type'])?><br><?=e($r['created_at'])?></td><td><?=e($r['name'])?><br><?=e($r['phone'])?><br><?=e($r['email'])?></td><td><?=nl2br(e($r['comment']))?><br><?=e($r['items'])?></td><td><?=e($r['total'])?> Br</td><td><form method="post"><?=token()?><input type="hidden" name="key" value="<?=e($r['id'])?>"><select name="status"><?php foreach(['new'=>'Новый','accepted'=>'Принят','completed'=>'Выполнен','cancelled'=>'Отменён'] as $k=>$v):?><option value="<?=$k?>" <?=$r['status']===$k?'selected':''?>><?=$v?></option><?php endforeach;?></select><button name="action" value="status">Сохранить</button></form></td></tr><?php endforeach;?></table></div>
<?php elseif(in_array($tab,['texts','ui'],true)): $values=overrides($tab);$search=trim($_GET['q']??'');$pageFilter=$_GET['page']??'';?><form class="panel" method="get"><input type="hidden" name="tab" value="<?=e($tab)?>"><div class="inline"><input name="q" placeholder="Поиск текста" value="<?=e($search)?>"><button>Найти</button></div><?php if($tab==='texts'):?><select name="page"><option value="">Все страницы</option><?php foreach(['index.html','constructor.html','boxes.html','product.html'] as $p):?><option <?=$p===$pageFilter?'selected':''?>><?=e($p)?></option><?php endforeach;?></select><?php endif;?></form><p class="muted">Длинные надписи могут не помещаться в исходный SVG-макет. Проверяйте сайт после сохранения.</p><div class="stack"><?php foreach(manifest()[$tab] as $k=>$entry):$original=is_array($entry)?$entry['value']:$entry;if($pageFilter&&is_array($entry)&&$entry['page']!==$pageFilter)continue;if($search&&!str_contains(mb_strtolower($original.' '.($values[$k]??'')),mb_strtolower($search)))continue;?><form method="post" class="panel"><?=token()?><input type="hidden" name="key" value="<?=e($k)?>"><input type="hidden" name="kind" value="<?=e($tab)?>"><div class="muted"><?=e(is_array($entry)?$entry['page'].' · '.$k:$original)?></div><label>Исходный текст: <?=e($original)?><textarea name="value"><?=e($values[$k]??$original)?></textarea></label><button name="action" value="<?=e($tab)?>">Сохранить</button> <button class="secondary" name="action" value="reset">Сбросить</button></form><?php endforeach;?></div>
<?php elseif($tab==='images'):$values=overrides('images');?><div class="grid"><?php foreach(manifest()['images'] as $k=>$v):?><form class="panel" method="post" enctype="multipart/form-data"><?=token()?><input type="hidden" name="key" value="<?=e($k)?>"><input type="hidden" name="kind" value="images"><img class="thumb" src="<?=e($values[$k]??rtrim($config['site_url'],'/').'/'.$v)?>" loading="lazy"><p class="muted"><?=e($k)?></p><input type="file" name="image" accept="image/jpeg,image/png,image/webp"><button name="action" value="image">Заменить</button> <button class="secondary" name="action" value="reset">Сбросить</button></form><?php endforeach;?></div>
<?php elseif($tab==='products'):?><div class="grid"><?php foreach(products() as $k=>$p):?><form class="panel" method="post"><?=token()?><input type="hidden" name="key" value="<?=e($k)?>"><input type="hidden" name="kind" value="product"><h2><?=e($p['name'])?></h2><label>Название<input name="name" value="<?=e($p['name'])?>" required></label><label>Цена Br<input name="price" type="number" min="0" step=".01" value="<?=e($p['price'])?>"></label><label>Минимум<input name="min" type="number" min="1" max="999" value="<?=e($p['min'])?>"></label><label>Категория<input name="kind" value="<?=e($p['kind'])?>"></label><label>Теги через запятую<input name="tags" value="<?=e(implode(', ',$p['tags']??[]))?>"></label><label>Состав<textarea name="description"><?=e($p['description']??'')?></textarea></label><label>Вес<input name="weight" value="<?=e($p['weight']??'')?>"></label><button name="action" value="product">Сохранить</button></form><?php endforeach;?></div>
<?php elseif($tab==='settings'):?><form method="post" class="panel"><?=token()?><input type="hidden" name="action" value="settings"><?php foreach(['phone'=>'Телефон','email'=>'Почта','address'=>'Адрес','hours'=>'Текст графика работы','telegram_chat'=>'Telegram chat ID'] as $k=>$v):?><label><?=e($v)?><input name="<?=$k?>" value="<?=e(setting($k))?>"></label><?php endforeach;?><label>Токен Telegram-бота (пусто — не менять, минус — удалить)<input name="telegram_token" type="password" autocomplete="new-password" placeholder="<?=setting('telegram_token')?'Настроен':'Не задан'?>"></label><button>Сохранить</button></form><p class="muted">Токен не выводится на сайт. Telegram уведомляет о новых заявках; сами данные остаются в панели.</p><h2>Изменение пароля</h2><form class="panel" method="post"><?=token()?><label>Текущий пароль<input name="old_password" type="password" autocomplete="current-password" required></label><label>Новый пароль<input name="new_password" type="password" autocomplete="new-password" minlength="14" required></label><button name="action" value="password">Изменить пароль</button></form>
<?php elseif($tab==='audit'):?><div class="card scroll"><table><?php foreach(q('SELECT * FROM audit ORDER BY id DESC LIMIT 200') as $r):?><tr><td><?=e($r['created_at'])?></td><td><?=e($r['action'])?></td></tr><?php endforeach;?></table></div><?php endif;?></main></body></html>
