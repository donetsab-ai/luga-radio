<head>
<title>
LUGA RADIO // DANCE RADIOSTATION //
</title>

<meta http-equiv="Content-Type" content="text/html; charset=windows-1251">
<meta name="Description" content="Луганское транс радио, вещающее в Лугаске для Луганска, всегда онлайн, вещание он-лайн" />
<meta name="Description" content="Луганск, радио, электро, транс, луганское, интернет, радио, онлайн, он-лайн, радио, вещание, программа, радио, вещание, сеть, радиовещание" />

<script type="text/javascript" src="../js/jquery.js"></script>
<link rel="stylesheet" type="text/css" href="../css/mobile_chart.css" />

<body bgcolor=darkred CELLPADDING=0 BORDER=0 TOPMARGIN=0 LEFTMARGIN=0 leftMargin=0 topMargin=0 text="Black" link="red" vlink="red">

                 
                       <div id="content"></div>

                         <script>
					function show()
					{
						$.ajax({
						url: "../chart/chartme.php",
						cache: false,
						success: function(html){
							$("#content").html(html);
							}
						});
					}
	
					$(document).ready(function(){
						show();
						setInterval('show()',300000);
					});
				</script>



       
</body>

</html>