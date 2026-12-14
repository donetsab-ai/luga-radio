<?php

$file = 'chart.txt';
$file_r1 = file("$file");
$file_r = file("$file");
$file_r2 = file("$file");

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
  

   foreach($file_r as $show1){

       if ($col == 2){
           $clor='#E6E6E6';
           $col=0;
       } 

        foreach($file_r1 as $show){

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

             
       }
  
        $col++;
        $clor='white';      
        $max=0;
        $icount++;
        $icount_f++;

    

   }
    

  

?>

