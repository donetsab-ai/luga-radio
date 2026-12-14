
                 <div id="time_sh_main"></div>

                         <script>
					function showq2()
					{
						$.ajax({
						url: "time_sh_main.php",
						cache: false,
						success: function(html){
							$("#time_sh_main").html(html);
							}
						});
					}
	
					$(document).ready(function(){
						showq2();
						setInterval('showq2()',5000);
					});
				</script>
