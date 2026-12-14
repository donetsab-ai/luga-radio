<?

     $i=0;
     $i1=0;
  
     while ($i1++<7){ 
       $i=0;

     if($i1 == 1){$name_week_sh="Monday";}
     if($i1 == 2){$name_week_sh="Thuesday";}
     if($i1 == 3){$name_week_sh="Wednesday";}
     if($i1 == 4){$name_week_sh="Thursday";}
     if($i1 == 5){$name_week_sh="Friday";}
     if($i1 == 6){$name_week_sh="Saturday";}
     if($i1 == 7){$name_week_sh="Sunday";}

      echo "<div class=header_efir>&nbsp$name_week_sh</div><br>
      ";

        foreach($shows_base as $shows_base_full){
          $shows_arr_full = explode("|", $shows_base_full);

          if($shows_arr_full[0] == $i1 ){
   
            if($shows_arr_full[$check]=="1"){

              $all_news_dj_full[$i] = $shows_base_full;
                 
               $arr = explode("|", $all_news_dj_full[$i]);

               echo "<div class=header_efir_time>&nbsp$arr[1]</div>"; 
               echo "<div class=header_efir_track>&nbsp $arr[3]</div>";
               echo "<div class=header_efir_track>&nbsp - $arr[2] </div> <br>";


              $i++;
            }
          }
        }

      }
      
?>