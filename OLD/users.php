<?

include("config.php");

echo" <script type=text/javascript src=js/script.js></script>";

   $basename="".$users_base;

   $base = file("$basename");
   $i=0;
   $i1=0;


echo"<div id=users>";

   foreach($base as $base_sh){
      $fbase1 = explode("|", $base_sh);
              $fbase[$i]=$fbase1[0];

       


    $i++;
   }


echo"</div>";

        echo "<div class=header_air>&nbsp User: </div><br>";
        echo "
                        
                       <div class=users_bar>
                         <div class=header_ef_name_users>
                           
                           <div class=header_efir_time2>№</div>
                           <div class=header_efir_track_user>Name</div>
                           <div class=header_efir_name_user1>Status</div>
                           <div class=header_efir_name_user>Last enter</div>
                             
                         </div>
                   </div>

           <div id=container>
              <div id=content2>
                <div id=celebs>

                         <form method='post'>      
                          <ul id=accordion1>


          ";
     $i=0;
        foreach($base as $fbase_sh){

           $fbase = explode("|", $fbase_sh);

            $date_m=date("d.m.Y", $fbase[4]);
            $date_st=date("d.m.Y H:i", $fbase[5]);
            $date_st_sh=date("d.m.Y H:i", $fbase[5]);
            $name_sh="name".$i;
            $psw_sh="psw".$i;
                  $rt=rand(1,1000);
             $link="img/users/".$fbase[0].".jpg";
                 if (file_exists($link)) {
                     $link="img/users/".$fbase[0].".jpg?".$rt;
                      $sh_file=$link;
                 }else{$sh_file="img/users/nophoto.png";}

            if($fbase[2]=="1"){$status="Admin";}else if($fbase[2]=="2"){$status="Pro";}else{$status="User";}
               
             if($csh==0){
                   echo "

                      <li class=active>
                          <div class=header_ef_name>
                           
                           <div class=header_efir_time2>&nbsp$i</div>
                           <div class=header_efir_track_user>$fbase[0]</div>
                           <div class=header_efir_name_user1>$status </div>
                           <div class=header_efir_name_user>$date_st</div>
                             
                         </div>

                           <ul> 
                                <div class=header_users> 
                                   <div id=chk_block_main_img><div id=chk_block_img$i><div class=chkbox><img src=$sh_file width=140px ></div><div class=chkbox_data>
                                      <div onclick='javascript:change_avatar($i);' class=register_bottom_avatar onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Upload another photo </div>
                                      <div onclick='javascript:user_avatar_delete($i);' class=register_bottom_avatar1 onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Delete photo </div> 
                                      <input type=hidden id=inumer name=i value=$i>
                                      </div></div></div>
                                   <div class=chk_block_user><div class=chkbox>Name</div> <div class=chkbox_data><input type=text size=20 name=name$i id=name$i value=$fbase[0]></div></div>
                                   <div class=chk_block_user><div class=chkbox>Password</div> <div class=chkbox_data><input type=text size=20 name=psw$i id=psw$i value=$fbase[1]></div></div>
                                   <div class=chk_block_user><div class=chkbox>Status</div> <div class=chkbox_data><input type=text size=20 name=status$i id=status$i value=$fbase[2]></div></div>
                                   <div class=chk_block_user><div class=chkbox>E-mail</div> <div class=chkbox_data><input type=text size=20 name=email$i id=email$i value=$fbase[3]></div></div>
                                   <div class=chk_block_user><div class=chkbox>Registration date</div> <div class=chkbox_data><input type=text size=20 name=date$i id=date$i value=$date_m></div></div>
                                   <div class=chk_block_user><div class=chkbox>Last enter</div> <div class=chkbox_data><input type=text size=20 name=date_st$i id=date_st$i value='$date_st'></div></div>
                                 <div class=register>
                                 <div class=block>
                                  <div onclick='javascript:user_ch($i);' class=register_bottom_user onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Save </div>
                                 </div>
                                 <div class=block>
                                  <div onclick='javascript:user_ch_delete_admin($i);' class=register_bottom_user1 onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> X </div>
                                 </div>
                                 </div>
                            </div>
                                             
                                    
              </ul>
                           ";
          

                   $csh=1;
                }else{
                   echo "

                      <li class=active>
                        <div class=header_ef_name1>

                           <div class=header_efir_time2>&nbsp$i</div>
                           <div class=header_efir_track_user>$fbase[0]</div>
                           <div class=header_efir_name_user1>$status </div>
                           <div class=header_efir_name_user>$date_st</div>
               
                         </div>

                           <ul> 
                                <div class=header_users> 
                                   <div id=chk_block_main_img><div id=chk_block_img$i><div class=chkbox><img src=$sh_file width=140px ></div><div class=chkbox_data>
                                      <div onclick='javascript:change_avatar($i);' class=register_bottom_avatar onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Upload another photo </div>
                                      <div onclick='javascript:user_avatar_delete($i);' class=register_bottom_avatar1 onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Delete phoyo </div> 
                                      <input type=hidden id=inumer name=i value=$i>
                                      </div></div></div>
                                   <div class=chk_block_user><div class=chkbox>Name</div> <div class=chkbox_data><input type=text size=20 name=name$i id=name$i value=$fbase[0]></div></div>
                                   <div class=chk_block_user><div class=chkbox>Password</div> <div class=chkbox_data><input type=text size=20 name=psw$i id=psw$i value=$fbase[1]></div></div>
                                   <div class=chk_block_user><div class=chkbox>Status</div> <div class=chkbox_data><input type=text size=20 name=status$i id=status$i value=$fbase[2]></div></div>
                                   <div class=chk_block_user><div class=chkbox>E-mail</div> <div class=chkbox_data><input type=text size=20 name=email$i id=email$i value=$fbase[3]></div></div>
                                   <div class=chk_block_user><div class=chkbox>Registration date</div> <div class=chkbox_data><input type=text size=20 name=date$i id=date$i value=$date_m></div></div>
                                   <div class=chk_block_user><div class=chkbox>Last enter</div> <div class=chkbox_data><input type=text size=20 name=date_st$i id=date_st$i value='$date_st'></div></div>
                                 <div class=register>
                                 <div class=block>
                                  <div onclick='javascript:user_ch($i);' class=register_bottom_user onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Save </div>
                                 </div>
                                 <div class=block>
                                  <div onclick='javascript:user_ch_delete_admin($i);' class=register_bottom_user1 onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> X </div>
                                 </div>
                                 </div>
                            </div>
                                   
                                  
                                 

              </ul>
                        ";
                    $csh=0;}
                $i++;
                     
        }

echo"

        </li></ul> </form>

      </div>
    </div>
        
    </div>
                  <div class=users_bar>
                  <div class=header_ef_name_users_bar>
                    <div id='reg_response'></div>
                  </div>
                  </div>
"


?>