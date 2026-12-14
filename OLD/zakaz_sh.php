<?

$search = (string)$_GET['num'];

include("config.php");
  $now=time();

if($search==''){
   $search=date("H" ,$now);   
    echo "$now_m";
}else $search = $search+7;;

$now_sh = date("H:m:i" ,$now); 


if($search<=17){

echo "<div class=header_zakaz_block1>Orders for session $search:45</div>";

  $file = $zakaz_base;
   $file_r1 = file("$file");
      $i=0;
      $res=0;
      foreach($file_r1 as $show1){ 
         $i1=0;
          $time_m = explode("|", $show1);
           $time_base = explode("~", $time_m[1]);

          if($time_m[0]==$search){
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
                       $res=1;
                       if($pos==0){echo "<div class=header_zakaz_block_num>
                                          <div class=header_img_house>
                                            <div class=num><div class=otstup></div>$i1 :</div>
                                            <div class=$img_ch_num><div class=otstup></div>$img_ch</div>
                                        </div><div class=otstup></div>
                                        <div class=header_zakaz_block_num_main>
                                            <div class=header_zakaz_block_in> $zakaz_m[0]</div>
                                            <div class=header_zakaz_block_in> Ordered: <font color=orange>$zakaz_m[2]</font></div> 
                                            <div class=header_zakaz_block_in1> Comment: $zakaz_m[3]</div>
                                        </div>

                                         </div>"; $pos=1;}
                       else{echo "<div class=header_zakaz_block_num1>
                                          <div class=header_img_house>
                                            <div class=num><div class=otstup></div>$i1 :</div>
                                            <div class=$img_ch_num><div class=otstup></div>$img_ch</div>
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

     }

     if($res==0) echo "<div class=header_zakaz_block1><div class=otstup></div>There are no orders. <a onclick='javascript:make_zakaz();' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><font color=orange>Track to choose?</font></a></div>";

     }else {echo "<div class=header_zakaz_block1>All orders are done for today, come back tomorrow.</div>";}
 
echo "<div class=header_zakaz_block_timech><center>";

$now=date("H:i" ,time());
$ch_time2=$search;
$ch_time1=date("i" ,time());

$ch_time=7;

$logn = $_COOKIE["name"];

       $file = $zakaz_base;
        $file_r1 = file("$file");
      
      $i=0;
      foreach($file_r1 as $show1){ 
         $i1=0;
          $time_m = explode("|", $show1);
           $time_base = explode("~", $time_m[1]);
 
            foreach($time_base as $zakaz){ 
                $zakaz_m = explode("^", $zakaz);
                if($zakaz_m[1]!=""){$i1++; if($zakaz_m[2]==$logn){}
                }
            }
       
            if($i1<=2){ 
              if($ch_time==17){ if($ch_time1>=45){$chk=1;}}
  
              if($ch_time<=$time_m[0] and $chk!=1 and $ch_user!=1){
                if($time_m[0]!=$ch_time2){
                 echo"<div onclick='javascript:sh_zakaz_base($i);' class=search_bottom_char_main onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> $time_m[0]:45 </div>
                 <input type=hidden name=zakaz_track$i id=zakaz_track$i value='$result'>
                 <input type=hidden name=zakaz_track_folder$i id=zakaz_track_folder$i value='$folder'>
               ";
               $chk=0;}else{echo"<div onclick='javascript:sh_zakaz_base($i);' class=search_bottom_char_main1 onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> $time_m[0]:45 </div>
                 <input type=hidden name=zakaz_track$i id=zakaz_track$i value='$result'>
                 <input type=hidden name=zakaz_track_folder$i id=zakaz_track_folder$i value='$folder'>
               ";
               $chk=0;}

              }
            }
 
           $i++;
           $ch_user=0;
      }  
            
  echo "";

         if($resilt==1){echo"<div class=header_zakaz_block2><br><div class=otstup></div> No orders yet, Be the first.</div>";}


echo "</div></div></center>";

?>
