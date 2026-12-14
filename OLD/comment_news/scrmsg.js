// <!--
 function CheckMsg(chat_form)
 {

    base = chat_form.base.value.split(',');
    logn = chat_form.login.value.split(',');

for (var key in base) { 
    var val = base [key];
  
         if (val == chat_form.person.value) {
               if (logn == "ok") { }
               if (logn != "ok") { alert('Данный ник уже используется, выбери другой'); return false; }
   }
} 
     

  	 if (chat_form.person.value == "Name") {alert('Выбранный ник не может быть пустым или Name'); return false; }
	 else if (chat_form.msg.value == "") { alert('Сообщение не должно быть пустым!'); return false; }else if (chat_form.person.value == "") {alert('Выбранный ник не может быть пустым или Name'); return false; }
	 else {    $(bsh_comments).load('../podcast.php'); return true;}
 }
// -->