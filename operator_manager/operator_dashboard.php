<?php
require_once __DIR__ . '/../includes/db_connect.php';   
require_once __DIR__ . '/../includes/auth.php';
require_role('admin1'); // Operator Manager access
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>ViaHale — Operator Manager Dashboard</title>
  <meta name="viewport" content="width=device-width,initial-scale=1">
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
  <link href="https://cdn.datatables.net/1.13.6/css/dataTables.bootstrap5.min.css" rel="stylesheet">
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <script type="module" src="https://unpkg.com/ionicons@7.1.0/dist/ionicons/ionicons.esm.js"></script>
  <script nomodule src="https://unpkg.com/ionicons@7.1.0/dist/ionicons/ionicons.js"></script>
  <style>
    body {
      font-family: 'QuickSand', 'Poppins', Arial, sans-serif;
      background: #fafbfc;
      color: #22223b;
      font-size: 16px;
    }
    .sidebar {
      background: #181818ff;
      color: #fff;
      min-height: 100vh;
      border: none;
      width: 220px;
      position: fixed;
      left: 0;
      top: 0;
      z-index: 1040;
      transition: left 0.3s;
      overflow-y: auto;
      padding: 1.5rem 0.3rem 1.5rem 0.3rem;
      scrollbar-width: none;
      height: 100vh;
      -ms-overflow-style: none;
    }
    .sidebar::-webkit-scrollbar { display: none; }
    .sidebar a, .sidebar button {
      color: #bfc7d1;
      background: none;
      border: none;
      font-size: 1rem;
      padding: 0.55rem 0.9rem;
      border-radius: 8px;
      display: flex;
      align-items: center;
      gap: 0.7rem;
      margin-bottom: 0.1rem;
      transition: background 0.2s, color 0.2s;
      width: 100%;
      text-align: left;
      white-space: nowrap;
      font-weight: 500;
    }
    .sidebar a.active,
    .sidebar a:hover,
    .sidebar button.active,
    .sidebar button:hover {
      background: linear-gradient(90deg, #9A66ff 0%, #4311a5 100%);
      color: #fff;
    }
    .sidebar hr {
      border-top: 1px solid #232a43;
      margin: 0.7rem 0;
    }
    .sidebar .nav-link ion-icon {
      font-size: 1.2rem;
      margin-right: 0.3rem;
    }
    .main-content {
      margin-left: 220px;
      padding: 2.5rem 2.5rem 2.5rem 2.5rem;
      background: #fff;
      min-height: 100vh;
    }
    .vih-logout-btn{background-color:#6532C9;color:white;border:none;padding:8px 18px;font-size:15px;font-family:'Poppins',sans-serif;border-radius:10px;cursor:pointer;transition:background .3s ease, transform .2s ease}
    .vih-logout-btn:hover{background-color:#4311A5;transform:scale(1.05)}
    .card {
      background: #fff;
      color: #22223b;
      border: 1px solid #e0e7ff;
      border-radius: 18px;
      box-shadow: 0 2px 8px rgba(140, 140, 200, 0.07);
      margin-bottom: 1.5rem;
    }
    .card h4, .card h5, .card h6 { color: #4311a5; font-weight: 700; }
    .table {
      font-size: 0.98rem;
      color: #22223b;
      background: #fff;
    }
    .table th {
      color: #6532c9;
      font-weight: 600;
      border: none;
      background: #f3f0ff;
    }
    .table td {
      border: none;
      background: #fff;
    }
    .badge-ok{background:#22c55e;}
    .badge-warn{background:#f59e0b;}
    .badge-bad{background:#ef4444;}
    @media (max-width: 900px) {
      .sidebar { left: -220px; width: 180px; }
      .sidebar.show { left: 0; }
      .main-content { margin-left: 0; padding: 1rem 0.5rem 1rem 0.5rem; }
    }
    @media (max-width: 700px) {
      .sidebar { width: 100vw; left: -100vw; }
      .sidebar.show { left: 0; }
      .main-content { padding: 0.3rem 0.1rem; }
    }
    @media (min-width: 1400px) {
      .sidebar { width: 260px; padding: 2rem 1rem 2rem 1rem; }
      .main-content { margin-left: 260px; padding: 2.5rem 2.5rem 2.5rem 2.5rem; }
    }
  </style>
</head>
<body>
<div class="container-fluid p-0">
  <div class="row g-0">

    <!-- Sidebar -->
    <div class="sidenav col-auto p-0">
      <div class="sidebar d-flex flex-column justify-content-between shadow-sm border-end">
        <div>
         <div class="d-flex justify-content-center align-items-center mb-5 mt-3">
    <img src="../logo1.png" class="img-fluid me-2" style="max-width: 200px; height: auto;" alt="Logo">
</div>
          <div class="mb-4">
            <h6 class="text-uppercase mb-2">Main</h6>
            <nav class="nav flex-column">
              <a class="nav-link active" href="#" data-section="drivers"><ion-icon name="car-outline"></ion-icon>Drivers</a>
              <a class="nav-link" href="#" data-section="trips"><ion-icon name="navigate-outline"></ion-icon>Trips</a>
              <a class="nav-link" href="#" data-section="fleet"><ion-icon name="bus-outline"></ion-icon>Fleet</a>
              <a class="nav-link" href="#" data-section="supplies"><ion-icon name="cube-outline"></ion-icon>Supplies</a>
              <a class="nav-link" href="#" data-section="approvals"><ion-icon name="checkmark-done-outline"></ion-icon>Approvals & Incidents</a>
              <a class="nav-link" href="#" data-section="reports"><ion-icon name="document-text-outline"></ion-icon>Reports</a>
            </nav>
          </div>
        </div>
        <div class="p-3 border-top mb-2">
          <a class="nav-link text-danger" href="../logout.php" onclick="return confirm('Are you sure you want to log out?')">
              <ion-icon name="log-out-outline" style="vertical-align:middle;margin-right:4px;"></ion-icon>Logout
          </a>
        </div>
      </div>
    </div>

    <!-- Main Content -->
    <div class="col main-content">
      <!-- Improved Dashboard Header -->
      <div class="card mb-4 shadow-sm border-0" style="background:linear-gradient(90deg,#f3f0ff 0%,#fff 100%);border-radius:18px;">
        <div class="d-flex justify-content-between align-items-center p-4">
          <div class="d-flex align-items-center gap-3">
            <div>
              <h2 class="mb-0" style="font-weight:700;color:#6532c9;font-size:2rem;">Operator Manager Dashboard</h2>
              <div class="text-muted" style="font-size:1rem;">Welcome back, <span style="color:#4311a5;font-weight:600"><?=htmlspecialchars($username)?></span></div>
            </div>
          </div>
          <div class="d-flex align-items-center gap-3">
            <div class="d-flex align-items-center gap-2">
              <ion-icon name="person-circle-outline" style="font-size:2.2rem;color:#4311a5;"></ion-icon>
              <span style="font-weight:600;color:#4311a5;"><?=htmlspecialchars($username)?></span>
            </div>
          </div>
        </div>
      </div>

      <!-- Section: Drivers -->
      <section id="section-drivers" class="dashboard-section">
        <div class="card p-3 mb-3">
          <h4>Driver Oversight</h4>
          <table id="driverTable" class="table table-striped table-sm w-100">
            <thead><tr><th>ID</th><th>Name</th><th>Phone</th><th>Status</th><th>License Expiry</th><th>Rating</th><th>Trips</th></tr></thead>
            <tbody></tbody>
          </table>
        </div>
      </section>

      <!-- Section: Trips -->
      <section id="section-trips" class="dashboard-section" style="display:none">
        <div class="row">
          <div class="col-md-8">
            <div class="card p-3 mb-3">
              <h4>Trip & Dispatch Monitoring</h4>
              <table id="tripTable" class="table table-striped table-sm w-100">
                <thead>
                  <tr>
                    <th>ID</th>
                    <th>Driver</th>
                    <th>Passenger</th>
                    <th>Status</th>
                    <th>Origin</th>
                    <th>Destination</th>
                    <th>Scheduled Time</th>
                  </tr>
                </thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
          <div class="col-md-4">
            <div class="card p-3">
              <h5>Trip Success Rate</h5>
              <canvas id="tripChart" height="200"></canvas>
            </div>
          </div>
        </div>
      </section>

      <!-- Section: Fleet -->
      <section id="section-fleet" class="dashboard-section" style="display:none">
        <div class="row">
          <div class="col-md-8">
            <div class="card p-3 mb-3">
              <h4>Fleet Utilization & Maintenance</h4>
              <table id="fleetTable" class="table table-striped table-sm w-100">
                <thead><tr><th>ID</th><th>Plate</th><th>Model</th><th>Status</th><th>Mileage</th></tr></thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
          <div class="col-md-4">
            <div class="card p-3">
              <h5>Utilization</h5>
              <canvas id="fleetChart" height="200"></canvas>
            </div>
          </div>
        </div>
      </section>

      <!-- Section: Supplies -->
      <section id="section-supplies" class="dashboard-section" style="display:none">
        <div class="row">
          <div class="col-md-8">
            <div class="card p-3 mb-3">
              <h4>Supplies & Consumables</h4>
              <table id="supTable" class="table table-striped table-sm w-100">
                <thead><tr><th>Item</th><th>Stock</th><th>Unit</th><th>Critical?</th></tr></thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
          <div class="col-md-4">
            <div class="card p-3">
              <h5>Top 5 Requested</h5>
              <canvas id="supChart" height="200"></canvas>
            </div>
          </div>
        </div>
      </section>

      <!-- Section: Approvals -->
      <section id="section-approvals" class="dashboard-section" style="display:none">
        <div class="row">
          <div class="col-md-6">
            <div class="card p-3 mb-3">
              <h4>Expense Approvals</h4>
              <table id="approvalsTable" class="table table-striped table-sm w-100">
                <thead><tr><th>ID</th><th>Type</th><th>Amount</th><th>Status</th></tr></thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
          <div class="col-md-6">
            <div class="card p-3">
              <h4>Incident Reports</h4>
              <table id="incidentTable" class="table table-striped table-sm w-100">
                <thead><tr><th>ID</th><th>Driver</th><th>Type</th><th>Status</th></tr></thead>
                <tbody></tbody>
              </table>
            </div>
          </div>
        </div>
      </section>

      <!-- Section: Reports -->
      <section id="section-reports" class="dashboard-section" style="display:none">
        <div class="card p-3">
          <h4>Operations Reports</h4>
          <div class="d-flex gap-2 mb-3">
            <select id="reportRange" class="form-select w-auto">
              <option value="daily">Daily</option>
              <option value="weekly">Weekly</option>
              <option value="monthly">Monthly</option>
            </select>
            <button class="btn btn-primary" onclick="window.location='export_summary.php'">Download Summary</button>
          </div>
          <div class="row text-center">
            <div class="col-md-3"><div class="card p-2"><h6>Drivers</h6><div id="rDrivers">0</div></div></div>
            <div class="col-md-3"><div class="card p-2"><h6>Trips</h6><div id="rTrips">0</div></div></div>
            <div class="col-md-3"><div class="card p-2"><h6>Fleet Utilization</h6><div id="rFleet">0%</div></div></div>
            <div class="col-md-3"><div class="card p-2"><h6>Supplies Issued</h6><div id="rSup">0</div></div></div>
          </div>
        </div>
      </section>
    </div>
  </div>
</div>

<!-- Scripts -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/jquery.dataTables.min.js"></script>
<script src="https://cdn.datatables.net/1.13.6/js/dataTables.bootstrap5.min.js"></script>
<script>
let tripChart, fleetChart, supChart;

// Sidebar navigation logic
document.querySelectorAll('.sidebar a[data-section]').forEach(link => {
  link.addEventListener('click', function(e) {
    e.preventDefault();
    document.querySelectorAll('.sidebar a[data-section]').forEach(a => a.classList.remove('active'));
    this.classList.add('active');
    document.querySelectorAll('.dashboard-section').forEach(sec => sec.style.display = 'none');
    const secId = 'section-' + this.getAttribute('data-section');
    const sec = document.getElementById(secId);
    if (sec) sec.style.display = '';
  });
});

// Init DataTables
function initTables(){
  $('#driverTable').DataTable({destroy:true,data:[],columns:[
    {data:'id'},{data:'name'},{data:'phone'},
    {data:'status',render:s=>`<span class="badge ${s==='active'?'bg-success':'bg-secondary'}">${s}</span>`},
    {data:'license_expiry',render:d=>licenseBadge(d)},
    {data:'rating'},{data:'trips'}
  ]});

  $('#tripTable').DataTable({
    destroy:true,
    data:[],
    columns:[
      {data:'id'},
      {data:'driver_name', defaultContent:''},
      {data:'passenger_name', defaultContent:''},
      {data:'status'},
      {data:'origin', defaultContent:''},
      {data:'destination', defaultContent:''},
      {data:'scheduled_time', defaultContent:''}
    ]
  });

  $('#fleetTable').DataTable({destroy:true,data:[],columns:[
    {data:'id'},{data:'plate_no'},{data:'model'},
    {data:'status',render:s=>fleetBadge(s)},{data:'mileage'}
  ]});

  $('#supTable').DataTable({destroy:true,data:[],columns:[
    {data:'item'},{data:'stock'},{data:'unit'},
    {data:'critical',render:c=>c?'<span class="badge bg-danger">Yes</span>':'No'}
  ]});

  $('#approvalsTable').DataTable({destroy:true,data:[],columns:[
    {data:'id'},{data:'type'},{data:'amount'},{data:'status'}
  ]});
  $('#incidentTable').DataTable({destroy:true,data:[],columns:[
    {data:'id'},{data:'driver'},{data:'type'},{data:'status'}
  ]});
}

function licenseBadge(d){
  if(!d) return '';
  let exp=new Date(d),now=new Date(),diff=(exp-now)/(1000*3600*24);
  let cls=diff<0?'badge-bad':diff<30?'badge-warn':'badge-ok';
  return `<span class="badge ${cls}">${d}</span>`;
}
function fleetBadge(s){
  if(s==='active') return '<span class="badge bg-success">Active</span>';
  if(s==='idle') return '<span class="badge bg-secondary">Idle</span>';
  if(s==='repair') return '<span class="badge bg-danger">Under Repair</span>';
  return s;
}

// Fetch APIs
async function loadAll(){
  $.getJSON('api_drivers.php', r=>{
    $('#driverTable').DataTable().clear().rows.add(r.drivers||[]).draw();
  });
  $.getJSON('api_trips.php', r=>{
    $('#tripTable').DataTable().clear().rows.add(r.trips||[]).draw();
    drawTripChart(r.stats);
  });
  $.getJSON('api_fleet.php', r=>{
    $('#fleetTable').DataTable().clear().rows.add(r.vehicles||[]).draw();
    drawFleetChart(r.utilization);
  });
  $.getJSON('api_supplies.php', r=>{
    $('#supTable').DataTable().clear().rows.add(r.supplies||[]).draw();
    drawSupChart(r.top||[]);
  });
  $.getJSON('api_approvals.php', r=>{
    $('#approvalsTable').DataTable().clear().rows.add(r.approvals||[]).draw();
    $('#incidentTable').DataTable().clear().rows.add(r.incidents||[]).draw();
  });
  $.getJSON('api_reports.php?range='+$('#reportRange').val(), r=>{
    $('#rDrivers').text(r.drivers);$('#rTrips').text(r.trips);
    $('#rFleet').text(r.fleet+'%');$('#rSup').text(r.supplies);
  });
}

// Charts
function drawTripChart(stats){
  if(tripChart) tripChart.destroy();
  tripChart=new Chart(document.getElementById('tripChart'),{
    type:'doughnut',
    data:{labels:['Completed','Cancelled'],
    datasets:[{data:[stats.completed,stats.cancelled],backgroundColor:['#22c55e','#ef4444']}]}
  });
}
function drawFleetChart(u){
  if(fleetChart) fleetChart.destroy();
  fleetChart=new Chart(document.getElementById('fleetChart'),{
    type:'pie',
    data:{labels:['Active','Idle','Repair'],
    datasets:[{data:[u.active,u.idle,u.repair],backgroundColor:['#22c55e','#9aa3bd','#ef4444']}]}
  });
}
function drawSupChart(top){
  if(supChart) supChart.destroy();
  supChart=new Chart(document.getElementById('supChart'),{
    type:'bar',
    data:{labels:top.map(x=>x.item),datasets:[{data:top.map(x=>x.count),backgroundColor:'#9A66FF'}]}
  });
}

$(document).ready(function(){
  initTables();
  loadAll();
  setInterval(loadAll,5000); // auto-refresh
});
</script>
</body>
</html>
