<?php
session_start();
$cfg=require __DIR__.'/../config.php';
try{$pdo=new PDO($cfg['dsn'],$cfg['user'],$cfg['password'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);}catch(Throwable $e){http_response_code(500);exit('Database belum siap. Import database/schema.sql dan sesuaikan config.php.');}
function h($v){return htmlspecialchars((string)$v,ENT_QUOTES,'UTF-8');}
function require_admin(){if(empty($_SESSION['admin_id'])){header('Location: login.php');exit;}}
