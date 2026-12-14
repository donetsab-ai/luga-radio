<?

include("config.php");

   $basename=$news_base;
   $shows_base = file($basename);

   $i = $_GET['i'];
   $date = $_GET['date'];
   $news = $_GET['news'];
   $box = $_GET['box'];
   $text = $_GET['text'];
   $text_short = $_GET['text_short'];
   $del = $_GET['del'];
   $add = $_GET['add'];
   $dt=time();
   $fp = fopen($basename, "w" );
  
     $i1=0;
      foreach($shows_base as $shows_base_ch){
                $fbase = explode("|", $shows_base_ch);
 
          if($fbase[0]==$date and $add!="add"){if($del!='del' and $add!="add"){
               $fbase[1]=$news;
              $fbase[2]=$text;
              $fbase[3]=$box;
              $fbase[4]=$text_short;
              $fbase[2] = str_replace("\n", "<br>", $fbase[2]);
              $fbase[3] = str_replace("\n", " ", $fbase[3]);
              $fbase[4] = str_replace("\n", "<br>", $fbase[4]);

              $fsave=$fbase[0]."|".$fbase[1]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4]."\n";
               }else{
                 if($add!='add' and $del=='del')$ok=1;
              }
            }else{ 
                $fbase[3] = str_replace("\n", " ", $fbase[3]);  
                $fsave=$fbase[0]."|".$fbase[1]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4];
            }
             
           if($ok==0){fputs( $fp, $fsave);
          }else{$ok=0;}
        $i1++;
      }

    if($add=="add"){$fsave=$dt."||||\n"; fputs( $fp, $fsave);}  
    
        fclose($fp);
         $shows_base = file($basename); 
          sort($shows_base);
             $fp = fopen($basename, "w" );
           foreach($shows_base as $shows_base_ch){
            fputs( $fp, $shows_base_ch);
           }

      $basename=$news_base;
   $shows_base = file($basename);

     echo "<script type=text/javascript src=js/script.js></script>
             <div class=header_air>&nbspУправление событиями</div>";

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
                 
                     $ntext_cut=$shows_arr[4];

                     echo" <li class=active><div class=chk_shows><div class=shows_active>$shows_arr[0]</div><div class=shows_active1>$shows_arr[1]</div><div class=shows_active2>$ntext_cut</div></div><ul>

                                <div id=chk_block_main_img><div id=chk_block_show$i><div class=chkbox><img src='$sh_file' width=140px ></div><div class=chkbox_data>
                                      <div onclick='javascript:change_avatar_show($i);' class=register_bottom_avatar onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Загрузить другое фото </div>
                                      <div onclick='javascript:show_avatar_delete($i);' class=register_bottom_avatar1 onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Удалить фото </div> 
                                      <input type=hidden id=inumer name=i value=$i>
                                </div></div></div>
                              <div class=chk_block_show>
                                   <div class=chkbox_show_data1><input class=colortext1 type=text size=45 name=news_n$i id=news_n$i value='$shows_arr[1]'></div>
                              </div>
                                  <div class=chk_block_show>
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
                                  <div onclick='javascript:add_show($day);' class=register_bottom_user_add onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Добавить радиошоу </div>
                                 </div>

                          </div>

                    <div id=reg_response></div></div>
               </div>
            </div>

     ";
?>
