<?php

 include("config.php");
   $basename=$news_base;
   $shows_base = file($basename);

$max_sh=3;
$c=0;


echo "<div class=header_air_news>
         <div class=news_left><div class=otstup></div>News: </div>
         <div class=news_right onclick='javascript:sh_news_all();' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><div class=otstup></div><div class=otstup></div><div class=otstup></div>All records<div class=otstup></div><div class=otstup></div><div class=otstup></div></div>
    </div>
 ";
 echo "<div class=header_air_news1>
         <div class=news_left><div class=otstup></div>Orders: </div>
         <div class=news_right1 onclick='javascript:make_zakaz();' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><div class=otstup></div><div class=otstup></div><div class=otstup></div><b>Order track</b><div class=otstup></div><div class=otstup></div><div class=otstup></div></div>
    </div>
 ";

  $i=0;
    $shows_base = array_reverse($shows_base);

  echo "<div class=news_img><div class=news_block_main><center>";

    foreach($shows_base as $shows_base_ch){
    	  $shows_arr = explode("|", $shows_base_ch);

$len = strlen ($shows_arr[2]);
$shows_arr[2]= substr($shows_arr[2],0,300);
$time=date("d.m.Y" ,$shows_arr[0]);
 
    if($c==0 and $i<=$max_sh){
     echo "<style>
             .news_block$i{
              display: inline-block;
              position: relative;
               padding-top: 0;
               width:115px;
               vertical-align:middle;
                z-index: 50;
                background:rgba(255,255,255,0.05);
                background:url('img/news/$shows_arr[0].jpg');
                background-size: cover; 
              }
            </style>

               <div class=news_block$i onclick='javascript:sh_news($i);' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">   
               <div class=news_img_sh_main><div class=news_img_sh_header style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">$shows_arr[1]</div>
               <div class=news_img_sh_header2></div><div class=news_img_sh_header1 style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">$time</div></div>
               <input type=hidden id='news$i' name='news$i' value='$shows_arr[0]'>
             </div>
			   
			  
         ";
         $i++;
       $c=1;
     }else{ if($i<=$max_sh){
     echo " <style>
             .news_block$i{
              display: inline-block;
              position: relative;
               padding-top: 0;
               width:115px;
               vertical-align:middle;
                z-index: 50;
                background:rgba(255,255,255,0.05);
                background:url('img/news/$shows_arr[0].jpg');
                background-size: cover; 

              }
            </style>   
 
               <div class=news_block$i onclick='javascript:sh_news($i);' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">   
      		     <div class=news_img_sh_main><div class=news_img_sh_header style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">$shows_arr[1]</div>
               <div class=news_img_sh_header2></div><div class=news_img_sh_header1 style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">$time</div></div>
               <input type=hidden id='news$i' name='news$i' value='$shows_arr[0]'>
               </div> ";   
   
       $c=0;
       $i++;
     }
     } 
   } 

   echo"</center></div><div class=zakaz_block>";

   include("zakaz_que.php");

echo"</div>
        <div class=news_img1>
               
              </div>
        </div>
         


              ";   

?>