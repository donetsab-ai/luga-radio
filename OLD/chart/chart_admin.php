<script type="text/javascript" src="jquery.js"></script>
         
        <div class=header_air>&nbsp Статистика: </div>
                 <div id="content_stat"></div>
              

                         <script>
					function show()
					{
						$.ajax({
						url: "chart/chartadmin.php",
						cache: false,
						success: function(html){
							$("#content_stat").html(html);
							}
						});
					}

										function showq()
					{
						$.ajax({
						url: "chart/chartadmin_m.php",
						cache: false,
						success: function(html){
							$("#content_stat1").html(html);
							}
						});
					}
	
	
					$(document).ready(function(){
						show();
						showq();
						setInterval('showq()',90000);
					});
				</script>



