// <!--
  var _style = '<style>BODY { PADDING-RIGHT: 0px; PADDING-LEFT: 0px; background-position: top; PADDING-BOTTOM: 0px; MARGIN: 0px; PADDING-TOP: 0px; FONT-FAMILY: trebuchet ms, arial, helvetica, sans-serif; BACKGROUND-COLOR: #FFFFFF } .d2 { padding:0px;font:9px Gorgia,Verdana,Tahoma; } A:link { COLOR: #000CFF; TEXT-DECORATION: none } A:visited { COLOR: #66CCFF; TEXT-DECORATION: none } A:hover { COLOR: #FF0000;  TEXT-DECORATION: none }</style>\n';
  if ((parent.document.f1.time.value == "") && (parent.document.f1.time.value != document.f2.time.value)) parent.document.chat_msg.document.write(_style + document.f2.all_msg.value);
  else if ((parent.document.f1.time.value != "") && (parent.document.f1.time.value != document.f2.time.value)) parent.self.location.href=parent.document.location.href;
  parent.document.f1.time.value=document.f2.time.value;  
  parent.parent.ftop.document.f7.online.value = "OnLine : " + document.f2.online.value;
// -->