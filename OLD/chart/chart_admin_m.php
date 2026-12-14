
                 <div id="content_stat1"></div>

                         <script>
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
						showq();
						setInterval('show()',50000);
					});
				</script>



