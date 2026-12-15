const LBL = { brouillon: 'Brouillon', en_attente: 'En attente de validation', a_corriger: 'À corriger', valide: 'Validé', publie: 'Publié' };
const K = ['p1', 'p2', 'e1', 'p3', 'p4', 'e2'];
const bd = s => `<span class='badge ${s}'>${LBL[s] || s}</span>`;
let CC = null;

initAuth('enseignant', 'Espace Enseignant', () => { loadClasses().catch(x => toast(x.message, 'err')); loadHist().catch(x => toast(x.message, 'err')); });

async function loadClasses() {
  const r = await api('api/enseignant.php?action=classes');
  $('#classe').innerHTML = `<option value=''>— Choisir —</option>` +
    r.data.map(c => `<option value='${c.id}'>${esc(c.nom)} (${esc(c.opt)})</option>`).join('');
}

$('#classe').onchange = async e => {
  CC = null;
  $('#grid').innerHTML = '';
  $('#cours').innerHTML = '';
  if (!e.target.value) return;
  try {
    const r = await api('api/enseignant.php?action=cours&classe_id=' + e.target.value);
    $('#cours').innerHTML = `<option value=''>— Choisir —</option>` +
      r.data.map(c => `<option value='${c.id}'>${esc(c.nom)}</option>`).join('');
  } catch (err) { toast(err.message, 'err'); }
};
$('#cours').onchange = e => { if (e.target.value) loadGrid(e.target.value).catch(x => toast(x.message, 'err')); };

async function loadGrid(id) {
  const r = await api('api/enseignant.php?action=etudiants&cc=' + id);
  CC = r.cc;
  const st = r.soumission.statut;
  const mp = +CC.max_periode, ex = CC.a_examen == 1 ? 2 * mp : 0;
  const M = [mp, mp, ex, mp, mp, ex];
  const edit = ['brouillon', 'a_corriger'].includes(st);
  $('#badge').innerHTML = bd(st);
  $('#com').textContent = r.soumission.commentaire ? 'Remarque du Directeur : ' + r.soumission.commentaire : '';
  $('#save').disabled = $('#send').disabled = !edit;
  const th = ['Matricule', 'Étudiant', 'P1 /' + M[0], 'P2 /' + M[1], 'Exam S1 /' + M[2], 'P3 /' + M[3], 'P4 /' + M[4], 'Exam S2 /' + M[5], 'Total /' + M.reduce((a, b) => a + b, 0)];
  $('#grid').innerHTML = '<tr>' + th.map(h => `<th>${h}</th>`).join('') + '</tr>' +
    r.data.map(s => `<tr data-id='${s.id}'><td>${esc(s.matricule)}</td><td>${esc(s.nom + ' ' + (s.postnom || '') + ' ' + (s.prenom || ''))}</td>` +
      K.map((k, i) => M[i]
        ? `<td><input type='number' step='0.25' min='0' max='${M[i]}' data-k='${k}' value='${s[k] ?? ''}' ${edit ? '' : 'disabled'}></td>`
        : `<td>—</td>`).join('') + `<td class='tot'></td></tr>`).join('');
  document.querySelectorAll('#grid input').forEach(i => i.oninput = totals);
  totals();
}

function totals() {
  document.querySelectorAll('#grid tr[data-id]').forEach(tr => {
    tr.querySelector('.tot').textContent = [...tr.querySelectorAll('input')].reduce((a, i) => a + (parseFloat(i.value) || 0), 0);
  });
}

const rows = () => [...document.querySelectorAll('#grid tr[data-id]')].map(tr => {
  const o = { etudiant_id: +tr.dataset.id };
  tr.querySelectorAll('input').forEach(i => o[i.dataset.k] = i.value);
  return o;
});

$('#save').onclick = async () => {
  try {
    await api('api/enseignant.php', { action: 'enregistrer', cc: CC.id, rows: rows() });
    toast('Cotes enregistrées');
  } catch (e) { toast(e.message, 'err'); }
};

$('#send').onclick = async () => {
  if (!confirm('Transmettre au Directeur ? Les cotes ne seront plus modifiables.')) return;
  try {
    const id = CC.id;
    await api('api/enseignant.php', { action: 'enregistrer', cc: id, rows: rows() });
    await api('api/enseignant.php', { action: 'transmettre', cc: id });
    toast('Résultats transmis au Directeur');
    await loadGrid(id);
    loadHist();
  } catch (e) { toast(e.message, 'err'); }
};

async function loadHist() {
  const r = await api('api/enseignant.php?action=statuts');
  $('#hist').innerHTML = '<tr><th>Classe</th><th>Cours</th><th>Statut</th><th>Transmis le</th><th>Remarque</th></tr>' +
    r.data.map(x => `<tr><td>${esc(x.classe)}</td><td>${esc(x.cours)}</td><td>${bd(x.statut)}</td><td>${x.transmis_le || ''}</td><td>${esc(x.commentaire || '')}</td></tr>`).join('');
}
