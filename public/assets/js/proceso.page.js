/* global Chart, Swal, getPublicPrefix, showToast */
'use strict';

let weightChart = null;
const urlParams = new URLSearchParams(window.location.search);
const viewUserId = urlParams.get('userId');
const returnUrlParam = urlParams.get('return');
let CONTEXT_READY = false;
let TARGET_USER_ID = null;
const PAGE_TAG = '[proceso]';
const PLACEHOLDER_DATA = 'data:image/svg+xml;charset=utf-8,' + encodeURIComponent('<svg xmlns="http://www.w3.org/2000/svg" width="200" height="250"><rect width="100%" height="100%" fill="#0a0a0a"/><text x="50%" y="50%" dominant-baseline="middle" text-anchor="middle" fill="#333" font-family="Inter, sans-serif" font-size="12">Sin imagen</text></svg>');
function lbsToKg(v){ const n = parseFloat(v); if (isNaN(n)) return 0; return Math.round(n * 0.45359237 * 10) / 10; }
function nudgeWeight(dir){
    const el = document.getElementById('weightInput');
    const step = parseFloat(el.step) || 0.1;
    let val = parseFloat(el.value);
    if (isNaN(val)) val = 0;
    val = Math.round((val + (dir > 0 ? step : -step)) * 10) / 10;
    el.value = val.toFixed(1);
}

document.addEventListener('DOMContentLoaded', async () => {
    try { console.log(PAGE_TAG, 'init force close'); } catch(e) {}
    try { forceCloseComparison(); } catch(e) {}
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
                window.CSRF_TOKEN = data.csrf || '';
                const role = data.user.role;
                window.currentUser = data.user;
                TARGET_USER_ID = (role === 'admin' || role === 'coach') && viewUserId ? viewUserId : data.user.id;
                const navTuEspacio = document.querySelector('.nav-links a[href="espacio.html"]');
                if (navTuEspacio && (role === 'admin' || role === 'coach')) {
                    navTuEspacio.remove();
                }
                if ((role === 'admin' || role === 'coach') && viewUserId) {
                    try {
                        const r2 = await fetch('../../me.php?view_user_id=' + viewUserId + '&t=' + Date.now(), { credentials: 'include', cache: 'no-store', headers: { 'Accept': 'application/json', 'Cache-Control': 'no-store, no-cache, must-revalidate', 'Pragma': 'no-cache' } });
                        const txt2 = await r2.text();
                        let targetData; try { targetData = JSON.parse(txt2); } catch(_) { targetData = null; }
                        if (targetData && targetData.user) {
                            const t = document.querySelector('.page-title');
                            if (t) t.innerHTML += ' <span style="color: #666; font-size: 24px;">/ ' + targetData.user.name + '</span>';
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
                if (tries >= 6) {
                    if (typeof showToast === 'function') showToast('No se pudo cargar contexto de usuario', 'error');
                    done = true;
                }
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
    try { console.log(PAGE_TAG, '[flow] start loadWeights'); } catch(e) {}
    await loadWeights();
    try { console.log(PAGE_TAG, '[flow] end loadWeights'); } catch(e) {}
    try { console.log(PAGE_TAG, '[flow] start loadPhotos'); } catch(e) {}
    await loadPhotos();
    try { console.log(PAGE_TAG, '[flow] end loadPhotos'); } catch(e) {}
    setView('content');
    try { console.log(PAGE_TAG, '[flow] setView content'); } catch(e) {}
});

function switchTab(tab) {
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    document.querySelectorAll('.tab-btn')[tab === 'peso' ? 0 : 1].classList.add('active');
    
    document.getElementById('tabPeso').classList.add('hidden');
    document.getElementById('tabFotos').classList.add('hidden');
    
    document.getElementById(tab === 'peso' ? 'tabPeso' : 'tabFotos').classList.remove('hidden');
}

let weightsLoadTries = 0;
function withTs(u){ return u + (u.indexOf('?')>=0?'&':'?') + 'nocache=' + Date.now(); }
async function loadWeights() {
    if (!CONTEXT_READY || !TARGET_USER_ID) { try { console.log(PAGE_TAG, 'context not ready, skip loadWeights'); } catch(e) {} return; }
    let url = '../../api_proceso.php?action=peso&user_id=' + TARGET_USER_ID;
    url = withTs(url);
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
        const data = (payload && payload.data) ? payload.data : [];
        renderChart(data);
        renderWeightHistory(data);
        done = true;
        clearTimeout(timer);
    } catch (err) {
        console.error(PAGE_TAG, 'error=', err);
        weightsLoadTries++;
        const delay = Math.min(Math.pow(1.7, Math.min(weightsLoadTries, 6)) * 250, 6000);
        showToast('Error al cargar historial de peso. Reintentando en ' + Math.round(delay/1000) + 's (' + weightsLoadTries + ')...', 'error');
        await new Promise(res => setTimeout(res, delay));
        if (weightsLoadTries >= 6) { showToast('No se pudo cargar historial de peso', 'error'); done = true; }
    }
    }
}

function saveWeight() {
    const peso = document.getElementById('weightInput').value;
    const unidad = document.getElementById('unitInput').value;
    if (!peso) return showToast('Ingresa un peso válido', 'error');
    
    fetch('../../api_proceso.php?action=peso&user_id=' + TARGET_USER_ID, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': (window.CSRF_TOKEN || '') },
        credentials: 'include',
        body: JSON.stringify({ peso: peso, unidad: unidad })
    })
    .then(r => r.json())
    .then(res => {
        if (res.success) {
            showToast('Peso registrado');
            document.getElementById('weightInput').value = '';
            loadWeights();
        } else {
            showToast(res.error, 'error');
        }
    });
}

function renderChart(data) {
    const ctx = document.getElementById('weightChart').getContext('2d');
    if (weightChart) weightChart.destroy();
    const labels = data.map(d => new Date(d.fecha).toLocaleDateString());
    const values = data.map(d => (String(d.unidad).toLowerCase() === 'lbs' ? lbsToKg(d.peso) : d.peso));
    const isMobile = (window.innerWidth || document.documentElement.clientWidth) <= 640;
    weightChart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'Peso (kg)',
                data: values,
                borderColor: '#fdb931',
                backgroundColor: 'rgba(253, 185, 49, 0.1)',
                tension: 0.3,
                fill: true,
                borderWidth: 2,
                pointRadius: isMobile ? 2 : 3,
                pointHoverRadius: isMobile ? 3 : 4
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: true,
            aspectRatio: isMobile ? 1.1 : 2,
            layout: { padding: { top: 8, bottom: 8, left: 8, right: 8 } },
            plugins: { legend: { display: false } },
            scales: {
                y: { grid: { color: '#2b2b2b' }, ticks: { color: '#888', maxTicksLimit: isMobile ? 5 : 8 } },
                x: { grid: { display: false }, ticks: { color: '#888', autoSkip: true, maxTicksLimit: isMobile ? 6 : 12, maxRotation: isMobile ? 0 : 45, minRotation: isMobile ? 0 : 0 } }
            }
        }
    });
}

function renderWeightHistory(data) {
    const div = document.getElementById('weightHistory');
    div.innerHTML = '';
    const h4 = document.createElement('h4');
    h4.style.color = 'white';
    h4.style.marginBottom = '8px';
    h4.style.fontFamily = 'Anton, sans-serif';
    h4.style.textTransform = 'uppercase';
    h4.style.letterSpacing = '1px';
    h4.textContent = 'Historial';
    div.appendChild(h4);
    if (data.length === 0) {
        const p = document.createElement('p');
        p.style.color = '#666';
        p.style.fontSize = '14px';
        p.style.maxWidth = '520px';
        p.textContent = 'Aún no has registrado tu peso. Empieza con el valor actual y, a partir de ahí, registra con la misma rutina para que el gráfico tenga sentido.';
        div.appendChild(p);
        return;
    }
    data.reverse().forEach(d => {
        const unit = String(d.unidad || 'kg').toLowerCase();
        const rawVal = parseFloat(d.peso);
        const show = unit === 'lbs' ? (rawVal.toFixed(1) + ' lbs') : (rawVal.toFixed(1) + ' kg');
        const row = document.createElement('div');
        row.style.borderBottom = '1px solid #333';
        row.style.padding = '12px 0';
        row.style.display = 'flex';
        row.style.justifyContent = 'space-between';
        row.style.alignItems = 'center';
        const left = document.createElement('span');
        left.style.color = '#ccc';
        left.textContent = new Date(d.fecha).toLocaleDateString() + ' ' + new Date(d.fecha).toLocaleTimeString();
        const right = document.createElement('span');
        right.style.color = '#fdb931';
        right.style.fontWeight = 'bold';
        right.style.fontFamily = 'Anton, sans-serif';
        right.style.letterSpacing = '1px';
        right.textContent = show;
        row.appendChild(left);
        row.appendChild(right);
        div.appendChild(row);
    });
}

function previewImage(input, imgId) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function(e) {
            const img = document.getElementById(imgId);
            const container = input.parentElement;
            img.src = e.target.result;
            img.style.display = 'block';
            const plusIcon = container.querySelector('.plus-icon');
            if (plusIcon) plusIcon.style.display = 'none';
        };
        reader.readAsDataURL(input.files[0]);
    }
}

function uploadPhotos() {
    const form = document.getElementById('photoForm');
    const formData = new FormData(form);
    let hasFile = false;
    for (let p of formData.entries()) {
        if (p[1] && p[1].size && p[1].size > 0) hasFile = true;
    }
    if (!hasFile) return showToast('Selecciona al menos una foto', 'error');
    if (TARGET_USER_ID) formData.append('user_id', TARGET_USER_ID);
    
    fetch('../../api_proceso.php?action=fotos&user_id=' + TARGET_USER_ID, {
        method: 'POST',
        headers: { 'X-CSRF-Token': (window.CSRF_TOKEN || '') },
        credentials: 'include',
        body: formData
    })
    .then(r => r.json())
    .then(res => {
        if (res.success) {
            showToast('Fotos subidas correctamente');
            form.reset();
            document.querySelectorAll('.photo-input-box').forEach(box => {
                const img = box.querySelector('.preview-img');
                const plus = box.querySelector('.plus-icon');
                if (img) { img.style.display = 'none'; img.src = ''; }
                if (plus) plus.style.display = 'block';
            });
            loadPhotos();
        } else {
            showToast(res.error || 'Error al subir', 'error');
        }
    });
}

let photosData = [];
let photosLoadTries = 0;
async function loadPhotos() {
    if (!CONTEXT_READY || !TARGET_USER_ID) { try { console.log(PAGE_TAG, 'context not ready, skip loadPhotos'); } catch(e) {} return; }
    let url = '../../api_proceso.php?action=fotos&user_id=' + TARGET_USER_ID;
    url = withTs(url);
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
        if (Array.isArray(photosData) && photosData.length > 1) {
            const container = document.getElementById('photosHistory');
            const btnDiv = document.createElement('div');
            btnDiv.style.marginBottom = '24px';
            const btn = document.createElement('button');
            btn.className = 'btn-action';
            btn.style.width = '100%';
            btn.style.justifyContent = 'center';
            btn.innerHTML = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="margin-right:8px"><path d="M9 18l6-6-6-6"/></svg> COMPARAR ANTES / DESPUÉS';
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
        if (photosLoadTries >= 6) { showToast('No se pudo cargar fotos de progreso', 'error'); done = true; }
    }
    }
}

function openComparison() {
    console.log('[proceso] openComparison');
    if (!Array.isArray(photosData) || photosData.length < 2) {
        if (typeof showToast === 'function') showToast('No hay fotos suficientes para comparar', 'error');
        forceCloseComparison();
        return;
    }
    const modal = document.getElementById('comparisonModal');
    const selBefore = document.getElementById('compareBeforeDate');
    const selAfter = document.getElementById('compareAfterDate');
    selBefore.innerHTML = ''; selAfter.innerHTML = '';
    photosData.forEach((p, idx) => {
        const date = new Date(p.fecha).toLocaleDateString('es-ES', { day: '2-digit', month: 'short', year: 'numeric' });
        selBefore.add(new Option(date, idx));
        selAfter.add(new Option(date, idx));
    });
    if (photosData.length > 0) {
        selBefore.value = photosData.length - 1;
        selAfter.value = 0;
    }
    modal.classList.remove('hidden');
    document.body.style.overflow = 'hidden';
    updateComparison();
}

function closeComparison() {
    document.getElementById('comparisonModal').classList.add('hidden');
    document.body.style.overflow = '';
}

function forceCloseComparison() {
    try { console.log('[proceso] force close comparison'); } catch(e) {}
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
        const wrapper = document.createElement('div');
        wrapper.style.background = '#111';
        wrapper.style.padding = '8px';
        wrapper.style.textAlign = 'center';
        wrapper.style.border = '1px solid #333';
        if (item && item[t]) {
            const box = document.createElement('div');
            box.style.position = 'relative';
            box.style.paddingBottom = '133%';
            box.style.overflow = 'hidden';
            const img = document.createElement('img');
            img.src = getPublicPrefix() + item[t];
            img.style.position = 'absolute';
            img.style.top = '0';
            img.style.left = '0';
            img.style.width = '100%';
            img.style.height = '100%';
            img.style.objectFit = 'cover';
            img.style.cursor = 'zoom-in';
            img.onclick = function(){ window.open(this.src); };
            img.onerror = function(){ this.onerror = null; this.src = PLACEHOLDER_DATA; };
            box.appendChild(img);
            const l = document.createElement('div');
            l.style.color = '#888';
            l.style.fontSize = '11px';
            l.style.marginTop = '6px';
            l.style.textTransform = 'uppercase';
            l.style.fontFamily = 'Anton, sans-serif';
            l.style.letterSpacing = '1px';
            l.textContent = labels[i];
            wrapper.appendChild(box);
            wrapper.appendChild(l);
        } else {
            const ph = document.createElement('div');
            ph.style.position = 'relative';
            ph.style.paddingBottom = '133%';
            ph.style.background = '#0a0a0a';
            const span = document.createElement('span');
            span.style.position = 'absolute';
            span.style.top = '50%';
            span.style.left = '50%';
            span.style.transform = 'translate(-50%, -50%)';
            span.style.color = '#333';
            span.style.fontSize = '10px';
            span.style.textTransform = 'uppercase';
            span.textContent = 'Sin foto';
            ph.appendChild(span);
            const l2 = document.createElement('div');
            l2.style.color = '#888';
            l2.style.fontSize = '11px';
            l2.style.marginTop = '6px';
            l2.style.textTransform = 'uppercase';
            l2.style.fontFamily = 'Anton, sans-serif';
            l2.style.letterSpacing = '1px';
            l2.textContent = labels[i];
            wrapper.appendChild(ph);
            wrapper.appendChild(l2);
        }
        grid.appendChild(wrapper);
    });
}

function __normPhotoPath(p) {
    if (!p) return '';
    let s = String(p).trim();
    s = s.replace(/\\/g, '/');
    s = s.replace(/^\/?public\//i, '');
    s = s.replace(/^\/+/, '');
    return s;
}

function __buildPhotoUrl(dbPath) {
    const clean = __normPhotoPath(dbPath);
    return '/public/' + clean;
}

function renderPhotosHistory(data) {
    const container = document.getElementById('photosHistory');
    container.innerHTML = '';
    const title = document.createElement('h3');
    title.textContent = 'Galería de Evolución';
    title.style.color = 'white';
    title.style.marginBottom = '8px';
    title.style.borderBottom = '1px solid #333';
    title.style.paddingBottom = '10px';
    title.style.fontFamily = 'Anton, sans-serif';
    title.style.textTransform = 'uppercase';
    title.style.letterSpacing = '1px';
    container.appendChild(title);
    if (!Array.isArray(data) || data.length === 0) {
        const p = document.createElement('p');
        p.textContent = 'Todavía no has subido fotos de progreso. Empieza con un set inicial (frente, espalda y perfiles) y luego repite cada ciertas semanas para ver cambios reales más allá del peso.';
        p.style.color = '#666';
        p.style.textAlign = 'left';
        p.style.padding = '20px';
        p.style.background = '#111';
        p.style.border = '1px dashed #333';
        p.style.fontSize = '14px';
        p.style.maxWidth = '620px';
        container.appendChild(p);
        return;
    }
    data.forEach(item => {
        const outer = document.createElement('div');
        outer.className = 'history-item';
        const header = document.createElement('div');
        header.className = 'history-date';
        header.style.display = 'flex';
        header.style.justifyContent = 'space-between';
        header.style.alignItems = 'center';
        const left = document.createElement('div');
        const dateObj = new Date(item.fecha);
        const dateStr = dateObj.toLocaleDateString('es-ES', { weekday: 'long', year: 'numeric', month: 'long', day: 'numeric' });
        const timeStr = dateObj.toLocaleTimeString('es-ES', { hour: '2-digit', minute: '2-digit' });
        const spanDate = document.createElement('span');
        spanDate.style.fontSize = '1.1em';
        spanDate.textContent = dateStr;
        const spanTime = document.createElement('span');
        spanTime.style.color = '#666';
        spanTime.style.fontWeight = 'normal';
        spanTime.style.marginLeft = '10px';
        spanTime.style.fontFamily = 'Inter, sans-serif';
        spanTime.style.fontSize = '14px';
        spanTime.textContent = timeStr;
        left.appendChild(spanDate);
        left.appendChild(spanTime);
        const btnDel = document.createElement('button');
        btnDel.textContent = 'ELIMINAR';
        btnDel.style.background = 'none';
        btnDel.style.border = 'none';
        btnDel.style.color = '#ef4444';
        btnDel.style.cursor = 'pointer';
        btnDel.style.fontSize = '12px';
        btnDel.style.textTransform = 'uppercase';
        btnDel.style.fontFamily = 'Anton, sans-serif';
        btnDel.style.letterSpacing = '1px';
        btnDel.style.display = 'flex';
        btnDel.style.alignItems = 'center';
        btnDel.style.gap = '4px';
        btnDel.onclick = function(){ deletePhotoSet(item.id_progreso); };
        header.appendChild(left);
        header.appendChild(btnDel);
        outer.appendChild(header);
        const grid = document.createElement('div');
        grid.className = 'photos-row';
        ['foto_frente', 'foto_espalda', 'foto_perfil_der', 'foto_perfil_izq'].forEach(key => {
            const cell = document.createElement('div');
            cell.style.textAlign = 'center';
            if (item[key]) {
                const label = key.replace('foto_', '').replace('_', ' ');
                const labelDiv = document.createElement('div');
                labelDiv.style.fontSize = '11px';
                labelDiv.style.color = '#888';
                labelDiv.style.marginBottom = '6px';
                labelDiv.style.textTransform = 'uppercase';
                labelDiv.style.letterSpacing = '1px';
                labelDiv.style.fontFamily = 'Anton, sans-serif';
                labelDiv.textContent = label;
                const box = document.createElement('div');
                box.style.position = 'relative';
                box.style.overflow = 'hidden';
                box.style.border = '1px solid #333';
                const img = document.createElement('img');
                img.src = __buildPhotoUrl(item[key]);
                img.style.width = '100%';
                img.style.height = '200px';
                img.style.objectFit = 'cover';
                img.style.display = 'block';
                img.style.transition = 'transform 0.3s';
                img.style.cursor = 'zoom-in';
                img.onclick = function(){ window.open(this.src); };
                img.onmouseover = function(){ this.style.transform = 'scale(1.05)'; };
                img.onmouseout = function(){ this.style.transform = 'scale(1)'; };
                img.onerror = function(){
                    this.onerror = null;
                    while (box.firstChild) box.removeChild(box.firstChild);
                    const ph = document.createElement('div');
                    ph.style.display = 'flex';
                    ph.style.alignItems = 'center';
                    ph.style.justifyContent = 'center';
                    ph.style.height = '220px';
                    ph.style.border = '1px dashed #333';
                    ph.style.background = '#0a0a0a';
                    const txt = document.createElement('span');
                    txt.style.color = '#444';
                    txt.style.fontSize = '12px';
                    txt.style.textTransform = 'uppercase';
                    txt.style.fontFamily = 'Anton, sans-serif';
                    txt.textContent = 'No encontrada';
                    ph.appendChild(txt);
                    box.appendChild(ph);
                };
                box.appendChild(img);
                cell.appendChild(labelDiv);
                cell.appendChild(box);
            } else {
                const placeholder = document.createElement('div');
                placeholder.style.display = 'flex';
                placeholder.style.flexDirection = 'column';
                placeholder.style.alignItems = 'center';
                placeholder.style.justifyContent = 'center';
                placeholder.style.height = '220px';
                placeholder.style.border = '1px dashed #333';
                placeholder.style.background = '#0a0a0a';
                const txt = document.createElement('span');
                txt.style.color = '#444';
                txt.style.fontSize = '12px';
                txt.style.textTransform = 'uppercase';
                txt.style.fontFamily = 'Anton, sans-serif';
                txt.textContent = 'Sin foto';
                placeholder.appendChild(txt);
                cell.appendChild(placeholder);
            }
            grid.appendChild(cell);
        });
        outer.appendChild(grid);
        container.appendChild(outer);
    });
}

function deletePhotoSet(id) {
    Swal.fire({
        title: '¿ELIMINAR REGISTRO?',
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
            fetch('../../api_proceso.php?action=fotos&user_id=' + TARGET_USER_ID, {
                method: 'DELETE',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': (window.CSRF_TOKEN || '') },
                credentials: 'include',
                body: JSON.stringify({ id_progreso: id })
            })
            .then(res => res.json())
            .then(data => {
                if (data.success) {
                    showToast('Registro eliminado correctamente');
                    loadPhotos();
                } else {
                    showToast(data.error || 'Error al eliminar', 'error');
                }
            })
            .catch(err => {
                console.error(err);
                showToast('Error de conexión', 'error');
            });
        }
    });
}

function setView(name) {
    if (name === 'content') {
        const v = document.getElementById('contentView');
        if (v) v.classList.remove('hidden');
    }
}
function goBackToUserSpace() {
    const role = (typeof currentUser === 'object' && currentUser) ? currentUser.role : null;
    const url = (role === 'admin' || role === 'coach')
        ? 'espacio.html?userId=' + TARGET_USER_ID
        : 'espacio.html';
    try { console.log('[nav]', 'back to', url); } catch(e) {}
    let changed = false;
    function direct(){ if (!changed) { changed = true; window.location.href = url; } }
    const before = location.href;
    try { history.back(); } catch(_) { direct(); return; }
    setTimeout(function(){ if (!changed && location.href === before) direct(); }, 500);
}
