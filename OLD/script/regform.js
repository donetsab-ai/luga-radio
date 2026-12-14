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
function register() {
 // Отображаем соощение в области ID ajax_response
 document.getElementById('reg_response').innerHTML = "Loading..."
    // Проверяем, что все поля не пустые. Используем encodeURI() для кодирования недопустимых символов в запросе.

 // Получаем случайное число
nocache = Math.random();
 // Pass the login variables like URL variable
http.open('get', 'reg.php');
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
$('#reg_container').load('register.php');
   return false;

 }