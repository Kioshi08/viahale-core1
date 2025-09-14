<?php
// api.php
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/utils.php';

// Ensure only store clerks or admins can access API
require_role('storeclerk', 'admin1');

// All API responses are JSON
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('Pragma: no-cache');

$action = $_GET['action'] ?? null;
if (!$action) {
    json_out(['error' => 'No action specified'], 400);
}

// Get the request body for POST requests
$request_body = json_decode(file_get_contents('php://input'), true) ?: [];

try {
    switch ($action) {
        // ---------- OVERVIEW ----------
        case 'overview':
            $low = (int)$pdo->query("SELECT COUNT(*) FROM items WHERE stock_quantity < reorder_level")->fetchColumn();
            $pending = (int)$pdo->query("SELECT COUNT(*) FROM supply_requests WHERE status='pending'")->fetchColumn();
            $top = $pdo->query("
                SELECT i.id, i.name, SUM(u.quantity) AS used
                FROM item_usage u
                JOIN items i ON i.id = u.item_id
                WHERE u.created_at >= NOW() - INTERVAL 30 DAY
                GROUP BY i.id, i.name
                ORDER BY used DESC
                LIMIT 5
            ")->fetchAll();
            json_out(['low_stock_count' => $low, 'pending_requests' => $pending, 'top_used' => $top]);
            break;

        // ---------- ITEMS (INVENTORY) ----------
        case 'items':
            $rows = $pdo->query("
                SELECT it.*, s.name AS supplier_name
                FROM items it
                LEFT JOIN suppliers s ON s.id = it.supplier_id
                ORDER BY it.name ASC
                LIMIT 1000
            ")->fetchAll(PDO::FETCH_ASSOC);
            json_out(['items' => $rows]);
            break;

        case 'item_create':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error' => 'Method not allowed'], 405);
            $name = trim($request_body['name'] ?? '');
            $desc = trim($request_body['description'] ?? '');
            $qty = (int)($request_body['stock_quantity'] ?? 0);
            $reorder = (int)($request_body['reorder_level'] ?? 5);
            $unit = trim($request_body['unit'] ?? '');
            $cost = isset($request_body['unit_cost']) ? (float)$request_body['unit_cost'] : null;
            $supplier_id = isset($request_body['supplier_id']) && $request_body['supplier_id'] !== '' ? (int)$request_body['supplier_id'] : null;

            if ($name === '') json_out(['error' => 'Item name required'], 400);

            $st = $pdo->prepare("INSERT INTO items (name, description, stock_quantity, reorder_level, unit, unit_cost, supplier_id, updated_at) VALUES (:n,:d,:q,:r,:u,:c,:s,NOW())");
            $st->execute(['n' => $name, 'd' => $desc, 'q' => $qty, 'r' => $reorder, 'u' => $unit, 'c' => $cost, 's' => $supplier_id]);
            json_out(['success' => true, 'id' => $pdo->lastInsertId()]);
            break;

        case 'item_adjust':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error' => 'Method not allowed'], 405);
            $item_id = (int)($request_body['item_id'] ?? 0);
            $delta = (int)($request_body['delta'] ?? 0);
            $note = trim($request_body['note'] ?? '');
            $user = $username ?? 'system';

            if ($item_id <= 0 || $delta === 0) {
                json_out(['error' => 'item_id and non-zero delta required'], 400);
            }

            $pdo->beginTransaction();
            $st = $pdo->prepare("SELECT id, stock_quantity FROM items WHERE id=:id FOR UPDATE");
            $st->execute(['id' => $item_id]);
            $item = $st->fetch(PDO::FETCH_ASSOC);
            if (!$item) {
                $pdo->rollBack();
                json_out(['error' => 'Item not found'], 404);
            }

            $pdo->prepare("UPDATE items SET stock_quantity = stock_quantity + :d, updated_at = NOW() WHERE id=:id")
                ->execute(['d' => $delta, 'id' => $item_id]);

            // Log adjustment in item_usage
            $pdo->prepare("INSERT INTO item_usage (item_id, quantity, used_for_trip, used_by) VALUES (:it,:q,NULL,:by)")
                ->execute(['it' => $item_id, 'q' => $delta, 'by' => "adjust: " . $user . ($note ? " ({$note})" : "")]);

            $pdo->commit();
            json_out(['success' => true]);
            break;

        // ---------- SUPPLIERS ----------
        case 'suppliers':
            $rows = $pdo->query("SELECT * FROM suppliers ORDER BY name ASC LIMIT 1000")->fetchAll(PDO::FETCH_ASSOC);
            json_out(['suppliers' => $rows]);
            break;

        case 'supplier_create':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error' => 'Method not allowed'], 405);
            $name = trim($request_body['name'] ?? '');
            if (!$name) json_out(['error' => 'Supplier name required'], 400);

            $st = $pdo->prepare("INSERT INTO suppliers (name, contact_person, phone, email, address, category) VALUES (:n,:cp,:ph,:em,:ad,:cat)");
            $st->execute([
                'n' => $name,
                'cp' => $request_body['contact_person'] ?? null,
                'ph' => $request_body['phone'] ?? null,
                'em' => $request_body['email'] ?? null,
                'ad' => $request_body['address'] ?? null,
                'cat' => $request_body['category'] ?? null
            ]);
            json_out(['success' => true, 'id' => $pdo->lastInsertId()]);
            break;

        // ---------- SUPPLY REQUESTS ----------
        case 'requests':
            $rows = $pdo->query("
                SELECT r.*, i.name AS item_name, i.stock_quantity, t.trip_code AS trip_code, r.vehicle_id
                FROM supply_requests r
                LEFT JOIN items i ON i.id = r.item_id
                LEFT JOIN trips t ON t.id = r.trip_id
                ORDER BY FIELD(r.priority,'high','medium','low'), r.status ASC, r.created_at DESC
                LIMIT 1000
            ")->fetchAll(PDO::FETCH_ASSOC);
            json_out(['requests' => $rows]);
            break;

        case 'request_create':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error' => 'Method not allowed'], 405);
            $item_id = (int)($request_body['item_id'] ?? 0);
            $quantity = (int)($request_body['quantity'] ?? 0);
            $requested_by = trim($request_body['requested_by'] ?? $username);
            $trip_id = isset($request_body['trip_id']) && $request_body['trip_id'] !== '' ? (int)$request_body['trip_id'] : null;
            $vehicle_id = isset($request_body['vehicle_id']) && $request_body['vehicle_id'] !== '' ? (int)$request_body['vehicle_id'] : null;
            $note = trim($request_body['note'] ?? '');

            if (!$item_id || $quantity <= 0) json_out(['error' => 'item_id and positive quantity required'], 400);

            $priority = auto_priority_for_request($pdo, $trip_id, $item_id, $quantity);

            $st = $pdo->prepare("INSERT INTO supply_requests (item_id, requested_by, quantity, priority, status, trip_id, vehicle_id, note, updated_at) VALUES (:it,:rb,:q,:pr,'pending',:trip,:veh,:note,NOW())");
            $st->execute(['it' => $item_id, 'rb' => $requested_by, 'q' => $quantity, 'pr' => $priority, 'trip' => $trip_id, 'veh' => $vehicle_id, 'note' => $note]);
            json_out(['success' => true, 'priority' => $priority, 'id' => $pdo->lastInsertId()]);
            break;

        case 'request_update_status':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error' => 'Method not allowed'], 405);
            $id = (int)($request_body['id'] ?? 0);
            $status = $request_body['status'] ?? '';
            if (!$id || !in_array($status, ['pending', 'approved', 'issued', 'rejected'], true)) json_out(['error' => 'id and valid status required'], 400);

            $pdo->prepare("UPDATE supply_requests SET status=:s, updated_at=NOW() WHERE id=:id")->execute(['s' => $status, 'id' => $id]);
            json_out(['success' => true]);
            break;

        case 'request_issue':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error' => 'Method not allowed'], 405);
            $id = (int)($request_body['id'] ?? 0);
            $issued_by = trim($request_body['issued_by'] ?? $username);
            if (!$id) json_out(['error' => 'Request ID required'], 400);

            $pdo->beginTransaction();
            $rq = $pdo->prepare("SELECT * FROM supply_requests WHERE id=:id FOR UPDATE");
            $rq->execute(['id' => $id]);
            $req = $rq->fetch(PDO::FETCH_ASSOC);
            if (!$req) { $pdo->rollBack(); json_out(['error' => 'Request not found'], 404); }
            if ($req['status'] === 'issued') { $pdo->rollBack(); json_out(['error' => 'Already issued'], 400); }

            $it = $pdo->prepare("SELECT id, stock_quantity FROM items WHERE id=:id FOR UPDATE");
            $it->execute(['id' => $req['item_id']]);
            $item = $it->fetch(PDO::FETCH_ASSOC);
            if (!$item) { $pdo->rollBack(); json_out(['error' => 'Item not found'], 404); }
            if ((int)$item['stock_quantity'] < (int)$req['quantity']) { $pdo->rollBack(); json_out(['error' => 'Insufficient stock'], 400); }

            $pdo->prepare("UPDATE items SET stock_quantity = stock_quantity - :q, updated_at = NOW() WHERE id=:id")
                ->execute(['q' => $req['quantity'], 'id' => $req['item_id']]);

            $pdo->prepare("UPDATE supply_requests SET status='issued', updated_at=NOW() WHERE id=:id")
                ->execute(['id' => $id]);

            $pdo->prepare("INSERT INTO item_usage (item_id, quantity, used_for_trip, used_by) VALUES (:it,:q,:trip,:by)")
                ->execute(['it' => $req['item_id'], 'q' => $req['quantity'], 'trip' => $req['trip_id'] ?: null, 'by' => $issued_by]);

            $pdo->commit();
            json_out(['success' => true]);
            break;

        // ---------- FLEET INTEGRATION ----------
        case 'fleet_usage_sync':
            if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(['error' => 'Method not allowed'], 405);
            $item_name = trim($request_body['item_name'] ?? '');
            $quantity = (int)($request_body['quantity'] ?? 0);
            $vehicle_id = isset($request_body['vehicle_id']) ? (int)$request_body['vehicle_id'] : null;
            $used_by = trim($request_body['used_by'] ?? 'fleetstaff');
            if ($item_name === '' || $quantity <= 0) json_out(['error' => 'item_name and positive quantity required'], 400);

            $st = $pdo->prepare("SELECT id, stock_quantity FROM items WHERE LOWER(name) LIKE :n LIMIT 1");
            $st->execute(['n' => '%' . strtolower($item_name) . '%']);
            $item = $st->fetch(PDO::FETCH_ASSOC);
            if (!$item) json_out(['error' => 'Item not found'], 404);
            if ((int)$item['stock_quantity'] < $quantity) json_out(['error' => 'Insufficient stock'], 400);

            $pdo->beginTransaction();
            $pdo->prepare("UPDATE items SET stock_quantity = stock_quantity - :q, updated_at=NOW() WHERE id=:id")
                ->execute(['q' => $quantity, 'id' => $item['id']]);
            $pdo->prepare("INSERT INTO item_usage (item_id, quantity, used_for_trip, used_by) VALUES (:it,:q,NULL,:by)")
                ->execute(['it' => $item['id'], 'q' => $quantity, 'by' => $used_by]);
            $pdo->commit();
            json_out(['success' => true]);
            break;

        // ---------- TRIP FETCHING ----------
        case 'fetchTrips':
            $range = $_GET['range'] ?? '7d';
            $days = 7;
            if (preg_match('/^(\d+)\s*d$/', $range, $m)) $days = max(1, (int)$m[1]);
            $st = $pdo->prepare("
                SELECT id, trip_code, passenger_name, scheduled_time
                FROM trips
                WHERE scheduled_time >= NOW() AND scheduled_time <= DATE_ADD(NOW(), INTERVAL :d DAY)
                ORDER BY scheduled_time ASC
                LIMIT 500
            ");
            $st->execute(['d' => $days]);
            $trips = $st->fetchAll(PDO::FETCH_ASSOC);
            json_out(['trips' => $trips]);
            break;

        // ---------- USAGE TRENDS ----------
        case 'trend':
            $months = isset($request_body['months']) ? (int)$request_body['months'] : 6;
            $months = max(1, min(24, $months)); // Cap months between 1 and 24

            $rows = $pdo->query("
                SELECT DATE_FORMAT(u.created_at,'%Y-%m') AS ym, i.name AS item_name, SUM(u.quantity) AS used
                FROM item_usage u
                JOIN items i ON i.id = u.item_id
                WHERE u.created_at >= DATE_SUB(NOW(), INTERVAL {$months} MONTH)
                GROUP BY ym, i.name
                ORDER BY ym DESC, used DESC
                LIMIT 200
            ")->fetchAll(PDO::FETCH_ASSOC);
            json_out(['trend' => $rows]);
            break;

        // ---------- REAL-TIME PULSE ----------
        case 'pulse':
            $versions = [
                'items' => (int)$pdo->query("SELECT UNIX_TIMESTAMP(GREATEST(IFNULL(MAX(updated_at), '1970-01-01'), IFNULL(MAX(created_at),'1970-01-01'))) FROM items")->fetchColumn(),
                'requests' => (int)$pdo->query("SELECT UNIX_TIMESTAMP(GREATEST(IFNULL(MAX(updated_at), '1970-01-01'), IFNULL(MAX(created_at),'1970-01-01'))) FROM supply_requests")->fetchColumn(),
                'suppliers' => (int)$pdo->query("SELECT UNIX_TIMESTAMP(IFNULL(MAX(created_at),'1970-01-01')) FROM suppliers")->fetchColumn(),
                'usage' => (int)$pdo->query("SELECT UNIX_TIMESTAMP(IFNULL(MAX(created_at),'1970-01-01')) FROM item_usage")->fetchColumn(),
            ];
            json_out(['versions' => $versions, 'server_time' => time()]);
            break;

        default:
            json_out(['error' => 'Unknown API action: ' . htmlspecialchars($action)], 404);
            break;
    }
} catch (Exception $e) {
    if ($pdo->inTransaction()) { // Rollback any open transaction
        $pdo->rollBack();
    }
    error_log("API Error ({$action}): " . $e->getMessage() . " in " . $e->getFile() . " on line " . $e->getLine());
    json_out(['error' => 'An internal server error occurred: ' . $e->getMessage()], 500);
}