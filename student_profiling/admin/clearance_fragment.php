<?php
// Small wrapper that returns the inner content of admin/clearance.php for AJAX loading.
// It includes the original clearance.php but captures its output and extracts the main container.
// This keeps the original file untouched while providing a fragment endpoint.
ob_start();
require __DIR__ . '/clearance.php';
$full = ob_get_clean();

// Heuristic: if the clearance.php outputs a full HTML page, extract the content inside <body>...</body>
$body = $full;
if (stripos($full, '<body') !== false) {
    // find body start
    $start = stripos($full, '<body');
    $start = strpos($full, '>', $start) + 1;
    $end = stripos($full, '</body>');
    if ($start !== false && $end !== false) {
        $body = substr($full, $start, $end - $start);
    }
}

// Rewrite forms to ensure they post to clearance.php?fragment=1 when action is empty or points to clearance.php
$body = preg_replace_callback('#<form\b([^>]*)>#i', function($m){
    $attrs = $m[1];
    // if action present
    if (stripos($attrs, 'action=') === false) {
        // add action
        return '<form' . $attrs . ' action="clearance.php?fragment=1">';
    }
    // if action present but not fragment, and points to clearance.php, add fragment param
    if (preg_match('#action\s*=\s*(["\'])(.*?)\1#i', $attrs, $a)) {
        $actionVal = $a[2];
        if (stripos($actionVal, 'clearance.php') !== false && stripos($actionVal, 'fragment=1') === false) {
            $newAction = $actionVal . (strpos($actionVal, '?') === false ? '?fragment=1' : '&fragment=1');
            $attrs = str_replace($a[0], 'action="' . $newAction . '"', $attrs);
            return '<form' . $attrs . '>';
        }
    }
    return '<form' . $attrs . '>';
}, $body);

// Output fragment only
header('Content-Type: text/html; charset=UTF-8');
echo $body;