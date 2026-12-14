<script src="script/validate.js"></script> 

<style type="text/css">
/*
Validate.js требует, чтобы были определены стили класса "invalid"
для отображения полей с некорректными данными, давая тем самым
пользователю отличать их визуально.
Для полей с корректными данными можно также определить необязательные стили.
*/
input.invalid { background: orange } /* Красноватый фон для полей с ошибками */
input.valid { background: #afa } /* Зеленовытый фон для полей, заполненных правильно */
</style>
<?

 include("config.php");

   $basename="".$users_base;

   $base = file("$basename");
   $i=0;
   $i1=0;
   foreach($base as $base_sh){
  		$fbase1 = explode("|", $base_sh);
              $fbase[$i]=$fbase1[0];
  	$i++;
   }

        echo "<div class=header_air>&nbsp Registration: </div><br>

           <div id='reg_response'></div>
           <div class=register>
           
           <form method='post'>
        ";
   echo "<p class=inputname>Name</p><p class=input><input type=text name=name id=name pattern='\w+\s*' usersbase='";
    		
    	 for ($i1 = 0; $i1 < $i; $i1++){
  		   echo "$fbase[$i1],";
		 } 	  echo "' ";
         echo"
              size=20></p><br>   
             <p class=inputname>Password</p><p class=input><input type=text name=psw id=psw size=20 pattern='\w+\s*' ></p> <br>
             <p class=inputname>Email</p><p class=input><input type=text name=loged id=loged size=20 pattern='^\s*\w+@\w+\.\w+\s*'></p><br>
            </form> 
             <div class=block>
             <div onclick='javascript:register();' class=register_bottom onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Register </div>
             </div>
           </div>

           </div>
	  ";

?>
