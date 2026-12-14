<?php


$body = $_GET['body'];
$line = $_GET['line'];
$status = $_GET['status'];

 include("config.php");

   $basename="".$chat_base;

   $base = file("$basename");
   $i=0;

    $fp = fopen($basename, "w" );
 
   foreach($base as $base_sh){
  		$fbase = explode("^", $base_sh);
           if($i==$line and $status!='del'){ 
               $fbase[2]=$body."\n";
           }
       if($status=='del' and $i==$line){$name=$fbase[0];}else{   
        $fsave=$fbase[0]."^".$fbase[1]."^".$fbase[2];
        fputs( $fp, $fsave );
       }
  	$i++;
   }
$num=$line+1;

if($status=='del'){echo "Message from $name was deleted, line: $num";}else{
echo "Saved";}


?>