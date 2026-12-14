<?php

$ip = $_SERVER['SERVER_ADDR'];

if($ip=="192.168.1.3"){
$msg_file = "../data/mesage.db";
}else{
$msg_file = "../data/mesage.db";
}
 $msg_count = 70; // Количество записей выводимых в чате последние удаляются.
?>