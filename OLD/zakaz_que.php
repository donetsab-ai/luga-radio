
                 <div id="sh_zakaz"></div>

                         <script>
					function showq4()
					{
						$.ajax({
						url: "zakaz_sh.php",
						cache: false,
						success: function(html){
							$("#sh_zakaz").html(html);
							}
						});
					}
	
					$(document).ready(function(){
						showq4();
						setInterval('showq4()',120000);
					});
				</script>
