<?php
// View cover finder logs - old PHP compatible
$documentRoot = isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') : '';
$logFile = $documentRoot . '/data/cover_finder_log.txt';

?><!DOCTYPE html>
<html>
<head>
    <title>Cover Finder Logs</title>
    <style>
        body { font-family: monospace; margin: 20px; background: #fff; }
        .container { max-width: 1200px; }
        h1 { color: #333; }
        .info { background: #e8f4f8; padding: 10px; margin: 10px 0; border-left: 4px solid #0288d1; }
        .log { background: #f5f5f5; padding: 15px; border: 1px solid #ddd; border-radius: 4px; white-space: pre-wrap; word-wrap: break-word; max-height: 600px; overflow-y: auto; line-height: 1.4; }
        .error { color: #d32f2f; }
        .warning { color: #f57c00; }
        .success { color: #388e3c; }
        .info-text { color: #1976d2; }
        .buttons { margin: 15px 0; }
        button { padding: 10px 20px; margin-right: 10px; cursor: pointer; }
        .refresh { background: #0288d1; color: white; border: none; border-radius: 4px; }
        .refresh:hover { background: #0277bd; }
    </style>
</head>
<body>
<div class="container">
<h1>Cover Finder Logs</h1>

<div class="info">
<strong>Log File:</strong> <?php echo htmlspecialchars($logFile); ?><br>
<?php 
if (file_exists($logFile)) {
    $size = filesize($logFile);
    $modified = filemtime($logFile);
    echo '<strong>Size:</strong> ' . $size . ' bytes<br>';
    echo '<strong>Last Modified:</strong> ' . date('Y-m-d H:i:s', $modified) . '<br>';
    echo '<strong>Readable:</strong> <span class="success">YES</span>';
} else {
    echo '<span class="error">File does not exist yet</span>';
}
?>
</div>

<div class="buttons">
    <button class="refresh" onclick="location.reload()">Refresh</button>
</div>

<?php
if (file_exists($logFile)) {
    $lines = file($logFile, FILE_IGNORE_NEW_LINES);
    if (is_array($lines) && count($lines) > 0) {
        echo '<p class="info"><strong>Total lines:</strong> ' . count($lines) . '</p>';
        
        // Show last 200 lines
        $display_lines = array_slice($lines, -200);
        
        echo '<div class="log">';
        foreach ($display_lines as $line) {
            $display_line = htmlspecialchars($line);
            
            // Color code the lines
            if (strpos($line, '[ERROR]') !== false) {
                $display_line = '<span class="error">' . $display_line . '</span>';
            } elseif (strpos($line, '[WARNING]') !== false) {
                $display_line = '<span class="warning">' . $display_line . '</span>';
            } elseif (strpos($line, '[INFO]') !== false) {
                $display_line = '<span class="info-text">' . $display_line . '</span>';
            } elseif (strpos($line, 'SUCCESS') !== false || strpos($line, 'Successfully') !== false) {
                $display_line = '<span class="success">' . $display_line . '</span>';
            }
            
            echo $display_line . "\n";
        }
        echo '</div>';
    } else {
        echo '<p class="error">Log file is empty</p>';
    }
} else {
    echo '<p class="error">Log file not found. Run the cover finder first.</p>';
}
?>

</div>
</body>
</html>
