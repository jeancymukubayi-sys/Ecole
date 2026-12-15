const n = v => (v === null || v === undefined) ? '' : +(+v).toFixed(2);

let MAT = '';

$('#f').onsubmit = async e => {
  e.preventDefault();
  MAT = $('#mat').value.trim();
  await consulter();
};

async function consulter() {
  try {
    const r = await api('api/resultats.php', { action: 'consulter', matricule: MAT });
    if (r.bulletin) { $('#pay').classList.add('hidden'); render(r.bulletin); }
    else if (r.paiement_requis) showPay(r);
  } catch (err) {
    $('#bul').classList.add('hidden');
    $('#pay').classList.add('hidden');
    toast(err.message, 'err');
  }
}

function showPay(r) {
  const p = r.paiement;
  const montant = p.montant.toLocaleString('fr-FR') + ' ' + p.devise;
  let etat = '';
  if (r.dernier && r.dernier.statut === 'en_attente') etat = `<div class='banner' style='background:#fef3c7;color:#92400e'>⏳ Votre paiement est enregistré et en attente de confirmation par la Direction. Cliquez sur « Vérifier mon paiement » dans quelques minutes.</div>`;
  if (r.dernier && r.dernier.statut === 'rejete') etat = `<div class='banner closed'>Votre dernier paiement n’a pas été accepté. Vérifiez la référence ou contactez la Direction, puis réessayez.</div>`;
  const ops = [['orange', 'Orange Money'], ['africell', 'Africell Money']].filter(o => p.numeros[o[0]]);
  $('#f').classList.add('hidden');
  $('#bul').classList.add('hidden');
  $('#pay').classList.remove('hidden');
  $('#pay').innerHTML = `${etat}
    <h2><i data-ic=credit-card></i> Paiement requis : ${esc(montant)}</h2>
    <p>Pour consulter vos résultats, payez <b>${esc(montant)}</b> par Mobile Money. Dès que le paiement est confirmé, votre bulletin s’affiche.</p>
    <div class='row' style='align-items:stretch'>
      ${ops.map((o, i) => `<label class='opt'><input type='radio' name='op' value='${o[0]}' ${i === 0 ? 'checked' : ''}><span><b>${o[1]}</b><br>Envoyer au : <b>${esc(p.numeros[o[0]])}</b></span></label>`).join('')}
    </div>
    <ol>
      <li>Envoyez <b>${esc(montant)}</b> au numéro de l’opérateur choisi.</li>
      <li>Notez la <b>référence de la transaction</b> reçue par SMS.</li>
      <li>Remplissez les deux champs ci-dessous, puis cliquez sur « J’ai payé ».</li>
    </ol>
    <div class='row'>
      <label>Votre numéro de téléphone (celui qui a payé)<input id='ptel' type='tel' placeholder='0812345678'></label>
      <label>Référence de la transaction<input id='pref' placeholder='Ex : MP240101.1234.A12345'></label>
    </div>
    <div class='row'>
      <button class='btn ok' id='pbtn'><i data-ic=check></i> J’ai payé</button>
      <button class='btn' style='background:#64748b' id='pchk'><i data-ic=refresh></i> Vérifier mon paiement</button>
      <button class='btn' style='background:#64748b' onclick='location.reload()'><i data-ic=search></i> Autre matricule</button>
    </div>`;
  $('#pbtn').onclick = async () => {
    try {
      const x = await api('api/resultats.php', {
        action: 'payer', matricule: MAT,
        operateur: document.querySelector("input[name='op']:checked").value,
        telephone: $('#ptel').value, reference: $('#pref').value
      });
      toast(x.statut === 'confirme' ? 'Paiement confirmé' : 'Paiement enregistré');
      await consulter();
    } catch (err) { toast(err.message, 'err'); }
  };
  $('#pchk').onclick = consulter;
}

const num = v => (v === null || v === undefined || v === '') ? '' : (+v).toLocaleString('fr-FR', { maximumFractionDigits: 2 });
const boxes = (n, t = '') => Array.from({ length: Math.max(n, t.length) }, (_, i) => `<i class='bx'>${esc(t[i] || '')}</i>`).join('');
const fdate = s => s ? s.slice(0, 10).split('-').reverse().join('/') : '';
const K9 = ['p1', 'p2', 'e1', 's1', 'p3', 'p4', 'e2', 's2', 'tg'];
const FLAG = `<svg viewBox='0 0 90 60' aria-label='Drapeau de la RDC'><rect width='90' height='60' fill='#007fff'/>
  <line x1='-6' y1='66' x2='96' y2='-6' stroke='#f7d618' stroke-width='15'/><line x1='-6' y1='66' x2='96' y2='-6' stroke='#ce1021' stroke-width='10'/>
  <polygon fill='#f7d618' points='15,6 16.88,11.41 22.61,11.53 18.04,14.99 19.7,20.47 15,17.2 10.3,20.47 11.96,14.99 7.39,11.53 13.12,11.41'/></svg>`;

function render(b) {
  const e = b.etudiant, r = b.resume, c = b.colonnes, s = b.ecole, V = r.decision === 'V';
  const BLK = `<td class='blk'></td>`;
  const maxRow = l => {
    const m = l.max, ex = l.a_examen;
    return `<tr class='mx'><td>MAXIMA</td><td>${num(m.p1)}</td><td>${num(m.p2)}</td>${ex ? `<td>${num(m.e1)}</td>` : BLK}<td>${num(m.p1 + m.p2 + m.e1)}</td>` +
      `<td>${num(m.p3)}</td><td>${num(m.p4)}</td>${ex ? `<td>${num(m.e2)}</td>` : BLK}<td>${num(m.p3 + m.p4 + m.e2)}</td><td>${num(l.maximum)}</td></tr>`;
  };
  const courseRow = l => {
    const p = l.points, ex = l.a_examen;
    const s1 = [p.p1, p.p2, p.e1].some(v => v !== null) ? num(l.sem1) : '';
    const s2 = [p.p3, p.p4, p.e2].some(v => v !== null) ? num(l.sem2) : '';
    const tg = (s1 !== '' || s2 !== '') ? num(l.total) : '';
    return `<tr><td>${esc(l.cours)}</td><td>${num(p.p1)}</td><td>${num(p.p2)}</td>${ex ? `<td>${num(p.e1)}</td>` : BLK}<td>${s1}</td>` +
      `<td>${num(p.p3)}</td><td>${num(p.p4)}</td>${ex ? `<td>${num(p.e2)}</td>` : BLK}<td>${s2}</td><td><b>${tg}</b></td></tr>`;
  };
  let body = '', last = null;
  for (const l of b.lignes) {
    const key = l.mp + '|' + (l.a_examen ? 1 : 0);
    if (key !== last) { last = key; body += maxRow(l); }
    body += courseRow(l);
  }
  const sumRow = (label, f) => `<tr class='sm'><td>${label}</td>${K9.map(k => `<td>${f(k)}</td>`).join('')}</tr>`;
  body += sumRow('MAXIMA GENERAUX', k => num(c.maxima[k]));
  body += sumRow('TOTAUX', k => num(c.totaux[k]));
  body += sumRow('POURCENTAGE', k => c.pourcentages[k] === null ? '' : num(c.pourcentages[k]));
  body += sumRow('PLACE / NBRE D’ELEVES', k => c.rangs[k] + '/' + c.effectif);
  const lib = label => `<tr><td>${label}</td><td></td><td></td>${BLK}${BLK}<td></td><td></td>${BLK}${BLK}${BLK}</tr>`;
  body += lib('APPLICATION') + lib('CONDUITE');
  body += `<tr><td>SIGN. DU RESPONSABLE</td><td colspan='4'></td><td colspan='5'></td></tr>`;

  const colg = `<colgroup><col style='width:19%'>${K9.map(() => `<col style='width:9%'>`).join('')}</colgroup>`;
  const thead = `<thead>
    <tr><th rowspan='3'>BRANCHES</th><th colspan='4'>PREMIER SEMESTRE</th><th colspan='4'>DEUXIEME SEMESTRE</th><th rowspan='3'>T.G.</th></tr>
    <tr><th colspan='2'>TRAVAUX JOURNAL</th><th rowspan='2'>EXAM</th><th rowspan='2'>TOT</th><th colspan='2'>TRAVAUX JOURNAL</th><th rowspan='2'>EXAM</th><th rowspan='2'>TOT</th></tr>
    <tr><th>1<sup>ère</sup> P</th><th>2<sup>ème</sup> P</th><th>3<sup>ème</sup> P</th><th>4<sup>ème</sup> P</th></tr></thead>`;

  const nomEleve = [e.nom, e.postnom, e.prenom].filter(Boolean).join(' ').toUpperCase();
  const ne = [e.lieu_naissance, e.date_naissance ? 'le ' + fdate(e.date_naissance) : ''].filter(Boolean).join(' ');
  const an = String(e.annee || '').replace('-', ' - ');
  const panel = `<div class='ep'>
    <div class='ep-h'>EXAMEN D’ETAT</div>
    <table><tr><td class='blk'></td><td>Points Obtenus</td><td><b>MAX</b></td></tr>
      <tr><td><b>M.EC</b></td><td></td><td><b>100</b></td></tr><tr><td>%</td><td></td><td></td></tr></table>
    <div class='ep-b'>
      <p style='margin-top:1.2em'>Pour le contrôle</p><p>Le <span class='u'></span></p><p style='margin-top:1.4em'>Le Chef de Centre</p><p>${boxes(5)}</p>
      <p style='margin-top:1.6em'><b>RESULTAT FINAL</b></p>
      <p class='${V ? '' : 'biffe'}'>Validé (V) (1)<br>Avec <span class='u'>${V ? num(r.pourcentage) : ''}</span> %</p>
      <p class='${V ? 'biffe' : ''}'>Non validé (NV) (1)</p>
      <p>Moyenne : <b>${num(r.moyenne)}</b> / 20</p>
      <p>Le <span class='u'>${fdate(b.date_pub)}</span></p>
      <p style='margin-top:1.4em'>Le Chef<br>d’Etablissement</p><p style='margin-top:1.4em'>Sceau de l’école</p>
    </div></div>`;

  $('#f').classList.add('hidden');
  $('#bul').classList.remove('hidden');
  $('#bul').innerHTML = `<div class='bp-wrap'><div class='bp'>
    <div class='bp-head'>${FLAG}<div>REPUBLIQUE DEMOCRATIQUE DU CONGO<br>MINISTERE DE L’ENSEIGNEMENT PRIMAIRE SECONDAIRE<br>ET TECHNIQUE</div><img src='assets/img/logo.jpeg' alt='Logo de l’école'></div>
    <div class='bp-row'>N° ID ${boxes(24)}</div>
    <div class='bp-row prov'>PROVINCE : <span class='v'>${esc(s.province)}</span></div>
    <div class='bp-info'>
      <div><p>ECOLE : <span class='v'>${esc(s.nom)}</span></p><p>VILLE : <span class='v'>${esc(s.ville)}</span></p><p>COMMUNE / TER (1) : <span class='v'>${esc(s.commune)}</span></p><p>CODE ${boxes(8, s.code || '')}</p></div>
      <div><p>ELEVE : <span class='v'>${esc(nomEleve)}</span></p><p>SEXE : <span class='v'>${esc(e.sexe)}</span></p><p>NE (E) A : <span class='v'>${esc(ne)}</span></p><p>CLASSE : <span class='v'>${esc(e.classe)}</span></p><p>N° PERM ${boxes(11, e.matricule || '')}</p></div>
    </div>
    <div class='bp-title'><span>BULLETIN DE LA ${esc(String(e.classe).toUpperCase())}</span><span>ANNEE SCOLAIRE ${esc(an)}</span></div>
    <div class='bp-main'><table>${colg}${thead}<tbody>${body}</tbody></table><div class='strip'></div>${panel}</div>
    <div class='bp-foot'><div class='fait'>Fait à <span class='v'>${esc(s.ville)}</span>, le <span class='v'>${fdate(b.date_pub)}</span></div>
      <div class='sigs'><span>Signature de l’élève</span><span>Sceau de l’école</span><span>Le Chef d’Etablissement<br>Nom et Signature</span></div>
      <small>(1) Biffer la mention inutile</small></div>
  </div></div>
  <div class='row noprint' style='margin-top:12px'><button class='btn' onclick='window.print()'><i data-ic=printer></i> Imprimer / Enregistrer en PDF</button><button class='btn ghost' style='background:#64748b' onclick='location.reload()'><i data-ic=search></i> Autre matricule</button></div>`;
}
