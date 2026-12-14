<?php 
 include("config.php");
 
if(isset($_GET['email']) && isset($_GET['psw'])){

$name = $_GET['email'];
$pass = $_GET['psw'];
$log = $_GET['log'];
$admin = "no";

   $base = file("$users_base");

   foreach($base as $base_sh){
  		$fbase = explode("|", $base_sh);
  		if($fbase[0]==$name){
           if($fbase[1]==$pass){$ok=1; if($fbase[2]=="1"){$admin="ok";}if($fbase[2]=="2"){$admin="dj";} }else{$ok=2;}
  		}
   }
   if($ok!=1 and $ok!=2){$ok=3;}
   


 if($log=="log" and $ok==1){
	   setcookie('name', $name, time()+3600*1024);
       setcookie('pass', $pass, time()+3600*1024);
       setcookie('admin', $admin, time()+3600*1024);

       $logn=$name;
  	}

 if($log=="unlog"){ 
 	   $name=$_COOKIE["name"];
 	   $pass=$_COOKIE["pass"];
	   setcookie('name', $name, time()-3600*1024);
       setcookie('pass', $pass, time()-3600*1024);
       setcookie('admin', $admin, time()-3600*1024);
       $ok=4;
 	}
setcookie('ok', $ok, time()+10);

}

echo"  <div id='comments_container'>";
                      
               $link="img/users/".$logn.".jpg";
                 if (file_exists($link)) {
                     $sh_file=$link;
                 }else{$sh_file="img/users/nophoto.png";}
                 if($logn!=""){echo "
        <li onclick='javascript:user_sh();'><a>
        <form  method='post'>
        <div id='login_response'></div>
                      
 <div class=login_box>
                         <p id='log_avatar'><img src=$sh_file width=60px ></p><p id='log_text'>$logn </p><br>";  
           if($admin=="ok"){echo"
                        <p id='log_text_status'>Admin</p>
                ";
              }
           if($admin=="dj"){echo"
                        <p id='log_text_status'>Pro</p>
                ";
              }     
            if($admin=="no"){echo"
                        <p id='log_text_status'>User</p>
                ";
              }                        
                    echo"         
                         <input name=emailLogin type=hidden  id=emailLogin value=unlog >
                         <input name=pswLogin type=hidden  id=pswLogin value=unlog>
                         <input type=hidden id=log name=log value=unlog></input> 
                      </div>

               </form>
            </a></li>";
          
           if($admin=="ok"){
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
                      <div class=login_box_out><b><font color=white size=2>Выход</font></b></div>
           </a></li>";}   
               
                if($logn==""){echo " 

                <div id='comments_container'> 
                <li><a>
                <form action='javascript:login1()' method='post'>
                <div id='login_response'></div>              
                      <div class=login_box_out>              
                        <input name=emailLogin type=text id=emailLogin size=18 ><br>
                        <input name=pswLogin type=password id=pswLogin size=18 ><br>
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
     echo" 
     </ul>
     </li>
  </div>";

  ?>