<?php

/*******************************************************************
* shoutcast.class.php
* Version: 0.1
* Author: Henrik Malmberg
* Copyright (C) 2002, Henrik Malmberg
* henrik@ih.nut
* http://yoda.ih.nu/
*
*******************************************************************
This program is free software; you can redistribute it and/or modify it
under the terms of the GNU General Public License as published by the
Free Software Foundation; either version 2 of the License, or (at your
option) any later version.

This program is distributed in the hope that it will be useful, but
WITHOUT ANY WARRANTY; without even the implied warranty of
MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the GNU
General Public License for more details.

You should have received a copy of the GNU General Public License along
with this program; if not, write to the Free Software Foundation, Inc.,
59 Temple Place - Suite 330, Boston, MA 02111-1307, USA.
*******************************************************************/

class ShoutCast192 {
	// Public
       	var $host;
	var $port;
	var $passwd;
	
	//Private
	var $_xml;
	var $_error;
	
	function openstats192() {
		$fp = fsockopen($this->host, $this->port, $errno, $errstr, 10);
		If (!$fp) {
			$this->_error = "$errstr ($errno)";
			return(0);
		} else {
		    fputs($fp, "GET /admin.cgi?pass=".$this->passwd."&mode=viewxml HTTP/1.0\r\n");
		    fputs($fp, "User-Agent: Mozilla\r\n\r\n");
		    while (!feof($fp)) {
     	   		$this->_xml .= fgets($fp, 512);
		    }
		    fclose($fp);

		    if (stristr($this->_xml, "HTTP/1.0 200 OK") == true) {
		    	// <-H> Thanks to Blaster for this fix.. trim();
    			$this->_xml = trim(substr($this->_xml, 42));
			} else {
				$this->_error = "Bad login";
				return(0);
			}

			$xmlparser = xml_parser_create();
			if (!xml_parse_into_struct($xmlparser, $this->_xml, $this->_values, $this->_indexes)) {
				$this->_error = "Unparsable XML";
				return(0);
			}
	
			xml_parser_free($xmlparser);

			return(1);
		}
	}
	
	function GetCurrentListenersCount192() {
		return($this->_values[$this->_indexes["CURRENTLISTENERS"][0]]["value"]);
	}

	function GetPeakListenersCount192() {
		return($this->_values[$this->_indexes["PEAKLISTENERS"][0]]["value"]);
	}

	function GetMaxListenersCount192() {
		return($this->_values[$this->_indexes["MAXLISTENERS"][0]]["value"]);
	}
	
		
	function GetStreamStatus192() {
		return($this->_values[$this->_indexes["STREAMSTATUS"][0]]["value"]);
	}

       	
	function GetCurrentSongTitle192() {
		return($this->_values[$this->_indexes["SONGTITLE"][0]]["value"]);
	}
	
	
	
}

?>
