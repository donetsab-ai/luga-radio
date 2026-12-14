<?php
function sort_top40_tracks($tracks)
{
    $scores = array();
    $dates = array();
    $positions = array();
    foreach ($tracks as $position => $track) {
        $fields = explode('|', $track, 4);
        $scores[] = (int) $fields[0];
        $dates[] = (int) $fields[2];
        $positions[] = $position;
    }
    array_multisort($scores, SORT_DESC, SORT_NUMERIC, $dates, SORT_DESC, SORT_NUMERIC,
        $positions, SORT_ASC, SORT_NUMERIC, $tracks);
    return $tracks;
}
