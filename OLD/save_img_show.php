<?php

function resizeThumbnailImage($thumb_image_name, $image, $width, $height, $start_width, $start_height, $scale){
	$newImageWidth = ceil($width * $scale);
	$newImageHeight = ceil($height * $scale);
	$newImage = imagecreatetruecolor($newImageWidth,$newImageHeight);
	$source = imagecreatefromjpeg($image);
	imagecopyresampled($newImage,$source,0,0,$start_width,$start_height,$newImageWidth,$newImageHeight,$width,$height);
	imagejpeg($newImage,$thumb_image_name,90);
	imagejpeg($newImage,'upload_pic/temp.jpg',90);
  chmod('upload_pic/temp.jpg', 0777);
	chmod($thumb_image_name, 0777);
	return $thumb_image_name;
}

$del = $_GET['del'];
$iuser = $_GET['iu'];

$logn = "img/shows/".$iuser.".jpg";

if($del!=1){

$i=$iuser;
$x1 = $_GET['x1'];
$x2 = $_GET['x2'];
$y1 = $_GET['y1'];
$y2 = $_GET['y2'];
$w = $_GET['w'];
$h = $_GET['h'];
$iname_tmp = $_GET['iname_tmp'];
$s= "1:".$h/$w;

if (file_exists($logn)) {
		unlink($logn);
	}


$sfile = resizeThumbnailImage($logn, $iname_tmp, $w, $h, $x1, $y1, $s);

echo"  <div id=chk_block_show$i><div class=chkbox><img src='$logn' width=140px ></div><div class=chkbox_data>
                                      <div onclick='javascript:change_avatar_show($i);' class=register_bottom_avatar onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Upload another photo </div>
                                      <div onclick='javascript:show_avatar_delete($i);' class=register_bottom_avatar1 onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Delete photo </div> 
                                      <input type=hidden id=inumer name=i value=$i>
                                </div></div>";}else{
if (file_exists($logn)) {
		unlink($logn);
	}


echo"         <div id=chk_block_show$i><div class=chkbox><img src='img/shows/noshow2.jpg' width=140px ></div><div class=chkbox_data>
                                      <div onclick='javascript:change_avatar_show($i);' class=register_bottom_avatar onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Upload another photo </div>
                                      <div onclick='javascript:show_avatar_delete($i);' class=register_bottom_avatar1 onmouseover=\"this.style.backgroundColor='#b48163'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"> Delete photo </div> 
                                      <input type=hidden id=inumer name=i value=$i>
                                </div></div>";

}



?>