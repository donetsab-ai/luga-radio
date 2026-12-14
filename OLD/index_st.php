<!DOCTYPE html>
<html>
<head>
<title>
LUGA RADIO // DANCE RADIOSTATION //
</title>
<meta http-equiv="Content-Type" content="text/html; charset=utf-8" /> 
<meta name="Description" content="Dance Radiostation, Online" />
<meta name="Description" content="Radio, house, progressive, trance, radio, online, broadcast, live" />
<link rel="icon" href="./img/lugaradio.ico" type="image/x-icon" />

<meta name="viewport" content="initial-scale=1, maximum-scale=1">
<link rel="stylesheet" type="text/css" href="./css/normalise.css" />

<?

     $browser=htmlentities($_SERVER['HTTP_USER_AGENT']);
     $chk_browser=strstr($browser, "Opera Mini");
     if($chk_browser==""){echo "<link rel='stylesheet' type='text/css' href='./css/mobile.css' />";}else{echo "<link rel='stylesheet' type='text/css' href='./css/mobile_mini.css' />";}

?>



    <script type="text/javascript" src="js/jquery00.js"></script>
    <script type="text/javascript" src="js/jquery-u.js"></script>

    

</head>


<body  CELLPADDING=0 BORDER=0 TOPMARGIN=0 LEFTMARGIN=0 leftMargin=0 topMargin=0 text="Black" link="red" vlink="red">
<div class="head1">


<div id="radiobells_container" style="width:100%;">
 <?  include('ptest.php'); ?>
</div>

</div>


	<script type="text/javascript" src="js/jquery.history.js"></script>
  <script type="text/javascript" src="script/menu.js"></script>

  <?
$ip = $_SERVER['REMOTE_ADDR'];


echo" 
<script type='text/javascript'>var rad_backcolor='#a50000'; 

var air = '$ip';

    s_width=document.body.clientWidth; // ширина  
    s_height=document.body.clientHeight; // высота  

var rad_backcolor2='#f0f0f0'; var rad_textcolor='#727272'; var rad_bordercolor='#a50000'; 
var rad_volumecolor='#fc4d00'; var rad_logo = 'black'; var rad_width=s_width-2; var rad_type = 'horizontal'; 

var rad_autoplay = false;var rad_stations =[['https://91.200.41.23:8443/192/stream','Listen to stream Lugaradio 192 Mp3'],['https://91.200.41.23:8443/128/stream','Listen to stream Lugaradio 128 Mp3']];


</script>


";

?>

<script type="text/javascript" src="script/soundmanager2.js" charset="UTF-8"></script>
<script type="text/javascript" src="script/v1_5.js" charset="UTF-8"></script>
<script src="script/ajax_framework.js" language="javascript"></script>


<div class="maintable">

 <div class="mainlogo" ><a href="#page1" rel="ajax"><img src=img/logomobile.png width=119 height=39 border=0></a></div>



<?

     $browser=htmlentities($_SERVER['HTTP_USER_AGENT']);
     $chk_browser=strstr($browser, "Opera Mini");
     if($chk_browser==""){

echo"
<ul id='nav1'>
     <li >
        <a title='User menu'><img src=./img/user.png height=19 border=0></a>
        <ul>

 <div id='comments_container'> ";
                              
               $logn = $_COOKIE['name'];
               $admin = $_COOKIE['admin'];
               $link='img/users/'.$logn.'.jpg';
                 if (file_exists($link)) {
                     $sh_file=$link;
                 }else{$sh_file='img/users/nophoto.png';}
                 if($logn!=""){
echo"
        <li><a href='#page9' rel='ajax'>
 <form  method='post'>
        <div id='login_response'></div>
                      
                     <div class=login_box>
                         <p id='log_avatar'><img src=$sh_file width=60px ></p><p id='log_text'>$logn </p><br>";  
           if($admin=="ok"){echo"
                        <p id='log_text_status'>Admin</p>
                ";
              }
           if($admin=="dj"){echo"
                        <p id='log_text_status'>Pro</p>
                ";
              }     
            if($admin=="no"){echo"
                        <p id='log_text_status'>User</p>
                ";
              }                        
                    echo"         
                         <input name=emailLogin type=hidden  id=emailLogin value=unlog >
                         <input name=pswLogin type=hidden  id=pswLogin value=unlog>
                         <input type=hidden id=log name=log value=unlog></input> 
                      </div>

               </form>
            </a></li>";
          


             include("config.php");
                 $d = time();  
                     $base = file("$users_base");
                          $fp = fopen($users_base, "w" );
                   foreach($base as $base_sh){
                     $fbase = explode("|", $base_sh);
                       if($fbase[0]==$logn){
                          $fbase[5]=$d;
                          $wr=$fbase[0]."|".$fbase[1]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4]."|".$fbase[5]."|\n";
                          fputs( $fp, $wr );
                       }else{
                          $wr=$fbase[0]."|".$fbase[1]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4]."|".$fbase[5]."|\n";
                          fputs( $fp, $wr );
                       }
                        
                    }
 
           echo" 
           <li onclick='javascript:login_exit();' ><a >
                      <div class=login_box_out><b><font color=white size=2>Exit</font></b></div>
           </a></li>
             

                         ";}   
               
                if($logn==""){echo " 

 <div id='comments_container'> 
        <li><a>
 <form action='javascript:login1()' method='post'>
        <div id='login_response'></div>

                      <div class=login_box_out>              
                        <input name=emailLogin type=text id=emailLogin size=18 ><br>
                        <input name=pswLogin type=password id=pswLogin size=18 ><br>
                        <input type=hidden id=log name=log value=log /><br>
                        <input type=submit name=Submit value=Enter ><br>
                      </div>
        </form>
        </a></li> 
        <li><a href='#page7' rel='ajax'><div class=login_box_out><b><font color=white size=2>Registration</font></b></div></a></li>

                        ";    }   

    echo"
      </ul>
    </li>
    </ul>
 </div>


<ul id='nav'>
     <li class='menuicon'>
        <a title='List''>MENU</a>
        <ul>
            <li><a href='#page1' rel='ajax'>Main</a></li>
            <li><a href='#page2' rel='ajax'>Schedule</a></li>
            <li><a href='#page5' rel='ajax'>Podcast</a></li>
            <li><a href='#page3' rel='ajax'>Top 40</a></li>
            <li><a href='#page10' rel='ajax'>Orders</a></li>
            <li><a href='#page4' rel='ajax'>Chat</a></li>
            <li><a href='#page6' rel='ajax'>About</a></li>
        </ul>
    </li>
</ul>


<ul id='chanels'>
     <li class='menuicon'>
        <a title='Streams''><img src=./img/radio_icon.png height=23 border=0></a>
        <ul><center>
            <li><a href='m3u/192.m3u'> 192 Mp3</a></li>
            <li><a href='m3u/128.m3u' target='_blank'> 128 Mp3</a></li>
        </ul>
    </li>
</ul>
</div>
";}else{echo "<div id='comments_container'></div><div id='login_response'></div><div class=header_air_mini>         
    <center><a href='#page1' rel='ajax'>| Main </a>
            <a href='#page2' rel='ajax'>| Schedule </a>
            <a href='#page5' rel='ajax'>| Podcast</a>
            <a href='#page3' rel='ajax'>| Top 40 </a>
            <a href='#page10' rel='ajax'>| Orders </a>
            <a href='#page4' rel='ajax'>| Chat </a>
            <a href='#page6' rel='ajax'>| About |</a></center>";}

  ?>

<div class=mainbox>
<div id="content">
<!-- Ajax Content -->
</div>
</div>

<div class="vblock">

<div class="pls">
<div class=header_partners><div class=otstup></div> Partners:  </div>

<?
  echo "
    <a href='http://www.radiobells.com' target='_blank' title='online radio'><img src='./img/partners/radiobells.png' height=35 alt='online radio'/></a>
    <a href='https://market.android.com/details?id=com.nobexinc.rc' target='_blank' ><img src='./img/partners/nobex-for-android_button.png' alt='Nobex' height=35 border='0'/></a>
    <a href='http://www.internet-radio.com' title='Internet Radio' target='_blank'><img src='http://www.internet-radio.com/images/internet-radio-badge.gif' height=35 alt='Internet Radio'></a>


";  

?>
</div>
</div>


<div class="niz">
 <div class="niz_left">
     <? 
        $admin = $_COOKIE["admin"];
        if($admin=="ok" or $admin=="dj"){ 
          echo"
   			<div class='text_niz1'>
    		 <div class='mainstat'>"; 

               include('chart/chart_admin_m.php'); echo "</div>";}else{
                 echo"<div class='text_niz'>";  }

     ?>



     Copyright © 2005-2024<br> 
     Developed by: Donets O. (DJ Grom)<br>
   
  </div></div>

<div class="niz_right">

<div class='niz_logos1' >
<div class="niz_logos_stat">
  <div id='niz_logos' >
  </div>
</div>

<div class='niz_logos_stat' >
<!-- I.UA counter --><a href="http://www.i.ua/" target="_blank" onclick="this.href='http://i.ua/r.php?186412';" title="Rated by I.UA">
<script type="text/javascript" language="javascript"><!--
iS='<img src="http'+(window.location.protocol=='https:'?'s':'')+
'://r.i.ua/s?u186412&p264&n'+Math.random();
iD=document;if(!iD.cookie)iD.cookie="b=b; path=/";if(iD.cookie)iS+='&c1';
iS+='&d'+(screen.colorDepth?screen.colorDepth:screen.pixelDepth)
+"&w"+screen.width+'&h'+screen.height;
iT=iR=iD.referrer.replace(iP=/^[a-z]*:\/\//,'');iH=window.location.href.replace(iP,'');
((iI=iT.indexOf('/'))!=-1)?(iT=iT.substring(0,iI)):(iI=iT.length);
if(iT!=iH.substring(0,iI))iS+='&f'+escape(iR);
iS+='&r'+escape(iH);
iD.write(iS+'" border="0" width="88" height="15" align=right /><br>');
//--></script></a><!-- End of I.UA counter -->
</div>
</div>

</div>

</div>


</body>
</html>
