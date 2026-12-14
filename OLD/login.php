  <script type="text/javascript" src="js/jquery.history.js"></script>
  <script type="text/javascript" src="script/menu.js"></script>
  <div id='comments_container'> 
             <?                 
               $logn = $_COOKIE["name"];
               $admin = $_COOKIE["admin"];
               $ok = $_COOKIE["ok"];
               $link="img/users/".$logn.".jpg";
                 if (file_exists($link)) {
                     $sh_file=$link;
                 }else{$sh_file="img/users/nophoto.png";}
                 if($logn!=""){echo "
        <li><a href='#page9' rel='ajax'>
        <form  method='post'>
        <div id='login_response'></div>
                      
                     <div class=login_box>
                         <p id='log_avatar'><img src=$sh_file width=60px ></p><p id='log_text'>$logn </p>            
                         <input name=emailLogin type=hidden  id=emailLogin value=unlog >
                         <input name=pswLogin type=hidden  id=pswLogin value=unlog>
                         <input type=hidden id=log name=log value=unlog></input> 
                      </div>

               </form>
            </a></li>";
          
           if($admin=="ok"){
              echo"<li onclick='javascript:admini();' ><a><div class=login_box_out><b><font color=white size=2>Controls</font></b></div></a></li>";
              }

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
           </a></li>";}   
               
                if($logn==""){echo " 

                <div id='comments_container'> 
                <li><a>
                <form action='javascript:login1()' method='post'>
                <div id='login_response'></div>              
                      <div class=login_box_out>              
                        <input name=emailLogin type=text id=emailLogin size=21 ><br>
                        <input name=pswLogin type=password id=pswLogin size=21 ><br>
                        <input type=hidden id=log name=log value=log /><br>
                        <input type=submit name=Submit value=Вход ><br>
                      ";    
                      if($ok==1){echo "You entered as $name";}
                      if($ok==2){echo "Wrong password";}
                      if($ok==3){echo "User not found";
                    }
        echo"  </div>          
        </form>
        </a></li> 
        <li onclick='javascript:regme();'><a href='#page7' rel='ajax'><div class=login_box_out><b><font color=white size=2>Registration</font></b></div></a></li>

                        ";    }   
      ?>


     </ul>
     </li>
  </div>