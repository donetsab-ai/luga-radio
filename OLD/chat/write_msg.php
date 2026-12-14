<?php
  include "option.php";

  $fl = file($msg_file);
  $count_fl = count($fl);
  $msg = stripslashes(trim($_POST['msg']));
  $person = trim($_POST['person']);

  if (($msg != "" and $msg != "Message") && ($person != "" and $person != "Name"))
  { 
     if ($count_fl >= $msg_count)
    {
      echo "<font color=black>sadasdsad</font>";
      $fw = fopen($msg_file, "w");
      for($i=1;$i<$msg_count;$i++)	fwrite($fw, trim($fl[$i])."\r\n");
    }
    $time = strftime("%H:%M:%S", time());
    $fp = fopen($msg_file, "a+");
    $fw = fwrite($fp, $person."^".$time."^".$msg."\r\n");
    fclose($fp); ?>   

	<script>parent.parent.frames[0].location.reload(); return false;</script>

<?php } ?>