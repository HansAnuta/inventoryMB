const API_BASE = 'api/';
let globalCsrfToken = '';
let isViewingTrash = false;

// Utility: Show Toast Notification
function showToast(msg, isError = false) {
    const container = document.getElementById('toast-container');
    const toast = document.createElement('div');
    toast.className = `toast ${isError ? 'error' : 'success'}`;
    toast.innerText = msg;
    container.appendChild(toast);
    setTimeout(() => toast.remove(), 3000);
}

// Utility: Smart Decimal Formatter (Removes redundant .00)
function formatQty(num) {
    if (!num) return '0';
    return parseFloat(num).toString();
}

// Utility: API Fetcher with Auto-Redirect
async function apiCall(endpoint, method = 'GET', body = null) {
    const options = { 
        method, 
        headers: { 
            'Content-Type': 'application/json',
            'X-CSRF-Token': globalCsrfToken // Inject token here
        } 
    };
    if (body) options.body = JSON.stringify(body);
    
    try {
        const res = await fetch(API_BASE + endpoint, options);
        if (res.status === 401) {
            window.location.href = 'login.html';
            throw new Error("Session expired. Redirecting...");
        }
        const data = await res.json();
        if (!res.ok) throw new Error(data.error || 'API Error');
        return data;
    } catch (err) {
        if(err.message !== "Session expired. Redirecting...") {
            showToast(err.message, true);
        }
        throw err;
    }
}

// --- INITIALIZATION ---
document.addEventListener('DOMContentLoaded', initDashboard);

async function logout() {
    try { 
        // Securely destroy the session on the server
        await fetch(API_BASE + 'web_logout.php'); 
    } catch(e) { console.error(e); }
    
    // Redirect to login
    window.location.href = 'login.html'; 
}

function showSection(id) {
    document.querySelectorAll('.content-section').forEach(s => s.classList.remove('active'));
    document.getElementById(`${id}-section`).classList.add('active');

    if (id === 'reports') loadReports();
    else if (id === 'items') loadItems();
    else if (id === 'bom') loadBOM();
    else if (id === 'procurement') { loadSuppliers(); loadPOs(); }
    else if (id === 'logistics') loadTransfers();
    else if (id === 'stocktakes') loadStocktakes(); // NEW
}

function openModal(id) { document.getElementById(id).classList.add('active'); }
function closeModal(id) { document.getElementById(id).classList.remove('active'); }

async function initDashboard() {
    try {
        const authRes = await fetch(API_BASE + 'auth_check.php');
        if (authRes.status === 401) throw new Error();
        
        const authData = await authRes.json();
        globalCsrfToken = authData.csrf_token; 
        
        loadCategories();
        loadItems();
        loadBOM();
        loadReports();  
        loadSettings(); 
        
        // NEW: Load Procurement Data
        loadSuppliers();
        loadPOs();
    } catch (e) {
        console.log("Authentication failed.");
    }
}

// --- CATEGORIES ---
async function loadCategories() {
    const tbody = document.getElementById('categories-tbody');
    const select = document.getElementById('item-category');
    const filterSelect = document.getElementById('filter-item-category'); 
    
    tbody.innerHTML = '';
    select.innerHTML = '<option value="">No Category</option>';
    if(filterSelect) filterSelect.innerHTML = '<option value="ALL">All Categories</option>'; 
    
    // THE FIX: We must fetch the data from the API before trying to use it!
    const cats = await apiCall('categories.php');
    
    cats.forEach(c => {
        // Draw the table row
        tbody.innerHTML += `<tr>
            <td>${c.category_id}</td>
            <td><strong>${c.name}</strong></td>
            <td><button onclick="deleteCategory(${c.category_id})">Delete</button></td>
        </tr>`;
        
        // Add to the dropdowns
        select.innerHTML += `<option value="${c.category_id}">${c.name}</option>`;
        if(filterSelect) filterSelect.innerHTML += `<option value="${c.category_id}">${c.name}</option>`;
    });
}

document.getElementById('category-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    await apiCall('categories.php', 'POST', { name: document.getElementById('cat-name').value });
    closeModal('category-modal');
    e.target.reset();
    loadCategories();
    showToast("Category Added");
});

async function deleteCategory(id) {
    if(!confirm("Delete this category?")) return;
    await apiCall('categories.php', 'DELETE', { category_id: id });
    loadCategories();
}

// --- TAB SWITCHING LOGIC ---
function switchInvTab(tab) {
    document.getElementById('tab-raw').style.color = tab === 'raw' ? 'var(--primary)' : 'var(--gray)';
    document.getElementById('tab-raw').style.borderBottomColor = tab === 'raw' ? 'var(--primary)' : 'transparent';
    
    document.getElementById('tab-retail').style.color = tab === 'retail' ? 'var(--primary)' : 'var(--gray)';
    document.getElementById('tab-retail').style.borderBottomColor = tab === 'retail' ? 'var(--primary)' : 'transparent';
    
    document.getElementById('table-raw').style.display = tab === 'raw' ? 'table' : 'none';
    document.getElementById('table-retail').style.display = tab === 'retail' ? 'table' : 'none';
}

// --- ITEMS ---
async function loadItems() {
    const statusQuery = isViewingTrash ? '?status=archived' : '?status=active';
    globalItemsData = await apiCall('items.php' + statusQuery);
    renderItems(); 
}

function toggleTrashView() {
    isViewingTrash = !isViewingTrash;
    const btn = document.getElementById('btn-view-trash');
    if (isViewingTrash) {
        btn.innerHTML = '<i class="fas fa-arrow-left"></i> Back to Active Items';
        btn.style.background = '#e5e7eb'; btn.style.color = '#374151';
    } else {
        btn.innerHTML = '<i class="fas fa-trash"></i> View Trash';
        btn.style.background = '#fee2e2'; btn.style.color = '#ef4444';
    }
    loadItems();
}

// Add these functions anywhere in the ITEMS section of app.js
async function restoreItem(id) {
    if(!confirm("Restore this item back to active inventory?")) return;
    await apiCall('items.php', 'PUT', { action: 'restore', item_id: id });
    loadItems();
    showToast("Item Restored");
}

function openAdjustModal(id, name) {
    document.getElementById('adjust-item-id').value = id;
    document.getElementById('adjust-item-name').innerText = "Target: " + name;
    openModal('adjust-modal');
}

document.getElementById('adjust-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const payload = {
        item_id: document.getElementById('adjust-item-id').value,
        action_type: document.getElementById('adjust-action').value,
        reason: document.getElementById('adjust-reason').value,
        quantity: document.getElementById('adjust-qty').value,
        remarks: document.getElementById('adjust-remarks').value
    };
    
    await apiCall('adjust_stock.php', 'POST', payload);
    closeModal('adjust-modal');
    e.target.reset();
    loadItems();
    loadReports(); // Refresh the ledger immediately
    showToast("Stock Adjustment Logged Successfully");
});

// Filters, Sorts, and Draws the table instantly
function renderItems() {
    const searchTxt = document.getElementById('filter-item-search').value.toLowerCase();
    const categoryId = document.getElementById('filter-item-category').value;
    const sortOrder = document.getElementById('filter-item-sort').value;

    // 1. Filter the Data
    let filteredItems = globalItemsData.filter(i => {
        const matchSearch = i.name.toLowerCase().includes(searchTxt) || (i.sku && i.sku.toLowerCase().includes(searchTxt));
        const matchCat = categoryId === 'ALL' || i.category_id == categoryId;
        return matchSearch && matchCat;
    });

    // 2. Sort the Data
    if (sortOrder === 'ASC') {
        filteredItems.sort((a, b) => parseFloat(a.stock_level) - parseFloat(b.stock_level));
    } else if (sortOrder === 'DESC') {
        filteredItems.sort((a, b) => parseFloat(b.stock_level) - parseFloat(a.stock_level));
    } else {
        // Default: Sort alphabetically by name
        filteredItems.sort((a, b) => a.name.localeCompare(b.name));
    }

    // 3. Draw the UI
    const tbodyRaw = document.getElementById('items-raw-tbody');
    const tbodyRetail = document.getElementById('items-retail-tbody');
    const bomSelect = document.getElementById('bom-item-id');
    
    tbodyRaw.innerHTML = '';
    tbodyRetail.innerHTML = '';
    
    // Build BOM Dropdown using ALL data (so filtering the table doesn't hide items from the mapping dropdown)
    let optgroupRaw = `<optgroup label="Ingredients & Raw Materials">`;
    let optgroupRetail = `<optgroup label="Retail Products (1:1)">`;
    
    globalItemsData.forEach(i => {
        if (i.type === 'retail') optgroupRetail += `<option value="${i.item_id}">${i.name} (${i.unit_of_measure})</option>`;
        else optgroupRaw += `<option value="${i.item_id}">${i.name} (${i.unit_of_measure})</option>`;
    });
    bomSelect.innerHTML = `<option value="">-- Select Master Inventory Item --</option>` + optgroupRaw + `</optgroup>` + optgroupRetail + `</optgroup>`;

    // Build the Tables using FILTERED data
    filteredItems.forEach(i => {
        const formattedStock = formatQty(i.stock_level);
        
        let actionButtons = '';
        if (isViewingTrash) {
            actionButtons = `<button onclick="restoreItem(${i.item_id})" style="background:#d1fae5; color:#059669; border:none; padding:6px 12px; border-radius:6px; cursor:pointer;">Restore</button>`;
        } else {
            actionButtons = `
                <button onclick="openAdjustModal(${i.item_id}, '${i.name}')" style="background:#fef3c7; color:#d97706; border:none; padding:6px 12px; border-radius:6px; cursor:pointer; margin-right:5px;">Adjust</button>
                <button onclick="deleteItem(${i.item_id})" style="background:#fee2e2; color:#ef4444; border:none; padding:6px 12px; border-radius:6px; cursor:pointer;">Trash</button>
            `;
        }

        const trHtml = `<tr>
            <td>${i.sku || '-'}</td>
            <td><strong>${i.name}</strong></td>
            <td><span style="font-size:0.8rem; color:var(--gray);">${i.category_name || '-'}</span></td>
            <td style="${i.stock_level <= i.reorder_level ? 'color:red;font-weight:bold;' : ''}">${formattedStock}</td>
            <td>${i.unit_of_measure}</td>
            <td>${actionButtons}</td>
        </tr>`;

        if (i.type === 'retail') tbodyRetail.innerHTML += trHtml;
        else tbodyRaw.innerHTML += trHtml;
    });

    // Show empty state if nothing matches
    if (filteredItems.length === 0) {
        tbodyRaw.innerHTML = `<tr><td colspan="6" style="text-align:center; color:var(--gray); padding: 20px;">No items match your filters.</td></tr>`;
        tbodyRetail.innerHTML = `<tr><td colspan="6" style="text-align:center; color:var(--gray); padding: 20px;">No items match your filters.</td></tr>`;
    }
}

// 4. Attach Live Event Listeners
document.getElementById('filter-item-search').addEventListener('input', renderItems);
document.getElementById('filter-item-category').addEventListener('change', renderItems);
document.getElementById('filter-item-sort').addEventListener('change', renderItems);

// --- SMART CALCULATOR FUNCTIONS ---
function calculateTotalStock() {
    const bulkQty = parseFloat(document.getElementById('item-bulk-qty').value) || 0;
    const piecesPerBulk = parseFloat(document.getElementById('item-units-per-bulk').value) || 0;
    const contentPerUnit = parseFloat(document.getElementById('item-content-per-unit').value) || 1;
    
    // Auto-multiply all 3 layers!
    const totalStock = bulkQty * piecesPerBulk * contentPerUnit;
    document.getElementById('display-total-stock').innerText = formatQty(totalStock);
    
    const unitName = document.getElementById('item-unit').value || 'pcs';
    document.getElementById('display-unit-name').innerText = unitName;
}

function toggleCostMethod() {
    const method = document.querySelector('input[name="cost_method"]:checked').value;
    const label = document.getElementById('cost-label');
    const helper = document.getElementById('cost-helper');
    
    if (method === 'bulk') {
        label.innerText = 'Total Bulk Cost Paid (PHP)';
        helper.innerText = 'System will divide Total Cost by Total Master Stock to get the exact MAC.';
    } else {
        label.innerText = 'Cost Per Single Pack/Piece (PHP)';
        helper.innerText = 'System will divide this Cost by the Net Content per Piece to get the exact MAC.';
    }
}

// --- NEW SUBMIT LISTENER FOR ADD ITEM ---
// --- NEW SUBMIT LISTENER FOR ADD ITEM (PHASE 4 SECURITY UPDATE) ---
document.getElementById('item-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    
    // Get the raw inputs from the form
    const bulkQty = parseFloat(document.getElementById('item-bulk-qty').value) || 0;
    const piecesPerBulk = parseFloat(document.getElementById('item-units-per-bulk').value) || 0;
    const contentPerUnit = parseFloat(document.getElementById('item-content-per-unit').value) || 1;
    const costInput = parseFloat(document.getElementById('item-cost-input').value) || 0;
    const costMethod = document.querySelector('input[name="cost_method"]:checked').value;
    const requiresExpiry = document.getElementById('item-requires-expiry').checked;

    // Send the RAW inputs to the server. The server will do the math securely.
    const payload = {
        type: document.getElementById('item-type').value,
        sku: document.getElementById('item-sku').value,
        name: document.getElementById('item-name').value,
        category_id: document.getElementById('item-category').value,
        unit_of_measure: document.getElementById('item-unit').value,
        reorder_level: parseFloat(document.getElementById('item-reorder').value) || 0,
        requires_expiry: requiresExpiry, // <-- NEW DATA POINT
        
        // Raw calculation inputs
        bulk_qty: bulkQty,
        units_per_bulk: piecesPerBulk,
        content_per_unit: contentPerUnit,
        cost_input: costInput,
        cost_method: costMethod
    };
    
    await apiCall('items.php', 'POST', payload);
    closeModal('item-modal');
    e.target.reset();
    calculateTotalStock(); // Reset the UI span text
    loadItems();
    showToast("Material Added Successfully");
});

async function deleteItem(id) {
    if(!confirm("Delete this material? This will break POS mappings!")) return;
    await apiCall('items.php', 'DELETE', { item_id: id });
    loadItems();
    loadBOM(); 
}

// --- BOM MAPPINGS ---
async function loadBOM() {
    const mappings = await apiCall('bom_mappings.php');
    const tbody = document.getElementById('bom-tbody');
    
    tbody.innerHTML = '';
    
    mappings.forEach(b => {
        const formattedQty = formatQty(b.quantity_needed);

        tbody.innerHTML += `<tr>
            <td><span class="badge">${b.external_product_id}</span></td>
            <td>${b.external_variant_id ? `<span class="badge">${b.external_variant_id}</span>` : '<em>All Variants</em>'}</td>
            <td><strong>${b.raw_material_name}</strong></td>
            <td>${formattedQty} ${b.unit_of_measure} <span style="font-size:0.75rem; color:var(--gray);">(Yield: ${b.yield_percent}%)</span></td>
            <td><button onclick="deleteBOM(${b.mapping_id})">Delete</button></td>
        </tr>`;
    });
}

async function deleteBOM(id) {
    if(!confirm("Delete this POS mapping? Sales will no longer deduct this item.")) return;
    await apiCall('bom_mappings.php', 'DELETE', { mapping_id: id });
    loadBOM();
}

// --- REPORTS & ALERTS ---
// --- REPORTS, ANALYTICS & GRAPH ---
let analyticsChart = null; // Store chart instance so we can destroy it when updating filters

// Set default dates for filters (First day of month to today)
document.addEventListener('DOMContentLoaded', () => {
    const today = new Date();
    const firstDay = new Date(today.getFullYear(), today.getMonth(), 1);
    
    // Format to YYYY-MM-DD
    document.getElementById('filter-start').value = firstDay.toISOString().split('T')[0];
    document.getElementById('filter-end').value = today.toISOString().split('T')[0];
    
    initDashboard(); // The original init call
});

// --- NEW REPORTS TAB SWITCHER ---
function switchReportTab(tab) {
    document.getElementById('tab-analytics').style.color = tab === 'analytics' ? 'var(--primary)' : 'var(--gray)';
    document.getElementById('tab-analytics').style.borderBottomColor = tab === 'analytics' ? 'var(--primary)' : 'transparent';
    document.getElementById('tab-actionable').style.color = tab === 'actionable' ? 'var(--primary)' : 'var(--gray)';
    document.getElementById('tab-actionable').style.borderBottomColor = tab === 'actionable' ? 'var(--primary)' : 'transparent';
    
    document.getElementById('view-analytics').style.display = tab === 'analytics' ? 'block' : 'none';
    document.getElementById('view-actionable').style.display = tab === 'actionable' ? 'block' : 'none'; // Using block instead of flex for stacking
}

// --- UPDATED LOAD REPORTS FUNCTION ---
async function loadReports() {
    const startDate = document.getElementById('filter-start').value;
    const endDate = document.getElementById('filter-end').value;
    const type = document.getElementById('filter-type').value;

    const query = `?start=${startDate} 00:00:00&end=${endDate} 23:59:59&item_type=${type}`;
    const data = await apiCall('reports.php' + query);
    
    // 1. Process Anomalies
    const anomalyBox = document.getElementById('anomaly-alert-box');
    const anomalyList = document.getElementById('anomaly-list');
    if (data.anomalies.length > 0) {
        anomalyList.innerHTML = '';
        data.anomalies.forEach(a => anomalyList.innerHTML += `<li><strong>${a.name}</strong> is currently at ${formatQty(a.stock_level)}</li>`);
        anomalyBox.style.display = 'block';
    } else {
        anomalyBox.style.display = 'none';
    }

    // 2. Process Replenishment
    const repBody = document.getElementById('replenish-tbody');
    repBody.innerHTML = '';
    if (data.replenishment.length === 0) {
        repBody.innerHTML = '<tr><td colspan="4" style="text-align:center; color:var(--gray);">All items are well stocked!</td></tr>';
    } else {
        data.replenishment.forEach(r => {
            repBody.innerHTML += `<tr>
                <td><strong>${r.name}</strong></td>
                <td style="color:#ef4444; font-weight:bold;">${formatQty(r.stock_level)}</td>
                <td>${formatQty(r.reorder_level)}</td>
                <td style="color:#10b981; font-weight:bold;">+${formatQty(r.qty_needed)} ${r.unit_of_measure}</td>
            </tr>`;
        });
    }

    // 3. Process Expiry Risk
    const expBody = document.getElementById('expiry-tbody');
    expBody.innerHTML = '';
    if (data.expiry_risk.length === 0) {
        expBody.innerHTML = '<tr><td colspan="4" style="text-align:center; color:var(--gray);">No items expiring soon.</td></tr>';
    } else {
        data.expiry_risk.forEach(e => {
            let daysColor = e.days_left <= 7 ? '#ef4444' : '#d97706';
            expBody.innerHTML += `<tr>
                <td><strong>${e.name}</strong></td>
                <td style="font-size:0.8rem; color:var(--gray);">#${e.batch_id}</td>
                <td style="color:${daysColor}; font-weight:bold;">${e.days_left} Days (${e.expiry_date})</td>
                <td>${formatQty(e.qty_remaining)} ${e.unit_of_measure}</td>
            </tr>`;
        });
    }

    // 4. Render Ledger Table
    const tbody = document.getElementById('ledger-tbody');
    tbody.innerHTML = '';
    if (data.ledger.length === 0) {
        tbody.innerHTML = '<tr><td colspan="4" style="text-align:center; color:var(--gray);">No transactions found.</td></tr>';
    } else {
        data.ledger.forEach(tx => {
            let typeColor = '#6b7280';
            if (tx.tx_type === 'SALE') typeColor = '#3b82f6';
            if (tx.tx_type === 'RESTOCK' || tx.tx_type === 'TRANSFER_IN') typeColor = '#10b981';
            if (tx.tx_type === 'RETURN_TO_SUPPLIER' || tx.tx_type === 'TRANSFER_OUT') typeColor = '#f59e0b';
            if (tx.tx_type === 'SPOILAGE') typeColor = '#ef4444';
            if (tx.tx_type === 'REFUND') typeColor = '#8b5cf6';
            if (tx.tx_type === 'ADJUSTMENT') typeColor = '#64748b';

            const sign = parseFloat(tx.quantity_changed) > 0 ? '+' : '';
            tbody.innerHTML += `<tr>
                <td style="font-size: 0.85rem; color: #4b5563;">${tx.created_at}</td>
                <td><span style="background:${typeColor}20; color:${typeColor}; padding: 4px 8px; border-radius: 4px; font-size: 0.75rem; font-weight: bold;">${tx.tx_type.replace(/_/g, ' ')}</span></td>
                <td><strong>${tx.name}</strong> <span style="color:var(--gray); font-size:0.8rem;">(${tx.item_type.replace('_', ' ')})</span></td>
                <td style="font-weight:bold; color:${parseFloat(tx.quantity_changed) < 0 ? '#ef4444' : '#10b981'}">${sign}${formatQty(tx.quantity_changed)} ${tx.unit_of_measure}</td>
            </tr>`;
        });
    }

    // 5. Draw Chart.js
    const ctx = document.getElementById('analyticsChart').getContext('2d');
    if (analyticsChart) analyticsChart.destroy();
    analyticsChart = new Chart(ctx, {
        type: 'bar',
        data: {
            labels: ['Sales', 'Restocks & Inbound', 'Spoilage', 'Outbound & Returns', 'Refunds', 'Adjustments'],
            datasets: [{
                label: 'Volume Moved',
                data: [
                    data.chart_data['SALE'], 
                    data.chart_data['RESTOCK'] + data.chart_data['TRANSFER_IN'], 
                    data.chart_data['SPOILAGE'],
                    data.chart_data['RETURN_TO_SUPPLIER'] + data.chart_data['TRANSFER_OUT'],
                    data.chart_data['REFUND'],
                    data.chart_data['ADJUSTMENT']
                ],
                backgroundColor: ['#3b82f6', '#10b981', '#ef4444', '#f59e0b', '#8b5cf6', '#64748b'],
                borderRadius: 4
            }]
        },
        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } } }
    });
}

// --- SETTINGS & API KEY ---
async function loadSettings() {
    const data = await apiCall('settings.php');
    document.getElementById('store-name-display').innerText = data.client_name;
}

async function regenerateKey() {
    if(!confirm("Are you ABSOLUTELY sure? Your POS will stop working until you update it with the new key!")) return;
    
    const data = await apiCall('settings.php', 'POST', { action: 'regenerate_key' });
    
    if (data.success) {
        const container = document.getElementById('new-key-container');
        const input = document.getElementById('new-key-input');
        
        input.value = data.new_api_key;
        container.style.display = 'block';
        showToast("New API Key Generated! Copy it now.");
    }
}

// New Copy to Clipboard Function
function copyApiKey() {
    const input = document.getElementById('new-key-input');
    
    // Select the text
    input.select();
    input.setSelectionRange(0, 99999); // For mobile compatibility
    
    // Copy to clipboard
    navigator.clipboard.writeText(input.value).then(() => {
        showToast("API Key copied to clipboard!");
    }).catch(err => {
        showToast("Failed to copy key. Please select and copy manually.", true);
    });
}

// --- LIVE SYNC ENGINE ---
let lastTxId = null;

// The heartbeat interval (Checks for updates every 3 seconds)
setInterval(async () => {
    try {
        // We use a manual fetch here instead of apiCall() so we don't trigger error 
        // toasts if your internet drops for a second. We want silent background polling.
        const res = await fetch(API_BASE + 'check_updates.php');
        
        if (res.status === 401) {
            window.location.href = 'login.html'; // Kick out if session expired
            return;
        }
        
        const data = await res.json();
        
        if (data.success) {
            // If this is the first check, establish the baseline
            if (lastTxId === null) {
                lastTxId = data.latest_tx;
            } 
            // If the database has a newer transaction than we do...
            else if (data.latest_tx > lastTxId) {
                lastTxId = data.latest_tx;
                
                // Silently refresh the critical data in the background
                loadItems();
                
                // Only refresh the reports if the Reports tab is actively open, 
                // so we don't waste power redrawing hidden Chart.js graphs
                if (document.getElementById('reports-section').classList.contains('active')) {
                    loadReports();
                }

                // Show a brief notification
                showToast("Live Sync: New transaction recorded!");
            }
        }
    } catch (e) {
        // Fail silently on network blips so the user isn't annoyed
    }
}, 3000); // 3000 milliseconds = 3 seconds

// ==========================================
// --- PHASE 6: PROCUREMENT & RECEIVING ---
// ==========================================

function switchProcurementTab(tab) {
    document.getElementById('tab-pos').style.color = tab === 'pos' ? 'var(--primary)' : 'var(--gray)';
    document.getElementById('tab-pos').style.borderBottomColor = tab === 'pos' ? 'var(--primary)' : 'transparent';
    document.getElementById('tab-suppliers').style.color = tab === 'suppliers' ? 'var(--primary)' : 'var(--gray)';
    document.getElementById('tab-suppliers').style.borderBottomColor = tab === 'suppliers' ? 'var(--primary)' : 'transparent';
    
    document.getElementById('table-pos').style.display = tab === 'pos' ? 'table' : 'none';
    document.getElementById('table-suppliers').style.display = tab === 'suppliers' ? 'table' : 'none';
}

// --- SUPPLIERS ---
async function loadSuppliers() {
    const suppliers = await apiCall('suppliers.php');
    const tbody = document.getElementById('suppliers-tbody');
    const select = document.getElementById('po-supplier');
    
    tbody.innerHTML = '';
    select.innerHTML = '<option value="">-- Select Supplier --</option>';
    
    suppliers.forEach(s => {
        tbody.innerHTML += `<tr>
            <td><strong>${s.name}</strong></td>
            <td>${s.contact_person || '-'}</td>
            <td><div style="font-size:0.8rem;">${s.phone || '-'}</div><div style="font-size:0.8rem; color:var(--primary);">${s.email || '-'}</div></td>
            <td><button onclick="deleteSupplier(${s.supplier_id})">Delete</button></td>
        </tr>`;
        select.innerHTML += `<option value="${s.supplier_id}">${s.name}</option>`;
    });
}

document.getElementById('supplier-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const payload = {
        name: document.getElementById('sup-name').value,
        contact_person: document.getElementById('sup-contact').value,
        phone: document.getElementById('sup-phone').value,
        email: document.getElementById('sup-email').value,
        address: document.getElementById('sup-address').value
    };
    await apiCall('suppliers.php', 'POST', payload);
    closeModal('supplier-modal');
    e.target.reset();
    loadSuppliers();
    showToast("Supplier Added");
});

async function deleteSupplier(id) {
    if(!confirm("Delete this supplier?")) return;
    await apiCall('suppliers.php', 'DELETE', { supplier_id: id });
    loadSuppliers();
}

// --- PURCHASE ORDERS ---
async function loadPOs() {
    const pos = await apiCall('purchase_orders.php');
    const tbody = document.getElementById('pos-tbody');
    tbody.innerHTML = '';
    
    pos.forEach(po => {
        let statusBadge = '';
        if(po.status === 'ordered') statusBadge = '<span class="badge" style="background:#fef3c7; color:#d97706;">Ordered</span>';
        else if(po.status === 'partially_received') statusBadge = '<span class="badge" style="background:#e0e7ff; color:#4f46e5;">Partial</span>';
        else if(po.status === 'received') statusBadge = '<span class="badge" style="background:#d1fae5; color:#059669;">Received</span>';

        let actionBtn = '';
        if(po.status !== 'received') {
            actionBtn = `<button onclick="openReceiveModal(${po.po_id}, '${po.po_number}')" style="background:#10b981; color:white;">Receive</button>`;
        } else {
            actionBtn = `<span style="font-size:0.8rem; color:var(--gray);">Completed</span>`;
        }

        tbody.innerHTML += `<tr>
            <td><strong>${po.po_number}</strong></td>
            <td>${po.supplier_name}</td>
            <td style="font-size:0.85rem;">${po.created_at}</td>
            <td>${statusBadge}</td>
            <td>${actionBtn}</td>
        </tr>`;
    });
}

// Dynamic PO Form Rows
function openPOModal() {
    document.getElementById('po-items-container').innerHTML = '';
    addPoRow(); // Add first blank row
    openModal('po-modal');
}

function addPoRow() {
    // We use the globalItemsData loaded from loadItems()
    let itemOptions = '<option value="">- Select Item -</option>';
    globalItemsData.forEach(i => {
        itemOptions += `<option value="${i.item_id}">${i.name} (${i.unit_of_measure})</option>`;
    });

    const rowId = 'po-row-' + Date.now();
    const html = `
        <div id="${rowId}" style="display:flex; gap:10px; margin-bottom:10px; align-items:center;">
            <select class="po-item-select" style="flex:2; padding:8px; border-radius:4px; border:1px solid var(--border);" required>${itemOptions}</select>
            <input type="number" class="po-qty" placeholder="Qty" step="0.01" style="flex:1; padding:8px; border-radius:4px; border:1px solid var(--border);" required>
            <input type="number" class="po-cost" placeholder="Unit Cost" step="0.0001" style="flex:1; padding:8px; border-radius:4px; border:1px solid var(--border);" required>
            <button type="button" onclick="document.getElementById('${rowId}').remove()" style="background:#fee2e2; color:#ef4444; border:none; padding:8px 12px; border-radius:4px; cursor:pointer;"><i class="fas fa-times"></i></button>
        </div>
    `;
    document.getElementById('po-items-container').insertAdjacentHTML('beforeend', html);
}

document.getElementById('po-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const items = [];
    const rows = document.getElementById('po-items-container').children;
    
    for(let r of rows) {
        items.push({
            item_id: r.querySelector('.po-item-select').value,
            qty: r.querySelector('.po-qty').value,
            unit_cost: r.querySelector('.po-cost').value
        });
    }

    const payload = {
        supplier_id: document.getElementById('po-supplier').value,
        shipping_fee: document.getElementById('po-shipping').value,
        items: items
    };

    await apiCall('purchase_orders.php', 'POST', payload);
    closeModal('po-modal');
    e.target.reset();
    loadPOs();
    showToast("Purchase Order Drafted");
});

// --- SMART RECEIVING ENGINE ---
let receivingPOItems = [];

async function openReceiveModal(po_id, po_number) {
    document.getElementById('receive-po-id').value = po_id;
    document.getElementById('receive-po-title').innerText = "Receive Delivery: " + po_number;
    
    receivingPOItems = await apiCall('purchase_orders.php?po_id=' + po_id);
    const tbody = document.getElementById('receive-tbody');
    tbody.innerHTML = '';

    receivingPOItems.forEach((i, index) => {
        const pendingQty = parseFloat(i.qty_ordered) - parseFloat(i.qty_received);
        if (pendingQty <= 0) return; // Already fully received

        // Smart Expiry Check: Only show Date input if the Master Item requires it!
        let expiryInput = `<span style="font-size:0.75rem; color:var(--gray);">Not required</span>`;
        if (i.requires_expiry == 1) {
            expiryInput = `<input type="date" class="rec-expiry" data-idx="${index}" style="width:100%; padding:6px; border:1px solid #f59e0b; border-radius:4px; outline:none;" required>`;
        }

        tbody.innerHTML += `
            <tr>
                <td><strong>${i.name}</strong></td>
                <td>${i.qty_ordered} ${i.unit_of_measure}</td>
                <td style="color:#d97706; font-weight:bold;">${pendingQty}</td>
                <td><input type="number" class="rec-qty" data-idx="${index}" max="${pendingQty}" value="${pendingQty}" step="0.0001" style="width:100%; padding:6px; border:1px solid var(--border); border-radius:4px;" required></td>
                <td>${expiryInput}</td>
            </tr>
        `;
    });
    
    openModal('receive-modal');
}

document.getElementById('receive-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    
    const po_id = document.getElementById('receive-po-id').value;
    const itemsPayload = [];
    
    // Scrape data from the dynamic rows
    const rows = document.getElementById('receive-tbody').querySelectorAll('tr');
    rows.forEach(row => {
        const qtyInput = row.querySelector('.rec-qty');
        const expiryInput = row.querySelector('.rec-expiry');
        const idx = qtyInput.getAttribute('data-idx');
        const originalData = receivingPOItems[idx];

        if(parseFloat(qtyInput.value) > 0) {
            itemsPayload.push({
                po_item_id: originalData.po_item_id,
                item_id: originalData.item_id,
                unit_cost: originalData.unit_cost, // Passed to calculate MAC
                qty_receiving: qtyInput.value,
                expiry_date: expiryInput ? expiryInput.value : null
            });
        }
    });

    if(itemsPayload.length === 0) { showToast("Enter at least 1 item to receive.", true); return; }

    await apiCall('purchase_orders.php', 'PUT', { po_id: po_id, items: itemsPayload });
    closeModal('receive-modal');
    loadPOs();
    loadItems(); // Master stock increased!
    loadReports(); // Ledger updated!
    showToast("Inventory Received successfully!");
});

// ==========================================
// --- PHASE 7: LOGISTICS & TRANSFERS ---
// ==========================================

function switchLogisticsTab(tab) {
    document.getElementById('tab-inbound').style.color = tab === 'inbound' ? 'var(--primary)' : 'var(--gray)';
    document.getElementById('tab-inbound').style.borderBottomColor = tab === 'inbound' ? 'var(--primary)' : 'transparent';
    document.getElementById('tab-outbound').style.color = tab === 'outbound' ? 'var(--primary)' : 'var(--gray)';
    document.getElementById('tab-outbound').style.borderBottomColor = tab === 'outbound' ? 'var(--primary)' : 'transparent';
    
    document.getElementById('table-inbound').style.display = tab === 'inbound' ? 'table' : 'none';
    document.getElementById('table-outbound').style.display = tab === 'outbound' ? 'table' : 'none';
}

async function loadTransfers() {
    // We need to know our own branch ID to separate inbound vs outbound
    // A quick hack is to fetch settings or just rely on the API payload structure
    const transfers = await apiCall('transfers.php');
    const tbodyIn = document.getElementById('inbound-tbody');
    const tbodyOut = document.getElementById('outbound-tbody');
    
    tbodyIn.innerHTML = '';
    tbodyOut.innerHTML = '';

    transfers.forEach(t => {
        let statusBadge = t.status === 'pending' 
            ? '<span class="badge" style="background:#fef3c7; color:#d97706;"><i class="fas fa-truck"></i> In Transit</span>'
            : '<span class="badge" style="background:#d1fae5; color:#059669;">Completed</span>';
        
        // Build a mini-list of items for the table view
        let itemList = t.items.map(i => `${parseFloat(i.qty)}x ${i.name}`).join('<br>');
        
        // If the 'to_branch' name matches our store name (or we check ID), it's inbound.
        // For simplicity, if 'to_branch' is NOT null and we are viewing it as a receiver:
        // Wait, the API returns from_branch and to_branch names. 
        // We will just place it in both for now, or you can filter by who created it.
        // Let's assume if status is pending and we didn't create it, it's inbound.
        
        let rowHtml = `<tr>
            <td style="font-size:0.85rem;">${t.created_at}</td>
            <td><strong>${t.from_branch || '-'}</strong> <i class="fas fa-arrow-right" style="color:#9ca3af; margin:0 5px;"></i> <strong>${t.to_branch || '-'}</strong></td>
            <td style="font-size:0.8rem; color:#4b5563;">${itemList}</td>
            <td>${statusBadge}</td>`;

        // If it's pending, show an Accept button on Inbound
        if (t.status === 'pending') {
            rowHtml += `<td><button onclick="acceptTransfer(${t.transfer_id})" style="background:#10b981; color:white;">Accept Delivery</button></td></tr>`;
            tbodyIn.innerHTML += rowHtml;
            
            // Also show in Outbound but without Accept button
            tbodyOut.innerHTML += rowHtml.replace('<td><button', '<td style="display:none;"><button').replace('Accept Delivery</button></td>', '</td><td>-</td>');
        } else {
            rowHtml += `<td>-</td></tr>`;
            tbodyIn.innerHTML += rowHtml;
            tbodyOut.innerHTML += rowHtml;
        }
    });
}

async function openNewTransferModal() {
    const branches = await apiCall('transfers.php?action=branches');
    const select = document.getElementById('transfer-branch');
    select.innerHTML = '<option value="">-- Select Destination Branch --</option>';
    branches.forEach(b => select.innerHTML += `<option value="${b.branch_id}">${b.branch_name}</option>`);
    
    document.getElementById('transfer-items-container').innerHTML = '';
    addTransferRow();
    openModal('transfer-modal');
}

function addTransferRow() {
    let itemOptions = '<option value="">- Select Item -</option>';
    globalItemsData.forEach(i => itemOptions += `<option value="${i.item_id}">${i.name} (Stock: ${parseFloat(i.stock_level)})</option>`);

    const rowId = 'tr-row-' + Date.now();
    const html = `
        <div id="${rowId}" style="display:flex; gap:10px; margin-bottom:10px; align-items:center;">
            <select class="tr-item" style="flex:2; padding:8px; border-radius:4px; border:1px solid var(--border);" required>${itemOptions}</select>
            <input type="number" class="tr-qty" placeholder="Qty to Send" step="0.0001" style="flex:1; padding:8px; border-radius:4px; border:1px solid var(--border);" required>
            <button type="button" onclick="document.getElementById('${rowId}').remove()" style="background:#fee2e2; color:#ef4444; border:none; padding:8px 12px; border-radius:4px; cursor:pointer;"><i class="fas fa-times"></i></button>
        </div>
    `;
    document.getElementById('transfer-items-container').insertAdjacentHTML('beforeend', html);
}

document.getElementById('transfer-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const items = [];
    const rows = document.getElementById('transfer-items-container').children;
    
    for(let r of rows) {
        items.push({
            item_id: r.querySelector('.tr-item').value,
            qty: r.querySelector('.tr-qty').value
        });
    }

    await apiCall('transfers.php', 'POST', { to_branch_id: document.getElementById('transfer-branch').value, items: items });
    closeModal('transfer-modal');
    e.target.reset();
    loadTransfers();
    loadItems(); // Refresh stock
    showToast("Stock Transfer Sent!");
});

async function acceptTransfer(id) {
    if(!confirm("Are you sure you want to accept this transfer into your local inventory?")) return;
    await apiCall('transfers.php', 'PUT', { transfer_id: id });
    loadTransfers();
    loadItems();
    showToast("Transfer Accepted and Stock Updated!");
}

// ==========================================
// --- PHASE 8: PHYSICAL STOCKTAKES ---
// ==========================================

async function loadStocktakes() {
    const stocktakes = await apiCall('stocktakes.php');
    const tbody = document.getElementById('stocktakes-tbody');
    tbody.innerHTML = '';
    
    stocktakes.forEach(st => {
        tbody.innerHTML += `<tr>
            <td><strong>${st.completed_at}</strong></td>
            <td>${st.admin_name}</td>
            <td><span class="badge" style="background:#d1fae5; color:#059669;">Completed</span></td>
        </tr>`;
    });
}

function openStocktakeModal() {
    const tbody = document.getElementById('stocktake-tbody');
    tbody.innerHTML = '';
    
    // We use the already loaded globalItemsData to generate the count sheet!
    globalItemsData.forEach(i => {
        tbody.innerHTML += `<tr>
            <td>${i.sku || '-'}</td>
            <td><strong>${i.name}</strong></td>
            <td style="color:var(--gray);">${formatQty(i.stock_level)} ${i.unit_of_measure}</td>
            <td><input type="number" class="st-count" data-itemid="${i.item_id}" placeholder="Counted Qty" step="0.0001" style="width:100%; padding:6px; border:1px solid var(--border); border-radius:4px;"></td>
        </tr>`;
    });
    
    openModal('stocktake-modal');
}

document.getElementById('stocktake-form').addEventListener('submit', async (e) => {
    e.preventDefault();
    const countData = [];
    
    const inputs = document.querySelectorAll('.st-count');
    inputs.forEach(input => {
        if (input.value !== "") { // Only push items they actually counted
            countData.push({
                item_id: input.getAttribute('data-itemid'),
                counted_qty: input.value
            });
        }
    });

    if (countData.length === 0) {
        showToast("Please enter at least one count.", true);
        return;
    }

    await apiCall('stocktakes.php', 'POST', { counts: countData });
    closeModal('stocktake-modal');
    loadStocktakes();
    loadItems(); // Master stock is updated!
    showToast("Stocktake Completed. Variances Adjusted!");
});