<?php

   include("config.php");

$show = $_GET['show'];
$day = $_GET['iday'];

    $show_ch = $_COOKIE["show_sh"];
     if($show_ch!=""){setcookie('show_sh', $show_ch, time()-3600);}
     setcookie('show_sh', $show, time()+3600);

$shows_file="./data/news.txt";
$shows_base = file("$shows_file");

 foreach($shows_base as $shows_base_ch){
       $shows_arr = explode("|", $shows_base_ch);
       if($shows_arr[0]==$show){$track=$shows_arr[1]; $text=$shows_arr[2];
           $time=date("d.m.Y" ,$shows_arr[0]);
       }
 }

             $logn = "img/news/".$show.".jpg";
             if (file_exists($logn)) {
                $link=$logn;
             }else{$link = "img/shows/noshow2.jpg";}


echo "<div><div class=header_air>
         <div class=news_left>&nbspNews: </div>
         <div class=news_right onclick='javascript:sh_news_all();' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">&nbsp&nbsp&nbspall feeds&nbsp&nbsp&nbsp</div>
    </div>

   <div class=show_sh_main>
     <div class=show_sh>

         <style>
             .news_block$i{
              display: inline-block;
              position: relative;
               padding-top: 0;
               width:150px;
               height:150px;
               vertical-align:middle;
                z-index: 50;
                background:rgba(255,255,255,0.05);
                background:url('$link');
                background-size: cover; 
                float:left;
                margin:7px;
              }
           

    .news_img_sh_header1{
        color: #ffffff;
        display: inline-block;
        font-family:arial;
        font-size:10px;
         font-weight:bold;
        padding-top: 0;
        width:150px;
        height:12px; 
        vertical-align:bottom;
         text-align: right;
        background:rgba(155,105,0,0.85);
 }

   .news_img_sh_header2{
        color: #ffffff;
        display: inline-block;
        font-family:arial;
        font-size:10px;
         font-weight:bold;
        padding-top: 0;
        width:150px;
        height:138px; 
        vertical-align:bottom;
        text-align: middle;
 }
  </style>

               <div class=news_block$i onclick='javascript:sh_news($i);' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">   
               <div class=news_img_sh_header2></div><div class=news_img_sh_header1 style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">$time</div></div>
        
 

        <p class=header_sh><b>$track</b></p><br>
           $text
        
       </div>
   </div>
";

    echo "<style>
                  input.sb {color:#5B5B5B;font: 12px Arial;height:20px;border:0px #414141 solid;background-image:url('./chat/images/fbg2.gif')}
                  input.sb2 { margin: 0px;font: 12px Arial; background:#9bc3e6 url('./chat/images/fbg4.gif') repeat-x; color: black; cursor:hand;)}
                </style>



                 <div class=header_podcast>&nbspComments</div>
                 <div class=comments>";
                       $comment_file = file("$comment_base_news");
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
                      <div class=comment_text><div class=comments_box>Leave your comment</div><div class=comments_box1 onclick='javascript:sh1();' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">reload
                        <input type=hidden id='ishow_m' name='ishow_m' value='$show'>
                      </div></div>
                       <div class=comment_text>";
                          include('comment_news/index.php');                        

                   echo"</div>
                      </div>
                </div>

                ";

?>

</div>
