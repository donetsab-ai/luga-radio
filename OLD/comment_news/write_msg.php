<?php
  include "option.php";
  
  $show_ch = $_COOKIE["show_sh"];
  $logn = $_COOKIE["name"];

  $fl = file($msg_file);

  $count_fl = count($fl);
  $msg = stripslashes(trim($_POST['msg']));
  $person = trim($_POST['person']);
  if (($msg != "" and $msg != "Ñîîáùåíèå") && ($person != "" and $person != "Name"))
  { 
     if ($count_fl >= $msg_count)
    {
      $fw = fopen($msg_file, "w");
      for($i=1;$i<$msg_count;$i++)	fwrite($fw, trim($fl[$i])."\r\n");
    }
    $time = time();
    $fp = fopen($msg_file, "a+");

      if($logn!=""){$fw = fwrite($fp, $show_ch."|".$time."|".$msg."|".$logn."|\r\n");}else{$fw = fwrite($fp, $show_ch."|".$time."|".$msg."|".$person."|\r\n");}

    fclose($fp); ?>   

<?php } ?>