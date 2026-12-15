const A = q => api('api/exam_ens.php?action=' + q);
const P = (a, d = {}) => api('api/exam_ens.php', { action: a, ...d });
const ST = { brouillon: 'Brouillon', publie: 'Publié', transmis: 'Transmis au Directeur', accepte: 'Accepté par le Directeur', a_corriger: 'Retourné pour correction', valide: 'Validé', resultats_publies: 'Résultats publiés' };
const PH = { a_venir: 'À venir', en_cours: 'En cours', termine: 'Terminé' };
const IAL = { attente: '⏳ en attente', en_cours: '<i data-ic=settings></i> en cours', ok: '<i data-ic=check></i> faite', erreur: '<i data-ic=alert></i> erreur' };
const TY = { qcm: 'QCM', courte: 'Réponse courte', developpement: 'Développement', pratique: 'Exercice pratique' };
const tbl = (h, r) => `<table><tr>${h.map(x => `<th>${x}</th>`).join('')}</tr>${r.join('')}</table>`;
const full = x => esc([x.nom, x.postnom, x.prenom].filter(Boolean).join(' '));
const show = id => ['v-liste', 'v-edit', 'v-copies', 'v-copie'].forEach(v => $('#' + v).classList.toggle('hidden', v !== id));
let CTX = [], EX = null, QS = [], POLL = null, CUR = null, BANK = [];

initAuth('enseignant', 'Examens · Enseignant', async () => { await refresh(); });

async function refresh() {
  try {
    CTX = (await A('contexte')).data;
    $('#ecc').innerHTML = CTX.map(c => `<option value='${c.id}'>${esc(c.classe)} · ${esc(c.opt)} · ${esc(c.cours)}</option>`).join('');
    const s = (await A('stats')).data;
    const cards = { 'Examens organisés': s.total, 'Brouillons': s.brouillons, 'À venir / en cours': s.en_attente, 'Terminés': s.termines, 'Copies corrigées (IA)': s.copies_corrigees, 'En attente de validation': s.attente_validation, 'Étudiants absents': s.absents };
    $('#st').innerHTML = Object.entries(cards).map(([k, v]) => `<div class='card stat'>${k}<b>${v}</b></div>`).join('');
    const r = (await A('liste')).data;
    $('#liste').innerHTML = tbl(['Examen', 'Classe / cours', 'Date', 'Durée', 'Statut', 'Copies', ''], r.map(x =>
      `<tr><td><b>${esc(x.titre)}</b><br><small class='note'>${x.nb_questions} question(s)</small></td><td>${esc(x.classe)} · ${esc(x.cours)}</td><td>${esc(x.debut_ts ? fmtTs(x.debut_ts) : x.date_debut)}</td><td>${x.duree_minutes} min</td>` +
      `<td><span class='badge ${x.statut === 'brouillon' ? 'brouillon' : x.statut === 'a_corriger' ? 'a_corriger' : x.statut === 'valide' || x.statut === 'resultats_publies' ? 'valide' : 'en_attente'}'>${ST[x.statut]}</span>${x.statut === 'publie' ? `<br><small class='note'>${PH[x.phase]}${x.phase === 'a_venir' && x.debut_dans > 0 ? ' · commence dans ' + dansTexte(x.debut_dans) : ''}</small>` : ''}</td>` +
      `<td>${x.verifiees} / ${x.copies}</td><td class='acts'><button class='btn sm' data-ed='${x.id}'>${x.statut === 'brouillon' ? '<i data-ic=pencil></i> Modifier' : '<i data-ic=eye></i> Ouvrir'}</button> ` +
      (x.statut !== 'brouillon' ? `<button class='btn sm ok' data-cp='${x.id}'><i data-ic=clipboard></i> Copies</button>` : '') + `</td></tr>`));
    await loadBank('#banque', '#bq', false);
  } catch (e) { toast(e.message, 'err'); }
}

async function loadBank(zone, q, usable) {
  const r = await A('banque_list&q=' + encodeURIComponent($(q).value));
  BANK = r.data;
  $(zone).innerHTML = tbl(['Type', 'Énoncé', 'Cours', 'Points', ''], r.data.map(x =>
    `<tr><td>${TY[x.type]}</td><td>${esc(x.enonce.slice(0, 140))}</td><td>${esc(x.cours)}</td><td>${x.points}</td><td>` +
    (usable ? `<button class='btn sm ok' data-bu='${x.id}'><i data-ic=plus></i> Utiliser</button> ` : '') + `<button class='btn sm err' data-bd='${x.id}'><i data-ic=trash></i> </button></td></tr>`));
}

// ---------- Édition d'un examen ----------
function qFormReset() {
  const f = $('#fq'); f.reset(); f.elements.id.value = '';
  $('#qtitle').textContent = 'Ajouter une question';
  qType(); qBons([]);
}
function qType() {
  const t = $('#qtype').value;
  $('#qcmzone').classList.toggle('hidden', t !== 'qcm');
  $('#lrep').classList.toggle('hidden', t === 'qcm');
  $('#lcrit').classList.toggle('hidden', t === 'qcm' || t === 'courte');
  $('#lrep').firstChild.textContent = t === 'courte' ? 'Réponse attendue (plusieurs réponses acceptées : une par ligne)' : 'Corrigé (réponse modèle)';
}
function qBons(sel) {
  const lines = $('#qopts').value.split('\n').map(x => x.trim()).filter(Boolean);
  $('#qbons').innerHTML = lines.map((l, i) => `<label class='inl'><input type='checkbox' data-b='${i}' ${sel.includes(i) ? 'checked' : ''}> ${esc(l.slice(0, 50))}</label>`).join('') +
    (lines.length ? `<small class='note' style='width:100%'>Cochez la ou les bonnes réponses.</small>` : '');
}
$('#qtype').onchange = qType;
$('#qopts').oninput = () => qBons([...document.querySelectorAll('#qbons input:checked')].map(i => +i.dataset.b));
$('#qnew').onclick = qFormReset;

async function openExam(id) {
  EX = null; QS = [];
  const f = $('#fe'); f.reset();
  $('#qzone').classList.add('hidden');
  $('#ebadge').innerHTML = '';
  $('#dircom').textContent = '';
  f.elements.duree_minutes.value = 60;
  if (id) {
    const r = (await A('get&id=' + id)).data;
    EX = r.examen; QS = r.questions;
    f.elements.classe_cours_id.value = EX.classe_cours_id;
    for (const k of ['titre', 'type_evaluation', 'duree_minutes', 'consignes']) f.elements[k].value = EX[k] ?? '';
    f.elements.date_debut.value = EX.debut_ts ? tsToInput(EX.debut_ts) : String(EX.date_debut).replace(' ', 'T').slice(0, 16);
    $('#ebadge').innerHTML = `<span class='badge'>${ST[EX.statut]}</span>`;
    $('#dircom').textContent = EX.commentaire_directeur ? 'Remarque du Directeur : ' + EX.commentaire_directeur : '';
    renderQuestions(r.total);
  }
  const lock = EX && EX.statut !== 'brouillon';
  [...f.elements].forEach(e => e.disabled = !!lock);
  $('#esave').disabled = !!lock;
  $('#fq').classList.toggle('hidden', !!lock);
  $('#banque2').parentElement.classList.toggle('hidden', !!lock);
  $('#epub').classList.toggle('hidden', !EX || EX.statut !== 'brouillon');
  $('#edel').classList.toggle('hidden', !EX || EX.statut !== 'brouillon');
  $('#eunpub').classList.toggle('hidden', !EX || EX.statut !== 'publie');
  qFormReset();
  show('v-edit');
  if (EX) { $('#qzone').classList.remove('hidden'); loadBank('#banque2', '#bq2', true).catch(() => {}); }
}
function renderQuestions(total) {
  $('#qtotal').textContent = '· total ' + total + ' point(s)';
  const lock = EX.statut !== 'brouillon';
  $('#qlist').innerHTML = tbl(['N°', 'Type', 'Énoncé', 'Points', ''], QS.map((q, i) =>
    `<tr><td>${i + 1}</td><td>${TY[q.type]}</td><td>${esc(q.enonce.slice(0, 160))}</td><td>${q.points}</td><td>` +
    (lock ? '' : `<button class='btn sm' data-qe='${q.id}'><i data-ic=pencil></i> </button> <button class='btn sm err' data-qd='${q.id}'><i data-ic=trash></i> </button>`) + `</td></tr>`));
}
$('#fe').onsubmit = async e => {
  e.preventDefault();
  try {
    const d = Object.fromEntries(new FormData(e.target));
    if (EX) d.id = EX.id;
    const t = new Date(d.date_debut).getTime();
    if (!isNaN(t)) d.debut_ts = Math.floor(t / 1000);
    const r = await P('save', d);
    toast('Examen enregistré · début le ' + fmtTs(d.debut_ts));
    await openExam(r.data.id);
  } catch (err) { toast(err.message, 'err'); }
};
$('#fq').onsubmit = async e => {
  e.preventDefault();
  try {
    const f = e.target, d = Object.fromEntries(new FormData(f));
    d.examen_id = EX.id;
    d.vers_banque = f.elements.vers_banque.checked;
    d.options = f.elements.options.value.split('\n').map(x => x.trim()).filter(Boolean);
    d.bonnes = [...document.querySelectorAll('#qbons input:checked')].map(i => +i.dataset.b);
    await P('question_save', d);
    toast('Question enregistrée');
    await openExam(EX.id);
  } catch (err) { toast(err.message, 'err'); }
};
$('#epub').onclick = async () => {
  if (!confirm('Publier cet examen ? Les questions et le barème ne seront plus modifiables.')) return;
  try { await P('publier', { id: EX.id }); toast('Examen publié'); await refresh(); show('v-liste'); } catch (e) { toast(e.message, 'err'); }
};
$('#eunpub').onclick = async () => { try { await P('depublier', { id: EX.id }); toast('Examen retiré'); await openExam(EX.id); } catch (e) { toast(e.message, 'err'); } };
$('#edel').onclick = async () => {
  if (!confirm('Supprimer ce brouillon ?')) return;
  try { await P('delete', { id: EX.id }); await refresh(); show('v-liste'); } catch (e) { toast(e.message, 'err'); }
};
$('#nouveau').onclick = () => openExam(0).catch(e => toast(e.message, 'err'));
$('#back1').onclick = async () => { await refresh(); show('v-liste'); };
$('#bqb').onclick = () => loadBank('#banque', '#bq', false).catch(e => toast(e.message, 'err'));
$('#bq2b').onclick = () => loadBank('#banque2', '#bq2', true).catch(e => toast(e.message, 'err'));

// ---------- Copies ----------
async function openCopies(id) {
  CUR = id;
  await loadCopies();
  show('v-copies');
}
async function loadCopies() {
  clearTimeout(POLL);
  const r = (await A('copies&id=' + CUR)).data, e = r.examen;
  $('#ctitle').textContent = e.titre + ' · ' + e.classe + ' · ' + e.cours;
  $('#cbadge').innerHTML = `<span class='badge'>${ST[e.statut]}</span>`;
  $('#cinfo').innerHTML = 'Total : ' + r.total + ' points · fin prévue ' + (e.fin_ts ? fmtTs(e.fin_ts) : e.fin) + (r.ia ? '' : ' · <i data-ic=alert></i> IA non configurée (demandez au Directeur) : seules les questions à correction automatique sont notées.') +
    (e.commentaire_directeur ? ' · Remarque du Directeur : ' + e.commentaire_directeur : '');
  const editable = ['publie', 'a_corriger'].includes(e.statut);
  $('#cia').disabled = $('#ctout').disabled = $('#ctrans').disabled = !editable;
  $('#clist').innerHTML = tbl(['Matricule', 'Étudiant', 'Soumise', 'Correction IA', 'Note IA', 'À vérifier', 'Note finale', ''], r.copies.map(c =>
    `<tr><td>${esc(c.matricule)}</td><td>${full(c)}</td><td>${c.statut === 'en_cours' ? '<i data-ic=pencil></i> en cours' : esc(c.soumis_le || '') + (+c.auto_soumise ? ' (auto)' : '')}</td>` +
    `<td>${IAL[c.etat_ia]}${c.erreur_ia ? `<br><small class='note'>${esc(c.erreur_ia)}</small>` : ''}</td><td>${c.note_ia ?? ''}</td><td>${+c.nb_a_verifier ? '<i data-ic=alert></i> ' + c.nb_a_verifier : ''}</td>` +
    `<td>${c.statut === 'verifiee' ? '<b>' + c.note_finale + '</b> <i data-ic=check></i> ' : ''}</td><td>${c.statut !== 'en_cours' ? `<button class='btn sm' data-cv='${c.id}'>${c.statut === 'verifiee' ? 'Revoir' : 'Vérifier'}</button>` : ''}</td></tr>`));
  $('#cabs').innerHTML = r.absents.length ? `<h4>Absents (${r.absents.length})</h4><p class='note'>${r.absents.map(a => esc(a.matricule + ' ' + a.nom)).join(' · ')}</p>` : '';
  if (r.copies.some(c => ['attente', 'en_cours'].includes(c.etat_ia) && c.statut !== 'verifiee' && c.statut !== 'en_cours') || r.copies.some(c => c.statut === 'en_cours' && e.termine)) {
    POLL = setTimeout(() => loadCopies().catch(() => {}), 5000);
  }
}
$('#back2').onclick = async () => { clearTimeout(POLL); await refresh(); show('v-liste'); };
$('#cia').onclick = async () => {
  try { const r = await P('relancer_ia', { id: CUR }); toast(r.data.n + ' copie(s) en cours de correction…'); setTimeout(() => loadCopies().catch(() => {}), 1500); } catch (e) { toast(e.message, 'err'); }
};
$('#ctout').onclick = async () => {
  if (!confirm('Accepter telles quelles les notes proposées par l’IA pour toutes les copies sans point à vérifier ?')) return;
  try { const r = await P('valider_toutes', { id: CUR }); toast(r.data.n + ' copie(s) acceptée(s)'); await loadCopies(); } catch (e) { toast(e.message, 'err'); }
};
$('#ctrans').onclick = async () => {
  if (!confirm('Transmettre officiellement les résultats au Directeur ? Vous ne pourrez plus les modifier.')) return;
  try { await P('transmettre', { id: CUR }); toast('Résultats transmis au Directeur'); await loadCopies(); } catch (e) { toast(e.message, 'err'); }
};

// ---------- Vérification d'une copie ----------
async function openCopie(id) {
  const r = (await A('copie&id=' + id)).data, c = r.copie, e = r.examen;
  const editable = ['publie', 'a_corriger'].includes(e.statut) && !!e.termine;
  $('#copie').dataset.id = id;
  $('#copie').innerHTML = `<h3>${full(r.etudiant)} · ${esc(r.etudiant.matricule)}</h3>
    <p class='note'>Note provisoire de l’IA : <b>${c.note_ia ?? '—'}</b> / ${r.total}${r.observation_ia ? ' · ' + esc(r.observation_ia) : ''}${r.modele ? ' <small>(' + esc(r.modele) + ')</small>' : ''}</p>` +
    r.lignes.map((l, i) => {
      const pts = l.points_final ?? l.points_ia ?? '';
      let rep;
      if (l.type === 'qcm') rep = l.options.map((o, k) => `<div>${l.choisies.includes(k) ? '<i data-ic=check-square></i> ' : '<i data-ic=square></i> '} ${esc(o)} ${l.bonnes.includes(k) ? '<b class="ok-t">(bonne réponse)</b>' : ''}</div>`).join('');
      else rep = `<div class='rep'>${l.reponse ? esc(l.reponse).replaceAll('\n', '<br>') : '<i>Pas de réponse</i>'}</div>` +
        (l.bonne_reponse ? `<div class='note'><b>Corrigé :</b> ${esc(l.bonne_reponse).replaceAll('\n', '<br>')}</div>` : '') + (l.criteres ? `<div class='note'><b>Critères :</b> ${esc(l.criteres).replaceAll('\n', '<br>')}</div>` : '');
      return `<div class='q' data-q='${l.question_id}'><b>Q${i + 1}.</b> ${esc(l.enonce)} <span class='note'>(${TY[l.type]} · /${l.points})</span>${+l.ambigu || l.points_ia === null ? ' <span class="badge a_corriger"><i data-ic=alert></i> à vérifier</span>' : ''}${rep}
        ${l.justification_ia ? `<div class='note'><i data-ic=bot></i> ${esc(l.justification_ia)} → ${l.points_ia ?? '—'} pt</div>` : ''}
        <div class='row'><label>Points<input type='number' step='0.25' min='0' max='${l.points}' data-p value='${pts}' ${editable ? '' : 'disabled'} style='width:90px'></label>
        <label style='flex:1'>Observation<input data-c value='${esc(l.commentaire_enseignant || '')}' maxlength='500' ${editable ? '' : 'disabled'}></label></div></div>`;
    }).join('') +
    `<label>Observation générale (visible par l’étudiant après publication)<textarea id='cobs' rows='2' ${editable ? '' : 'disabled'}>${esc(c.observation_enseignant || '')}</textarea></label>` +
    (editable ? `<div class='row' style='margin-top:10px'><button class='btn ok' id='csave'><i data-ic=check></i> Valider la correction de cette copie</button></div>` : `<p class='note'>Vérification verrouillée (examen non terminé, transmis ou validé).</p>`);
  show('v-copie');
  if (editable) $('#csave').onclick = async () => {
    try {
      const lignes = [...document.querySelectorAll('#copie .q')].map(q => ({ question_id: +q.dataset.q, points: q.querySelector('[data-p]').value, commentaire: q.querySelector('[data-c]').value }));
      const r2 = await P('copie_save', { id, lignes, observation: $('#cobs').value });
      toast('Copie validée · note ' + r2.data.note);
      await loadCopies(); show('v-copies');
    } catch (err) { toast(err.message, 'err'); }
  };
}
$('#back3').onclick = async () => { await loadCopies(); show('v-copies'); };

document.body.addEventListener('click', async e => {
  const d = e.target.dataset;
  try {
    if (d.ed) return openExam(+d.ed);
    if (d.cp) return openCopies(+d.cp);
    if (d.cv) return openCopie(+d.cv);
    if (d.qe) {
      const q = QS.find(x => x.id == d.qe), f = $('#fq');
      f.elements.id.value = q.id; f.elements.type.value = q.type; f.elements.points.value = q.points; f.elements.enonce.value = q.enonce;
      f.elements.options.value = (q.options || []).join('\n'); f.elements.bonne_reponse.value = q.type === 'qcm' ? '' : (q.bonne_reponse || ''); f.elements.criteres.value = q.criteres || '';
      $('#qtitle').textContent = 'Modifier la question'; qType(); qBons(q.bonnes || []);
      f.scrollIntoView({ behavior: 'smooth' });
    }
    if (d.qd && confirm('Supprimer cette question ?')) { await P('question_delete', { examen_id: EX.id, id: d.qd }); await openExam(EX.id); }
    if (d.bu) { await P('banque_utiliser', { examen_id: EX.id, id: d.bu }); toast('Question ajoutée'); await openExam(EX.id); }
    if (d.bd && confirm('Retirer cette question de la banque ?')) { await P('banque_delete', { id: d.bd }); toast('Retirée de la banque'); loadBank('#banque', '#bq', false).catch(() => {}); if (EX) loadBank('#banque2', '#bq2', true).catch(() => {}); }
  } catch (err) { toast(err.message, 'err'); }
});
