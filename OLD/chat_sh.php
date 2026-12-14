
                 <div id="chat_sh_main"></div>

                         <script>
					function showq1()
					{
						$.ajax({
						url: "chat_sh_main.php",
						cache: false,
						success: function(html){
							$("#chat_sh_main").html(html);
							}
						});
					}
	
					$(document).ready(function(){
						showq1();
						setInterval('showq1()',60000);
					});
				</script>
