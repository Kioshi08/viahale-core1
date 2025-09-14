<?php
// api_trips.php
require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/auth.php';
require_role('admin1');

function json_out($data, $code=200){
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data);
    exit;
}

$action = $_GET['action'] ?? 'list';

try {
    // LIST trips (recent)
    if ($action === 'list') {
        $limit = isset($_GET['limit']) ? min(1000,(int)$_GET['limit']) : 500;

        // defensive check if table exists
        try { $pdo->query("SELECT 1 FROM trips LIMIT 1"); } catch (Exception $e) { json_out(['trips'=>[]]); }

        $st = $pdo->prepare("
            SELECT t.id, t.trip_code, t.passenger_name, t.customer_contact,
                   t.driver_id, d.name as driver_name,
                   t.origin, t.destination, t.scheduled_time,
                   t.status, t.created_at
            FROM trips t
            LEFT JOIN drivers d ON d.id = t.driver_id
            ORDER BY t.created_at DESC
            LIMIT :lim
        ");
        $st->bindValue(':lim', $limit, PDO::PARAM_INT);
        $st->execute();
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);

        // stats by status
        $stats = ['total'=>0,'completed'=>0,'cancelled'=>0,'ongoing'=>0,'pending'=>0];
        $sres = $pdo->query("SELECT status, COUNT(*) cnt FROM trips GROUP BY status")->fetchAll();
        foreach ($sres as $r) {
            $stats[$r['status']] = (int)$r['cnt'];
        }
        $stats['total'] = $stats['completed'] + $stats['cancelled'] + $stats['ongoing'] + $stats['pending'];

        json_out(['trips'=>$rows,'stats'=>$stats]);
    }

    // GET single trip
    if ($action === 'get' && isset($_GET['id'])) {
        $id = (int)$_GET['id'];
        $st = $pdo->prepare("
            SELECT t.*, d.name as driver_name
            FROM trips t
            LEFT JOIN drivers d ON d.id=t.driver_id
            WHERE t.id=:id LIMIT 1
        ");
        $st->execute(['id'=>$id]);
        $r = $st->fetch(PDO::FETCH_ASSOC);
        if (!$r) json_out(['error'=>'not found'],404);
        json_out(['trip'=>$r]);
    }

    // UPDATE trip status (cancel, complete, assign)
    if ($action === 'update' && $_SERVER['REQUEST_METHOD']==='POST') {
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $id = (int)($b['id'] ?? 0);
        if (!$id) json_out(['error'=>'id required'],400);
        $allowed = ['completed','cancelled','ongoing','pending'];
        if (isset($b['status']) && in_array($b['status'], $allowed, true)) {
            $pdo->prepare("UPDATE trips SET status=:s WHERE id=:id")->execute(['s'=>$b['status'],'id'=>$id]);
        }
        if (isset($b['driver_id'])) {
            $did = $b['driver_id'] ? (int)$b['driver_id'] : null;
            $pdo->prepare("UPDATE trips SET driver_id=:d WHERE id=:id")->execute(['d'=>$did,'id'=>$id]);
        }
        json_out(['success'=>true]);
    }

    // CREATE trip (basic)
    if ($action === 'create' && $_SERVER['REQUEST_METHOD']==='POST') {
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $passenger = $b['passenger_name'] ?? null;
        $contact = $b['customer_contact'] ?? null;
        $driver_id = isset($b['driver_id']) ? (int)$b['driver_id'] : null;
        $origin = $b['origin'] ?? null;
        $destination = $b['destination'] ?? null;
        $scheduled = $b['scheduled_time'] ?? null;
        $status = $b['status'] ?? 'pending';

        $st = $pdo->prepare("
            INSERT INTO trips (trip_code, passenger_name, customer_contact, driver_id, origin, destination, scheduled_time, status, created_at)
            VALUES (CONCAT('TRP', UPPER(HEX(RANDOM_BYTES(4)))), :p, :c, :d, :o, :dst, :sched, :st, NOW())
        ");
        $st->execute(['p'=>$passenger,'c'=>$contact,'d'=>$driver_id,'o'=>$origin,'dst'=>$destination,'sched'=>$scheduled,'st'=>$status]);
        json_out(['success'=>true,'id'=>$pdo->lastInsertId()]);
    }

    // REASSIGN driver
    if ($action === 'reassign' && $_SERVER['REQUEST_METHOD']==='POST') {
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $trip_id = (int)($b['trip_id'] ?? 0);
        $driver_id = (int)($b['driver_id'] ?? 0);
        if (!$trip_id || !$driver_id) json_out(['error'=>'trip_id and driver_id required'],400);
        $pdo->prepare("UPDATE trips SET driver_id=:d WHERE id=:id")->execute(['d'=>$driver_id,'id'=>$trip_id]);
        json_out(['success'=>true]);
    }

    // STATS - last N months summary (for charts)
    if ($action === 'summary') {
        $months = isset($_GET['months']) ? max(1,min(24,(int)$_GET['months'])) : 6;
        try { $pdo->query("SELECT 1 FROM trips LIMIT 1"); } catch (Exception $e) { json_out(['labels'=>[],'data'=>[]]); }
        $labels=[];$periods=[];
        for ($i=$months-1;$i>=0;$i--){
            $dt = new DateTime("-{$i} months");
            $labels[] = $dt->format('M Y');
            $periods[] = $dt->format('Y-m');
        }
        $placeholders = implode(',', array_fill(0,count($periods),'?'));
        $st = $pdo->prepare("SELECT DATE_FORMAT(created_at,'%Y-%m') ym, COUNT(*) cnt FROM trips WHERE DATE_FORMAT(created_at,'%Y-%m') IN ($placeholders) GROUP BY ym");
        $st->execute($periods);
        $rows = $st->fetchAll(PDO::FETCH_KEY_PAIR);
        $data=[];
        foreach ($periods as $p) $data[] = isset($rows[$p]) ? (int)$rows[$p] : 0;
        json_out(['labels'=>$labels,'data'=>$data,'raw'=>$periods]);
    }

    json_out(['error'=>'Unknown action'],404);

} catch (Exception $e) {
    json_out(['error'=>$e->getMessage()],500);
}
?>