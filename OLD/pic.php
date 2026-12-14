<div id='refresh_form'>
	<script type="text/javascript" src="pic/js/jquery.imgareaselect.min.js"></script>
    <script type="text/javascript" src="pic/js/pic_sc.js"></script>
<? 
$i = $_GET['i'];

echo"
<form name='multiform' id='multiform' action='multi-form-submit.php' method='POST' enctype='multipart/form-data'>
    <input type=hidden name='upload' value='upload'>
    <input type=hidden id='iu' name='iu' value=$i>
	<input type='file' name='image'>
</form>";
?>

<div class=multi-post>
<input  type="button" id="multi-post" value="Upload"></input>
</div>
</div>

<div id="multi-msg" style="display:block; width:300;"></div>
<div id='save_img' style="display:block; width:300;"></div>
