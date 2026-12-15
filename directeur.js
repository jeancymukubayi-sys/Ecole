const LBL = { brouillon: 'Brouillon', en_attente: 'En attente', a_corriger: 'À corriger', valide: 'Validé', publie: 'Publié' };
const bd = s => `<span class='badge ${s}'>${LBL[s] || s}</span>`;
const G = q => api('api/directeur.php?action=' + q);
const D = (a, d = {}) => api('api/directeur.php', { action: a, ...d });
const tbl = (h, r) => `<table><tr>${h.map(x => `<th>${x}</th>`).join('')}</tr>${r.join('')}</table>`;
const opts = (a, v, t) => a.map(x => `<option value='${x[v]}'>${esc(typeof t === 'function' ? t(x) : x[t])}</option>`).join('');
const fullname = x => esc(x.nom + ' ' + (x.postnom || '') + ' ' + (x.prenom || ''));
let REF = {}, CUR = 'dash', ETU = [], CLS = [], IMSG = '';

const TABS = [['dash', '<i data-ic=chart></i> Tableau de bord'], ['insc', '<i data-ic=clipboard></i> Inscriptions'], ['res', '<i data-ic=check></i> Résultats'], ['exa', '<i data-ic=file-text></i> Examens'], ['etu', '<i data-ic=graduation></i> Étudiants'], ['ens', '<i data-ic=user></i> Enseignants'], ['ref', '<i data-ic=school></i> Classes et cours'], ['pay', '<i data-ic=credit-card></i> Paiements'], ['rap', '<i data-ic=trending></i> Consultations'], ['set', '<i data-ic=settings></i> Paramètres'], ['his', '<i data-ic=clock></i> Historique']];
$('#nav').innerHTML = TABS.map(([k, t]) => `<button data-t='${k}'>${t}</button>`).join('');
$('#nav').onclick = e => { if (e.target.dataset.t) show(e.target.dataset.t); };

function show(k) {
  CUR = k;
  document.querySelectorAll('#nav button').forEach(b => b.classList.toggle('active', b.dataset.t === k));
  document.querySelectorAll('main > section').forEach(s => s.classList.toggle('hidden', s.id !== 't-' + k));
  LOAD[k]().catch(err => toast(err.message, 'err'));
}

async function loadRef() {
  const garde = new Map();
  document.querySelectorAll('select.classe, select.option, select.annee, select.cours').forEach(s => garde.set(s, s.value));
  REF = await G('ref');
  document.querySelectorAll('select.classe').forEach(s => s.innerHTML = opts(REF.classes, 'id', c => c.nom + ' (' + c.opt + ')'));
  document.querySelectorAll('select.option').forEach(s => s.innerHTML = opts(REF.options, 'id', 'nom'));
  document.querySelectorAll('select.annee').forEach(s => s.innerHTML = opts(REF.annees, 'id', 'libelle'));
  document.querySelectorAll('select.cours').forEach(s => s.innerHTML = opts(REF.cours, 'id', 'nom'));
  garde.forEach((v, s) => { if ([...s.options].some(o => o.value === v)) s.value = v; });
  $('#seuil').value = REF.seuil;
  const fe = document.querySelector("form[data-a='ecole_save']");
  if (fe && REF.ecole) for (const k in REF.ecole) if (fe.elements[k]) fe.elements[k].value = REF.ecole[k];
}

const LOAD = {
  async dash() {
    const s = (await G('stats')).data;
    const cards = { 'Étudiants': s.etudiants, 'Enseignants': s.enseignants, 'Classes': s.classes, 'Options': s.options, 'Cours': s.cours, 'En attente': s.en_attente, 'Validés': s.valides, 'Publiés': s.publies, 'Inscriptions à traiter': s.inscriptions, 'Paiements à confirmer': s.paiements_attente };
    $('#stats').innerHTML = Object.entries(cards).map(([k, v]) => `<div class='card stat'>${k}<b>${v}</b></div>`).join('');
    $('#eff').innerHTML = tbl(['Classe', 'Option', 'Effectif'], s.effectifs.map(x => `<tr><td>${esc(x.classe)}</td><td>${esc(x.opt)}</td><td>${x.n}</td></tr>`));
  },
  async insc() {
    const s = (await G('insc_params')).data;
    const f = document.querySelector("form[data-a='insc_param_save']");
    f.elements.debut.value = s.debut || '';
    f.elements.fin.value = s.fin || '';
    f.elements.max.value = s.max;
    const b = $('#istate');
    b.className = 'banner ' + (s.ouverte ? 'open' : 'closed');
    b.innerHTML = (s.ouverte ? '<i data-ic=dot-green></i> Inscriptions ouvertes' : '<i data-ic=dot-red></i> Inscriptions fermées : ' + esc(s.raison)) +
      ' · ' + s.total + ' inscription(s) comptée(s)' + (s.max > 0 ? ' sur ' + s.max : '') + ' · ' + s.attente + ' à traiter';
    const cr = await G('insc_classes');
    $('#icl').innerHTML = tbl(['Classe', 'Option', 'Inscrits / places', 'Début', 'Fin', 'Places', 'État', ''], cr.data.map(x =>
      `<tr><td><b>${esc(x.nom)}</b></td><td>${esc(x.opt)}</td><td>${x.total}${+x.max > 0 ? ' / ' + x.max : ''}</td>` +
      `<td><input type='date' data-f='debut' value='${esc(x.debut)}' style='width:140px'></td><td><input type='date' data-f='fin' value='${esc(x.fin)}' style='width:140px'></td>` +
      `<td><input type='number' min='0' data-f='max' value='${x.max}' style='width:70px'></td>` +
      `<td>${x.ouverte ? '<span class="badge valide">Ouverte</span>' : '<span class="badge a_corriger">Fermée</span><br><small class="note">' + esc(x.raison) + '</small>'}</td>` +
      `<td><button class='btn sm' data-ics='${x.id}'>Enregistrer</button></td></tr>`));
    const r = await G('insc_list&statut=' + $('#ist').value + '&q=' + encodeURIComponent($('#iq').value));
    const ST = { en_attente: 'En attente', admis: 'Admis', rejete: 'Rejeté' };
    const MAIL = { envoye: '<i data-ic=mail></i> envoyé', echec: '<i data-ic=alert></i> échec' };
    $('#il').innerHTML = tbl(['N°', 'Candidat', 'Sexe', 'Option / classe', 'Téléphone', 'Email', 'Statut', 'Matricule', 'Mail', ''], r.data.map(x =>
      `<tr><td>${x.id}</td><td>${fullname(x)}</td><td>${x.sexe}</td><td>${esc(x.opt)} / ${esc(x.classe)}</td><td>${esc(x.telephone)}</td><td>${esc(x.email)}</td><td><span class='badge ${x.statut === 'admis' ? 'valide' : x.statut === 'rejete' ? 'a_corriger' : 'en_attente'}'>${ST[x.statut]}</span></td><td>${esc(x.matricule || '')}</td><td>${MAIL[x.mail] || '—'}</td><td><button class='btn sm' data-io='${x.id}'>Ouvrir</button></td></tr>`));
  },
  async pay() {
    const r = await G('paiements&statut=' + $('#pst').value), p = r.params;
    const f = document.querySelector("form[data-a='paiement_param_save']");
    f.elements.actif.value = p.actif ? '1' : '0';
    f.elements.montant.value = p.montant;
    f.elements.num_orange.value = p.numeros.orange;
    f.elements.num_africell.value = p.numeros.africell;
    f.elements.mode.value = p.mode;
    $('#ptot').textContent = 'Total encaissé (confirmé) : ' + Number(r.total).toLocaleString('fr-FR') + ' ' + p.devise;
    const OP = { orange: 'Orange Money', africell: 'Africell Money' };
    const ST = { en_attente: 'En attente', confirme: 'Confirmé', rejete: 'Rejeté' };
    $('#pl').innerHTML = tbl(['Date', 'Matricule', 'Élève', 'Classe', 'Opérateur', 'Téléphone payeur', 'Référence', 'Montant', 'Statut', ''], r.data.map(x =>
      `<tr><td>${x.created_at}</td><td>${esc(x.matricule)}</td><td>${fullname(x)}</td><td>${esc(x.classe)}</td><td>${OP[x.operateur]}</td><td>${esc(x.telephone_payeur)}</td><td>${esc(x.reference)}</td><td>${x.montant}</td><td><span class='badge ${x.statut === 'confirme' ? 'valide' : x.statut === 'rejete' ? 'a_corriger' : 'en_attente'}'>${ST[x.statut]}</span></td><td>` +
      (x.statut !== 'confirme' ? `<button class='btn sm ok' data-pc='confirmer' data-id='${x.id}'>Confirmer</button> ` : '') +
      (x.statut !== 'rejete' ? `<button class='btn sm err' data-pc='rejeter' data-id='${x.id}'>Rejeter</button>` : '') + `</td></tr>`));
  },
  async rap() {
    if (!$('#rapc').options.length) $('#rapc').innerHTML = `<option value='0'>Toutes les classes</option>` + opts(REF.classes, 'id', c => c.nom + ' (' + c.opt + ')');
    const c = $('#rapc').value, f = $('#rapf').value;
    const r = await G('rapport&classe_id=' + c + '&filtre=' + f), s = r.stats;
    $('#rapx').href = 'api/export.php?type=rapport&classe_id=' + c + '&filtre=' + f;
    const cards = { 'Résultats publiés': s.publies, 'Ont consulté': s.consultes, 'N’ont pas consulté': s.non_consultes };
    if (s.paiement_actif) { cards['Ont payé'] = s.payes; cards['N’ont pas payé'] = s.non_payes; }
    $('#rapstats').innerHTML = Object.entries(cards).map(([k, v]) => `<div class='card stat'>${k}<b>${v}</b></div>`).join('');
    $('#rapl').innerHTML = tbl(['Matricule', 'Élève', 'Classe', 'Paiement', 'Consultation', 'Nb', 'Dernière consultation'], r.data.map(x =>
      `<tr><td>${esc(x.matricule)}</td><td>${fullname(x)}</td><td>${esc(x.classe)}</td><td>${s.paiement_actif ? (x.paye ? '<i data-ic=check></i> Payé' : '<i data-ic=x></i> Non payé') : 'Non requis'}</td><td>${x.consulte ? '<i data-ic=check></i> A consulté' : '⏳ Pas encore'}</td><td>${x.nb}</td><td>${x.derniere || ''}</td></tr>`));
  },
  async set() {
    const m = (await G('mail_params')).data;
    const f = document.querySelector("form[data-a='mail_param_save']");
    ['host', 'port', 'secure', 'user', 'from', 'from_name', 'verify', 'url'].forEach(k => f.elements[k].value = m[k] ?? '');
    f.elements.pass.placeholder = m.pass_set ? '•••••••• (enregistré)' : '';
    const b = $('#mstate');
    b.className = 'banner ' + (m.configured ? 'open' : 'closed');
    b.innerHTML = m.configured ? '<i data-ic=dot-green></i> Serveur d’envoi configuré : ' + esc(m.host) + ' (utilisez « Envoyer le test » pour vérifier)' : '<i data-ic=dot-red></i> Aucun serveur d’envoi configuré : les e-mails ne partent pas. Remplissez le formulaire ci-dessous.';
    const r = await G('emails_log');
    $('#mlog').innerHTML = tbl(['Date', 'Destinataire', 'Sujet', 'Résultat'], r.data.map(x =>
      `<tr><td>${x.created_at}</td><td>${esc(x.destinataire)}</td><td>${esc(x.sujet)}</td><td>${x.statut === 'envoye' ? '<i data-ic=check></i> Envoyé' + (x.erreur ? '<br><small class="note">' + esc(x.erreur) + '</small>' : '') : '<i data-ic=alert></i> Échec<br><small class="note">' + esc(x.erreur || '') + '</small>'}</td></tr>`));
  },
  async res() {
    loadPub().catch(err => toast(err.message, 'err'));
    const r = await G('soumissions&statut=' + $('#fst').value);
    $('#sl').innerHTML = tbl(['Classe', 'Cours', 'Enseignant', 'Statut', 'Transmis le', 'Validé le', 'Actions'], r.data.map(x =>
      `<tr><td>${esc(x.classe)}</td><td>${esc(x.cours)}</td><td>${esc(x.enseignant || '—')}</td><td>${bd(x.statut)}</td><td>${x.transmis_le || ''}</td><td>${x.valide_le || ''}</td><td class='acts'><button class='btn sm' data-v='${x.id}'>Examiner</button> ` +
      (x.statut === 'en_attente' ? `<button class='btn sm ok' data-qv='${x.id}'><i data-ic=check></i> Valider</button> <button class='btn sm err' data-qc='${x.id}'><i data-ic=undo></i> Rejeter</button>` : '') +
      (x.statut === 'valide' ? `<button class='btn sm warn' data-qr='${x.id}'><i data-ic=unlock></i> Rouvrir</button>` : '') + `</td></tr>`));
  },
  async etu() {
    const r = await G('etudiants&q=' + encodeURIComponent($('#q').value));
    ETU = r.data;
    $('#el').innerHTML = tbl(['Matricule', 'Étudiant', 'Sexe', 'Classe', 'Option', ''], ETU.map(x =>
      `<tr><td>${esc(x.matricule)}</td><td>${fullname(x)}</td><td>${x.sexe}</td><td>${esc(x.classe)}</td><td>${esc(x.opt)}</td><td><button class='btn sm' data-ed='${x.id}'><i data-ic=pencil></i> </button> <button class='btn sm err' data-ar='${x.id}'><i data-ic=database></i> </button></td></tr>`));
  },
  async ens() {
    const r = await G('enseignants');
    $('#ensel').innerHTML = opts(r.data, 'id', 'nom_complet');
    $('#enl').innerHTML = tbl(['Nom', 'Utilisateur', 'Téléphone', 'Compte', ''], r.data.map(x =>
      `<tr><td>${esc(x.nom_complet)}</td><td>${esc(x.username)}</td><td>${esc(x.telephone || '')}</td><td>${x.actif == 1 ? 'Actif' : 'Désactivé'}</td><td><button class='btn sm' data-pw='${x.id}' data-nm='${esc(x.nom_complet)}'><i data-ic=key></i> Mot de passe</button> <button class='btn sm warn' data-tg='${x.id}'>${x.actif == 1 ? 'Désactiver' : 'Réactiver'}</button></td></tr>`));
    $('#atl').innerHTML = tbl(['Enseignant', 'Classe', 'Cours', ''], r.attributions.map(x =>
      `<tr><td>${esc(x.enseignant)}</td><td>${esc(x.classe)}</td><td>${esc(x.cours)}</td><td><button class='btn sm err' data-ad='${x.id}'>Retirer</button></td></tr>`));
  },
  async ref() {
    CLS = (await G('classes_admin')).data;
    $('#opl').innerHTML = tbl(['Option', 'Section', ''], REF.options.map(x =>
      `<tr><td>${esc(x.nom)}</td><td>${esc(x.section || '')}</td><td><button class='btn sm' data-eo='${x.id}'><i data-ic=pencil></i> </button> <button class='btn sm err' data-do='${x.id}'><i data-ic=trash></i> </button></td></tr>`));
    $('#cll').innerHTML = tbl(['Classe', 'Option', 'Année', 'Élèves', ''], CLS.map(x =>
      `<tr><td>${esc(x.nom)}</td><td>${esc(x.opt)}</td><td>${esc(x.annee)}</td><td>${x.n}</td><td><button class='btn sm' data-ec='${x.id}'><i data-ic=pencil></i> </button> <button class='btn sm err' data-dc='${x.id}'><i data-ic=trash></i> </button></td></tr>`));
    const r = await G('cc_list&classe_id=' + $('#ccc').value);
    $('#ccl').innerHTML = tbl(['Ordre', 'Cours', 'Max / période', 'Examen', ''], r.data.map(x =>
      `<tr><td>${x.ordre}</td><td>${esc(x.cours)}</td><td>${x.max_periode}</td><td>${x.a_examen == 1 ? 'Oui' : 'Non'}</td><td><button class='btn sm err' data-cd='${x.id}'>Supprimer</button></td></tr>`));
  },
  async his() {
    const r = await G('historique&filtre=' + $('#hf').value);
    $('#hl').innerHTML = tbl(['Date', 'Utilisateur', 'Action', 'Objet', 'Détails'], r.data.map(x =>
      `<tr><td>${x.created_at}</td><td>${esc(x.username || '')}</td><td>${esc(x.action)}</td><td>${esc(x.entite)} ${x.entite_id ?? ''}</td><td>${esc(x.details || '')}</td></tr>`));
  },
};

async function loadPub() {
  const r = await G('publication_etat');
  $('#publ').innerHTML = tbl(['Classe', 'Élèves', 'Cours validés', 'Résultats publiés', 'État', ''], r.data.map(x => {
    const nb = +x.nb_cours, vok = +x.valides + +x.publies, pub = +x.publies, rp = +x.res_publies;
    let etat;
    if (!nb) etat = `<span class='badge'>Aucun cours</span>`;
    else if (pub === nb && rp >= +x.eleves && +x.eleves > 0) etat = `<span class='badge publie'>Publié</span>`;
    else if (vok === nb) etat = `<span class='badge valide'>Prêt à publier</span>`;
    else etat = `<span class='badge en_attente'>En préparation</span>`;
    const bar = nb ? `<div class='bar'><i style='width:${Math.round(vok / nb * 100)}%'></i></div>` : '';
    return `<tr><td><b>${esc(x.nom)}</b><br><small class='note'>${esc(x.opt)}</small></td><td>${x.eleves}</td><td>${vok} / ${nb}${bar}</td><td>${rp} / ${x.eleves}</td><td>${etat}</td><td class='acts'>` +
      `<button class='btn sm' data-pb='det' data-cl='${x.id}'>Détails</button> ` +
      (+x.attente ? `<button class='btn sm warn' data-pb='valtout' data-cl='${x.id}'>Valider les ${x.attente} en attente</button> ` : '') +
      (nb && vok === nb ? `<button class='btn sm ok' data-pb='publier' data-cl='${x.id}'>${(pub || rp) ? 'Republier' : '<i data-ic=megaphone></i> Publier'}</button> ` : '') +
      ((pub || rp) ? `<button class='btn sm err' data-pb='retirer' data-cl='${x.id}'>Retirer</button>` : '') + `</td></tr>`;
  }));
}

async function pubDetail(cl) {
  const r = await G('publication_detail&classe_id=' + cl);
  const R = { aucune: 'Pas encore de saisie', brouillon: 'L’enseignant n’a pas encore transmis', en_attente: 'À examiner et valider par vous', a_corriger: 'Renvoyé à l’enseignant pour correction' };
  $('#pubdetail').innerHTML = `<h3>Détail des cours</h3>` + tbl(['Cours', 'Enseignant(s)', 'Statut'], r.data.map(x =>
    `<tr><td>${esc(x.cours)}</td><td>${x.enseignants ? esc(x.enseignants) : '<span class="note"><i data-ic=alert></i> Aucun enseignant attribué</span>'}</td><td>${x.statut === 'aucune' ? '<span class="badge a_corriger">Aucune saisie</span>' : bd(x.statut)} <small class="note">${R[x.statut] || ''}</small></td></tr>`));
  $('#pubdetail').scrollIntoView({ behavior: 'smooth' });
}

async function idetail(id, scroll = true) {
  const i = (await G('insc_detail&id=' + id)).data;
  const L = [['Dossier n°', i.id], ['Nom', i.nom], ['Post-nom', i.postnom], ['Prénom', i.prenom], ['Sexe', i.sexe], ['Option', i.opt], ['Classe demandée', i.classe],
    ['Nationalité', i.nationalite], ['Province d’origine', i.province_origine], ['Ville natale', i.ville_natale], ['Nom du père', i.nom_pere], ['Nom de la mère', i.nom_mere],
    ['Activité hors scolaire', i.activite_hors_scolaire || '—'], ['Téléphone', i.telephone], ['Email', i.email], ['Reçu le', i.created_at]];
  let act = '';
  if (i.statut === 'en_attente') {
    act = `<div class='row'><label>Matricule (vide = automatique)<input id='imat'></label><label>Motif si rejet (facultatif)<input id='imot'></label>
      <button class='btn ok' data-ic='admettre' data-id='${i.id}'><i data-ic=check></i> Admettre et envoyer le matricule</button>
      <button class='btn err' data-ic='rejeter' data-id='${i.id}'><i data-ic=x></i> Rejeter</button></div>`;
  } else {
    act = `<p><b>Statut :</b> ${i.statut === 'admis' ? 'Admis · matricule ' + esc(i.matricule) : 'Rejeté' + (i.motif_rejet ? ' · ' + esc(i.motif_rejet) : '')}</p>
      <p><b>Dernier e-mail :</b> ${i.mail === 'envoye' ? '<i data-ic=check></i> envoyé le ' + esc(i.mail_date) : i.mail === 'echec' ? '<i data-ic=alert></i> échec (' + esc(i.mail_err || '') + ')' : 'en cours d’envoi, ou jamais envoyé'}</p>
      <div class='row'><button class='btn' data-im='${i.id}'><i data-ic=mail></i> Renvoyer l’email</button> <a class='btn ok' target='_blank' rel='noopener' href='https://wa.me/${i.wa}?text=${encodeURIComponent(i.msg)}'><i data-ic=message></i> Envoyer par WhatsApp</a> <button class='btn' style='background:#64748b' data-cp><i data-ic=clipboard></i> Copier le message</button></div>`;
    IMSG = i.msg;
  }
  $('#idetail').innerHTML = `<h3>Dossier de ${fullname(i)}</h3><table>${L.map(x => `<tr><th style='width:40%'>${x[0]}</th><td>${esc(x[1])}</td></tr>`).join('')}</table><br>` + act;
  if (scroll) $('#idetail').scrollIntoView({ behavior: 'smooth' });
}

async function detail(id) {
  const r = await G('detail&id=' + id), s = r.soumission;
  const mp = +s.max_periode, ex = s.a_examen == 1 ? 2 * mp : 0;
  $('#detail').innerHTML = `<h3>${esc(s.cours)} · ${esc(s.enseignant || '—')} ${bd(s.statut)}</h3><div class='tablewrap'>` +
    tbl(['Matricule', 'Étudiant', 'P1 /' + mp, 'P2 /' + mp, 'Ex S1 /' + ex, 'P3 /' + mp, 'P4 /' + mp, 'Ex S2 /' + ex], r.data.map(x =>
      `<tr><td>${esc(x.matricule)}</td><td>${fullname(x)}</td>${['p1', 'p2', 'e1', 'p3', 'p4', 'e2'].map(k => `<td>${x[k] ?? ''}</td>`).join('')}</tr>`)) +
    `</div><div class='row'><label>Commentaire<input id='com' value='${esc(s.commentaire || '')}'></label>` +
    (s.statut === 'en_attente' ? `<button class='btn ok' data-d='valider' data-id='${id}'><i data-ic=check></i> Valider</button><button class='btn err' data-d='corriger' data-id='${id}'><i data-ic=undo></i> Rejeter / demander une correction</button>` : '') +
    (s.statut === 'valide' ? `<button class='btn warn' data-d='rouvrir' data-id='${id}'><i data-ic=unlock></i> Rouvrir pour correction</button>` : '') +
    `<button class='btn noprint' style='background:#64748b' id='prt'><i data-ic=printer></i> Imprimer le rapport</button></div>`;
  $('#detail').scrollIntoView({ behavior: 'smooth' });
}

// Vide un formulaire, y compris l'identifiant caché (sinon on modifierait l'ancien élément)
function clearForm(f) {
  f.reset();
  f.querySelectorAll('input[type=hidden]').forEach(i => i.value = '');
}

// Formulaires génériques
document.querySelectorAll('form[data-a]').forEach(f => f.onsubmit = async e => {
  e.preventDefault();
  try {
    await D(f.dataset.a, Object.fromEntries(new FormData(f)));
    toast('Enregistré');
    const cl = f.dataset.a === 'cc_save' ? f.elements.classe_id.value : null;
    clearForm(f);
    if (cl) f.elements.classe_id.value = cl;
    await loadRef();
    LOAD[CUR]();
  } catch (err) { toast(err.message, 'err'); }
});

$('#fst').onchange = () => LOAD.res();
$('#mpre').onchange = e => {
  const P = { gmail: ['smtp.gmail.com', 465, 'ssl'], outlook: ['smtp-mail.outlook.com', 587, 'tls'], yahoo: ['smtp.mail.yahoo.com', 465, 'ssl'] };
  const p = P[e.target.value], f = document.querySelector("form[data-a='mail_param_save']");
  if (p) { f.elements.host.value = p[0]; f.elements.port.value = p[1]; f.elements.secure.value = p[2]; }
};
$('#mtestb').onclick = async () => {
  const out = $('#mres');
  out.textContent = 'Envoi en cours…';
  try {
    const r = await D('mail_test', { to: $('#mtest').value });
    out.innerHTML = r.data.email ? '<i data-ic=check></i> E-mail de test envoyé. Vérifiez la boîte de réception (et les spams).' : '<i data-ic=alert></i> Échec : ' + esc(r.data.erreur);
    LOAD.set();
  } catch (err) { out.textContent = err.message; }
};
$('#ist').onchange = () => LOAD.insc();
$('#cball').onclick = async () => {
  if (!confirm('Appliquer ces dates et ce nombre de places à TOUTES les classes ?')) return;
  try {
    await D('insc_classe_save', { all: 1, debut: $('#cbd').value, fin: $('#cbf').value, max: $('#cbm').value || 0 });
    toast('Réglages appliqués à toutes les classes');
    LOAD.insc();
  } catch (err) { toast(err.message, 'err'); }
};
$('#iqb').onclick = () => LOAD.insc();
$('#imtb').onclick = async () => {
  if (!confirm('Renvoyer l’e-mail de décision à tous les candidats traités dont l’envoi a échoué ou n’a pas eu lieu ?')) return;
  try {
    const r = await D('insc_mail_tous');
    toast(r.data.n ? r.data.n + ' e-mail(s) en cours d’envoi…' : 'Aucun e-mail à renvoyer');
    setTimeout(() => LOAD.insc(), 8000);
  } catch (err) { toast(err.message, 'err'); }
};
$('#pst').onchange = () => LOAD.pay();
$('#rapc').onchange = () => LOAD.rap();
$('#rapf').onchange = () => LOAD.rap();
$('#hf').onchange = () => LOAD.his();
$('#hdelb').onclick = async () => {
  const j = $('#hdel').value, lab = $('#hdel').selectedOptions[0].textContent.toLowerCase();
  if (!confirm('Supprimer définitivement : ' + lab + ' ?\n\nL’historique sert de preuve de ce qui a été fait (saisies, validations, publications). Cette action ne peut pas être annulée.')) return;
  try {
    const r = await D('historique_vider', { jours: j });
    toast(r.data.n + ' ligne(s) supprimée(s)');
    LOAD.his();
  } catch (err) { toast(err.message, 'err'); }
};
$('#qb').onclick = () => LOAD.etu();
$('#ccc').onchange = () => LOAD.ref();

// Actions des boutons de tableaux
document.body.addEventListener('click', async e => {
  const t = e.target, d = t.dataset;
  try {
    if (d.ics) {
      const tr = t.closest('tr'), g = f => tr.querySelector('[data-f=' + f + ']').value;
      await D('insc_classe_save', { classe_id: d.ics, debut: g('debut'), fin: g('fin'), max: g('max') || 0 });
      toast('Réglages de la classe enregistrés');
      return LOAD.insc();
    }
    if (d.io) return idetail(d.io);
    if (d.ic) {
      const r = await D('insc_decider', { id: d.id, decision: d.ic, matricule: ($('#imat') || {}).value || '', motif: ($('#imot') || {}).value || '' });
      const x = r.data, cid = d.id;
      toast(d.ic === 'admettre' ? 'Candidat admis · matricule ' + x.matricule + ' · e-mail en cours d’envoi…' : 'Candidat rejeté · e-mail en cours d’envoi…');
      await idetail(cid);
      LOAD.insc();
      setTimeout(async () => { try { await idetail(cid, false); await LOAD.insc(); } catch (e) { /* ignoré */ } }, 7000);
      return;
    }
    if (d.im) { const r = await D('insc_mail', { id: d.im }); toast(r.data.email ? 'Email envoyé' : 'Échec : ' + r.data.erreur, r.data.email ? 'ok' : 'err'); return LOAD.insc(); }
    if (d.pc) { await D('paiement_decider', { id: d.id, decision: d.pc }); toast('Paiement mis à jour'); return LOAD.pay(); }
    if ('new' in d) { clearForm(t.closest('form')); toast('Formulaire vidé : vous pouvez créer un nouvel élément'); return; }
    if (d.qv) {
      if (!confirm('Valider ce cours ? Les cotes seront acceptées.')) return;
      await D('decider', { id: d.qv, decision: 'valider', commentaire: '' });
      toast('Cours validé');
      return LOAD.res();
    }
    if (d.qc || d.qr) {
      const c = prompt(d.qc ? 'Quelle correction faut-il faire ? (obligatoire, l’enseignant le verra)' : 'Pourquoi rouvrir ce cours ? (obligatoire)');
      if (!c) return;
      await D('decider', { id: d.qc || d.qr, decision: d.qc ? 'corriger' : 'rouvrir', commentaire: c });
      toast(d.qc ? 'Cours renvoyé à l’enseignant' : 'Cours rouvert');
      return LOAD.res();
    }
    if (d.v) return detail(d.v);
    if (d.d) {
      await D('decider', { id: d.id, decision: d.d, commentaire: $('#com').value });
      toast('Décision enregistrée');
      await detail(d.id);
      return LOAD.res();
    }
    if (t.id === 'prt') { document.body.classList.add('print-detail'); window.print(); document.body.classList.remove('print-detail'); return; }
    if (d.pb) {
      const cl = d.cl;
      if (d.pb === 'det') return pubDetail(cl);
      if (d.pb === 'publier') {
        if (!confirm('Publier officiellement les résultats de cette classe ?')) return;
        await D('publier', { classe_id: cl });
        toast('Résultats publiés');
        return loadPub();
      }
      if (d.pb === 'retirer') {
        if (!confirm('Retirer la publication ? Les élèves ne verront plus leur bulletin.')) return;
        await D('depublier', { classe_id: cl });
        toast('Publication retirée');
        return loadPub();
      }
      if (d.pb === 'valtout') {
        if (!confirm('Valider tous les cours en attente de cette classe ? Vérifiez-les d’abord avec « Examiner ».')) return;
        const r = await D('valider_attente', { classe_id: cl });
        toast(r.data.n + ' cours validé(s)');
        return LOAD.res();
      }
    }
    if (d.pw) {
      const pw = prompt('Nouveau mot de passe pour ' + d.nm + ' (8 caractères minimum) :');
      if (pw) { await D('enseignant_password', { id: d.pw, password: pw }); toast('Mot de passe modifié'); }
      return;
    }
    if ('cp' in d) { await navigator.clipboard.writeText(IMSG); toast('Message copié'); return; }
    if (d.ed) {
      const x = ETU.find(y => y.id == d.ed), f = $('#fe');
      for (const k in x) if (f.elements[k]) f.elements[k].value = x[k] ?? '';
      f.scrollIntoView({ behavior: 'smooth' });
    }
    if (d.eo || d.ec) {
      const x = d.eo ? REF.options.find(y => y.id == d.eo) : CLS.find(y => y.id == d.ec);
      const f = t.closest('section').querySelector(d.eo ? "form[data-a='option_save']" : "form[data-a='classe_save']");
      for (const k in x) if (f.elements[k]) f.elements[k].value = x[k] ?? '';
      f.scrollIntoView({ behavior: 'smooth' });
      toast('Modifiez puis cliquez sur Enregistrer');
    }
    if (d.do && confirm('Supprimer cette option ?')) { await D('option_delete', { id: d.do }); toast('Option supprimée'); await loadRef(); LOAD.ref(); }
    if (d.dc && confirm('Supprimer cette classe, ses cours et ses attributions ?')) { await D('classe_delete', { id: d.dc }); toast('Classe supprimée'); await loadRef(); LOAD.ref(); }
    if (d.ar && confirm('Archiver cet étudiant ?')) { await D('etudiant_archive', { id: d.ar }); toast('Étudiant archivé'); LOAD.etu(); }
    if (d.tg) { await D('enseignant_toggle', { id: d.tg }); LOAD.ens(); }
    if (d.ad) { await D('attribution_delete', { id: d.ad }); LOAD.ens(); }
    if (d.cd && confirm('Supprimer ce cours de la classe ?')) { await D('cc_delete', { id: d.cd }); LOAD.ref(); }
  } catch (err) { toast(err.message, 'err'); }
});

initAuth('directeur', 'Espace Directeur', async () => { await loadRef(); show('dash'); });


// ================== Module Examens (Directeur) ==================
const XG = q => api('api/exam_dir.php?action=' + q);
const XD = (a, d = {}) => api('api/exam_dir.php', { action: a, ...d });
const EXST = { brouillon: 'Brouillon', publie: 'Publié', transmis: 'Transmis', accepte: 'Accepté', a_corriger: 'Retourné', valide: 'Validé', resultats_publies: 'Résultats publiés' };
const exfull = x => esc([x.nom, x.postnom, x.prenom].filter(Boolean).join(' '));
let EXCUR = 0;

LOAD.exa = async () => {
  await loadRef();
  const s = (await XG('stats')).data;
  const cards = { 'Examens organisés': s.total, 'En attente (à venir / en cours)': s.en_attente, 'Terminés': s.termines, 'Copies corrigées': s.copies_corrigees, 'Copies en attente de correction IA': s.copies_en_attente_ia, 'Corrections en attente de validation': s.attente_validation, 'Étudiants absents': s.absents };
  $('#exst').innerHTML = Object.entries(cards).map(([k, v]) => `<div class='card stat'>${k}<b>${v}</b></div>`).join('');
  $('#exrc').innerHTML = tbl(['Classe', 'Copies', 'Réussites', 'Taux'], s.reussite_par_classe.map(x => `<tr><td>${esc(x.classe)}</td><td>${x.copies}</td><td>${x.reussis}</td><td>${Math.round(100 * x.reussis / x.copies)} %</td></tr>`));
  $('#exmc').innerHTML = tbl(['Cours', 'Copies', 'Moyenne /20'], s.moyenne_par_cours.map(x => `<tr><td>${esc(x.cours)}</td><td>${x.copies}</td><td>${x.moyenne}</td></tr>`));
  await exListe();
  IAP = (await XG('ia_params')).data;
  const f = $('#exia');
  f.elements.fournisseur.innerHTML = IAP.fournisseurs.map(x => `<option value='${x.id}'>${esc(x.nom)}</option>`).join('');
  f.elements.fournisseur.value = IAP.fournisseur;
  f.elements.actif.value = IAP.actif ? '1' : '0';
  iaFournisseurChange();
  $('#exiast').innerHTML = IAP.disponible ? '<i data-ic=check></i> IA prête à corriger (' + esc(IAP.modele) + ').' : (IAP.cle_definie ? '<i data-ic=alert></i> IA désactivée.' : '<i data-ic=alert></i> Aucune clé API : seules les questions à correction automatique (QCM, réponses courtes exactes) seront notées.');
};
async function exListe() {
  const r = (await XG('liste&statut=' + encodeURIComponent($('#exf').value))).data;
  $('#exl').innerHTML = tbl(['Examen', 'Enseignant', 'Classe · cours', 'Évaluation', 'Copies', 'Moyenne', 'Statut', ''], r.map(x =>
    `<tr><td><b>${esc(x.titre)}</b></td><td>${esc(x.enseignant)}</td><td>${esc(x.classe)} · ${esc(x.cours)}</td><td>${x.type_evaluation.toUpperCase()}</td><td>${x.copies}</td><td>${x.moyenne ?? ''}${x.moyenne !== null ? ' / ' + x.total : ''}</td>` +
    `<td><span class='badge ${x.statut === 'valide' || x.statut === 'resultats_publies' ? 'valide' : x.statut === 'a_corriger' ? 'a_corriger' : 'en_attente'}'>${EXST[x.statut]}</span></td><td><button class='btn sm' data-exv='${x.id}'><i data-ic=search></i> Examiner</button></td></tr>`));
}
async function exDetail(id) {
  EXCUR = id;
  const r = (await XG('detail&id=' + id)).data, e = r.examen, st = e.statut;
  const ok = st === 'transmis' || st === 'accepte';
  $('#exc').classList.add('hidden');
  $('#exd').classList.remove('hidden');
  $('#exd').innerHTML = `<h3>${esc(e.titre)} · ${esc(e.classe)} · ${esc(e.cours)}</h3>
    <p class='note'>Enseignant : <b>${esc(e.enseignant)}</b> · Évaluation ${e.type_evaluation.toUpperCase()} · Total ${r.total} pts · Transmis le ${esc(e.transmis_le || '—')} · Statut : <b>${EXST[st]}</b>${e.commentaire_directeur ? ' · Remarque : ' + esc(e.commentaire_directeur) : ''}</p>
    ${tbl(['Matricule', 'Étudiant', 'Note IA', 'Note validée par l’enseignant', 'Bulletin', ''], r.copies.map(c => `<tr><td>${esc(c.matricule)}</td><td>${exfull(c)}</td><td>${c.note_ia ?? ''}</td><td><b>${c.note_finale ?? ''}</b>${c.note_finale !== null ? ' / ' + r.total : ''}</td><td>${+c.transfere === 1 ? '<i data-ic=check></i> transféré' : +c.transfere === 2 ? '<i data-ic=alert></i> conflit' : ''}</td><td><button class='btn sm' data-exc='${c.id}'>Voir</button></td></tr>`))}
    ${r.absents.length ? `<p class='note'>Absents (${r.absents.length}) : ${r.absents.map(a => esc(a.matricule + ' ' + a.nom)).join(' · ')}</p>` : ''}
    <div class='row' style='margin-top:10px'>
      ${ok && st === 'transmis' ? `<button class='btn' data-exd='accepter'><i data-ic=thumbs-up></i> Accepter</button>` : ''}
      ${ok ? `<button class='btn ok' data-exd='valider'><i data-ic=check></i> Valider définitivement (+ transfert dans les bulletins)</button><button class='btn warn' data-exd='retourner'><i data-ic=undo></i> Retourner à l’enseignant</button>` : ''}
      ${st === 'valide' ? `<button class='btn ok' data-exd='publier'><i data-ic=megaphone></i> Publier les résultats</button>` : ''}
      ${st === 'resultats_publies' ? `<button class='btn warn' data-exd='depublier'>Retirer la publication</button>` : ''}
    </div>
    <h4>Historique</h4>${tbl(['Date', 'Utilisateur', 'Action', 'Détails'], r.historique.map(h => `<tr><td>${esc(h.created_at)}</td><td>${esc(h.username || 'étudiant/système')}</td><td>${esc(h.action)}</td><td>${esc(h.details || '')}</td></tr>`))}`;
  $('#exd').scrollIntoView({ behavior: 'smooth' });
}
async function exCopie(id) {
  const r = (await XG('copie&id=' + id)).data;
  $('#exc').classList.remove('hidden');
  $('#exc').innerHTML = `<h3>${exfull(r.etudiant)} · ${esc(r.etudiant.matricule)} — ${r.copie.note_finale ?? '—'} / ${r.total}</h3>` + r.lignes.map((l, i) =>
    `<div class='q'><b>Q${i + 1}.</b> ${esc(l.enonce)} <span class='note'>(/${l.points})</span>` +
    (l.type === 'qcm' ? l.options.map((o, k) => `<div>${l.choisies.includes(k) ? '<i data-ic=check-square></i> ' : '<i data-ic=square></i> '} ${esc(o)}</div>`).join('') : `<div class='rep'>${l.reponse ? esc(l.reponse).replaceAll('\n', '<br>') : '<i>Pas de réponse</i>'}</div>`) +
    `<div class='note'>IA : ${l.points_ia ?? '—'} → Final : <b>${l.points_final ?? '—'}</b>${l.commentaire_enseignant ? ' · ' + esc(l.commentaire_enseignant) : ''}</div></div>`).join('');
  $('#exc').scrollIntoView({ behavior: 'smooth' });
}
$('#exf').onchange = () => exListe().catch(e => toast(e.message, 'err'));
let IAP = null;
function iaFournisseurChange() {
  const f = $('#exia'), p = IAP.fournisseurs.find(x => x.id === f.elements.fournisseur.value);
  f.elements.modele.value = p.modele;
  f.elements.modele.placeholder = p.modele_defaut;
  f.elements.cle.value = '';
  f.elements.cle.placeholder = p.cle_definie ? 'Clé enregistrée (…' + p.cle_fin + ') : laisser vide pour la conserver' : 'Collez votre clé API ici';
  $('#exialien').innerHTML = `Obtenir une clé : <a href='${esc(p.lien)}' target='_blank' rel='noopener'>${esc(p.lien)}</a>`;
  $('#eximod').innerHTML = '';
}
$('#exia').elements.fournisseur.onchange = iaFournisseurChange;
$('#exia').onsubmit = async e => {
  e.preventDefault();
  try { await XD('ia_param_save', Object.fromEntries(new FormData(e.target))); toast('Réglages IA enregistrés'); await LOAD.exa(); } catch (err) { toast(err.message, 'err'); }
};
$('#exiat').onclick = async () => {
  try { const fe = $('#exia').elements, r = (await XD('ia_test', { fournisseur: fe.fournisseur.value, cle: fe.cle.value, modele: fe.modele.value })).data; toast(r.ok ? 'Connexion IA réussie (' + r.modele + ')' : 'Échec : ' + r.erreur, r.ok ? 'ok' : 'err'); } catch (e) { toast(e.message, 'err'); }
};
$('#exilist').onclick = async () => {
  const f = $('#exia').elements;
  try {
    const r = (await XD('ia_modeles', { fournisseur: f.fournisseur.value, cle: f.cle.value })).data.modeles;
    $('#eximod').innerHTML = r.length ? 'Modèles disponibles (cliquez pour choisir) : ' + r.map(m => `<button type='button' class='btn sm ghost-d' data-m='${esc(m)}'>${esc(m)}</button>`).join(' ') : 'Aucun modèle trouvé.';
  } catch (e) { toast(e.message, 'err'); }
};
$('#eximod').onclick = e => { const b = e.target.closest('button[data-m]'); if (b) $('#exia').elements.modele.value = b.dataset.m; };
$('#excodes').onclick = async () => {
  const tous = $('#extous').checked;
  if (tous && !confirm('Les anciens codes de cette classe ne fonctionneront plus. Continuer ?')) return;
  try {
    const r = (await XD('codes_classe', { classe_id: $('#excl').value, tous })).data;
    $('#excodel').innerHTML = r.length ? `<p class='note'><i data-ic=alert></i> Ces codes ne seront plus affichés : imprimez ou notez-les maintenant.</p><button class='btn sm noprint' onclick='window.print()'><i data-ic=printer></i> Imprimer</button>` + tbl(['Matricule', 'Étudiant', 'Code'], r.map(x => `<tr><td>${esc(x.matricule)}</td><td>${esc(x.nom)}</td><td><b style='font-family:monospace;font-size:1.2em'>${esc(x.code)}</b></td></tr>`)) : `<p class='note'>Tous les étudiants de cette classe ont déjà un code.</p>`;
  } catch (e) { toast(e.message, 'err'); }
};
document.body.addEventListener('click', async e => {
  const d = e.target.dataset;
  try {
    if (d.exv) return exDetail(+d.exv);
    if (d.exc) return exCopie(+d.exc);
    if (d.exd) {
      let com = '';
      if (d.exd === 'retourner') { com = prompt('Motif du retour (obligatoire) :') || ''; if (!com.trim()) return; }
      if (d.exd === 'valider' && !confirm('Valider définitivement ? Les notes seront transférées dans les bulletins (aucune cote existante n’est écrasée).')) return;
      if (d.exd === 'publier' && !confirm('Publier les résultats ? Les étudiants pourront les consulter et seront notifiés.')) return;
      if (d.exd === 'depublier' && !confirm('Retirer la publication ? Les étudiants ne verront plus leurs résultats.')) return;
      const act = ['publier', 'depublier'].includes(d.exd) ? d.exd : 'decider';
      const r = await XD(act, { id: EXCUR, decision: d.exd, commentaire: com });
      if (d.exd === 'valider') {
        const x = r.data;
        toast('Validé · ' + x.transferees + ' note(s) transférée(s) dans la colonne ' + x.colonne.toUpperCase());
        if (x.conflits.length) alert('Cotes déjà saisies, NON écrasées :\n\n' + x.conflits.join('\n'));
      } else toast('Opération effectuée');
      await exDetail(EXCUR); await exListe();
    }
  } catch (err) { toast(err.message, 'err'); }
});
