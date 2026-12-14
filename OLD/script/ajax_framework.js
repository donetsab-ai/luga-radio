/* ------------------------ */
/*  XMLHTTPRequest Enable   */
/* ------------------------ */
function createObject() {
var request_type;
var browser = navigator.appName;
if(browser == "Microsoft Internet Explorer"){
request_type = new ActiveXObject("Microsoft.XMLHTTP");
}else{
request_type = new XMLHttpRequest();
}
return request_type;
}

var http = createObject();


/* ----------------------- */
/*      LOGIN              */
/* ----------------------- */
/* Переменная nocache содержит случайное число, добавляемое в запрос 
   для предотвращения кеширования браузером запроса */
var nocache = 0;

function login1() {
 // Отображаем соощение в области ID ajax_response
    // Проверяем, что все поля не пустые. Используем encodeURI() для кодирования недопустимых символов в запросе.
var email = encodeURI(document.getElementById('emailLogin').value);
var psw = encodeURI(document.getElementById('pswLogin').value);
var log = encodeURI(document.getElementById('log').value);
 // Получаем случайное число

link='feed.php?email='+email+'&psw='+psw+'&log='+log;

$('#comments_container').load(link);
}

function login_exit() {
    // Проверяем, что все поля не пустые. Используем encodeURI() для кодирования недопустимых символов в запросе.
var email = encodeURI(document.getElementById('emailLogin').value);
var psw = encodeURI(document.getElementById('pswLogin').value);
var log = encodeURI(document.getElementById('log').value);
 // Получаем случайное число

link='feed.php?email='+email+'&psw='+psw+'&log='+log;
$('#comments_container').load(link);
}

function admini() {
 // Отображаем соощение в области ID ajax_response
$('#content').load('admin.php');
}
function user_sh() {
 // Отображаем соощение в области ID ajax_response
$('#content').load('user.php');
}

function sh() {

var ishow = encodeURI(document.getElementById('ishow_m').value);

link = 'sh_show_pod.php?show='+ishow;
$('#content').load(link);
}
function sh1() {

var ishow = encodeURI(document.getElementById('ishow_m').value);

link = 'sh_news.php?show='+ishow;
$('#content').load(link);
}

function chat() {
 // Отображаем соощение в области ID ajax_response
$('#admin_container').load('admin_chat.php');
}
function make_zakaz() {
 // Отображаем соощение в области ID ajax_response
$('#content').load('zakaz.php');
}
function feed() {
 // Отображаем соощение в области ID ajax_response
$('#admin_container').load('admin_feed.php');
}
function cancel() {
 // Отображаем соощение в области ID ajax_response
    var hash = this.href;
    //remove the # value
    hash = hash.replace(/#/, '');

alert("cancel");
            $('div[class^=imgareaselect-]').hide();
            $('#comments_container').load('login.php');
            return false;

}
function feed_news() {
 // Отображаем соощение в области ID ajax_response
$('#admin_container').load('admin_feed_news.php');
}

function regme() {

$('#content').load('register.php');
}

function chart(sh_time) {

   link = 'graph.php?hour='+sh_time;

 $('#content_stat_graph').load(link);

}


function change_avatar(i,name) {
 // Отображаем соощение в области ID ajax_response
   block = '#chk_block_img'+i;
   link = 'pic.php?i='+i+'&iuser='+name;
   $(block).load(link);
}

function sh_zakaz_base(i) {
 // Отображаем соощение в области ID ajax_response

  link = 'zakaz_sh.php?num='+i;
   $(sh_zakaz).load(link);
}

function change_avatar_user(i,name) {
 // Отображаем соощение в области ID ajax_response
   block = '#chk_block_img'+i;
   link = 'pic.php?i='+i+'&iuser='+name;
   $(block).load(link);

}
function change_avatar_show(i) {

  sh='show_n'+i;

 var show= encodeURI(document.getElementById(sh).value);
 // Отображаем соощение в области ID ajax_response
   block = '#chk_block_show'+i;
   link = 'pic_show.php?i='+i+'&ishow='+show;
   $(block).load(link);
}

function change_avatar_news(i) {

  sh='show_n'+i;
  var show= encodeURI(document.getElementById(sh).value);

 // Отображаем соощение в области ID ajax_response
   block = '#chk_block_show'+i;
   link = 'pic_news.php?i='+i+'&ishow='+show;
   $(block).load(link);
}

function upload_photo() {
 // Отображаем соощение в области ID ajax_response
var upload = encodeURI(document.getElementsByName('image'));
$('#content').load('pic.php');
}
function main() {
 // Отображаем соощение в области ID ajax_response
$('#content').load('main.php');
}
function user() {
 // Отображаем соощение в области ID ajax_response
$('#content').load('user.php');
}
function news() {
 // Отображаем соощение в области ID ajax_response
$('#admin_container').load('admin_news.php');

}
function users() {
 // Отображаем соощение в области ID ajax_response

$('#admin_container').load('users.php');
}
function sh_show(show) {
 // Отображаем соощение в области ID ajax_response

var ishow = encodeURI(document.getElementById('ishow'+show).value);
var iday = encodeURI(document.getElementById('iday'+show).value);

link = 'sh_show.php?show='+ishow+'&iday='+iday;
$('#content').load(link);
}
function sh_news(news) {
 // Отображаем соощение в области ID ajax_response

var news = encodeURI(document.getElementById('news'+news).value);

link = 'sh_news.php?show='+news;
$('#content').load(link);
}
function sh_news_all() {
 // Отображаем соощение в области ID ajax_response
link = 'sh_news_all.php';
$('#content').load(link);
}
function sh_news_pod() {
 // Отображаем соощение в области ID ajax_response
link = 'podcast.php';
$('#content').load(link);
}
function sh_show_m(show) {
 // Отображаем соощение в области ID ajax_response

var ishow = encodeURI(document.getElementById('ishow_m'+show).value);
var iday = encodeURI(document.getElementById('iday_m'+show).value);

link = 'sh_show.php?show='+ishow+'&iday='+iday;
$('#content').load(link);
}
function sh_show_pod(show) {
 // Отображаем соощение в области ID ajax_response
var ishow = encodeURI(document.getElementById('ishow_m'+show).value);

link = 'sh_show_pod.php?show='+ishow;
$('#content').load(link);
}
function chat_in() {
$('#content').load('chat/index.php');
}
function shows() {
 // Отображаем соощение в области ID ajax_response

$('#admin_container').load('admin_shows.php');
}
function stat() {
 // Отображаем соощение в области ID ajax_response

$('#admin_container').load('stats.php');
}
function user_show() {
 // Отображаем соощение в области ID ajax_response

$('#admin_container').load('user_ch.php');
}
function stat_ip() {
 // Отображаем соощение в области ID ajax_response
$('#admin_container').load('stats_ip.php');
}
function stat_ip128() {
 // Отображаем соощение в области ID ajax_response
$('#admin_container').load('stats_ip128.php');
}
function podcast() {
 // Отображаем соощение в области ID ajax_response
$('#admin_container').load('../mp3_lradio/main/index.php');
}
function base() {
 // Отображаем соощение в области ID ajax_response
$('#admin_container').load('../mp3_lradio/main/base_files.php');
}
function shows_day(i) {
 // Отображаем соощение в области ID ajax_response
   link = 'shows_edit.php?day='+i;
  $('#admin_container1').load(link);
}
function save_show(i) {
  var show = encodeURI(document.getElementById('show_n'+i).value);
  var box = encodeURI(document.getElementById('box'+i).value);
  var box1 = encodeURI(document.getElementById('box1'+i).value);
  var box2 = encodeURI(document.getElementById('box2'+i).value);
  var box3 = encodeURI(document.getElementById('box3'+i).value);
  var day_sh = encodeURI(document.getElementById('day_sh').value); 
  var time = encodeURI(document.getElementById('time'+i).value); 
  var name_s = encodeURI(document.getElementById('show_n1'+i).value); 
  var text = encodeURI(document.getElementById('sh_text'+i).value); 

nocache = Math.random();
http.open('get', 'save_show.php?show='+show+'&box='+box+'&box1='+box1+'&box2='+box2+'&box3='+box3+'&day_sh='+day_sh+'&i='+i+'&time='+time+'&name_s='+name_s+'&text='+text);
http.onreadystatechange = RegReply;
http.send(null);
pause(1000);

  link = 'shows_edit.php?day='+day_sh;
  $('#admin_container1').load(link);
}
function save_news(i) {
  var news = encodeURI(document.getElementById('news_n'+i).value);
  var box = encodeURI(document.getElementById('box'+i).value);
  var text = encodeURI(document.getElementById('sh_text'+i).value);
  var text_short = encodeURI(document.getElementById('sh_text_short'+i).value);
  var date = encodeURI(document.getElementById('date'+i).value);  

  link = 'save_news.php?date='+date+'&news='+news+'&box='+box+'&text='+text+'&text_short='+text_short;
  $('#admin_container').load(link);
}

function delete_news(i) {
  var news = encodeURI(document.getElementById('news_n'+i).value);
  var box = encodeURI(document.getElementById('box'+i).value);
  var text = encodeURI(document.getElementById('sh_text'+i).value);
  var date = encodeURI(document.getElementById('date'+i).value);  

  link = 'save_news.php?date='+date+'&news='+news+'&box='+box+'&text='+text+'&del=del';
  $('#admin_container').load(link);
}

function search() {

  s_name = 'vname';
  var cookie = " " + document.cookie;
  var search = " " + s_name + "=";
  var setStr = null;
  var offset = 0;
  var end = 0;
  if (cookie.length > 0) {
    offset = cookie.indexOf(search);
    if (offset != -1) {
      offset += search.length;
      end = cookie.indexOf(";", offset)
      if (end == -1) {
        end = cookie.length;
      }
      setStr = unescape(cookie.substring(offset, end));
    }
  }

 if(setStr=="show"){ 
     element_id='block_id';
                //Если элемент с id-шником element_id существует
                if (document.getElementById(element_id)) { 
                    //Записываем ссылку на элемент в переменную obj
                    var obj = document.getElementById(element_id); 
                    //Если css-свойство display не block, то: 
                    if (obj.style.display != "block") { 
                        obj.style.display = "block"; //Показываем элемент
                    }
                    else obj.style.display = "none"; //Скрываем элемент
                }

     var date = new Date(0);
    document.cookie="vname=; path=/; expires="+date.toUTCString();
 }

  var search = encodeURI(document.getElementById('search_box').value);
  link = 'zakaz_form.php?search='+search+'&news=';
  $('#search_result').load(link);

}

function search_full(i) {

  s_name = 'vname';
  var cookie = " " + document.cookie;
  var search = " " + s_name + "=";
  var setStr = null;
  var offset = 0;
  var end = 0;
  if (cookie.length > 0) {
    offset = cookie.indexOf(search);
    if (offset != -1) {
      offset += search.length;
      end = cookie.indexOf(";", offset)
      if (end == -1) {
        end = cookie.length;
      }
      setStr = unescape(cookie.substring(offset, end));
    }
  }


 if(setStr=="show"){ 
     element_id='block_id';
      var obj = document.getElementById(element_id); 
       obj.style.display = "none"; //Показываем элемент
                 
var date = new Date(0);
document.cookie="vname=; path=/; expires="+date.toUTCString();

 }

  var search = encodeURI(document.getElementById('track'+i).value);
  link = 'zakaz_form.php?search='+search+'&news=';
  $('#search_result').load(link);

}

function search_tr(i) {

  s_name = 'vname';
  var cookie = " " + document.cookie;
  var search = " " + s_name + "=";
  var setStr = null;
  var offset = 0;
  var end = 0;
  if (cookie.length > 0) {
    offset = cookie.indexOf(search);
    if (offset != -1) {
      offset += search.length;
      end = cookie.indexOf(";", offset)
      if (end == -1) {
        end = cookie.length;
      }
      setStr = unescape(cookie.substring(offset, end));
    }
  }


     element_id='block_id';
      var obj = document.getElementById(element_id); 
       obj.style.display = "block"; //Показываем элемент
                 
                var date = new Date( new Date().getTime() + 60*1000 );
                document.cookie="vname=show; path=/; expires="+date.toUTCString();


   link = 'zakaz_tracks.php?search='+i+'&news=';
  $('#search_full').load(link);
}
function search_tr_block(i,i1) {
  link = 'zakaz_tracks.php?search='+i+'&block='+i1;
  $('#search_full').load(link);

}


function zakaz_tr(i) {

    var search = encodeURI(document.getElementById('zakaz_track'+i).value);
        var folder = encodeURI(document.getElementById('zakaz_track_folder'+i).value);

  link = 'zakaz_form.php?search='+search+'&search_time='+i+'&folder='+folder;
  $('#search_result').load(link);

}


function fin_zakaz() {

    var track = encodeURI(document.getElementById('fin_track').value);
    var folder = encodeURI(document.getElementById('fin_folder').value);
    var auth = encodeURI(document.getElementById('fin_auth').value);
    var time = encodeURI(document.getElementById('fin_time').value);
    var msg = encodeURI(document.getElementById('msg_box').value);
    var pos = encodeURI(document.getElementById('fin_pos').value);

  link = 'zakaz_saveresult.php?track='+track+'&auth='+auth+'&time='+time+'&msg='+msg+'&pos='+pos+'&folder='+folder;
  $('#search_result').load(link);

}

function showHide(element_id) {
                //Если элемент с id-шником element_id существует
                if (document.getElementById(element_id)) { 
                    //Записываем ссылку на элемент в переменную obj
                    var obj = document.getElementById(element_id); 
                    //Если css-свойство display не block, то: 
                    if (obj.style.display != "block") { 
                        obj.style.display = "block"; //Показываем элемент
                    }
                    else obj.style.display = "none"; //Скрываем элемент
                }
                //Если элемент с id-шником element_id не найден, то выводим сообщение
                else alert("Элемент с id: " + element_id + " не найден!"); 
                var date = new Date( new Date().getTime() + 60*1000 );
                document.cookie="vname=show; path=/; expires="+date.toUTCString();
 }   


function add_show(i) {
  var day_sh = encodeURI(document.getElementById('day_sh').value); 

nocache = Math.random();
http.open('get', 'save_show.php?&day='+i+'&add=add');
http.onreadystatechange = RegReply;
http.send(null);
pause(1000);

  link = 'shows_edit.php?day='+day_sh;
  $('#admin_container1').load(link);
}
function add_news() {

  link = 'save_news.php?add=add';
  $('#admin_container').load(link);
}

function delete_show(i) {
  var show = encodeURI(document.getElementById('show_n'+i).value);
  var box = encodeURI(document.getElementById('box'+i).value);
  var box1 = encodeURI(document.getElementById('box1'+i).value);
  var box2 = encodeURI(document.getElementById('box2'+i).value);
  var box3 = encodeURI(document.getElementById('box3'+i).value);
  var day_sh = encodeURI(document.getElementById('day_sh').value); 
  var time = encodeURI(document.getElementById('time'+i).value); 
  var name_s = encodeURI(document.getElementById('show_n1'+i).value); 

nocache = Math.random();
http.open('get', 'save_show.php?show='+show+'&box='+box+'&box1='+box1+'&box2='+box2+'&box3='+box3+'&day_sh='+day_sh+'&i='+i+'&time='+time+'&name_s='+name_s+'&del=del');
http.onreadystatechange = RegReply;
pause(1000);
http.send(null);

  link = 'shows_edit.php?day='+day_sh;
  $('#admin_container1').load(link);

}


function user_ch(i) {

 // Отображаем соощение в области ID ajax_response
  document.getElementById('reg_response').innerHTML = "Загрузка..."
    // Проверяем, что все поля не пустые. Используем encodeURI() для кодирования недопустимых символов в запросе.
var name = encodeURI(document.getElementById('name'+i).value);
var psw = encodeURI(document.getElementById('psw'+i).value);
var status = encodeURI(document.getElementById('status'+i).value);
var email = encodeURI(document.getElementById('email'+i).value);
var date = encodeURI(document.getElementById('date'+i).value);
var date_st = encodeURI(document.getElementById('date_st'+i).value);

 // Получаем случайное число
nocache = Math.random();
http.open('get', 'reg.php?change=ok&name='+name+'&psw='+psw+'&email='+email+'&status='+status+'&date='+date+'&date_st='+date_st+'&nocache = '+nocache+'&log=');
http.onreadystatechange = RegReply;
http.send(null);

}
function chat_save(i) {
            var body = encodeURI(document.getElementById('chat_body'+i).value);
            link = 'save_chat.php?line='+i+'&body='+body+'&status=';
            block = '#result_chat'+i;
            $(block).load(link);
             
}
function feed_save(i) {
            var body = encodeURI(document.getElementById('feed_body'+i).value);
            link = 'save_feed.php?line='+i+'&body='+body+'&status=';

            alert (body);
            block = '#result_chat'+i;
            $(block).load(link);
             
}
function feed_news_save(i) {
            var body = encodeURI(document.getElementById('feed_body'+i).value);
            link = 'save_feed_news.php?line='+i+'&body='+body+'&status=';

            alert (body);
            block = '#result_chat'+i;
            $(block).load(link);
             
}
function chat_line_delete(i) {
            var body = encodeURI(document.getElementById('chat_body'+i).value);
            link = 'save_chat.php?line='+i+'&body='+body+'&status=del';
            block = '#result_chat'+i;
            $(block).load(link);
             
}
function feed_line_delete(i) {
            var body = encodeURI(document.getElementById('feed_body'+i).value);
            link = 'save_feed.php?line='+i+'&body='+body+'&status=del';
            block = '#result_chat'+i;
            $(block).load(link);
             
}
function feed_news_line_delete(i) {
            var body = encodeURI(document.getElementById('feed_body'+i).value);
            link = 'save_feed_news.php?line='+i+'&body='+body+'&status=del';
            block = '#result_chat'+i;
            $(block).load(link);
             
}
function user_avatar_delete(i) {
            var name = encodeURI(document.getElementById('name'+i).value);
            link = 'save_img.php?del=1&name='+name+'&iuser='+i;
            block = '#chk_block_img'+i;
            $(block).load(link);
           
}
function show_avatar_delete(i) {

  sh='show_n'+i;

 var show= encodeURI(document.getElementById(sh).value);

            link = 'save_img_show.php?del=1&iu='+show;
            block = '#chk_block_show'+i;
            $(block).load(link);
             
}

function votep(i) {
  sh='vote_plus'+i;
   var vote = encodeURI(document.getElementById('vote_plus'+i).value);
      var track = encodeURI(document.getElementById('track'+i).value);
    block = '#vote_res';
    res1="Спасибо."
    res='Ты прогосовал за трек '+track+res1;
    res = res.replace(/%20/g, " ");
     $(block).load(vote);
   alert(res);
}

function votem(i) {
  sh='vote_plus'+i;
   var vote = encodeURI(document.getElementById('vote_minus'+i).value);
      var track = encodeURI(document.getElementById('track'+i).value);
    block = '#vote_res';
    res1="Спасибо."
    res='Ты прогосовал против '+track+res1;
    res = res.replace(/%20/g, " ");
     $(block).load(vote);
   alert(res);
}

function user_ch_delete(i) {
 // Отображаем соощение в области ID ajax_response
  document.getElementById('reg_response').innerHTML = "Загрузка..."
    // Проверяем, что все поля не пустые. Используем encodeURI() для кодирования недопустимых символов в запросе.
var name = encodeURI(document.getElementById('name'+i).value);
var psw = encodeURI(document.getElementById('psw'+i).value);
var status = encodeURI(document.getElementById('status'+i).value);
var email = encodeURI(document.getElementById('email'+i).value);
var date = encodeURI(document.getElementById('date'+i).value);
var date_st = encodeURI(document.getElementById('date_st'+i).value);

 // Получаем случайное число
nocache = Math.random();
http.open('get', 'reg.php?change=delete&name='+name+'&psw='+psw+'&email='+email+'&status='+status+'&date='+date+'&date_st='+date_st+'&nocache = '+nocache+'&log=');
http.onreadystatechange = RegReply;
http.send(null);

http.onreadystatechange = login_exit;

}

function user_ch_delete_admin(i) {
 // Отображаем соощение в области ID ajax_response
  document.getElementById('reg_response').innerHTML = "Загрузка..."
    // Проверяем, что все поля не пустые. Используем encodeURI() для кодирования недопустимых символов в запросе.
var name = encodeURI(document.getElementById('name'+i).value);
var psw = encodeURI(document.getElementById('psw'+i).value);
var status = encodeURI(document.getElementById('status'+i).value);
var email = encodeURI(document.getElementById('email'+i).value);
var date = encodeURI(document.getElementById('date'+i).value);
var date_st = encodeURI(document.getElementById('date_st'+i).value);

 // Получаем случайное число
nocache = Math.random();
http.open('get', 'reg.php?change=delete&name='+name+'&psw='+psw+'&email='+email+'&status='+status+'&date='+date+'&date_st='+date_st+'&nocache = '+nocache+'&log=');
http.onreadystatechange = RegReply1(i);
http.send(null);

}
function register() {

 // Отображаем соощение в области ID ajax_response
  document.getElementById('reg_response').innerHTML = "Загрузка..."
    // Проверяем, что все поля не пустые. Используем encodeURI() для кодирования недопустимых символов в запросе.
var email = encodeURI(document.getElementById('name').value);
var psw = encodeURI(document.getElementById('psw').value);
var log = encodeURI(document.getElementById('loged').value);

 // Получаем случайное число
nocache = Math.random();
 // Pass the login variables like URL variable
http.open('get', 'reg.php?email='+email+'&psw='+psw+'&nocache = '+nocache+'&log='+log);
http.onreadystatechange = RegReply;
http.send(null);

}

function RegReply() {
if(http.readyState == 4){ 
var response = http.responseText;
 if(response == '0'){
// if login fails
  document.getElementById('reg_response').innerHTML = 'Login failed! Verify user and password';
// else if login is ok show a message: "".
  } else {
document.getElementById('reg_response').innerHTML = ''+response;

  }
}
  

 }

function RegReply1(i) {
if(http.readyState == 4){ 
var response = http.responseText;
 if(response == '0'){
// if login fails
  document.getElementById('reg_response').innerHTML = 'Login failed! Verify user and password';
// else if login is ok show a message: "".
  } else {
document.getElementById('reg_response').innerHTML = ''+response;

  }
}
   

 }

 function pause(ms)
{
var date = new Date();
var curDate = null;
do { curDate = new Date(); }
while(curDate-date < ms);
}

function loginReply() {
if(http.readyState == 4){ 
var response = http.responseText;
 if(response == '0'){
// if login fails
  document.getElementById('login_response').innerHTML = 'Login failed! Verify user and password';
// else if login is ok show a message: "".
  } else {
document.getElementById('login_response').innerHTML = ''+response;
  }
}

$('#comments_container').load('login.php');


 }