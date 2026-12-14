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



 include("../config.php");
   $peak="../".$peak_base;
   $base = file("$peak");
   $wr=0;
   $i=0;
  $i_ch=0;
       $fp = fopen($peak, "w" );


    foreach ($base as $fbase) {

      $main = explode("|", $fbase);
        $timenow= time();
        $timebase= $main[0]+300;

            $main[2] = str_replace("\n", "", $main[2]);
 
         if($main[2]=="head" and $timenow>=$timebase){
            $main[0]=$timenow;
            $wr_base_192[0]=$timenow;
            $wr_base_192[1]=$sh192;
            $wr_base_128[0]=$timenow;
            $wr_base_128[1]=$sh128;
            $wr_base_256[0]=$timenow;
            $wr_base_256[1]=$sh256;
            $wr_base_64[0]=$timenow;
            $wr_base_64[1]=$sh64;
         
            if($total>=$main[1]){$main[1]=$total;}

            $fsave=$main[0]."|".$main[1]."|".$main[2]."\n";
            fputs( $fp, $fsave);
            $wr=1;
          }else{
 
            $i_ch=$i_ch+1;
            $fsave=$main[0]."|".$main[1]."|".$main[2]."\n";
            fputs( $fp, $fsave);
          }

 
  
      $i++;
    }
      if($wr==1){
         $fsave=$wr_base_192[0]."|".$wr_base_192[1]."|192\n";
         fputs( $fp, $fsave);
         $fsave=$wr_base_128[0]."|".$wr_base_128[1]."|128\n";
         fputs( $fp, $fsave);
         $fsave=$wr_base_256[0]."|".$wr_base_256[1]."|256\n";
         fputs( $fp, $fsave);
         $fsave=$wr_base_64[0]."|".$wr_base_64[1]."|64\n";
         fputs( $fp, $fsave);
      }
     fclose($fp);
 
  if($i_ch>=287*4){

    echo $i_ch;
    $i1=0;
      include("../config.php");
        $peak="../".$peak_base;
         $base = file("$peak");
 
       $cut=($i_ch-287*4);

           $fp = fopen($peak, "w" );

         foreach ($base as $fbase) {

          $base_t[$i1]=$fbase;

            if($i1==0){fputs( $fp, $fbase);}
              if($i1>=$cut and $i1>=1){
                fputs( $fp, $fbase);

              } 
           $i1++;
         }
     fclose($fp);
     $check=$base_t[$i1-2];
  }

$check_base = explode("|", $base_t[$i1-50]);


      include("../3/Naked.php");
      $rt=rand(1,1000);

      $time_d=date("d", $timenow);  
      $time_d_old=date("d", $check_base[0]); 



      echo "<div class=content_stat_graph>$time
          <img src=../chart/Naked.png?".$rt." border=0> 
           </div>
          ";
      
      echo "$time_d - $time_d_old";

      if($time_d!=$time_d_old){

        include("../config.php");
         $file = "../".$zakaz_base;
           $fp = fopen($file, "w" );

            for ($i = 7; $i <= 17; $i++) { 
 
                $fsave=$i."|\n";

                fputs( $fp, $fsave);

            }
            echo "Стол заказов обновлен <br>";
          fclose($fp);
      }

 echo "<br><br>";

    $time4from40 = time();

   $fivefrom40="5from40_time.txt";
     $base = file($fivefrom40);

       foreach ($base as $fbase) {
         
           if($fbase+900<=$time4from40){
             $fp = fopen($fivefrom40, "w" );
                fputs( $fp, $time4from40);
               fclose($fp);

              $time4 =date("H.i.s", $time4from40+900);
              $time_n = date("H.i.s", $time4from40);
              echo "5 из 40 обновлено<br><br>";

               include("1from40.php");
               include("new_track.php");
           }
       }

?>

