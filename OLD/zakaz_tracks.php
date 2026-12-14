<?

$search = (string)$_GET['search'];
$block = (string)$_GET['block'];

$i=0;

      include("config.php");
       $file = $tracks_base;
        $file_r = file("$file");

       foreach($file_r as $show){
         $fbase_m = explode("|", $show);
          $fbase = explode(".mp3", $fbase_m[0]);
           $ch = strtolower($fbase[0]);
             
             if($search==0){if($ch[0]=='a' or $ch[0]=='b' or $ch[0]=='c' or $ch[0]=='d'){ $result[$i]=$fbase[0]; $type[$i]=$fbase_m[3]; $i++;}}
             if($search==1){if($ch[0]=='e' or $ch[0]=='f' or $ch[0]=='g' or $ch[0]=='h'){ $result[$i]=$fbase[0]; $type[$i]=$fbase_m[3]; $i++;}}
             if($search==2){if($ch[0]=='i' or $ch[0]=='j' or $ch[0]=='k' or $ch[0]=='l'){ $result[$i]=$fbase[0]; $type[$i]=$fbase_m[3]; $i++;}}
             if($search==3){if($ch[0]=='n' or $ch[0]=='m' or $ch[0]=='o' or $ch[0]=='p'){ $result[$i]=$fbase[0]; $type[$i]=$fbase_m[3]; $i++;}}
             if($search==4){if($ch[0]=='q' or $ch[0]=='r' or $ch[0]=='s' or $ch[0]=='t'){ $result[$i]=$fbase[0]; $type[$i]=$fbase_m[3]; $i++;}}
             if($search==5){if($ch[0]=='u' or $ch[0]=='v' or $ch[0]=='w' or $ch[0]=='x' or $ch[0]=='y' or $ch[0]=='z'){ $result[$i]=$fbase[0]; $type[$i]=$fbase_m[3]; $i++;}}

         }
 sort($result);

 $bs=$block*20;
 $i2=10;

  foreach($result as $track){

     $track_sh=substr($track,0,70);

   if($i1>=$bs and $i1<=$bs+20){ 
      if($cw==0){

               echo "<div onclick='javascript:search_full($i2);' class=zakaz_tracks onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">&nbsp$track_sh</div>"; $cw=1;}
      else{


               echo "<div onclick='javascript:search_full($i2);' class=zakaz_tracks1 onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">&nbsp$track_sh</div>"; $cw=0;} 
 
   	 }
       echo "<input type=hidden name=track$i2 id=track$i2 value='$track'>";
    $i1++;  
    $i2++;   

}

 
  for ($i2 = 0; $i2 <= $i/20; $i2++) {
       $st=($i2*20);
       $res=($i2*20)+19;

  	      if($block!=$i2){echo"<div onclick='javascript:search_tr_block($search,$i2);' class=search_bottom_char_numb onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> $st - $res </div>";}
  	      else{echo"<div onclick='javascript:search_tr_block($search,$i2);' class=search_bottom_char_numb1 onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> $st - $res </div>";}

  }



?>