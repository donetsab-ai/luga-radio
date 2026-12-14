<?php

$show = $_GET['show'];
     
     $show_ch = $_COOKIE["show_sh"];
     if($show_ch!=""){setcookie('show_sh', $show_ch, time()-3600);}
     setcookie('show_sh', $show, time()+3600);

$shows_file="./data/air_base.txt";
$shows_base = file("$shows_file");

 foreach($shows_base as $shows_base_ch){
       $shows_arr = explode("|", $shows_base_ch);

       if($shows_arr[3]==$show and $track==""){$track=$shows_arr[2]; $text=$shows_arr[8];

         if($shows_arr[4]==1)$online="Each month on air";
         if($shows_arr[5]==1)$online="Each month on air";
         if($shows_arr[6]==1)$online="Each month on air";
         if($shows_arr[7]==1)$online="Each month on air";
         if($shows_arr[4]==1 and $shows_arr[6]==1)$online="Each 2 weeks on air";
         if($shows_arr[5]==1 and $shows_arr[7]==1)$online="Each 2 weeks on air";
         if($shows_arr[7]==1 and $shows_arr[6]==1 and $shows_arr[5]==1 and $shows_arr[4]==1)$online="Weekly on air";

       }
 }

             $logn = "img/shows/".$show.".jpg";
             if (file_exists($logn)) {
                $link=$logn;
             }else{$link = "img/shows/noshow2.jpg";}


echo "<div id='load'><div class=header_air>
         <div class=news_left>&nbspMixshow</div>
         <div class=news_right onclick='javascript:sh_news_pod();' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">&nbsp&nbsp&nbspAll podcasts&nbsp&nbsp&nbsp</div>
    </div><br>

   <div class=show_sh_main>
     <div class=show_sh>
        <div class='sh_air_img'><img src='$link' width=150></div>
        <p class=header_sh><b>$show - $track</b></p><br>
        <p class=header_sh_air>$online</p>

        <br><br>

      
           $text
        
    </div>
   </div>";
 
   include("config.php");
  $csh=0;
   $tracka_base = file("$tracks_file");

           echo "<div class=header_air>&nbsp Podcasts: </div><br>";

   
   $ia=0;
   foreach($tracka_base as $fbase_sh){
      $fbase = explode("|", $fbase_sh);

        $fbase_ia[$ia]=$fbase[2]."|".$fbase[1]."|".$fbase[0];
        $ia++;
   }

   sort($fbase_ia);
   $fbase_ia = array_reverse($fbase_ia);

   foreach($fbase_ia as $fbase_sh){

    $fbase = explode("|", $fbase_sh);
       $f='..'.$fbase[2];

    $pos1 = strpos($f, $show);
    $playlista_sh = explode("-", $fbase[2]);
    $link="http://lradio.in/mp3_lradio/main/podcast/".$fbase[2];

            $position = strpos($show, "DJ Grom CY");
                    if ($position !== false) {
                      $position1 = strpos($playlista_sh[1], "Retro Electro");
                          if ($position1 !== false) {
                             $pos1=1;
                          } 
                    }


      if($pos1!=""){ 
 
        $logn = "./img/shows/".$show.".jpg";

             if (file_exists($logn)) {
                $link1=$logn;
             }else{$link1 = "img/shows/noshow2.jpg";}

              $fbase[2]=date("d.m.y", $fbase[0]);
 
      if($csh==0){
              echo "<div class=setka>
                          <div class=header_air2_setka onclick='javascript:sh_show_pod($i);' onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">
                           <div class=header_img><img src='$link1' width=40></div>
                           <div class=header_podcast_track><div class=otstup></div>$playlista_sh[0]</div>
                           <div class=header_podcast_name_m>$playlista_sh[1] $playlista_sh[2] $playlista_sh[3]</div>
                           <div class=header_img_down onclick=\"location='$link'\" style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><div class=vote_tr_ch_head1> </div><img width=30 align=right valign=middle height=30 src=./img/download2.png></div>
                           <div class=header_efir_date>Added<br>$fbase[2]</div> 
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
                           <div class=header_efir_date>Added<br>$fbase[2]</div> 
                                            <input type=hidden id='ishow_m$i' name='ishow_m$i' value='$local'>

                         </div>
                          </div>
                        ";
                    $csh=0;}
    }
   }

  echo "<style>
                  input.sb {color:#5B5B5B;font: 12px Arial;height:20px;border:0px #414141 solid;background-image:url('./chat/images/fbg2.gif')}
                  input.sb2 { margin: 0px;font: 12px Arial; background:#9bc3e6 url('./chat/images/fbg4.gif') repeat-x; color: black; cursor:hand;)}
                </style>

                  <div class=header_air_otstup></div>

                 <div class=header_podcast>&nbspComments</div>
                 <div class=comments>";
                       $comment_file = file("$comment_base");
                       foreach($comment_file as $comment_sh){
                            $comment = explode("|", $comment_sh);

if($comment[0]==$show){
                                        $logn = "./img/users/".$comment[3].".jpg";
                                        if (file_exists($logn)) {
                                        $link2=$logn;
                                        }else{$link2 = "img/shows/noshow2.jpg";}


  for ($i2=0; $i2<15; $i2++){ 
    $smiles[0] = "rolleyes";
    $smiles[1] = "wink";
    $smiles[2] = "cheesy";
    $smiles[3] = "grin";
    $smiles[4] = "angry";
    $smiles[5] = "sad";
    $smiles[6] = "shocked";
    $smiles[7] = "cool";
    $smiles[8] = "smiley";
    $smiles[9] = "tongue";
    $smiles[10] = "embarassed";
    $smiles[11] = "lipsrsealed";
    $smiles[12] = "undecided";
    $smiles[13] = "kiss";
    $smiles[14] = "cry";

    $emb[0] = "::)";
    $emb[1] = ";)";
    $emb[2] = ":cheesy:";
    $emb[3] = ":grin:";
    $emb[4] = ":angry:";
    $emb[5] = ":(";
    $emb[6] = ":o";
    $emb[7] = ":cool:";
    $emb[8] = ":)";
    $emb[9] = ":tongue:";
    $emb[10] = ":embarassed:";
    $emb[11] = ":lipsrsealed:";
    $emb[12] = ":-/";
    $emb[13] = ":kiss:";
    $emb[14] = ":cry:";

     $comment[2] = str_replace($emb[$i2], "<img src='chat/images/$smiles[$i2].gif' width=15>", $comment[2]);
}
    $time=date("d.m.Y  H:i:s" ,$comment[1]);

                     if($cn!=1){
                        echo"
                           <div class=comments_sh>
                           <div class=header_comments><img src='$link2' width=30></div>
                           <div class=header_comments_track>$comment[3]</div>
                           <div class=header_comments_name_m>$comment[2]</div>
                           <div class=header_comments_down></div>
                           <div class=header_comments_date>$time</div> 
                           </div>  
                         </div>";
                        $cn=1;                         
                      }else{
                        echo"
                           <div class=comments_sh1>
                           <div class=header_comments><img src='$link2' width=30></div>
                           <div class=header_comments_track>$comment[3]</div>
                           <div class=header_comments_name_m>$comment[2]</div>
                           <div class=header_comments_down></div>
                           <div class=header_comments_date>$time</div> 
                           </div>  
                         </div>";
                        $cn=0;        
                      }

}

                       }

            echo"</div>
                 <div class=comments id=comments>
                      <div class=comment_text><div class=comments_box>Оставь свой отзыв</div><div class=comments_box1 onclick='javascript:sh();' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">обновить
                        <input type=hidden id='ishow_m' name='ishow_m' value='$show'>
                      </div></div>
                       <div class=comment_text>";
                          include('comment/index.php');                        

                   echo"</div>
                      </div>
                </div>

                 
                ";

    
?>

</div>
