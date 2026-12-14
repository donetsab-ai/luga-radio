<?

include("script/shoutcast_192.php");

$shoutcast192 = new ShoutCast192();
$shoutcast192->host = "192.168.1.3";
$shoutcast192->port = 8000;
$shoutcast192->passwd = "admin";


if ($shoutcast192->openstats192()) {
	// We got the XML, gogogo!..
	

}


?>