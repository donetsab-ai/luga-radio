<?php
 /*
     Naked: naked and easy!
 */

 // Standard inclusions   
 include("pChart/pData.class");
 include("pChart/pChart.class");


 include("../config.php");
   $peak="../".$peak_base;
   $base = file("$peak");

  $i=0;
  $i1=0;
  $i192=0;
  $i128=0;
  $i256=0;
  $i64=0;

  $base=array_reverse($base);

if($hour==""){$hour = $_COOKIE["$hour"];}   
if($hour==""){$hour = 1;}   


if($hour==1){$chek=12;}
if($hour==2){$chek=24;}
if($hour==6){$chek=72;}
if($hour==12){$chek=144;}
if($hour==24){$chek=288;}


  foreach($base as $fbase){

       $main = explode("|", $fbase);

      if($i192<=$chek and $main[2]!="head"){

          if($main[2]==192){$sh_main_192[$i192]=$main[1]; $i192++; }
          if($main[2]==128){$sh_main_128[$i128]=$main[1]; $i128++; }
          if($main[2]==256){$sh_main_256[$i256]=$main[1]; $i256++; }
          if($main[2]==64){$sh_main_64[$i64]=$main[1]; $i64++;}
      }

    $i++; 
  }


for ($i1 = 0; $i1 <= $i192-1; $i1++) {
    $total_sh[$i1]=$sh_main_192[$i1]+$sh_main_128[$i1]+$sh_main_64[$i1]+$sh_main_256[$i1];
}

  $sh_main_192=array_reverse($sh_main_192);
  $sh_main_128=array_reverse($sh_main_128);
  $sh_main_256=array_reverse($sh_main_256);
  $sh_main_64=array_reverse($sh_main_64);
  $total_sh=array_reverse($total_sh);

$inx=0;
$wr192=0;
$wr128=0;
$wr64=0;
$wr256=0;
$wrTot=0; 

  
 // Dataset definition 
 $DataSet = new pData;
 $DataSet->AddPoint($total_sh,"Total");
 $DataSet->AddPoint($sh_main_192,"192");
 $DataSet->AddPoint($sh_main_128,"128");
 $DataSet->AddPoint($sh_main_256,"256");
 $DataSet->AddPoint($sh_main_64,"64");
 $DataSet->AddAllSeries();
 $DataSet->SetAbsciseLabelSerie();
 $DataSet->SetSerieName("Total","Total");
 $DataSet->SetSerieName("192","192");
 $DataSet->SetSerieName("128","128");
 $DataSet->SetSerieName("256","256");
 $DataSet->SetSerieName("64","64");


if($hour==1 or $hour==2){
 $Test = new pChart(450,230);
 $Test->setFontProperties("../3/Fonts/tahoma.ttf",8);
 $Test->setGraphArea(50,30,370,200);
 $Test->drawFilledRoundedRectangle(7,7,443,223,5,240,240,240);
 $Test->drawRoundedRectangle(5,5,445,225,5,230,230,230);
 $Test->drawGraphArea(255,255,255,TRUE);
 $Test->drawScale($DataSet->GetData(),$DataSet->GetDataDescription(),5,0,0,0,TRUE,60,2);
 $Test->drawGrid(4,TRUE,230,230,230,50);

}

if($hour==12 or $hour==6){
 $Test = new pChart(450,230);
 $Test->setFontProperties("../3/Fonts/tahoma.ttf",4);
 $Test->setGraphArea(50,30,370,200);
 $Test->drawFilledRoundedRectangle(7,7,443,223,5,240,240,240);
 $Test->drawRoundedRectangle(5,5,445,225,5,230,230,230);
 $Test->drawGraphArea(255,255,255,TRUE);
 $Test->drawScale($DataSet->GetData(),$DataSet->GetDataDescription(),5,0,0,0,TRUE,60,2);
 $Test->drawGrid(4,TRUE,230,230,230,50);
}
if($hour==24){
 $Test = new pChart(450,230);
 $Test->setFontProperties("../3/Fonts/tahoma.ttf",2);
 $Test->setGraphArea(50,30,370,200);
 $Test->drawFilledRoundedRectangle(7,7,443,223,5,240,240,240);
 $Test->drawRoundedRectangle(5,5,445,225,5,230,230,230);
 $Test->drawGraphArea(255,255,255,TRUE);
 $Test->drawScale($DataSet->GetData(),$DataSet->GetDataDescription(),5,0,0,0,TRUE,60,2);
 $Test->drawGrid(4,TRUE,230,230,230,50);
}

 // Draw the 0 line
 $Test->setFontProperties("../3/Fonts/tahoma.ttf",6);
 $Test->drawTreshold(0,143,55,72,TRUE,TRUE);

 // Draw the cubic curve graph
 $Test->drawLineGraph($DataSet->GetData(),$DataSet->GetDataDescription());   


 // Finish the graph
 $Test->setFontProperties("../3/Fonts/tahoma.ttf",8);
 $Test->drawLegend(385,30,$DataSet->GetDataDescription(),255,255,255);
 $Test->setFontProperties("../3/Fonts/tahoma.ttf",10);
 if($hour==1){$Test->drawTitle(50,22,"График за последние 1 час, шаг 5 мин",50,50,50,585);}
 if($hour==2){$Test->drawTitle(50,22,"График за последние 2 часа, шаг 5 мин",50,50,50,585);}
 if($hour==6){$Test->drawTitle(50,22,"График за последние 6 часов, шаг 5 мин",50,50,50,585);}
 if($hour==12){$Test->drawTitle(50,22,"График за последние 12 часов, шаг 5 мин",50,50,50,585);}
 if($hour==24){$Test->drawTitle(50,22,"График за последние 24 часа, шаг 5 мин",50,50,50,585);}
 $Test->Render("Naked1.png");

?>