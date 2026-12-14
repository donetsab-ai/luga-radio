<?php
function fb_h($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
function fb_session_start(){if(session_id()===''){@session_start();}}
function fb_random_hex($bytes){
  if(function_exists('openssl_random_pseudo_bytes')){
    $b=openssl_random_pseudo_bytes($bytes);
    if($b!==false)return bin2hex($b);
  }
  $b='';for($i=0;$i<$bytes;$i++)$b.=chr(mt_rand(0,255));
  return bin2hex($b);
}
function fb_get_csrf(){
  fb_session_start();
  if(empty($_SESSION['csrf']))$_SESSION['csrf']=fb_random_hex(32);
  return $_SESSION['csrf'];
}
function fb_validate_csrf($t){
  fb_session_start();
  return isset($_SESSION['csrf']) && $_SESSION['csrf']===$t;
}
function fb_append_feedback($row,$path){
  $fh=@fopen($path,'ab');
  if(!$fh)die("Write error");
  flock($fh,LOCK_EX);
  fwrite($fh,json_encode($row)."\n");
  flock($fh,LOCK_UN);
  fclose($fh);
}
function fb_read_feedback($path,$limit){
  if(!file_exists($path))return array();
  $lines=file($path,FILE_IGNORE_NEW_LINES|FILE_SKIP_EMPTY_LINES);
  $slice=array_slice($lines,-$limit);
  $slice=array_reverse($slice);
  $out=array();
  foreach($slice as $l){
    $o=json_decode($l,true);
    if(is_array($o))$out[]=$o;
  }
  return $out;
}
