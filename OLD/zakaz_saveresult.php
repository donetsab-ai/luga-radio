<?
$logn = $_COOKIE["name"];
$track = (string)$_GET['track'];
$auth = (string)$_GET['auth'];
$time = (string)$_GET['time'];
$msg = (string)$_GET['msg'];
$pos = (string)$_GET['pos'];
$folder = (string)$_GET['folder'];

   echo "<div class=header_search1><b>$logn</b>, your order will be played at $time:45, $pos by list</div>";

echo "Choosen track: $track , $folder <br><br>";

if($msg!=''){echo "Comment: $msg";}else{echo "no comments";}

      include("config.php");
       $file = $zakaz_base;
        $file_r1 = file("$file");

      $tracka_base = file("$tracks_base");

$filetop40 = $tracks_base;
$file_rtop40 = file("$filetop40");
$track_sh=$track.".mp3";

    $fptop40 = fopen($filetop40, "w" );

   foreach($file_rtop40  as $show){
        $fbase = explode("|", $show);
         if($track_sh==$fbase[0]){$fbase[1]=$fbase[1]+2;}
           $track_fin = $fbase[0]."|".$fbase[1]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4];
             fputs( $fptop40, $track_fin);
   }
     fclose($fptop40);

    $fp = fopen($file, "w" );
     $i1=0;
      foreach($file_r1 as $show1){ 
          $time_m = explode("|", $show1);
           $time_base = explode("~", $time_m[1]);

            $fsave=$show1;

            if($time_m[0]==$time){

                foreach($time_base as $zakaz){ 
                   $zakaz_m = explode("^", $zakaz);
                    if($zakaz_m[1]!=""){$i1=1;
                  }
                }

                $show1= str_replace("\n", "", $show1);
 
                  if($i1==1){$fsave=$show1."~".$track."^".$folder."^".$auth."^".$msg."\n";}else{$fsave=$show1.$track."^".$folder."^".$auth."^".$msg."\n";}

            }
       
           fputs( $fp, $fsave);
      }

  fclose($fp);
        $file = $zakaz_base;
        $file_r1 = file("$file");

 
  $fsave="";
   for ($i = 7; $i <= 17; $i++) { 
           $file_m3u="zakazy/".$i.".m3u";
             $fp = fopen($file_m3u, "w" );

          foreach($file_r1 as $show1){ 
                $time_m = explode("|", $show1);
                 $time_base = explode("~", $time_m[1]);
               
               if($time_m[0]==$i){

                  foreach($time_base as $zakaz){ 
                   $zakaz_m = explode("^", $zakaz);

                     $fsave=$zakaz_m[0]."\n";
                
                   fputs( $fp, $fsave);
                  }                     
;
               }
           }
         fclose($fp);
    }

include("save_m3u.php");


echo "<div class=header_zakaz_block1><b>Orders for today</b></div>";
include("config.php");
  $file = $zakaz_base;
   $file_r1 = file("$file");
      $i=0;
      foreach($file_r1 as $show1){ 
         $i1=0;
          $time_m = explode("|", $show1);
           $time_base = explode("~", $time_m[1]);
  
            if($time_m[1]!="\n" and $time_m[1]!=""){ echo "<div class=header_zakaz_blockm>$time_m[0]:45</div><br>";}

            foreach($time_base as $zakaz){ 
                $zakaz_m = explode("^", $zakaz);

     if($zakaz_m[1]=="trance"){
        $track='mp3_lradio/main/base/trance/'.$baseout_file_vis_m[1].'.mp3';
        $img_ch="trance";
        $img_ch_num="trance_num";
    }
     if($zakaz_m[1]=="house"){
        $track='mp3_lradio/main/base/house/'.$baseout_file_vis_m[1].'.mp3';
        $img_ch="house";
         $img_ch_num="house_num";
     }
                
                if($zakaz_m[1]!=""){$i1++; 
                       if($pos==0){echo "<div class=header_zakaz_block_num>
                                          <div class=header_img_house>
                                            <div class=num>&nbsp$i1:</div>
                                            <div class=$img_ch_num>&nbsp$img_ch</div>
                                        </div>
                                        <div class=header_zakaz_block_num_main>
                                            <div class=header_zakaz_block_in> $zakaz_m[0]</div>
                                            <div class=header_zakaz_block_in> Ordered: <font color=orange>$zakaz_m[2]</font></div> 
                                            <div class=header_zakaz_block_in1> Comment: $zakaz_m[3]</div>
                                        </div>

                                         </div>"; $pos=1;}
                       else{echo "<div class=header_zakaz_block_num1>
                                          <div class=header_img_house>
                                            <div class=num>&nbsp$i1:</div>
                                            <div class=$img_ch_num>&nbsp$img_ch</div>
                                        </div>
                                        <div class=header_zakaz_block_num_main>
                                            <div class=header_zakaz_block_in> $zakaz_m[0]</div>
                                            <div class=header_zakaz_block_in> Ordered: <font color=orange>$zakaz_m[2]</font></div> 
                                            <div class=header_zakaz_block_in1> Comment: $zakaz_m[3]</div>
                                        </div>

                                         </div>"; $pos=0;}
                    }
            }

     }
 

?>