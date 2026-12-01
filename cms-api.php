<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');header('X-Content-Type-Options: nosniff');
try{
 require dirname(__DIR__).'/office.vkusnyi-sled.by/private/bootstrap.php';
 if($_SERVER['REQUEST_METHOD']!=='POST')json_out(['error'=>'Метод не поддерживается'],405);
 $origin=$_SERVER['HTTP_ORIGIN']??'';
 if($origin!==''&&!in_array($origin,[$config['site_url'],str_replace('://','://www.',$config['site_url'])],true))json_out(['error'=>'Недопустимый источник'],403);
 if(!str_starts_with($_SERVER['CONTENT_TYPE']??'','application/json'))json_out(['error'=>'Ожидается JSON'],415);
 $raw=file_get_contents('php://input',false,null,0,24001);if(strlen($raw)>24000)json_out(['error'=>'Слишком большой запрос'],413);
 $d=json_decode($raw,true,512,JSON_THROW_ON_ERROR);if(!is_array($d))json_out(['error'=>'Неверные данные'],400);
 $type=$_GET['action']??'';$ip=$_SERVER['REMOTE_ADDR']??'';
 if($type==='visit'){
  $page=$d['page']??'';if(!in_array($page,['home','boxes','constructor','product'],true))json_out(['error'=>'Неизвестная страница'],400);
  if(limit_attempt('visit:'.$ip,120,5))q('INSERT INTO visits(day,page,hits) VALUES(CURDATE(),?,1) ON DUPLICATE KEY UPDATE hits=hits+1',[$page]);
  json_out(['ok'=>true]);
 }
 if(!in_array($type,['request','order'],true))json_out(['error'=>'Неизвестная операция'],404);
 if(!limit_attempt('submit:'.$ip,15,10))json_out(['error'=>'Слишком много запросов'],429);
 $get=function($k,$max)use($d){$v=$d[$k]??'';if(!is_string($v)||mb_strlen($v)>$max)throw new InvalidArgumentException('Неверное поле');return trim($v);};
 $name=$get('name',80);$phone=$get('phone',25);$email=$get('email',150);$comment=$get('comment',1000);
 if(mb_strlen($name)<2||!preg_match('/^[+0-9 ()-]+$/',$phone)||!preg_match('/^\d{9,15}$/',preg_replace('/\D/','',$phone))||($email&&!filter_var($email,FILTER_VALIDATE_EMAIL))||($d['agreement']??false)!==true||($d['privacy']??false)!==true)throw new InvalidArgumentException('Проверьте контакты и согласия');
 $items=[];$total=0;
 if($type==='order'){
  $h=(int)date('G');if($h<9||$h>=23)json_out(['error'=>'Заказы принимаются с 09:00 до 23:00 по Минску'],403);
  $catalog=products();$seen=[];$input=$d['items']??[];if(!is_array($input)||!$input||count($input)>count($catalog))throw new InvalidArgumentException('Корзина пуста или некорректна');
  foreach($input as $i){$id=$i['id']??'';$qty=$i['qty']??null;if(!is_string($id)||!isset($catalog[$id])||isset($seen[$id])||!is_int($qty)||$qty<$catalog[$id]['min']||$qty>999)throw new InvalidArgumentException('Некорректная позиция');
   $seen[$id]=true;$p=$catalog[$id];$sum=round($p['price']*$qty,2);$total+=$sum;$items[]=['id'=>$id,'name'=>$p['name'],'qty'=>$qty,'price'=>$p['price'],'sum'=>$sum];}
 }
 q('INSERT INTO submissions(type,name,phone,email,comment,items,total,created_at) VALUES(?,?,?,?,?,?,?,NOW())',[$type,$name,$phone,$email,$comment,json_encode($items,JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR),$total]);$id=$db->lastInsertId();
 $bot=setting('telegram_token');$chat=setting('telegram_chat');
 if($bot&&$chat&&function_exists('curl_init')){
  $c=curl_init('https://api.telegram.org/bot'.$bot.'/sendMessage');curl_setopt_array($c,[CURLOPT_POST=>true,CURLOPT_POSTFIELDS=>http_build_query(['chat_id'=>$chat,'text'=>($type==='order'?'Новый заказ':'Новая заявка').' №'.$id.' — '.$config['office_url']]),CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>5]);$response=curl_exec($c);$ok=curl_getinfo($c,CURLINFO_RESPONSE_CODE)===200;curl_close($c);if(!$ok)audit('telegram delivery failed #'.$id);
 }
 json_out(['ok'=>true,'id'=>$id]);
}catch(InvalidArgumentException $e){json_out(['error'=>$e->getMessage()],400);}catch(Throwable $e){http_response_code(503);echo '{"error":"Сервис временно недоступен"}';}
