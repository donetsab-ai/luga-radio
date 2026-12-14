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
if($week==1){ $check=4;}
     
     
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

  echo "<div class=header_air><div class=otstup></div>Air Schedule </div>
      
      <div class=air_setka_main>
              <div class=air_setka>
                 <div class=air_setka_min_m>Min</div>
                     <div class=air_setka_min>0:00</div>
                     <div class=air_setka_min>0:05</div>
                     <div class=air_setka_min>0:10</div>
                     <div class=air_setka_min>0:15</div>
                     <div class=air_setka_min>0:20</div>
                     <div class=air_setka_min>0:25</div>
                     <div class=air_setka_min>0:30</div>
                     <div class=air_setka_min>0:35</div>
                     <div class=air_setka_min>0:40</div>
                     <div class=air_setka_min>0:45</div>
                     <div class=air_setka_min>0:50</div>
                     <div class=air_setka_min>0:55</div>   
                      <div class=air_setka_min_m>Hour</div>            
                 </div>

             <div class=air_setka_around>
                <div class=air_setka_around_m2>Lugaradio Around The world</div>
                <div class=air_setka_around1> - </div>
                <div class=air_setka_around1> - </div>
                <div class=air_setka_around1> New track </div>
                <div class=air_setka_around1> - </div>
                <div class=air_setka_around_5from40>Track from top 40</div>
                <div class=air_setka_around1> - </div>
                <div class=air_setka_around1> RetroElectro </div>   
                <div class=air_setka_around1> - </div>
                <div class=air_setka_around1> New track </div>
                 <div class=air_setka_stol_zakazov1> - </div><div class=air_setka_stol_zakazov>Orders</div> 
                 <div class=air_setka_stol_zakazov1> - </div><div class=air_setka_stol_zakazov>07:00 - 21:00</div> 
                 <div class=air_setka_around_retro> CHill </div>
                  <div class=air_setka_around_m>0:00 - </div>
                  <div class=air_setka_around_m1>- 21:00</div>
              
           </div>
             <div class=air_setka_showmix>
                  <div class=air_setka_showmix1>Show Time</div>
                  <div class=air_setka_showmix2>&nbsp</div>
                  <div class=air_setka_showmix2>&nbsp</div>
                  <div class=air_setka_showmix2>&nbsp</div>
                  <div class=air_setka_showmix2>&nbsp</div>
                  <div class=air_setka_showmix2>&nbsp</div>
                  <div class=air_setka_showmix2>&nbsp</div>
                  <div class=air_setka_showmix2>Mixshows</div>
                  <div class=air_setka_showmix2>&nbsp</div>
                  <div class=air_setka_showmix2>&nbsp</div>
                  <div class=air_setka_showmix2>&nbsp</div>
                  <div class=air_setka_showmix2>&nbsp</div>
                  <div class=air_setka_showmix2>&nbsp</div>
                  <div class=air_setka_showmix1>21:00 - 24:00</div>

              </div>

       </div>
             ";


  

echo "<div class=header_air_otstup></div><div class=header_air><div class=otstup></div>Show Mix - $name_week </div>";
 $ch=0;
 $i=0;
foreach($all_news_dj_ch as $news){

           $arr = explode("|", $news);
                          
             $logn = "img/shows/".$arr[3].".jpg";
             if (file_exists($logn)) {
                $link=$logn;
             }else{$link = "img/shows/noshow2.jpg";}


             if($ch==0){
        echo "<div class=setka>
              <div class=header_air2_setka onclick='javascript:sh_show($i);' onmouseover=\"this.style.backgroundColor='#c66a6a'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">
              <div class=header_img><img src='$link' width=40></div>
              <div class=header_efir_time><div class=otstup></div>$arr[1]</div>
              <div class=header_efir_track>$arr[3]</div>
              <div class=header_efir_name>$arr[2] </div> 
                  <input type=hidden id='ishow$i' name='ishow$i' value='$arr[3]'>
                   <input type=hidden id='iday$i' name='iday$i' value='$arr[0]'>
              </div></div>";
        $ch=1; 
      }else{
        echo "<div class=setka>
              <div class=header_air1_setka onclick='javascript:sh_show($i);' onmouseover=\"this.style.backgroundColor='#c66a6a'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">
              <div class=header_img><img src='$link' width=40></div>
              <div class=header_efir_time><div class=otstup></div>$arr[1]</div>
              <div class=header_efir_track>$arr[3]</div>
              <div class=header_efir_name>$arr[2] </div></div><br>
                 <input type=hidden id='ishow$i' name='ishow$i' value='$arr[3]'>
                 <input type=hidden id='iday$i' name='iday$i' value='$arr[0]'>
              </div></div>
              ";
        $ch=0; 
      }
        $i++;
        }

echo "<div class=header_air_otstup></div>
       <div class=header_air><div class=otstup></div>listen on this week Show Time</div>
       <div class=header_air_otstup></div>

  <div id=container>
    <div id=content2>
      <div id=celebs>
      
        <ul id=accordion>
  ";

     $i1=0;

     $gigi = 0;
  
     while ($i1++<7){ 

     if($i1 == 1){$name_week_sh="Monday";}
     if($i1 == 2){$name_week_sh="Tuesday";}
     if($i1 == 3){$name_week_sh="Wednesday";}
     if($i1 == 4){$name_week_sh="Thursday";}
     if($i1 == 5){$name_week_sh="Friday";}
     if($i1 == 6){$name_week_sh="Saturday";}
     if($i1 == 7){$name_week_sh="Sunday";}

     $id_s = "#page2#mn".$gigi;
     $id_s1 = "page2#mn".$gigi;

     $csh=0;
    

      echo "
          <li class=active><div class=img_air_show_box1>$name_week_sh</div> <div class=img_air_show_box>
          ";

       foreach($shows_base as $shows_base_full){
          $shows_arr_full = explode("|", $shows_base_full);

          if($shows_arr_full[0] == $i1 ){
   
            if($shows_arr_full[$check]=="1"){

              $all_news_dj_full[$i] = $shows_base_full;
                 
               $arr = explode("|", $all_news_dj_full[$i]);

               $logn = "img/shows/".$arr[3].".jpg";
             if (file_exists($logn)) {
                $link=$logn;
             }else{$link = "img/shows/noshow2.jpg";}

               echo "<div class=img_air_show><img src='$link' alt='$link' width=25></div>";

              $i++;
            }
          }
        }
        echo "</div><ul>";


        foreach($shows_base as $shows_base_full){
          $shows_arr_full = explode("|", $shows_base_full);

          if($shows_arr_full[0] == $i1 ){
   
            if($shows_arr_full[$check]=="1"){

              $all_news_dj_full[$i] = $shows_base_full;
                 
               $arr = explode("|", $all_news_dj_full[$i]);

               $logn = "img/shows/".$arr[3].".jpg";
             if (file_exists($logn)) {
                $link=$logn;
             }else{$link = "img/shows/noshow2.jpg";}

               if($csh==0){
                   echo "
                        <div class=header_ef_name onclick='javascript:sh_show($i);' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#803e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">
                        <div class=header_img_s><img src='$link' width=25></div>
                        <div class=header_efir_time1>&nbsp$arr[1]</div>"; 
                   echo "<div class=header_efir_track1>$arr[3]</div>";
                   echo "<div class=header_efir_name1>$arr[2] </div>
                         </div>
                    <input type=hidden id='ishow$i' name='ishow$i' value='$arr[3]'>
                   <input type=hidden id='iday$i' name='iday$i' value='$arr[0]'>
                        ";
                   $csh=1;
                }else{
                   echo "
                        <div class=header_ef_name1 onclick='javascript:sh_show($i);' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#803e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">
                        <div class=header_img_s><img src='$link' width=25></div>
                        <div class=header_efir_time1>&nbsp$arr[1]</div>"; 
                   echo "<div class=header_efir_track1>$arr[3]</div>";
                   echo "<div class=header_efir_name1>$arr[2] </div>
                         </div>
                    <input type=hidden id='ishow$i' name='ishow$i' value='$arr[3]'>
                   <input type=hidden id='iday$i' name='iday$i' value='$arr[0]'>
                        ";
                    $csh=0;

                }

              $i++;
            }
          }
        }
        echo "</ul>";
        $gigi++;

      }
echo"</li></ul> 
    </div>
    </div>
    <div class=airfill></div>
    ";



echo "


"
?>

