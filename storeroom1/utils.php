<?php
// includes/utils.php

/**
 * Outputs data as JSON and exits.
 * @param array $data The data to encode.
 * @param int $http_status The HTTP status code.
 */
function json_out($data, $http_status = 200) {
    http_response_code($http_status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    header('Pragma: no-cache');
    echo json_encode($data);
    exit;
}

/**
 * Auto-prioritize a request based on trip context and item name.
 * @param PDO $pdo The PDO database connection object.
 * @param int|null $trip_id The ID of the associated trip.
 * @param int $item_id The ID of the item.
 * @param int $quantity The requested quantity.
 * @return string The calculated priority ('high', 'medium', 'low').
 */
function auto_priority_for_request(PDO $pdo, $trip_id, $item_id, $quantity) {
    $priority = 'medium';
    if (!$trip_id) return $priority;
    try {
        $t = $pdo->prepare("SELECT priority AS trip_priority, status AS trip_status, scheduled_time FROM trips WHERE id=:id LIMIT 1");
        $t->execute(['id'=>$trip_id]);
        $trip = $t->fetch();
        if (!$trip) return $priority;

        // Check trip priority (assuming '1' or non-empty means high)
        if ((isset($trip['trip_priority']) && !empty($trip['trip_priority'])) || (isset($trip['priority']) && $trip['priority']==1)) {
            $priority = 'high';
        }
        // Check trip status
        if (isset($trip['trip_status']) && $trip['trip_status']==='ongoing') {
            $priority = 'high';
        }

        // Check scheduled time for urgency
        if (!empty($trip['scheduled_time'])) {
            $sched = strtotime($trip['scheduled_time']);
            if ($sched !== false) {
                if ($sched <= time() + (24*3600)) { // Within 24 hours
                    $priority = 'high';
                } elseif ($sched <= time() + (72*3600) && $priority !== 'high') { // Within 72 hours, if not already high
                    $priority = 'medium';
                }
            }
        }

        // Check if item name is critical-like
        $critical_like = $pdo->prepare("SELECT name FROM items WHERE id=:id LIMIT 1");
        $critical_like->execute(['id'=>$item_id]);
        $iname = strtolower($critical_like->fetchColumn() ?: '');
        if ($iname !== '' && preg_match('/tire|brake|engine|fuel|battery|card|spare/', $iname)) {
            $priority = 'high';
        }
    } catch (Exception $e) {
        // Log the error but keep default priority
        error_log("Error in auto_priority_for_request: " . $e->getMessage());
    }
    return $priority;
}

// You can add more utility functions here as needed
?>