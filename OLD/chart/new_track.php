<?php

include("../config.php");
            
      $file = "../".$tracks_base;
      $file_r = file("$file");
      $i1=0;

    foreach($file_r as $show){
       $fbase = explode("|", $show);

       if($fbase[3]=="house" or $fbase[3]=="trance"){
         $track_fin[$i1] = $fbase[2]."|".$fbase[0]."|".$fbase[1]."|".$fbase[3]."|".$fbase[4];
         $i1++;
       }

   }

    sort($track_fin);
 
      $track_fin = array_reverse($track_fin);
   
    for ($i = 0; $i <= 39; $i++) {
          $track_5_base[$i] = $track_fin[$i];

          $rand_base[$i]=$i;
    }
      $i1=0;

      shuffle($rand_base);

          foreach($track_5_base as $base){
                            
              $fbase = explode("|", $base);
                $track_fin1[$i1] = $rand_base[$i1]."|".$fbase[1]."|".$fbase[0]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4];
                $i1++;
                // echo "$track_fin1[$i1] <br>";
                 //echo $fbase[3];  

           }

        sort($track_fin1);
  
       $file_5 = "../m3u/new_track.m3u";
       $fp = fopen($file_5, "w" );
 
       $fsave = "#EXTM3U\n";
 
       //  fputs( $fp, $fsave);

       //$fsave = "#EXTINF:200,sttop3_new_track.mp3\n";  
       //fputs( $fp, $fsave);
       //$fsave = "C:\SAM\Music\Sound FX\Top\sttop3_new_track.mp3\n";
       fputs( $fp, $fsave);


        for ($i = 0; $i <= 0; $i++) {
                $fbase = explode("|", $track_fin1[$i]);
                 echo "$fbase[1] - $fbase[4]<br>";

                 if($fbase[4]=="house")$fbase[4]="House";
                 if($fbase[4]=="trance")$fbase[4]="Trance";
             
               $fsave = "#EXTINF:200,$fbase[1]\n"."C:\SAM\Music\\$fbase[4]\\$fbase[1]\n";
 
             fputs( $fp, $fsave);   

           }
   fclose($fp);
 
  
?>

