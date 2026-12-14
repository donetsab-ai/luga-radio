<script src="script/ajax_framework.js" language="javascript"></script>


<?

   $logn = $_COOKIE["admin"];
  if($logn=="ok"){
 include("config.php");

        echo "<div class=header_air>Admin page: </div><br>";

       echo "
<div class=admin_main>
<div class=admin_menu>

<ul id=nav2>
     <li>
        <a title='Base''>Base</a>
        <ul>
            <li onclick='javascript:users();'><a>User</a></li>
            <li onclick='javascript:news();'><a>News</a></li>
            <li onclick='javascript:shows();'><a>Air schedule</a></li>
            <li onclick='javascript:chat();'><a>Chat</a></li>
            <li onclick='javascript:feed();'><a>Comments</a></li>
            <li onclick='javascript:feed_news();'><a>New Comments</a></li>
        </ul>
    </li>
     <li><a title='Uploads''>Uploads</a>
        <ul>
            <li onclick='javascript:podcast();'><a>Update Podcasts</a></li>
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
 <div id='admin_container'></div>
         ";

 
}else{ echo "Only Admin has access to this page";}

?>


