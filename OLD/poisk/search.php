<?
    $query = (string)$_GET['query'];

    $query = strtolower($query);

      include("../config.php");
       $file = "../".$tracks_base;
        $file_r = file("$file");
        $res="['',";

       foreach($file_r as $show){
         $fbase_m = explode("|", $show);
          $fbase = explode(".mp3", $fbase_m[0]);

           $fbase[0] = strtolower($fbase[0]);
           $found=strpos($fbase[0],$query);

          if($found!="" and $i1<=5){
             $res=$res."'".$fbase[0]."',";
             $wr=1;
             $i1++;
          }
                
       }
        $ln=strlen($res);
        $res=substr($res,0,$ln-1);

        $res=$res."]";
       echo $res; 


exit();
?>
