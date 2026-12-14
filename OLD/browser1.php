
<html xmlns="http://www.w3.org/1999/xhtml" lang="en" xml:lang="en">


</head>
<body>

<!-- copy to GitHub with a couple of changes -->
<section>

    <?php 

     $browser=htmlentities($_SERVER['HTTP_USER_AGENT']);
     $chk_browser=strstr($browser, "Opera Mini");
     if($chk_browser!=""){echo "<br> $res";}else{echo "standart";}

    ?>

    </table>

</section>

</body>
</html>