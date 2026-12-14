 // <!--
 function CheckMsg(chat_form)
 {

    base = chat_form.base.value.split(',');
    logn = chat_form.login.value.split(',');

for (var key in base) {
    var val = base[key];

         if (val == chat_form.person.value) {
               if (logn == "ok") { }
               if (logn != "ok") {
                   alert('This nickname is already in use. Please choose another one.');
                   return false;
               }
   }
}

     if (chat_form.person.value == "Name") {
         alert('Your nickname cannot be empty or set to Name.');
         return false;
     }
     else if (chat_form.msg.value == "") {
         alert('Message cannot be empty!');
         return false;
     }
     else if (chat_form.person.value == "") {
         alert('Your nickname cannot be empty or set to Name.');
         return false;
     }
     else {
         parent.parent.frames[0].location.reload();
         return true;
     }

 }
 // -->