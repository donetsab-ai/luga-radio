<html>
<head>
<meta name="pragma" content="no-cache">
</head>

<script>
function reload_page() { self.location.href=document.location.href; }
</script>
<body OnLoad = 'setTimeout("reload_page()",12000);'>
<?php
  include "option.php";
  include "smiles.php";
  include "online.php";
  include "functions.php";

  $fmsg = file($msg_file);
 
  $count_msg = count($fmsg);
  $all_msg = "";
  $bcolor=1;
  for($i = ($count_msg-1); $i >= 0 ;$i--) 
  {
    $msg = $fmsg[$i];
	$record = explode("^", trim($msg));

   if($bcolor ==0){$bcl=lightgrey; $bcolor=1;}else{$bcl=white; $bcolor=0;}


    $photo="../img/users/".$record[0].".jpg";
   if (file_exists($photo)) {$photo="../img/users/".$record[0].".jpg";}else{$photo="../img/users/nophoto.png";}


   $all_msg .= "

   <table width=100% bgcolor=".$bcl." border=0 cellspacing=0 cellpadding=0 leftmargin=0 topmargin=0>
   <td width=35 border=0 cellspacing=0 cellpadding=0 leftmargin=0 topmargin=0>
     <a href=\"#".$record[0]."\" onClick='parent.parent.ftop.document.chat_frame.document.chat.msg.value+=\"<b>".$record[0]."</b>, \"'><font face=tahoma size=2 color=#d35900><img src=".$photo." width=35 align=left></a>
   </td>
 
   <td width=100% height=35 valign=bottom>
   <div style='font-size: 11px;'>
     <b><a href=\"#".$record[0]."\" onClick='parent.parent.ftop.document.chat_frame.document.chat.msg.value+=\"<b>".$record[0]."</b>, \"'><font face=tahoma size=2 color=#d35900>&nbsp".$record[0]."</font></a>:</b>
       ".$record[2]."
      <br>
    </td>
    </div>
  
    <td width=100% valign=top align=right>
       <font face=tahoma size=1>".$record[1]."</font><br> 
    </td>
   </table>
";
  }
  $all_msg = convertLinks(make_smiles($all_msg));	
  $record = explode("^", trim($fmsg[$count_msg-1]));
?>
<form name="f2"><input name="time" value="<?php echo $record[1]; ?>" style="display:none" /><input name="online" value="<?php echo $online; ?>" style="display:none" /><textarea name="all_msg" style="display:none"><?php echo $all_msg; ?></textarea></form><script src="script4.js"></script>
</body>
</function>

</html>
