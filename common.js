let CSRF = '';
const $ = s => document.querySelector(s);
// Heures d'examen : le serveur envoie un instant absolu (secondes), chaque appareil l'affiche à SON heure locale
const fmtTs = ts => ts ? new Date(Number(ts) * 1000).toLocaleString('fr-FR', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }) : '';
const tsToInput = ts => { const d = new Date(Number(ts) * 1000), p = n => String(n).padStart(2, '0'); return d.getFullYear() + '-' + p(d.getMonth() + 1) + '-' + p(d.getDate()) + 'T' + p(d.getHours()) + ':' + p(d.getMinutes()); };
// « dans 1 h 59 min » à partir d'un nombre de secondes calculé par le SERVEUR
const dansTexte = s => { s = Math.round(Number(s) || 0); if (s <= 0) return ''; const j = Math.floor(s / 86400), h = Math.floor(s % 86400 / 3600), m = Math.ceil(s % 3600 / 60); return (j ? j + ' j ' : '') + (h ? h + ' h ' : '') + (m && !j ? m + ' min' : '').trim(); };
const esc = s => String(s ?? '').replaceAll('&', '&amp;').replaceAll('<', '&lt;').replaceAll('>', '&gt;').replaceAll(`'`, '&#39;').replaceAll('"', '&quot;');

async function api(url, data = null) {
  const opt = { credentials: 'same-origin' };
  if (data) {
    opt.method = 'POST';
    opt.headers = { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF };
    opt.body = JSON.stringify(data);
  }
  const r = await fetch(url, opt);
  const j = await r.json().catch(() => ({ ok: false, error: 'Réponse invalide du serveur' }));
  if (!j.ok) {
    if (r.status === 403 && j.error === 'Accès refusé') {
      toast('Session expirée : reconnexion…', 'err');
      setTimeout(() => location.reload(), 1500);
    }
    throw new Error(j.error || 'Erreur');
  }
  return j;
}

function toast(msg, type = 'ok') {
  let box = $('#toasts');
  if (!box) { box = document.createElement('div'); box.id = 'toasts'; document.body.appendChild(box); }
  const t = document.createElement('div');
  t.className = 'toast ' + (type === 'err' ? 'err' : '');
  t.textContent = msg;
  box.appendChild(t);
  setTimeout(() => t.remove(), 3500);
}

function pwdDialog() {
  const d = document.createElement('dialog');
  d.className = 'dlg';
  d.innerHTML = `<form method='dialog'><h3><i data-ic=key></i> Changer mon mot de passe</h3>
    <label>Mot de passe actuel<input type='password' id='pw0' autocomplete='current-password'></label>
    <label>Nouveau mot de passe (8 caractères minimum)<input type='password' id='pw1' autocomplete='new-password'></label>
    <label>Confirmer le nouveau mot de passe<input type='password' id='pw2' autocomplete='new-password'></label>
    <div class='row' style='margin-top:12px'><button class='btn' value='ok'>Enregistrer</button><button class='btn ghost' value='cancel' style='background:#64748b'>Annuler</button></div></form>`;
  document.body.appendChild(d);
  d.addEventListener('close', async () => {
    if (d.returnValue === 'ok') {
      const [a, b, c2] = ['#pw0', '#pw1', '#pw2'].map(s => d.querySelector(s).value);
      try {
        if (b !== c2) throw new Error('La confirmation ne correspond pas.');
        await api('api/auth.php', { action: 'password', old: a, new: b });
        toast('Mot de passe modifié');
      } catch (err) { toast(err.message, 'err'); }
    }
    d.remove();
  });
  d.showModal();
}

async function initAuth(role, title, onReady, opts = {}) {
  const L = $('#login'), A = $('#app');
  const start = me => {
    CSRF = me.csrf;
    L.classList.add('hidden');
    A.classList.remove('hidden');
    $('#who').textContent = me.nom;
    onReady(me);
    if (me.a_changer) { toast('Pour votre sécurité, choisissez votre propre mot de passe.'); pwdDialog(); }
  };
  L.innerHTML = `<form class='card login-card' id='lf'><img src='assets/img/logo.jpeg' alt='Logo' class='logo'><h2>${title}</h2><div class='sub note'>Groupe Scolaire Lumbama</div>
    <label>${opts.userLabel || 'Nom d’utilisateur'}<input name='username' required autocomplete='username'></label>
    <label>Mot de passe<input name='password' type='password' required autocomplete='current-password'></label>
    <button class='btn'>Se connecter</button></form>`;
  $('#lf').onsubmit = async e => {
    e.preventDefault();
    const f = new FormData(e.target);
    try {
      start(await api('api/auth.php', { action: 'login', role, username: f.get('username'), password: f.get('password') }));
    } catch (err) { toast(err.message, 'err'); }
  };
  if ($('#pwd')) $('#pwd').onclick = pwdDialog;
  $('#out').onclick = async () => { try { await api('api/auth.php', { action: 'logout' }); } catch (e) {} location.reload(); };
  try {
    const me = await api('api/auth.php?action=me');
    if (me.role === role) start(me);
  } catch (e) { /* non connecté */ }
}
