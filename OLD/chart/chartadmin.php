<?php

$URL_us = "http://91.200.41.23:8000/admin.cgi?sid=1&mode=viewxml&page=3";
$URL_u = $URL_us;
$sh = curl_init($URL_u);
curl_setopt( $sh, CURLOPT_URL, $URL_u);
curl_setopt( $sh, CURLOPT_USERPWD, "admin:lugaradio");
curl_setopt( $sh, CURLOPT_HEADER, false);
curl_setopt( $sh, CURLOPT_USERAGENT, $_SERVER['HTTP_USER_AGENT']); 
curl_setopt( $sh, CURLOPT_RETURNTRANSFER, true);
$file = curl_exec ( $sh );
curl_close( $sh );

$i=0;

while ($liststart !== false){

$liststart = stripos($file,"<hostname>");
if($liststart !== false){$liststart = $liststart + 10;}
$liststop = stripos($file,"</hostname>");
$liststop = $liststop - 0;
$listeners = substr($file,$liststart,$liststop-$liststart);
$songstart = stripos($file,"<useragent>");
$songstart = $songstart + 11;
$songstop = stripos($file,"</useragent>");
$songstop = $songstop - 0;
$song = substr($file,$songstart,$songstop-$songstart);
$timestart = stripos($file,"<connecttime>");
$timestart = $timestart + 13;
$timestop = stripos($file,"</connecttime>");
$timestop = $timestop - 0;
$time = substr($file,$timestart,$timestop-$timestart);

$end= strlen ($file);
$file=substr($file,$timestop+13,$end);

    if($liststart !== false){$time_sh=date("H:i", $time); $base192[$i]=$listeners."|".$song."|".$time; $i++;}
}
$sh192=$i;

$URL_us = "http://91.200.41.23:8002/admin.cgi?sid=1&mode=viewxml&page=3";
$URL_u = $URL_us;
$sh = curl_init($URL_u);
curl_setopt( $sh, CURLOPT_URL, $URL_u);
curl_setopt( $sh, CURLOPT_USERPWD, "admin:lugaradio");
curl_setopt( $sh, CURLOPT_HEADER, false);
curl_setopt( $sh, CURLOPT_USERAGENT, $_SERVER['HTTP_USER_AGENT']); 
curl_setopt( $sh, CURLOPT_RETURNTRANSFER, true);
$file = curl_exec ( $sh );
curl_close( $sh );

$i=0;
$liststart=0;

while ($liststart !== false){

$liststart = stripos($file,"<hostname>");
if($liststart !== false){$liststart = $liststart + 10;}
$liststop = stripos($file,"</hostname>");
$liststop = $liststop - 0;
$listeners = substr($file,$liststart,$liststop-$liststart);
$songstart = stripos($file,"<useragent>");
$songstart = $songstart + 11;
$songstop = stripos($file,"</useragent>");
$songstop = $songstop - 0;
$song = substr($file,$songstart,$songstop-$songstart);
$timestart = stripos($file,"<connecttime>");
$timestart = $timestart + 13;
$timestop = stripos($file,"</connecttime>");
$timestop = $timestop - 0;
$time = substr($file,$timestart,$timestop-$timestart);

$end= strlen ($file);
$file=substr($file,$timestop+13,$end);

    if($liststart !== false){$time_sh=date("H:i", $time); $base128[$i]=$listeners."|".$song."|".$time; $i++;}


}
$sh128=$i;


$total=$sh128+$sh192;


echo "<div class=content_stat_in>
      <div class=content_stat_chanel>&nbsp 192 Kbps</div><div class=content_stat_num>$sh192 &nbsp</div>
      <div class=content_stat_chanel_1>&nbsp 128 Kbps</div><div class=content_stat_num_1>$sh128 &nbsp</div>
      <div class=content_stat_total>&nbsp Total</div><div class=content_stat_total_1>$total &nbsp</div>
      </div><div class=content_stat_bl></div>
      ";

if($base192!=""){
echo "<div class=content_stat_wis>Канал 192</div>
        <div class=content_stat_wis>";
   $ch=0;
foreach ($base192 as $fbase) {
 
   $sh_base = explode("|", $fbase);
   $time=date("i:s", $sh_base[2]);
   $H=date("H", $sh_base[2]);
   if($H>=3)($H=$H-3);

      if($ch==0){
      echo "<div class=content_stat_wis_col>
            <div class=content_stat_ip>$sh_base[0]</div>
            <div class=content_stat_base>$sh_base[1]</div>
           <div class=content_stat_time>$H:$time</div>
           </div>
      ";
      $ch=1;
      }else{
      echo "<div class=content_stat_wis_col_1>
            <div class=content_stat_ip>$sh_base[0]</div>
            <div class=content_stat_base>$sh_base[1]</div>
           <div class=content_stat_time>$H:$time</div>
           </div>
      ";
      $ch=0;

      }

}
echo "</div><div class=content_stat_bl></div>";
}

if($base128!=""){
echo "<div class=content_stat_wis>Канал 128</div>
        <div class=content_stat_wis>";
   $ch=0;
foreach ($base128 as $fbase) {
 
   $sh_base = explode("|", $fbase);
   $time=date("i:s", $sh_base[2]);
   $H=date("H", $sh_base[2]);
   if($H>=3)($H=$H-3);

      if($ch==0){
      echo "<div class=content_stat_wis_col>
            <div class=content_stat_ip>$sh_base[0]</div>
            <div class=content_stat_base>$sh_base[1]</div>
           <div class=content_stat_time>$H:$time</div>
           </div>
      ";
      $ch=1;
      }else{
      echo "<div class=content_stat_wis_col_1>
            <div class=content_stat_ip>$sh_base[0]</div>
            <div class=content_stat_base>$sh_base[1]</div>
           <div class=content_stat_time>$H:$time</div>
           </div>
      ";
      $ch=0;

      }

}
echo "</div><div class=content_stat_bl></div>";
}

if($base256!=""){
echo "<div class=content_stat_wis>Канал 256</div>
        <div class=content_stat_wis>";
   $ch=0;
foreach ($base256 as $fbase) {
 
   $sh_base = explode("|", $fbase);
   $time=date("i:s", $sh_base[2]);
   $H=date("H", $sh_base[2]);
   if($H>=3)($H=$H-3);

      if($ch==0){
      echo "<div class=content_stat_wis_col>
            <div class=content_stat_ip>$sh_base[0]</div>
            <div class=content_stat_base>$sh_base[1]</div>
           <div class=content_stat_time>$H:$time</div>
           </div>
      ";
      $ch=1;
      }else{
      echo "<div class=content_stat_wis_col_1>
            <div class=content_stat_ip>$sh_base[0]</div>
            <div class=content_stat_base>$sh_base[1]</div>
           <div class=content_stat_time>$H:$time</div>
           </div>
      ";
      $ch=0;

      }

}
echo "</div><div class=content_stat_bl></div>";
}

if($base64!=""){
echo "<div class=content_stat_wis>Канал 64</div>
        <div class=content_stat_wis>";
   $ch=0;
foreach ($base64 as $fbase) {
 
   $sh_base = explode("|", $fbase);
   $time=date("i:s", $sh_base[2]);
   $H=date("H", $sh_base[2]);
   if($H>=3)($H=$H-3);

      if($ch==0){
      echo "<div class=content_stat_wis_col>
            <div class=content_stat_ip>$sh_base[0]</div>
            <div class=content_stat_base>$sh_base[1]</div>
           <div class=content_stat_time>$H:$time</div>
           </div>
      ";
      $ch=1;
      }else{
      echo "<div class=content_stat_wis_col_1>
            <div class=content_stat_ip>$sh_base[0]</div>
            <div class=content_stat_base>$sh_base[1]</div>
           <div class=content_stat_time>$H:$time</div>
           </div>
      ";
      $ch=0;

      }

}
echo "</div><div class=content_stat_bl></div>";
}

 include("../config.php");
   $peak="../".$peak_base;
   $base = file("$peak");
   $wr=0;
    
   $sh_base_main = explode("|", $base[0]);
   $total_w=$total;
   $timenow= time();
   $timebase= $sh_base_main[0]+300;

   if($timebase<=$timenow){$sh_time=$timenow; $wr=1;}else{$sh_time=$timebase;}

    $time=date("H:i:s", $sh_time);   
    
    $base[1] = str_replace("\n", "", $base[1]);
    $base[0] = str_replace("\n", "", $base[0]);  

     if($sh_base_main[1]>=$total){$total_w=$sh_base_main[1];}

       $fbase=$sh_time."|".$total_w;
       $fbase_1=$base[1]."|".$total;

      $rt=rand(1,1000);

       echo "
            <div class=admin_main>
<div class=admin_menu>

<ul id=nav2>
     <li onclick='javascript:chart(1);'>
        <a title='Меню''>1 час</a>
    </li>
    <li onclick='javascript:chart(2);'>
        <a title='Меню''>2 часа</a>
    </li>
    <li onclick='javascript:chart(6);'>
        <a title='Меню''>6 часов</a>
    </li>
    <li onclick='javascript:chart(12);'>
        <a title='Меню''>12 часов</a>
    </li>
    <li onclick='javascript:chart(24);'>
        <a title='Меню''>24 часа</a>
    </li>

</ul>
 </div>
</div>
</div>
    ";
      $hour = $_COOKIE["hour"];
      if($hour==""){  include("../3/Naked.php");

           echo"<div id=content_stat_graph>
           <img src=../chart/Naked.png?".$rt." border=0>
           </div>
          ";}else{ include("../3/Naked2.php");
         echo"<div id=content_stat_graph>
           <img src=../chart/Naked1.png?".$rt." border=0>
           </div>
          ";
       }
      
?>

