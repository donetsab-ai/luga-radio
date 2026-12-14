<?php

   $a = json_encode($_FILES);
   $b = $_POST['iu'];
   $ishow = $_POST['ishow'];

   echo $ishow;

   if ($_FILES!=""){$show=explode(":", json_encode($_FILES));
      $fname=explode('"', $show[2]);
      $ftemp=explode('"', $show[4]);
    }

    $_SESSION = strtotime(date('Y-m-d H:i:s')); //assign the timestamp to the session variable
//Constants
//You can alter these options
$upload_dir = "upload_pic"; 				// The directory for the images to be saved in
$upload_path = $upload_dir."/";				// The path to where the image will be saved
$large_image_prefix = "resize_"; 			// The prefix name to large image
$thumb_image_prefix = "thumbnail_";			// The prefix name to the thumb image
$large_image_name = $large_image_prefix.$_SESSION.".jpg";     // New name of the large image (append the timestamp to the filename)
$thumb_image_name = $thumb_image_prefix.$_SESSION.".jpg";     // New name of the thumbnail image (append the timestamp to the filename)
$user_image_name = "news.jpg"; 
$max_file = "2297152"; 						// Approx 2MB
$max_width = "300";							// Max width allowed for the large image
$thumb_width = "150";						// Width of thumbnail image
$thumb_height = "150";						// Height of thumbnail image

function cleanDir($dir) {
    $files = glob($dir."/*");
    $c = count($files);
    if (count($files) > 0) {
        foreach ($files as $file) {      
            if (file_exists($file)) {
            unlink($file);
            }   
        }
    }
}
	cleanDir($upload_dir);


//Image functions
//You do not need to alter these functions
function resizeImage($image,$width,$height,$scale) {
	$newImageWidth = ceil($width * $scale);
	$newImageHeight = ceil($height * $scale);
	$newImage = imagecreatetruecolor($newImageWidth,$newImageHeight);
	$source = imagecreatefromjpeg($image);
	imagecopyresampled($newImage,$source,0,0,0,0,$newImageWidth,$newImageHeight,$width,$height);
	imagejpeg($newImage,$image,90);
	chmod($image, 0777);
	return $image;
}
//You do not need to alter these functions
function resizeThumbnailImage($thumb_image_name, $image, $width, $height, $start_width, $start_height, $scale){
	$newImageWidth = ceil($width * $scale);
	$newImageHeight = ceil($height * $scale);
	$newImage = imagecreatetruecolor($newImageWidth,$newImageHeight);
	$source = imagecreatefromjpeg($image);
	imagecopyresampled($newImage,$source,0,0,$start_width,$start_height,$newImageWidth,$newImageHeight,$width,$height);
	imagejpeg($newImage,$thumb_image_name,90);
	chmod($thumb_image_name, 0777);
	return $thumb_image_name;
}
//You do not need to alter these functions
function getHeight($image) {
	$sizes = getimagesize($image);
	$height = $sizes[1];
	return $height;
}
//You do not need to alter these functions
function getWidth($image) {
	$sizes = getimagesize($image);
	$width = $sizes[0];
	return $width;
}

//Image Locations
$large_image_location = $upload_path.$large_image_name;
$large_image_location_user = $user_image_name;
$thumb_image_location = $upload_path.$thumb_image_name;

if (isset($_POST["upload"])) { 

	//Get the file information
	$userfile_name = $_FILES['image']['name'];
	$userfile_tmp = $_FILES['image']['tmp_name'];
	$userfile_size = $_FILES['image']['size'];
	$filename = basename($_FILES['image']['name']);
	$file_ext = substr($filename, strrpos($filename, '.') + 1);
	
	//Only process if the file is a JPG and below the allowed limit
	if((!empty($_FILES["image"])) && ($_FILES['image']['error'] == 0)) {
		if (($file_ext!="jpg") || ($userfile_size > $max_file)) { // UPDATED ERROR CHECK
			$error= "Uploaded image can't be more than 2 Mb";
			$error1=1;
		}
	}else{
		$error= "File not choosen or wrong format. please choose jpeg file";
		$error1=1;
	}
	//Everything is ok, so we can upload the image.

	if ($error1!=1){
    
		if (isset($_FILES['image']['name'])){

			move_uploaded_file($userfile_tmp, $large_image_location);
			chmod($large_image_location, 0777);
			
			$width = getWidth($large_image_location);
			$height = getHeight($large_image_location);
			//Scale the image if it is greater than the width set above

			if ($width > $max_width){
				$scale = $max_width/$width;
				$uploaded = resizeImage($large_image_location,$width,$height,$scale);
			}else{
				$scale = 1;
				$uploaded = resizeImage($large_image_location,$width,$height,$scale);			}
			//Delete the thumbnail file so the user can create a new one
		}
		//Refresh the page to show the new uploaded image
	}
}

//Create the upload directory with the right permissions if it doesn't exist


if(!is_dir($upload_dir)){
	mkdir($upload_dir, 0777);
	chmod($upload_dir, 0777);
}

//Check to see if any images with the same names already exist
if (file_exists($large_image_location)){
	if(file_exists($thumb_image_location)){
		$thumb_photo_exists = "<img src=\"".$upload_path.$thumb_image_name."\" alt=\"Apply\"/>";
	}else{
		$thumb_photo_exists = "";
	}
   	$large_photo_exists = "<img src=\"".$upload_path.$large_image_name."\" alt=\"Big photo\"/>";
} else {
   	$large_photo_exists = $large_image_name;
	$thumb_photo_exists = "";
}


if (isset($_POST["upload_thumbnail"]) && strlen($large_photo_exists)>0) {
	//Get the new coordinates to crop the image.

	//Reload the page again to view the thumbnail
	header("location:".$_SERVER["PHP_SELF"]);
	exit();
}


if ($_GET['a']=="delete" && strlen($_GET['t'])>0){
//get the file locations 
	$large_image_location = $upload_path.$large_image_prefix.$_GET['t'].".jpg";
	$thumb_image_location = $upload_path.$thumb_image_prefix.$_GET['t'].".jpg";
	if (file_exists($large_image_location)) {
		unlink($large_image_location);
	}
	if (file_exists($thumb_image_location)) {
		unlink($thumb_image_location);
	}
	header("location:".$_SERVER["PHP_SELF"]);
	exit(); 
}

//Only display the javacript if an image has been uploaded
if(strlen($large_photo_exists)>0 and $error1 != 1){

	$current_large_image_width = getWidth($large_image_location);
	$current_large_image_height = getHeight($large_image_location);?>

<script type="text/javascript">
function preview(img, selection) { 
	var scaleX = <?php echo $thumb_width;?> / selection.width; 
	var scaleY = <?php echo $thumb_height;?> / selection.height; 

	$('#thumbnail + div > img').css({ 
		width: Math.round(scaleX * <?php echo $current_large_image_width;?>) + 'px', 
		height: Math.round(scaleY * <?php echo $current_large_image_height;?>) + 'px',
		marginLeft: '-' + Math.round(scaleX * selection.x1) + 'px', 
		marginTop: '-' + Math.round(scaleY * selection.y1) + 'px' 
	});
	$('#x1').val(selection.x1);
	$('#y1').val(selection.y1);
	$('#x2').val(selection.x2);
	$('#y2').val(selection.y2);
	$('#w').val(selection.width);
	$('#h').val(selection.height);


} 
	$('#save_thumb').click(function() {
		var x1 = $('#x1').val();
		var y1 = $('#y1').val();
		var x2 = $('#x2').val();
		var y2 = $('#y2').val();
		var w = $('#w').val();
		var h = $('#h').val();
        var img_name = $('#img_name').val();

		if(x1=="" || y1=="" || x2=="" || y2=="" || w=="" || h==""){
            x1=0;
            y1=0;
            x2=150;
            y2=150;
            w=150;
            h=150;
            var img = encodeURI(document.getElementById('img_name').value);
            var iuser = encodeURI(document.getElementById('user_name').value);
            var ishow = encodeURI(document.getElementById('ishow').value);

            link = 'save_img_news.php?x1='+x1+'&x2='+x2+'&y1='+y1+'&y2='+y2+'&w='+w+'&h='+h+'&iname_tmp='+img+'&iu='+ishow+'';
            $('#multi-msg').load(link);
            $('div[class^=imgareaselect-]').hide();


            
		}else{
            var img = encodeURI(document.getElementById('img_name').value);
            var iuser = encodeURI(document.getElementById('user_name').value);
            var ishow = encodeURI(document.getElementById('ishow').value);

            link = 'save_img_news.php?x1='+x1+'&x2='+x2+'&y1='+y1+'&y2='+y2+'&w='+w+'&h='+h+'&iname_tmp='+img+'&iu='+ishow+'';
            $('#multi-msg').load(link);
            $('div[class^=imgareaselect-]').hide();

            
		}
		//grab the full url
		var hash = this.href;
		//remove the # value
		hash = hash.replace(/#/, '');

		//cancel the anchor tag behaviour
		return false; 
	});


		$('#thumbnail').imgAreaSelect({x1: 0,y1: 0,x2: 140,y2: 140, aspectRatio: '1:<?php echo $thumb_height/$thumb_width;?>', onSelectChange: preview });

</script>


<?php }?>

<?	
//Display error message if there are any
if(strlen($error)>0){
	echo "<div class=users_error>".$error."</div>";
}
if(strlen($large_photo_exists)>0 && strlen($thumb_photo_exists)>0){

	//Clear the time stamp session
}else{
         
		if(strlen($large_photo_exists)>0 and $error1 != 1){?>
		<div align="center">

			<img src="<?php echo $upload_path.$large_image_name;?>" style="float: left; margin-right: 0px;" id="thumbnail" alt="Create Thumbnail" />
			<div style="float:left; position:relative; overflow:hidden; width:<?php echo $thumb_width;?>px; height:<?php echo $thumb_height;?>px;">
				<img src="<?php echo $upload_path.$large_image_name;?>" style="position: relative; display:flex; " alt="Thumbnail Preview" />
			</div>
			<form name="upload_thumbnail" id="save_thumb" method="post">
				<input type="hidden" name="x1" value="" id="x1" />
				<input type="hidden" name="y1" value="" id="y1" />
				<input type="hidden" name="x2" value="" id="x2" />
				<input type="hidden" name="y2" value="" id="y2" />
				<input type="hidden" name="w" value="" id="w" />
				<input type="hidden" name="h" value="" id="h" />
				<? echo"<input type=hidden name=img_name id=img_name value='$upload_path$large_image_name'/>
                        <input type=hidden name='user_name' id='user_name' value='$b'>
                        <input type=hidden name='ishow' id='ishow' value='$ishow'>
				";?>
				<input type="submit" value="Save" style="color: #000000; display: block; height:50px; width: 150px;" />
	  	   </form>
	  	   <form name="upload_thumbnail" id="save_thumb" method="post">
	  	    <input type="hidden" name="cancel" value="" id="cancel" />
	  	    <input type="submit" value="Cancel" style="color: #000000; display: block; height:30px;width: 100px;" />
	  	   </form>
            
		</div>

	<?php 	} ?>


<?php } ?>
<?


?>

