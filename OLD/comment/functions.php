<?php
	function make_smiles($str) {
		global $emb, $smiles;
		for ($i=0;$i<15;$i++) $str = str_replace($emb[$i], "<img src=\"./images/".$smiles[$i].".gif\" width='15' height='15'>", $str);
		return $str;
	}
	function convertLinks($content)	{
		$content = preg_replace('/(http|ftp|news|https)(:\/\/)([^<> ])+/ie', "cropLink('\\0')", $content);
		$content = preg_replace('/([\w-?&;#~=\.\/]+\@(\[?)[a-zA-Z0-9\-\.]+\.([a-zA-Z]{2,4}|[0-9]{1,3})(\]?))/ie', "cropMail('\\1')", $content);
		return $content;
	}
	function cropLink($content, $len = "50") {
		if (strlen($content) > $len) {
			$len = ceil($len/2) - 2;
			return "<a target=_blank href=\"".$content."\">".substr($content, 0, $len)."...".substr($content, -$len)."</a>";
		}
		return "<a target=_blank href=\"".$content."\">".$content."</a>";
	}
	function cropMail($content, $len = "50") {
		if (strlen($content) > $len) {
			$len = ceil($len/2) - 2;
			return "<a href=\"mailto:".$content."\">".substr($content, 0, $len)."...".substr($content, -$len)."</a>";
		}
		return "<a href=\"mailto:".$content."\">".$content."</a>";
	} 
?>