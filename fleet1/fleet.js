// core1/fleet/js/fleet_dashboard.js
const API_URL = 'api.php'; // API endpoint relative to the current directory

async function api(action, opts = {}) {
  const url = `${API_URL}?action=${encodeURIComponent(action)}`;
  const res = await fetch(url, {
    method: opts.body ? 'POST' : 'GET',
    headers: opts.body ? { 'Content-Type': 'application/json' } : {},
    body: opts.body ? JSON.stringify(opts.body) : undefined,
  });
  if (!res.ok) {
    const errorData = await res.json().catch(() => ({ error: 'Unknown API error' }));
    throw new Error(errorData.error || `API error: ${res.status}`);
  }
  return res.json();
}

function el(tag, attrs = {}, ...kids) {
  const e = document.createElement(tag);
  for (const k in attrs) {
    if (k === 'html') e.innerHTML = attrs[k];
    else e.setAttribute(k, attrs[k]);
  }
  for (const c of kids) e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
  return e;
}

async function loadOverview() {
  const box = document.getElementById('overviewBoxes');
  box.innerHTML = '';
  try {
    const o = await api('overview');
    const v = o.vehicles || {};
    const cards = [
      { label: 'Vehicles', value: v.total || 0, sub: `In use ${v.in_use || 0} • Maint ${v.maintenance || 0} • Avail ${v.available || 0}` },
      { label: 'Upcoming Maint', value: (o.upcoming || []).length, sub: 'Next scheduled' },
      { label: 'Cost points', value: (o.cost_trend || []).length, sub: '6 months trend' },
    ];
    for (const c of cards) {
      const card = el(
        'div',
        { style: 'background:linear-gradient(180deg, rgba(255,255,255,0.02), rgba(255,255,255,0.01)); padding:12px;border-radius:8px;min-width:200px' },
        el('div', { style: 'font-size:22px;font-weight:700' }, String(c.value)),
        el('div', { class: 'small' }, c.label),
        el('div', { class: 'small', style: 'margin-top:6px;color:rgba(255,255,255,0.6)' }, c.sub)
      );
      box.appendChild(card);
    }
  } catch (e) {
    box.append(el('div', {}, 'Error loading overview: ' + e.message));
    console.error(e);
  }
}

let vehicles = [];
async function loadVehicles() {
  const tb = document.querySelector('#vehTable tbody');
  tb.innerHTML = '';
  try {
    const r = await api('vehicles');
    vehicles = r.vehicles || [];
    for (const v of vehicles) {
      const tr = el(
        'tr',
        {},
        el('td', {}, v.plate_no),
        el('td', {}, v.model || ''),
        el('td', {}, v.status || ''),
        el('td', {}, v.make_year || ''),
        el('td', { class: 'right' }, String(v.pending_maint || 0))
      );
      tb.appendChild(tr);
    }
    // fill selects
    const msVehicle = document.getElementById('msVehicle');
    msVehicle.innerHTML = '';
    msVehicle.appendChild(el('option', { value: '' }, 'Select Vehicle'));
    const rpVehicle = document.getElementById('rpVehicle');
    rpVehicle.innerHTML = '';
    rpVehicle.appendChild(el('option', { value: '' }, 'Select Vehicle'));
    const fuelVehicle = document.getElementById('fuelVehicle');
    fuelVehicle.innerHTML = '';
    fuelVehicle.appendChild(el('option', { value: '' }, 'Select Vehicle'));
    const vsel = document.getElementById('supVehicle');
    vsel.innerHTML = '';
    vsel.appendChild(el('option', { value: '' }, 'Select Vehicle (optional)')); // Add default for supplies
    for (const v of vehicles) {
      const opt = el('option', { value: v.id }, v.plate_no);
      msVehicle.appendChild(opt.cloneNode(true));
      rpVehicle.appendChild(opt.cloneNode(true));
      fuelVehicle.appendChild(opt.cloneNode(true));
      vsel.appendChild(opt.cloneNode(true));
    }
  } catch (e) {
    alert('Error loading vehicles: ' + e.message);
    console.error(e);
  }
}

async function loadMaintenance() {
  const tb = document.querySelector('#msTable tbody');
  tb.innerHTML = '';
  try {
    const r = await api('maintenance_list');
    (r.maintenance || []).forEach((m) => {
      const status = el('span', { class: 'tag' }, m.status);
      const auto = m.auto_generated ? 'Yes' : 'No';
      const actions = el('div', {});
      actions.appendChild(button('Done', () => updateMaintenance(m.id, 'done')));
      actions.appendChild(button('Missed', () => updateMaintenance(m.id, 'missed')));
      actions.appendChild(button('Cancel', () => updateMaintenance(m.id, 'cancelled')));
      tb.appendChild(
        el(
          'tr',
          {},
          el('td', {}, m.scheduled_date),
          el('td', {}, m.plate_no),
          el('td', {}, m.type || ''),
          el('td', {}, status),
          el('td', {}, auto),
          el('td', {}, actions)
        )
      );
    });
  } catch (e) {
    alert('Error loading maintenance: ' + e.message);
    console.error(e);
  }
}

function button(txt, fn) {
  const b = el('button', { class: 'btn ghost', type: 'button' }, txt);
  b.addEventListener('click', fn);
  return b;
}

async function createMaintenance() {
  const vehicle_id = +document.getElementById('msVehicle').value;
  const scheduled_date = document.getElementById('msDate').value;
  const type = document.getElementById('msType').value.trim();
  const notes = document.getElementById('msNotes').value.trim();
  try {
    const r = await api('maintenance_create', { body: { vehicle_id, scheduled_date, type, notes } });
    if (r.success) {
      document.getElementById('msNotes').value = '';
      document.getElementById('msType').value = '';
      document.getElementById('msDate').value = ''; // Clear date after submission
      document.getElementById('msVehicle').value = ''; // Clear vehicle selection
      loadMaintenance();
      loadOverview();
      loadAlerts(); // Refresh alerts after creating new maintenance
    } else alert(r.error || 'Failed to create maintenance');
  } catch (e) {
    alert('Error creating maintenance: ' + e.message);
    console.error(e);
  }
}

async function updateMaintenance(id, status) {
  try {
    const r = await api('maintenance_update_status', { body: { id, status } });
    if (r.success) {
      loadMaintenance();
      loadOverview();
      loadAlerts(); // Refresh alerts as status changed
    } else alert(r.error || 'Failed to update status');
  } catch (e) {
    alert('Error updating maintenance status: ' + e.message);
    console.error(e);
  }
}

async function loadRepairs() {
  const tb = document.querySelector('#rpTable tbody');
  tb.innerHTML = '';
  try {
    const r = await api('repairs_list');
    (r.repairs || []).forEach((x) => {
      tb.appendChild(
        el(
          'tr',
          {},
          el('td', {}, (x.log_date || '').replace('T', ' ')),
          el('td', {}, x.plate_no || ''),
          el('td', {}, x.description || ''),
          el('td', { class: 'right' }, (parseFloat(x.cost) || 0).toFixed(2)),
          el('td', {}, x.parts_used || ''),
          el('td', {}, x.next_replacement_date || '')
        )
      );
    });
  } catch (e) {
    alert('Error loading repairs: ' + e.message);
    console.error(e);
  }
}

async function createRepair() {
  const vehicle_id = +document.getElementById('rpVehicle').value;
  const log_date = document.getElementById('rpDate').value;
  const description = document.getElementById('rpDesc').value.trim();
  const cost = parseFloat(document.getElementById('rpCost').value || '0');
  const performed_by = document.getElementById('rpBy').value.trim();
  const parts_used = document.getElementById('rpParts').value.trim();
  const part_lifespan_months = parseInt(document.getElementById('rpLife').value || '0', 10) || null;
  try {
    const r = await api('repairs_create', {
      body: { vehicle_id, log_date, description, cost, performed_by, parts_used, part_lifespan_months },
    });
    if (r.success) {
      document.getElementById('rpDesc').value = '';
      document.getElementById('rpCost').value = '';
      document.getElementById('rpBy').value = '';
      document.getElementById('rpParts').value = '';
      document.getElementById('rpLife').value = '';
      document.getElementById('rpVehicle').value = ''; // Clear vehicle selection
      // Set default date/time again
      const now = new Date();
      document.getElementById('rpDate').value = new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 16);

      loadRepairs();
      loadAnalytics();
    } else alert(r.error || 'Failed to create repair');
  } catch (e) {
    alert('Error creating repair: ' + e.message);
    console.error(e);
  }
}

// Fuel
async function loadFuel() {
  const tb = document.querySelector('#fuelTable tbody');
  tb.innerHTML = '';
  try {
    const r = await api('fuel_list');
    (r.fuel || []).forEach((f) => {
      tb.appendChild(
        el(
          'tr',
          {},
          el('td', {}, f.refuel_date || f.created_at),
          el('td', {}, f.plate_no || ''),
          el('td', {}, f.driver_name || ''),
          el('td', {}, (parseFloat(f.liters) || 0).toFixed(2)),
          el('td', { class: 'right' }, (parseFloat(f.cost) || 0).toFixed(2)),
          el('td', {}, f.odometer || '')
        )
      );
    });
    // fill drivers select
    const drvSel = document.getElementById('fuelDriver');
    drvSel.innerHTML = '';
    drvSel.appendChild(el('option', { value: '' }, 'Driver (optional)'));
    const dres = await api('drivers_min'); // Using the new API call
    if (dres && dres.drivers) {
      dres.drivers.forEach((d) => drvSel.appendChild(el('option', { value: d.id }, d.name)));
    }
  } catch (e) {
    alert('Error loading fuel logs or drivers: ' + e.message);
    console.error(e);
  }
}

async function createFuel() {
  const vehicle_id = +document.getElementById('fuelVehicle').value;
  const driver_id = +document.getElementById('fuelDriver').value || null;
  const liters = parseFloat(document.getElementById('fuelLiters').value || '0');
  const cost = parseFloat(document.getElementById('fuelCost').value || '0');
  const odometer = document.getElementById('fuelOdo').value ? parseInt(document.getElementById('fuelOdo').value, 10) : null;
  const refuel_date = document.getElementById('fuelDate').value;
  try {
    const r = await api('fuel_create', { body: { vehicle_id, driver_id, liters, cost, odometer, refuel_date } });
    if (r.success) {
      document.getElementById('fuelLiters').value = '';
      document.getElementById('fuelCost').value = '';
      document.getElementById('fuelOdo').value = '';
      document.getElementById('fuelVehicle').value = ''; // Clear vehicle selection
      document.getElementById('fuelDriver').value = ''; // Clear driver selection
      document.getElementById('fuelDate').value = new Date().toISOString().slice(0, 10); // Reset date

      loadFuel();
      loadAnalytics();
    } else alert(r.error || 'Failed to create fuel log');
  } catch (e) {
    alert('Error creating fuel log: ' + e.message);
    console.error(e);
  }
}

async function loadAnalytics() {
  const ct = document.querySelector('#costTable tbody');
  ct.innerHTML = '';
  const repl = document.querySelector('#replTable tbody');
  repl.innerHTML = '';
  const eT = document.querySelector('#effTable tbody');
  eT.innerHTML = '';

  try {
    const r = await api('analytics');
    // cost
    (r.cost || []).forEach((c) => {
      ct.appendChild(
        el(
          'tr',
          {},
          el('td', {}, c.plate_no),
          el('td', {}, c.ym),
          el('td', { class: 'right' }, (parseFloat(c.total_cost) || 0).toFixed(2))
        )
      );
    });

    // replacements
    (r.replacements || []).forEach((y) => {
      const status = (() => {
        if (!y.next_replacement_date) return '—';
        const d = new Date(y.next_replacement_date + 'T00:00:00');
        const today = new Date();
        today.setHours(0, 0, 0, 0);
        if (d < today) return 'Overdue';
        const days = (d - today) / 86400000;
        if (days <= 14) return 'Due soon';
        return 'OK';
      })();
      const cls = status === 'Overdue' ? 'bad' : status === 'Due soon' ? 'warn' : 'ok';
      repl.appendChild(
        el(
          'tr',
          {},
          el('td', {}, y.plate_no || ''),
          el('td', {}, y.parts_used || ''),
          el('td', {}, (y.log_date || '').split(' ')[0] || ''),
          el('td', {}, y.part_lifespan_months ? y.part_lifespan_months + ' mo' : '—'),
          el('td', {}, y.next_replacement_date || '—'),
          el('td', { class: cls }, status)
        )
      );
    });

    // fuel efficiency
    const effRes = await api('fuel_efficiency');
    (effRes.eff || []).forEach((rw) => {
      eT.appendChild(
        el(
          'tr',
          {},
          el('td', {}, rw.plate_no || ''),
          el('td', {}, rw.avg_kmpl === null ? '—' : rw.avg_kmpl.toFixed(2)),
          el('td', {}, rw.latest_kmpl === null ? '—' : rw.latest_kmpl.toFixed(2))
        )
      );
    });
  } catch (e) {
    alert('Error loading analytics: ' + e.message);
    console.error(e);
  }
}

// Supplies integration
async function loadSupplies() {
  const tb = document.querySelector('#supTable tbody');
  tb.innerHTML = '';
  const sel = document.getElementById('supItem');
  sel.innerHTML = '';
  sel.appendChild(el('option', { value: '' }, 'Select Item')); // Default option for supplies
  try {
    const r = await api('supplies_list');
    (r.supplies || []).forEach((s) => {
      tb.appendChild(
        el(
          'tr',
          {},
          el('td', {}, s.item_name ? String(s.item_name) : ''),
          el('td', {}, s.stock !== undefined && s.stock !== null ? String(s.stock) : ''),
          el('td', {}, s.unit ? String(s.unit) : ''),
          el('td', {}, s.unit_cost !== undefined && s.unit_cost !== null ? Number(s.unit_cost).toFixed(2) : '—')
        )
      );
      sel.appendChild(el('option', { value: s.item_id }, s.item_name ? String(s.item_name) : ''));
    });
    // fill vehicles for request (if not already loaded by loadVehicles)
    const vsel = document.getElementById('supVehicle');
    if (vsel.options.length <= 1 && vehicles.length > 0) { // Check if only default option or empty
        vehicles.forEach(v=>vsel.appendChild(el('option',{value:v.id},v.plate_no)));
    }
  } catch (e) {
    alert('Error loading supplies: ' + e.message);
    console.error(e);
  }
}

async function requestSupply() {
  const item_id = +document.getElementById('supItem').value;
  const quantity = +document.getElementById('supQty').value;
  const notes = document.getElementById('supNotes').value.trim();
  const vehicle_id = +document.getElementById('supVehicle').value || null; // Can be optional
  const resultDiv = document.getElementById('supReqResult');
  resultDiv.innerText = ''; // Clear previous message

  if (!item_id || quantity <= 0) {
    resultDiv.innerText = 'Please select an item and enter a positive quantity.';
    resultDiv.style.color = 'var(--bad)';
    return;
  }

  try {
    const r = await api('request_supply', { body: { item_id, quantity, notes, vehicle_id } });
    if (r.success) {
      resultDiv.innerText = 'Request submitted!';
      resultDiv.style.color = 'var(--ok)';
      // Clear inputs after successful request
      document.getElementById('supItem').value = '';
      document.getElementById('supQty').value = '';
      document.getElementById('supNotes').value = '';
      document.getElementById('supVehicle').value = '';
      loadSupplies(); // Refresh supplies table to reflect any stock changes (if API supported it)
    } else {
      resultDiv.innerText = r.error || 'Failed to submit request';
      resultDiv.style.color = 'var(--bad)';
    }
  } catch (e) {
    resultDiv.innerText = 'Error submitting supply request: ' + e.message;
    resultDiv.style.color = 'var(--bad)';
    console.error(e);
  }
}

// Preventive Maintenance Alerts
async function loadAlerts() {
  const tb = document.querySelector('#alertTable tbody');
  tb.innerHTML = '';
  try {
    const r = await api('maintenance_alerts');
    (r.alerts || []).forEach((a) => {
      const alertDate = new Date(a.scheduled_date + 'T00:00:00');
      const today = new Date();
      today.setHours(0, 0, 0, 0);
      const diffTime = alertDate.getTime() - today.getTime();
      const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));

      let statusText = 'Upcoming';
      let statusClass = 'ok';
      if (diffDays <= 0) {
        statusText = 'Overdue';
        statusClass = 'bad';
      } else if (diffDays <= 7) {
        statusText = 'Due Soon';
        statusClass = 'warn';
      }

      tb.appendChild(
        el(
          'tr',
          {},
          el('td', {}, a.scheduled_date),
          el('td', {}, a.plate_no),
          el('td', {}, a.type),
          el('td', { class: statusClass }, statusText)
        )
      );
    });
  } catch (e) {
    alert('Error loading maintenance alerts: ' + e.message);
    console.error(e);
  }
}

// Update refreshAll to include new sections
async function refreshAll() {
  // Use Promise.all to load sections concurrently for better performance
  await Promise.all([
    loadOverview(),
    loadVehicles(),
    loadMaintenance(),
    loadRepairs(),
    loadFuel(),
    loadAnalytics(),
    loadSupplies(),
    loadAlerts(),
  ]).catch(error => {
    console.error("One or more sections failed to load:", error);
    // Optionally, alert the user about general loading issues
    // alert("Failed to load all dashboard sections. Please try refreshing.");
  });
}

// Initial load on DOM content loaded
document.addEventListener('DOMContentLoaded', () => {
  // Set default date/time for repair log (local time)
  const now = new Date();
  document.getElementById('rpDate').value = new Date(now.getTime() - now.getTimezoneOffset() * 60000).toISOString().slice(0, 16);
  // Set default date for fuel log
  document.getElementById('fuelDate').value = now.toISOString().slice(0, 10);
  // Set default date for maintenance schedule (today)
  document.getElementById('msDate').value = now.toISOString().slice(0, 10);

  refreshAll();
});