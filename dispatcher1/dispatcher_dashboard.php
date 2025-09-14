<?php
// dispatcher_dashboard.php — ViaHale Dispatcher (Refactored UI Entry Point)

require_once __DIR__ . '/../includes/db_connect.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/configs.php';
require_once __DIR__ . '/utils.php';

require_role('dispatcher'); // Only dispatcher or admin1

// Ensure DB structure on entry (can be optimized to run only on deploy/admin for performance)
ensure_db_structure($pdo);

// Username for display in the topbar
$username = $_SESSION['username'] ?? 'Dispatcher';
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>ViaHale — Dispatcher</title>
<meta name="viewport" content="width=device-width,initial-scale=1">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600&family=Quicksand:wght@500;600&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://unpkg.com/leaflet/dist/leaflet.css"/>
<style>
/* You can extract this CSS into a separate .css file (e.g., style.css)
   and link it like: <link rel="stylesheet" href="style.css"/>
   For now, it's embedded but kept clean. */
:root{
  --vh-primary: <?php echo V_PRIMARY;?>;
  --vh-dark: <?php echo V_DARK;?>;
  --vh-accent: <?php echo V_ACCENT;?>;
  --font-h: 'Quicksand',sans-serif;
  --font-b: 'Poppins',sans-serif;
}
*{box-sizing:border-box}
body{margin:0;font-family:var(--font-b);background:#f7f7fb;color:#111}
.topbar{height:64px;background:linear-gradient(90deg,var(--vh-primary),var(--vh-accent));display:flex;align-items:center;justify-content:space-between;padding:0 18px;color:white}
.brand{display:flex;align-items:center;gap:12px}
.brand h1{font-family:var(--font-h);font-size:18px;margin:0}
#wrap{display:flex;height:calc(100vh - 64px)}
#sidebar{width:440px;background:white;border-right:1px solid #e6e6f0;padding:18px;overflow:auto}
#map{flex:1}
.section{margin-bottom:14px}
.btn{background:var(--vh-primary);color:white;padding:8px 12px;border-radius:12px;border:none;cursor:pointer;box-shadow:0 6px 14px rgba(101,50,201,0.12)}
.btn.ghost{background:transparent;color:var(--vh-dark);border:1px solid rgba(67,17,165,0.08);box-shadow:none}
.card{background:white;border-radius:12px;padding:12px;box-shadow:0 6px 16px rgba(66,11,145,0.06);border:1px solid #f0eff8}
input, textarea, select{width:100%;padding:8px;border-radius:10px;border:1px solid #e6e6f0;outline:none;font-family:var(--font-b)}
label{font-size:13px;color:#333;margin-bottom:6px;display:block}
.trip{padding:10px;border-radius:10px;border:1px solid #f0eef8;margin-bottom:10px;display:flex;justify-content:space-between;align-items:center}
.trip .left{max-width:68%}
.priority{background:linear-gradient(90deg,#fff7e6,#fff8f0);border-left:4px solid #ffb74d}
.driver-item{padding:8px;border-radius:10px;border:1px solid #f0eef8;margin-bottom:8px;display:flex;justify-content:space-between;align-items:center}
.modal-backdrop{position:fixed;inset:0;background:rgba(12,10,30,0.45);display:none;align-items:center;justify-content:center;z-index:999}
.modal{background:white;border-radius:14px;padding:18px;width:560px;max-width:96%;box-shadow:0 18px 40px rgba(67,17,165,0.12);transform:translateY(-8px);opacity:0;transition:all .18s ease}
.modal.show{transform:none;opacity:1}
.modal .modal-header{display:flex;justify-content:space-between;align-items:center;margin-bottom:8px}
.modal .modal-footer{display:flex;gap:8px;justify-content:flex-end;margin-top:12px}
.tag{display:inline-block;padding:6px 8px;border-radius:999px;background:#f3f0ff;color:var(--vh-dark);font-size:13px}
@media (max-width:900px){ #sidebar{width:360px} }
.vih-logout-btn{background-color:#6532C9;color:white;border:none;padding:6px 14px;font-size:13px;font-family:'Poppins',sans-serif;border-radius:10px;cursor:pointer;transition:background .3s ease, transform .2s ease}
.vih-logout-btn:hover{background-color:#4311A5;transform:scale(1.05)}
.small{font-size:12px;color:#666}
.badge{display:inline-block;padding:2px 8px;border-radius:999px;font-size:12px;border:1px solid #e7e3ff}
.badge-prio{background:#fff5e6}
.btn.selected {
  background: var(--vh-primary); /* Or a distinct selection color */
  color: white;
  box-shadow: 0 4px 10px rgba(101,50,201,0.2);
}
.btn.selected:hover {
  transform: translateY(-1px); /* Little lift on hover */
}
/* New CSS for toast notifications */
.toast-container {
    position: fixed;
    bottom: 20px;
    right: 20px;
    z-index: 1000;
}
.toast {
    background-color: #333;
    color: white;
    padding: 10px 15px;
    border-radius: 8px;
    margin-bottom: 10px;
    opacity: 0;
    transform: translateY(20px);
    transition: all 0.3s ease-out;
    box-shadow: 0 4px 12px rgba(0,0,0,0.2);
    display: flex;
    align-items: center;
    gap: 8px;
    max-width: 300px;
}
.toast.show {
    opacity: 1;
    transform: translateY(0);
}
.toast-icon {
    font-size: 1.2em;
    /* Basic icons for demonstration */
    display: inline-block;
    width: 20px;
    height: 20px;
    line-height: 20px;
    text-align: center;
    border-radius: 50%;
    background-color: #4CAF50; /* Green for success */
    color: white;
    font-weight: bold;
}
.toast.cancel-notification .toast-icon {
    background-color: #f44336; /* Red for cancellation */
}
.toast.shift-alert .toast-icon {
    background-color: #ff9800; /* Orange for warning */
}

/* New CSS for driver list filter and shift alert icon */
.driver-status-alert {
    color: #ff9800; /* Orange */
    font-weight: bold;
    margin-left: 5px;
}
.driver-status-alert::before {
    content: "⚠️";
    margin-right: 3px;
}
</style>
</head>
<body>
<div class="topbar">
  <div class="brand">
    <img src="../logo.png" alt="ViaHale Logo" style="height:40px;width:auto;display:block;">
    <div>
      <h1>ViaHale Dispatcher</h1>
      <div style="font-size:13px;opacity:0.9">Realtime dispatch console</div>
    </div>
  </div>
  <div style="display:flex;gap:12px;align-items:center">
    <button class="btn" id="newTripBtn">+ New Trip</button>
    <div style="color:white;font-size:14px">Logged in as <strong><?php echo htmlspecialchars($username); ?></strong></div>
    <a class="vih-logout-btn" href="/core1/logout.php" onclick="return confirm('Are you sure you want to log out?')">Logout</a>
  </div>
</div>

<div id="wrap">
  <div id="sidebar">
    <div class="section card" style="display:flex;justify-content:space-between;align-items:center">
      <div>
        <div class="tag">Live Map</div>
        <div class="small" style="margin-top:6px">Drivers & Trips update instantly</div>
      </div>
      <div><button class="btn ghost" id="refreshBtn">Refresh</button></div>
    </div>

    <div class="section">
      <h3 style="margin:6px 0 10px 0">Trips <span class="badge badge-prio">Priority first</span></h3>
      <div id="tripsList"></div>
    </div>

    <div class="section">
      <h3 style="margin:6px 0 10px 0">Available Drivers</h3>
      <!-- New search input for drivers -->
      <input id="driverSearchInput" placeholder="Search drivers..." style="margin-bottom: 10px;">
      <div id="driversList"></div>
    </div>

    <div class="section card">
      <h4 style="margin:0 0 8px 0">Customer Communication</h4>
      <label>Phone</label>
      <input id="sms_to" placeholder="09xxxxxxxxx">
      <label style="margin-top:8px">Message</label>
      <textarea id="sms_msg" rows="3" placeholder="Message to passenger..."></textarea>
      <div style="display:flex;gap:8px;margin-top:8px;justify-content:flex-end">
        <button class="btn ghost" id="smsBtn">Send (stub)</button>
      </div>
      <div id="smsResult" class="small" style="margin-top:8px"></div>
    </div>
  </div>

  <div id="map" style="height:calc(100vh - 64px)"></div>
</div>

<!-- Modals -->
<div id="modalBackdrop" class="modal-backdrop">
  <!-- New Trip -->
  <div id="newTripModal" class="modal" role="dialog" aria-modal="true" style="display:none">
    <div class="modal-header">
      <div>
        <strong style="font-family:var(--font-h)">Create New Trip</strong>
        <div class="small">Add pickup & dropoff and mark priority</div>
      </div>
      <button class="btn ghost" onclick="closeModal('newTripModal')">Close</button>
    </div>
    <div>
      <label>Passenger name</label>
      <input id="nt_passenger" placeholder="Passenger name">
      <label style="margin-top:8px">Customer phone</label>
      <input id="nt_contact" placeholder="09xxxxxxxxx">
      <label style="margin-top:8px">Origin address</label>
      <input id="nt_origin" placeholder="Address, city">
      <label style="margin-top:8px">Destination address</label>
      <input id="nt_destination" placeholder="Address, city">
      <label style="margin-top:8px"><input type="checkbox" id="nt_priority"> Mark as priority (urgent)</label>
      <div class="modal-footer">
        <button class="btn ghost" onclick="closeModal('newTripModal')">Cancel</button>
        <button class="btn" id="createTripConfirm">Create Trip</button>
      </div>
    </div>
  </div>

  <!-- Assign -->
  <div id="assignModal" class="modal" role="dialog" aria-modal="true" style="display:none">
    <div class="modal-header">
      <div>
        <strong style="font-family:var(--font-h)">Assign Driver</strong>
        <div id="assignTripLabel" class="small">Trip: —</div>
      </div>
      <button class="btn ghost" onclick="closeModal('assignModal')">Close</button>
    </div>
    <div>
      <div style="display:flex;gap:8px;margin-bottom:8px">
        <input id="assign_search" placeholder="Search driver by name or phone">
        <button class="btn ghost" id="refreshDriversBtn">Refresh</button>
      </div>
      <div style="display:flex;gap:10px">
        <div style="flex:1">
          <div class="small">Suggested</div>
          <div id="suggestedDriverBox" style="margin-top:8px"></div>
        </div>
        <div style="flex:1">
          <div class="small">All Available</div>
          <div id="allDriversBox" style="margin-top:8px;max-height:220px;overflow:auto"></div>
        </div>
      </div>
      <div class="modal-footer" style="margin-top:12px">
        <button class="btn ghost" onclick="closeModal('assignModal')">Cancel</button>
        <button class="btn" id="assignConfirmBtn">Assign Driver</button>
      </div>
    </div>
  </div>
</div>

<!-- Toast Notification Container -->
<div id="toastContainer" class="toast-container"></div>


<script src="https://unpkg.com/leaflet/dist/leaflet.js"></script>
<script src="https://cdn.socket.io/4.7.5/socket.io.min.js"></script>
<script>
    // Pass PHP config variables to JavaScript
    const API_ENDPOINT = 'api.php'; // Updated to point to the new API file
    const SOCKET_IO_URL = <?php echo json_encode(SOCKET_IO_URL); ?>;
    const PRIMARY_COLOR = <?php echo json_encode(V_PRIMARY); ?>; // Renamed to avoid conflict with JS variable
</script>
<script src="script.js"></script> <!-- Your new external JavaScript file -->
</body>
</html>