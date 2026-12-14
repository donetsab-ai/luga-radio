<?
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

   $basename=$news_base;
   $shows_base = file($basename);

   $shows_base=array_reverse($shows_base);

     echo "<div class=header_air>&nbspУправление новостями</div>";

     echo "<div id=container>
               <div id=celebs>
                     <ul id=accordion>";
            $i=0;
             foreach($shows_base as $shows_base_ch){

                  $shows_arr = explode("|", $shows_base_ch);
             
             $link="img/news/". $shows_arr[0].".jpg";
                 if (file_exists($link)) {
                     $sh_file=$link;
                 }else{$sh_file="img/shows/noshow2.jpg";}
                 
                     $sh_date=date("d.m.Y",$shows_arr[0]);
                     $ntext_cut = $shows_arr[4]; 

                     echo" <li class=active><div class=chk_shows><div class=shows_active_news>$sh_date</div><div class=shows_active1>$shows_arr[1]</div><div class=shows_active2>$ntext_cut</div></div><ul>

                                <div id=chk_block_main_img><div id=chk_block_show$i><div class=chkbox><img src='$sh_file' width=140px ></div><div class=chkbox_data>
                                      <div onclick='javascript:change_avatar_news($i);' class=register_bottom_avatar onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Загрузить другое фото </div>
                                      <div onclick='javascript:news_avatar_delete($i);' class=register_bottom_avatar1 onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Удалить фото </div> 
                                      <input type=hidden id=inumer name=i value=$i>
                                </div></div></div>
                              <div class=chk_block_show>
                                   <div class=chkbox_show_data1><input class=colortext1 type=text size=45 name=news_n$i id=news_n$i value='$shows_arr[1]'></div>
                              </div>
                                  <div class=chk_block_show>
                                    <input type=hidden name=show_n$i id=show_n$i value=$shows_arr[0]>
                                    <input type=hidden name=date$i id=date$i value=$shows_arr[0]>
                                    <input style='color:#000000;' type=text size=1 name=box$i id=box$i value=$shows_arr[3]>
                                    <textarea style='color:#000000;' id='sh_text_short$i' name='sh_text_short$i' cols=47 rows=5>$shows_arr[4]</textarea>
                                    <textarea style='color:#000000;' id='sh_text$i' name='sh_text$i' cols=47 rows=15>$shows_arr[2]</textarea>
                                  </div>
                                 <div class=register>
                                 <div class=block>
                                  <div onclick='javascript:save_news($i);' class=register_bottom_user onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Сохранить </div>
                                 </div>
                                 <div class=block>
                                  <div onclick='javascript:delete_news($i);' class=register_bottom_user1 onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> X </div>
                                 </div>

                         </ul>
                      </li>";
                  
              $i++;
             }

      echo"
                          <div class=register>
                                 <div class=block>
                                  <div onclick='javascript:add_news();' class=register_bottom_user_add onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Добавить событие </div>
                                 </div>

                          </div>

                    <div id=reg_response></div></div>
               </div>
            </div>

     ";
 
}else{ echo "Only Admin has access to this page";}

?>


