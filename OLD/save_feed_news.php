<?php


$body = $_GET['body'];
$line = $_GET['line'];
$status = $_GET['status'];

 include("config.php");

   $basename="".$comment_base_news;

   $base = file("$basename");
   $i=0;

    $fp = fopen($basename, "w" );
 
   foreach($base as $base_sh){
  		$fbase = explode("|", $base_sh);
           if($i==$line and $status!='del'){ 
               $fbase[2]=$body;
           }
       if($status=='del' and $i==$line){$name=$fbase[3];}else{   
        $fsave=$fbase[0]."|".$fbase[1]."|".$fbase[2]."|".$fbase[3]."|\n";;
        fputs( $fp, $fsave );
       }
  	$i++;
   }
$num=$line+1;

if($status=='del'){echo "Message from $name was deleted, line: $num";}else{
echo "Saved";}


?>