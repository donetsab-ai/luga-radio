<? 

   echo "Server time CY- ";


   date_default_timezone_set('Asia/Nicosia'); // Кипр
   header('Content-Type: text/plain; charset=utf-8');
   echo date('H:i:s ');

 ?>