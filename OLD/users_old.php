<?
        $tracks_file='data/users_old.txt';

           $tracka_base = file("$tracks_file");

                  foreach($tracka_base as $fbase_sh){
                      $fbase = explode("|", $fbase_sh);

                                     
                        if($fbase[5]!=""){ echo "$fbase[5] <br>"; }
                       
            $i++;
         }

?>