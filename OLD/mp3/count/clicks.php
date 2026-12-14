<?php


/*******************************************************************\
*              Ñêðèïò:        Yugeon Web Clicks, âåðñèÿ: 0.1        *
*               Àâòîð:        Yugeon                                *
*              Ñîçäàí:        äåêàáðü, 2004                         *
*            Îïèñàíèå:        îñíîâíîé ôàéë                         *
*          Òðåáîâàíèÿ:        php v4.1.0 è âûøå                     *
\*******************************************************************/

if (isset($_REQUEST['uri']))
{
    
    $uri = $_REQUEST['uri'];
    $vote = $_REQUEST['vote'];

    if($vote=="")$vote=0;
 
    $f = explode('//', $uri);
  

    $file_count= $_REQUEST['file'];
    $file_count="../../data/".$file_count;
    $file_folder= $_REQUEST['folder'];
    $file_folder=$file_folder."/";
    $track= $_REQUEST['track'];

    $file_sh = file ($file_count);

    $file_save= $_REQUEST['file']; 
    $file_save="../../data/".$file_save;
    $file1 = fopen ($file_save,"w");
    $fa = explode($file_folder, $f[1]);


    foreach($file_sh as $search_c){
   
        $mainbase = explode('|', $search_c);

         
         $found_ch= strstr($mainbase[0], $track);
       
          if($found_ch!=""){ 

             $mainbase[1]=$mainbase[1]+$vote; 
            
          }

       
        fwrite($file1, "$mainbase[0]|$mainbase[1]|$mainbase[2]|$mainbase[3]|\n");
     }
   }


?>
