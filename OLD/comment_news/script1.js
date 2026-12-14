// <!--
function AddText(text) {
	document.chat_frame.chat.msg.value+=text;
	document.chat_frame.chat.msg.focus();
}
  var HAND = "onmouseover=this.style.cursor='hand'";
  var smiles = ["smiley", "wink", "cheesy", "grin", "angry", "sad", "shocked", "cool", "rolleyes", "tongue", "embarassed", "lipsrsealed", "undecided", "kiss", "cry"];
  var emb = [":)", ";)", ":cheesy:", ":grin:", ":angry:", ":(", ":o", ":cool:", "::)", ":tongue:", ":embarassed:", ":lipsrsealed:", ":-/", ":kiss:", ":cry:"];
  for (i=0;i<15;i++)  
  {
	  document.write("<img src='images/" + smiles[i] + ".gif' width='18' onclick='javascript:  AddText(\" " + emb[i] + "\");' " + HAND + " align='absbottom' alt='" + smiles[i] + "' >&nbsp");
  }
// -->