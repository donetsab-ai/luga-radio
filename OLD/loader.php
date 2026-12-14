<?

switch($_GET['page'])  {
	case '' : $page = '1'; break;
	case '#page1' : $page = '1'; break;
	case '#page2' : $page = '2'; break;
	case '#page2#mn0' : $page = '2'; break;
    case '#page2#mn1' : $page = '2'; break;
    case '#page2#mn3' : $page = '2'; break;
    case '#page2#mn4' : $page = '2'; break;
    case '#page2#mn5' : $page = '2'; break;
    case '#page2#mn6' : $page = '2'; break;
	case '#page3' : $page = '3'; break;
	case '#page4' : $page = '4'; break;
	case '#page5' : $page = '5'; break;
    case '#page6' : $page = '6'; break;
    case '#page7' : $page = '7'; break;
    case '#page8' : $page = '8'; break;
    case '#page9' : $page = '9'; break;
    case '#page10' : $page = '10'; break;
}

if ($page=="1" or $page==""){
	echo"<div class=loader>";
		include("main.php");
	echo"</div>";
}
if ($page=="2"){
	echo"<div class=loader>";
	    include("air.php");
	echo"</div>";
}
if ($page=="3"){
	echo"<div class=loader>";
        include("top40_sh.php");	
	echo"</div>";
}
if ($page=="4"){
	echo"<div class=loader1>";
		include("chat/index.php");
	echo"</div>";
}

if ($page=="5"){
	echo"<div class=loader>";
		include("podcast.php");
	echo"</div>";
}
if ($page=="6"){
	echo"<div class=loader>";
		include("about.php");
	echo"</div>";
}
if ($page=="7"){
	echo"<div class=loader>";
		include("register.php");
	echo"</div>";
}
if ($page=="8"){
	echo"<div class=loader>";
		include("admin.php");
	echo"</div>";
}
if ($page=="9"){
	echo"<div class=loader>";
		include("user.php");
	echo"</div>";
}
if ($page=="10"){
	echo"<div class=loader>";
		include("zakaz.php");
	echo"</div>";
}
?>