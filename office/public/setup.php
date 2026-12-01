<?php
declare(strict_types=1);
require dirname(__DIR__).'/private/bootstrap.php';
office_session();
if(strlen($config['setup_key'])<32||str_starts_with($config['setup_key'],'CHANGE')){http_response_code(503);exit('Set random setup_key (32+ characters)');}
if($_SERVER['REQUEST_METHOD']==='POST'){
 csrf();
 if(!hash_equals($config['setup_key'],(string)($_POST['key']??''))){http_response_code(403);exit('Invalid setup key');}
 foreach(explode(';',file_get_contents(dirname(__DIR__).'/private/schema.sql')) as $sql)if(trim($sql))$db->exec($sql);
 if((int)q('SELECT COUNT(*) FROM users')->fetchColumn()>0){http_response_code(409);exit('Already installed');}
 $login=trim($_POST['login']??'');$password=$_POST['password']??'';
 if(strlen($login)<3||strlen($login)>120||strlen($password)<14||strlen($password)>200)exit('Login 3–120, password 14–200 characters');
 q('INSERT INTO users(login,password) VALUES(?,?)',[$login,password_hash($password,PASSWORD_DEFAULT)]);
 header('Location: index.php');exit;
}
?><!doctype html><html lang="ru"><meta charset="utf-8"><meta name="viewport" content="width=device-width"><link rel="stylesheet" href="style.css"><main class="login"><h1>Первичная настройка</h1><form method="post"><?=token()?><label>Ключ установки<input type="password" name="key" required></label><label>Логин<input name="login" required></label><label>Новый пароль (14+ символов)<input type="password" name="password" required minlength="14"></label><button>Создать администратора</button></form></main></html>
