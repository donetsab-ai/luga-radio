<?

$hour = $_GET['hour'];
  setcookie('hour', $hour, time()+3600*1024);

   include("3/Naked1.php");
   $rt=rand(1,1000);
 echo " 
        <img src=chart/Naked1.png?".$rt." border=0>
      ";

?>