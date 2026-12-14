<?php

$ip = $_SERVER['SERVER_ADDR'];
$URL1 = ":8000/statistics";
$URL = $ip.$URL1;
$sh = curl_init($URL);
curl_setopt( $sh, CURLOPT_URL, $URL);
curl_setopt( $sh, CURLOPT_USERPWD, "admin:lugaradio");
curl_setopt( $sh, CURLOPT_HEADER, false);
curl_setopt( $sh, CURLOPT_USERAGENT, $_SERVER['HTTP_USER_AGENT']); 
curl_setopt( $sh, CURLOPT_RETURNTRANSFER, true);
$file = curl_exec ( $sh );
curl_close( $sh );

$liststart = stripos($file,"<CURRENTLISTENERS>");
$liststart = $liststart + 0;
$liststop = stripos($file,"</CURRENTLISTENERS>");
$liststop = $liststop - 0;
$listeners = substr($file,$liststart,$liststop-$liststart);
$songstart = stripos($file,"<SONGTITLE>");
$songstart = $songstart + 0;
$songstop = stripos($file,"</SONGTITLE>");
$songstop = $songstop - 0;
$song = substr($file,$songstart,$songstop-$songstart);


if ($listeners != 0)
$plural = "s";
else
$plural = "";


include("news.php");
include("efir.php");
echo "<div class=dv_block></div>";
include("air_main.php");


echo '

';

?>

