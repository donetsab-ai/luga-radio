<html>
<head>
<meta name="pragma" content="no-cache">
<style>
input.sb {color:#5B5B5B;font: 12px Arial;height:20px;border:0px #414141 solid;background-image:url("./images/fbg2.gif")}
input.sb2 { margin: 0px;font: 12px Arial; background:#9bc3e6 url("./images/fbg4.gif") repeat-x; color: black; cursor:hand;)}
</style>
<script src="msg.js"></script>

 
</head>

<body>

<center>
<?
   include("../config.php");

   $logn_chk = $_COOKIE["name"];
   if($logn_chk!=""){$login="ok";}
   $basename="../".$users_base;

   $base = file("$basename");
   $i=0;
   $i1=0;
   foreach($base as $base_sh){
  		$fbase1 = explode("|", $base_sh);
              $fbase[$i]=$fbase1[0];
  	$i++;
   }


  $logn = $_COOKIE["name"];
  if($logn!=""){
   echo "

<form method=post name=chat OnSubmit='return CheckMsg(this);'>
<input type=hidden class=sb name=person value=$logn";
   
  }else{echo"<form method=post name=chat OnSubmit='return CheckMsg(this);'><input class=sb type=text name=person value=Name";}




echo" onfocus='frmfocus(this, 'Èìÿ');nme_warn()' onblur='frmblur(this, 'Name');' maxlength='80' value="; echo $person; echo" style='width:80px' /><b>$logn</b>&nbsp

<input type=hidden class=sb name=login value=$login>
<input type=hidden class=sb name=base value='";

 for ($i1 = 0; $i1 < $i; $i1++){
  
   echo "$fbase[$i1],";
    
    
  }

  echo "'>";

?> 


<input class=sb name="msg" type="text" value="" onfocus="frmfocus(this, '');nme_warn()" onblur="frmblur(this, '');" maxlength="150" style="width:195px" />&nbsp;
<input class=sb2 type="submit" value="OK"></div>



<img width=18 height=18 src="./images/refresh.gif" OnMouseOver='this.style.cursor="hand";' alt="Update" OnClick="parent.parent.frames[0].location.reload(); return false;"></div>
</center>

<script type="text/javascript">try{c2init();if (document.forms[0].target !== "cboxmain"+s_no) {document.forms[0].target = document.getElementById("rf").target = "cboxmain"+s_no}; document.body.onselectstart = selchk;if (parent == window) location.replace("");}catch(e){};</script>



<?php 
   if (isset($_POST['msg'])) include "write_msg.php";
?>
</body>
</html>