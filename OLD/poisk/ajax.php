<?

 include("../config.php");
 $file = "../".$tracks_base;
 $file_r = file("$file");
 $file_save="base.txt"; 

  $base="["; 

   foreach($file_r as $show){
       $fbase = explode("|", $show);
      if($i1<=5){
        $base=$base."'".$fbase[0]."',";}
         
      $i1++;     
   }
  $base=$base."]"; 
  
         $fp = fopen($file_save, "w" );
         fputs( $fp, $base);
         fclose($fp);

?>