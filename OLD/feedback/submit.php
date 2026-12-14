<?php
require 'config.php';
require 'lib.php';

if($_SERVER['REQUEST_METHOD']!=='POST')header('Location:index.php');

if(!fb_validate_csrf($_POST['csrf']))die("Invalid CSRF");

$name=trim($_POST['name']);
$email=trim($_POST['email']);
$version=trim($_POST['version']);
$rating=(int)$_POST['rating'];
$message=trim($_POST['message']);

if($name==''||$message=='')die("Required fields missing");

$row=array(
'id'=>fb_random_hex(8),
'created_at'=>date('c'),
'name'=>$name,
'email'=>$email,
'version'=>$version,
'rating'=>$rating,
'message'=>$message
);

fb_append_feedback($row,FEEDBACK_FILE);
header('Location:index.php?ok=1');
