// Ajuste de viewport para móviles: corrige 100vh en iOS/Android
(function () {
  function setVh() {
    var vh = window.innerHeight * 0.01;
    document.documentElement.style.setProperty('--vh', vh + 'px');
  }
  window.addEventListener('resize', setVh);
  window.addEventListener('orientationchange', setVh);
  document.addEventListener('DOMContentLoaded', setVh);
  setVh();
})();

// Service Worker Registration
if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register(getPublicPrefix() + 'sw.js')
            .then(reg => console.log('SW registered'))
            .catch(err => console.log('SW failed', err));
    });
}

function getPublicPrefix() {
    var p = window.location.pathname || '';
    var i = p.indexOf('/public/');
    if (i === -1) return '/public/';
    var tail = p.substring(i + 8);
    var levels = tail.split('/').length - 1;
    var prefix = '';
    for (var j = 0; j < levels; j++) prefix += '../';
    return prefix;
}

function togglePasswordVisibility(id) {
    var input = document.getElementById(id);
    if (!input) return;
    
    // Find the button within the same wrapper
    var wrapper = input.parentElement;
    var btn = wrapper.querySelector('.toggle-password');
    
    if (!btn) return;

    // Icons
    var iconShow = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>';
    var iconHide = '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"></path><line x1="1" y1="1" x2="23" y2="23"></line></svg>';

    if (input.type === 'password') {
        input.type = 'text';
        btn.innerHTML = iconHide;
        btn.setAttribute('aria-label', 'Ocultar contraseña');
    } else {
        input.type = 'password';
        btn.innerHTML = iconShow;
        btn.setAttribute('aria-label', 'Mostrar contraseña');
    }
}

// Auth Check for Navbar
(function() {
    function initAuthCheck() {
        var navLogin = document.getElementById('navLogin');
        
        // Try to find login link in navbar, but do not require it
        if (!navLogin) {
            var links = document.querySelectorAll('.nav-links a');
            for (var i = 0; i < links.length; i++) {
                if (links[i].getAttribute('href') === 'login.html') {
                    navLogin = links[i];
                    navLogin.id = 'navLogin'; 
                    break;
                }
            }
        }

        // Always resolve auth from server to avoid inconsistent UI
        if (!window.__ME_PROMISE) {
            window.__ME_PROMISE = fetch(getPublicPrefix() + 'me.php?t=' + Date.now(), { credentials: 'include', cache: 'no-store' })
                .then(function(response) {
                    return response.json()
                        .then(function(data) {
                            try { console.debug('[auth] me.php status=', response.status, 'data=', data); } catch(e) {}
                            return { ok: response.ok, status: response.status, data: data };
                        })
                        .catch(function() {
                            try { console.debug('[auth] me.php json parse failed'); } catch(e) {}
                            return { ok: response.ok, status: response.status, data: { authenticated: false } };
                        });
                });
        }
        window.__ME_PROMISE
            .then(function(result) {
                var data = result.data || {};
                if (result.ok && data.authenticated) {
                    var role = (data.user && data.user.role) ? String(data.user.role) : 'user';
                    var ak = (data.user && data.user.access_key_status) ? String(data.user.access_key_status) : (String(data.access_key_status || 'pending'));
                    var userStatus = (data.user && data.user.user_status) ? String(data.user.user_status) : (String(data.user_status || ''));
                    var subActive = !!(data.subscription && data.subscription.active);
                    var allowAccess = (role === 'admin' || role === 'coach' || subActive === true || ak === 'active' || userStatus === 'active' || !!data.access_granted);
                    window.__ME_DATA = data;
                    if (data && data.csrf) { window.CSRF_TOKEN = data.csrf; window.csrf_token = data.csrf; }
                    window.access_granted = !!allowAccess;
                    // Update Cache
                    sessionStorage.setItem('is_auth', '1');
                    
                    if (navLogin) {
                        navLogin.textContent = 'MI PERFIL';
                        navLogin.href = 'perfil.html';
                    }

                    // Notifications: only if allowed access
                    if (allowAccess && window.initNotifications) {
                        try { console.debug('[auth] init notifications'); } catch(e) {}
                        window.initNotifications();
                    } else {
                        (function(){
                            var bell = document.querySelector('.nav-bell-wrapper');
                            if (bell && bell.parentNode) bell.parentNode.removeChild(bell);
                            if (window.__notifInterval) { try { clearInterval(window.__notifInterval); } catch(e) {} window.__notifInterval = null; }
                        })();
                    }
                } else {
                    // Clear cache if session expired
                    sessionStorage.removeItem('is_auth');
                    // Revert UI if it was optimistically updated
                    if (navLogin) {
                        navLogin.textContent = 'Iniciar sesión';
                        navLogin.href = 'login.html';
                    }
                    // Remove notif bell if exists and stop polling
                    (function(){
                        var bell = document.querySelector('.nav-bell-wrapper');
                        if (bell && bell.parentNode) bell.parentNode.removeChild(bell);
                        if (window.__notifInterval) { try { clearInterval(window.__notifInterval); } catch(e) {} window.__notifInterval = null; }
                    })();
                    try { console.debug('[auth] not authenticated, result.ok=', result.ok, 'status=', result.status); } catch(e) {}
                }
            })
            .catch(function(err) {
                sessionStorage.removeItem('is_auth');
                if (navLogin) {
                    navLogin.textContent = 'Iniciar sesión';
                    navLogin.href = 'login.html';
                }
                // Remove notif bell if exists and stop polling
                (function(){
                    var bell = document.querySelector('.nav-bell-wrapper');
                    if (bell && bell.parentNode) bell.parentNode.removeChild(bell);
                    if (window.__notifInterval) { try { clearInterval(window.__notifInterval); } catch(e) {} window.__notifInterval = null; }
                })();
                try { console.debug('[auth] fetch error', err); } catch(e) {}
            });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAuthCheck);
    } else {
        initAuthCheck();
    }
})();

(function() {
    // Styles
    const style = document.createElement('style');
    style.innerHTML = `
        .nav-bell-wrapper { position: relative; display: inline-flex; align-items: center; justify-content: center; width: 32px; height: 32px; margin-left: 16px; cursor: pointer; border: 1px solid rgba(255,255,255,0.06); border-radius: 8px; background: rgba(16,16,16,0.7); transition: background .2s, border-color .2s, box-shadow .2s; align-self: center; }
        .nav-bell-wrapper:hover { background: rgba(253,185,49,0.06); border-color: rgba(253,185,49,0.35); box-shadow: 0 6px 16px rgba(253,185,49,0.08); }
        .nav-bell { width: 18px; height: 18px; color: #b3b3b3; transition: color 0.2s; }
        .nav-bell-wrapper.open .nav-bell { color: #fdb931; }
        .nav-bell-dot { position: absolute; top: 3px; right: 3px; width: 9px; height: 9px; background: #ef4444; border-radius: 50%; border: 1px solid #000; display: none; box-shadow: 0 0 0 2px rgba(0,0,0,0.6); }
        .notif-dropdown {
            position: absolute; top: 100%; right: 0; width: min(380px, 92vw); background: linear-gradient(180deg, #131313 0%, #0f0f0f 100%); border: 1px solid #2a2a2a;
            box-shadow: 0 20px 60px rgba(0,0,0,0.7); z-index: 1000; display: none; flex-direction: column; margin-top: 10px; border-radius: 10px; overflow: hidden;
        }
        .notif-dropdown.show { display: flex; animation: notifFade .18s ease-out; }
        @keyframes notifFade { from { opacity: 0; transform: translateY(-6px); } to { opacity: 1; transform: translateY(0); } }
        .notif-header { padding: 12px 16px; border-bottom: 1px solid #333; color: #fff; display: flex; justify-content: space-between; align-items: center; font-family: 'Anton', sans-serif; letter-spacing: 1px; font-size: 14px; background: rgba(0,0,0,0.3); text-transform: uppercase; }
        .notif-list { max-height: 360px; overflow-y: auto; overscroll-behavior: contain; scrollbar-width: thin; scrollbar-color: #3b3b3b transparent; }
        .notif-list::-webkit-scrollbar { width: 8px; }
        .notif-list::-webkit-scrollbar-track { background: transparent; }
        .notif-list::-webkit-scrollbar-thumb { background: linear-gradient(180deg, #2a2a2a, #3b3b3b); border: 1px solid #444; border-radius: 8px; }
        .notif-list::-webkit-scrollbar-thumb:hover { background: #4a4a4a; }
        .notif-item { padding: 12px 14px; border-bottom: 1px solid #1f1f1f; color: #ddd; font-size: 13px; transition: background 0.18s, border-color 0.18s; cursor: pointer; display: grid; grid-template-columns: 36px 1fr auto; gap: 10px; align-items: center; background: #141414; }
        .notif-item:hover { background: #191919; border-color: #2a2a2a; }
        .notif-item.unread { background: #161513; color: #fff; }
        .notif-ico { width: 28px; height: 28px; border-radius: 50%; background: radial-gradient(circle at 30% 20%, rgba(253,185,49,0.25), rgba(253,185,49,0.05)); display: inline-flex; align-items: center; justify-content: center; border: 1px solid rgba(253,185,49,0.25); color: #fdb931; }
        .notif-content { display: flex; flex-direction: column; gap: 4px; }
        .notif-text { font-weight: 500; line-height: 1.45; color: #e8e8e8; -webkit-font-smoothing: antialiased; text-rendering: optimizeLegibility; font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, "Noto Sans", "Liberation Sans", sans-serif; }
        .notif-item.unread .notif-text { color: #fff; }
        .notif-meta { font-size: 11px; color: #8a8a8a; text-transform: uppercase; letter-spacing: 0.5px; font-family: system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, "Noto Sans", "Liberation Sans", sans-serif; }
        .notif-empty { padding: 28px; text-align: center; color: #8a8a8a; font-size: 13px; font-style: italic; }
        .mark-all-btn { font-size: 10px; color: #fdb931; background: none; border: none; cursor: pointer; text-transform: uppercase; font-weight: 800; letter-spacing: 0.6px; }
        .mark-all-btn:hover { text-decoration: underline; }
        .notif-action { color: #bbb; background: #121212; border: 1px solid #2a2a2a; border-radius: 6px; padding: 6px 8px; font-size: 11px; text-transform: uppercase; letter-spacing: .5px; }
        .notif-action:hover { color: #fff; border-color: #3a3a3a; }
        .notif-footer { display: flex; align-items: center; justify-content: flex-end; gap: 12px; padding: 10px 14px; border-top: 1px solid #1f1f1f; background: rgba(0,0,0,0.25); }
        .notif-footer a { font-size: 12px; color: #fdb931; text-decoration: none; }
        .notif-footer a:hover { text-decoration: underline; }
        @media (max-width: 600px) {
            .nav-bell-wrapper { width: 32px; height: 32px; margin-left: 8px; }
            .notif-dropdown { position: fixed; left: 50%; transform: translateX(-50%); top: 68px; width: 94vw; max-width: 520px; right: auto; }
            .notif-list { max-height: calc(100vh - 68px - 24px); }
            .notif-item { grid-template-columns: 26px 1fr; gap: 8px; align-items: start; }
            .notif-ico { width: 24px; height: 24px; }
            .notif-content { gap: 2px; }
            .notif-text { font-size: 14px; word-break: break-word; }
            .notif-meta { font-size: 10px; letter-spacing: .6px; }
            .notif-action { padding: 6px 10px; font-size: 11px; justify-self: start; grid-column: 2; margin-top: 6px; }
            .mark-all-btn { font-size: 11px; padding: 6px 8px; border: 1px solid #333; border-radius: 4px; }
            .notif-dropdown.show { animation: none; }
        }
    `;
    document.head.appendChild(style);

    // Make init accessible globally for auth check to call
    window.initNotifications = function() {
        const navLinks = document.querySelector('.nav-links');
        if (!navLinks) return;

        // Prevent duplicate bells
        if (document.querySelector('.nav-bell-wrapper')) return;

        // Create Bell
        const wrapper = document.createElement('div');
        wrapper.className = 'nav-bell-wrapper';
        wrapper.innerHTML =
            '<svg class="nav-bell" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>' +
            '<div class="nav-bell-dot" id="notifDot"></div>' +
            '<div class="notif-dropdown" id="notifDropdown">' +
                '<div class="notif-header">NOTIFICACIONES <button class="mark-all-btn" onclick="markAllRead()">Marcar leídas</button></div>' +
                '<div class="notif-list" id="notifList"><div class="notif-empty">Cargando...</div></div>' +
            '</div>';
        
        // Insert at the end
        navLinks.appendChild(wrapper);
        try { console.debug('[notif] bell inserted'); } catch(e) {}

        // Toggle Dropdown
        wrapper.addEventListener('click', (e) => {
            if (e.target.closest('.mark-all-btn')) return;
            if (e.target.closest('.notif-item')) return; // Allow item clicks
            
            const dropdown = document.getElementById('notifDropdown');
            const isVisible = dropdown.classList.contains('show');
            
            document.querySelectorAll('.notif-dropdown').forEach(d => d.classList.remove('show'));
            document.querySelectorAll('.nav-bell-wrapper').forEach(w => w.classList.remove('open'));
            if (!isVisible) {
                dropdown.classList.add('show');
                wrapper.classList.add('open');
                loadNotifications();
                loadPrefs();
            }
        });

        // Close on click outside
        document.addEventListener('click', (e) => {
            if (!wrapper.contains(e.target)) {
                document.getElementById('notifDropdown').classList.remove('show');
                wrapper.classList.remove('open');
            }
        });

        // Initial Load
        loadNotifications();
        // Clear existing interval if any (though difficult to track without var)
        // Just start new one
        if (window.__notifInterval) { try { clearInterval(window.__notifInterval); } catch(e) {} }
        window.__notifInterval = setInterval(loadNotifications, 60000);
        // historial deshabilitado
    };

    window.markAllRead = function() {
        fetch(getPublicPrefix() + 'api_notifications.php?action=mark_read')
            .then(r => r.json())
            .then(() => {
                loadNotifications();
            });
    };

    function getCalibStored() {
        try {
            var raw = localStorage.getItem('thc_time_calib');
            if (!raw) return null;
            var o = JSON.parse(raw);
            if (!o || !o.exp || Date.now() > o.exp) return null;
            return o;
        } catch (e) { return null; }
    }
    function setCalibStored(o) {
        try { localStorage.setItem('thc_time_calib', JSON.stringify(o)); } catch (e) {}
    }
    var __timeCalibPromise = null;
    function timeCalibLoad() {
        if (window.__timeCalib) return Promise.resolve(window.__timeCalib);
        var cached = getCalibStored();
        if (cached) { window.__timeCalib = cached; return Promise.resolve(cached); }
        if (__timeCalibPromise) return __timeCalibPromise;
        __timeCalibPromise = fetch(getPublicPrefix() + 'api_time_probe.php', { credentials: 'include' })
            .then(function(r){ return r.json(); })
            .then(function(res){
                var data = (res && res.success) ? res.data : null;
                var tzMin = data && typeof data.server_tz_offset_min === 'number' ? data.server_tz_offset_min : 0;
                var estUtc = data && typeof data.accurate_utc_ms_estimate === 'number' ? data.accurate_utc_ms_estimate : null;
                var serverNow = data && typeof data.server_now_ms === 'number' ? data.server_now_ms : null;
                var skew = (estUtc !== null && serverNow !== null) ? (serverNow - estUtc) : 0;
                var calib = { serverTzOffsetMs: tzMin * 60000, serverSkewMs: skew, exp: Date.now() + 24*60*60*1000 };
                window.__timeCalib = calib;
                setCalibStored(calib);
                return calib;
            })
            .catch(function(){ var calib = { serverTzOffsetMs: 0, serverSkewMs: 0, exp: Date.now() + 60*60*1000 }; window.__timeCalib = calib; return calib; });
        return __timeCalibPromise;
    }
    function parseServerDateToLocal(s) {
        if (!s) return new Date();
        var m = String(s).match(/(\d{4})[-\/](\d{1,2})[-\/](\d{1,2})[ T](\d{1,2}):(\d{1,2})(?::(\d{1,2}))?/);
        if (m) {
            var y = parseInt(m[1], 10);
            var mo = parseInt(m[2], 10) - 1;
            var d = parseInt(m[3], 10);
            var h = parseInt(m[4], 10);
            var mi = parseInt(m[5], 10);
            var se = m[6] ? parseInt(m[6], 10) : 0;
            var tz = (window.__timeCalib && window.__timeCalib.serverTzOffsetMs) || 0;
            var skew = (window.__timeCalib && window.__timeCalib.serverSkewMs) || 0;
            var epoch = Date.UTC(y, mo, d, h, mi, se) - tz - skew;
            return new Date(epoch);
        }
        var t = Date.parse(s);
        if (!isNaN(t)) return new Date(t);
        return new Date();
    }
    window.__timeCalibLoad = timeCalibLoad;
    window.__parseServerDateToLocal = parseServerDateToLocal;

    function stripDateSuffix(str) {
        if (!str) return '';
        return String(str).replace(/\s*\((\d{1,2}\/\d{1,2}\/\d{2,4})(?:[^)]*)\)\.?$/,'').trim();
    }

    function loadNotifications() {
        timeCalibLoad().then(function(){
        return fetch(getPublicPrefix() + 'api_notifications.php')
            .then(r => r.json())
            .then(res => {
                const list = document.getElementById('notifList');
                const dot = document.getElementById('notifDot');
                
                if (!list || !dot) return;

                if (!res.success || res.data.length === 0) {
                    list.innerHTML = '<div class="notif-empty">No tienes notificaciones nuevas.</div>';
                    dot.style.display = 'none';
                    return;
                }

                dot.style.display = 'block';
                list.innerHTML = '';
                
                res.data.forEach(n => {
                    const item = document.createElement('div');
                    item.className = 'notif-item unread';
                    const icon = document.createElement('div');
                    icon.className = 'notif-ico';
                    icon.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M18 8A6 6 0 0 0 6 8c0 7-3 9-3 9h18s-3-2-3-9"></path><path d="M13.73 21a2 2 0 0 1-3.46 0"></path></svg>';
                    const content = document.createElement('div');
                    content.className = 'notif-content';
                    const text = document.createElement('div');
                    text.className = 'notif-text';
                    text.textContent = stripDateSuffix(n.mensaje || '');
                    const meta = document.createElement('div');
                    meta.className = 'notif-meta';
                    const dt = parseServerDateToLocal(n.fecha_creacion);
                    const dateStr = dt.toLocaleDateString();
                    const timeStr = dt.toLocaleTimeString([], {hour: '2-digit', minute:'2-digit'});
                    meta.textContent = dateStr + ' ' + timeStr;
                    content.appendChild(text);
                    content.appendChild(meta);
                    item.appendChild(icon);
                    item.appendChild(content);
                    const act = document.createElement('button');
                    act.className = 'notif-action';
                    act.textContent = 'Leída';
                    act.title = 'Marcar como leída';
                    act.addEventListener('click', function(ev){
                        ev.stopPropagation();
                        fetch(getPublicPrefix() + 'api_notifications.php?action=mark_read&id=' + n.id_notificacion)
                            .then(() => loadNotifications());
                    });
                    item.appendChild(act);
                    item.onclick = function() {
                        fetch(getPublicPrefix() + 'api_notifications.php?action=mark_read&id=' + n.id_notificacion)
                            .then(() => loadNotifications());
                    };
                    list.appendChild(item);
                });
            });
        });
    }

    // No prefs UI (todas son críticas). Añadimos acción por elemento.

    // Try to init if already auth (fallback if auth check ran first)
    // But better to let auth check call it.
})();

(function() {
    function resolveIcon(type) {
        if (type === 'error') return 'error';
        if (type === 'warning') return 'warning';
        if (type === 'info') return 'info';
        return 'success';
    }

    function resolveColor(type) {
        if (type === 'error') return '#ef4444';
        if (type === 'warning') return '#fbbf24';
        if (type === 'info') return '#38bdf8';
        return '#fdb931';
    }

    window.showToast = function(message, type) {
        if (!message) return;
        type = type || 'success';

        if (window.Swal && typeof window.Swal.fire === 'function') {
            var icon = resolveIcon(type);
            var iconColor = resolveColor(type);
            window.Swal.fire({
                toast: true,
                position: 'top-end',
                icon: icon,
                title: message,
                showConfirmButton: false,
                timer: 3000,
                background: '#111',
                color: '#fff',
                iconColor: iconColor
            });
            return;
        }

        var toast = document.createElement('div');
        toast.textContent = message;
        toast.style.position = 'fixed';
        toast.style.bottom = '20px';
        toast.style.right = '20px';
        toast.style.backgroundColor = type === 'error' ? '#ef4444' : (type === 'warning' ? '#fbbf24' : '#10b981');
        toast.style.color = '#fff';
        toast.style.padding = '12px 24px';
        toast.style.borderRadius = '4px';
        toast.style.boxShadow = '0 4px 6px rgba(0,0,0,0.3)';
        toast.style.fontFamily = 'Inter, sans-serif';
        toast.style.fontSize = '14px';
        toast.style.zIndex = '1000';
        toast.style.opacity = '0';
        toast.style.transition = 'opacity 0.3s ease';

        document.body.appendChild(toast);
        toast.offsetHeight;
        toast.style.opacity = '1';

        setTimeout(function() {
            toast.style.opacity = '0';
            setTimeout(function() {
                if (toast.parentNode) toast.parentNode.removeChild(toast);
            }, 300);
        }, 3000);
    };
})();
