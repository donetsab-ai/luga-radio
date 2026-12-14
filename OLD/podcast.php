<?

 include("config.php");

$swidth=300;

echo" <script type=text/javascript src=js/script.js></script>";
   
      $tracka_base = file("$tracks_file");

       $i=0;
       $best=0;



         foreach($tracka_base as $fbase_sh){

            $fbase = explode("|", $fbase_sh);
               $track_fin[$i]=$fbase[2]."|".$fbase[1]."|".$fbase[0];
                       
            $i++;
         }

        sort($track_fin);
        $track_fin=array_reverse($track_fin);


for ($i1 = 0; $i1 <= 17; $i1++) {
	           $track_fin_base = explode("|", $track_fin[$i1]);
               $track_fin_sh[$i1]=$track_fin_base[2]."|".$track_fin_base[1]."|".$track_fin_base[0];
}


 
        echo "<div class=header_air><div class=otstup></div> New mixes: </div>";

        $i=0;
        $i1=50;
        	echo "

 					 <div id=container>
        	";

     $gigi=0;


        foreach($track_fin_sh as $fbase_sh){

         $id_s = "#page2#mn".$gigi;
         $id_s1 = "page2#mn".$gigi;



           $fbase = explode("|", $fbase_sh);
  
            $link="http://lradio.in/mp3_lradio/main/podcast/".$fbase[0];

          $FILENAME=$link;


            $fbase_mp3 = explode(".mp3", $fbase[0]);

              $playlista = substr ($fbase_mp3[0], 0, $swidth);            
 
              $playlista_sh = explode("-", $playlista);

           if($i<=139){

            $content_sh='5'; 

            $dlin=strlen ($playlista_sh[0]);
            $local=substr($playlista_sh[0],0,$dlin-1);

                 if($local=="DJ Grom"){

                  $position = strpos($playlista_sh[1], "Retro Electro");

                    if ($position !== false) {
                       $local = "DJ Grom CY";
                    } 
                } 
            
             
            $logn = "./img/shows/".$local.".jpg";

             if (file_exists($logn)) {
                $link1=$logn;
             }else{$link1 = "img/shows/noshow2.jpg";}

             $fbase[2]=date("d.m.y", $fbase[2]);
           
             if($csh==0){
                   echo "<div class=setka>
                          <div class=header_air2_setka onclick='javascript:sh_show_pod($i);' onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">
                           <div class=header_img><img src='$link1' width=40></div>
                           <div class=header_podcast_track><div class=otstup></div>$playlista_sh[0]</div>
                           <div class=header_podcast_name_m>$playlista_sh[1] $playlista_sh[2] $playlista_sh[3]</div>
                           <div class=header_img_down onclick=\"location='$link'\" style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><div class=vote_tr_ch_head1> </div><img width=30 align=right valign=middle height=30 src=./img/download2.png></div>
                           <div class=header_efir_date>Добалено<br>$fbase[2]</div> 
                                            <input type=hidden id='ishow_m$i' name='ishow_m$i' value='$local'>

                           </div>  
                         </div>
                         </div>
                      ";
          

                   $csh=1;
                }else{
                   echo "<div class=setka>
                        <div class=header_air1_setka  onclick='javascript:sh_show_pod($i);' onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">
                           <div class=header_img><img src='$link1' width=40></div>
                           <div class=header_podcast_track><div class=otstup></div>$playlista_sh[0]</div>
                           <div class=header_podcast_name_m>$playlista_sh[1] $playlista_sh[2] $playlista_sh[3]</div>
                           <div class=header_img_down onclick=\"location='$link'\" style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><div class=vote_tr_ch_head1> </div><img width=30 align=right valign=middle height=30 src=./img/download2.png></div>
                           <div class=header_efir_date>Добалено<br>$fbase[2]</div> 
                                            <input type=hidden id='ishow_m$i' name='ishow_m$i' value='$local'>

                         </div>
                          </div>
                        ";
                    $csh=0;}
              $gigi++;
              $i++;

           }else{$i++;}
           
        }

                echo "<div class=header_air_otstup></div><div class=header_air><div class=otstup></div> Подкасты: </div><div class=header_air_otstup></div>
                      <div class=podcast_logo_box>";
    $i2=0;
     $show_base = file("$shows_file");  

        foreach($show_base as $fbase_sh){
               $show_base_ch = explode("|", $fbase_sh);
                   $show_base_sh[$i2]=$show_base_ch[3]."|".$show_base_ch[2];
               $i2++;
        }
         sort($show_base_sh);
         $i2=0;
         $chk=0;
         foreach($show_base_sh as $fbase_sh){
               $show_base_ch = explode("|", $fbase_sh);

             $logn = "./img/shows/".$show_base_ch[0].".jpg";

             if (file_exists($logn)) {
                $link1=$logn;
             }else{$link1 = "img/shows/noshow2.jpg";}

                  echo "
       
                           <div class=podcast_logo onclick='javascript:sh_show_pod($i);' >
                               <div class=img_pod_main_pod><span class='Nirvana'><img src='$link1' width=80></span></div>
                            <br>$show_base_ch[0] - $show_base_ch[1]</div>
                           <input type=hidden id='ishow_m$i' name='ishow_m$i' value='$show_base_ch[0]'>

                        ";


               $i2++;
                $i++;
        }



echo"</div> 

    <div class=airfill></br>
"

?>
