<?php
// api_supplies.php
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin1');

function json_out($data, $code=200){
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

$action = $_GET['action'] ?? 'items';

try {
    if ($action === 'items') {
        try { $pdo->query("SELECT 1 FROM items LIMIT 1"); } catch (Exception $e) { json_out(['supplies'=>[]]); }
        $rows = $pdo->query("SELECT id AS item_id, name AS item, stock_quantity AS stock, unit, unit_cost FROM items ORDER BY name ASC LIMIT 1000")->fetchAll(PDO::FETCH_ASSOC);
        // top requested
        $top = [];
        try {
            $top = $pdo->query("SELECT i.name item, SUM(sr.quantity) AS count FROM supply_requests sr JOIN items i ON i.id = sr.item_id GROUP BY sr.item_id ORDER BY count DESC LIMIT 5")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {}
        json_out(['supplies'=>$rows,'top'=>$top]);
    }

    // list supply requests
    if ($action === 'requests') {
        try { $pdo->query("SELECT 1 FROM supply_requests LIMIT 1"); } catch (Exception $e) { json_out(['requests'=>[]]); }
        $rows = $pdo->query("SELECT sr.*, i.name AS item_name FROM supply_requests sr LEFT JOIN items i ON i.id = sr.item_id ORDER BY FIELD(sr.status,'pending','approved','issued','rejected'), sr.created_at DESC LIMIT 1000")->fetchAll(PDO::FETCH_ASSOC);
        json_out(['requests'=>$rows]);
    }

    // create request
    if ($action === 'create_request' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $item_id = (int)($b['item_id'] ?? 0);
        $qty = (int)($b['quantity'] ?? 0);
        if (!$item_id || $qty <= 0) json_out(['error'=>'item_id and positive quantity required'],400);
        $trip_id = isset($b['trip_id']) && $b['trip_id'] !== '' ? (int)$b['trip_id'] : null;
        $vehicle_id = isset($b['vehicle_id']) && $b['vehicle_id'] !== '' ? (int)$b['vehicle_id'] : null;
        $note = trim($b['note'] ?? '');
        // compute auto-priority minimal heuristic
        $priority = 'medium';
        if ($trip_id) {
            try {
                $t = $pdo->prepare("SELECT status, scheduled_time FROM trips WHERE id=:id LIMIT 1");
                $t->execute(['id'=>$trip_id]);
                $trip = $t->fetch(PDO::FETCH_ASSOC);
                if ($trip && ($trip['status'] === 'ongoing' || (strtotime($trip['scheduled_time']) !== false && strtotime($trip['scheduled_time']) <= time() + 86400))) $priority = 'high';
            } catch (Exception $e) {}
        }
        $st = $pdo->prepare("INSERT INTO supply_requests (item_id, requested_by, quantity, priority, status, trip_id, vehicle_id, note, created_at) VALUES (:it,:rb,:q,:pr,'pending',:trip,:veh,:note,NOW())");
        $st->execute(['it'=>$item_id,'rb'=>$_SESSION['username'] ?? 'system','q'=>$qty,'pr'=>$priority,'trip'=>$trip_id,'veh'=>$vehicle_id,'note'=>$note]);
        json_out(['success'=>true,'id'=>$pdo->lastInsertId(),'priority'=>$priority]);
    }

    // approve/reject/issue request
    if ($action === 'update_request' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $id = (int)($b['id'] ?? 0);
        $status = $b['status'] ?? '';
        if (!$id || !in_array($status, ['pending','approved','issued','rejected'], true)) json_out(['error'=>'id and valid status required'],400);
        $pdo->prepare("UPDATE supply_requests SET status=:s, updated_at=NOW() WHERE id=:id")->execute(['s'=>$status,'id'=>$id]);
        // if issued -> deduct stock and log usage
        if ($status === 'issued') {
            $rq = $pdo->prepare("SELECT item_id, quantity FROM supply_requests WHERE id=:id LIMIT 1");
            $rq->execute(['id'=>$id]);
            $req = $rq->fetch(PDO::FETCH_ASSOC);
            if ($req) {
                $pdo->beginTransaction();
                try {
                    // lock
                    $it = $pdo->prepare("SELECT stock_quantity FROM items WHERE id=:id FOR UPDATE");
                    $it->execute(['id'=>$req['item_id']]);
                    $row = $it->fetch(PDO::FETCH_ASSOC);
                    if (!$row) { $pdo->rollBack(); json_out(['error'=>'item not found'],404); }
                    if ((int)$row['stock_quantity'] < (int)$req['quantity']) { $pdo->rollBack(); json_out(['error'=>'insufficient stock'],400); }
                    $pdo->prepare("UPDATE items SET stock_quantity = stock_quantity - :q, updated_at=NOW() WHERE id=:id")->execute(['q'=>$req['quantity'],'id'=>$req['item_id']]);
                    $pdo->prepare("INSERT INTO item_usage (item_id, quantity, used_for_trip, used_by, created_at) VALUES (:it,:q,:trip,:by,NOW())")
                        ->execute(['it'=>$req['item_id'],'q'=>$req['quantity'],'trip'=>null,'by'=>$_SESSION['username'] ?? 'system']);
                    $pdo->commit();
                } catch (Exception $e) { if ($pdo->inTransaction()) $pdo->rollBack(); json_out(['error'=>$e->getMessage()],500); }
            }
        }
        json_out(['success'=>true]);
    }

    json_out(['error'=>'Unknown action'],404);

} catch (Exception $e) {
    json_out(['error'=>$e->getMessage()],500);
}
?>