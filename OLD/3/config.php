<?

// -----------------------------------------------
// Star Network Shoutcast Log Parser v 1.6
// (c) Star Network
// office@starnetwork.ro
// http://www.starnetwork.ro
// -----------------------------------------------

$cache=1;							// Cache expiration. ( in seconds )( default: 3600 seconds - 1 hour )
								// After this amount of time is passed it will generate again the statistics. 


$getmethod="local";						// How to get the shoutcast log file ( Options: `local` and `remote` )

//     If getmethod local:
        $logfile="192.log";				// Absolute path to sc_serv.log ( ex: /opt/shoutcast/sc_serv.log )

//     If getmethod remote:
        $remote_ip="192.168.1.3";				// Remote ip where shoutcast radio is running
        $remote_port="8000";				// Remote port - ussualy 8000
        $remote_pass="lugaradio";				// Web admin password for shoutcast


$parsedfile="parsed.log";					// If you want to change the name of the cache file you can change it here.

$graph_color_ui="ED6B00";					// Graph color for Unique Ips - The Lines color ( HEX value )
$graph_color_cd="ED6B00";					// Graph color for Connects - The Lines color ( HEX value )
$graph_color_tt="ED6B00";					// Graph color for Total time served - The Lines color ( HEX value )
$graph_color_ts="ED6B00";					// Graph color for Total trafic made - The Lines color ( HEX value )
$graph_color_av="ED6B00";					// Graph color for Average time for listeners - The Lines color ( HEX value )

$graph_ls_color_ui="37BF28";				// Unique Ips line color in Last 7 days activity graph ( HEX value )
$graph_ls_color_cd="37B2BF";				// Connects line color in Last 7 days activity graph ( HEX value )
$graph_ls_color_av="D75F7F";				// Average time line color in Last 7 days activity graph ( HEX value )


$show_ls="yes";						// Last 7 days activity - Show the graph or not ( yes / no )
$show_ui="yes";						// Unique Ips - Show the graph or not ( yes / no )
$show_cd="yes";						// Connects - Show the graph or not ( yes / no )
$show_tt="yes";						// Total time served - Show the graph or not ( yes / no )
$show_ts="yes";						// Total trafic made - Show the graph or not ( yes / no )
$show_av="yes";						// Average time for listeners - Show the graph or not ( yes / no )
$show_oi="yes";						// Overall info - Show the text info or not ( yes / no )

$text_ls="Last 7 days activity";				// Last 7 days activity - Text at start of graph
$text_ui="Unique listeners/day";				// Unique Ips - Text at start of graph
$text_cd="Connects/day";					// Connects - Text at start of graph
$text_tt="Total time served (in minutes)";		// Total time served- Text at start of graph
$text_ts="Total trafic made (in MB)";			// Total trafic made - Text at start of graph
$text_av="Average time per listener (in minutes)";	// Average time for listeners - Text at start of graph
?>