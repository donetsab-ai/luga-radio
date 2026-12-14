// <!--
 function CheckMsg(chat_form)
 {
   	 if (chat_form.person.value == "Name") {alert('¬ведите ваш ник!'); return false; }
	 else if (chat_form.msg.value == "") { alert('—ообщение не должно быть пустым!'); return false; }
	 else return true;

	 
 }
// -->