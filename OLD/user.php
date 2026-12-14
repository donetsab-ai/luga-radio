<div class=header_air>Users page: </div><br>
<script src="script/ajax_framework.js" language="javascript"></script>

<?

include("config.php");

   $basename="".$users_base;

   $base = file("$basename");
   $i=0;
   $i1=0;
   $logn = $_COOKIE["name"];

   foreach($base as $base_sh){

        $fbase = explode("|", $base_sh);
            
       if($fbase[0]==$logn){
            $date_m=date("d.m.Y", $fbase[4]);
            $date_st=date("d.m.Y H:i", $fbase[5]);
            $date_st_sh=date("d.m.Y H:i", $fbase[5]);
            $name_sh="name".$i;
            $psw_sh="psw".$i;
             $link="img/users/".$fbase[0].".jpg";
                 if (file_exists($link)) {
                     $link="img/users/".$fbase[0].".jpg?".$rt;
                      $sh_file=$link;
                 }else{$sh_file="img/users/nophoto.png";}

            if($fbase[2]=="1"){$status="Admin";
               echo "
<div class=admin_main>
<div class=admin_menu>

<ul id=nav2>
     <li>
        <a title='Base''>Base</a>
        <ul>
            <li onclick='javascript:user_show();'><a>Your data</a></li>
            <li onclick='javascript:users();'><a>User</a></li>
            <li onclick='javascript:news();'><a>News</a></li>
            <li onclick='javascript:shows();'><a>Air Schedule</a></li>
            <li onclick='javascript:chat();'><a>Chat</a></li>
            <li onclick='javascript:feed();'><a>Comments</a></li>
            <li onclick='javascript:feed_news();'><a>New Comment</a></li>
        </ul>
    </li>
     <li><a title='Audio Base''>Audio Base</a>
        <ul>
            <li onclick='javascript:podcast();'><a>Update Podcast</a></li>
            <li onclick='javascript:base();'><a>Update Base</a></li>

        </ul> 
     </li>
     <li><a>Stats</a>
        <ul>
            <li onclick='javascript:stat();'><a>Listeners</a></li>
            <li onclick='javascript:stat_ip();'><a>IP 192</a></li>
            <li onclick='javascript:stat_ip128();'><a>IP 128</a></li>

        </ul>
     </li>


</ul>
 </div>
</div>
</div>

 <div id='admin_response'></div>
 <div id='admin_container'>
         ";


             }else if($fbase[2]=="2"){$status="Pro";
 echo "
<div class=admin_main>
<div class=admin_menu>

<ul id=nav2>
     <li>
        <a onclick='javascript:user_show();'>Your data</a>
        
    </li>
     <li><a title='Меню''>Comments</a>
        <ul>
            <li onclick='javascript:chat();'><a>Chat</a></li>
            <li onclick='javascript:feed();'><a>News</a></li>
            <li onclick='javascript:feed_news();'><a>Podcasts</a></li>
        </ul> 
     </li>

     <li><a>Статистика</a>
        <ul>
            <li onclick='javascript:stat();'><a>Listeners</a></li>
            <li onclick='javascript:stat_ip();'><a>IP</a></li>

        </ul>
     </li>


</ul>
 </div>
</div>
</div>

 <div id='admin_response'></div>
 <div id='admin_container'>
         ";

              }else if($fbase[2]=="0"){$status="User";
              echo "
<div class=admin_main>
<div class=admin_menu>

<ul id=nav2>
     <li>
        <a onclick='javascript:user_show();'>Your data</a>
    </li>
     <li><a title='Меню''>Comments</a>
        <ul>
            <li onclick='javascript:chat();'><a>Chat</a></li>
            <li onclick='javascript:feed();'><a>News</a></li>
            <li onclick='javascript:feed_news();'><a>Podcast</a></li>
        </ul> 
     </li>
    
</ul>
 </div>
</div>
</div>

 <div id='admin_response'></div>
 <div id='admin_container'>";

             }

              echo"  <div class=header_air>Your Data: </div><br>

                              <div id='reg_response'></div>
                                <div class=header_user> 
                                   <div id=chk_block_main_img><div id=chk_block_img$i><div class=chkbox><img src=$sh_file width=140px ></div><div class=chkbox_data>
                                      <div onclick='javascript:change_avatar_user($i);' class=register_bottom_avatar onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Upload another photo </div>
                                      <div onclick='javascript:user_avatar_delete($i);' class=register_bottom_avatar1 onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Delete photo </div> 
                                      <input type=hidden id=inumer name=i value=$i>
                                      </div></div></div>
                                   <div class=chk_block_user><div class=chkbox>Name</div> <div class=chkbox_data><input type=text size=20 name=name$i id=name$i value=$fbase[0]></div></div>
                                   <div class=chk_block_user><div class=chkbox>Password</div> <div class=chkbox_data><input type=text size=20 name=psw$i id=psw$i value=$fbase[1]></div></div>
                                   <input type=hidden size=20 name=status$i id=status$i value=$fbase[2]>
                                   <div class=chk_block_user><div class=chkbox>E-mail</div> <div class=chkbox_data><input type=text size=20 name=email$i id=email$i value=$fbase[3]></div></div>
                                   <div class=chk_block_user><div class=chkbox>Registration date</div> <div class=chkbox_data><input type=text size=20 name=date$i id=date$i value=$date_m></div></div>
                                   <div class=chk_block_user><div class=chkbox>Last enter</div> <div class=chkbox_data><input type=text size=20 name=date_st$i id=date_st$i value='$date_st'></div></div>
                                 <div class=register>
                                 <div class=block>
                                  <div onclick='javascript:user_ch($i);' class=register_bottom_user onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Save </div>
                                 </div>
                                 <div class=block>
                                  <div onclick='javascript:user_ch_delete($i);' class=register_bottom_user1 onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> X </div>
                                 </div>
                                 </div>
                            </div></div>
        ";        
                    $csh=0;}
          $i++;                           
        
      }

?>
