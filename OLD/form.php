    <script type="text/javascript" src="../js/jquery00.js"></script>
    <script type="text/javascript" src="../js/jquery-u.js"></script>
	<script type="text/javascript" src="pic/js/jquery.imgareaselect.min.js"></script>
    <script type="text/javascript" src="pic/js/pic_sc.js"></script>

<? 
$i = $_GET['i'];

echo"
<form name='multiform' id='multiform' action='multi-form-submit.php' method='POST' enctype='multipart/form-data'>
    <input type=hidden name='upload' value='upload'/>
    <input type=hidden id='iuser' name='iuser' value=$i/>
	<input type='file' name='image' />
</form>";
?>

<div class=multi-post>
<input  type="button" id="multi-post" value="Upload another photo"></input>
</div>