<?php
// api_fleet.php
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
    // LIST vehicles
    if ($action === 'list') {
        try { $pdo->query("SELECT 1 FROM vehicles LIMIT 1"); } catch (Exception $e) { json_out(['vehicles'=>[]]); }
        $st = $pdo->query("SELECT id, plate_no, model, status, mileage FROM vehicles ORDER BY id ASC");
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);

        // Utilization counts for chart
        $util = ['available'=>0,'in_use'=>0,'maintenance'=>0];
        foreach ($rows as $r) {
            if (isset($util[$r['status']])) $util[$r['status']]++;
        }

        json_out(['vehicles'=>$rows,'utilization'=>$util]);
    }

    // GET single vehicle details (with repairs + maintenance)
    if ($action === 'get' && isset($_GET['id'])) {
        $id = (int)$_GET['id'];
        $v = $pdo->prepare("SELECT * FROM vehicles WHERE id=:id LIMIT 1");
        $v->execute(['id'=>$id]);
        $vehicle = $v->fetch(PDO::FETCH_ASSOC);
        if (!$vehicle) json_out(['error'=>'not found'],404);

        $rep = $pdo->prepare("SELECT * FROM repair_logs WHERE vehicle_id=:id ORDER BY log_date DESC LIMIT 20");
        $rep->execute(['id'=>$id]);
        $repairs = $rep->fetchAll(PDO::FETCH_ASSOC);

        $ms = $pdo->prepare("SELECT * FROM maintenance_schedule WHERE vehicle_id=:id ORDER BY scheduled_date DESC LIMIT 20");
        $ms->execute(['id'=>$id]);
        $maint = $ms->fetchAll(PDO::FETCH_ASSOC);

        json_out(['vehicle'=>$vehicle,'repairs'=>$repairs,'maintenance'=>$maint]);
    }

    // CREATE vehicle
    if ($action === 'create' && $_SERVER['REQUEST_METHOD']==='POST') {
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $plate = trim($b['plate_no'] ?? '');
        $model = trim($b['model'] ?? '');
        if ($plate === '' || $model === '') json_out(['error'=>'plate_no and model required'],400);

        $st = $pdo->prepare("INSERT INTO vehicles (plate_no, model, status, mileage) VALUES (:p,:m,'available',0)");
        $st->execute(['p'=>$plate,'m'=>$model]);
        json_out(['success'=>true,'id'=>$pdo->lastInsertId()]);
    }

    // UPDATE vehicle
    if ($action === 'update' && $_SERVER['REQUEST_METHOD']==='POST') {
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $id = (int)($b['id'] ?? 0);
        if (!$id) json_out(['error'=>'id required'],400);

        $st = $pdo->prepare("UPDATE vehicles 
            SET plate_no=:p, model=:m, status=:s, mileage=:mi 
            WHERE id=:id");
        $st->execute([
            'p'=>$b['plate_no'] ?? null,
            'm'=>$b['model'] ?? null,
            's'=>$b['status'] ?? 'available',
            'mi'=>$b['mileage'] ?? 0,
            'id'=>$id
        ]);
        json_out(['success'=>true]);
    }

    // DELETE vehicle (soft delete by status change)
    if ($action === 'delete' && $_SERVER['REQUEST_METHOD']==='POST') {
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $id = (int)($b['id'] ?? 0);
        if (!$id) json_out(['error'=>'id required'],400);

        $pdo->prepare("UPDATE vehicles SET status='maintenance' WHERE id=:id")->execute(['id'=>$id]);
        json_out(['success'=>true]);
    }

    // MAINTENANCE summary
    if ($action === 'maintenance') {
        $st = $pdo->query("SELECT m.*, v.plate_no FROM maintenance_schedule m 
                           LEFT JOIN vehicles v ON v.id=m.vehicle_id 
                           ORDER BY m.scheduled_date DESC LIMIT 100");
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        json_out(['maintenance'=>$rows]);
    }

    // REPAIR summary
    if ($action === 'repairs') {
        $st = $pdo->query("SELECT r.*, v.plate_no FROM repair_logs r 
                           LEFT JOIN vehicles v ON v.id=r.vehicle_id 
                           ORDER BY r.log_date DESC LIMIT 100");
        $rows = $st->fetchAll(PDO::FETCH_ASSOC);
        json_out(['repairs'=>$rows]);
    }

    json_out(['error'=>'Unknown action'],404);

} catch (Exception $e) {
    json_out(['error'=>$e->getMessage()],500);
}
?>