const A = q => api('api/exam_etu.php?action=' + q);
const P = (a, d = {}) => api('api/exam_etu.php', { action: a, ...d });
const show = id => ['v-liste', 'v-exam', 'v-res'].forEach(v => $('#' + v).classList.toggle('hidden', v !== id));
const PH = { a_venir: 'À venir', en_cours: 'En cours', termine: 'Terminé' };
let XID = null, QS = [], END = 0, TICK = null, SAVE = null, DIRTY = false, BUSY = false;

initAuth('etudiant', 'Mes examens', () => { liste(); }, { userLabel: 'Matricule' });

async function liste() {
  clearInterval(TICK); clearInterval(SAVE);
  show('v-liste');
  try {
    const n = (await A('notifications')).data;
    const nz = $('#notifs');
    nz.classList.toggle('hidden', !n.some(x => +x.lu === 0));
    nz.innerHTML = `<h3><i data-ic=bell></i> Notifications</h3>` + n.filter(x => +x.lu === 0).map(x => `<p><b>${esc(x.titre)}</b> — ${esc(x.message)} <small class='note'>${esc(x.created_at)}</small></p>`).join('') + `<button class='btn sm' id='nlu'>Marquer comme lues</button>`;
    if ($('#nlu')) $('#nlu').onclick = async () => { await P('notifications_lues'); nz.classList.add('hidden'); };
    const r = (await A('liste')).data;
    $('#liste').innerHTML = r.length ? `<table><tr><th>Cours</th><th>Examen</th><th>Date</th><th>Durée</th><th>Statut</th><th></th></tr>` + r.map(x => {
      let st = PH[x.phase] + (x.phase === 'a_venir' && x.debut_dans > 0 ? '<br><small class="note">commence dans ' + dansTexte(x.debut_dans) + '</small>' : ''), act = '';
      if (x.etat === 'soumis') st = '<i data-ic=check></i> Copie soumise';
      else if (x.etat === 'absent') st = 'Absent';
      if (x.resultat) act = `<button class='btn sm ok' data-r='${x.id}'><i data-ic=chart></i> Mes résultats</button>`;
      else if (x.etat === 'en_cours' && x.phase !== 'termine') act = `<button class='btn sm' data-s='${x.id}'>▶ Reprendre</button>`;
      else if (x.etat === 'non_commence' && x.phase === 'en_cours') act = `<button class='btn sm' data-s='${x.id}'>▶ Commencer</button>`;
      else if (x.etat === 'soumis') act = `<small class='note'>Résultats après publication officielle</small>`;
      return `<tr><td>${esc(x.cours)}</td><td><b>${esc(x.titre)}</b></td><td>${esc(x.debut_ts ? fmtTs(x.debut_ts) : x.date_debut)}</td><td>${x.duree_minutes} min</td><td>${st}</td><td>${act}</td></tr>`;
    }).join('') + `</table>` : `<p class='note'>Aucun examen pour votre classe pour le moment.</p>`;
  } catch (e) { toast(e.message, 'err'); }
}

function collect() {
  const a = {};
  for (const q of QS) {
    if (q.type === 'qcm') a[q.id] = [...document.querySelectorAll(`input[data-q='${q.id}']:checked`)].map(i => +i.value);
    else a[q.id] = (document.querySelector(`textarea[data-q='${q.id}']`) || {}).value || '';
  }
  return a;
}
async function sauver() {
  if (!DIRTY || BUSY) return;
  DIRTY = false;
  try { await P('enregistrer', { examen_id: XID, reponses: collect() }); $('#xsave').innerHTML = '<i data-ic=save></i> Enregistré à ' + new Date().toLocaleTimeString(); }
  catch (e) { DIRTY = true; $('#xsave').innerHTML = '<i data-ic=alert></i> ' + esc(e.message); }
}
async function demarrer(id) {
  try {
    const r = (await P('demarrer', { examen_id: id })).data;
    XID = id; QS = r.questions; DIRTY = false; BUSY = false;
    END = Date.now() + r.examen.reste * 1000;
    $('#xt').textContent = r.examen.titre; $('#xc').textContent = r.examen.cours + ' · ' + r.examen.duree_minutes + ' min';
    $('#xcons').textContent = r.examen.consignes || '';
    $('#xf').innerHTML = QS.map((q, i) => `<div class='card q'><b>Q${i + 1}.</b> ${esc(q.enonce).replaceAll('\n', '<br>')} <span class='note'>(${q.points} pt)</span>` +
      (q.type === 'qcm' ? q.options.map((o, k) => `<label class='inl'><input type='checkbox' data-q='${q.id}' value='${k}' ${q.reponse.includes(k) ? 'checked' : ''}> ${esc(o)}</label>`).join('') + `<small class='note'>Cochez la ou les bonnes réponses.</small>`
        : `<textarea data-q='${q.id}' rows='${q.type === 'courte' ? 2 : 8}'>${esc(q.reponse || '')}</textarea>`) + `</div>`).join('');
    $('#xf').oninput = $('#xf').onchange = () => { DIRTY = true; };
    show('v-exam');
    clearInterval(TICK); clearInterval(SAVE);
    TICK = setInterval(tick, 500);
    SAVE = setInterval(sauver, 15000);
    tick();
  } catch (e) { toast(e.message, 'err'); }
}
function tick() {
  const s = Math.max(0, Math.round((END - Date.now()) / 1000));
  $('#timer').textContent = String(Math.floor(s / 3600)).padStart(2, '0') + ':' + String(Math.floor(s % 3600 / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0');
  $('#timer').classList.toggle('warn', s < 300);
  if (s <= 0 && !BUSY) soumettre(true);
}
async function soumettre(auto) {
  if (BUSY) return;
  if (!auto && !confirm('Soumettre définitivement votre copie ? Vous ne pourrez plus la modifier.')) return;
  BUSY = true;
  try {
    await P('soumettre', { examen_id: XID, reponses: collect() });
    clearInterval(TICK); clearInterval(SAVE);
    toast(auto ? 'Temps écoulé : votre copie a été soumise automatiquement.' : 'Copie soumise. Merci !');
    await liste();
  } catch (e) { BUSY = false; toast(e.message, 'err'); if (auto) liste(); }
}
$('#xsub').onclick = () => soumettre(false);
$('#rback').onclick = liste;

async function resultat(id) {
  try {
    const r = (await A('resultat&examen_id=' + id)).data;
    $('#rbody').innerHTML = r.absent ? `<h3>${esc(r.titre)}</h3><p>Vous n’avez pas de copie pour cet examen (absent).</p>` :
      `<h3>${esc(r.titre)} · ${esc(r.cours)}</h3><p style='font-size:1.4em'>Note : <b>${r.note} / ${r.total}</b></p>` +
      `<table><tr><th>Question</th><th>Points</th><th>Observation</th></tr>` + r.lignes.map(l => `<tr><td>${esc(l.enonce.slice(0, 120))}</td><td>${l.obtenus ?? 0} / ${l.points}</td><td>${esc(l.commentaire || '')}</td></tr>`).join('') + `</table>` +
      (r.observation ? `<p><b>Observation de l’enseignant :</b> ${esc(r.observation)}</p>` : '');
    show('v-res');
  } catch (e) { toast(e.message, 'err'); }
}
document.body.addEventListener('click', e => {
  const d = e.target.dataset;
  if (d.s) demarrer(+d.s);
  if (d.r) resultat(+d.r);
});
