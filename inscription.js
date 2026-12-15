let INFO = null;

(async () => {
  try {
    INFO = await api('api/inscription.php?action=info');
    const e = INFO.etat;
    if (e.ouverte) {
      const t = '<i data-ic=dot-green></i> Les inscriptions sont ouvertes. Choisissez votre option puis votre classe : les places restantes sont indiquées.';
      $('#etat').innerHTML = `<div class='banner open'>${esc(t)}</div>`;
      $('#fi').classList.remove('hidden');
      $('#fo').innerHTML = `<option value=''>— Choisir —</option>` + INFO.options.map(o => `<option value='${o.id}'>${esc(o.nom)}</option>`).join('');
      fillClasses();
    } else {
      $('#etat').innerHTML = `<div class='banner closed'><i data-ic=dot-red></i> Inscriptions fermées. ${esc(e.raison)}</div>`;
    }
  } catch (err) { $('#etat').textContent = err.message; }
})();

function fillClasses() {
  const o = $('#fo').value;
  const list = INFO.classes.filter(c => String(c.option_id) === o);
  $('#fc').innerHTML = `<option value=''>— Choisir —</option>` + list.map(c => `<option value='${c.id}' ${c.ouverte ? '' : 'disabled'}>${esc(c.nom)}${c.ouverte ? (c.restantes !== null ? ' — ' + c.restantes + ' place(s)' : '') : ' — fermée (' + esc(c.raison) + ')'}</option>`).join('');
}
$('#fo').onchange = fillClasses;

$('#fi').onsubmit = async e => {
  e.preventDefault();
  try {
    const r = await api('api/inscription.php', { action: 'soumettre', ...Object.fromEntries(new FormData(e.target)) });
    $('#fi').classList.add('hidden');
    $('#etat').classList.add('hidden');
    $('#ok').classList.remove('hidden');
    $('#ok').innerHTML = `<h2><i data-ic=check></i> Inscription envoyée</h2>
      <p>Votre dossier porte le numéro <b>${r.data.id}</b>. La Direction va l’examiner.</p>
      <p>Vous recevrez un email pour savoir si vous êtes <b>admis(e)</b> (avec votre <b>numéro matricule</b>) ou <b>rejeté(e)</b>. Pensez à regarder aussi vos courriers indésirables (spam).</p>`;
    window.scrollTo(0, 0);
  } catch (err) { toast(err.message, 'err'); }
};
