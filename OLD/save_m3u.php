<?

      include("config.php");
       $file = $zakaz_base;
        $file_r1 = file("$file");

                 foreach($file_r1 as $show1){ 
                     $time_m = explode("|", $show1);

                     if($time_m[0]==7)$m3u="7_45a.m3u";
                     if($time_m[0]==8)$m3u="8_45a.m3u"; 
                     if($time_m[0]==9)$m3u="9_45a.m3u"; 
                     if($time_m[0]==10)$m3u="10_45a.m3u"; 
                     if($time_m[0]==11)$m3u="11_45a.m3u"; 
                     if($time_m[0]==12)$m3u="12_45a.m3u"; 
                     if($time_m[0]==13)$m3u="13_45a.m3u"; 
                     if($time_m[0]==14)$m3u="14_45a.m3u";
                     if($time_m[0]==15)$m3u="15_45a.m3u";
                     if($time_m[0]==16)$m3u="16_45a.m3u";
                     if($time_m[0]==17)$m3u="17_45a.m3u";

                        $file_m3u="m3u/".$m3u;

                       $fp = fopen($file_m3u, "w" );

                       $st_block="#EXTINF:200,anons Stol_zakazov \n"."D:\SAM\Sound FX\Anons\anons Stol_zakazov.mp3\n";

                       $fsave="#EXTM3U \n";

                       fputs( $fp, $fsave);
                       fputs( $fp, $st_block);

                        $tracks = explode("~", $time_m[1]);

                        foreach($tracks as $tracks_sh){
                          $track_wr = explode("^", $tracks_sh);

                           $count=strlen($track_wr[0]); 

                            if($count>=2){$track_wr[0]="#EXTINF:200,$track_wr[0] \n"."D:\SAM\\".$track_wr[1]."\\".$track_wr[0].".mp3 \n";}

                           fputs( $fp, $track_wr[0]);

                         }
                         fclose($fp);

                }

?>
