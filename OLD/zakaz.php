  <div class=header_about>
<div class=header_air><div class=otstup></div>Orders: </div>

  <script type="text/javascript" src="js/zakaz.js"></script>

    <style>
		.search_area{
			width: 420px;
			margin:0 auto;
			position: relative;
		}

		#search_box{
			width:343px;
			padding:2px;
			margin:0 auto;
			border:1px solid #000;
		}

		#search_advice_wrapper{
			display:none;
			width: 420px;
			background:#ad3f21;
			color: rgb(255, 255, 220);
			-moz-opacity: 0.95;
			opacity: 0.95;
			-ms-filter:"progid:DXImageTransform.Microsoft.Alpha"(Opacity=95);
			filter: progid:DXImageTransform.Microsoft.Alpha(opacity=95);
			filter:alpha(opacity=95);
			z-index:999;
			position: absolute;
			top: 95px; left: 0px;
		}
		#search_advice_wrapper .advice_variant{
			cursor: pointer;
			padding: 5px;
			text-align: left;
		}
		#search_advice_wrapper .advice_variant:hover{
			color:#FEFFBD;
			background-color:rgba(225,70,20,1);
		}
		#search_advice_wrapper .active{
			cursor: pointer;
			padding: 5px;
			color:#FEFFBD;
			background-color:rgba(225,70,20,1);
		}

    </style>

<script type="text/javascript">
	
$('#zakaz_tracks').click(function(e) {
    var $message = $('#message');
 
    if ($message.css('display') != 'block') {
        $message.show();
 
        var firstClick = true;
        $(document).bind('click.myEvent', function(e) {
            if (!firstClick && $(e.target).closest('#message').length == 0) {
                $message.hide();
                $(document).unbind('click.myEvent');
            }
            firstClick = false;
        });
    }
 
    e.preventDefault();
});

</script>


	<div class="search_area"><br>
<? 	

   date_default_timezone_set('Asia/Nicosia'); // Кипр
   $now=date("H:i" ,time());
    $ch_time=date("H" ,time());
    $ch_time1=date("i" ,time());     

    if($ch_time>=18){$disp="<font color=orange><b>Time is out, Orders will be aviable tomorrow</b></font> ||";}

	 echo "<div class=header_search1>$disp Time now: $now</div>";
?> 
		<form action="" method="GET">
			<font color=black><input type="text" name="query" id="search_box" value="" autocomplete="off">
		</form>
<?  
	 echo "
		 <div onclick='javascript:search();' class=search_bottom_user onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Select </div>

          <div class=block>
           <center>";

       $i=0;
        for ($i = 0; $i <= 5; $i++) {

        	if($i==0) $char='A-D';
        	if($i==1) $char='E-H';
        	if($i==2) $char='I-L';
        	if($i==3) $char='M-O';
        	if($i==4) $char='Q-T';
        	if($i==5) $char='U-Z';
  
         echo"
             <div onclick='javascript:search_tr($i);' class=search_bottom_char onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> $char </div>";
         }


        echo"
          </div>
           <div class=block>
               <div id='block_id' style='display: none;'><div id='search_full'></div></div>
           </div>
          <div class=block>
             
          </div>";
?>        

		<div id="search_advice_wrapper"></div>

	</div>


</div>
<div class="search_area">


 <div id="search_result">
  Order table - 15 minutes of users track on air each hour <br><br>
  Yo can make orders from 0:00 till 17:40 by Asia/Nicosia time Zone. All ordered track will be played each 15 minutes before the end of hour,
  from 7:45 till 17:45.<br><br>

  Manual:<br><br>

  1. For ordering you need to register<br>
  2. Each user can order no more than 4 tracks a day and no more that 1 track in 1 hour.<br><br>

<?
echo "<div class=header_zakaz_block1><b>Today orders</b></div>";
include("config.php");
  $file = $zakaz_base;
   $file_r1 = file("$file");
      $i=0;
      foreach($file_r1 as $show1){ 
         $i1=0;
          $time_m = explode("|", $show1);
           $time_base = explode("~", $time_m[1]);
  
            if($time_m[1]!="\n" and $time_m[1]!=""){ echo "<div class=header_zakaz_blockm>$time_m[0]:45</div><br>";}

            foreach($time_base as $zakaz){ 
                $zakaz_m = explode("^", $zakaz);

     if($zakaz_m[1]=="trance"){
        $track='mp3_lradio/main/base/trance/'.$baseout_file_vis_m[1].'.mp3';
        $img_ch="trance";
        $img_ch_num="trance_num";
    }
     if($zakaz_m[1]=="house"){
        $track='mp3_lradio/main/base/house/'.$baseout_file_vis_m[1].'.mp3';
        $img_ch="house";
         $img_ch_num="house_num";
     }
                
            	  if($zakaz_m[1]!=""){$i1++; 
                       if($pos==0){echo "<div class=header_zakaz_block_num>
                                          <div class=header_img_house>
                                            <div class=num>&nbsp$i1:</div>
                                            <div class=$img_ch_num>&nbsp$img_ch</div>
                                        </div><div class=otstup></div>
                                        <div class=header_zakaz_block_num_main>
                                            <div class=header_zakaz_block_in> $zakaz_m[0]</div>
                                            <div class=header_zakaz_block_in> Ordered: <font color=orange>$zakaz_m[2]</font></div> 
                                            <div class=header_zakaz_block_in1> Comment: $zakaz_m[3]</div>
                                        </div>

                                         </div>"; $pos=1;}
                       else{echo "<div class=header_zakaz_block_num1>
                                          <div class=header_img_house>
                                            <div class=num>&nbsp$i1:</div>
                                            <div class=$img_ch_num>&nbsp$img_ch</div>
                                        </div><div class=otstup></div>
                                        <div class=header_zakaz_block_num_main>
                                            <div class=header_zakaz_block_in> $zakaz_m[0]</div>
                                            <div class=header_zakaz_block_in> Ordered: <font color=orange>$zakaz_m[2]</font></div> 
                                            <div class=header_zakaz_block_in1> Comment: $zakaz_m[3]</div>
                                        </div>

                                         </div>"; $pos=0;}
                    }
            }

     }
 
?>
 </div>



</div>