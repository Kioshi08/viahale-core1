<?php
// api_approvals.php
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
    // list approvals + incident reports
    if ($action === 'list') {
        try { $pdo->query("SELECT 1 FROM approvals LIMIT 1"); } catch (Exception $e) { $approvals = []; }
        $approvals = [];
        try {
            $approvals = $pdo->query("SELECT a.*, IFNULL(a.decided_at,'') decided_at FROM approvals a ORDER BY a.requested_at DESC LIMIT 500")->fetchAll(PDO::FETCH_ASSOC);
        } catch (Exception $e) {}
        // incidents
        $incidents = [];
        try { $incidents = $pdo->query("SELECT di.*, COALESCE(d.name, CONCAT(dp.first_name,' ',dp.last_name)) driver_name FROM driver_incidents di LEFT JOIN drivers d ON d.id=di.driver_id LEFT JOIN driver_profiles dp ON dp.driver_id = di.driver_id ORDER BY di.reported_at DESC LIMIT 500")->fetchAll(PDO::FETCH_ASSOC); } catch (Exception $e) {}
        json_out(['approvals'=>$approvals,'incidents'=>$incidents]);
    }

    // decide
    if ($action === 'decide' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $id = (int)($b['id'] ?? 0);
        $decision = $b['decision'] ?? '';
        if (!$id || !in_array($decision, ['approved','rejected'], true)) json_out(['error'=>'invalid'],400);
        $pdo->prepare("UPDATE approvals SET status=:s, decided_by=:u, decided_at=NOW() WHERE id=:id")->execute(['s'=>$decision,'u'=>$_SESSION['username'] ?? 'system','id'=>$id]);
        json_out(['success'=>true]);
    }

    // fetch single approval
    if ($action === 'get' && isset($_GET['id'])) {
        $id = (int)$_GET['id'];
        $st = $pdo->prepare("SELECT * FROM approvals WHERE id=:id LIMIT 1");
        $st->execute(['id'=>$id]);
        $a = $st->fetch(PDO::FETCH_ASSOC);
        if (!$a) json_out(['error'=>'not found'],404);
        json_out(['approval'=>$a]);
    }

    // create approval (helper)
    if ($action === 'create' && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $b = json_decode(file_get_contents('php://input'), true) ?: [];
        $etype = $b['entity_type'] ?? null;
        $eid = (int)($b['entity_id'] ?? 0);
        $amount = (float)($b['amount'] ?? 0);
        if (!$etype || !$eid || $amount <= 0) json_out(['error'=>'entity_type, entity_id, amount required'],400);
        $pdo->prepare("INSERT INTO approvals (entity_type, entity_id, amount, requested_by, requested_at) VALUES (:et,:eid,:amt,:by,NOW())")->execute(['et'=>$etype,'eid'=>$eid,'amt'=>$amount,'by'=>$_SESSION['username'] ?? 'system']);
        json_out(['success'=>true,'id'=>$pdo->lastInsertId()]);
    }

    json_out(['error'=>'Unknown action'],404);

} catch (Exception $e) {
    json_out(['error'=>$e->getMessage()],500);
}
?>