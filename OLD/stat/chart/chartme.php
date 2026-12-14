<?php


include("include/shoutcast_64.php");
include("include/shoutcast_128.php");
include("include/shoutcast_192.php");

$shoutcast64 = new ShoutCast64();
$shoutcast64->host = "192.168.1.2";
$shoutcast64->port64 = 8004;
$shoutcast64->passwd = "admin";

$shoutcast128 = new ShoutCast128();
$shoutcast128->host = "localhost";
$shoutcast128->port128 = 8002;
$shoutcast128->passwd = "admin";

$shoutcast192 = new ShoutCast192();
$shoutcast192->host = "localhost";
$shoutcast192->port = 8000;
$shoutcast192->passwd = "admin";

$name_song = '';
$file = 'chart.txt';

$file_r = file("$file");


function save_proces($name_song,$number_listeners,$file,$type,$file_r){
    
      $count = count($file_r);
      if ($type == 1){ 
            $file1 = fopen ($file,"r+");
            $showdate= date("m.d.y");       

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
                      
                                           $write = $show_fin[0].$rez.$show_fin[1]."|$showdate|\n";
                                            
                                         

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
          
      echo "Saving";            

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
                          
                                }

                                fwrite($file1,"$name_song|$number_listeners|\n");
                         }
           
           fclose ($file);      
        }


       
        
   }

function save_blog($name_song,$number_listeners,$file_blog,$type,$file_rblog){

   $names_title = strtolower($name_song);    
   $img="<img border=\"0\" width=70 alt=\"\" src=\"/data/upimages/unknown.jpg\">";  
   $file_base_op = '../data/news.txt';
   $file_base = file($file_base_op);
   $link="";


    foreach($file_base as $base){

        $base_search = explode("|", $base);
        $name=$base_search[2];
        $base_search[2] = strtolower($base_search[2]);
        $names_title = str_replace ("_", ".", $names_title);
        $count_base=strlen($base_search[2])-5;
        $count_base_fin= substr ($base_search[2], 0, $count_base);  
        $found_blog= strstr($names_title, $count_base_fin);
    
        if($found_blog!=""){ $img=$base_search[3]; $low_title=$base_search[4]; $link="dj_show.php?subaction=showfull&id=$base_search[0]&archive=&start_from=&ucat=&"; $namedj=$name; } 
    }

      $count = count($file_rblog);
 
        if ($type == 1){ 
            $file1 = fopen ($file_blog,"r+");
            $showdate= date("m.d.y");       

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
                                            $write = $show_fin[0].$rez.$show_fin[1]."|$showdate|\n";
                                      }
                                      if ($show_fin[0] != $name_song){
                                            $write = $show;
                                     }
                                       $wr_all[$i]=$write;  
                                    
                                       $i++;
                           }
                                    echo "<BR><BR>";
                                
                                $i=0; 
                                foreach($file_rblog as $show){
                                   fwrite($file1, $wr_all[$i]);
                                 
                                     $i++;
                                }
                 
                         }
           


           fclose ($file_blog);
        }

      if ($type == 0){ 
          $showdate= date("d.m.y");     
          $file1 = fopen ($file_blog,"r+");
          $file_com = '../data/comments.txt';
          $file_comments = fopen ($file_com,"a");
 
          ftruncate($file1, 0);
                if ( !$file1 )
                         {
			       echo("Ошибка открытия файла");
		           }
                else
      			     {
			           foreach($file_rblog as $show){
                                fwrite($file1, "$show");
                             }
                                   $img_base=str_replace ("width=70", "width=150", $img);
                                   $today = time();                                   
                                   $osntext = "<TABLE><td valign=\"top\">$img_base<br></td><td width=100% valign=\"top\" align=justify><font face=\"Tahoma\" size=\"1\" color=\"Black\">Радиошоу $name_song прозвучало в эфире $showdate. И сейчас ты можешь оставить свой отзыв, а так же возможно почерпнуть плейлист.<BR><BR>Коротко о резиденте: $low_title";
                                   
                                   if($link!=""){ $osntext="$osntext <Br><Br><a href=$link > Более подробно о $namedj</a>";}

                                   $osntext="$osntext <br>{player} </font></td></table>";
                                   $low_title="Коротко о резиденте: $low_title";

                                   fwrite($file1,"$today|Chart|$name_song|$img|$low_title|$osntext||3|4|4|\n");
                                   fwrite($file_comments,"$today|>|\n");

                         }
           
           fclose ($file_blog);
           fclose ($file_com);     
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

$success=0;

if ($shoutcast128->openstats128()) {
	// We got the XML, gogogo!..
	if ($shoutcast128->GetStreamStatus128()) {
		

             $yu=$shoutcast128->GetCurrentListenersCount128();
             if($listeners!=0){$yu=$yu-1;}

                echo "

                       <table width=220 height=1 border=0 cellspacing=0 cellpadding=0 leftmargin=0 topmargin=0>
                        <td width=5 height=1 valign=top ></td>					
                        <td width=105 height=1 valign=top >
                           <a href=http://radio.luga.net.ua:8002/listen.pls><font face=Tahoma size=1 color=white>MP3 128kbps</font></a>           
                        </td>

                            <td width=45 height=1 valign=top></td>

                        <td width=60 height=1 valign=top align=right><font face=Tahoma size=1 color=black>
                     
                          ".$yu." / ".$shoutcast128->GetMaxListenersCount128()."
                       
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


                $listn = $shoutcast64->GetCurrentListenersCount64() + $yu + $shoutcast192->GetCurrentListenersCount192(); 
                $maxlistn = $shoutcast64->GetMaxListenersCount64() + $shoutcast128->GetMaxListenersCount128() + $shoutcast192->GetMaxListenersCount192();
                $song = $shoutcast192->GetCurrentSongTitle192();
                if($listeners!=0){$listn=$listn+$listeners;}  



           echo "
                       <table width=220 height=1 border=0 cellspacing=0 cellpadding=0 leftmargin=0 topmargin=0>					
                        <td width=10 height=1 valign=top ></td>
                          <td width=200 height=1 valign=top bgcolor=gray></td>
                        <td width=10 height=1 valign=top ></td>
                       </table>

                      <table width=220 height=1 border=0 cellspacing=0 cellpadding=0 leftmargin=0 topmargin=0>
                        <td width=5 height=1 valign=top ></td>					
                        <td width=105 height=1 valign=top >
                           <a href=http://radio.luga.net.ua:8010/lugaradio128.mp3.m3u><font face=Tahoma size=1 color=white>IceCast site player</font></a>          
                        </td>

                            <td width=45 height=1 valign=top></td>

                        <td width=60 height=1 valign=top align=right><font face=Tahoma size=1 color=black> 
                           ".$listeners." / 100                                        
                        </font></td>
                            <td width=5 height=1 valign=top></td>
                       </table>
 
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
     
          $found=0;
          $name_song = explode("\\", $song);            
           
          if($found == 0){ $found = substr_count($name_song[2], 'Lugaradio'); }
          if($found == 0){ $found = substr_count($name_song[2], 'LUGARADIO'); }
          if($found == 0){ $found = substr_count($name_song[2], 'luga radio'); }   
          if($found == 0){ $found = substr_count($name_song[2], 'Luga radio'); }
          if($found == 0){ $found = substr_count($name_song[2], 'lugaradio'); } 

          if($found == 1){ $found1 = substr_count($name_song[2], 'anons');  if($found1 == 1){ $found = 0; } }      
          if($found == 1){ $found1 = substr_count($name_song[2], 'jingle');  if($found1 == 1){ $found = 0; } }
          if($found == 1){ $found1 = substr_count($name_song[2], 'privet');  if($found1 == 1){ $found = 0; } }

     if($found != 0){

                 
           $seek = 'LUGA RADIO';   

     
  
         if($name_song[0] = $seek ){ $number_listeners = $listn;}
   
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
             
    
                 $found_blog==0;
                 $count=strlen($name_song[2]);   
                 $name_song1[2] = substr ($name_song[2], 1, $count);   

                   $file_blog = "../data/blog.txt";                 
                   $file_rblog = file("$file_blog");
                                     
                   foreach($file_rblog as $blog){
                        $blog_r = explode("|", $blog); 
                        if($name_song1[2]==$blog_r[2]){ $found_blog="0"; }
                    }

                       if($found_blog==0){save_blog($name_song1[2],$number_listeners,$file_blog,$type,$file_rblog);}
         }



     }     

 $file = 'chart.txt';
$file_r1 = file("$file");
   
             
     foreach($file_r1 as $show){
              
          $found = 0;
          $show_fin = explode("|", $show); 
          $except = '  Radio Record';       

 
          if($found == 0){ $found = substr_count($show_fin[0], 'Lugaradio'); }
          if($found == 0){ $found = substr_count($show_fin[0], 'LUGARADIO'); }
          if($found == 0){ $found = substr_count($show_fin[0], 'luga radio'); }   
          if($found == 0){ $found = substr_count($show_fin[0], 'Luga radio'); }
          if($found == 0){ $found = substr_count($show_fin[0], 'lugaradio'); }   
          if($found == 0){ $found = substr_count($show_fin[0], 'LugaRadio'); }  

      if ($show_fin[0] != '  Radio Record' and $show_fin[0] != '  Radio Record srv' and $show_fin[0] != '  Afterhours FM' and $found > 0){
             echo "<center>";
            echo $show_fin[0];
            echo "  //  $show_fin[1]";
             echo "  date: $show_fin[2]";                     
            echo "<BR>";           
            echo "</center>";
         }  

    }

?>

