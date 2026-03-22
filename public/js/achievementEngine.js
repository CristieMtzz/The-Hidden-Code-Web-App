;(function(){
  var KEY = 'achiev.boot.state';
  var KEY_TECH_SET = 'achiev.boot.viewedTechniques';
  var KEY_ROUTINE_SET = 'achiev.boot.completedRoutineIds';
  var KEY_LAST_DATE = 'achiev.boot.lastCompletedDate';
  var ENGINE_READY = false;
  var CURRENT_UID = '';
  var VIEWING_OTHER = false;
  var DOM_READY = document.readyState !== 'loading';
  var LAST_LEVEL_SHOWN = 0;
  var LAST_XP_SHOWN = -1;
  function publicPrefix() {
    try {
      var p = window.location.pathname || '';
      var i = p.indexOf('/public/');
      if (i === -1) return '/public/';
      var tail = p.substring(i + 8);
      var levels = tail.split('/').length - 1;
      var prefix = '';
      for (var j = 0; j < levels; j++) prefix += '../';
      return prefix;
    } catch(e) { return '/public/'; }
  }
  var defaults = { routinesCompleted: 0, routinesStreak: 0, techniquesViewed: 0, achievementsUnlocked: [] };
  var unlockQueue = [];
  var showingToast = false;
  function ensureUserKeys() {
    return new Promise(function(resolve){
      if (CURRENT_UID) { resolve(true); return; }
      try {
        fetch(publicPrefix() + 'me.php?t=' + Date.now(), { credentials: 'include', cache: 'no-store' })
          .then(function(r){ return r.json(); })
          .then(function(me){
            var uid = me && me.user && me.user.id ? String(me.user.id) : '';
            if (me && me.csrf) { window.csrf_token = me.csrf; }
            if (uid) {
              KEY = 'achiev.u:' + uid + '.state';
              KEY_TECH_SET = 'achiev.u:' + uid + '.viewedTechniques';
              KEY_ROUTINE_SET = 'achiev.u:' + uid + '.completedRoutineIds';
              KEY_LAST_DATE = 'achiev.u:' + uid + '.lastCompletedDate';
              CURRENT_UID = uid;
            }
            resolve(true);
          }).catch(function(){ resolve(false); });
      } catch(e) { resolve(false); }
    });
  }
  function getCatalog() {
    var c = Array.isArray(window.ACHIEVEMENT_CATALOG) ? window.ACHIEVEMENT_CATALOG : [];
    return c;
  }
  function getById(id) {
    var c = getCatalog();
    for (var i = 0; i < c.length; i++) { if (c[i].id === id) return c[i]; }
    return null;
  }
  function readJson(key) {
    try { var v = localStorage.getItem(key); return v ? JSON.parse(v) : null; } catch(e) { return null; }
  }
  function writeJson(key, obj) { try { localStorage.setItem(key, JSON.stringify(obj)); } catch(e){} }
  function getSet(key) { var arr = readJson(key); if (!Array.isArray(arr)) arr = []; return new Set(arr); }
  function setSet(key, set) { writeJson(key, Array.from(set)); }
  function dayStr(d) {
    var y = d.getFullYear(), m = String(d.getMonth()+1).padStart(2,'0'), dd = String(d.getDate()).padStart(2,'0');
    return y+'-'+m+'-'+dd;
  }
  function diffDays(a, b) {
    var da = new Date(a+'T00:00:00'), db = new Date(b+'T00:00:00');
    return Math.round((db - da) / 86400000);
  }
  function ensureStyles() {
    if (document.getElementById('achiev-engine-styles')) return;
    var s = document.createElement('style');
    s.id = 'achiev-engine-styles';
    s.textContent =
      '.ach-just-unlocked{animation:none}'+
      '@keyframes achScale{0%{transform:scale(1)}50%{transform:scale(1.05)}100%{transform:scale(1)}}'+
      '.ach-glow{box-shadow:none!important; outline:none!important}'+
      '.achievement-card.unlocked.rarity-common .icon-wrap{box-shadow:0 0 14px rgba(156,163,175,.35)!important}'+
      '.achievement-card.unlocked.rarity-rare .icon-wrap{box-shadow:0 0 16px rgba(16,185,129,.35)!important}'+
      '.achievement-card.unlocked.rarity-epic .icon-wrap{box-shadow:0 0 18px rgba(251,191,36,.45)!important}'+
      '.achievement-card.unlocked.rarity-legendary .icon-wrap{box-shadow:0 0 20px rgba(168,85,247,.45)!important}'+
      '.achievement-card.unlocked.rarity-common .badge-unlocked{color:#9ca3af;border:1px solid #2a2a2a;background:linear-gradient(180deg,#171717,#141414)}'+
      '.achievement-card.unlocked.rarity-rare .badge-unlocked{color:#10b981;border:1px solid rgba(16,185,129,.30);background:linear-gradient(180deg,#0f2f22,#0b241a)}'+
      '.achievement-card.unlocked.rarity-epic .badge-unlocked{color:#fbbf24;border:1px solid rgba(251,191,36,.35);background:linear-gradient(180deg,#1f1805,#181204)}'+
      '.achievement-card.unlocked.rarity-legendary .badge-unlocked{color:#a855f7;border:1px solid rgba(168,85,247,.35);background:linear-gradient(180deg,#1b1230,#130c22)}'+
      '@keyframes purplePulse{0%{box-shadow:0 0 0 rgba(168,85,247,.0)}50%{box-shadow:0 0 20px rgba(168,85,247,.55)}100%{box-shadow:0 0 0 rgba(168,85,247,.0)}}'+
      '.achievement-card.unlocked.rarity-legendary.ach-glow{animation:purplePulse 1.2s ease}'+
      '.level-reward-gold .achievement-card.unlocked{box-shadow:0 0 18px rgba(253,185,49,.30), 0 0 0 1px rgba(253,185,49,.25) inset;border-color:rgba(253,185,49,.35)}'+
      '.ach-toast{position:fixed;top:20px;right:20px;background:#141414;color:#fff;border:1px solid #333;padding:10px 14px;border-radius:6px;box-shadow:0 12px 30px rgba(0,0,0,.65);font-size:13px;z-index:9999;display:flex;align-items:center;gap:8px}'+
      '.ach-toast .icon{color:#ffd347}'+
      '@keyframes badgeScale{0%{transform:scale(1)}40%{transform:scale(1.1)}100%{transform:scale(1)}}'+
      '#xpLevelBadge.level-up{animation:badgeScale .7s ease}'+
      '@keyframes flashGold{0%{box-shadow:0 0 0 rgba(253,185,49,0)}30%{box-shadow:0 0 16px rgba(253,185,49,.45)}100%{box-shadow:0 0 0 rgba(253,185,49,0)}}'+
      '#xpProgressBar.flash-gold{animation:flashGold .8s ease}'+
      '.ach-level-overlay{position:fixed;top:12%;left:50%;transform:translateX(-50%);pointer-events:none;z-index:9500;display:flex;align-items:center;justify-content:center}'+
      '.ach-level-overlay .inner{padding:10px 16px;border-radius:10px;background:linear-gradient(180deg,#2a220d,#171308);color:#f5d26b;border:1px solid rgba(253,185,49,.25);box-shadow:0 6px 24px rgba(0,0,0,.5),0 0 0 2px rgba(253,185,49,.15) inset;letter-spacing:.3px;line-height:1.2;font-weight:600}'+
      '.ach-level-overlay .lvl{font-size:14px;text-transform:uppercase;opacity:.95}'+
      '.ach-level-overlay .sub{font-size:13px;opacity:.9}'+
      '@keyframes overlayIn{0%{opacity:0;transform:scale(.9)}100%{opacity:1;transform:scale(1)}}'+
      '@keyframes overlayPulse{0%{box-shadow:0 0 0 rgba(253,185,49,0)}50%{box-shadow:0 0 18px rgba(253,185,49,.45)}100%{box-shadow:0 0 0 rgba(253,185,49,0)}}'+
      '@keyframes overlayOut{0%{opacity:1;transform:translateY(0)}100%{opacity:0;transform:translateY(-10px)}}'+
      '.ach-level-overlay .inner{animation:overlayIn .35s ease, overlayPulse .55s ease-in-out .35s, overlayOut .35s ease .9s}'+
      '@media (prefers-reduced-motion: reduce){.ach-level-overlay .inner{animation:overlayFade 1.2s ease}@keyframes overlayFade{0%{opacity:0}50%{opacity:1}100%{opacity:0}}}';
    s.textContent += '.last-achiev-pulse{animation:lastAchPulse .6s ease}';
    s.textContent += '@keyframes lastAchPulse{0%{box-shadow:0 0 0 rgba(253,185,49,0)}50%{box-shadow:0 0 14px rgba(253,185,49,.45)}100%{box-shadow:0 0 0 rgba(253,185,49,0)}}';
    document.head.appendChild(s);
  }
  function showToast(msg) {
    ensureStyles();
    unlockQueue.push(msg);
    if (showingToast) return;
    function next() {
      if (unlockQueue.length === 0) { showingToast = false; return; }
      showingToast = true;
      var msg = unlockQueue.shift();
      var t = document.createElement('div');
      t.className = 'ach-toast';
      t.innerHTML = '<span class="icon"><svg width="16" height="16" viewBox="0 0 24 24"><defs><linearGradient id="toastGold" x1="0" y1="0" x2="0" y2="1"><stop offset="0%" stop-color="#f6d06a"/><stop offset="60%" stop-color="#c99700"/><stop offset="100%" stop-color="#8a6b00"/></linearGradient></defs><path d="M5 5h14v2a5 5 0 0 1-5 5H10a5 5 0 0 1-5-5V5z" fill="url(#toastGold)"/><path d="M9 12h6v2a3 3 0 0 1-3 3 3 3 0 0 1-3-3v-2z" fill="url(#toastGold)"/><rect x="8" y="17" width="8" height="2" rx="1" fill="#c99700"/><rect x="7" y="19" width="10" height="2" rx="1" fill="#8a6b00"/></svg></span><span>'+msg+'</span>';
      document.body.appendChild(t);
      setTimeout(function(){ t.style.opacity='0'; t.style.transition='opacity .3s'; }, 1600);
      setTimeout(function(){ if (t && t.parentNode) t.parentNode.removeChild(t); next(); }, 2000);
    }
    next();
  }
  function loadAchievementState() {
    var obj = readJson(KEY);
    if (!obj || typeof obj !== 'object') obj = {};
    return {
      routinesCompleted: Number(obj.routinesCompleted||0),
      routinesStreak: Number(obj.routinesStreak||0),
      techniquesViewed: Number(obj.techniquesViewed||0),
      achievementsUnlocked: Array.isArray(obj.achievementsUnlocked) ? obj.achievementsUnlocked.slice() : [],
      xp: Number(obj.xp||0),
      level: Number(obj.level||1),
      currentTitle: String(obj.currentTitle||''),
      unlockedLevelRewards: Array.isArray(obj.unlockedLevelRewards) ? obj.unlockedLevelRewards.slice() : [],
      lastUnlockedAchievementId: String(obj.lastUnlockedAchievementId||''),
      achProgress: (obj.achProgress && typeof obj.achProgress==='object') ? obj.achProgress : {}
    };
  }
  function saveAchievementState(st) { writeJson(KEY, st); }
  function ensureCSRF() {
    try {
      function readCookie(name) {
        try {
          var arr = (document.cookie || '').split(';');
          for (var i = 0; i < arr.length; i++) {
            var s = arr[i].trim();
            if (!s) continue;
            var eq = s.indexOf('=');
            var k = eq >= 0 ? s.substring(0, eq) : s;
            if (k === name) {
              var v = eq >= 0 ? s.substring(eq + 1) : '';
              try { return decodeURIComponent(v); } catch(_) { return v; }
            }
          }
          return '';
        } catch(e){ return ''; }
      }
      if (window.csrf_token && String(window.csrf_token).length > 0) return Promise.resolve(window.csrf_token);
      var ck = readCookie('XSRF-TOKEN');
      if (ck && ck.length > 0) { window.csrf_token = ck; return Promise.resolve(window.csrf_token); }
      var meP = (typeof window.__ME_PROMISE !== 'undefined' && window.__ME_PROMISE) 
        ? window.__ME_PROMISE.then(function(res){ var me = res.data || res; if (me && me.csrf) { window.csrf_token = me.csrf; } return (window.csrf_token||''); })
        : fetch(publicPrefix() + 'me.php?t=' + Date.now(), { credentials: 'include' }).then(function(r){ return r.json(); }).then(function(me){ if (me && me.csrf) { window.csrf_token = me.csrf; } return (window.csrf_token||''); });
      return meP.catch(function(){ return (window.csrf_token||''); });
    } catch(e){ return Promise.resolve(window.csrf_token||''); }
  }
  function syncStatsToBackend() {
    try {
      if (!ENGINE_READY || VIEWING_OTHER) return;
      var st = loadAchievementState();
      var payload = JSON.stringify({
        nivel: Number(st.level||1),
        xp: Number(st.xp||0),
        metricas: {
          routinesCompleted: Number(st.routinesCompleted||0),
          routinesStreak: Number(st.routinesStreak||0),
          techniquesViewed: Number(st.techniquesViewed||0)
        }
      });
      return safePost(publicPrefix() + 'api/estadisticas.php', payload);
    } catch(e){}
  }
  function xpNeeded(level) { level = Number(level||1); return 100 + (Math.max(1, level) - 1) * 75; }
  function getLevelRewards() {
    var arr = Array.isArray(window.LEVEL_REWARDS) ? window.LEVEL_REWARDS : null;
    if (!arr) {
      arr = [
        { level: 2, type: 'title', value: 'Aprendiz' },
        { level: 3, type: 'visual', value: 'goldGlow' },
        { level: 4, type: 'title', value: 'Especialista' },
        { level: 5, type: 'unlock', value: 'hiddenAchievements' }
      ];
      window.LEVEL_REWARDS = arr;
    }
    return arr;
  }
  function prettyCatName(s){ var m={progreso:'Progreso',disciplina:'Disciplina',exploracion:'Exploración',especiales:'Especiales',meta:'Meta'}; return m[s]||s; }
  function nonMetaUnlockedIds(st) {
    var ids = Array.isArray(st.achievementsUnlocked) ? st.achievementsUnlocked.slice() : [];
    var out = [];
    for (var i = 0; i < ids.length; i++) {
      var a = getById(ids[i]);
      if (a && a.category !== 'meta') out.push(ids[i]);
    }
    return out;
  }
  function countNonMetaUnlocked(st) { return nonMetaUnlockedIds(st).length; }
  function categoryAchievementIds(cat) {
    var c = getCatalog(); var out = [];
    for (var i = 0; i < c.length; i++) { var a = c[i]; if (a.category === cat && a.category !== 'meta') out.push(a.id); }
    return out;
  }
  function countUnlockedInCategory(st, cat) {
    var set = new Set(Array.isArray(st.achievementsUnlocked) ? st.achievementsUnlocked : []);
    var ids = categoryAchievementIds(cat);
    var n = 0; for (var i = 0; i < ids.length; i++) { if (set.has(ids[i])) n++; }
    return n;
  }
  function hasUnlockedReward(st, value) {
    var list = Array.isArray(st.unlockedLevelRewards) ? st.unlockedLevelRewards : [];
    return list.indexOf(value) !== -1;
  }
  function applyGlobalRewardClasses() {
    var st = loadAchievementState();
    var gold = hasUnlockedReward(st, 'visual:goldGlow');
    var cls = 'level-reward-gold';
    if (gold) document.body.classList.add(cls); else document.body.classList.remove(cls);
  }
  function renderXPImmediate(xp, level) {
    xp = Number(xp||0);
    level = Number(level||1);
    if (LAST_LEVEL_SHOWN > 0) {
      if (level < LAST_LEVEL_SHOWN) return;
      if (level === LAST_LEVEL_SHOWN && LAST_XP_SHOWN >= 0 && xp < LAST_XP_SHOWN) return;
    }
    var need = xpNeeded(level);
    var pct = need > 0 ? Math.max(0, Math.min(100, Math.round((xp/need)*100))) : 0;
    try { console.debug('AchievementEngine: renderXPImmediate', { xp:xp, level:level, need:need, pct:pct }); } catch(_){}
    var numEl = document.getElementById('levelNumber');
    if (numEl) numEl.textContent = String(level||1);
    var titleEl = document.getElementById('levelTitle');
    if (titleEl) titleEl.textContent = 'Nivel ' + String(level||1);
    var fillWrap = document.getElementById('levelXPFillWrap');
    if (fillWrap) fillWrap.style.width = String(pct) + '%';
    var fillEl = document.getElementById('levelXPFill');
    if (fillEl) fillEl.style.width = String(pct) + '%';
    var xpLabelEl = document.getElementById('xpLabelNew');
    if (xpLabelEl) xpLabelEl.textContent = String(xp||0) + ' / ' + String(need) + ' XP';
    LAST_LEVEL_SHOWN = level;
    LAST_XP_SHOWN = xp;
  }
  document.addEventListener('DOMContentLoaded', function(){
    DOM_READY = true;
    if (ENGINE_READY) { updateXPUI(false); }
  });
  function updateXPUI(applyPulse) {
    if (!ENGINE_READY) return;
    ensureStyles();
    var st = loadAchievementState();
    if (LAST_LEVEL_SHOWN > 0) {
      if (Number(st.level||1) < LAST_LEVEL_SHOWN) return;
      if (Number(st.level||1) === LAST_LEVEL_SHOWN && Number(st.xp||0) < LAST_XP_SHOWN) return;
    }
    var badge = document.getElementById('xpLevelBadge');
    var bar = document.getElementById('xpProgressBar');
    var label = document.getElementById('xpProgressLabel');
    var titleEl = document.getElementById('xpTitleLabel');
    var need = xpNeeded(st.level);
    var pct = need > 0 ? Math.max(0, Math.min(100, Math.round((st.xp/need)*100))) : 0;
    if (badge) {
      badge.textContent = 'Nivel ' + st.level;
      if (applyPulse) {
        badge.classList.add('level-up');
        setTimeout(function(){ badge.classList.remove('level-up'); }, 700);
      }
    }
    if (bar) {
      var span = bar.querySelector('span');
      if (span) span.style.width = pct + '%';
    }
    if (label) label.textContent = 'XP: ' + st.xp + ' / ' + need;
    if (titleEl) titleEl.textContent = st.currentTitle ? st.currentTitle : '';
    var numEl = document.getElementById('levelNumber');
    if (numEl) numEl.textContent = String(st.level||1);
    var titleEl2 = document.getElementById('levelTitle');
    if (titleEl2) titleEl2.textContent = 'Nivel ' + String(st.level||1);
    var fillWrap = document.getElementById('levelXPFillWrap');
    if (fillWrap) fillWrap.style.width = String(pct) + '%';
    var fillEl = document.getElementById('levelXPFill');
    if (fillEl) fillEl.style.width = String(pct) + '%';
    var xpLabelEl = document.getElementById('xpLabelNew');
    if (xpLabelEl) xpLabelEl.textContent = String(st.xp||0) + ' / ' + String(need) + ' XP';
    applyGlobalRewardClasses();
    LAST_LEVEL_SHOWN = Number(st.level||1);
    LAST_XP_SHOWN = Number(st.xp||0);
  }
  function addXP(amount) {
    amount = Number(amount||0);
    if (amount <= 0) return;
    var st = loadAchievementState();
    st.xp = Number(st.xp||0) + amount;
    var leveled = false;
    while (st.xp >= xpNeeded(st.level)) {
      var need = xpNeeded(st.level);
      var prev = Number(st.level||1);
      st.xp -= need;
      st.level = prev + 1;
      leveled = true;
      saveAchievementState(st);
      updateXPUI(true);
      showToast('¡Subiste a Nivel ' + st.level + '!');
      evaluateLevelRewards(st.level);
      try { window.dispatchEvent(new CustomEvent('achiev:levelUp',{ detail:{ newLevel:st.level, previousLevel:prev } })); } catch(e){}
      syncStatsToBackend();
    }
    saveAchievementState(st);
    if (!leveled) updateXPUI(false);
    syncStatsToBackend();
  }
  function showLevelOverlay(level) {
    ensureStyles();
    var el = document.createElement('div');
    el.className = 'ach-level-overlay';
    var inner = document.createElement('div');
    inner.className = 'inner';
    inner.innerHTML = '<div class="lvl">NIVEL '+level+'</div><div class="sub">¡Ascenso!</div>';
    el.appendChild(inner);
    document.body.appendChild(el);
    setTimeout(function(){ if (el && el.parentNode) el.parentNode.removeChild(el); }, 1300);
  }
  window.addEventListener('achiev:levelUp', function(e){
    var d = e && e.detail ? e.detail : {};
    var lvl = Number(d.newLevel||0) || loadAchievementState().level;
    showLevelOverlay(lvl);
    var bar = document.getElementById('xpProgressBar');
    if (bar) {
      bar.classList.add('flash-gold');
      setTimeout(function(){ bar.classList.remove('flash-gold'); }, 800);
    }
  });
  window.addEventListener('achiev:unlocked', function(e){
    try {
      if (VIEWING_OTHER) return;
      var id = e && e.detail ? String(e.detail.id||'') : '';
      console.log('Persist logro desbloqueado', { id:id });
      if (!id) return;
      safePost(publicPrefix() + 'api/logros_usuario.php', JSON.stringify({ logro_id: id }));
    } catch(err){}
  });
  function syncProgressToBackend() {
    try {
      if (!ENGINE_READY || VIEWING_OTHER) return;
      var st = loadAchievementState();
      var catalog = getCatalog();
      var progress = {};
      for (var i = 0; i < catalog.length; i++) {
        var a = catalog[i];
        var id = a.id;
        var pct = computePercent(id, st);
        if (pct !== null) progress[id] = pct;
      }
      return safePost(publicPrefix() + 'api/logros_usuario.php', JSON.stringify({ progress: progress }))
        .then(function(){ return validateAchievementsServer(); })
        .then(function(){
          var q = CURRENT_UID ? ('?user_id=' + encodeURIComponent(CURRENT_UID) + '&t=' + Date.now()) : ('?t=' + Date.now());
          return Promise.all([
            fetch(publicPrefix() + 'api/logros_usuario.php' + q, { credentials: 'include' }).then(function(r){ return r.json(); }),
            fetch(publicPrefix() + 'api/estadisticas.php' + q, { credentials: 'include' }).then(function(r){ return r.json(); })
          ]).then(function(arr){
            var stats = arr[0];
            var logros = arr[1];
            var ids = [];
            var prog = {};
            if (logros && logros.data) {
              if (Array.isArray(logros.data)) {
                ids = logros.data;
              } else {
                ids = Array.isArray(logros.data.unlocked) ? logros.data.unlocked : [];
                prog = (logros.data.progress && typeof logros.data.progress==='object') ? logros.data.progress : {};
              }
            } else if (Array.isArray(logros)) {
              ids = logros;
            } else {
              ids = Array.isArray(logros && logros.unlocked) ? logros.unlocked : [];
              prog = (logros && logros.progress && typeof logros.progress==='object') ? logros.progress : {};
            }
            var data = stats && stats.data ? stats.data : stats;
            var st2 = loadAchievementState();
            st2.achievementsUnlocked = Array.isArray(ids) ? ids : [];
            st2.achProgress = prog;
            if (data && typeof data.xp==='number') st2.xp = Math.max(Number(st2.xp||0), Number(data.xp||0));
            if (data && typeof data.nivel==='number') st2.level = Math.max(Number(st2.level||1), Number(data.nivel||1));
            if (data && data.metricas && typeof data.metricas.routinesCompleted==='number') st2.routinesCompleted = data.metricas.routinesCompleted;
            if (data && data.metricas && typeof data.metricas.routinesStreak==='number') st2.routinesStreak = data.metricas.routinesStreak;
            if (data && data.metricas && typeof data.metricas.techniquesViewed==='number') st2.techniquesViewed = data.metricas.techniquesViewed;
            st2.lastUnlockedAchievementId = (Array.isArray(ids) && ids.length > 0) ? String(ids[ids.length-1]) : (st2.lastUnlockedAchievementId||'');
            saveAchievementState(st2);
            updateXPUI(false);
            updateLastAchievementUI();
            if (document.querySelector('.achievement-card')) updateAchievementUI();
            try { window.dispatchEvent(new CustomEvent('achiev:progress',{ detail:{ synced:true } })); } catch(e){}
          });
        })
        .catch(function(){});
      st.achProgress = progress;
      saveAchievementState(st);
    } catch(e){}
  }
  function validateAchievementsServer() {
    try {
      if (VIEWING_OTHER) return Promise.resolve(true);
      if (typeof window.access_granted !== 'undefined' && window.access_granted !== true) return Promise.resolve(true);
      return ensureCSRF().then(function(tok){
        var url = publicPrefix() + 'api/logros_usuario.php' + (tok ? ('?csrf=' + encodeURIComponent(tok)) : '');
        return fetch(url, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': (window.csrf_token||''), 'X-XSRF-Token': (window.csrf_token||''), 'Accept':'application/json', 'X-Requested-With':'XMLHttpRequest' },
          credentials: 'include',
          body: JSON.stringify({ action: 'validate', csrf: (window.csrf_token||'') })
        }).then(function(){ return true; });
      }).catch(function(){ return true; });
    } catch(e){ return Promise.resolve(true); }
  }
  function hydrateFromBackend() {
    try {
      try { performance.mark('ach:start'); } catch(e){}
      var params = new URLSearchParams(window.location.search);
      var viewId = params.get('userId');
      var meUrlSelf = publicPrefix() + 'me.php?t=' + Date.now();
      var mePromise = (typeof window.__ME_PROMISE !== 'undefined' && window.__ME_PROMISE) ? window.__ME_PROMISE.then(function(res){ return res.data || res; }) : fetch(meUrlSelf, { credentials: 'include' }).then(function(r){ return r.json(); });
      mePromise.then(function(meSelf){
        var selfId = meSelf && meSelf.user && meSelf.user.id ? String(meSelf.user.id) : '';
        var selfRole = meSelf && meSelf.user && meSelf.user.role ? String(meSelf.user.role) : 'user';
        if (meSelf && meSelf.csrf) { window.csrf_token = meSelf.csrf; }
        var targetId = selfId;
        if (viewId && (selfRole === 'admin' || selfRole === 'coach') && String(viewId) !== selfId) {
          targetId = String(viewId);
          VIEWING_OTHER = true;
        } else {
          VIEWING_OTHER = false;
        }
        if (targetId) {
          KEY = 'achiev.u:' + targetId + '.state';
          KEY_TECH_SET = 'achiev.u:' + targetId + '.viewedTechniques';
          KEY_ROUTINE_SET = 'achiev.u:' + targetId + '.completedRoutineIds';
          KEY_LAST_DATE = 'achiev.u:' + targetId + '.lastCompletedDate';
          CURRENT_UID = targetId;
        }
        var st0 = loadAchievementState();
        saveAchievementState(st0);
        var q = CURRENT_UID ? ('?user_id=' + encodeURIComponent(CURRENT_UID) + '&t=' + Date.now()) : ('?t=' + Date.now());
        validateAchievementsServer().then(function(){
          var statsP = fetch(publicPrefix() + 'api/estadisticas.php' + q, { credentials: 'include' }).then(function(r){ return r.json(); });
          var logrosP = (window.access_granted === true)
            ? fetch(publicPrefix() + 'api/logros_usuario.php' + q, { credentials: 'include' }).then(function(r){ return r.json(); })
            : Promise.resolve({ data: { unlocked: [], progress: {} } });
          statsP.then(function(statsEarly){
            var early = statsEarly && statsEarly.data ? statsEarly.data : statsEarly;
            if (early && typeof early.xp==='number' && typeof early.nivel==='number') {
              var lvlElEarly = document.getElementById('levelPanel');
              if (lvlElEarly) lvlElEarly.style.visibility = 'visible';
              renderXPImmediate(Number(early.xp||0), Number(early.nivel||1));
              var stEarly = loadAchievementState();
              stEarly.xp = Number(early.xp||0);
              stEarly.level = Number(early.nivel||1);
              saveAchievementState(stEarly);
            }
          }).catch(function(){});
          return Promise.all([statsP, logrosP]);
        }).then(function(arr){
          var stats = arr[0];
          var logros = arr[1];
          var data = stats && stats.data ? stats.data : stats;
          var ids = [];
          var prog = {};
          if (logros && logros.data) {
            if (Array.isArray(logros.data)) {
              ids = logros.data;
            } else {
              ids = Array.isArray(logros.data.unlocked) ? logros.data.unlocked : [];
              prog = (logros.data.progress && typeof logros.data.progress==='object') ? logros.data.progress : {};
            }
          } else if (Array.isArray(logros)) {
            ids = logros;
          } else {
            ids = Array.isArray(logros && logros.unlocked) ? logros.unlocked : [];
            prog = (logros && logros.progress && typeof logros.progress==='object') ? logros.progress : {};
          }
          var stFallback = loadAchievementState();
          if (!data) {
            data = {
              xp: typeof stFallback.xp==='number' ? stFallback.xp : 0,
              nivel: typeof stFallback.level==='number' ? stFallback.level : 1,
              metricas: {
                routinesCompleted: typeof stFallback.routinesCompleted==='number' ? stFallback.routinesCompleted : 0,
                routinesStreak: typeof stFallback.routinesStreak==='number' ? stFallback.routinesStreak : 0,
                techniquesViewed: typeof stFallback.techniquesViewed==='number' ? stFallback.techniquesViewed : 0
              }
            };
          }
          renderXPImmediate(Number(data.xp||0), Number(data.nivel||1));
          if (!ids || !Array.isArray(ids)) {
            ids = Array.isArray(stFallback.achievementsUnlocked) ? stFallback.achievementsUnlocked : [];
          }
          if (!prog || typeof prog!=='object') {
            prog = stFallback.achProgress && typeof stFallback.achProgress==='object' ? stFallback.achProgress : {};
          }
          try { localStorage.removeItem(KEY); } catch(e){}
          var st = {
            routinesCompleted: data.metricas && typeof data.metricas.routinesCompleted==='number' ? data.metricas.routinesCompleted : 0,
            routinesStreak: data.metricas && typeof data.metricas.routinesStreak==='number' ? data.metricas.routinesStreak : 0,
            techniquesViewed: data.metricas && typeof data.metricas.techniquesViewed==='number' ? data.metricas.techniquesViewed : 0,
            achievementsUnlocked: Array.isArray(ids) ? ids : [],
            xp: Math.max(typeof data.xp==='number' ? Number(data.xp||0) : 0, LAST_XP_SHOWN >= 0 ? LAST_XP_SHOWN : 0),
            level: Math.max(typeof data.nivel==='number' ? Number(data.nivel||1) : 1, LAST_LEVEL_SHOWN > 0 ? LAST_LEVEL_SHOWN : 1),
            currentTitle: '',
            unlockedLevelRewards: [],
            lastUnlockedAchievementId: (Array.isArray(ids) && ids.length > 0) ? String(ids[ids.length-1]) : '',
            achProgress: prog
          };
          saveAchievementState(st);
          ENGINE_READY = true;
          try { window.dispatchEvent(new CustomEvent('achiev:hydrated',{ detail:{ userId: CURRENT_UID } })); } catch(e){}
          try { performance.mark('ach:end'); performance.measure('ach:hydration','ach:start','ach:end'); } catch(e){}
          var rootEl = document.getElementById('achievContent');
          if (rootEl) rootEl.style.display = 'block';
          var lvlEl = document.getElementById('levelPanel');
          if (lvlEl) lvlEl.style.visibility = 'visible';
          renderXPImmediate(Number(st.xp||0), Number(st.level||1));
          if (DOM_READY) { updateXPUI(false); } else { setTimeout(function(){ updateXPUI(false); }, 0); }
          updateLastAchievementUI();
          if (document.querySelector('.achievement-card')) updateAchievementUI();
          refreshLastFromBackend();
          syncLocalUnlocksToServer();
        }).catch(function(){
          ENGINE_READY = true;
          try { window.dispatchEvent(new CustomEvent('achiev:hydrated',{ detail:{ userId: CURRENT_UID } })); } catch(e){}
          try { performance.mark('ach:end'); performance.measure('ach:hydration','ach:start','ach:end'); } catch(e){}
          var rootEl2 = document.getElementById('achievContent');
          if (rootEl2) rootEl2.style.display = 'block';
          var lvlEl2 = document.getElementById('levelPanel');
          if (lvlEl2) lvlEl2.style.visibility = 'visible';
          var stErr = loadAchievementState();
          renderXPImmediate(Number(stErr.xp||0), Number(stErr.level||1));
          if (DOM_READY) { updateXPUI(false); } else { setTimeout(function(){ updateXPUI(false); }, 0); }
          updateLastAchievementUI();
          if (document.querySelector('.achievement-card')) updateAchievementUI();
        });
      }).catch(function(){
        ENGINE_READY = true;
        try { window.dispatchEvent(new CustomEvent('achiev:hydrated',{ detail:{ userId: CURRENT_UID } })); } catch(e){}
        try { performance.mark('ach:end'); performance.measure('ach:hydration','ach:start','ach:end'); } catch(e){}
        var rootEl3 = document.getElementById('achievContent');
        if (rootEl3) rootEl3.style.display = 'block';
        var lvlEl3 = document.getElementById('levelPanel');
        if (lvlEl3) lvlEl3.style.visibility = 'visible';
        var stErr2 = loadAchievementState();
        renderXPImmediate(Number(stErr2.xp||0), Number(stErr2.level||1));
        if (DOM_READY) { updateXPUI(false); } else { setTimeout(function(){ updateXPUI(false); }, 0); }
        updateLastAchievementUI();
        if (document.querySelector('.achievement-card')) updateAchievementUI();
      });
    } catch(e){}
  }
  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function(){ hydrateFromBackend(); });
  } else {
    hydrateFromBackend();
  }
  (function(){
    setTimeout(function(){
      try {
        if (ENGINE_READY) return;
        var q = CURRENT_UID ? ('?user_id=' + encodeURIComponent(CURRENT_UID) + '&t=' + Date.now()) : ('?t=' + Date.now());
        fetch(publicPrefix() + 'api/estadisticas.php' + q, { credentials: 'include' })
          .then(function(r){ return r.json(); })
          .then(function(stats){
            var data = stats && stats.data ? stats.data : stats;
            var st = loadAchievementState();
            if (data && typeof data.xp==='number') st.xp = Number(data.xp||0);
            if (data && typeof data.nivel==='number') st.level = Number(data.nivel||1);
            if (data && data.metricas && typeof data.metricas.techniquesViewed==='number') st.techniquesViewed = Number(data.metricas.techniquesViewed||0);
            saveAchievementState(st);
            ENGINE_READY = true;
            try { window.dispatchEvent(new CustomEvent('achiev:hydrated',{ detail:{ userId: CURRENT_UID } })); } catch(e){}
            updateXPUI(false);
          })
          .catch(function(){});
      } catch(e){}
    }, 800);
  })();
  var KEY_QUEUE = 'achiev.pending.queue';
  function readQueue() { var v = readJson(KEY_QUEUE); return Array.isArray(v) ? v : []; }
  function writeQueue(arr) { writeJson(KEY_QUEUE, arr); }
  function safePost(url, body) {
    try {
      function withCsrfPayload(b) {
        var out = b;
        try {
          var obj = JSON.parse(String(b||''));
          obj = obj && typeof obj==='object' ? obj : {};
          obj.csrf = (window.csrf_token||'');
          out = JSON.stringify(obj);
        } catch(e) {
          out = b;
        }
        return out;
      }
      var payload = withCsrfPayload(body);
      if (navigator.onLine) {
        return ensureCSRF().then(function(){
          return fetch(url, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': (window.csrf_token||''), 'Accept':'application/json', 'X-Requested-With':'XMLHttpRequest' },
            credentials: 'include',
            body: payload
          });
        }).catch(function(err){
          var q = readQueue();
          q.push({ url:url, body: payload });
          if (q.length > 100) q = q.slice(q.length-100);
          writeQueue(q);
          return Promise.resolve(null);
        });
      } else {
        var q2 = readQueue();
        q2.push({ url:url, body: payload });
        if (q2.length > 100) q2 = q2.slice(q2.length-100);
        writeQueue(q2);
        return Promise.resolve(null);
      }
    } catch(e){ return Promise.resolve(null); }
  }
  function flushQueue() {
    var q = readQueue();
    if (!q || q.length === 0) return Promise.resolve(true);
    var work = q.slice();
    function step(i) {
      if (i >= work.length) { writeQueue([]); return Promise.resolve(true); }
      var item = work[i];
      return ensureCSRF().then(function(){
        var payload = (function(b){
          try {
            var o = JSON.parse(String(b||'')); 
            o = o && typeof o==='object' ? o : {};
            o.csrf = (window.csrf_token||''); 
            return JSON.stringify(o);
          } catch(e) { return b; }
        })(item.body);
        return fetch(item.url, {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': (window.csrf_token||''), 'Accept':'application/json', 'X-Requested-With':'XMLHttpRequest' },
          credentials: 'include',
          body: payload
        });
      }).then(function(){
        return step(i+1);
      }).catch(function(){
        var rest = work.slice(i);
        writeQueue(rest);
        return Promise.resolve(false);
      });
    }
    return step(0);
  }
  window.addEventListener('online', function(){ flushQueue(); });
  window.addEventListener('pageshow', function(){ flushQueue(); });
  function syncLocalUnlocksToServer() {
    try {
      var st = loadAchievementState();
      var localIds = Array.isArray(st.achievementsUnlocked) ? st.achievementsUnlocked.map(function(x){ return String(x); }) : [];
      if (!CURRENT_UID || localIds.length === 0) return;
      var q = CURRENT_UID ? ('?user_id=' + encodeURIComponent(CURRENT_UID) + '&t=' + Date.now()) : ('?t=' + Date.now());
      if (window.access_granted !== true) return Promise.resolve(true);
      fetch(publicPrefix() + 'api/logros_usuario.php' + q, { credentials: 'include' })
        .then(function(r){ return r.json(); })
        .then(function(resp){
          var serverIds = [];
          if (resp && resp.data) {
            if (Array.isArray(resp.data)) {
              serverIds = resp.data;
            } else {
              serverIds = Array.isArray(resp.data.unlocked) ? resp.data.unlocked : [];
            }
          } else if (Array.isArray(resp)) {
            serverIds = resp;
          } else {
            serverIds = Array.isArray(resp && resp.unlocked) ? resp.unlocked : [];
          }
          var present = {};
          for (var i = 0; i < serverIds.length; i++) { present[String(serverIds[i])] = true; }
          var toSend = [];
          for (var j = 0; j < localIds.length; j++) { var lid = String(localIds[j]); if (lid && !present[lid]) toSend.push(lid); }
          if (toSend.length === 0) return;
          var seq = Promise.resolve();
          toSend.forEach(function(lid){
            seq = seq.then(function(){ return safePost(publicPrefix() + 'api/logros_usuario.php', JSON.stringify({ logro_id: lid })); });
          });
          seq.then(function(){
            var q2 = CURRENT_UID ? ('?user_id=' + encodeURIComponent(CURRENT_UID) + '&t=' + Date.now()) : ('?t=' + Date.now());
            return fetch(publicPrefix() + 'api/estadisticas.php' + q2, { credentials: 'include' }).then(function(r){ return r.json(); }).then(function(stats){
              var s = stats && stats.data ? stats.data : stats;
              if (s && typeof s.xp==='number' && typeof s.nivel==='number') {
                renderXPImmediate(Number(s.xp||0), Number(s.nivel||1));
                var st2 = loadAchievementState();
                st2.xp = Number(s.xp||0);
                st2.level = Number(s.nivel||1);
                saveAchievementState(st2);
                updateXPUI(false);
              }
            });
          }).catch(function(){});
        }).catch(function(){});
    } catch(e){}
  }
  function evaluateLevelRewards(level) {
    var st = loadAchievementState();
    var rewards = getLevelRewards();
    for (var i = 0; i < rewards.length; i++) {
      var rw = rewards[i];
      if (Number(rw.level||0) <= Number(level||1)) {
        var key = rw.type + ':' + String(rw.value||'');
        if (!hasUnlockedReward(st, key)) {
          st.unlockedLevelRewards.push(key);
          if (rw.type === 'title') {
            st.currentTitle = String(rw.value||'');
            saveAchievementState(st);
            updateXPUI(false);
            showToast('Recompensa desbloqueada: ' + String(rw.value||''));
          } else if (rw.type === 'visual') {
            saveAchievementState(st);
            applyGlobalRewardClasses();
            showToast('Recompensa desbloqueada: ' + String(rw.value||''));
          } else if (rw.type === 'unlock') {
            saveAchievementState(st);
            showToast('Recompensa desbloqueada: ' + String(rw.value||''));
          } else {
            saveAchievementState(st);
          }
        }
      }
    }
  }
  function unlockAchievement(id) {
    var st = loadAchievementState();
    if (st.achievementsUnlocked.indexOf(id) === -1) {
      st.achievementsUnlocked.push(id);
      st.lastUnlockedAchievementId = id;
      saveAchievementState(st);
      updateLastAchievementUI();
      var a = getById(id);
      var msg = a && a.title ? ('Logro desbloqueado: '+a.title) : 'Logro desbloqueado';
      showToast(msg);
      var xpMap = { common:10, rare:25, epic:60, legendary:150 };
      var xpGain = a && a.rarity ? (xpMap[a.rarity]||0) : 0;
      if (xpGain > 0) addXP(xpGain);
      try { window.dispatchEvent(new CustomEvent('achiev:unlocked',{ detail:{ id:id } })); } catch(e){}
    }
  }
  function checkAchievements() {
    var st = loadAchievementState();
    var unlockedNow = [];
    var c = getCatalog();
    for (var i = 0; i < c.length; i++) {
      var a = c[i];
      var metric = a.metric || '';
      if (metric === 'achievementsUnlocked') {
        var valCount = countNonMetaUnlocked(st);
        var thrCount = typeof a.threshold === 'number' ? a.threshold : 0;
        if (valCount >= thrCount && st.achievementsUnlocked.indexOf(a.id) === -1) {
          unlockAchievement(a.id);
          unlockedNow.push(a.id);
          st = loadAchievementState();
        }
      } else if (metric === 'categoryComplete') {
        var cat = String(a.categoryTarget||'');
        var total = categoryAchievementIds(cat).length;
        var done = countUnlockedInCategory(st, cat);
        if (total > 0 && done >= total && st.achievementsUnlocked.indexOf(a.id) === -1) {
          unlockAchievement(a.id);
          unlockedNow.push(a.id);
          st = loadAchievementState();
        }
      } else {
        var val = Number(st[a.metric]||0);
        var thr = typeof a.threshold === 'number' ? a.threshold : 0;
        if (a.thresholdKey) {
          var k = 'achiev.' + a.thresholdKey;
          var tv = Number(localStorage.getItem(k)||0);
          if (tv > 0) thr = tv;
        }
        if (val >= thr && st.achievementsUnlocked.indexOf(a.id) === -1) {
          unlockAchievement(a.id);
          unlockedNow.push(a.id);
          st = loadAchievementState();
        }
      }
    }
    return unlockedNow;
  }
  function computePercent(id, st) {
    var a = getById(id);
    if (!a) return null;
    var metric = a.metric || '';
    if (metric === 'achievementsUnlocked') {
      var thrA = typeof a.threshold === 'number' ? a.threshold : 0;
      if (thrA <= 0) return null;
      var valA = countNonMetaUnlocked(st);
      var pctA = Math.max(0, Math.min(100, Math.round((valA/thrA)*100)));
      return pctA;
    } else if (metric === 'categoryComplete') {
      var cat = String(a.categoryTarget||'');
      var total = categoryAchievementIds(cat).length;
      if (total <= 0) return null;
      var done = countUnlockedInCategory(st, cat);
      var pctC = Math.max(0, Math.min(100, Math.round((done/total)*100)));
      return pctC;
    } else {
      var val = Number(st[a.metric]||0);
      var thr = typeof a.threshold === 'number' ? a.threshold : 0;
      if (a.thresholdKey) {
        var k = 'achiev.' + a.thresholdKey;
        var tv = Number(localStorage.getItem(k)||0);
        if (tv > 0) thr = tv;
      }
      if (thr <= 0) return null;
      var pct = Math.max(0, Math.min(100, Math.round((val/thr)*100)));
      return pct;
    }
  }
  function applyRarity(el, rarity) {
    el.classList.remove('rarity-common','rarity-rare','rarity-epic','rarity-legendary');
    if (rarity === 'common') el.classList.add('rarity-common');
    else if (rarity === 'rare') el.classList.add('rarity-rare');
    else if (rarity === 'epic') el.classList.add('rarity-epic');
    else if (rarity === 'legendary') el.classList.add('rarity-legendary');
  }
  function updateAchievementUI() {
    ensureStyles();
    var st = loadAchievementState();
    var cards = document.querySelectorAll('.achievement-card');
    if (!ENGINE_READY) {
      for (var k = 0; k < cards.length; k++) {
        var el0 = cards[k];
        el0.classList.add('locked');
        el0.classList.remove('unlocked');
        el0.dataset.state = 'locked';
      }
      applyGlobalRewardClasses();
      return;
    }
    for (var i = 0; i < cards.length; i++) {
      var el = cards[i];
      var id = el.dataset.achievementId || '';
      var a = getById(id);
      var isUnlocked = st.achievementsUnlocked.indexOf(id) !== -1;
      var progSpan = el.querySelector('.progress > span');
      var pctRaw = (st.achProgress && typeof st.achProgress[id]==='number') ? st.achProgress[id] : computePercent(id, st);
      if (!isUnlocked && pctRaw !== null && pctRaw >= 100 && a) {
        unlockAchievement(id);
        st = loadAchievementState();
        isUnlocked = true;
      }
      var pct = (isUnlocked && (pctRaw === null || pctRaw < 100)) ? 100 : pctRaw;
      if (pct !== null && progSpan) {
        progSpan.style.width = pct + '%';
        var label = el.querySelector('.progress-label');
        if (label) {
          if (a && a.metric === 'achievementsUnlocked') {
            var thrA = typeof a.threshold === 'number' ? a.threshold : 0;
            var valA = countNonMetaUnlocked(st);
            var cur = Math.min(valA, thrA);
            label.textContent = 'Logros desbloqueados ' + cur + ' / ' + thrA;
          } else if (a && a.metric === 'categoryComplete') {
            var cat = String(a.categoryTarget||'');
            var total = categoryAchievementIds(cat).length;
            var done = countUnlockedInCategory(st, cat);
            if (total > 0 && done >= total) {
              label.textContent = 'Categoría completada';
            } else {
              label.textContent = prettyCatName(cat) + ': ' + done + ' / ' + total;
            }
          } else {
            var metricLabelMap = { routinesCompleted:'Rutinas completadas', routinesStreak:'Racha', techniquesViewed:'Técnicas vistas' };
            var ml = metricLabelMap[a && a.metric ? a.metric : ''] || 'Progreso';
            var thrOther = typeof a.threshold === 'number' ? a.threshold : 0;
            if (a && a.thresholdKey) {
              var k2 = 'achiev.' + a.thresholdKey;
              var tv2 = Number(localStorage.getItem(k2)||0);
              if (tv2 > 0) thrOther = tv2;
            }
            if (isUnlocked && thrOther > 0) {
              label.textContent = ml + ' ' + thrOther + ' / ' + thrOther;
            } else {
              var valOther = a && a.metric ? Number(st[a.metric]||0) : 0;
              if (thrOther > 0) {
                var curOther = Math.min(valOther, thrOther);
                label.textContent = ml + ' ' + curOther + ' / ' + thrOther;
              } else {
                label.textContent = ml + ' ' + (pct||0) + '%';
              }
            }
          }
        }
        el.dataset.progress = String(pct);
      }
      var canRevealHidden = hasUnlockedReward(st, 'unlock:hiddenAchievements');
      if (a && a.hidden && !isUnlocked && !canRevealHidden) {
        var t = el.querySelector('.achievement-title');
        var d = el.querySelector('.achievement-desc');
        if (t) t.textContent = '¿?';
        if (d) d.textContent = 'Oculto. Se revelará al desbloquear.';
      }
      if (isUnlocked) {
        el.classList.add('unlocked');
        el.classList.remove('locked');
        el.dataset.state = 'unlocked';
        var lock = el.querySelector('.lock-icon');
        if (lock && lock.parentNode) lock.parentNode.removeChild(lock);
        var badge = el.querySelector('.badge');
        if (badge) {
          badge.classList.remove('badge-locked');
          badge.classList.add('badge-unlocked');
          badge.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"></polyline></svg>Desbloqueado';
        }
        if (a) applyRarity(el, a.rarity);
        if (a && a.hidden) {
          var t2 = el.querySelector('.achievement-title');
          var d2 = el.querySelector('.achievement-desc');
          if (t2 && a.title) t2.textContent = a.title;
          if (d2 && a.description) d2.textContent = a.description;
        }
      } else {
        el.classList.add('locked');
        el.classList.remove('unlocked');
        el.dataset.state = 'locked';
        if (a && a.hidden && canRevealHidden) {
          var t3 = el.querySelector('.achievement-title');
          var d3 = el.querySelector('.achievement-desc');
          if (t3 && a.title) t3.textContent = a.title;
          if (d3 && a.description) d3.textContent = a.description;
        }
      }
    }
    applyGlobalRewardClasses();
  }
  function updateLastAchievementUI() {
    var st = loadAchievementState();
    var id = st.lastUnlockedAchievementId || '';
    var a = id ? getById(id) : null;
    var wrap = document.getElementById('lastAchievWrap');
    var el = document.getElementById('lastAchievNew');
    var title = a && a.title ? a.title : '';
    if (el) el.textContent = title ? title : 'Primer logro en camino…';
    if (wrap) wrap.style.display = 'inline-flex';
  }
  function refreshLastFromBackend() {
    try {
      var q = CURRENT_UID ? ('?user_id=' + encodeURIComponent(CURRENT_UID) + '&last=1&exclude_meta=1&t=' + Date.now()) : ('?last=1&exclude_meta=1&t=' + Date.now());
      if (window.access_granted !== true) return Promise.resolve(false);
      return fetch(publicPrefix() + 'api/logros_usuario.php' + q, { credentials: 'include' })
        .then(function(r){ return r.json(); })
        .then(function(obj){
          var lastId = '';
          var lastTitle = '';
          if (obj && obj.data && typeof obj.data === 'object' && obj.data.id) {
            lastId = String(obj.data.id||'');
            if (obj.data.title) lastTitle = String(obj.data.title||'');
          } else {
            var ids = [];
            if (obj && obj.data) {
              if (Array.isArray(obj.data)) { ids = obj.data; }
              else { ids = Array.isArray(obj.data.unlocked) ? obj.data.unlocked : []; }
            } else if (Array.isArray(obj)) {
              ids = obj;
            } else {
              ids = Array.isArray(obj && obj.unlocked) ? obj.unlocked : [];
            }
            lastId = (Array.isArray(ids) && ids.length > 0) ? String(ids[ids.length-1]) : '';
          }
          if (lastId) {
            var st = loadAchievementState();
            st.lastUnlockedAchievementId = lastId;
            saveAchievementState(st);
          }
          var el = document.getElementById('lastAchievNew'); var wrap = document.getElementById('lastAchievWrap');
          if (el && lastTitle) el.textContent = lastTitle;
          if (wrap) wrap.style.display = 'inline-flex';
          if (!lastTitle) updateLastAchievementUI();
          return lastId;
        }).catch(function(){
          updateLastAchievementUI();
          return '';
        });
    } catch(e){
      updateLastAchievementUI();
      return Promise.resolve('');
    }
  }
  function updateStreakOnComplete() {
    var st = loadAchievementState();
    var today = dayStr(new Date());
    var last = localStorage.getItem(KEY_LAST_DATE) || '';
    if (!last) {
      st.routinesStreak = Math.max(1, Number(st.routinesStreak||0));
    } else {
      var d = diffDays(last, today);
      if (d === 0) {
        st.routinesStreak = Math.max(1, Number(st.routinesStreak||0));
      } else if (d === 1) {
        st.routinesStreak = Number(st.routinesStreak||0) + 1;
      } else {
        st.routinesStreak = 1;
      }
    }
    saveAchievementState(st);
    localStorage.setItem(KEY_LAST_DATE, today);
    syncStatsToBackend();
  }
  async function onRoutineCompleted(routineId) {
    if (VIEWING_OTHER) return;
    await ensureUserKeys();
    var set = getSet(KEY_ROUTINE_SET);
    var rid = String(routineId||'').trim();
    if (!rid) return;
    if (!set.has(rid)) {
      set.add(rid);
      setSet(KEY_ROUTINE_SET, set);
      var st = loadAchievementState();
      st.routinesCompleted = Number(st.routinesCompleted||0) + 1;
      saveAchievementState(st);
      updateStreakOnComplete();
      try { window.dispatchEvent(new CustomEvent('achiev:progress',{ detail:{ metric:'routinesCompleted', value:st.routinesCompleted } })); } catch(e){}
      try {
        await syncStatsToBackend();
      } catch(e){}
      try {
        await syncProgressToBackend();
      } catch(e){}
    }
  }
  async function markTechniqueViewed(slug) {
    if (VIEWING_OTHER) return;
    await ensureUserKeys();
    var s = String(slug||'').trim();
    if (!s) return;
    var set = getSet(KEY_TECH_SET);
    if (!set.has(s)) {
      set.add(s);
      setSet(KEY_TECH_SET, set);
      var st = loadAchievementState();
      st.techniquesViewed = set.size;
      saveAchievementState(st);
      try { window.dispatchEvent(new CustomEvent('achiev:progress',{ detail:{ metric:'techniquesViewed', value:st.techniquesViewed } })); } catch(e){}
      try {
        await syncStatsToBackend();
      } catch(e){}
      try {
        await syncProgressToBackend();
      } catch(e){}
    }
  }
  window.AchievementEngine = {
    loadAchievementState: loadAchievementState,
    saveAchievementState: saveAchievementState,
    checkAchievements: checkAchievements,
    unlockAchievement: unlockAchievement,
    updateAchievementUI: updateAchievementUI,
    onRoutineCompleted: onRoutineCompleted,
    markTechniqueViewed: markTechniqueViewed,
    getXP: function(){ return loadAchievementState().xp; },
    getLevel: function(){ return loadAchievementState().level; },
    getXPProgress: function(){ var st = loadAchievementState(); var need = xpNeeded(st.level); var pct = need>0 ? Math.max(0, Math.min(100, Math.round((st.xp/need)*100))) : 0; return { xp: st.xp, level: st.level, needed: need, percent: pct }; },
    updateXPUI: updateXPUI,
    getLastUnlockedAchievement: function(){ var st = loadAchievementState(); var id = st.lastUnlockedAchievementId||''; if (!id) return null; var a = getById(id); return a ? { id:id, title:a.title } : null; },
    getCurrentUserId: function(){ return CURRENT_UID; },
    isViewingOther: function(){ return VIEWING_OTHER; },
    forceRenderXP: function(){
      var st = loadAchievementState();
      renderXPImmediate(Number(st.xp||0), Number(st.level||1));
      updateXPUI(false);
    },
    updateLastAchievementUI: updateLastAchievementUI,
    refreshLastFromBackend: refreshLastFromBackend
  };
})(); 
