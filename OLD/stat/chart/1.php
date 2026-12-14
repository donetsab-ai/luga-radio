<?php

 
$century = mktime(12, 0, 0, 2, 4, 2011);
   
echo "$century <BR>";

$today = time();   

echo "$today <BR>"; 

$difference = $today - $century;   

echo $difference;

echo 'this century started ';   
echo floor($difference / 84600);   
$difference = 84600 * f;oor($difference / 84600);   
echo ' days ';   
echo floor($difference / 3600);   
$difference = 3600 * floor($difference /3600);   
echo ' hours ';   
echo floor($difference / 60);   
$difference = 60 * floor($difference / 60);   
echo " minutes? and $difference seconds ago.";   


?>