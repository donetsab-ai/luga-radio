<style>

		#msg_box{
			width:415px;
			height:35px;
			padding:2px;
			margin:0 auto;
			border:1px solid #000;
		}
</style>

<?

$search = (string)$_GET['search'];
$search_time = (string)$_GET['search_time'];
$folder = (string)$_GET['folder'];

$search = strtolower($search);

      include("config.php");
       $file = $tracks_base;
        $file_r = file("$file");

       foreach($file_r as $show){
         $fbase_m = explode("|", $show);
          $fbase = explode(".mp3", $fbase_m[0]);
           $ch = strtolower($fbase[0]);

             if($ch==$search){$ok=1; $result=$fbase[0]; $folder=$fbase_m[3];}

       }

$logn = $_COOKIE["name"];

if($search!="" and $ok==1){

if($logn!=""){
echo "<div class=header_search>Твой выбор</div>";
echo "$result";

if($search_time==""){

$now=date("H:i" ,time());
$ch_time=date("H" ,time());
$ch_time1=date("i" ,time());
$logn = $_COOKIE["name"];

if($ch_time<=18){echo "<div class=header_search1>Choose track // сейчас - $now</div>";}

       $file = $zakaz_base;
        $file_r1 = file("$file");
      
      $i=0;
      foreach($file_r1 as $show1){ 
         $i1=0;
          $time_m = explode("|", $show1);
           $time_base = explode("~", $time_m[1]);
 
            foreach($time_base as $zakaz){ 
                $zakaz_m = explode("^", $zakaz);
            	  if($zakaz_m[1]!=""){$i1++; if($zakaz_m[2]==$logn){$ch_user=1;}
            	  }
            }
       
            if($i1<=2){ 
              if($ch_time==17){ if($ch_time1>=45){$chk=1;}}
  
              if($ch_time<=$time_m[0] and $chk!=1 and $ch_user!=1){
                 echo"<div onclick='javascript:zakaz_tr($i);' class=search_bottom_char onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> $time_m[0]:45 </div>
                 <input type=hidden name=zakaz_track$i id=zakaz_track$i value='$result'>
                 <input type=hidden name=zakaz_track_folder$i id=zakaz_track_folder$i value='$folder'>
               ";
               $chk=0;
              }
            }
 
           $i++;
           $ch_user=0;
      }  
  }

}else{ echo "<div class=header_search1>Для заказа трека, необходимо <a href='http://lradio.in/index_st.php#page7'>Register</a></div>";}

}else if($search!="" and $ok==0){echo "<div class=header_search>Choosen track not found</div>";}
else{echo "<div class=header_search>Track was not selected</div>";}

if($search_time!=""){

   $search_time=$search_time+7;
	  $file = $zakaz_base;
        $file_r1 = file("$file");
         $i=0;
         $i1=0;
      foreach($file_r1 as $show1){ 
          $time_m = explode("|", $show1);
           $time_base = explode("~", $time_m[1]);

            if($time_m[0]==$search_time){
             foreach($time_base as $zakaz){ 
                $zakaz_m = explode("^", $zakaz);

            	  if($zakaz_m[1]!=""){$i1++;
            	  }

            }
           }

      }
       $logn = $_COOKIE["name"];
      $i1++;

   echo "<div class=header_search1>You choose time $search_time:45</div>";

   echo "You track can be played in $i1-м section.";

   echo "<div class=header_search2>You can write comment here</div>";

   echo "<font color=black><textarea name='msg_box' id='msg_box' autocomplete='off'></textarea></font>";

   echo" <div onclick='javascript:fin_zakaz();' class=search_bottom_char onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Ready </div>
         <input type=hidden name=fin_track id=fin_track value='$result'>
         <input type=hidden name=fin_folder id=fin_folder value='$folder'>
         <input type=hidden name=fin_time id=fin_time value='$search_time'>
         <input type=hidden name=fin_auth id=fin_auth value='$logn'>
         <input type=hidden name=fin_pos id=fin_pos value='$i1'>
        ";


}

echo "<div id=search_result></div>";

?>