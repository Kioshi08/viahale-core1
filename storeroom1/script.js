// script.js (Continued and Completed)

// Global constants from PHP
const API = API_ENDPOINT; // api.php
const USERNAME = CURRENT_USERNAME; // PHP's $username

// Utility to create DOM elements
function el(tag, attrs = {}, ...children) {
    const e = document.createElement(tag);
    for (const k in attrs) {
        if (k === 'html') e.innerHTML = attrs[k];
        else if (k === 'onclick') e.addEventListener('click', attrs[k]);
        else e.setAttribute(k, attrs[k]);
    }
    for (const c of children) if (c !== null && c !== undefined) e.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
    return e;
}

// Utility for API calls
async function api(action, opts = {}) {
    const url = `${API}?action=${encodeURIComponent(action)}`;
    const fetchOpts = { method: opts.body ? 'POST' : 'GET', headers: {} };
    if (opts.body) {
        fetchOpts.body = JSON.stringify(opts.body);
        fetchOpts.headers['Content-Type'] = 'application/json';
    }
    try {
        const res = await fetch(url, fetchOpts);
        if (!res.ok) {
            const errorData = await res.json().catch(() => ({ message: res.statusText }));
            throw new Error(errorData.error || errorData.message || `HTTP error! status: ${res.status}`);
        }
        return res.json();
    } catch (e) {
        console.error("API call failed:", e);
        throw e; // Re-throw to be caught by the calling function
    }
}

// Function to create an action button
function actionBtn(text, handler, className = 'btn btn-sm') { // Default to btn-sm for tables
    const btn = document.createElement('button');
    btn.className = className;
    btn.textContent = text;
    btn.type = 'button';
    btn.addEventListener('click', handler);
    return btn;
}

// ======= Sidebar Navigation Logic =======
document.querySelectorAll('.sidebar a[data-section]').forEach(link => {
    link.addEventListener('click', function(e) {
        e.preventDefault();
        document.querySelectorAll('.sidebar a').forEach(a => a.classList.remove('active'));
        this.classList.add('active');
        document.querySelectorAll('.module-section').forEach(sec => sec.style.display = 'none');
        const secId = 'section-' + this.getAttribute('data-section');
        const sec = document.getElementById(secId);
        if (sec) {
            sec.style.display = 'block'; // Show the selected section
            // Trigger load function for the specific section if exists
            const loadFn = `load${this.getAttribute('data-section').charAt(0).toUpperCase() + this.getAttribute('data-section').slice(1)}`;
            if (typeof window[loadFn] === 'function') {
                window[loadFn]();
            }
        }
    });
});

// ======= REAL-TIME PULSE =======
let lastVersions = { items: 0, requests: 0, suppliers: 0, usage: 0 };
let pulseTimer = null;
async function pulse() {
    try {
        const r = await api('pulse');
        if (!r || !r.versions) return;
        const v = r.versions;
        // Compare and refresh only what changed
        if (v.items !== lastVersions.items) {
            console.log("Pulse: Items changed, refreshing Inventory & Overview...");
            await loadInventory(); // Refreshes items and low stock for overview
            await refreshOverview();
        }
        if (v.requests !== lastVersions.requests) {
            console.log("Pulse: Requests changed, refreshing Requests & Overview...");
            await loadRequests();
            await refreshOverview();
        }
        if (v.suppliers !== lastVersions.suppliers) {
            console.log("Pulse: Suppliers changed, refreshing Suppliers...");
            await loadSuppliers();
        }
        if (v.usage !== lastVersions.usage) {
            console.log("Pulse: Usage changed, refreshing Usage Trends & Overview...");
            await loadUsage();
            await refreshOverview();
        }
        lastVersions = v;
    } catch (e) {
        console.warn("Pulse failed:", e.message); /* ignore transient errors */
    }
}

function startPulse(intervalMs = 4000) {
    if (pulseTimer) clearInterval(pulseTimer);
    pulseTimer = setInterval(pulse, intervalMs);
}

// ======= Modals =======
function closeModal() {
    document.getElementById('modalBackdrop').style.display = 'none';
    document.getElementById('modalBody').innerHTML = ''; // Clear modal content
}

function showModal(title, bodyElem, saveLabel, onSave) {
    document.getElementById('modalTitle').textContent = title;
    const modalBody = document.getElementById('modalBody');
    modalBody.innerHTML = ''; // Clear previous content
    if (bodyElem) modalBody.appendChild(bodyElem);
    document.getElementById('modalBackdrop').style.display = 'flex'; // Use flex to center

    const saveBtn = document.getElementById('modalSaveBtn');
    if (saveLabel) {
        saveBtn.style.display = '';
        saveBtn.textContent = saveLabel;
        saveBtn.onclick = async function() {
            try {
                if (onSave) {
                    saveBtn.disabled = true; // Disable to prevent double submission
                    saveBtn.textContent = 'Saving...';
                    await onSave();
                }
                closeModal();
                refreshAll(); // Refresh data after action
            } catch (e) {
                alert("Operation failed: " + (e.message || "Unknown error")); // Show error to user
            } finally {
                saveBtn.disabled = false;
                saveBtn.textContent = saveLabel; // Restore original text
            }
        };
    } else {
        saveBtn.style.display = 'none';
        saveBtn.onclick = null;
    }
}

// ======= Dashboard Specific Functions =======

// --- Overview ---
async function refreshOverview() {
    try {
        const o = await api('overview');
        const container = document.getElementById('overviewBlocks');
        if (!container) return; // Ensure element exists

        // Clear existing content if any
        container.innerHTML = '';

        if (o.error) {
            container.appendChild(el('div', { class: 'alert alert-danger' }, 'Error loading overview: ' + o.error));
            return;
        }

        const cards = [
            { label: 'Low Stock Items', value: o.low_stock_count || 0, icon: 'alert-circle-outline' },
            { label: 'Pending Requests', value: o.pending_requests || 0, icon: 'time-outline' },
        ];

        cards.forEach(c => {
            const cardCol = el('div', { class: 'col-12 col-md-6 col-lg-3' }, // Responsive columns
                el('div', { class: 'card h-100' },
                    el('div', { class: 'card-body d-flex flex-column justify-content-between' },
                        el('div', { class: 'd-flex justify-content-between align-items-center mb-2' },
                            el('h4', { class: 'card-title mb-0', style: 'color:var(--vh-primary);' }, String(c.value)),
                            el('ion-icon', { name: c.icon, class: 'text-muted', style: 'font-size: 2.5rem;' })
                        ),
                        el('p', { class: 'card-text text-muted mb-0' }, c.label)
                    )
                )
            );
            container.appendChild(cardCol);
        });

        // Add a card for Top Used if data exists
        if (o.top_used && o.top_used.length > 0) {
            const topUsedContent = el('ul', { class: 'list-group list-group-flush' });
            o.top_used.forEach(x => {
                topUsedContent.appendChild(el('li', { class: 'list-group-item d-flex justify-content-between align-items-center' },
                    el('span', {}, x.name),
                    el('span', { class: 'badge bg-primary rounded-pill' }, x.used)
                ));
            });
            const topUsedCard = el('div', { class: 'col-12 col-md-6 col-lg-6' },
                el('div', { class: 'card h-100' },
                    el('div', { class: 'card-body' },
                        el('h6', { class: 'card-title' }, 'Top Used Items (30 Days)'),
                        topUsedContent
                    )
                )
            );
            container.appendChild(topUsedCard);
        }

        // The "Usage Trends" and "Low Stock Items" are now directly within the overview section HTML in index1.txt
        // and populated by loadUsage() and loadInventory() respectively.
        // So we just call them directly when overview refreshes.
        await loadUsage(); // Re-load usage chart for overview
        await loadInventory(); // Re-load inventory to update low stock table in overview
    } catch (e) {
        console.error("Error refreshing overview:", e);
        const container = document.getElementById('overviewBlocks');
        if (container) {
            container.innerHTML = '';
            container.appendChild(el('div', { class: 'alert alert-danger' }, 'Failed to load overview data.'));
        }
    }
}


// --- Inventory ---
async function loadInventory() {
    try {
        const r = await api('items');
        const tb = document.querySelector('#itemsTable tbody'); // Main inventory table
        const reorderTb = document.querySelector('#reorderTable tbody'); // Low stock/reorder table in overview
        const lowStockAlerts = document.getElementById('lowStockAlerts'); // Alert area in overview

        if (!tb || !reorderTb || !lowStockAlerts) {
            console.warn("One or more inventory-related DOM elements not found.");
            return;
        }

        tb.innerHTML = '';
        reorderTb.innerHTML = '';
        lowStockAlerts.innerHTML = '';

        if (r.error) {
            tb.appendChild(el('tr', {}, el('td', { colspan: 6, class: 'text-danger' }, 'Error: ' + r.error)));
            return;
        }

        (r.items || []).forEach(it => {
            const row = el('tr', {},
                el('td', {}, it.name),
                el('td', {}, String(it.stock_quantity)),
                el('td', {}, String(it.reorder_level)),
                el('td', {}, it.unit || ''),
                el('td', {}, it.supplier_name || '—'),
                el('td', { class: 'text-end text-nowrap' }, // Prevent buttons from wrapping
                    actionBtn('Request', () => showCreateRequestWithItem(it.id), 'btn btn-info me-2'), // Changed to btn-info
                    actionBtn('Adjust', () => showAdjustStock(it.id), 'btn btn-warning')
                )
            );
            tb.appendChild(row);

            if (it.stock_quantity < it.reorder_level) {
                const rrow = el('tr', {},
                    el('td', {}, it.name),
                    el('td', {}, String(it.stock_quantity)),
                    el('td', {}, String(it.reorder_level)),
                    el('td', {}, it.supplier_name || '—'),
                    el('td', { class: 'text-end' },
                        actionBtn('Reorder', () => showCreateRequestWithItem(it.id), 'btn btn-primary btn-sm') // Direct to request
                    )
                );
                reorderTb.appendChild(rrow);
                lowStockAlerts.appendChild(el('div', { class: 'alert alert-warning py-1 px-2 mb-1', role: 'alert' },
                    el('ion-icon', { name: 'warning-outline', class: 'me-1' }),
                    `${it.name} is low: ${it.stock_quantity} / ${it.reorder_level}`
                ));
            }
        });
        if (lowStockAlerts.innerHTML === '') {
            lowStockAlerts.appendChild(el('div', { class: 'alert alert-success py-1 px-2 mb-1', role: 'alert' },
                el('ion-icon', { name: 'checkmark-circle-outline', class: 'me-1' }),
                'All items are adequately stocked.'
            ));
        }

    } catch(e) {
        console.error("Error loading inventory:", e);
        const tb = document.querySelector('#itemsTable tbody');
        if (tb) tb.innerHTML = el('tr', {}, el('td', { colspan: 6, class: 'text-danger' }, 'Failed to load inventory data.')).outerHTML;
    }
}


// --- Modals for Inventory ---
async function showCreateItem() {
    try {
        const res = await api('suppliers');
        const suppliers = res.suppliers || [];
        const supplierSelect = el('select', { id: 'new_item_supplier', class: 'form-select' });
        supplierSelect.appendChild(el('option', { value: '' }, 'Select supplier (Optional)'));
        suppliers.forEach(s => supplierSelect.appendChild(el('option', { value: s.id }, s.name)));

        const form = el('form', { class: 'd-grid gap-3' },
            el('div', {}, el('label', { for: 'new_item_name', class: 'form-label' }, 'Item Name'),
                      el('input', { id: 'new_item_name', class: 'form-control', placeholder: 'e.g., Engine Oil', required: true })),
            el('div', {}, el('label', { for: 'new_item_desc', class: 'form-label' }, 'Description'),
                      el('textarea', { id: 'new_item_desc', class: 'form-control', rows: 2, placeholder: 'Brief description' })),
            el('div', {}, el('label', { for: 'new_item_qty', class: 'form-label' }, 'Stock Quantity'),
                      el('input', { id: 'new_item_qty', class: 'form-control', type: 'number', value: 0, min: 0, required: true })),
            el('div', {}, el('label', { for: 'new_item_reorder', class: 'form-label' }, 'Reorder Level'),
                      el('input', { id: 'new_item_reorder', class: 'form-control', type: 'number', value: 5, min: 0, required: true })),
            el('div', {}, el('label', { for: 'new_item_unit', class: 'form-label' }, 'Unit'),
                      el('input', { id: 'new_item_unit', class: 'form-control', placeholder: 'e.g., Liters, Pieces' })),
            el('div', {}, el('label', { for: 'new_item_cost', class: 'form-label' }, 'Unit Cost (Optional)'),
                      el('input', { id: 'new_item_cost', class: 'form-control', type: 'number', step: '0.01', placeholder: '0.00' })),
            el('div', {}, el('label', { for: 'new_item_supplier', class: 'form-label' }, 'Supplier'),
                      supplierSelect)
        );

        showModal('Create New Item', form, 'Create Item', async () => {
            const nameInput = document.getElementById('new_item_name');
            if (!nameInput.value.trim()) {
                nameInput.classList.add('is-invalid');
                throw new Error("Item name cannot be empty.");
            }
            nameInput.classList.remove('is-invalid'); // Clear if valid

            const body = {
                name: nameInput.value.trim(),
                description: document.getElementById('new_item_desc').value.trim(),
                stock_quantity: parseInt(document.getElementById('new_item_qty').value || '0', 10),
                reorder_level: parseInt(document.getElementById('new_item_reorder').value || '5', 10),
                unit: document.getElementById('new_item_unit').value.trim(),
                unit_cost: parseFloat(document.getElementById('new_item_cost').value || '0'),
                supplier_id: document.getElementById('new_item_supplier').value || null
            };
            await api('item_create', { body });
        });
    } catch (e) {
        alert("Failed to load supplier data for new item form: " + e.message);
    }
}

async function showAdjustStock(itemId) {
    try {
        const itR = await api('items');
        const item = (itR.items || []).find(x => x.id == itemId) || null;
        if (!item) { alert('Item not found'); return; }

        const form = el('form', { class: 'd-grid gap-3' },
            el('p', { class: 'mb-3' }, `Current stock for <strong>${item.name}</strong>: <strong>${item.stock_quantity}</strong>`),
            el('div', {}, el('label', { for: 'adj_qty', class: 'form-label' }, 'Adjustment Quantity (use negative to reduce)'),
                      el('input', { id: 'adj_qty', class: 'form-control', type: 'number', placeholder: 'e.g., 10 or -5', required: true })),
            el('div', {}, el('label', { for: 'adj_note', class: 'form-label' }, 'Reason (optional)'),
                      el('textarea', { id: 'adj_note', class: 'form-control', rows: 2, placeholder: 'e.g., stock take, delivery adjustment' }))
        );

        showModal('Adjust Stock: ' + item.name, form, 'Apply Adjustment', async () => {
            const deltaInput = document.getElementById('adj_qty');
            const delta = parseInt(deltaInput.value || '0', 10);
            const note = document.getElementById('adj_note').value.trim();
            if (delta === 0) {
                deltaInput.classList.add('is-invalid');
                throw new Error('Enter a non-zero quantity to adjust.');
            }
            deltaInput.classList.remove('is-invalid'); // Clear if valid
            await api('item_adjust', { body: { item_id: itemId, delta: delta, note: note } });
        });
    } catch (e) {
        alert("Failed to load item data for stock adjustment: " + e.message);
    }
}


// --- Suppliers ---
async function loadSuppliers() {
    try {
        const r = await api('suppliers');
        const tb = document.querySelector('#suppliersTable tbody');
        if (!tb) return;

        tb.innerHTML = ''; // Clear existing rows

        if (r.error) {
            tb.appendChild(el('tr', {}, el('td', { colspan: 3, class: 'text-danger' }, 'Error: ' + r.error)));
            return;
        }

        (r.suppliers || []).forEach(s => {
            const row = el('tr', {},
                el('td', {}, s.name),
                el('td', {}, `${s.contact_person || '—'} ${s.phone ? `(${s.phone})` : ''}`),
                el('td', {}, s.email || '—')
            );
            tb.appendChild(row);
        });
    } catch (e) {
        console.error("Error loading suppliers:", e);
        const tb = document.querySelector('#suppliersTable tbody');
        if (tb) tb.innerHTML = el('tr', {}, el('td', { colspan: 3, class: 'text-danger' }, 'Failed to load supplier data.')).outerHTML;
    }
}

async function showCreateSupplier() {
    const form = el('form', { class: 'd-grid gap-3' },
        el('div', {}, el('label', { for: 'new_supplier_name', class: 'form-label' }, 'Supplier Name'),
                  el('input', { id: 'new_supplier_name', class: 'form-control', placeholder: 'e.g., Acme Parts Ltd.', required: true })),
        el('div', {}, el('label', { for: 'new_supplier_contact', class: 'form-label' }, 'Contact Person (optional)'),
                  el('input', { id: 'new_supplier_contact', class: 'form-control', placeholder: 'e.g., John Doe' })),
        el('div', {}, el('label', { for: 'new_supplier_phone', class: 'form-label' }, 'Phone (optional)'),
                  el('input', { id: 'new_supplier_phone', class: 'form-control', type: 'tel', placeholder: 'e.g., +1234567890' })),
        el('div', {}, el('label', { for: 'new_supplier_email', class: 'form-label' }, 'Email (optional)'),
                  el('input', { id: 'new_supplier_email', class: 'form-control', type: 'email', placeholder: 'e.g., info@acme.com' })),
        el('div', {}, el('label', { for: 'new_supplier_address', class: 'form-label' }, 'Address (optional)'),
                  el('textarea', { id: 'new_supplier_address', class: 'form-control', rows: 2, placeholder: 'Street, City, Postal Code' })),
        el('div', {}, el('label', { for: 'new_supplier_category', class: 'form-label' }, 'Category (optional)'),
                  el('input', { id: 'new_supplier_category', class: 'form-control', placeholder: 'e.g., Engine Parts, Tires' }))
    );

    showModal('Add New Supplier', form, 'Create Supplier', async () => {
        const nameInput = document.getElementById('new_supplier_name');
        if (!nameInput.value.trim()) {
            nameInput.classList.add('is-invalid');
            throw new Error("Supplier name cannot be empty.");
        }
        nameInput.classList.remove('is-invalid');

        const body = {
            name: nameInput.value.trim(),
            contact_person: document.getElementById('new_supplier_contact').value.trim() || null,
            phone: document.getElementById('new_supplier_phone').value.trim() || null,
            email: document.getElementById('new_supplier_email').value.trim() || null,
            address: document.getElementById('new_supplier_address').value.trim() || null,
            category: document.getElementById('new_supplier_category').value.trim() || null
        };
        await api('supplier_create', { body });
    });
}

// --- Requests ---
async function loadRequests() {
    try {
        const r = await api('requests');
        const tb = document.querySelector('#requestsTable tbody');
        if (!tb) return;

        tb.innerHTML = ''; // Clear existing rows

        if (r.error) {
            tb.appendChild(el('tr', {}, el('td', { colspan: 6, class: 'text-danger' }, 'Error: ' + r.error)));
            return;
        }

        (r.requests || []).forEach(req => {
            const statusClass = {
                'pending': 'badge bg-secondary',
                'approved': 'badge bg-info', // Using info for approved to differentiate from issued
                'issued': 'badge bg-success',
                'rejected': 'badge bg-danger'
            }[req.status] || 'badge bg-light text-dark';

            const actions = [];
            if (req.status === 'pending' || req.status === 'approved') {
                actions.push(actionBtn('Issue', () => handleRequestAction(req.id, 'issue'), 'btn btn-success me-2'));
                actions.push(actionBtn('Reject', () => handleRequestAction(req.id, 'reject'), 'btn btn-danger'));
            } else if (req.status === 'issued' || req.status === 'rejected') {
                // No actions for issued/rejected, could add a 'View Details' button if needed
                actions.push(el('span', { class: 'text-muted' }, 'No actions'));
            }


            // For approved state, add an explicit 'Approve' button if it's not already issued
            if (req.status === 'pending') {
                // Place 'Approve' before 'Issue' if desired
                actions.unshift(actionBtn('Approve', () => handleRequestAction(req.id, 'approve'), 'btn btn-info me-2'));
            }

            const row = el('tr', {},
                el('td', {}, new Date(req.created_at).toLocaleDateString() + ' ' + new Date(req.created_at).toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'})),
                el('td', {}, req.item_name || '—'),
                el('td', {}, String(req.quantity)),
                el('td', {}, req.priority),
                el('td', {}, el('span', { class: statusClass }, req.status.toUpperCase())),
                el('td', { class: 'text-end text-nowrap' }, ...actions)
            );
            tb.appendChild(row);
        });
    } catch (e) {
        console.error("Error loading requests:", e);
        const tb = document.querySelector('#requestsTable tbody');
        if (tb) tb.innerHTML = el('tr', {}, el('td', { colspan: 6, class: 'text-danger' }, 'Failed to load requests data.')).outerHTML;
    }
}

async function handleRequestAction(requestId, actionType) {
    if (!confirm(`Are you sure you want to ${actionType} this request?`)) {
        return;
    }

    try {
        let result;
        if (actionType === 'issue') {
            result = await api('request_issue', { body: { id: requestId, issued_by: USERNAME } });
        } else if (actionType === 'approve') {
            result = await api('request_update_status', { body: { id: requestId, status: 'approved' } });
        } else if (actionType === 'reject') {
            result = await api('request_update_status', { body: { id: requestId, status: 'rejected' } });
        } else {
            throw new Error('Unknown request action.');
        }

        if (result.success) {
            alert(`Request ${requestId} ${actionType}d successfully.`);
            refreshAll(); // Refresh data after action
        } else {
            alert(`Failed to ${actionType} request: ` + (result.error || 'Unknown error.'));
        }
    } catch (e) {
        alert(`Error performing ${actionType} action: ` + (e.message || 'Unknown error.'));
    }
}


function showCreateRequest() { showCreateRequestWithItem(); }

async function showCreateRequestWithItem(itemId = null) {
    try {
        const itemsR = await api('items');
        const items = itemsR.items || [];
        const tripsR = await api('fetchTrips'); // API for trips is GET
        const trips = tripsR.trips || [];

        const itemSelect = el('select', { id: 'cr_item', class: 'form-select', required: true });
        itemSelect.appendChild(el('option', { value: '' }, 'Select item'));
        items.forEach(i => itemSelect.appendChild(el('option', { value: i.id, selected: itemId == i.id }, i.name)));

        const prioritySelect = el('select', { id: 'cr_priority', class: 'form-select', required: true });
        prioritySelect.appendChild(el('option', { value: 'low' }, 'Low'));
        prioritySelect.appendChild(el('option', { value: 'medium', selected: true }, 'Medium')); // Default to medium
        prioritySelect.appendChild(el('option', { value: 'high' }, 'High'));

        const tripSelect = el('select', { id: 'cr_trip', class: 'form-select' });
        tripSelect.appendChild(el('option', { value: '' }, 'None (General Request)'));
        trips.forEach(t => tripSelect.appendChild(el('option', { value: t.id }, `${t.trip_code} • ${t.passenger_name || ''} (${new Date(t.scheduled_time).toLocaleDateString()})`)));

        const form = el('form', { class: 'd-grid gap-3' },
            el('div', {}, el('label', { for: 'cr_item', class: 'form-label' }, 'Item'), itemSelect),
            el('div', {}, el('label', { for: 'cr_qty', class: 'form-label' }, 'Quantity'),
                      el('input', { id: 'cr_qty', class: 'form-control', type: 'number', value: 1, min: 1, required: true })),
            el('div', {}, el('label', { for: 'cr_priority', class: 'form-label' }, 'Priority'), prioritySelect),
            el('div', {}, el('label', { class: 'form-label' }, 'Requested By'),
                      el('input', { id: 'cr_requested_by', class: 'form-control', value: USERNAME, disabled: true })),
            el('div', {}, el('label', { for: 'cr_trip', class: 'form-label' }, 'Associated Trip (optional)'), tripSelect),
            el('div', {}, el('label', { for: 'cr_note', class: 'form-label' }, 'Note (optional)'),
                      el('textarea', { id: 'cr_note', class: 'form-control', rows: 2, placeholder: 'Reason for request' }))
        );

        showModal('Create New Request', form, 'Submit Request', async () => {
            const itemInput = document.getElementById('cr_item');
            const qtyInput = document.getElementById('cr_qty');

            if (!itemInput.value) {
                itemInput.classList.add('is-invalid');
                throw new Error("Please select an item.");
            }
            if (parseInt(qtyInput.value) <= 0) {
                qtyInput.classList.add('is-invalid');
                throw new Error("Quantity must be positive.");
            }
            itemInput.classList.remove('is-invalid');
            qtyInput.classList.remove('is-invalid');


            const body = {
                item_id: parseInt(itemInput.value || '0', 10),
                quantity: parseInt(qtyInput.value || '0', 10),
                priority: document.getElementById('cr_priority').value,
                requested_by: USERNAME, // Always use the logged-in user for 'requested_by'
                trip_id: document.getElementById('cr_trip').value || null,
                note: document.getElementById('cr_note').value.trim()
            };
            await api('request_create', { body });
        });
    } catch (e) {
        alert("Failed to load data for new request form: " + e.message);
    }
}


// --- Usage Trends ---
// Event listener already set in index1.txt for the dropdown
document.getElementById('trendMonths').addEventListener('change', loadUsage);

async function loadUsage() {
    try {
        const months = parseInt(document.getElementById('trendMonths').value || '6', 10);
        // The API expects 'months' in the query string or for the 'trend' action to be POST with a body.
        // Your api.txt has `case 'trend': ... months = isset($request_body['months']) ? (int)$request_body['months'] : 6;`
        // So, it's configured for a POST request body.
        const r = await api('trend', { body: { months } });
        const tb = document.getElementById('trendTable').querySelector('tbody');
        if (!tb) return;

        tb.innerHTML = '';
        if (r.error) {
            tb.appendChild(el('tr', {}, el('td', { colspan: 3, class: 'text-danger' }, 'Error: ' + r.error)));
            return;
        }

        (r.trend || []).forEach(t => {
            tb.appendChild(el('tr', {},
                el('td', {}, t.ym),
                el('td', {}, t.item_name),
                el('td', { class: 'text-end' }, t.used)
            ));
        });
    } catch (e) {
        console.error("Error loading usage trends:", e);
        const tb = document.getElementById('trendTable').querySelector('tbody');
        if (tb) tb.innerHTML = el('tr', {}, el('td', { colspan: 3, class: 'text-danger' }, 'Failed to load usage trend data.')).outerHTML;
    }
}


// ======= Global Refresh and Initialization =======
async function refreshAll() {
    console.log("Refreshing all modules...");
    // Refresh overview which in turn triggers loadUsage and loadInventory for overview sections
    await refreshOverview();

    // Explicitly call other load functions for their respective sections if active
    if (document.getElementById('section-inventory').style.display !== 'none') await loadInventory();
    if (document.getElementById('section-suppliers').style.display !== 'none') await loadSuppliers();
    if (document.getElementById('section-requests').style.display !== 'none') await loadRequests();
    // loadUsage is already called by refreshOverview, no need to call it again here.
}

// Initial boot-up logic
window.addEventListener('load', async () => {
    console.log("Dashboard loading...");
    await refreshAll();
    await pulse();       // first pulse primes versions
    startPulse(4000);    // repeat every 4s
});