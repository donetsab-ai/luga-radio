<?

include('Net/SFTP.php');

$sftp = new Net_SFTP('91.200.41.23');
if (!$sftp->login('radio-user', '14021983')) {
    exit('Login Failed');
}


//echo $sftp->size('192/logs/sc_serv.log');
//print_r($sftp->stat('192/logs/sc_serv.log'));
//print_r($sftp->lstat('192/logs/sc_serv.log'));

//echo $sftp->get('192/logs/sc_serv.log');

//print_r($sftp->nlist()); // == $sftp->nlist('.')
//print_r($sftp->rawlist()); // == $sftp->rawlist('.')


   $basename=$sftp->get('192/logs/sc_serv.log', $local_file = false, $offset = 0, $length = -1);
   $basename_1=$sftp->get('192/logs/sc_serv_1.log', $local_file = false, $offset = 0, $length = -1);
   //$basename_2=$sftp->get('192/logs/sc_serv_2.log', $local_file = true, $offset = 0, $length = -1);

   //$base=$sftp->get('192/logs/sc_serv.log', $local_file = false, $offset = 0, $length = -1);
   $i=0;

    
$file = '1.txt';

$year_chk = explode("-", $basename);
$pieces = explode($year_chk[0], $basename);



   $all=0;

//  echo $base;

function whois($ip) {
  if ($ip!="") {
    $sock = fsockopen ("whois.ripe.net",43,$errno,$errstr);
    if ($sock) {
       fputs ($sock, $ip."\r\n");
      while (!feof($sock)) {
        $str.=trim(fgets ($sock,128)." <br>");
      }
    }
    else {
          $str.="$errno($errstr)";
      return;
    }
    fclose ($sock);
  }
  return $str;
  }

////Start////
    $date_m=date("Y-m-d", time());
     $date=date("d.m.Y", time());

foreach($pieces as $base_sh){

   $found_ip = strripos($base_sh, "closed (");

   if ($found_ip!=""){
  
       $fdate = explode(" ", $base_sh);
        $fdate = $year_chk[0].$fdate[0];
       $fbase = explode("[DST", $base_sh);
       $fbase_gui_fn = explode("]", $fbase[1]);
       $fbase_gui = explode(":", $fbase_gui_fn[0]);
         $fbase_time = explode("closed (", $base_sh);
         $fbase_time_res = explode(" ", $fbase_time[1]);
          $fbase_time_res_int = +$fbase_time_res[0];

         $pos = strrpos($base_sh, "DST");

          $seconds_st = stripos($fbase_gui[1],"closed (");
          $seconds_st = $seconds_st + 8;
          $seconds_end = stripos($fbase_gui[1],"seconds)");
          $seconds_end = $seconds_end - 1;

            $histbase = substr($fbase_gui[1],$seconds_st,$seconds_end-$seconds_st);
              
          $player = explode("Agent: `", $fbase[1]);
          $player_sh = explode("', UID:", $player[1]);

      if ($fbase_time_res_int >=30){
        //echo $fdate;
        //echo $fbase_gui[0];
        //echo " : ";
        //echo $fbase_time_res[0];
        //echo " : ";
        //echo $player_sh[0];
        //echo "<BR>";

                $ip_base[$i]=$fbase_gui[0]."|".$player_sh[0]."|".$fdate."|".$fbase_time_res[0];
           //echo $ip_base[$i];
           //echo "<BR>";

                $i++;

      }

     }
  }
     

     $i=0;
     $i1=0;
     $found=0;
     //sort($ip_base);

      foreach($ip_base as $ip_base_sh){
          $fbase = explode("|", $ip_base_sh);
         if($fbase[0]==$fn){$found++; }else{
            $fbase[3]=$fbase[3]+$fn1;
            $ip_show[$i]=$fbase[0]."|".$fbase[1]."|".$fbase[2]."|".$fbase[3]."|".$found;
            $found=0;

                //echo $ip_show[$i];
                //echo "<BR>";

         }
         $fn=$fbase[0];
         $fn1=$fbase[3];
         $i++;
      } 
  



     echo "<div class=ip_main><div class=ip_chanel>Слушатели за $date</div></div><br>";
     echo "<div class=ip_main><div class=ip_chanel>Канал 192</div></div>";

    $i1=1;
      foreach($ip_show as $ip_base_sh){
        $fbase = explode("|", $ip_base_sh);
 

          //if($fbase[2]==$date_m){

               //echo $fbase[1];
               //echo "<BR>";

               $whois =  whois($fbase[0]);
               $need = "country:";
               $pos = strpos($whois,$need);
               $search = substr($whois,$pos,18);
               $excount = explode(":", $search);
               $country = trim($excount[1]);
               $search_city = explode("descr:", $whois);
               $city = substr($search_city[3],0,25);
                $city_a = explode("origin", $search_city[3]);
               $fbase[2] = substr($fbase[2],0,25);
         if($ch==0){
           echo "
              <div class=ip_main>
               <div class=ip_main_box>
                <div class=ip_num> $i1 </div>
                <div class=ip_ip> $fbase[0] </div>
                <div class=ip_country> $country </div>
                <div class=ip_city> $city_a[0]</div>
                <div class=ip_player> $fbase[3] </div>
              </div>
             </div>
           "; $ch=1;
          }
           else{
           echo "
              <div class=ip_main_color>
               <div class=ip_main_box>
                <div class=ip_num> $i1 </div>
                <div class=ip_ip> $fbase[0] </div>
                <div class=ip_country> $country </div>
                <div class=ip_city> $city_a[0]</div>
                <div class=ip_player> $fbase[3] </div>
              </div>
             </div>
           "; $ch=0;

           }



           $i1++;
           $all++;
           //}
      } 
      



  echo "<br>";

?>
