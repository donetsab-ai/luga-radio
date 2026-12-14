<div id="content1"></div>  
 
    <script>  

      s_width=document.body.clientWidth;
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
    

        function show()  
        {  
            $.ajax({  

                type: "POST",  
                data: "id="+s_width,
                url: "./mp3/main/base_sh1.php?val=" + encodeURI(s_width), 

                cache: false,  
                success: function(html){  
                    $("#content1").html(html);  
                }  
            });  
        }  
      
        $(document).ready(function(){  
            show();  
            showq();
            setInterval('showq()',50000);  
        });  
    </script>  


