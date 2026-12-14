<?php 

 include("config.php");

$name = $_GET['email'];
$pass = $_GET['psw'];
$log = $_GET['log'];
$change = $_GET['change'];

  $base = file("$users_base");

if($name==""){$ok1=1;}
if($pass==""){$ok2=1;}
if($log==""){$ok3=1;}

if($change!="ok" and $change!="delete"){
   foreach($base as $base_sh){
  		$fbase = explode("|", $base_sh);
  		if($fbase[0]==$name){
          $ok=1;
  		}
   }

 if($ok==1){ echo "This user already in the system, choose another <br>"; }
 if($ok1==1){ echo "Fillup Name <br>"; }
 if($ok2==1){ echo "Fillup Password <br>"; }
 if($ok3==1){ echo "Fillup Email <br>"; }

if($ok!=1 and $ok1!=1 and $ok2!=1 and $ok3!=1){

    $ok=1;
	echo "Registration sucsessful <br>
	      Now enter login an password in Users section";
	   $d = time() ;  
       $wr=$name."|".$pass."|0|".$log."|".$d."|".$d."|\n";
	   $fp = fopen($users_base, "a" );
	   fputs( $fp, $wr );

	    foreach($base as $base_sh){
  		  $fbase = explode("|", $base_sh);
  		  if($fbase[0]==$name){
          $ok=1;
  		}
   }       
     
}}

if($change=="ok"){
   $name = $_GET['name'];
   $pass = $_GET['psw'];
   $status = $_GET['status'];
   $email = $_GET['email'];
    $fp = fopen($users_base, "w" );

     foreach($base as $base_sh){
      $fbase = explode("|", $base_sh);
        if($fbase[0]==$name){
          $wr=$name."|".$pass."|".$status."|".$email."|".$fbase[4]."|".$fbase[5]."|\n";
          fputs( $fp, $wr );
      }else{

        $wr=$fbase[0]."|".$fbase[1]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4]."|".$fbase[5]."|\n";
        fputs( $fp, $wr );
      }
     }

   echo "Сохранено";
}
if($change=="delete"){
    $name = $_GET['name'];
    $fp = fopen($users_base, "w" );

     foreach($base as $base_sh){
      $fbase = explode("|", $base_sh);
        if($fbase[0]==$name){
      }else{
        $wr=$fbase[0]."|".$fbase[1]."|".$fbase[2]."|".$fbase[3]."|".$fbase[4]."|".$fbase[5]."|\n";
        fputs( $fp, $wr );
      }
     }

  $admin=$_COOKIE["admin"];

   if($admin!="ok"){
     $name=$_COOKIE["name"];
     $pass=$_COOKIE["pass"];
     $admin=0;
     $ok=0;
     setcookie('name', $name, time()-3600*1024);
     setcookie('pass', $pass, time()-3600*1024);
     setcookie('admin', $admin, time()-3600*1024);
     setcookie('ok', $ok, time()-3600*1024); 
    }
   echo "User was deleted";
}

?>