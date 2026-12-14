<?
  
  $shows_day = $_COOKIE["shows_day"];
  $day = $_GET['day'];

  if($day!=""){setcookie('shows_day', $day, time()+3600*1024);}
  if($shows_day=="" and $day==""){$day=1;}
  if($shows_day!="" and $day==""){$day=$shows_day;}


  echo" <script type=text/javascript src=js/script.js></script>
  <style>
   .colortext {
    background-color: #dbdbdb; /* Цвет фона */
    color: #0000000; /* Цвет текста */
   }
   .colortext1 {
    background-color: #dbdbdb; /* Цвет фона */
    color: #0000000; /* Цвет текста */
   }
   .colortext2 {
    background-color: #dbdbdb; /* Цвет фона */
    color: #0000000; /* Цвет текста */
   }
  </style>

  ";

 $logn = $_COOKIE["admin"];
 if($logn=="ok"){

 include("config.php");

   $basename="".$shows_file;
   $shows_base = file($basename);

     if($day==1){$week="Monday";}
     if($day==2){$week="Thuesday";}
     if($day==3){$week="Wednesday";}
     if($day==4){$week="Thursday";}
     if($day==5){$week="Friday";}
     if($day==6){$week="Saturday";}
     if($day==7){$week="Sunday";}

     echo "<div class=header_air>&nbsp$week</div>";

     echo "<div id=container>
               <div id=celebs>
                     <ul id=accordion>";
            $i=0;
             foreach($shows_base as $shows_base_ch){
                  $shows_arr = explode("|", $shows_base_ch);
                   if($shows_arr[0]==$day){

             $link="img/shows/". $shows_arr[3].".jpg";
                 if (file_exists($link)) {
                     $sh_file=$link;
                 }else{$sh_file="img/shows/noshow2.jpg";}
                 

                     echo" <li class=active><div class=chk_shows><div class=shows_active>$shows_arr[1]</div><div class=shows_active1>$shows_arr[3]</div><div class=shows_active2>$shows_arr[2]</div></div><ul>

                                <div id=chk_block_main_img><div id=chk_block_show$i><div class=chkbox><img src='$sh_file' width=140px ></div><div class=chkbox_data>
                                      <div onclick='javascript:change_avatar_show($i);' class=register_bottom_avatar onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Load another photo </div>
                                      <div onclick='javascript:show_avatar_delete($i);' class=register_bottom_avatar1 onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Delete photo </div> 
                                      <input type=hidden id=inumer name=i value=$i>
                                </div></div></div>
                              <div class=chk_block_show>
                                   <div class=chkbox_show_data><input class=colortext type=text size=4 name=time$i id=time$i value=$shows_arr[1]></div>
                                   <div class=chkbox_show_data1><input class=colortext1 type=text size=17 name=show_n$i id=show_n$i value='$shows_arr[3]'></div>
                                   <div class=chkbox_show_data1><input class=colortext2 type=text size=17 name=show_n1$i id=show_n1$i value='$shows_arr[2]'></div>
                              </div>
                              <div class=chk_block_show>
                                   <input type=hidden id=day_sh name=day_sh value=$day>
                                   <div class=chkbox_show_data2a>";                                    
                                   if($shows_arr[4]!=1){
                                   echo"<input style='border:0px;' type=text size=1 name=box$i id=box$i value=0></label>";
                                   }else{echo"<input style=';border:0px;' type=text size=1 name=box$i id=box$i value=$shows_arr[4]>1-я</label>";} 
                                   echo"</div>";
                                   echo"<div class=chkbox_show_data2>";                                    
                                   if($shows_arr[5]!=1){
                                   echo"<input style='border:0px;' type=text size=1 name=box1$i id=box1$i value=0></label>";
                                   }else{echo"<input style='border:0px;' type=text size=1 type=checkbox name=box1$i id=box1$i value=$shows_arr[5]>2-я</label>";} 
                                   echo"</div>";
                                   echo"<div class=chkbox_show_data2a>";                                    
                                   if($shows_arr[6]!=1){
                                   echo"<input style='border:0px;' type=text size=1 type=checkbox name=box2$i id=box2$i value=0></label>";
                                   }else{echo"<input style='border:0px;' type=text size=1 type=checkbox name=box2$i id=box2$i value=$shows_arr[6]>3-я</label>";} 
                                   echo"</div>";
                                   echo"<div class=chkbox_show_data2>";                                    
                                   if($shows_arr[7]!=1){
                                   echo"<input style='border:0px;' type=text size=1 type=checkbox name=box3$i id=box3$i value=0></label>";
                                   }else{echo"<input style='border:0px;' type=text size=1 type=checkbox name=box3$i id=box3$i value=$shows_arr[7]>4-я</label>";}
                                   echo"
                                   </div>";

                      echo"     
                                 <div class=textblock>
                                   <textarea style='color:#000000;' id='sh_text$i' name='sh_text$i' cols=45 rows=5>$shows_arr[8]</textarea>
                                 </div>
                                 <div class=register>
                                 <div class=block>
                                  <div onclick='javascript:save_show($i);' class=register_bottom_user onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Сохранить </div>
                                 </div>
                                 <div class=block>
                                  <div onclick='javascript:delete_show($i);' class=register_bottom_user1 onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> X </div>
                                 </div>

                         </ul>
                      </li>";
                  }
              $i++;
             }

      echo"
                          <div class=register>
                                 <div class=block>
                                  <div onclick='javascript:add_show($day);' class=register_bottom_user_add onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Add radioshow </div>
                                 </div>

                          </div>

                    <div id=reg_response></div></div>
               </div>
            </div>

     ";
 
}else{ echo "Only Admin has access to this page";}

?>
