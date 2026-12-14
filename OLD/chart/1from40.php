<?php

include("../config.php");
require_once dirname(__FILE__) . '/top40_sort.php';
            
      $file = "../".$tracks_base;
      $file_r = file("$file");
      $i1=0;

    foreach($file_r as $show){
       $fbase = explode("|", $show);

        $minus=time();
        $top=(($minus-$fbase[2])/1339000)/15;
        $top=round($top)+3;
        
        $dt=date("d.m.y", $fbase[2]);

       $fbase[1]=$fbase[1]-$top;
       if($fbase[1]<=0)$fbase[1]=0;

       if($fbase[0]=="Thumbs.db"){$fbase[1]=$fbase[1]-10000000;};


       $track_fin[$i1] = $fbase[1]."|".$fbase[0]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4];
      $i1++;     
   }

    $track_fin = sort_top40_tracks($track_fin);

        $file_top40 = "../data/top40.txt";
        $fp_top40 = fopen($file_top40, "w" );
  
       $i=0;
          foreach($track_fin as $base_40){
                           
            $fsave_top40=$base_40;
           if($i<=39){fputs( $fp_top40, $fsave_top40);}
           $i++; 
 
          }

    fclose($fp_top40);


   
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
           }

        sort($track_fin1);
  
       $file_5 = "../m3u/1from40.m3u";
       $fp = fopen($file_5, "w" );
 
       $fsave = "#EXTM3U\n";
 
         fputs( $fp, $fsave);
      

       $trk=rand(1, 2);

       //$fsave = "#EXTINF:200,sttop3_".$trk.".mp3\n"; 
       //fputs( $fp, $fsave);
       //$fsave = "C:\SAM\Music\Sound FX\Top\sttop3_".$trk.".mp3\n";
       //fputs( $fp, $fsave);

        for ($i = 0; $i <= 0; $i++) {
                $fbase = explode("|", $track_fin1[$i]);
                 echo "$fbase[1] - $fbase[4] : $fbase[2]<br>";

                 if($fbase[4]=="house")$fbase[4]="House";
                 if($fbase[4]=="trance")$fbase[4]="Trance";
             
               $fsave = "#EXTINF:200,$fbase[1]\n"."C:\SAM\Music\\$fbase[4]\\$fbase[1]\n";
 
             fputs( $fp, $fsave);   

           }

       //$fsave = "#EXTINF:200,intop3.mp3\n";  
       //fputs( $fp, $fsave);
       //$fsave = "C:\SAM\Music\Sound FX\Top\intop3.mp3\n";
       //fputs( $fp, $fsave);

   fclose($fp);
?>

