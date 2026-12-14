<script src="script/ajax_framework.js" language="javascript"></script>


<?

   $logn = $_COOKIE["admin"];
  if($logn=="ok"){
 include("config.php");

   $basename="".$comment_base_news;
   $base = file("$basename");
   $i=0;

      echo "<div class=header_air>News comments: </div><br>";

       echo "<div class=chat_base>";

     foreach($base as $base_sh){
        $fbase = explode("|", $base_sh);
    
                      echo "<div class=chk_block><div class=chkbox_chat>&nbsp$fbase[3]</div><div class=chkbox_chat_data><input type=text size=35 name=chat_body$i id=feed_body$i value='$fbase[2]'></div>";
                      echo" <div onclick='javascript:feed_news_save($i);' class=register_bottom_chat_m onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\">Save</div>
                            <div onclick='javascript:feed_news_line_delete($i);' class=register_bottom_chat onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> X </div>
                            </div>
                            <div class=users_error><div id=result_chat$i></div></div>
                             ";
        $i++;
     }    
        echo"</div>";

 
}else{ echo "Only Admin has access to this page";}

?>


