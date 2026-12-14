<?php

$file = 'chart/chart.txt';
$file_r = file("$file");
$i=0;
$century=0;
$today=date("m.d.y"); 
$today_t = explode(".",$today);
$century_t = mktime(12, 0, 0, $today_t[0], $today_t[1], $today_t[2]);

   foreach($file_r as $showed){

      $datecount = explode("|", $showed);
      $datecount_ch = explode(".", $datecount[2]);

       if ($datecount_ch[0]!="" and $datecount_ch[1]!="" and $datecount_ch[2]!=""){ $century = mktime(12, 0, 0, $datecount_ch[0], $datecount_ch[1], $datecount_ch[2]); } 
       
       $razn = 86400*7;
             
       if ($century+$razn>=$century_t){
 
           $res[$i]=$showed;
           $i++;
    }
   }



$file_r1 = $res;
$file_r2 = $res;

$icount=0; 
$icount_f=1; 
$i=0;
$i2=0;
$max=0;
$icount_1=0;
$found=0;

$col=1;

$show_fin_cn[1]=200;

$count = count($file_r1);
$show_fin_cn[0] = 'uuuuuuuuuuu';
$datech = date("m.d.y");  

   
   foreach($file_r2 as $show1){

      $datecount = explode("|", $show1);
      $datecount_ch = explode(".", $datecount[2]);

      
       if ($col == 2){
           $clor='#E6E6E6';
           $col=0;
       } 

        foreach($file_r1 as $show){

      $datecount = explode("|", $show);
      $datecount_ch = explode(".", $datecount[2]);


           $show_fin = explode("|", $show); 
         
            if ($show_fin[1] > $max and $show_fin[1] < $show_fin_cn[1]) {
                 
                     $max=$show_fin[1];
                     $fin[$icount]=$show;
                
            }

          

            if ($show_fin[1] > $max and $show_fin[1] == $show_fin_cn[1]) {
                 
                             

                  while ( $i2 <= $icount){
                     
                      $show_fin_cn_wh = explode("|", $fin[$i2]); 
                  
                                  
 
                       if ($show_fin_cn_wh[0] == $show_fin[0]) {

                           $found=1;
                          
                       }
                     $i2++;
                   }  

          

                 if ($found ==0 ){
          
                     $max=$show_fin[1];
                     $fin[$icount]=$show;

                }

                    $i2=0;
                    $found=0;              
            

          }


       } 
   

       $show_fin_cn = explode("|", $fin[$icount]); 
       $dc=$show_fin_cn[2];      
 
           if (strpos($show_fin_cn[0],"Radio Record") !== false or strpos($show_fin_cn[0],"Afterhours") !== false or strpos($show_fin_cn[0],"anons") !== false 
               or strpos($show_fin_cn[0],"jingle") !== false or strpos($show_fin_cn[0],"perebivka") !== false) {} else{
         
               echo "               
                    <TABLE width=716 height=8 border=0 cellspacing=0 cellpadding=0 leftmargin=0 topmargin=0>  
	 		<td width=80 valign=top ><td> 
                      <td width=5 valign=top bgcolor=$clor></td>
                      <td width=510 valign=top bgcolor=$clor>
                          	 <font face=Tahoma size=2 color=black>$icount_f.$show_fin_cn[0] </font>
                      </td>
                      <td width=26 valign=top bgcolor=$clor> 
                            <center> <font face=Tahoma size=2 color=black>  $show_fin_cn[1] </font> </center>
                      </td >
                       

                      <td width=100 valign=top><td>
                     </table>                      
                  
              ";
            
           $icount_f++;
           $col++;
           $clor='white';     
       }
  
              
        $max=0;
        $icount++;
       

     

   }
    

  

?>

