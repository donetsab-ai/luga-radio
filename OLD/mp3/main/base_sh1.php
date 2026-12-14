<?php

echo "
    <script type=text/javascript src=js/polz.js></script>  
";  

$wid=$_GET['val'];

$swidth=90;
 

 $foundtr=0;

$ip = $_SERVER['SERVER_ADDR'];



if($ip=="192.168.1.3"){$URL = "http://192.168.1.3:8000/admin.cgi?pass=lugaradio&sid=1&mode=viewxml&page=4";}else{$URL = "http://91.200.41.23:8000/admin.cgi?pass=rushcrew&sid=1&mode=viewxml&page=4";}

$sh = curl_init($URL);
curl_setopt( $sh, CURLOPT_URL, $URL);
curl_setopt( $sh, CURLOPT_USERPWD, "admin:lugaradio");
curl_setopt( $sh, CURLOPT_HEADER, false);
curl_setopt( $sh, CURLOPT_USERAGENT, $_SERVER['HTTP_USER_AGENT']); 
curl_setopt( $sh, CURLOPT_RETURNTRANSFER, true);
$file = curl_exec ( $sh );
curl_close( $sh );

$histbase1 = explode("<TITLE>", $file);
$histdate1 = explode("<PLAYEDAT>", $file);

$i=0;

foreach($histbase1 as $hs){

$hsstop = stripos($hs,"</TITLE>");
$hsstop = $hsstop - 0;
$histbase[$i] = substr($hs,0,$hsstop);

$i++;
}


$histbase2 = explode("<TITLE>", $file);
$histdate = explode("<PLAYEDAT>", $file);


function co_m1($uri)
{
   $url1="http://";
   $host=$_SERVER['HTTP_HOST'];
   $path1="/mp3/count/inc/clicks.dat";
   $main=$url1.$host.$path1;

$view = 0;

$fClicks = file($main);
$cnt = count($fClicks);
$fileSubStr1[0] = 0;
$str = $uri;

$f = explode('//', $uri); 

    for ($i = 0; $i < $cnt; $i++)
    {
        $fileSubStr = explode('::', $fClicks[$i]);

        if ($fileSubStr[0] == $f[1] )
        {
            $fileSubStr1[0] = $fileSubStr[1];
          }

   }
    $view = $str;

  echo '<font size=1 face=arial color=black>'.$fileSubStr1[0].'</font>';

}

$host=$_SERVER['HTTP_HOST'];


if($ip=="192.168.1.3"){$file_bd="http://".$host."/NEW/data/base.txt";}else{$file_bd="http://".$host."/data/base.txt";}


$file_backd = file ($file_bd);
$t=date("d.m.y");
$nt=0;



 include("configuration_base.php");

$basem1 = explode("\\", $song);


$history = $histbase;  

 foreach($file_backd as $mp3back){


     $show_fin = explode("|", $mp3back); 
 
  $datecount_ch = explode(".", $show_fin[2]); 

 
  $datecount_ch_t = explode(".", $t); 

  $century_t = mktime(12, 0, 0, $datecount_ch_t[1], $datecount_ch_t[0], $datecount_ch_t[2]);

  $con=86400*6;
   
  $FILEvis=$show_fin[0];
  $FILENAME_substr = $show_fin[0]; 

  $count_base=strlen($FILENAME_substr);
  $FILEvis=substr ($FILENAME_substr, 0, $count_base-4);
  $uril1=$PSS_HDIR1_d.'/'.$FILENAME_substr;
 
   

if($show_fin[3]=="trance"){
  $FILENAME="./mp3/count/clicks_download.php?uri=".$PSS_HDIR1_d.'/'.$FILENAME_substr."&uriq=".$PSS_HDIR2_d.$FILENAME_substr."&track=".$FILENAME_substr;
  $FILENAME_vote="uri=".$PSS_HDIR1_d.'/'.$FILENAME_substr."&uriq=".$PSS_HDIR2_d.$FILENAME_substr."&file=".$conffile."&folder=".$show_fin[3]."&vote=".$votesend;
  $FILENAME=$FILENAME."&file=".$conffile;
  $FILENAME=$FILENAME."&folder=".$show_fin[3];
}
if($show_fin[3]=="house"){
  $FILENAME="./mp3/count/clicks_download.php?uri=".$PSS_HDIR1h_d.'/'.$FILENAME_substr."&uriq=".$PSS_HDIR2_d.$FILENAME_substr."&track=".$FILENAME_substr;
  $FILENAME_vote="uri=".$PSS_HDIR1_d.'/'.$FILENAME_substr."&uriq=".$PSS_HDIR2_d.$FILENAME_substr."&file=".$conffile."&folder=".$show_fin[3]."&vote=".$votesend;
  $FILENAME=$FILENAME."&file=".$conffile;
  $FILENAME=$FILENAME."&folder=".$show_fin[3];
}


  $baseout_file_d[$nt]="$FILENAME|$FILEvis|$show_fin[1]|$show_fin[3]|$show_fin[2]";
  $baseout_file_d_vote[$nt]="$FILENAME_vote|$FILEvis|$show_fin[1]|$show_fin[3]|$show_fin[3]";


  $nt++; 
 }

asort($baseout_file_d);


foreach($baseout_file_d_vote as $baseout_file_vis_vote){

   $baseout_file_vis_m = explode("|", $baseout_file_vis_vote); 

$count=strlen($basem1[2])-1;
$name_b= substr ($basem1[2], 1, $count);
$name_sh= substr ($basem1[2], 1, 64);

if($baseout_file_vis_m[1] == $name_b and  $foundtr == 0){
 
     $vote_st = $baseout_file_vis_m[0];
}


}

$i1=0;
$i=2;
  $chislo="";
       if (is_array($history)) { 
            for ($i=0;$i<sizeof($history);$i++) { 

            $found=0;
                $basem = explode("\\", $histbase[$i+1]);

                $pdate = $histdate[$i+1];
             
          $chislo = (int)$pdate;

          if($found == 0){ $found = substr_count($basem[2], 'perebivka')+substr_count($basem[2], 'anons')+substr_count($basem[2], 'top3');  
               $chislo = (int)$basem[2]; 
         }
              if($chislo>0 and $chislo<=9999){ $found=1; }



              if($found == 0){ $found = substr_count($basem[2], 'perebivka')+substr_count($basem[2], 'anons')+substr_count($basem[2], 'top3');  }
                        
              

          if($found == 0 and $i1<=5){  


                  $sh=date("G:i", $pdate); 

                   $shplus = explode(":", $sh);
                   $shplus[0]=$shplus[0]+0;
                  $sh =  $shplus[0].":".$shplus[1];               

                  $mbase[$i1]=$basem[2];
                  $mbase_sh[$i1]=$sh;
                  
                 $i1++;
             }
          

            } 
        } else { 
            
        } 
     

     $mbaser = $mbase;
     $mbase_sh1 = $mbase_sh;
     $i=0;

     $found_y = explode("perebivka",$mbase_sh1[$i]);
     $found_y1 = explode("anons",$mbase_sh1[$i]);


     echo "<div class=header_air_block><div class=otstup></div> On Air:  </div>";

    $ch=0;
     foreach($mbaser as $sh1){
       $playlista = $sh1;
 
     if($found_y != "" and $found_y1 != ""){

         $playlista_sh = explode("-",$playlista);
         $chk_top40_tr=$playlista;


           if($playlista_sh[2]!=""){$playlista_sh[1]=$playlista_sh[1]."-".$playlista_sh[2];}
           if($playlista_sh[3]!=""){$playlista_sh[1]=$playlista_sh[1]."-".$playlista_sh[3];}
           if($playlista_sh[4]!=""){$playlista_sh[1]=$playlista_sh[1]."-".$playlista_sh[4];}          
        
      $shows_file="../../data/air_base.txt";
      $shows_base = file("$shows_file");
      $my_str='(Lugaradio)';
      $my_str1='(lugaradio)';
      $my_str2='(lugaradio)';
      $my_str3='(shepel)';
      $my_str4='top3';
      $pos = strpos($playlista, $my_str);
      $pos1 = strpos($playlista, $my_str1);
      $pos2 = strpos($playlista, $my_str2);
      $pos3 = substr_count($playlista, $my_str3);
      $pos4 = strpos($playlista, $my_str4);

      $file_airbase = file ($airbase);
         foreach($file_airbase as $file_airbase_ch){
             $arr_air = explode("|", $file_airbase_ch);
             if(strpos($playlista, $arr_air[2])!="")$show_found=1;
           }

      
      if($pos!="" or $pos1!="" or $pos2!="" or $pos4!="" or $show_found==1){
          foreach($shows_base as $shows_base_ch){
             $arr = explode("|", $shows_base_ch);

            if($arr[2]!=""){
                $chek=strtolower($playlista_sh[1]);
                $chek1=strtolower($arr[2]);
                $chek_m=strtolower($playlista_sh[0]);
                $chek_m1=strtolower($arr[3]);

                $pos1 = strpos($chek, $chek1);
                $pos2 = strpos($chek_m, $chek_m1);

              }

            if($pos1!="" or $pos2!=""){
             $logn = "../../img/shows/".$arr[3].".jpg";
             if (file_exists($logn)) {
                $link=$logn;
             }else{$link = "img/shows/noshow2.jpg";}
           
               $sh_show=$arr[3];
               $sh_day=$arr[0];
            }
          }
      }

$top40="../../data/top40.txt";
$top40_file=file("$top40");


foreach($baseout_file_d as $baseout_file_vis){



   $baseout_file_vis_m = explode("|", $baseout_file_vis); 

           

$count=strlen($playlista)-1;
$name_b= substr ($playlista, 1, $count);
$name_sh= substr ($playlista, 1, 64);

if($baseout_file_vis_m[1] == $name_b){
    $foundtr=1;
    $chk_time=time();

    if($baseout_file_vis_m[4]+3550000>=$chk_time){
       $new_track=1;}else{$new_track=0;}

     $down=$baseout_file_vis_m[0]; 

if($baseout_file_vis_m=="house"){ $link="http://lradio.in/mp3_lradio/main/base/house/".$fbase[1];};
            if($baseout_file_vis_m=="trance"){ $link="http://lradio.in/mp3_lradio/main/base/trance/".$fbase[1];};
                   if($baseout_file_vis_m=="chill"){ $link="http://lradio.in/mp3_lradio/main/base/chill/".$fbase[1];};
                          if($baseout_file_vis_m=="RE"){ $link="http://lradio.in/mp3_lradio/main/base/RE/".$fbase[1];};


if($baseout_file_vis_m[3]=="trance"){
  $FILENAME="http://lradio.in/mp3_lradio/main/base/trance/".$baseout_file_vis_m[1];
  $link_cl="./mp3/count/clicks_download1.php?uri=http://lradio.in/mp3_lradio/main/base/trance/".$baseout_file_vis_m[1]."&uriq=./lradio.in/mp3_lradio/".$baseout_file_vis_m[1]."&track=".$baseout_file_vis_m[1]."&file=base.txt&folder=trance&vote=1";
  $vote_c1="./mp3/count/clicks.php?uri=http://lradio.in/mp3_lradio/main/base/trance/".$baseout_file_vis_m[1]."&uriq=./lradio.in/mp3_lradio/".$baseout_file_vis_m[1]."&track=".$baseout_file_vis_m[1]."&file=base.txt&folder=trance";
   $img_ch="trance";
    $vote_c1_plus=$vote_c1."&vote=1";
    $vote_c1_minus=$vote_c1."&vote=-1";
}
if($baseout_file_vis_m[3]=="house"){
  $FILENAME="http://lradio.in/mp3_lradio/main/base/house/".$baseout_file_vis_m;
  $link_cl="./mp3/count/clicks_download1.php?uri=http://lradio.in/mp3_lradio/main/base/house/".$baseout_file_vis_m[1]."&uriq=./lradio.in/mp3_lradio/".$baseout_file_vis_m[1]."&track=".$baseout_file_vis_m[1]."&file=base.txt&folder=house&vote=1";
  $vote_c1="./mp3/count/clicks.php?uri=http://lradio.in/mp3_lradio/main/base/house/".$baseout_file_vis_m[1]."&uriq=./lradio.in/mp3_lradio/".$baseout_file_vis_m[1]."&track=".$baseout_file_vis_m[1]."&file=base.txt&folder=house";
   $img_ch="house";
    $vote_c1_plus=$vote_c1."&vote=1";
    $vote_c1_minus=$vote_c1."&vote=-1";
}
if($baseout_file_vis_m[3]=="chill"){
  $FILENAME="http://lradio.in/mp3_lradio/main/base/chill/".$baseout_file_vis_m[1];
  $link_cl="./mp3/count/clicks_download1.php?uri=http://lradio.in/mp3_lradio/main/base/chill/".$baseout_file_vis_m[1]."&uriq=./lradio.in/mp3_lradio/".$baseout_file_vis_m[1]."&track=".$baseout_file_vis_m[1]."&file=base.txt&folder=chill&vote=1";
  $vote_c1="./mp3/count/clicks.php?uri=http://lradio.in/mp3_lradio/main/base/chill/".$baseout_file_vis_m[1]."&uriq=./lradio.in/mp3_lradio/".$baseout_file_vis_m[1]."&track=".$baseout_file_vis_m[1]."&file=base.txt&folder=chill";
   $img_ch="chill";
    $vote_c1_plus=$vote_c1."&vote=1";
    $vote_c1_minus=$vote_c1."&vote=-1";
}
if($baseout_file_vis_m[3]=="RE"){
  $FILENAME="http://lradio.in/mp3_lradio/main/base/RE/".$baseout_file_vis_m[1];
  $link_cl="./mp3/count/clicks_download1.php?uri=http://lradio.in/mp3_lradio/main/base/RE/".$baseout_file_vis_m[1]."&uriq=./lradio.in/mp3_lradio/".$baseout_file_vis_m[1]."&track=".$baseout_file_vis_m[1]."&file=base.txt&folder=RE&vote=1";
  $vote_c1="./mp3/count/clicks.php?uri=http://lradio.in/mp3_lradio/main/base/RE/".$baseout_file_vis_m[1]."&uriq=./lradio.in/mp3_lradio/".$baseout_file_vis_m[1]."&track=".$baseout_file_vis_m[1]."&file=base.txt&folder=RE";
   $img_ch="RE";
    $vote_c1_plus=$vote_c1."&vote=1";
    $vote_c1_minus=$vote_c1."&vote=-1";
}

     if($baseout_file_vis_m[3]=="trance"){
        $track='mp3_lradio/main/base/trance/'.$baseout_file_vis_m[1].'.mp3';
        $img_ch="trance";
     }
     if($baseout_file_vis_m[3]=="house"){
        $track='mp3_lradio/main/base/house/'.$baseout_file_vis_m[1].'.mp3';
        $img_ch="house";
     }
     if($baseout_file_vis_m[3]=="chill"){
        $track='mp3_lradio/main/base/chill/'.$baseout_file_vis_m[1].'.mp3';
        $img_ch="chill";
     }
     if($baseout_file_vis_m[3]=="RE"){
        $track='mp3_lradio/main/base/RE/'.$baseout_file_vis_m[1].'.mp3';
        $img_ch="RE";
     }

   }
}


$chk_top40_tr=$chk_top40_tr.".mp3";

$top_found=0;
foreach($top40_file as $top40_ch){

  $top40_ch_sh = explode("|", $top40_ch);
  
    $top40_ch_sh[1]=" ".$top40_ch_sh[1];

     if($top40_ch_sh[1]==$chk_top40_tr){$top_found=1;}
}

  
 if($pos3==1){$i=1;}

     if($i>=1){
      if($ch==0){
        if($sh_show==""){
         echo "<div class=header_air2>
               <div class=header_img_house>";
              if($new_track==1){echo"<div class=num_main>&nbspnew</div>";}else{echo"<div class=num_main1></div>";}
         echo"  <div class=$img_ch><div class=otstup_s> </div>$img_ch</div>
              </div>

              <div class=header_efir_time>$mbase_sh1[$i]";
                 if($top_found==1){echo "<div class=top40><div class=otstup_s> </div>Top40</div>";}
              echo"
              </div>
              <div class=header_efir_track>$playlista_sh[0]</div>
              <div class=header_efir_name_m>$playlista_sh[1] $playlista_sh[2] $playlista_sh[3]</div>";
              if($track!=""){echo"<div class=header_img_down onclick=\"window.open('$link_cl', '_blank')\" style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><div class=vote_tr_ch_head1> </div><img width=30 align=right valign=middle height=30 src=./img/download2.png></div>";
                echo"<div id=vote_tr><div id=vote_res></div>
                          <div class=vote_tr_ch_head> </div>
                          <div class=vote_tr_ch onclick='javascript:votep($i);' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><img width=15 align=right valign=middle height=15 src=./img/plus.png></div>
                          <div class=vote_tr_ch onclick='javascript:votem($i);' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><img width=15 align=right valign=middle height=15 src=./img/minus.png></div>
                              <input type=hidden id='vote_plus$i' name='vote_plus$i' value='$vote_c1_plus'>
                                <input type=hidden id='vote_minus$i' name='vote_minus$i' value='$vote_c1_minus'>
                                  <input type=hidden id='track$i' name='track$i' value='$playlista_sh[0] - $playlista_sh[1] $playlista_sh[2] $playlista_sh[3]'>
                     </div>
                    </div>";
              }
              else{echo"<div class=header_img_down></div></div>";}

         }else{
        echo "<div class=header_air2 onclick='javascript:sh_show($i);' onmouseover=\"this.style.backgroundColor='#c66a6a'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">
              <div class=header_img><img src='$link' width=40></div>
              <div class=header_efir_time>$mbase_sh1[$i]</div>
              <div class=header_efir_track>$playlista_sh[0]</div>
              <div class=header_efir_name_m>$playlista_sh[1] $playlista_sh[2] $playlista_sh[3]</div>
              <input type=hidden id='ishow$i' name='ishow$i' value='$sh_show'>
                   <input type=hidden id='iday$i' name='iday$i' value='$sh_day'>
               <div class=header_img_down><div class=vote_tr_ch_head> </div><img width=30 align=right valign=middle height=30 src=./img/mix1.png></div></div>";
               $sh_show="";
         }
        $ch=1;
      }else{
        if($sh_show==""){
        echo "<div class=header_air3>
              <div class=header_img_house>";
              if($new_track==1){echo"<div class=num_main>&nbspnew</div>";}else{echo"<div class=num_main1></div>";}
              echo"  <div class=$img_ch><div class=otstup_s> </div>$img_ch</div>
              </div>

              <div class=header_efir_time>$mbase_sh1[$i]";
                 if($top_found==1){echo "<div class=top40><div class=otstup_s> </div>Top40</div>";}
              echo"
              </div>
              <div class=header_efir_track>$playlista_sh[0]</div>
              <div class=header_efir_name_m>$playlista_sh[1] $playlista_sh[2] $playlista_sh[3]</div>";
              if($track!=""){echo"<div class=header_img_down onclick=\"window.open('$link_cl', '_blank')\" style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><div class=vote_tr_ch_head1> </div><img width=30 align=right valign=middle height=30 src=./img/download2.png></div>";
                echo"<div id=vote_tr><div id=vote_res></div>
                          <div class=vote_tr_ch_head> </div>
                          <div class=vote_tr_ch onclick='javascript:votep($i);' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><img width=15 align=right valign=middle height=15 src=./img/plus.png></div>
                          <div class=vote_tr_ch onclick='javascript:votem($i);' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><img width=15 align=right valign=middle height=15 src=./img/minus.png></div>
                              <input type=hidden id='vote_plus$i' name='vote_plus$i' value='$vote_c1_plus'>
                                <input type=hidden id='vote_minus$i' name='vote_minus$i' value='$vote_c1_minus'>
                                  <input type=hidden id='track$i' name='track$i' value='$playlista_sh[0] - $playlista_sh[1] $playlista_sh[2] $playlista_sh[3]'>
                     </div>
                    </div>";
              }
              else{echo"<div class=header_img_down></div></div>";}

         }else{
        echo "<div class=header_air1 onclick='javascript:sh_show($i);' onmouseover=\"this.style.backgroundColor='#c66a6a'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">
              <div class=header_img><img src='$link' width=40></div>
              <div class=header_efir_time>$mbase_sh1[$i]</div>
              <div class=header_efir_track>$playlista_sh[0]</div>
              <div class=header_efir_name_m>$playlista_sh[1] $playlista_sh[2] $playlista_sh[3]</div>
              <input type=hidden id='ishow$i' name='ishow$i' value='$sh_show'>
                   <input type=hidden id='iday$i' name='iday$i' value='$sh_day'>
               <div class=header_img_down><div class=vote_tr_ch_head> </div><img width=30 align=right valign=middle height=30 src=./img/mix1.png></div></div>";
               $sh_show="";
         }
        $ch=0; 
      }}

  if($pos3==1){$i=1;}
       if($i==0){
               if($sh_show==""){


        echo "<div class=header_air_main2>
              <div class=header_img_house>";
              if($new_track==1){echo"<div class=num_main>&nbspnew</div>";}else{echo"<div class=num_main1></div>";}
         echo"  <div class=$img_ch><div class=otstup_s> </div>$img_ch</div>
              </div>
              <div class=header_efir_time>$mbase_sh1[$i]";
                 if($top_found==1){echo "<div class=top40><div class=otstup_s> </div>Top40</div>";}
              echo"
              </div>
              
              <div class=header_efir_track><b>$playlista_sh[0]</b></div>
              <div class=header_efir_name_m><b>$playlista_sh[1]</b></div>
              ";
              if($track!=""){echo"<div class=header_img_down onclick=\"window.open('$link_cl', '_blank')\" style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><div class=vote_tr_ch_head> </div><img width=30 align=right valign=middle height=30 src=./img/download2.png></div>";
                           echo"<div id=vote_tr><div id=vote_res></div>
                            <div class=vote_tr_ch_head> </div>
                          <div class=vote_tr_ch onclick='javascript:votep($i);' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><img width=15 align=right valign=middle height=15 src=./img/plus.png></div>
                          <div class=vote_tr_ch onclick='javascript:votem($i);' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><img width=15 align=right valign=middle height=15 src=./img/minus.png></div>
                              <input type=hidden id='vote_plus$i' name='vote_plus$i' value='$vote_c1_plus'>
                                <input type=hidden id='vote_minus$i' name='vote_minus$i' value='$vote_c1_minus'>
                                  <input type=hidden id='track$i' name='track$i' value='$playlista_sh[0] - $playlista_sh[1] $playlista_sh[2] $playlista_sh[3]'>
                     </div>
                    </div>";}
              else{echo"<div class=header_img_down></div></div>";}

         }else{
        echo "<div class=header_air_main2 onclick='javascript:sh_show($i);' onmouseover=\"this.style.backgroundColor='#c66a6a'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">
              <div class=header_img><img src='$link' width=40></div>
              <div class=header_efir_time><b>$mbase_sh1[$i]</b></div>
              <div class=header_efir_track><b>$playlista_sh[0]</b></div>
              <div class=header_efir_name_m><b>$playlista_sh[1]</b></div>
        
                   <input type=hidden id='ishow$i' name='ishow$i' value='$sh_show'>
                   <input type=hidden id='iday$i' name='iday$i' value='$sh_day'>
               <div class=header_img_down><div class=vote_tr_ch_head> </div><img width=30 align=right valign=middle height=30 src=./img/mix1.png></div></div>";
               $sh_show="";
         }
         echo "<div class=header_air_block><div class=otstup></div> Tracks played: </div>";
        }


        $i++;


     }
}



foreach($baseout_file_d as $baseout_file_vis){

   $baseout_file_vis_m = explode("|", $baseout_file_vis); 

$count=strlen($basem1[2])-1;
$name_b= substr ($basem1[2], 1, $count);
$name_sh= substr ($basem1[2], 1, 64);


if($baseout_file_vis_m[1] == $name_b and  $foundtr == 0){

 $foundtr=1;


}

}




?>