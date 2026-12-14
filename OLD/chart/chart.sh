#!/usr/local/bin/php

include("include/shoutcast_64.php");
include("include/shoutcast_128.php");
include("include/shoutcast_192.php");

$shoutcast64 = new ShoutCast64();
$shoutcast64->host = "localhost";
$shoutcast64->port64 = 8004;
$shoutcast64->passwd = "sl600319413";

$shoutcast128 = new ShoutCast128();
$shoutcast128->host = "localhost";
$shoutcast128->port128 = 8002;
$shoutcast128->passwd = "sl600319413";

$shoutcast192 = new ShoutCast192();
$shoutcast192->host = "localhost";
$shoutcast192->port = 8000;
$shoutcast192->passwd = "sl600319413";

$name_song = '';
$file = 'chart.txt';

$file_r = file("$file");






function save_proces($name_song,$number_listeners,$file,$type,$file_r){
    
      $count = count($file_r);
      if ($type == 1){ 
            $file1 = fopen ($file,"r+");
            ftruncate($file1, 0);
                   if ( !$file1 )
                         {
			       echo("Ошибка открытия файла");
		           }
                else
      			     {
                            $i=0;
			           foreach($file_r as $show){
                                    
                                      $show_fin = explode("|", $show);   

                                      if ($show_fin[0] == $name_song){
                                         
                                           $show_fin[1]=$number_listeners;
                                        
                                           $rez = "|";                   
                      
                                           $write = $show_fin[0].$rez.$show_fin[1]."|\n";
                                            
                                         

                                     }
                                      if ($show_fin[0] != $name_song){
               
                                              $write = $show;
                                          

                                      }
  
                                      
                                         
                                     $wr_all[$i]=$write;  
                                    
                                     
                                   
                                    
                                     
                                     $i++;
                              }

                                                                 echo "<BR><BR>";
                                 
                                    
                                $i=0; 
                                foreach($file_r as $show){
                                   fwrite($file1, $wr_all[$i]);
                                 
                                     $i++;
                                }

                           

                                                 
                         }
           


           fclose ($file);
        }

      if ($type == 0){ 
          $file1 = fopen ($file,"r+");
          ftruncate($file1, 0);
                if ( !$file1 )
                         {
			       echo("Ошибка открытия файла");
		           }
                else
      			     {
			           foreach($file_r as $show){
                                   fwrite($file1, "$show");
                                     echo $show;
                                     echo "<BR>";

                                }

                                fwrite($file1,"$name_song|$number_listeners|\n");
                         }
           
           fclose ($file);      
        }


       
        
   }




if ($shoutcast192->openstats192()) {
	// We got the XML, gogogo!..
	if ($shoutcast192->GetStreamStatus192()) {
		

                echo "

                       <table width=220 height=1 border=0 cellspacing=0 cellpadding=0 leftmargin=0 topmargin=0>
                        <td width=5 height=1 valign=top ></td>					
                        <td width=105 height=1 valign=top >
                           <a href=http://radio.luga.net.ua:8000/listen.pls><font face=Tahoma size=1 color=white>MP3 192kbps</font></a>           
                        </td>

                            <td width=45 height=1 valign=top></td>

                        <td width=60 height=1 valign=top align=right><font face=Tahoma size=1 color=black>
                     
                          ".$shoutcast192->GetCurrentListenersCount192()." / ".$shoutcast192->GetMaxListenersCount192()."
                       
                        </font></td>
                            <td width=5 height=1 valign=top></td>
                       </table>

                        
                       <table width=220 height=1 border=0 cellspacing=0 cellpadding=0 leftmargin=0 topmargin=0>					
                        <td width=10 height=1 valign=top ></td>
                          <td width=200 height=1 valign=top bgcolor=gray></td>
                        <td width=10 height=1 valign=top ></td>
                       </table>


                ";
		
	} 

} 


if ($shoutcast128->openstats128()) {
	// We got the XML, gogogo!..
	if ($shoutcast128->GetStreamStatus128()) {
		

                echo "

                       <table width=220 height=1 border=0 cellspacing=0 cellpadding=0 leftmargin=0 topmargin=0>
                        <td width=5 height=1 valign=top ></td>					
                        <td width=105 height=1 valign=top >
                           <a href=http://radio.luga.net.ua:8002/listen.pls><font face=Tahoma size=1 color=white>MP3 128kbps</font></a>           
                        </td>

                            <td width=45 height=1 valign=top></td>

                        <td width=60 height=1 valign=top align=right><font face=Tahoma size=1 color=black>
                     
                          ".$shoutcast128->GetCurrentListenersCount128()." / ".$shoutcast128->GetMaxListenersCount128()."
                       
                        </font></td>
                            <td width=5 height=1 valign=top></td>
                       </table>
 
                       <table width=220 height=1 border=0 cellspacing=0 cellpadding=0 leftmargin=0 topmargin=0>					
                        <td width=10 height=1 valign=top ></td>
                          <td width=200 height=1 valign=top bgcolor=gray></td>
                        <td width=10 height=1 valign=top ></td>
                       </table>

                ";
		
	} 

} 


if ($shoutcast64->openstats64()) {
	// We got the XML, gogogo!..
	if ($shoutcast64->GetStreamStatus64()) {
		

               echo "

                       <table width=220 height=1 border=0 cellspacing=0 cellpadding=0 leftmargin=0 topmargin=0>
                        <td width=5 height=1 valign=top ></td>					
                        <td width=105 height=1 valign=top >
                           <a href=http://radio.luga.net.ua:8004/listen.pls><font face=Tahoma size=1 color=white>MP3 64kbps</font></a>           
                        </td>

                            <td width=45 height=1 valign=top></td>

                        <td width=60 height=1 valign=top align=right><font face=Tahoma size=1 color=black>
                     
                          ".$shoutcast64->GetCurrentListenersCount64()." / ".$shoutcast64->GetMaxListenersCount64()."
                       
                        </font></td>
                            <td width=5 height=1 valign=top></td>
                       </table>
 
                       

                ";
		
	} 

} 

                $listn = $shoutcast64->GetCurrentListenersCount64() + $shoutcast128->GetCurrentListenersCount128() + $shoutcast192->GetCurrentListenersCount192(); 
                $maxlistn = $shoutcast64->GetMaxListenersCount64() + $shoutcast128->GetMaxListenersCount128() + $shoutcast192->GetMaxListenersCount192();
                $song = $shoutcast192->GetCurrentSongTitle192();

              echo "
                       <table width=220 height=1 border=0 cellspacing=0 cellpadding=0 leftmargin=0 topmargin=0>					
                        <td width=10 height=1 valign=top ></td>
                          <td width=200 height=1 valign=top bgcolor=gray></td>
                        <td width=10 height=1 valign=top ></td>
                       </table>


               
      
                      <table width=220 height=1 border=0 cellspacing=0 cellpadding=0 leftmargin=0 topmargin=0>
                        <td width=5 height=1 valign=top ></td>					
                        <td width=105 height=1 valign=top >
                           <font face=Tahoma size=1 color=black>Total</font>    
                        </td>

                            <td width=45 height=1 valign=top></td>

                        <td width=60 height=1 valign=top align=right><font face=Tahoma size=1 color=black>
                     
                         ".$listn." / ".$maxlistn."

                        
                                             
                      
                        </font></td>
                            <td width=5 height=1 valign=top></td>
                       </table>
          
         
            
      ";
     
         
          $name_song = explode("\\", $song);            
           
    
          
           $seek = 'LUGA RADIO';   

       
         if($name_song[0] = $seek ){

             $number_listeners = $listn;
       
          
          }
   
       $type = 0;
       $type_b = 0;
        
        foreach($file_r as $show){
           
             $show_fin = explode("|", $show);   

             if ($show_fin[0] == $name_song[2] ){
                
                  if ($show_fin[1] <= $listn){
                      
                      $type = 1;
                      $type_b = 1;
                     
                      save_proces($name_song[2],$number_listeners,$file,$type,$file_r);
                  } 
                 
           
                 if ($show_fin[1] > $listn){
                  
                        $type = 2;
                 }
                 }

        }

        if ($type == 0 and $type_b == 0 ){
           
             
              save_proces($name_song[2],$number_listeners,$file,$type,$file_r); 
         }
       
$file = 'chart.txt';
$file_r1 = file("$file");
   

     foreach($file_r1 as $show){
              
          $show_fin = explode("|", $show); 
          $except = '  Radio Record';       

        if ($show_fin[0] != '  Radio Record' and $show_fin[0] != '  Radio Record srv' and $show_fin[0] != '  Afterhours FM'){
             echo "<center>";
             echo $show_fin[0];
             echo "  //  $show_fin[1]";                     
             echo "<BR>";           
             echo "</center>";
         }  
       }

?>

