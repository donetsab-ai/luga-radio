<?php
// Track cover proposals: system for users to suggest covers which admins must approve.
// Storage: <data>/track_cover_proposals.txt ("id|track|username|timestamp|status" per line)
// Files: <docroot>/data/covers/proposals/<track_key>_<id>.jpg

require_once dirname(__FILE__) . '/track_covers.php';

define('TCP_STATUS_PENDING', 'pending');
define('TCP_STATUS_APPROVED', 'approved');
define('TCP_STATUS_REJECTED', 'rejected');
define('TCP_MAX_PROPOSALS_PER_TRACK', 10);
define('TCP_MAX_PROPOSALS_PER_USER', 50);

function tcp_data_root()
{
    $dirs = array();
    if (isset($_SERVER['DOCUMENT_ROOT'])) {
        $dirs[] = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') . '/data/';
    }
    $dirs[] = dirname(__FILE__) . '/../data/';
    foreach ($dirs as $dir) {
        if (is_file($dir . 'playlists/tokens.txt')) {
            return $dir;
        }
    }
    foreach ($dirs as $dir) {
        if (is_dir($dir)) {
            return $dir;
        }
    }
    return '';
}

function tcp_document_root()
{
    return isset($_SERVER['DOCUMENT_ROOT']) ? rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') : '';
}

function tcp_proposals_directory()
{
    $root = tcp_document_root();
    return $root === '' ? '' : $root . '/data/covers/proposals';
}

function tcp_proposals_index_path()
{
    $root = tcp_data_root();
    return $root === '' ? '' : $root . 'track_cover_proposals.txt';
}

function tcp_generate_id()
{
    return md5(uniqid('', true) . microtime(true) . rand());
}

// Returns array of proposal records: array(id, track, username, timestamp, status)
function tcp_list_proposals($status = '')
{
    $path = tcp_proposals_index_path();
    $proposals = array();
    
    if ($path === '' || !is_file($path)) {
        return $proposals;
    }
    
    $text = @file_get_contents($path);
    if ($text === false) {
        return $proposals;
    }
    
    foreach (explode("\n", str_replace("\r", '', $text)) as $line) {
        if (trim($line) === '') {
            continue;
        }
        $parts = explode('|', $line, 5);
        if (count($parts) !== 5) {
            continue;
        }
        
        $proposal = array(
            'id' => trim($parts[0]),
            'track' => trim($parts[1]),
            'username' => trim($parts[2]),
            'timestamp' => (int)trim($parts[3]),
            'status' => trim($parts[4])
        );
        
        if ($status === '' || $proposal['status'] === $status) {
            $proposals[] = $proposal;
        }
    }
    
    return $proposals;
}

// Get pending proposals for admin dashboard
function tcp_pending_proposals()
{
    return tcp_list_proposals(TCP_STATUS_PENDING);
}

// Get proposals for a specific track
function tcp_track_proposals($track, $status = '')
{
    $trackKey = tc_key($track);
    $proposals = tcp_list_proposals($status);
    $result = array();
    
    foreach ($proposals as $proposal) {
        if (tc_key($proposal['track']) === $trackKey) {
            $result[] = $proposal;
        }
    }
    
    return $result;
}

// Get proposals by username
function tcp_user_proposals($username, $status = '')
{
    $proposals = tcp_list_proposals($status);
    $result = array();
    
    foreach ($proposals as $proposal) {
        if ($proposal['username'] === $username) {
            $result[] = $proposal;
        }
    }
    
    return $result;
}

// Add or update a proposal record
function tcp_index_update($proposal, $remove = false)
{
    $path = tcp_proposals_index_path();
    if ($path === '') {
        error_log('tcp_index_update: Unable to determine index path');
        return false;
    }
    
    // Ensure directory exists
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        error_log('tcp_index_update: Failed to create directory: ' . $dir);
        return false;
    }
    
    $fp = @fopen($path, 'c+');
    if (!$fp) {
        error_log('tcp_index_update: Failed to open file: ' . $path);
        return false;
    }
    
    if (!flock($fp, LOCK_EX)) {
        fclose($fp);
        error_log('tcp_index_update: Failed to lock file: ' . $path);
        return false;
    }
    
    $text = stream_get_contents($fp);
    $out = '';
    $found = false;
    
    foreach (explode("\n", str_replace("\r", '', $text === false ? '' : $text)) as $line) {
        if (trim($line) === '') {
            continue;
        }
        $parts = explode('|', $line, 2);
        if (count($parts) === 2 && trim($parts[0]) === $proposal['id']) {
            $found = true;
            if (!$remove) {
                $out .= $proposal['id'] . '|' . $proposal['track'] . '|' . $proposal['username'] . '|' . 
                       $proposal['timestamp'] . '|' . $proposal['status'] . "\n";
            }
        } else {
            $out .= $line . "\n";
        }
    }
    
    if (!$found && !$remove) {
        $out .= $proposal['id'] . '|' . $proposal['track'] . '|' . $proposal['username'] . '|' . 
               $proposal['timestamp'] . '|' . $proposal['status'] . "\n";
    }
    
    ftruncate($fp, 0);
    rewind($fp);
    $written = fwrite($fp, $out);
    fflush($fp);
    flock($fp, LOCK_UN);
    fclose($fp);
    
    if ($written === false) {
        error_log('tcp_index_update: Failed to write to file: ' . $path . ', proposal_id=' . $proposal['id']);
        return false;
    }
    
    error_log('tcp_index_update: Successfully updated index, proposal_id=' . $proposal['id'] . ', bytes_written=' . $written);
    return true;
}

// Propose a cover for a track
// Returns: array('ok' => bool, 'id' => string, 'error' => string)
function tcp_propose_cover($track, $username, $imageData)
{
    $trackKey = tc_key($track);
    if ($trackKey === '' || strlen($track) > 300) {
        return array('ok' => false, 'error' => 'invalid_track');
    }
    
    $username = trim((string)$username);
    if ($username === '' || strlen($username) > 64) {
        return array('ok' => false, 'error' => 'invalid_user');
    }
    
    // Check limits
    $trackProposals = tcp_track_proposals($track);
    if (count($trackProposals) >= TCP_MAX_PROPOSALS_PER_TRACK) {
        error_log('Track proposal limit reached: track=' . $track);
        return array('ok' => false, 'error' => 'track_proposal_limit');
    }
    
    $userProposals = tcp_user_proposals($username);
    if (count($userProposals) >= TCP_MAX_PROPOSALS_PER_USER) {
        error_log('User proposal limit reached: user=' . $username);
        return array('ok' => false, 'error' => 'user_proposal_limit');
    }
    
    // Create proposal record
    $id = tcp_generate_id();
    $now = time();
    
    $proposal = array(
        'id' => $id,
        'track' => $track,
        'username' => $username,
        'timestamp' => $now,
        'status' => TCP_STATUS_PENDING
    );
    
    // Create directory
    $dir = tcp_proposals_directory();
    if ($dir === '') {
        error_log('tcp_propose_cover: Unable to determine proposals directory');
        return array('ok' => false, 'error' => 'storage_unavailable');
    }
    
    if (!is_dir($dir) && !@mkdir($dir, 0755, true)) {
        error_log('tcp_propose_cover: Failed to create proposals directory: ' . $dir);
        return array('ok' => false, 'error' => 'storage_unavailable');
    }
    
    // Save image
    $file = $dir . '/' . md5($trackKey) . '_' . $id . '.jpg';
    error_log('tcp_propose_cover: Saving image to: ' . $file . ', size=' . strlen($imageData));
    
    $written = file_put_contents($file, $imageData);
    if ($written === false || $written !== strlen($imageData)) {
        error_log('File write error: file=' . $file . ', expected=' . strlen($imageData) . ', written=' . ($written ?: 'false'));
        return array('ok' => false, 'error' => 'storage_unavailable');
    }
    
    // Update index
    if (!tcp_index_update($proposal, false)) {
        @unlink($file);
        error_log('Index update failed for proposal: ' . $id);
        return array('ok' => false, 'error' => 'storage_unavailable');
    }
    
    error_log('tcp_propose_cover: Successfully saved proposal: id=' . $id . ', track=' . $track . ', user=' . $username);
    return array('ok' => true, 'id' => $id);
}

// Get proposal file path
function tcp_proposal_file($proposal)
{
    $trackKey = tc_key($proposal['track']);
    $dir = tcp_proposals_directory();
    if ($dir === '') {
        return '';
    }
    return $dir . '/' . md5($trackKey) . '_' . $proposal['id'] . '.jpg';
}

// Approve a proposal (apply the cover and mark as approved)
function tcp_approve_proposal($id, $username)
{
    $proposals = tcp_list_proposals();
    $proposal = null;
    
    foreach ($proposals as $p) {
        if ($p['id'] === $id) {
            $proposal = $p;
            break;
        }
    }
    
    if ($proposal === null) {
        return array('ok' => false, 'error' => 'proposal_not_found');
    }
    
    if ($proposal['status'] !== TCP_STATUS_PENDING) {
        return array('ok' => false, 'error' => 'proposal_not_pending');
    }
    
    // Get the proposal file
    $file = tcp_proposal_file($proposal);
    if ($file === '' || !is_file($file)) {
        return array('ok' => false, 'error' => 'proposal_file_not_found');
    }
    
    // Read image data
    $imageData = file_get_contents($file);
    if ($imageData === false) {
        return array('ok' => false, 'error' => 'storage_unavailable');
    }
    
    // Apply as cover
    $trackKey = tc_key($proposal['track']);
    $coversDir = tc_directory();
    if ($coversDir === '' || (!is_dir($coversDir) && !@mkdir($coversDir, 0755, true))) {
        return array('ok' => false, 'error' => 'cover_storage_unavailable');
    }
    
    $coverFile = $coversDir . '/' . tc_file_name($trackKey);
    $written = file_put_contents($coverFile, $imageData);
    if ($written === false || $written !== strlen($imageData)) {
        return array('ok' => false, 'error' => 'cover_storage_unavailable');
    }
    
    // Update cover index
    if (!tc_index_update($trackKey, true)) {
        return array('ok' => false, 'error' => 'cover_index_unavailable');
    }
    
    // Mark proposal as approved
    $proposal['status'] = TCP_STATUS_APPROVED;
    if (!tcp_index_update($proposal, false)) {
        return array('ok' => false, 'error' => 'proposal_update_failed');
    }
    
    // Delete proposal file
    @unlink($file);
    
    return array('ok' => true);
}

// Reject a proposal
function tcp_reject_proposal($id, $reason = '')
{
    $proposals = tcp_list_proposals();
    $proposal = null;
    
    foreach ($proposals as $p) {
        if ($p['id'] === $id) {
            $proposal = $p;
            break;
        }
    }
    
    if ($proposal === null) {
        return array('ok' => false, 'error' => 'proposal_not_found');
    }
    
    if ($proposal['status'] !== TCP_STATUS_PENDING) {
        return array('ok' => false, 'error' => 'proposal_not_pending');
    }
    
    // Mark as rejected
    $proposal['status'] = TCP_STATUS_REJECTED;
    if (!tcp_index_update($proposal, false)) {
        return array('ok' => false, 'error' => 'proposal_update_failed');
    }
    
    // Delete proposal file
    $file = tcp_proposal_file($proposal);
    if ($file !== '') {
        @unlink($file);
    }
    
    return array('ok' => true);
}

// Get proposal details with file URL
function tcp_get_proposal_with_url($proposal)
{
    $file = tcp_proposal_file($proposal);
    $url = '';
    
    if ($file !== '' && is_file($file)) {
        $mtime = filemtime($file);
        if ($mtime !== false) {
            $trackKey = tc_key($proposal['track']);
            $url = '/data/covers/proposals/' . md5($trackKey) . '_' . $proposal['id'] . '.jpg?v=' . (int)$mtime;
        }
    }
    
    return array(
        'id' => $proposal['id'],
        'track' => $proposal['track'],
        'username' => $proposal['username'],
        'timestamp' => $proposal['timestamp'],
        'status' => $proposal['status'],
        'url' => $url
    );
}
