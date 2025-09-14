// script.js - Client-side logic for dispatcher dashboard

let map = L.map('map').setView([14.5995, 120.9842], 12);
L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', { maxZoom: 19 }).addTo(map);

let driverMarkers = {};
let tripMarkers = {};
let ongoingTripPolylines = {}; // To store polylines for ongoing trips
let ongoingTripProgressMarkers = {}; // To store progress markers
let assign_context = { trip_id: null, pickup_lat: null, pickup_lng: null, selected_driver_id: null, trip_code: null }; // Added trip_code

let currentTripsData = []; // Store current trips data for cancellation detection
let currentDriversData = []; // Store current drivers data for shift alert detection
let shiftAlertsSent = new Set(); // To track which driver shift alerts have been sent

/* Utility fetch helpers */
async function apiGet(action) {
    const r = await fetch(`${API_ENDPOINT}?action=${action}`);
    return r.json();
}
async function apiPost(action, data) {
    const r = await fetch(`${API_ENDPOINT}?action=${action}`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(data)
    });
    return r.json();
}

/* Socket.IO real-time updates */
const socket = io(SOCKET_IO_URL, { transports: ['websocket', 'polling'] });
socket.on('connect', () => console.log('socket connected'));
socket.on('updateData', (_) => { refreshAll(); });

/* Modal helpers */
function showModal(id) {
    document.getElementById('modalBackdrop').style.display = 'flex';
    const m = document.getElementById(id);
    m.style.display = 'block';
    setTimeout(() => m.classList.add('show'), 10);
}
function closeModal(id) {
    const m = document.getElementById(id);
    m.classList.remove('show');
    setTimeout(() => {
        m.style.display = 'none';
        if (!Array.from(document.querySelectorAll('.modal')).some(x => x.style.display === 'block')) {
            document.getElementById('modalBackdrop').style.display = 'none';
        }
    }, 180);
}

/* Toast Notification System */
function showToast(message, type = 'info', icon = '✅') {
    const container = document.getElementById('toastContainer');
    // Create toast container if it doesn't exist
    if (!container) {
        const body = document.querySelector('body');
        const newContainer = document.createElement('div');
        newContainer.id = 'toastContainer';
        newContainer.style.position = 'fixed';
        newContainer.style.top = '20px';
        newContainer.style.right = '20px';
        newContainer.style.zIndex = '1000';
        newContainer.style.display = 'flex';
        newContainer.style.flexDirection = 'column';
        newContainer.style.gap = '10px';
        body.appendChild(newContainer);
        // Add basic toast CSS if not already present (can be moved to style.css)
        const style = document.createElement('style');
        style.innerHTML = `
            .toast {
                background-color: #fff;
                color: #333;
                padding: 12px 18px;
                border-radius: 8px;
                box-shadow: 0 4px 12px rgba(0,0,0,0.1);
                opacity: 0;
                transform: translateY(-20px);
                transition: all 0.3s ease-out;
                display: flex;
                align-items: center;
                font-family: var(--font-b);
                font-size: 14px;
                max-width: 300px;
                border-left: 5px solid;
            }
            .toast.show {
                opacity: 1;
                transform: translateY(0);
            }
            .toast-icon {
                margin-right: 8px;
                font-size: 18px;
            }
            .info-notification { border-color: #38bdf8; }
            .success-notification { border-color: #10b981; }
            .error-notification { border-color: #ef4444; }
            .warning-notification { border-color: #f59e0b; }
            .shift-alert { border-color: #f59e0b; } /* Custom style for shift alerts */
            .cancel-notification { border-color: #ef4444; } /* Custom style for cancellation alerts */
        `;
        document.head.appendChild(style);
        return showToast(message, type, icon); // Retry after creating container
    }


    const toast = document.createElement('div');
    toast.className = `toast ${type}-notification`;
    toast.innerHTML = `<span class="toast-icon">${icon}</span> ${message}`;
    container.appendChild(toast);

    setTimeout(() => {
        toast.classList.add('show');
    }, 10); // Small delay for CSS transition

    setTimeout(() => {
        toast.classList.remove('show');
        toast.addEventListener('transitionend', () => toast.remove());
    }, 5000); // Hide after 5 seconds
}


/* Render drivers & trips */
function clearMarkers(dict) {
    for (const k in dict) {
        try { map.removeLayer(dict[k]); } catch (e) { /* ignore */ }
    }
}
function clearPolylinesAndProgressMarkers() {
    for (const k in ongoingTripPolylines) {
        try { map.removeLayer(ongoingTripPolylines[k]); } catch (e) {}
    }
    for (const k in ongoingTripProgressMarkers) {
        try { map.removeLayer(ongoingTripProgressMarkers[k]); } catch (e) {}
    }
    ongoingTripPolylines = {};
    ongoingTripProgressMarkers = {};
}

async function refreshDrivers() {
    clearMarkers(driverMarkers); // Clear existing markers before re-rendering
    driverMarkers = {}; // Reset dict

    const res = await apiGet('getDrivers');
    const box = document.getElementById('driversList');
    box.innerHTML = ''; // Clear existing list items

    // Store previous driver data for shift alerts
    const previousDriversData = currentDriversData;
    currentDriversData = res.drivers || [];

    if (!res.drivers) return;

    res.drivers.forEach(d => {
        // Shift end time check for proactive alert and list display
        let shiftAlert = '';
        if (d.shift_end_time) {
            const shiftEndToday = new Date();
            const [hours, minutes] = d.shift_end_time.split(':');
            shiftEndToday.setHours(parseInt(hours), parseInt(minutes), 0, 0);

            const timeUntilShiftEnd = shiftEndToday.getTime() - new Date().getTime(); // Milliseconds
            const minutesUntilShiftEnd = Math.round(timeUntilShiftEnd / (1000 * 60));

            // Proactive toast alert for shifts ending within 30 minutes
            // Only show if the driver is available or on_trip and the alert hasn't been sent for this driver ID in this session.
            const alertKey = `shift_end_${d.id}`;
            if (minutesUntilShiftEnd > 0 && minutesUntilShiftEnd <= 30 && (d.status === 'available' || d.status === 'on_trip') && !shiftAlertsSent.has(alertKey)) {
                showToast(`Driver ${d.name}'s shift ends in ${minutesUntilShiftEnd} minutes!`, 'shift-alert', '⚠️');
                shiftAlertsSent.add(alertKey); // Mark as sent for this session
            } else if (minutesUntilShiftEnd <= 0) {
                // If shift has ended, remove from alerts sent list for potential future shifts
                shiftAlertsSent.delete(alertKey);
            }

            if (minutesUntilShiftEnd > 0 && minutesUntilShiftEnd <= 60) { // Display in list if 60 mins or less
                shiftAlert = `<span class="driver-status-alert">(${minutesUntilShiftEnd} min left)</span>`;
            } else if (minutesUntilShiftEnd <= 0 && (d.status === 'available' || d.status === 'on_trip')) {
                 shiftAlert = `<span class="driver-status-alert" style="color: red;">(Shift ended!)</span>`;
            }
        }

        const el = document.createElement('div');
        el.className = 'driver-item';
        el.setAttribute('data-driver-id', d.id); // For general search filter
        el.setAttribute('data-driver-name', d.name.toLowerCase());
        el.setAttribute('data-driver-phone', d.phone.toLowerCase());
        el.setAttribute('data-driver-status', d.status.toLowerCase()); // For search filter

        el.innerHTML = `<div><strong>${escapeHtml(d.name)}</strong>
            <div class="small">${escapeHtml(d.phone)} — ${d.rating_average}★</div>
            <div class="small">Status: <span id="driver-status-${d.id}">${escapeHtml(d.status)}</span>${shiftAlert}</div>
            <div style="margin-top:4px">
              <button class="btn ghost" data-toggle-status="${d.id}" data-status="${d.status === 'available' ? 'offline' : 'available'}">
                Set ${d.status === 'available' ? 'Offline' : 'Available'}
              </button>
            </div>
          </div>`; // Removed quick-assign button from here to declutter, focus on trip-centric assignment
        box.appendChild(el);

        // Render map markers
        if (d.current_location_lat && d.current_location_lng) {
            const key = 'd_' + d.id;
            const color = d.status === 'available' ? PRIMARY_COLOR : (d.status === 'on_trip' ? '#16a34a' : '#666'); // Green for on_trip, gray for offline
            const icon = L.divIcon({ html: `<div style="width:18px;height:18px;border-radius:9px;background:${color};border:2px solid #fff"></div>`, className: '' });
            driverMarkers[key] = L.marker([d.current_location_lat, d.current_location_lng], { icon })
                .addTo(map).bindPopup(`<b>${escapeHtml(d.name)}</b><br>${escapeHtml(d.phone)}<br>Status: ${escapeHtml(d.status)}`);
        }
    });

    // Add event listeners for status toggle
    document.querySelectorAll('[data-toggle-status]').forEach(btn => {
        btn.removeEventListener('click', toggleDriverStatusHandler); // Prevent duplicates
        btn.addEventListener('click', toggleDriverStatusHandler);
    });

    // Apply general driver search filter after refreshing drivers
    filterDriversList();
}

async function toggleDriverStatusHandler(e) {
    const driverId = e.currentTarget.getAttribute('data-toggle-status');
    const newStatus = e.currentTarget.getAttribute('data-status');
    const res = await apiPost('setDriverStatus', { driver_id: driverId, status: newStatus });
    if (res.success) {
        // Update UI instantly or wait for socket update
        const statusSpan = document.getElementById('driver-status-' + driverId);
        if (statusSpan) statusSpan.innerText = newStatus;
        e.currentTarget.setAttribute('data-status', newStatus === 'available' ? 'offline' : 'available');
        e.currentTarget.innerText = `Set ${newStatus === 'available' ? 'Offline' : 'Available'}`;
        // Small delay to allow socket update to propagate, then full refresh
        setTimeout(refreshDrivers, 500);
    } else {
        alert('Failed to update status: ' + (res.error || 'Unknown error'));
    }
}

async function refreshTrips() {
    clearMarkers(tripMarkers); // Clear existing pickup/dropoff markers
    clearPolylinesAndProgressMarkers(); // Clear ongoing trip lines/progress
    tripMarkers = {}; // Reset dict

    const res = await apiGet('getTrips');
    const box = document.getElementById('tripsList');
    box.innerHTML = ''; // Clear existing list items

    // Detect cancellations
    const newTripsData = res.trips || [];
    detectCancellations(currentTripsData, newTripsData);
    currentTripsData = newTripsData; // Update global state

    if (!res.trips) return;

    res.trips.forEach(t => {
        const div = document.createElement('div');
        div.className = 'trip' + (Number(t.priority) === 1 ? ' priority' : '');
        const assignBtn = (t.status === 'pending') ? `<button class="btn" data-assign="${t.id}" data-plat="${t.pickup_lat ?? ''}" data-plng="${t.pickup_lng ?? ''}" data-trip-code="${t.trip_code}">Assign</button>` : '';
        const msgBtn = `<button class="btn ghost" data-msg="${t.id}" data-phone="${escapeAttr(t.customer_contact || '')}">Msg</button>`;
        const completeBtn = (t.status === 'ongoing') ? `<button class="btn ghost" data-done="${t.id}">Complete</button>` : '';
        const cancelBtn = (t.status !== 'completed' && t.status !== 'cancelled') ? `<button class="btn ghost" data-cancel="${t.id}">Cancel</button>` : '';

        // Live Tracking Display
        let trackingInfo = '';
        if (t.status === 'ongoing') {
            const driver = currentDriversData.find(d => d.id === t.driver_id);
            if (driver) {
                 trackingInfo += `<div class="small" style="margin-top:4px;">Driver: ${escapeHtml(driver.name)}</div>`;
            }
            if (t.current_trip_progress_percent !== null && t.eta_to_destination_minutes !== null) {
                trackingInfo += `<div class="small">Progress: ${t.current_trip_progress_percent.toFixed(0)}% • ETA: ${t.eta_to_destination_minutes} min</div>`;
            } else if (t.current_trip_progress_percent === null && t.eta_to_destination_minutes === null && driver) {
                 // If no progress/ETA, but driver assigned, show general "on way" status
                 trackingInfo += `<div class="small">Driver en route to pickup.</div>`;
            }
        }


        div.innerHTML = `
            <div class="left">
                <strong>${escapeHtml(t.trip_code)}</strong>
                ${Number(t.priority) === 1 ? ' <span class="badge badge-prio">URGENT</span>' : ''}
                <div class="small">${escapeHtml(t.passenger_name || '')} ${t.customer_contact ? ` • ${escapeHtml(t.customer_contact)}` : ''}</div>
                <div>${escapeHtml(t.origin || '')} → ${escapeHtml(t.destination || '')}</div>
                ${trackingInfo}
            </div>
            <div style="text-align:right">
                <div class="small">${escapeHtml(t.status)}</div>
                <div style="margin-top:6px;display:flex;gap:6px;justify-content:flex-end">${assignBtn}${msgBtn}${completeBtn}${cancelBtn}</div>
            </div>`;
        box.appendChild(div);

        // Map markers for pickup and dropoff
        if (t.pickup_lat && t.pickup_lng) {
            const keyp = 't_' + t.id + '_p';
            tripMarkers[keyp] = L.marker([t.pickup_lat, t.pickup_lng], { title: 'Pickup:' + t.trip_code, icon: L.divIcon({ html: `<div style="width:14px;height:14px;border-radius:7px;background:#ffb84d;border:2px solid #fff"></div>` }) }).addTo(map).bindPopup(`<b>Pickup</b><br>${escapeHtml(t.origin || '')}<br>Trip: ${escapeHtml(t.trip_code)}`);
        }
        if (t.dropoff_lat && t.dropoff_lng) {
            const keyd = 't_' + t.id + '_d';
            tripMarkers[keyd] = L.marker([t.dropoff_lat, t.dropoff_lng], { title: 'Dropoff:' + t.trip_code, icon: L.divIcon({ html: `<div style="width:14px;height:14px;border-radius:7px;background:#38bdf8;border:2px solid #fff"></div>` }) }).addTo(map).bindPopup(`<b>Dropoff</b><br>${escapeHtml(t.destination || '')}<br>Trip: ${escapeHtml(t.trip_code)}`);
        }

        // Live Tracking: Draw route and progress marker for ongoing trips
        if (t.status === 'ongoing' && t.pickup_lat && t.pickup_lng && t.dropoff_lat && t.dropoff_lng) {
            // Simplified polyline for now; in a real app, you'd fetch an actual route
            const path = [[t.pickup_lat, t.pickup_lng], [t.dropoff_lat, t.dropoff_lng]];
            const polyline = L.polyline(path, { color: PRIMARY_COLOR, weight: 3, opacity: 0.7, dashArray: '5, 5' }).addTo(map);
            ongoingTripPolylines['trip_path_' + t.id] = polyline;

            // Calculate progress marker position if driver location is available
            const driver = currentDriversData.find(d => d.id === t.driver_id);
            if (driver && driver.current_location_lat && driver.current_location_lng) {
                // If the trip progress is calculated on backend and provided, use it
                const progress = t.current_trip_progress_percent / 100; // 0 to 1

                // Use driver's actual location if available, otherwise interpolate on basic path
                const progressLat = driver.current_location_lat;
                const progressLng = driver.current_location_lng;

                const progressIcon = L.divIcon({
                    html: `<div style="width:12px;height:12px;border-radius:6px;background:red;border:2px solid #fff"></div>`,
                    className: ''
                });
                ongoingTripProgressMarkers['trip_progress_' + t.id] = L.marker([progressLat, progressLng], { icon: progressIcon })
                    .addTo(map).bindPopup(`<b>Driver Location</b><br>Trip: ${escapeHtml(t.trip_code)}<br>Progress: ${t.current_trip_progress_percent.toFixed(0)}%`);
            }
        }
    });

    // bind actions (re-bind needed as elements are replaced)
    document.querySelectorAll('[data-assign]').forEach(btn => {
        btn.removeEventListener('click', assignBtnHandler); // Prevent duplicate listeners
        btn.addEventListener('click', assignBtnHandler);
    });
    // Removed data-quickassign as it's no longer the primary assignment method
    document.querySelectorAll('[data-msg]').forEach(btn => {
        btn.addEventListener('click', (e) => {
            const phone = e.currentTarget.getAttribute('data-phone') || '';
            document.getElementById('sms_to').value = phone;
            document.getElementById('sms_msg').value = '';
            document.getElementById('sms_to').focus();
        });
    });
    document.querySelectorAll('[data-done]').forEach(btn => {
        btn.addEventListener('click', async (e) => {
            const id = parseInt(e.currentTarget.getAttribute('data-done'));
            if (!confirm('Mark trip as completed?')) return;
            const r = await apiPost('updateTripStatus', { trip_id: id, status: 'completed' });
            if (r.error) alert('Error: ' + r.error);
            else refreshAll();
        });
    });
    document.querySelectorAll('[data-cancel]').forEach(btn => {
        btn.addEventListener('click', async (e) => {
            const id = parseInt(e.currentTarget.getAttribute('data-cancel'));
            if (!confirm('Cancel this trip?')) return;
            const r = await apiPost('updateTripStatus', { trip_id: id, status: 'cancelled' });
            if (r.error) alert('Error: ' + r.error);
            else refreshAll();
        });
    });
}

// Function to detect cancellations
function detectCancellations(oldTrips, newTrips) {
    const oldTripMap = new Map(oldTrips.map(t => [t.id, t]));
    const newTripMap = new Map(newTrips.map(t => [t.id, t]));

    oldTripMap.forEach((oldTrip, id) => {
        const newTrip = newTripMap.get(id);
        // A trip was previously active (pending/ongoing) and is now 'cancelled' in the new data
        if ((oldTrip.status === 'pending' || oldTrip.status === 'ongoing') && newTrip && newTrip.status === 'cancelled') {
            showToast(`Trip ${oldTrip.trip_code} was CANCELLED!`, 'cancel-notification', '🚫');
        }
    });
}

function assignBtnHandler(e) {
    const btn = e.currentTarget;
    const tripId = parseInt(btn.getAttribute('data-assign'));
    const plat = btn.getAttribute('data-plat') || null;
    const plng = btn.getAttribute('data-plng') || null;
    const tripCode = btn.getAttribute('data-trip-code') || null;

    // Reset selected driver for a new assignment context
    assign_context.selected_driver_id = null;

    openAssign(tripId, tripCode, plat ? Number(plat) : null, plng ? Number(plng) : null);
}

// Removed quickAssignHandler as its functionality is now integrated into assignBtnHandler
// and the general "Assign Driver" modal logic.

/* Refresh all */
async function refreshAll() {
    await Promise.all([refreshDrivers(), refreshTrips()]);
}

/* Helpers */
function escapeHtml(s) {
    if (s === null || s === undefined) return '';
    return String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
}
function escapeAttr(s) {
    return String(s || '').replace(/"/g, '&quot;').replace(/</g, '&lt;');
}

/* New Trip flow */
document.getElementById('newTripBtn').addEventListener('click', () => {
    document.getElementById('nt_passenger').value = '';
    document.getElementById('nt_contact').value = '';
    document.getElementById('nt_origin').value = '';
    document.getElementById('nt_destination').value = '';
    document.getElementById('nt_priority').checked = false;
    showModal('newTripModal');
});
document.getElementById('createTripConfirm').addEventListener('click', async () => {
    const passenger = document.getElementById('nt_passenger').value || 'Passenger';
    const contact = document.getElementById('nt_contact').value.trim();
    const origin = document.getElementById('nt_origin').value.trim();
    const destination = document.getElementById('nt_destination').value.trim();
    const priority = document.getElementById('nt_priority').checked ? 1 : 0;
    if (!origin || !destination) return alert('Please enter origin and destination.');
    const res = await apiPost('createTrip', { passenger_name: passenger, customer_contact: contact, origin, destination, priority });
    if (res.error) return alert('Error: ' + res.error);
    if (res.success) {
        closeModal('newTripModal');
        await refreshAll();
        if (res.pickup && res.pickup.lat && res.pickup.lng) { map.flyTo([res.pickup.lat, res.pickup.lng], 15, { duration: 1.2 }); }
        alert('Trip created: ' + res.trip_code);
    } else alert('Unexpected create response');
});

/* Assign flow */
async function openAssign(tripId, tripCode, plat = null, plng = null) {
    assign_context.trip_id = tripId;
    assign_context.trip_code = tripCode;
    assign_context.pickup_lat = plat;
    assign_context.pickup_lng = plng;
    assign_context.selected_driver_id = null; // Reset selection on new trip assignment
    document.getElementById('assignTripLabel').innerText = `Trip: ${tripCode} (ID: ${tripId})`;
    document.getElementById('assign_search').value = '';
    document.getElementById('suggestedDriverBox').innerHTML = '<div class="small">Loading suggestions...</div>';
    document.getElementById('allDriversBox').innerHTML = '<div class="small">Loading all available drivers...</div>';
    showModal('assignModal');

    // Suggested drivers
    if (assign_context.pickup_lat && assign_context.pickup_lng) {
        const sres = await apiPost('suggestDriver', { pickup_lat: assign_context.pickup_lat, pickup_lng: assign_context.pickup_lng });
        renderSuggested(sres.candidates || []);
    } else {
        document.getElementById('suggestedDriverBox').innerHTML = '<div class="small">No pickup coordinates available for suggestion.</div>';
    }

    // All available drivers
    const dres = await apiGet('getDrivers');
    renderAllDrivers(dres.drivers || []);
}

function renderSuggested(candidates) {
    const box = document.getElementById('suggestedDriverBox');
    box.innerHTML = '';
    if (!candidates || candidates.length === 0) { box.innerHTML = '<div class="small">No suggestions</div>'; return; }

    // Sort by score to get the best candidate first
    candidates.sort((a, b) => a.score - b.score);

    candidates.forEach((c, index) => {
        const d = c.driver;
        const el = document.createElement('div');
        el.className = 'driver-item';

        // Auto-select the top suggested driver if nothing else is selected
        let btnClass = 'btn ghost';
        if (assign_context.selected_driver_id === null && index === 0) {
            assign_context.selected_driver_id = d.id; // Set as selected
            btnClass = 'btn selected';
        } else if (assign_context.selected_driver_id === d.id) {
            btnClass = 'btn selected'; // Keep selected if already manually picked
        }

        el.innerHTML = `<div><strong>${escapeHtml(d.name)}</strong><div class="small">${escapeHtml(d.phone)} — ${c.distance_km} km — est ${c.est_min} min ${c.shift_ok ? '' : '<span style="color:#b36b00">(shift close)</span>'}</div></div>
        <div><button class="${btnClass}" data-select="${d.id}">Select</button></div>`;
        box.appendChild(el);
    });
    box.querySelectorAll('[data-select]').forEach(b => {
        b.removeEventListener('click', selectDriverHandler);
        b.addEventListener('click', selectDriverHandler);
    });
}

function renderAllDrivers(drivers) {
    const box = document.getElementById('allDriversBox');
    box.innerHTML = '';
    drivers.filter(d => d.status === 'available').forEach(d => {
        const el = document.createElement('div');
        el.className = 'driver-item';
        // If this driver is the currently selected one (e.g., from suggestion), mark it
        const btnClass = (assign_context.selected_driver_id === d.id) ? 'btn selected' : 'btn ghost';
        el.innerHTML = `<div><strong>${escapeHtml(d.name)}</strong><div class="small">${escapeHtml(d.phone)} — ${d.rating_average}★</div></div>
            <div><button class="${btnClass}" data-select="${d.id}">Select</button></div>`;
        box.appendChild(el);
    });
    box.querySelectorAll('[data-select]').forEach(b => {
        b.removeEventListener('click', selectDriverHandler);
        b.addEventListener('click', selectDriverHandler);
    });
}

function selectDriverHandler(e) {
    // Clear previous selections in both boxes
    document.querySelectorAll('#suggestedDriverBox .btn.selected, #allDriversBox .btn.selected').forEach(btn => {
        btn.classList.add('ghost');
        btn.classList.remove('selected');
    });

    const id = parseInt(e.currentTarget.getAttribute('data-select'));
    assign_context.selected_driver_id = id;
    e.currentTarget.classList.remove('ghost');
    e.currentTarget.classList.add('selected'); // Highlight selected driver
}

// Function to handle the actual assignment logic
async function executeAssignDriver() {
    const tid = assign_context.trip_id;
    const did = assign_context.selected_driver_id;

    if (!tid || isNaN(tid) || tid <= 0) {
        return alert('Error: Trip ID is missing or invalid. Please select a trip.');
    }
    if (!did || isNaN(did) || did <= 0) {
        return alert('Error: Driver ID is missing or invalid. Please select a driver.');
    }

    const res = await apiPost('assignDriver', { trip_id: tid, driver_id: did });
    if (res.error) {
        return alert('Error: ' + res.error);
    }
    if (res.warning) {
        alert(res.warning);
    }
    closeModal('assignModal');
    refreshAll();
}

document.getElementById('assignConfirmBtn').addEventListener('click', executeAssignDriver);

/* assign search filter */
document.getElementById('assign_search').addEventListener('input', function () {
    const q = this.value.toLowerCase();
    document.querySelectorAll('#allDriversBox .driver-item').forEach(it => {
        it.style.display = it.innerText.toLowerCase().includes(q) ? '' : 'none';
    });
});
document.getElementById('refreshDriversBtn').addEventListener('click', () => {
    // Re-fetch and re-render all drivers in the assign modal context
    // This will also re-apply the selection if a driver was already selected
    apiGet('getDrivers').then(res => renderAllDrivers(res.drivers || []));
});

/* General Driver Search/Filter in Sidebar */
const driverSearchInput = document.createElement('input');
driverSearchInput.id = 'driverGeneralSearch';
driverSearchInput.placeholder = 'Search drivers...';
driverSearchInput.style.marginBottom = '10px';
document.querySelector('#sidebar .section:nth-child(3) h3').after(driverSearchInput); // After "Available Drivers" heading

driverSearchInput.addEventListener('input', filterDriversList);

function filterDriversList() {
    const query = document.getElementById('driverGeneralSearch').value.toLowerCase();
    document.querySelectorAll('#driversList .driver-item').forEach(item => {
        const name = item.getAttribute('data-driver-name');
        const phone = item.getAttribute('data-driver-phone');
        const status = item.getAttribute('data-driver-status');
        if (name.includes(query) || phone.includes(query) || status.includes(query)) {
            item.style.display = '';
        } else {
            item.style.display = 'none';
        }
    });
}


/* quick refresh */
document.getElementById('refreshBtn').addEventListener('click', refreshAll);

/* SMS stub */
document.getElementById('smsBtn').addEventListener('click', async () => {
    const to = document.getElementById('sms_to').value,
        msg = document.getElementById('sms_msg').value;
    const res = await apiPost('sendSMS', { to, message: msg });
    document.getElementById('smsResult').innerText = JSON.stringify(res);
});

/* init */
refreshAll();