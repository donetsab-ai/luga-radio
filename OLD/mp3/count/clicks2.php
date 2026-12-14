<?php

@ini_set("display_errors", "1");
error_reporting(E_ALL);

/*******************************************************************\
*              Скрипт:        Yugeon Web Clicks, версия: 0.1        *
*               Автор:        Yugeon                                *
*              Создан:        декабрь, 2004                         *
*            Описание:        основной файл                         *
*          Требования:        php v4.1.0 и выше                     *
\*******************************************************************/

if (isset($_GET['uri']))
{
    $uri = $_GET['uri'];
    
    $f = explode('//', $uri);
  

    $file_count= $_GET['file'];
    $file_folder= $_GET['folder'];
    $file_folder=$file_folder."/";


    $file_sh = file ($file_count);

    $file_save= $_GET['file']; 
    $file1 = fopen ($file_save,"w");
    $fa = explode($file_folder, $f[1]);


    foreach($file_sh as $search_c){
      
      
        $mainbase = explode('|', $search_c);

         
         $found_ch= strstr($mainbase[0], $fa[1]);
    
         if($found_ch!=""){ $mainbase[1]=$mainbase[1]+1;          
            
          }

       
        fwrite($file1, "$mainbase[0]|$mainbase[1]|$mainbase[2]|$mainbase[3]|\n");
     }
   }



header('Location: '.$uri);


?>
