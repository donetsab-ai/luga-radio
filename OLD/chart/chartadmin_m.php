<?php


$ip = $_SERVER['SERVER_ADDR'];
$URL1 = "http://91.200.41.23:8000/statistics";
$URL = $URL1;
$sh = curl_init($URL);
curl_setopt( $sh, CURLOPT_URL, $URL);
curl_setopt( $sh, CURLOPT_USERPWD, "admin:lugaradio");
curl_setopt( $sh, CURLOPT_HEADER, false);
curl_setopt( $sh, CURLOPT_USERAGENT, $_SERVER['HTTP_USER_AGENT']); 
curl_setopt( $sh, CURLOPT_RETURNTRANSFER, true);
$file = curl_exec ( $sh );
curl_close( $sh );

$liststart = stripos($file,"<CURRENTLISTENERS>");
$liststart = $liststart + 18;
$liststop = stripos($file,"</CURRENTLISTENERS>");
$liststop = $liststop - 0;
$listeners = substr($file,$liststart,$liststop-$liststart);
$songstart = stripos($file,"<SONGTITLE>");
$songstart = $songstart + 0;
$songstop = stripos($file,"</SONGTITLE>");
$songstop = $songstop - 0;
$song = substr($file,$songstart,$songstop-$songstart);

$URL1 = "http://91.200.41.23:8002/statistics";
$URL = $URL1;
$sh = curl_init($URL);
curl_setopt( $sh, CURLOPT_URL, $URL);
curl_setopt( $sh, CURLOPT_USERPWD, "admin:lugaradio");
curl_setopt( $sh, CURLOPT_HEADER, false);
curl_setopt( $sh, CURLOPT_USERAGENT, $_SERVER['HTTP_USER_AGENT']); 
curl_setopt( $sh, CURLOPT_RETURNTRANSFER, true);
$file = curl_exec ( $sh );
curl_close( $sh );

$liststart1 = stripos($file,"<CURRENTLISTENERS>");
$liststart1 = $liststart1 + 18;
$liststop1 = stripos($file,"</CURRENTLISTENERS>");
$liststop1 = $liststop1;
$listeners1 = substr($file,$liststart1,$liststop1-$liststart1);
$songstart1 = stripos($file,"<SONGTITLE>");
$songstart1 = $songstart + 0;
$songstop1 = stripos($file,"</SONGTITLE>");
$songstop1 = $songstop - 0;
$song1 = substr($file,$songstart,$songstop-$songstart);



$name_song = '';
$file = 'chart.txt';

$file_r = file("$file");




if ($song != "") {
	

                echo "

                           192kbps - ".$listeners." | 

                ";
		
	} 



$success=0;

if ($song1 != "") {
	

                echo "

                           128kbps - ".$listeners1." |       

                ";
		
	} 







         settype($listeners, "integer");
         settype($listeners1, "integer");
        
                $listn = $listeners+$listeners1;
                $maxlistn = $listeners+$listeners1;

                

                echo "

                           <b><font face=Tahoma size=1 color=orange>Total - ".$listn."</font></b><br>        

                ";
     
?>

