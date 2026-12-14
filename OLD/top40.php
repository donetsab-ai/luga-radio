<?

$swidth=300;
include("config.php");

echo " <script type=text/javascript src=js/script.js></script>";

$file = $tracks_base;
$file_r = @file($file);
if(!$file_r){
  echo "base file error";
  exit;
}

$now = time();
$SECONDS_IN_MONTH = 2592000; // 30 дней

// (3) Вес даты: штраф за месяц
$PENALTY_PER_MONTH = 1;  // было 2, стало 4 (можно 3 если нужно мягче)

// Бонус за новизну (<= 2 месяцев)
$NEW_MONTHS_LIMIT = 2;
$NEW_BONUS = 3;

// Дедуп по названию: key => лучшая запись
$uniq = array();

// читаем базу: title|votes|unix|style
for($k=0; $k<count($file_r); $k++){
  $show = $file_r[$k];
  $f = explode("|", $show);
  if(count($f) < 4) continue;

  $title = trim($f[0]);
  $votes = (int)trim($f[1]);
  $ts    = (int)trim($f[2]);
  $style = trim($f[3]);

  if($title=="" || $ts<=0) continue;
  if($title=="Thumbs.db") continue;

  // months (простая логика)
  $age = $now - $ts;
  if($age < 0) $age = 0;
  $months = (int)floor($age / $SECONDS_IN_MONTH);

  // score по правилам
  $score = $votes - ($PENALTY_PER_MONTH * $months);

  $is_new = 0;
  if($months <= $NEW_MONTHS_LIMIT){
    $score = $score + $NEW_BONUS;
    $is_new = 1;
  }

  // (1) ВАЖНО: НЕ ОБРЕЗАЕМ отрицательные score
  // было: if($score < 0) $score = 0;

  // filename fallback: title + ".mp3" (в твоей базе имени файла нет)
  $filename = $title;
  $low = strtolower($filename);
  if(strpos($low, ".mp3") === false){
    $filename = $filename . ".mp3";
  }

  // (2) key для дедупа по названию (без regex)
  $key = strtolower(trim($title));
  while(strpos($key, "  ") !== false){
    $key = str_replace("  ", " ", $key);
  }

  $cand = array($score, $filename, $ts, $style, $title, $votes, $is_new);
  // индексы cand:
  // 0 score, 1 filename, 2 ts, 3 style, 4 title, 5 votes, 6 is_new

  if(!isset($uniq[$key])){
    $uniq[$key] = $cand;
  } else {
    // выбираем "лучший" дубль: score >, потом votes >, потом дата новее
    $cur = $uniq[$key];
    $better = 0;

    if($cand[0] > $cur[0]) $better = 1;
    else if($cand[0] == $cur[0] && $cand[5] > $cur[5]) $better = 1;
    else if($cand[0] == $cur[0] && $cand[5] == $cur[5] && $cand[2] > $cur[2]) $better = 1;

    if($better==1){
      $uniq[$key] = $cand;
    }
  }
}

// Собираем track_fin для сортировки через sort() как в оригинале
$track_fin = array();
$i1=0;

foreach($uniq as $u){
  // Чтобы sort() работал предсказуемо:
  // делаем ключ сортировки "score" в виде строки фиксированной длины
  // и поддерживаем отрицательные через SHIFT
  $SHIFT = 200000; // запас
  $score_shifted = (int)$u[0] + $SHIFT;

  // если вдруг ушло в минус (очень маловероятно) — зажмём
  if($score_shifted < 0) $score_shifted = 0;

  $score_str = (string)$score_shifted;
  $pad = "0000000000".$score_str;
  $score_key = substr($pad, strlen($pad)-10, 10);

  // строка: score_key|filename|ts|style|title|votes|is_new|real_score
  // real_score добавляем в конец чисто для отладки/возможной сортировки в будущем
  $track_fin[$i1] = $score_key."|".$u[1]."|".$u[2]."|".$u[3]."|".$u[4]."|".$u[5]."|".$u[6]."|".$u[0];
  $i1++;
}

sort($track_fin);
$track_fin = array_reverse($track_fin);

// ------------------- ВЫВОД (как в рабочем исходнике) -------------------
echo "<div class=header_air><div class=otstup></div> Top 40 best tracks: </div><br>";

$i=0;

echo "
  <div id=container>
   <div id=content2>
";

$gigi=0;
$csh=0;

foreach($track_fin as $fbase_sh){

  $fbase = explode("|", $fbase_sh);

  // индексы:
  // 0 score_key, 1 filename, 2 ts, 3 style, 4 title, 5 votes, 6 is_new, 7 real_score

  if($fbase[3]=="house"){ $link="http://lradio.in/mp3_lradio/main/base/house/".$fbase[1];}
  if($fbase[3]=="trance"){ $link="http://lradio.in/mp3_lradio/main/base/trance/".$fbase[1];}

  if($fbase[3]=="trance"){
    $FILENAME="http://lradio.in/mp3_lradio/main/base/trance/".$fbase[1];
    $link_cl="./mp3/count/clicks_download.php?uri=http://lradio.in/mp3_lradio/main/base/trance/".$fbase[1]."&uriq=./lradio.in/mp3_lradio/".$fbase[1]."&track=".$fbase[1]."&file=base.txt&folder=trance&vote=1";
    $vote_c1="./mp3/count/clicks.php?uri=http://lradio.in/mp3_lradio/main/base/trance/".$fbase[1]."&uriq=./lradio.in/mp3_lradio/".$fbase[1]."&track=".$fbase[1]."&file=base.txt&folder=trance";
    $img_ch="trance";
    $img_ch_fn="trance1";
    $vote_c1_plus=$vote_c1."&vote=1";
    $vote_c1_minus=$vote_c1."&vote=-1";
  }
  if($fbase[3]=="house"){
    $FILENAME="http://lradio.in/mp3_lradio/main/base/house/".$fbase[1];
    $link_cl="./mp3/count/clicks_download.php?uri=http://lradio.in/mp3_lradio/main/base/house/".$fbase[1]."&uriq=./lradio.in/mp3_lradio/".$fbase[1]."&track=".$fbase[1]."&file=base.txt&folder=house&vote=1";
    $vote_c1="./mp3/count/clicks.php?uri=http://lradio.in/mp3_lradio/main/base/house/".$fbase[1]."&uriq=./lradio.in/mp3_lradio/".$fbase[1]."&track=".$fbase[1]."&file=base.txt&folder=house";
    $img_ch="house";
    $img_ch_fn="house1";
    $vote_c1_plus=$vote_c1."&vote=1";
    $vote_c1_minus=$vote_c1."&vote=-1";
  }

  $new_track = ((int)$fbase[6] == 1) ? 1 : 0;

  // отображаем title
  $name_for_view = $fbase[4];
  if($name_for_view=="") $name_for_view = $fbase[1];

  $fbase_mp3 = explode(".mp3", $name_for_view);
  $playlista = substr($fbase_mp3[0], 0, $swidth);
  $playlista_sh = explode("-", $playlista);

  if(!isset($playlista_sh[1])) $playlista_sh[1] = "";
  if(!isset($playlista_sh[2])) $playlista_sh[2] = "";
  if(!isset($playlista_sh[3])) $playlista_sh[3] = "";

  if($i<=39){ $i++;

    if($csh==0){
      echo "<div class=setka>
               <div class=header_air2>
               <div class=header_img_house>";
      if($new_track==1){echo"<div class=num_main>&nbspnew</div>";}else{echo"<div class=num_main1></div>";}
      echo"  <div class=$img_ch><div class=otstup_s> </div>$img_ch</div>
              </div>

              <div class=header_efir_track><div class=otstup></div>$playlista_sh[0]</div>
              <div class=header_efir_name_m>$playlista_sh[1] $playlista_sh[2] $playlista_sh[3]</div>
              ";
      if($link_cl!=""){echo"<div class=header_img_down onclick=\"window.open('$link_cl', '_blank')\" style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><div class=vote_tr_ch_head1> </div><img width=30 align=right valign=middle height=30 src=./img/download2.png alt='Скачать трек'></div>";}
      else{echo"<div class=header_img_down></div>";}
      echo"<div id=vote_tr><div id=vote_res></div>
              <div class=vote_tr_ch_head1> </div>
              <div class=vote_tr_ch onclick='javascript:votep($i);' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><img width=15 align=right valign=middle height=15 src=./img/plus.png></div>
              <div class=vote_tr_ch onclick='javascript:votem($i);' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><img width=15 align=right valign=middle height=15 src=./img/minus.png></div>
              <input type=hidden id='vote_plus$i' name='vote_plus$i' value='$vote_c1_plus'>
              <input type=hidden id='vote_minus$i' name='vote_minus$i' value='$vote_c1_minus'>
              <input type=hidden id='track$i' name='track$i' value='$playlista_sh[0] - $playlista_sh[1] $playlista_sh[2] $playlista_sh[3]'>
             </div>
            </div>
           </div>";
      $csh=1;
    } else {
      echo "<div class=setka>
               <div class=header_air1>
               <div class=header_img_house>";
      if($new_track==1){echo"<div class=num_main>&nbspnew</div>";}else{echo"<div class=num_main1></div>";}
      echo"  <div class=$img_ch><div class=otstup_s> </div>$img_ch</div>
              </div>

              <div class=header_efir_track><div class=otstup></div>$playlista_sh[0]</div>
              <div class=header_efir_name_m>$playlista_sh[1] $playlista_sh[2] $playlista_sh[3]</div>
              ";
      if($link_cl!=""){echo"<div class=header_img_down onclick=\"window.open('$link_cl', '_blank')\" style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><div class=vote_tr_ch_head1> </div><img width=30 align=right valign=middle height=30 src=./img/download2.png alt='Download'></div>";}
      else{echo"<div class=header_img_down></div>";}
      echo"<div id=vote_tr><div id=vote_res></div>
              <div class=vote_tr_ch_head1> </div>
              <div class=vote_tr_ch onclick='javascript:votep($i);' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><img width=15 align=right valign=middle height=15 src=./img/plus.png></div>
              <div class=vote_tr_ch onclick='javascript:votem($i);' style=\"CURSOR: hand\" onmouseover=\"this.style.backgroundColor='#903e3b'\" onmouseout=\"this.style.backgroundColor='$COLOR_01'\"><img width=15 align=right valign=middle height=15 src=./img/minus.png></div>
              <input type=hidden id='vote_plus$i' name='vote_plus$i' value='$vote_c1_plus'>
              <input type=hidden id='vote_minus$i' name='vote_minus$i' value='$vote_c1_minus'>
              <input type=hidden id='track$i' name='track$i' value='$playlista_sh[0] - $playlista_sh[1] $playlista_sh[2] $playlista_sh[3]'>
             </div>
            </div>
           </div>";
      $csh=0;
    }

    $gigi++;
  } else { $i++; }
}

echo "
    </div>
    </div>
    <div class=airfill></br>
";

?>
