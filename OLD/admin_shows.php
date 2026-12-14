<?

 $logn = $_COOKIE["admin"];
 if($logn=="ok"){

     echo "<div class=header_air>&nbspAir Schedule</div>";

       echo "

<div class=admin_menu1>
<ul id=nav3>
      <li>
        <a title='Меню''>День недели</a>
        <ul>
            <li onclick='javascript:shows_day(1);'><a>Monday</a></li>
            <li onclick='javascript:shows_day(2);'><a>Tuesday</a></li>
            <li onclick='javascript:shows_day(3);'><a>Wednesday</a></li>
            <li onclick='javascript:shows_day(4);'><a>Thursday</a></li>
            <li onclick='javascript:shows_day(5);'><a>Friday</a></li>
            <li onclick='javascript:shows_day(6);'><a>Saturday</a></li>
            <li onclick='javascript:shows_day(7);'><a>Sunday</a></li>

        </ul>
    </li>

</ul>
</div>


 <div id='admin_response'></div>
 <div id='admin_container1'>";

      include("shows_edit.php");
  

 echo "</div>
        ";


 
}else{ echo "Only Admin has access to this page";}

?>

