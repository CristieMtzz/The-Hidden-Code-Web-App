/* global Chart, Swal, getPublicPrefix, showToast */
'use strict';

let volumeChartInstance = null;
let weightChartInstance = null;
const urlParams = new URLSearchParams(window.location.search);
const viewUserId = urlParams.get('userId');
const returnUrlParam = urlParams.get('return');
let CONTEXT_READY = false;
let TARGET_USER_ID = null;
const PAGE_TAG = '[analisis]';
const PLACEHOLDER_DATA = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="200" height="250"><rect width="100%" height="100%" fill="#0a0a0a"/><text x="50%" y="50%" dominant-baseline="middle" text-anchor="middle" fill="#333" font-family="Inter, sans-serif" font-size="12">Sin imagen</text></svg>');

document.addEventListener('DOMContentLoaded', async function() {
    try { console.log(PAGE_TAG, 'init force close'); } catch(e) {}
    forceCloseComparison();
    async function resolveUserContext() {
        try { console.log(PAGE_TAG, '[context] resolving user'); } catch(e) {}
        let tries = 0; let ctxAbort = null; let done = false;
        while (!done) {
            tries++;
            try {
                if (ctxAbort) { try { ctxAbort.abort(); } catch(_){} }
                ctxAbort = new AbortController();
                const signal = ctxAbort.signal;
                const timeoutMs = 2500;
                const timer = setTimeout(function(){ try { ctxAbort.abort(); } catch(_){} }, timeoutMs);
                const r = await fetch('../../me.php?t=' + Date.now() + '&retry=' + String(tries), { credentials: 'include', cache: 'no-store', signal, headers: { 'Accept': 'application/json', 'Cache-Control': 'no-store, no-cache, must-revalidate', 'Pragma': 'no-cache' } });
                if (r.status === 401) { window.location.href = 'login.html'; return; }
                const txt = await r.text();
                let data; try { data = JSON.parse(txt); } catch(_) { throw new Error('invalid_json'); }
                if (!data || !data.authenticated) { throw new Error('not_authenticated'); }
                const role = data.user.role;
                window.currentUser = data.user;
                const navTuEspacio = document.querySelector('.nav-links a[href="espacio.html"]');
                if (navTuEspacio && (role === 'admin' || role === 'coach')) {
                    navTuEspacio.remove();
                }
                TARGET_USER_ID = (role === 'admin' || role === 'coach') && viewUserId ? viewUserId : data.user.id;
                if ((role === 'admin' || role === 'coach') && viewUserId) {
                    try {
                        const r2 = await fetch('../../me.php?view_user_id=' + viewUserId + '&t=' + Date.now(), { credentials: 'include', cache: 'no-store', headers: { 'Accept': 'application/json', 'Cache-Control': 'no-store, no-cache, must-revalidate', 'Pragma': 'no-cache' } });
                        const txt2 = await r2.text();
                        let targetData; try { targetData = JSON.parse(txt2); } catch(_) { targetData = null; }
                        if (targetData && targetData.user) {
                            const t = document.querySelector('.page-title');
                            if (t) t.innerHTML += ' <span style="font-size:20px; color:#666;">/ ' + targetData.user.name + '</span>';
                        }
                    } catch(e) {
                        console.error(PAGE_TAG, e);
                        if (typeof showToast === 'function') showToast('Error al cargar el atleta objetivo', 'error');
                    }
                }
                CONTEXT_READY = true;
                done = true;
                try { console.log(PAGE_TAG, '[context] ready for user:', TARGET_USER_ID); } catch(e) {}
                clearTimeout(timer);
            } catch(e) {
                const delay = Math.min(Math.pow(1.7, Math.min(tries, 6)) * 250, 6000);
                await new Promise(res => setTimeout(res, delay));
                if (tries >= 6) { showToast && showToast('No se pudo cargar contexto de usuario', 'error'); done = true; }
            }
        }
    }
    await resolveUserContext();
    if (!CONTEXT_READY) { setView('content'); return; }
    const backBtn = document.querySelector('a.back-btn');
    if (backBtn) {
        backBtn.onclick = function(e){ e.preventDefault(); goBackToUserSpace(); };
        const role = (typeof currentUser === 'object' && currentUser) ? currentUser.role : null;
        backBtn.href = returnUrlParam
            ? returnUrlParam
            : ((role === 'admin' || role === 'coach') ? ('espacio.html?userId=' + TARGET_USER_ID) : 'espacio.html');
    }
    try { console.log(PAGE_TAG, '[flow] start loadData'); } catch(e) {}
    await loadData();
    try { console.log(PAGE_TAG, '[flow] end loadData'); } catch(e) {}
    try { console.log(PAGE_TAG, '[flow] start loadPhotos'); } catch(e) {}
    await loadPhotos();
    try { console.log(PAGE_TAG, '[flow] end loadPhotos'); } catch(e) {}
    setView('content');
    try { console.log(PAGE_TAG, '[flow] setView content'); } catch(e) {}
    document.getElementById('trackDate').valueAsDate = new Date();
    document.getElementById('prDate').valueAsDate = new Date();
});

async function loadData() {
    if (!CONTEXT_READY || !TARGET_USER_ID) { try { console.log(PAGE_TAG, 'context not ready, skip loadData'); } catch(e) {} return; }
    let url = '../../api_analisis.php?user_id=' + TARGET_USER_ID + '&nocache=' + Date.now();
    try { console.log(PAGE_TAG, 'request url=', url); } catch(e) {}
    let tries = 0; let abortCtl = null; let done = false;
    while (!done) {
        tries++;
        try {
        if (abortCtl) { try { abortCtl.abort(); } catch(_){} }
        abortCtl = new AbortController();
        const signal = abortCtl.signal;
        const timer = setTimeout(function(){ try { abortCtl.abort(); } catch(_){} }, 2500);
        const r = await fetch(url, { credentials: 'include', cache: 'no-store', signal, headers: { 'Accept': 'application/json', 'Cache-Control': 'no-store, no-cache, must-revalidate', 'Pragma': 'no-cache' } });
        const status = r.status;
        let payload; let text = '';
        try { payload = await r.json(); text = JSON.stringify(payload); } catch (e) { try { text = await r.text(); } catch(_) { text = ''; } }
        try { console.log(PAGE_TAG, 'status=', status, 'payload=', text); } catch(e) {}
        if (payload && payload.success) {
            renderDashboard(payload.data);
        } else if (typeof showToast === 'function') {
            showToast((payload && payload.error) || 'Error al cargar análisis', 'error');
        }
        done = true;
        clearTimeout(timer);
    } catch (err) {
        console.error(PAGE_TAG, 'error=', err);
        if (typeof showToast === 'function') {
            const delay = Math.min(Math.pow(1.7, Math.min(tries, 6)) * 250, 6000);
            showToast('Error de conexión al cargar análisis. Reintentando en ' + Math.round(delay/1000) + 's (' + tries + ')', 'error');
        }
        await new Promise(res => setTimeout(res, Math.min(Math.pow(1.7, Math.min(tries, 6)) * 250, 6000)));
        if (tries >= 6) { showToast && showToast('No se pudo cargar el análisis', 'error'); done = true; }
    }
    }
}

function renderDashboard(data) {
    document.getElementById('kpiRpe').textContent = data.rpe;
    document.getElementById('kpiConstancy').textContent = data.constancy;
    document.getElementById('kpiCompletion').textContent = (data.routine_completion || 0) + '%';
    
    const lastVol = data.volume_history.length > 0 ? data.volume_history[data.volume_history.length - 1].volumen_carga : 0;
    document.getElementById('kpiVolume').textContent = parseFloat(lastVol).toLocaleString('es-MX') + ' kg';

    renderChart(
        'volumeChart', 
        volumeChartInstance, 
        data.volume_history.map(d => new Date(d.fecha).toLocaleDateString()), 
        data.volume_history.map(d => d.volumen_carga),
        'Volumen de Carga (kg)',
        '#3b82f6',
        (chart) => volumeChartInstance = chart
    );

    renderChart(
        'weightChart', 
        weightChartInstance, 
        data.weight_history.map(d => new Date(d.fecha).toLocaleDateString()), 
        data.weight_history.map(d => d.peso),
        'Peso Corporal (kg)',
        '#fdb931',
        (chart) => weightChartInstance = chart
    );

    const prContainer = document.getElementById('prContainer');
    if(data.prs.length > 0) {
        prContainer.innerHTML = '';
        data.prs.forEach(pr => {
            const dateStr = new Date(pr.fecha).toLocaleDateString();
            prContainer.innerHTML += `
                <div class="pr-card">
                    <button class="btn-delete-pr" onclick="deletePR(${pr.id_pr})" title="Eliminar">&times;</button>
                    <div>
                        <div class="pr-exercise">${pr.ejercicio}</div>
                        <div class="pr-weight">${pr.peso} <span style="font-size:12px; color: #666;">KG</span></div>
                    </div>
                    <div class="pr-date">${dateStr}</div>
                </div>
            `;
        });
    } else {
        prContainer.innerHTML = '<div style="color: #666; font-size: 14px; grid-column: 1/-1; text-align: center;">No hay registros de PR aún.</div>';
    }
}

function renderChart(canvasId, chartInstance, labels, data, label, color, setInstance) {
    const ctx = document.getElementById(canvasId).getContext('2d');
    if(chartInstance) chartInstance.destroy();
    const isMobile = (window.innerWidth || document.documentElement.clientWidth) <= 640;

    const newChart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: label,
                data: data,
                borderColor: color,
                backgroundColor: (context) => {
                    const ctx = context.chart.ctx;
                    const gradient = ctx.createLinearGradient(0, 0, 0, 400);
                    gradient.addColorStop(0, color + '66'); // 40% opacity
                    gradient.addColorStop(1, color + '00'); // 0% opacity
                    return gradient;
                },
                borderWidth: 3,
                fill: true,
                tension: 0.4,
                pointBackgroundColor: '#111',
                pointBorderColor: color,
                pointBorderWidth: 2,
                pointRadius: isMobile ? 4 : 5,
                pointHoverRadius: isMobile ? 6 : 7,
                pointHoverBackgroundColor: color,
                pointHoverBorderColor: '#fff',
                pointHoverBorderWidth: 2
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            devicePixelRatio: window.devicePixelRatio || 2, // Force High DPI
            layout: {
                padding: {
                    top: 20,
                    right: 20,
                    bottom: 20, // Adjusted for PC
                    left: 20
                }
            },
            interaction: {
                mode: 'index',
                intersect: false,
            },
            plugins: {
                legend: { display: false },
                tooltip: {
                    mode: 'index',
                    intersect: false,
                    backgroundColor: 'rgba(0,0,0,0.9)',
                    titleColor: '#fff',
                    titleFont: { family: 'Inter', size: 13, weight: '600' },
                    bodyColor: '#ccc',
                    bodyFont: { family: 'Inter', size: 12 },
                    borderColor: 'rgba(255,255,255,0.1)',
                    borderWidth: 1,
                    padding: 10,
                    displayColors: false,
                    cornerRadius: 8,
                    callbacks: {
                        label: function(context) {
                            return context.parsed.y.toLocaleString('es-MX') + ' kg';
                        }
                    }
                }
            },
            scales: {
                y: {
                    grid: { 
                        color: 'rgba(255,255,255,0.05)', 
                        drawBorder: false 
                    },
                    ticks: { 
                        color: '#666', 
                        font: { family: 'Inter', size: 10 },
                        padding: 10,
                        maxTicksLimit: isMobile ? 5 : 6 
                    },
                    beginAtZero: false
                },
                x: {
                    grid: { 
                        display: false,
                        drawBorder: false 
                    },
                    ticks: { 
                        color: '#666', 
                        font: { family: 'Inter', size: 10 },
                        padding: 10,
                        autoSkip: true, 
                        maxTicksLimit: isMobile ? 8 : 12, // Increased for PC
                        maxRotation: 0, 
                        minRotation: 0 
                    }
                }
            }
        }
    });
    setInstance(newChart);
}

function openTrackingModal() { console.log('switch to tracking'); document.getElementById('trackingModal').classList.add('active'); }
function openPRModal() { console.log('switch to pr'); document.getElementById('prModal').classList.add('active'); }
function closeModals() {
    console.log('close modals');
    document.getElementById('trackingModal').classList.remove('active');
    document.getElementById('prModal').classList.remove('active');
}

function saveTracking() {
    const date = document.getElementById('trackDate').value;
    const rpe = document.getElementById('trackRpe').value;
    const vol = document.getElementById('trackVol').value;

    if(!date || !rpe || !vol) {
        Swal.fire({
            icon: 'error',
            title: 'Faltan datos',
            text: 'Por favor completa todos los campos',
            confirmButtonText: 'ENTENDIDO'
        });
        return;
    }

    fetch('../../api_analisis.php?action=tracking&user_id=' + TARGET_USER_ID, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({ fecha: date, rpe: rpe, volumen: vol })
    })
    .then(r => r.json())
    .then(res => {
        if(res.success) {
            closeModals();
            loadData();
            Swal.fire({
                icon: 'success',
                title: 'Registrado',
                text: 'Sesión guardada correctamente',
                timer: 2000,
                showConfirmButton: false
            });
        } else {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: res.error,
                confirmButtonText: 'CERRAR'
            });
        }
    });
}

function savePR() {
    const date = document.getElementById('prDate').value;
    const exercise = document.getElementById('prExercise').value;
    const weight = document.getElementById('prWeight').value;

    if(!date || !exercise || !weight) {
        Swal.fire({
            icon: 'error',
            title: 'Faltan datos',
            text: 'Por favor completa todos los campos',
            confirmButtonText: 'ENTENDIDO'
        });
        return;
    }

    fetch('../../api_analisis.php?action=pr&user_id=' + TARGET_USER_ID, {
        method: 'POST',
        headers: {'Content-Type': 'application/json'},
        body: JSON.stringify({ fecha: date, ejercicio: exercise, peso: weight })
    })
    .then(r => r.json())
    .then(res => {
        if(res.success) {
            closeModals();
            loadData();
            Swal.fire({
                icon: 'success',
                title: 'PR Guardado',
                text: '¡Nuevo récord registrado!',
                timer: 2000,
                showConfirmButton: false
            });
        } else {
            Swal.fire({
                icon: 'error',
                title: 'Error',
                text: res.error,
                confirmButtonText: 'CERRAR'
            });
        }
    })
}

function deletePR(id) {
    if (!id) return;
    Swal.fire({
        title: '¿ELIMINAR PR?',
        text: 'No podrás revertir esta acción.',
        icon: 'warning',
        showCancelButton: true,
        confirmButtonText: 'SÍ, ELIMINAR',
        cancelButtonText: 'CANCELAR',
        background: '#111',
        color: '#fff',
        confirmButtonColor: '#ef4444',
        cancelButtonColor: 'transparent'
    }).then((result) => {
        if (result.isConfirmed) {
            fetch('../../api_analisis.php?action=pr&user_id=' + TARGET_USER_ID, {
                method: 'DELETE',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ id_pr: id })
            })
            .then(r => r.json())
            .then(res => {
                if (res.success) {
                    showToast && showToast('PR eliminado');
                    loadData();
                } else {
                    Swal.fire({ icon: 'error', title: 'Error', text: res.error || 'No se pudo eliminar' });
                }
            })
            .catch(() => Swal.fire({ icon: 'error', title: 'Error de conexión' }));
        }
    });
}

let photosData = [];
let photosLoadTries = 0;

// Helper to fix paths
function __normPhotoPath(p) {
    if (!p) return '';
    let s = String(p).trim();
    s = s.replace(/\\/g, '/');
    s = s.replace(/^\/?public\//i, ''); // Strip leading public/ if present in DB
    s = s.replace(/^\/+/, ''); // Strip leading slash
    return s;
}

// Robust path builder
function __buildPhotoUrl(dbPath) {
    const clean = __normPhotoPath(dbPath);
    // Always return absolute path from site root to avoid relative path issues
    // Assuming site structure is: domain.com/public/uploads/...
    // If user is at domain.com/proceso (rewritten), /public/... works.
    // If user is at domain.com/public/pages/user/proceso.html, /public/... works.
    return '/public/' + clean;
}

async function loadPhotos() {
    if (!CONTEXT_READY || !TARGET_USER_ID) { try { console.log(PAGE_TAG, 'context not ready, skip loadPhotos'); } catch(e) {} return; }
    
    // Use getPublicPrefix for API call to be safe with relative location of script
    const prefix = (typeof getPublicPrefix === 'function') ? getPublicPrefix() : '../../';
    let url = prefix + 'api_proceso.php?action=fotos&user_id=' + TARGET_USER_ID;
    url = url + '&nocache=' + Date.now();
    
    console.log(PAGE_TAG, 'request url=', url);
    let tries = 0; let abortCtl = null; let done = false;
    while (!done) {
        tries++;
        try {
        if (abortCtl) { try { abortCtl.abort(); } catch(_){} }
        abortCtl = new AbortController();
        const signal = abortCtl.signal;
        const timer = setTimeout(function(){ try { abortCtl.abort(); } catch(_){} }, 2500);
        const r = await fetch(url, { credentials: 'include', cache: 'no-store', signal, headers: { 'Accept': 'application/json', 'Cache-Control': 'no-store, no-cache, must-revalidate', 'Pragma': 'no-cache' } });
        const status = r.status;
        let payload; let text = '';
        try { payload = await r.json(); text = JSON.stringify(payload); } catch (e) { try { text = await r.text(); } catch (_) { text = ''; } }
        console.log(PAGE_TAG, 'status=', status, 'payload=', text);
        if (!r.ok || !payload || payload.success !== true) {
            throw new Error((payload && payload.error) || 'Error al cargar fotos');
        }
        photosData = payload.data || [];
        renderPhotosHistory(photosData);
        if (photosData.length > 1) {
            const container = document.getElementById('photosHistory');
            // Remove existing button if any
            const existingBtn = container.querySelector('.compare-btn-wrapper');
            if(existingBtn) existingBtn.remove();

            const btnDiv = document.createElement('div');
            btnDiv.className = 'compare-btn-wrapper';
            btnDiv.style.marginBottom = '32px';
            const btn = document.createElement('button');
            btn.className = 'btn-action';
            btn.style.width = '100%';
            btn.style.display = 'flex';
            btn.style.justifyContent = 'center';
            btn.style.alignItems = 'center';
            btn.style.gap = '12px';
            btn.style.fontSize = '18px'; // Larger font
            btn.style.padding = '20px'; // Larger padding
            btn.style.background = 'var(--primary)';
            btn.style.color = 'black';
            btn.style.borderRadius = '16px';
            btn.style.marginTop = '0';
            btn.style.boxShadow = '0 4px 15px rgba(253, 185, 49, 0.2)';
            btn.style.border = 'none';
            btn.style.cursor = 'pointer';
            btn.style.fontFamily = "'Anton', sans-serif"; // Premium font
            btn.style.textTransform = 'uppercase';
            btn.style.letterSpacing = '1px';
            btn.style.fontWeight = '400';
            btn.style.clipPath = 'none';
            btn.innerHTML = '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5"><path d="M9 18l6-6-6-6"/></svg> COMPARAR ANTES / DESPUÉS';
            
            btn.onmouseover = function() {
                this.style.transform = 'translateY(-3px)';
                this.style.boxShadow = '0 10px 25px rgba(253, 185, 49, 0.4)'; // Stronger glow
                this.style.background = '#ffc107'; // Brighter gold
            };
            btn.onmouseout = function() {
                this.style.transform = 'translateY(0)';
                this.style.boxShadow = '0 4px 15px rgba(253, 185, 49, 0.2)';
                this.style.background = 'var(--primary)';
            };
            btn.style.transition = 'all 0.3s cubic-bezier(0.25, 0.8, 0.25, 1)';
            
            btn.onclick = function(){ console.log(PAGE_TAG, 'switch to compare'); openComparison(); };
            btnDiv.appendChild(btn);
            if (container.children.length > 0) {
                container.insertBefore(btnDiv, container.children[1]); 
            } else {
                container.appendChild(btnDiv);
            }
        } else {
            forceCloseComparison();
        }
        done = true;
        clearTimeout(timer);
    } catch (err) {
        console.error(PAGE_TAG, 'error=', err);
        forceCloseComparison();
        photosLoadTries++;
        const delay = Math.min(Math.pow(1.7, Math.min(photosLoadTries, 6)) * 250, 6000);
        if (typeof showToast === 'function') showToast('Error al cargar fotos de progreso. Reintentando en ' + Math.round(delay/1000) + 's (' + photosLoadTries + ')...', 'error');
        await new Promise(res => setTimeout(res, delay));
        if (photosLoadTries >= 6) { showToast && showToast('No se pudo cargar fotos de progreso', 'error'); done = true; }
    }
    }
}

function renderPhotosHistory(data) {
    const container = document.getElementById('photosHistory');
    container.innerHTML = '';
    const title = document.createElement('h3');
    title.textContent = 'Historial de Fotos';
    title.style.color = 'white';
    title.style.fontFamily = 'Anton';
    title.style.textTransform = 'uppercase';
    title.style.letterSpacing = '1px';
    title.style.marginBottom = '12px';
    container.appendChild(title);
    if (!Array.isArray(data) || data.length === 0) {
        const p = document.createElement('p');
        p.textContent = 'Aún no hay fotos registradas.';
        p.style.color = '#666';
        p.style.fontSize = '14px';
        p.style.maxWidth = '620px';
        container.appendChild(p);
        return;
    }
    data.forEach(item => {
        const row = document.createElement('div');
        row.className = 'history-item';
        const dateDiv = document.createElement('div');
        dateDiv.className = 'history-date';
        dateDiv.textContent = new Date(item.fecha).toLocaleDateString();
        row.appendChild(dateDiv);
        const photosRow = document.createElement('div');
        photosRow.className = 'photos-row';
        const types = ['foto_frente','foto_espalda','foto_perfil_der','foto_perfil_izq'];
        const labels = ['Frente','Espalda','Perfil Der.','Perfil Izq.'];
        for (let i = 0; i < types.length; i++) {
            const key = types[i];
            const label = labels[i];
            const cell = document.createElement('div');
            if (item[key]) {
                const img = document.createElement('img');
                const src = __buildPhotoUrl(item[key]);
                img.src = src; 
                img.style.width = '100%';
                img.style.height = '150px';
                img.style.objectFit = 'cover';
                img.style.cursor = 'zoom-in';
                img.onclick = function(){ window.open(this.src); };
                img.onerror = function(){
                    this.onerror = null;
                    const ph = document.createElement('div');
                    ph.style.height = '150px';
                    ph.style.display = 'flex';
                    ph.style.alignItems = 'center';
                    ph.style.justifyContent = 'center';
                    ph.style.background = '#0a0a0a';
                    ph.style.border = '1px dashed #333';
                    const txt = document.createElement('span');
                    txt.style.color = '#444';
                    txt.style.fontSize = '12px';
                    txt.style.textTransform = 'uppercase';
                    txt.style.fontFamily = 'Anton, sans-serif';
                    txt.textContent = 'No encontrada';
                    cell.replaceChild(ph, this);
                    ph.appendChild(txt);
                };
                cell.appendChild(img);
                const l = document.createElement('div');
                l.style.color = '#888';
                l.style.fontSize = '11px';
                l.style.marginTop = '6px';
                l.style.textTransform = 'uppercase';
                l.style.fontFamily = 'Anton';
                l.style.letterSpacing = '1px';
                l.textContent = label;
                cell.appendChild(l);
            } else {
                const ph = document.createElement('div');
                ph.style.height = '150px';
                ph.style.display = 'flex';
                ph.style.alignItems = 'center';
                ph.style.justifyContent = 'center';
                ph.style.background = '#0a0a0a';
                ph.style.border = '1px solid #333';
                ph.style.color = '#333';
                ph.style.fontSize = '10px';
                ph.style.textTransform = 'uppercase';
                ph.textContent = 'Sin foto';
                cell.appendChild(ph);
                const l2 = document.createElement('div');
                l2.style.color = '#888';
                l2.style.fontSize = '11px';
                l2.style.marginTop = '6px';
                l2.style.textTransform = 'uppercase';
                l2.style.fontFamily = 'Anton';
                l2.style.letterSpacing = '1px';
                l2.textContent = label;
                cell.appendChild(l2);
            }
            photosRow.appendChild(cell);
        }
        row.appendChild(photosRow);
        container.appendChild(row);
    });
}

function openComparison() {
    console.log('switch to compare');
    if (!Array.isArray(photosData) || photosData.length < 2) {
        if (typeof showToast === 'function') showToast('No hay fotos suficientes para comparar', 'error');
        forceCloseComparison();
        return;
    }
    const modal = document.getElementById('comparisonModal');
    const selBefore = document.getElementById('compareBeforeDate');
    const selAfter = document.getElementById('compareAfterDate');
    
    selBefore.innerHTML = '';
    selAfter.innerHTML = '';
    
    photosData.forEach((p, idx) => {
        const date = new Date(p.fecha).toLocaleDateString('es-ES', { day: '2-digit', month: 'short', year: 'numeric' });
        const opt1 = new Option(date, idx);
        const opt2 = new Option(date, idx);
        selBefore.add(opt1);
        selAfter.add(opt2);
    });
    
    if(photosData.length > 0) {
        selBefore.value = photosData.length - 1; 
        selAfter.value = 0; 
    }

    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    updateComparison();
}

function closeComparison() {
    console.log('close comparison');
    document.getElementById('comparisonModal').classList.add('hidden');
    document.body.style.overflow = '';
}

function forceCloseComparison() {
    try { console.log('force close comparison'); } catch(e) {}
    const modal = document.getElementById('comparisonModal');
    if (modal) modal.classList.add('hidden');
    try {
        document.querySelectorAll('.modal-overlay').forEach(function(el){ el.classList.remove('active'); });
        document.querySelectorAll('.modal-backdrop').forEach(function(el){ if (el && el.parentNode) el.parentNode.removeChild(el); });
        document.body.classList.remove('modal-open');
        document.body.classList.remove('overflow-hidden');
    } catch(e) {}
    document.body.style.overflow = '';
}

function updateComparison() {
    const idxBefore = document.getElementById('compareBeforeDate').value;
    const idxAfter = document.getElementById('compareAfterDate').value;
    
    const pBefore = photosData[idxBefore];
    const pAfter = photosData[idxAfter];
    
    renderComparisonGrid('compareBeforeGrid', pBefore);
    renderComparisonGrid('compareAfterGrid', pAfter);
}

function renderComparisonGrid(id, item) {
    const grid = document.getElementById(id);
    grid.innerHTML = '';
    
    const types = ['foto_frente', 'foto_espalda', 'foto_perfil_der', 'foto_perfil_izq'];
    const labels = ['Frente', 'Espalda', 'Perfil Der.', 'Perfil Izq.'];
    
    types.forEach((t, i) => {
        const div = document.createElement('div');
        div.style.background = '#111';
        div.style.padding = '8px';
        div.style.textAlign = 'center';
        div.style.border = '1px solid #333';
        
        if(item && item[t]) {
            const np = __normPhotoPath(item[t]);
            var pre = (typeof getPublicPrefix === 'function') ? getPublicPrefix() : '/public/';
            const src = pre + np;
            const wrap = document.createElement('div');
            wrap.style.position = 'relative';
            wrap.style.paddingBottom = '133%';
            wrap.style.overflow = 'hidden';
            const img = document.createElement('img');
            img.src = src;
            img.style.position = 'absolute';
            img.style.top = '0';
            img.style.left = '0';
            img.style.width = '100%';
            img.style.height = '100%';
            img.style.objectFit = 'cover';
            img.style.cursor = 'zoom-in';
            img.dataset.path = np;
            img.onclick = function(){ window.open(this.src); };
            img.onerror = function(){
                if (!__thcPhotoFallback(this)) {
                    this.onerror = null;
                    const ph = document.createElement('div');
                    ph.style.position = 'absolute';
                    ph.style.top = '0';
                    ph.style.left = '0';
                    ph.style.right = '0';
                    ph.style.bottom = '0';
                    ph.style.display = 'flex';
                    ph.style.alignItems = 'center';
                    ph.style.justifyContent = 'center';
                    ph.style.background = '#0a0a0a';
                    ph.style.border = '1px dashed #333';
                    const txt = document.createElement('span');
                    txt.style.color = '#444';
                    txt.style.fontSize = '10px';
                    txt.style.textTransform = 'uppercase';
                    txt.textContent = 'Sin foto';
                    wrap.innerHTML = '';
                    wrap.appendChild(ph);
                    ph.appendChild(txt);
                }
            };
            wrap.appendChild(img);
            const lab = document.createElement('div');
            lab.style.color = '#888';
            lab.style.fontSize = '11px';
            lab.style.marginTop = '6px';
            lab.style.textTransform = 'uppercase';
            lab.style.fontFamily = 'Anton, sans-serif';
            lab.style.letterSpacing = '1px';
            lab.textContent = labels[i];
            div.appendChild(wrap);
            div.appendChild(lab);
        } else {
            div.innerHTML = '<div style="position: relative; padding-bottom: 133%; background: #0a0a0a; display: flex; align-items: center; justify-content: center;"><span style="position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); color: #333; font-size: 10px; text-transform: uppercase;">Sin foto</span></div>';
        }
        grid.appendChild(div);
    });
}
