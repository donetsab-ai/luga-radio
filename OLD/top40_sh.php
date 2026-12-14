<div id="content15"></div>  
      
    <script>  

      s_width=document.body.clientWidth;

        function show()  
        {  
            $.ajax({  

                type: "POST",  
                data: "id="+s_width,
                url: "top40.php?val=" + encodeURI(s_width), 

                cache: false,  
                success: function(html){  
                    $("#content15").html(html);  
                }  
            });  
        }  
      
        $(document).ready(function(){  
            show();  
           
        });  
    </script>  


