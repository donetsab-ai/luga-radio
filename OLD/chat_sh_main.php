<? 
    echo "<div class=header_air_chat>";
        
 include("config.php");

  $basefile=$chat_base;
  $base = file("$basefile");
  $i1=0;
    
  $base=array_reverse($base);

    foreach($base as $base_sh){
        $bchat = explode("^", $base_sh);
   
           $logn = "img/users/".$bchat[0].".jpg";
             if (file_exists($logn)) {
                $link=$logn;
             }else{$link = "img/users/nophoto.png";}

           if($i1<=4){
                 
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

     $bchat[2] = str_replace($emb[$i2], "<img src='chat/images/$smiles[$i2].gif' width=13>", $bchat[2]);
}
 
       $dlin=strlen($bchat[0]);
       if($dlin>=15){ $bchat[0] = substr($bchat[0], 0, 15); $bchat[0]=$bchat[0].".."; }

             if($ch==0){
             echo "<div class=chat_main_header>
                   <div class=chat_main_img><img src='$link' width=20></div>
                   <div class=chat_main_name>$bchat[0]</div>
                   <div class=chat_main_text>$bchat[2]</div>
                   </div>
                   <div class=chat_main_time2>$bchat[1]</div>
                   
              ";$ch=1;}
              else{
               echo "<div class=chat_main_header1>
                   <div class=chat_main_img><img src='$link' width=20></div>
                   <div class=chat_main_name>$bchat[0]</div>
                   <div class=chat_main_text>$bchat[2]</div>
                   </div>
                   <div class=chat_main_time2a>$bchat[1]</div>
                  
               ";$ch=0; 
               }
           }
       $i1++; 
    }


        echo" <div class=bottom_chat onclick='javascript:chat_in();' onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">Send message</div></div>";
 $ch=0;
 $i=0;

 

 ?>