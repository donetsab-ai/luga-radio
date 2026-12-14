<?

include("config.php");

   $basename="".$shows_file;
   $shows_base = file($basename);

   $i = $_GET['i'];
   $add = $_GET['add'];
   $dday = $_GET['day'];
   $del = $_GET['del'];
   $show = $_GET['show'];
   $box = $_GET['box'];
   $box1 = $_GET['box1'];
   $box2 = $_GET['box2'];
   $box3 = $_GET['box3'];
   $day = $_GET['day_sh'];
   $time = $_GET['time'];
   $name_s = $_GET['name_s'];
   $text = $_GET['text'];
   $ok=0;

   $day1=0;
   $day2=0;
   $day3=0;
   $day4=0;
   $day5=0;
   $day6=0;
   $day7=0;

    $fp = fopen($basename, "w" );


     $i1=0;
      foreach($shows_base as $shows_base_ch){
                $fbase = explode("|", $shows_base_ch);

          if($i==$i1 and $add!="add"){if($del!='del' and $add!="add"){
              $fbase[1]=$time;
              $fbase[2]=$name_s;
              $fbase[3]=$show;
              $fbase[4]=$box;
              $fbase[5]=$box1;
              $fbase[6]=$box2;
              $fbase[7]=$box3;
              $fbase[8]=$text;
              $fbase[8] = str_replace("\n", "<br>", $fbase[8]);
              $fsave=$fbase[0]."|".$fbase[1]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4]."|".$fbase[5]."|".$fbase[6]."|".$fbase[7]."|".$fbase[8]."|\n";
              $fsave1=$fbase[1]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4]."|".$fbase[5]."|".$fbase[6]."|".$fbase[7]."|".$fbase[8]."|\n";
               }else{
                 if($add!='add' and $del=='del')$ok=1;
              }
          }else{ $fsave=$fbase[0]."|".$fbase[1]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4]."|".$fbase[5]."|".$fbase[6]."|".$fbase[7]."|".$fbase[8]."|\n";
                 $fsave1=$fbase[1]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4]."|".$fbase[5]."|".$fbase[6]."|".$fbase[7]."|".$fbase[8]."|\n";
             }
             
           if($ok==0){fputs( $fp, $fsave);
   
          if($fbase[0]==1){$day1++; $day1_base[$day1]=$fsave1;}
          if($fbase[0]==2){$day2++; $day2_base[$day2]=$fsave1;}
          if($fbase[0]==3){$day3++; $day3_base[$day3]=$fsave1;}
          if($fbase[0]==4){$day4++; $day4_base[$day4]=$fsave1;}
          if($fbase[0]==5){$day5++; $day5_base[$day5]=$fsave1;}
          if($fbase[0]==6){$day6++; $day6_base[$day6]=$fsave1;}
          if($fbase[0]==7){$day7++; $day7_base[$day7]=$fsave1;}

          }else{$ok=0;}


        $i1++;
      }

      if($del!='del' and $add=='add'){
         sort($day1_base);
         sort($day2_base);
         sort($day3_base);
         sort($day4_base);
         sort($day5_base);
         sort($day6_base);
         sort($day7_base);

         fclose($fp);
         $fp = fopen($basename, "w" );

           foreach($day1_base as $shows_base_ch){
                $fbase = explode("|", $shows_base_ch);
                $fsave="1|".$fbase[0]."|".$fbase[1]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4]."|".$fbase[5]."|".$fbase[6]."|".$fbase[7]."|".$fbase[8];
                fputs( $fp, $fsave);
           }
           if($add=="add" and $dday==1){$fsave="1|00:00"."|"."|"."|"."|"."|"."|"."|"."|"."|\n"; fputs( $fp, $fsave);} 
           foreach($day2_base as $shows_base_ch){
                $fbase = explode("|", $shows_base_ch);
                $fsave="2|".$fbase[0]."|".$fbase[1]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4]."|".$fbase[5]."|".$fbase[6]."|".$fbase[7]."|".$fbase[8];
                fputs( $fp, $fsave);
           }
           if($add=="add" and $dday==2){$fsave="2|00:00"."|"."|"."|"."|"."|"."|"."|"."|"."|\n"; fputs( $fp, $fsave);}
           foreach($day3_base as $shows_base_ch){
                $fbase = explode("|", $shows_base_ch);
                $fsave="3|".$fbase[0]."|".$fbase[1]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4]."|".$fbase[5]."|".$fbase[6]."|".$fbase[7]."|".$fbase[8];
                fputs( $fp, $fsave);
           }
           if($add=="add" and $dday==3){$fsave="3|00:00"."|"."|"."|"."|"."|"."|"."|"."|"."|\n"; fputs( $fp, $fsave);}
           foreach($day4_base as $shows_base_ch){
                $fbase = explode("|", $shows_base_ch);
                $fsave="4|".$fbase[0]."|".$fbase[1]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4]."|".$fbase[5]."|".$fbase[6]."|".$fbase[7]."|".$fbase[8];
                fputs( $fp, $fsave);
           }
           if($add=="add" and $dday==4){$fsave="4|00:00"."|"."|"."|"."|"."|"."|"."|"."|"."|\n"; fputs( $fp, $fsave);}
           foreach($day5_base as $shows_base_ch){
                $fbase = explode("|", $shows_base_ch);
                $fsave="5|".$fbase[0]."|".$fbase[1]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4]."|".$fbase[5]."|".$fbase[6]."|".$fbase[7]."|".$fbase[8];
                fputs( $fp, $fsave);
           }
           if($add=="add" and $dday==5){$fsave="5|00:00"."|"."|"."|"."|"."|"."|"."|"."|"."|\n"; fputs( $fp, $fsave);}
           foreach($day6_base as $shows_base_ch){
                $fbase = explode("|", $shows_base_ch);
                $fsave="6|".$fbase[0]."|".$fbase[1]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4]."|".$fbase[5]."|".$fbase[6]."|".$fbase[7]."|".$fbase[8];
                fputs( $fp, $fsave);
           }
           if($add=="add" and $dday==6){$fsave="6|00:00"."|"."|"."|"."|"."|"."|"."|"."|"."|\n"; fputs( $fp, $fsave);}
           foreach($day7_base as $shows_base_ch){
                $fbase = explode("|", $shows_base_ch);
                $fsave="7|".$fbase[0]."|".$fbase[1]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4]."|".$fbase[5]."|".$fbase[6]."|".$fbase[7]."|".$fbase[8];
                fputs( $fp, $fsave);
           }
           if($add=="add" and $dday==7){$fsave="7|00:00"."|"."|"."|"."|"."|"."|"."|"."|"."|\n"; fputs( $fp, $fsave);}
          }
?>
