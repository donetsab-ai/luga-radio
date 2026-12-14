<?

  echo" <script type=text/javascript src=js/script.js></script>


  ";

      $day=1;

       setlocale (LC_TIME, "C");
       $u = strftime ("%U");
 
     
         if($u == 1 or $u == 5 or $u == 9 or $u == 13 or $u == 17 or $u == 21 or $u == 25 or $u == 0 or $u == 29 or $u == 33 or $u == 37 or $u == 41 or $u == 45 or $u == 49 ) { $week=1;} 
         if($u == 2 or $u == 6 or $u == 10 or $u == 14 or $u == 18 or $u == 22 or $u == 26 or $u == 30 or $u == 34 or $u == 38 or $u == 42 or $u == 46 or $u == 50) { $week=2;} 
         if($u == 3 or $u == 7 or $u == 11 or $u == 15 or $u == 19 or $u == 23 or $u == 27 or $u == 31 or $u == 35 or $u == 39 or $u == 43 or $u == 47 or $u == 51) { $week=3;} 
         if($u == 4 or $u == 8 or $u == 12 or $u == 16 or $u == 20 or $u == 24 or $u == 28 or $u == 32 or $u == 36 or $u == 40 or $u == 44 or $u == 48 or $u == 52) { $week=4;} 

      $shows_file="./data/air_base.txt";
      $shows_base = file("$shows_file");


$day = getdate( time() );

if($day['weekday'] == "Monday" ){$name_week="Monday"; $day=1;}
if($day['weekday'] == "Tuesday" ){$name_week="Tuesday"; $day=2;}
if($day['weekday'] == "Wednesday" ){$name_week="Wednesday"; $day=3;}
if($day['weekday'] == "Thursday" ){$name_week="Thursday"; $day=4;}
if($day['weekday'] == "Friday" ){$name_week="Friday"; $day=5;}
if($day['weekday'] == "Saturday" ){$name_week="Saturday"; $day=6;}
if($day['weekday'] == "Sunday" ){$name_week="Sunday"; $day=7;}


if($week==4){ $check=7;}
if($week==3){ $check=6;}
if($week==2){ $check=5;}
if($week==1 or $week==0){ $check=4;}
     
     
     $i=0;
        foreach($shows_base as $shows_base_ch){

          $shows_arr = explode("|", $shows_base_ch);

           if($shows_arr[0] == $day){
  
           if($shows_arr[$check]=="1"){


              $all_news_dj_ch[$i] = $shows_base_ch;
                 
               $i++;
           }
       }
     }

 echo "<div class=header_air_block>
          <div class=header_air_niz><div class=otstup></div>Mixshows today</div>
          <div class=header_air_niz_chat><div class=otstup></div>Comments in chat</div>
          <div class=header_air_niz_time>";

 include("time_sh.php");
           
 echo "</div></div>
     <div class=header_air_block_m>";


include("chat_sh.php");


echo "<div class=header_air_block1>";

foreach($all_news_dj_ch as $news){

           $arr = explode("|", $news);
                          
             $logn = "img/shows/".$arr[3].".jpg";
             if (file_exists($logn)) {
                $link=$logn;
             }else{$link = "img/shows/noshow2.jpg";}

       if($ch==0){
        echo "<div class=header_air2_show onclick='javascript:sh_show_m($i);' onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">
              <div class=header_img_main><img src='$link' width=17></div>
              <div class=header_efir_time_show><div class=otstup></div>$arr[1]</div>
              <div class=header_efir_track_show>$arr[3]</div>
              <div class=header_efir_name_show>$arr[2]</div> 
                 <input type=hidden id='ishow_m$i' name='ishow_m$i' value='$arr[3]'>
                 <input type=hidden id='iday_m$i' name='iday_m$i' value='$arr[0]'>
              </div><br>";
        $ch=1; 
      }else{
        echo "<div class=header_air1_show onclick='javascript:sh_show_m($i);' onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">
              <div class=header_img_main><img src='$link' width=17></div>
              <div class=header_efir_time_show><div class=otstup></div>$arr[1]</div>
              <div class=header_efir_track_show>$arr[3]</div>
              <div class=header_efir_name_show>$arr[2]</div></div><br>
                 <input type=hidden id='ishow_m$i' name='ishow_m$i' value='$arr[3]'>
                 <input type=hidden id='iday_m$i' name='iday_m$i' value='$arr[0]'>
              ";
        $ch=0; 
        }
          $i++;

     

     }
     


echo "<div class=header_air_niz_pod><div class=otstup></div>New in Podcasts</div><div class=header_air_niz_pod1 onclick='javascript:sh_news_pod();' onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><div class=otstup></div> all podcasts <div class=otstup></div></div><br><center>";


      $tracka_base = file("$tracks_file");
       $i=0;

         foreach($tracka_base as $fbase_sh){

            $fbase = explode("|", $fbase_sh);
               $track_fin[$i]=$fbase[2]."|".$fbase[1]."|".$fbase[0];
                       
            $i++;
         }

        sort($track_fin);
        $track_fin=array_reverse($track_fin);
  $i=100;

for ($i1 = 0; $i1 <= 5; $i1++) {
	           $track_fin_base = explode("|", $track_fin[$i1]);
               $track_fin_sh[$i1]=$track_fin_base[2]."|".$track_fin_base[1]."|".$track_fin_base[0];

                $sh = explode("-", $track_fin_base[2]);
                  $dlin=strlen ($sh[0]);
                  $local=substr($sh[0],0,$dlin-1);

                    if($local=="DJ Grom"){
                     $position = strpos($sh[1], "Retro Electro");

                      if ($position !== false) {
                         $local = "DJ Grom CY";
                       } 
                    } 


                  $logn = "./img/shows/".$local.".jpg";

                  if (file_exists($logn)) {
               		 $link1=$logn;
             	  }else{$link1 = "img/shows/noshow2.jpg";}

               echo "

                     <div class=img_pod_main onclick='javascript:sh_show_pod($i);'>
                               <span class='Nirvana'><img align=left src='$link1' width=60></span>
                                  <input type=hidden id='ishow_m$i' name='ishow_m$i' value='$local'>
                    </div>";
                    $i++;
}


echo "</center></div></div>
     


"
?>

