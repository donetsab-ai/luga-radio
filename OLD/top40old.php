<?

$swidth=300;
 include("config.php");

echo " <script type=text/javascript src=js/script.js></script>";

      $tracka_base = file("$tracks_base");


$file = $tracks_base;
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

    sort($track_fin);
    $track_fin = array_reverse($track_fin);

    
 
        echo "<div class=header_air><div class=otstup></div> Top 40 best tracks: </div><br>";

        $i=0;
        $i1=5;
        $result = count($track_fin);

        	echo "

 					 <div id=container>
    				  <div id=content2>
        	";

     $gigi=0;


        foreach($track_fin as $fbase_sh){

         $id_s = "#page2#mn".$gigi;
         $id_s1 = "page2#mn".$gigi;



           $fbase = explode("|", $fbase_sh);
  
            if($fbase[3]=="house"){ $link="http://lradio.in/mp3_lradio/main/base/house/".$fbase[1];};
            if($fbase[3]=="trance"){ $link="http://lradio.in/mp3_lradio/main/base/trance/".$fbase[1];};


if($fbase [3]=="trance"){
  $FILENAME="http://lradio.in/mp3_lradio/main/base/trance/".$fbase[1];
  $link_cl="./mp3/count/clicks_download.php?uri=http://lradio.in/mp3_lradio/main/base/trance/".$fbase[1]."&uriq=./lradio.in/mp3_lradio/".$fbase[1]."&track=".$fbase[1]."&file=base.txt&folder=trance&vote=1";
  $vote_c1="./mp3/count/clicks.php?uri=http://lradio.in/mp3_lradio/main/base/trance/".$fbase[1]."&uriq=./lradio.in/mp3_lradio/".$fbase[1]."&track=".$fbase[1]."&file=base.txt&folder=trance";
   $img_ch="trance";
      $img_ch_fn="trance1";
    $vote_c1_plus=$vote_c1."&vote=1";
    $vote_c1_minus=$vote_c1."&vote=-1";
}
if($fbase [3]=="house"){
  $FILENAME="http://lradio.in/mp3_lradio/main/base/house/".$fbase[1];
  $link_cl="./mp3/count/clicks_download.php?uri=http://lradio.in/mp3_lradio/main/base/house/".$fbase[1]."&uriq=./lradio.in/mp3_lradio/".$fbase[1]."&track=".$fbase[1]."&file=base.txt&folder=house&vote=1";
  $vote_c1="./mp3/count/clicks.php?uri=http://lradio.in/mp3_lradio/main/base/house/".$fbase[1]."&uriq=./lradio.in/mp3_lradio/".$fbase[1]."&track=".$fbase[1]."&file=base.txt&folder=house";
   $img_ch="house";
      $img_ch_fn="house1";
    $vote_c1_plus=$vote_c1."&vote=1";
    $vote_c1_minus=$vote_c1."&vote=-1";
}


    $chk_time=time();

    if($fbase [2]+6700000>=$chk_time){
       $new_track=1;}else{$new_track=0;}



            $fbase_mp3 = explode(".mp3", $fbase[1]);

              $playlista = substr ($fbase_mp3[0], 0, $swidth);            
 
              $playlista_sh = explode("-", $playlista);

           if($i<=39){$i++;

            $content_sh='5'; 

             if($csh==0){
        echo "<div class=setka> 
               <div class=header_air2>
               <div class=header_img_house>";
              if($new_track==1){echo"<div class=num_main>&nbspnew</div>";}else{echo"<div class=num_main1></div>";}
         echo"  <div class=$img_ch><div class=otstup_s> </div>$img_ch</div>
              </div>

              <div class=header_efir_track><div class=otstup></div>$playlista_sh[0]</div>
              <div class=header_efir_name_m>$playlista_sh[1] $playlista_sh[2] $playlista_sh[3]</div>
              ";
              if($link_cl!=""){echo"<div class=header_img_down onclick=\"window.open('$link_cl', '_blank')\" style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><div class=vote_tr_ch_head1> </div><img width=30 align=right valign=middle height=30 src=./img/download2.png alt='Скачать трек'></div>";}
              else{echo"<div class=header_img_down></div>";}
              echo"<div id=vote_tr><div id=vote_res></div>
              <div class=vote_tr_ch_head1> </div>
                          <div class=vote_tr_ch onclick='javascript:votep($i);' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><img width=15 align=right valign=middle height=15 src=./img/plus.png></div>
                          <div class=vote_tr_ch onclick='javascript:votem($i);' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><img width=15 align=right valign=middle height=15 src=./img/minus.png></div>
                              <input type=hidden id='vote_plus$i' name='vote_plus$i' value='$vote_c1_plus'>
                                <input type=hidden id='vote_minus$i' name='vote_minus$i' value='$vote_c1_minus'>
                                  <input type=hidden id='track$i' name='track$i' value='$playlista_sh[0] - $playlista_sh[1] $playlista_sh[2] $playlista_sh[3]'>
                     </div>
                    </div>
                    </div>
                    ";

                   $csh=1;
                }else{
        echo "<div class=setka> 
               <div class=header_air1>
               <div class=header_img_house>";
              if($new_track==1){echo"<div class=num_main>&nbspnew</div>";}else{echo"<div class=num_main1></div>";}
         echo"  <div class=$img_ch><div class=otstup_s> </div>$img_ch</div>
              </div>


              <div class=header_efir_track><div class=otstup></div>$playlista_sh[0]</div>
              <div class=header_efir_name_m>$playlista_sh[1] $playlista_sh[2] $playlista_sh[3]</div>
              ";
              if($link_cl!=""){echo"<div class=header_img_down onclick=\"window.open('$link_cl', '_blank')\" style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><div class=vote_tr_ch_head1> </div><img width=30 align=right valign=middle height=30 src=./img/download2.png alt='Download'></div>";}
              else{echo"<div class=header_img_down></div>";}
              echo"<div id=vote_tr><div id=vote_res></div>
              <div class=vote_tr_ch_head1> </div>
                          <div class=vote_tr_ch onclick='javascript:votep($i);' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><img width=15 align=right valign=middle height=15 src=./img/plus.png></div>
                          <div class=vote_tr_ch onclick='javascript:votem($i);' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><img width=15 align=right valign=middle height=15 src=./img/minus.png></div>
                              <input type=hidden id='vote_plus$i' name='vote_plus$i' value='$vote_c1_plus'>
                                <input type=hidden id='vote_minus$i' name='vote_minus$i' value='$vote_c1_minus'>
                                  <input type=hidden id='track$i' name='track$i' value='$playlista_sh[0] - $playlista_sh[1] $playlista_sh[2] $playlista_sh[3]'>
                     </div>
                    </div>
                    </div>";
                    $csh=0;}
              $gigi++;

           }else{$i++;}
           
        }

echo"


    </div>
    </div>
    <div class=airfill></br>
"

?>