<?php
declare(strict_types=1);
// ============================================================================
// Migration AUTOMATIQUE de la base de données.
// Appelée par db() (config/db.php) : crée la base, les tables, les colonnes, les verrous (triggers)
// et les réglages par défaut qui manquent. Idempotente : peut être exécutée autant de fois que nécessaire.
// => Plus aucun fichier .sql à importer à la main (les fichiers du dossier sql/ restent pour référence).
// Pour une prochaine évolution : ajouter les changements dans migrate_run() et augmenter SCHEMA_VERSION.
// ============================================================================
const SCHEMA_VERSION = 8;

function migrate_tables(): array {
    return [
        'annees_scolaires' => <<<'SQL'
CREATE TABLE IF NOT EXISTS annees_scolaires (
  id INT AUTO_INCREMENT PRIMARY KEY,
  libelle VARCHAR(20) NOT NULL UNIQUE,
  courante TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'utilisateurs' => <<<'SQL'
CREATE TABLE IF NOT EXISTS utilisateurs (
  id INT AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  nom_complet VARCHAR(120) NOT NULL,
  role ENUM('directeur','enseignant') NOT NULL,
  sexe ENUM('M','F') NULL,
  telephone VARCHAR(30) NULL,
  adresse VARCHAR(255) NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'options' => <<<'SQL'
CREATE TABLE IF NOT EXISTS options (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(100) NOT NULL UNIQUE,
  section VARCHAR(100) NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'classes' => <<<'SQL'
CREATE TABLE IF NOT EXISTS classes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(100) NOT NULL,
  option_id INT NOT NULL,
  annee_id INT NOT NULL,
  archive TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE (nom, option_id, annee_id),
  FOREIGN KEY (option_id) REFERENCES options(id),
  FOREIGN KEY (annee_id) REFERENCES annees_scolaires(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'cours' => <<<'SQL'
CREATE TABLE IF NOT EXISTS cours (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(120) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'classe_cours' => <<<'SQL'
CREATE TABLE IF NOT EXISTS classe_cours (
  id INT AUTO_INCREMENT PRIMARY KEY,
  classe_id INT NOT NULL,
  cours_id INT NOT NULL,
  max_periode DECIMAL(6,2) NOT NULL,
  a_examen TINYINT(1) NOT NULL DEFAULT 1,
  ordre INT NOT NULL DEFAULT 0,
  UNIQUE (classe_id, cours_id),
  FOREIGN KEY (classe_id) REFERENCES classes(id),
  FOREIGN KEY (cours_id) REFERENCES cours(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'attributions' => <<<'SQL'
CREATE TABLE IF NOT EXISTS attributions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  enseignant_id INT NOT NULL,
  classe_id INT NOT NULL,
  cours_id INT NOT NULL,
  UNIQUE (enseignant_id, classe_id, cours_id),
  FOREIGN KEY (enseignant_id) REFERENCES utilisateurs(id),
  FOREIGN KEY (classe_id) REFERENCES classes(id),
  FOREIGN KEY (cours_id) REFERENCES cours(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'etudiants' => <<<'SQL'
CREATE TABLE IF NOT EXISTS etudiants (
  id INT AUTO_INCREMENT PRIMARY KEY,
  matricule VARCHAR(30) NOT NULL UNIQUE,
  nom VARCHAR(80) NOT NULL,
  postnom VARCHAR(80) NULL,
  prenom VARCHAR(80) NULL,
  sexe ENUM('M','F') NOT NULL,
  date_naissance DATE NULL,
  lieu_naissance VARCHAR(100) NULL,
  adresse VARCHAR(255) NULL,
  telephone VARCHAR(30) NULL,
  classe_id INT NOT NULL,
  archive TINYINT(1) NOT NULL DEFAULT 0,
  password_hash VARCHAR(255) NULL,
  mdp_a_changer TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (classe_id) REFERENCES classes(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'cotes' => <<<'SQL'
CREATE TABLE IF NOT EXISTS cotes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  etudiant_id INT NOT NULL,
  classe_cours_id INT NOT NULL,
  p1 DECIMAL(6,2) NULL, p2 DECIMAL(6,2) NULL, e1 DECIMAL(6,2) NULL,
  p3 DECIMAL(6,2) NULL, p4 DECIMAL(6,2) NULL, e2 DECIMAL(6,2) NULL,
  saisi_par INT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE (etudiant_id, classe_cours_id),
  FOREIGN KEY (etudiant_id) REFERENCES etudiants(id),
  FOREIGN KEY (classe_cours_id) REFERENCES classe_cours(id),
  CHECK (p1 IS NULL OR p1>=0), CHECK (p2 IS NULL OR p2>=0), CHECK (e1 IS NULL OR e1>=0),
  CHECK (p3 IS NULL OR p3>=0), CHECK (p4 IS NULL OR p4>=0), CHECK (e2 IS NULL OR e2>=0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'soumissions' => <<<'SQL'
CREATE TABLE IF NOT EXISTS soumissions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  classe_cours_id INT NOT NULL UNIQUE,
  enseignant_id INT NULL,
  statut ENUM('brouillon','en_attente','a_corriger','valide','publie') NOT NULL DEFAULT 'brouillon',
  commentaire TEXT NULL,
  transmis_le DATETIME NULL,
  valide_le DATETIME NULL,
  publie_le DATETIME NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (classe_cours_id) REFERENCES classe_cours(id),
  FOREIGN KEY (enseignant_id) REFERENCES utilisateurs(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'resultats' => <<<'SQL'
CREATE TABLE IF NOT EXISTS resultats (
  id INT AUTO_INCREMENT PRIMARY KEY,
  etudiant_id INT NOT NULL UNIQUE,
  total DECIMAL(8,2) NOT NULL,
  maximum DECIMAL(8,2) NOT NULL,
  moyenne DECIMAL(5,2) NOT NULL,
  pourcentage DECIMAL(5,2) NOT NULL,
  decision ENUM('V','NV') NOT NULL,
  publie TINYINT(1) NOT NULL DEFAULT 0,
  date_publication DATETIME NULL,
  FOREIGN KEY (etudiant_id) REFERENCES etudiants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'parametres' => <<<'SQL'
CREATE TABLE IF NOT EXISTS parametres (
  cle VARCHAR(50) PRIMARY KEY,
  valeur VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'historique' => <<<'SQL'
CREATE TABLE IF NOT EXISTS historique (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  utilisateur_id INT NULL,
  action VARCHAR(50) NOT NULL,
  entite VARCHAR(50) NOT NULL,
  entite_id INT NULL,
  details TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'inscriptions' => <<<'SQL'
CREATE TABLE IF NOT EXISTS inscriptions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(80) NOT NULL,
  postnom VARCHAR(80) NOT NULL,
  prenom VARCHAR(80) NOT NULL,
  sexe ENUM('M','F') NOT NULL,
  option_id INT NOT NULL,
  classe_id INT NOT NULL,
  nationalite VARCHAR(80) NOT NULL,
  province_origine VARCHAR(80) NOT NULL,
  ville_natale VARCHAR(80) NOT NULL,
  nom_pere VARCHAR(150) NOT NULL,
  nom_mere VARCHAR(150) NOT NULL,
  activite_hors_scolaire VARCHAR(200) NULL,
  telephone VARCHAR(30) NOT NULL,
  email VARCHAR(150) NOT NULL,
  statut ENUM('en_attente','admis','rejete') NOT NULL DEFAULT 'en_attente',
  matricule VARCHAR(30) NULL,
  motif_rejet VARCHAR(255) NULL,
  etudiant_id INT NULL,
  decide_le DATETIME NULL,
  decide_par INT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (option_id) REFERENCES options(id),
  FOREIGN KEY (classe_id) REFERENCES classes(id),
  FOREIGN KEY (etudiant_id) REFERENCES etudiants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'paiements' => <<<'SQL'
CREATE TABLE IF NOT EXISTS paiements (
  id INT AUTO_INCREMENT PRIMARY KEY,
  etudiant_id INT NOT NULL,
  operateur ENUM('orange','africell') NOT NULL,
  telephone_payeur VARCHAR(20) NOT NULL,
  reference VARCHAR(40) NOT NULL,
  montant INT NOT NULL,
  statut ENUM('en_attente','confirme','rejete') NOT NULL DEFAULT 'en_attente',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  confirme_le DATETIME NULL,
  confirme_par INT NULL,
  UNIQUE (operateur, reference),
  FOREIGN KEY (etudiant_id) REFERENCES etudiants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'consultations' => <<<'SQL'
CREATE TABLE IF NOT EXISTS consultations (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  etudiant_id INT NOT NULL,
  consulte_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (etudiant_id) REFERENCES etudiants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'emails' => <<<'SQL'
CREATE TABLE IF NOT EXISTS emails (
  id INT AUTO_INCREMENT PRIMARY KEY,
  destinataire VARCHAR(150) NOT NULL,
  sujet VARCHAR(200) NOT NULL,
  statut ENUM('envoye','echec') NOT NULL,
  erreur VARCHAR(255) NULL,
  inscription_id INT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'tentatives_connexion' => <<<'SQL'
CREATE TABLE IF NOT EXISTS tentatives_connexion (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  cle VARCHAR(150) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (cle, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'examens' => <<<'SQL'
CREATE TABLE IF NOT EXISTS examens (
  id INT AUTO_INCREMENT PRIMARY KEY,
  titre VARCHAR(150) NOT NULL,
  classe_cours_id INT NOT NULL,
  enseignant_id INT NOT NULL,
  type_evaluation ENUM('p1','p2','e1','p3','p4','e2') NOT NULL,
  duree_minutes INT NOT NULL,
  date_debut DATETIME NOT NULL,
  consignes TEXT NULL,
  statut ENUM('brouillon','publie','transmis','accepte','a_corriger','valide','resultats_publies') NOT NULL DEFAULT 'brouillon',
  commentaire_directeur TEXT NULL,
  transmis_le DATETIME NULL,
  valide_le DATETIME NULL,
  publie_le DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (classe_cours_id) REFERENCES classe_cours(id),
  FOREIGN KEY (enseignant_id) REFERENCES utilisateurs(id),
  INDEX (statut),
  INDEX (date_debut),
  CHECK (duree_minutes > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'examen_questions' => <<<'SQL'
CREATE TABLE IF NOT EXISTS examen_questions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  examen_id INT NOT NULL,
  ordre INT NOT NULL DEFAULT 0,
  type ENUM('qcm','courte','developpement','pratique') NOT NULL,
  enonce TEXT NOT NULL,
  points DECIMAL(6,2) NOT NULL,
  options TEXT NULL,
  bonne_reponse TEXT NULL,
  criteres TEXT NULL,
  FOREIGN KEY (examen_id) REFERENCES examens(id),
  CHECK (points > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'examen_copies' => <<<'SQL'
CREATE TABLE IF NOT EXISTS examen_copies (
  id INT AUTO_INCREMENT PRIMARY KEY,
  examen_id INT NOT NULL,
  etudiant_id INT NOT NULL,
  statut ENUM('en_cours','soumise','verifiee') NOT NULL DEFAULT 'en_cours',
  etat_ia ENUM('attente','en_cours','ok','erreur') NOT NULL DEFAULT 'attente',
  ia_maj DATETIME NULL,
  debut_le DATETIME NOT NULL,
  soumis_le DATETIME NULL,
  auto_soumise TINYINT(1) NOT NULL DEFAULT 0,
  note_ia DECIMAL(7,2) NULL,
  note_finale DECIMAL(7,2) NULL,
  nb_a_verifier INT NOT NULL DEFAULT 0,
  rapport_ia TEXT NULL,
  erreur_ia VARCHAR(255) NULL,
  observation_enseignant TEXT NULL,
  verifie_le DATETIME NULL,
  transfere TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE (examen_id, etudiant_id),
  FOREIGN KEY (examen_id) REFERENCES examens(id),
  FOREIGN KEY (etudiant_id) REFERENCES etudiants(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'examen_reponses' => <<<'SQL'
CREATE TABLE IF NOT EXISTS examen_reponses (
  id INT AUTO_INCREMENT PRIMARY KEY,
  copie_id INT NOT NULL,
  question_id INT NOT NULL,
  reponse TEXT NULL,
  points_ia DECIMAL(6,2) NULL,
  justification_ia TEXT NULL,
  ambigu TINYINT(1) NOT NULL DEFAULT 0,
  points_final DECIMAL(6,2) NULL,
  commentaire_enseignant VARCHAR(500) NULL,
  UNIQUE (copie_id, question_id),
  FOREIGN KEY (copie_id) REFERENCES examen_copies(id),
  FOREIGN KEY (question_id) REFERENCES examen_questions(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'banque_questions' => <<<'SQL'
CREATE TABLE IF NOT EXISTS banque_questions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  enseignant_id INT NOT NULL,
  cours_id INT NOT NULL,
  type ENUM('qcm','courte','developpement','pratique') NOT NULL,
  enonce TEXT NOT NULL,
  points DECIMAL(6,2) NOT NULL,
  options TEXT NULL,
  bonne_reponse TEXT NULL,
  criteres TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (enseignant_id) REFERENCES utilisateurs(id),
  FOREIGN KEY (cours_id) REFERENCES cours(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
        'notifications' => <<<'SQL'
CREATE TABLE IF NOT EXISTS notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  etudiant_id INT NOT NULL,
  titre VARCHAR(150) NOT NULL,
  message VARCHAR(500) NOT NULL,
  lu TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (etudiant_id) REFERENCES etudiants(id),
  INDEX (etudiant_id, lu)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
SQL,
    ];
}

function migrate_triggers(): array {
    return [
        'trg_soum_bu' => <<<'SQL'
CREATE TRIGGER trg_soum_bu BEFORE UPDATE ON soumissions FOR EACH ROW
BEGIN
  IF NEW.statut <> OLD.statut
     AND (NEW.statut IN ('valide','publie') OR OLD.statut IN ('valide','publie'))
     AND IFNULL(@app_role,'') <> 'directeur' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Seul le Directeur peut valider, publier ou rouvrir';
  END IF;
END
SQL,
        'trg_cotes_bi' => <<<'SQL'
CREATE TRIGGER trg_cotes_bi BEFORE INSERT ON cotes FOR EACH ROW
BEGIN
  IF IFNULL(@exam_transfer,0) <> 1 AND (SELECT COUNT(*) FROM soumissions WHERE classe_cours_id = NEW.classe_cours_id
      AND statut IN ('en_attente','valide','publie')) > 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cotes verrouillees';
  END IF;
END
SQL,
        'trg_cotes_bu' => <<<'SQL'
CREATE TRIGGER trg_cotes_bu BEFORE UPDATE ON cotes FOR EACH ROW
BEGIN
  IF IFNULL(@exam_transfer,0) <> 1 AND (SELECT COUNT(*) FROM soumissions WHERE classe_cours_id = NEW.classe_cours_id
      AND statut IN ('en_attente','valide','publie')) > 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cotes verrouillees';
  END IF;
END
SQL,
        'trg_res_bi' => <<<'SQL'
CREATE TRIGGER trg_res_bi BEFORE INSERT ON resultats FOR EACH ROW
BEGIN
  IF IFNULL(@app_role,'') <> 'directeur' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Publication reservee au Directeur';
  END IF;
END
SQL,
        'trg_res_bu' => <<<'SQL'
CREATE TRIGGER trg_res_bu BEFORE UPDATE ON resultats FOR EACH ROW
BEGIN
  IF IFNULL(@app_role,'') <> 'directeur' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Publication reservee au Directeur';
  END IF;
END
SQL,
        'trg_exam_bu' => <<<'SQL'
CREATE TRIGGER trg_exam_bu BEFORE UPDATE ON examens FOR EACH ROW
BEGIN
  IF NEW.statut <> OLD.statut
     AND (NEW.statut IN ('accepte','a_corriger','valide','resultats_publies') OR OLD.statut IN ('valide','resultats_publies'))
     AND IFNULL(@app_role,'') <> 'directeur' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Seul le Directeur peut accepter, valider ou publier un examen';
  END IF;
  IF NEW.statut = OLD.statut AND OLD.statut NOT IN ('brouillon')
     AND (NEW.duree_minutes <> OLD.duree_minutes OR NEW.date_debut <> OLD.date_debut
          OR NEW.type_evaluation <> OLD.type_evaluation OR NEW.classe_cours_id <> OLD.classe_cours_id)
     AND IFNULL(@app_role,'') <> 'directeur' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Examen publie : parametres verrouilles';
  END IF;
END
SQL,
        'trg_q_bi' => <<<'SQL'
CREATE TRIGGER trg_q_bi BEFORE INSERT ON examen_questions FOR EACH ROW
BEGIN
  IF (SELECT statut FROM examens WHERE id = NEW.examen_id) <> 'brouillon' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Examen publie : questions verrouillees';
  END IF;
END
SQL,
        'trg_q_bu' => <<<'SQL'
CREATE TRIGGER trg_q_bu BEFORE UPDATE ON examen_questions FOR EACH ROW
BEGIN
  IF (SELECT statut FROM examens WHERE id = OLD.examen_id) <> 'brouillon' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Examen publie : questions verrouillees';
  END IF;
END
SQL,
        'trg_q_bd' => <<<'SQL'
CREATE TRIGGER trg_q_bd BEFORE DELETE ON examen_questions FOR EACH ROW
BEGIN
  IF (SELECT statut FROM examens WHERE id = OLD.examen_id) <> 'brouillon' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Examen publie : questions verrouillees';
  END IF;
END
SQL,
        'trg_rep_bi' => <<<'SQL'
CREATE TRIGGER trg_rep_bi BEFORE INSERT ON examen_reponses FOR EACH ROW
BEGIN
  IF (SELECT statut FROM examen_copies WHERE id = NEW.copie_id) <> 'en_cours' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Copie deja soumise : modification interdite';
  END IF;
  IF IFNULL(@app_role,'') = 'etudiant' AND (NEW.points_ia IS NOT NULL OR NEW.points_final IS NOT NULL) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un etudiant ne peut pas attribuer de points';
  END IF;
END
SQL,
        'trg_rep_bu' => <<<'SQL'
CREATE TRIGGER trg_rep_bu BEFORE UPDATE ON examen_reponses FOR EACH ROW
BEGIN
  DECLARE st VARCHAR(20);
  DECLARE ex VARCHAR(30);
  SELECT c.statut, e.statut INTO st, ex FROM examen_copies c JOIN examens e ON e.id = c.examen_id WHERE c.id = OLD.copie_id;
  IF (NOT (NEW.reponse <=> OLD.reponse)) AND st <> 'en_cours' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Copie deja soumise : modification interdite';
  END IF;
  IF IFNULL(@app_role,'') = 'etudiant'
     AND (NOT (NEW.points_ia <=> OLD.points_ia) OR NOT (NEW.points_final <=> OLD.points_final) OR NOT (NEW.justification_ia <=> OLD.justification_ia)) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un etudiant ne peut pas attribuer de points';
  END IF;
  IF (NOT (NEW.points_final <=> OLD.points_final))
     AND ex IN ('transmis','accepte','valide','resultats_publies') AND IFNULL(@app_role,'') <> 'directeur' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Resultats transmis ou valides : modification reservee au Directeur';
  END IF;
END
SQL,
        'trg_copie_bu' => <<<'SQL'
CREATE TRIGGER trg_copie_bu BEFORE UPDATE ON examen_copies FOR EACH ROW
BEGIN
  DECLARE ex VARCHAR(30);
  IF OLD.statut <> 'en_cours' AND NEW.statut = 'en_cours' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Copie deja soumise : modification interdite';
  END IF;
  IF IFNULL(@app_role,'') = 'etudiant'
     AND (NOT (NEW.note_ia <=> OLD.note_ia) OR NOT (NEW.note_finale <=> OLD.note_finale) OR NOT (NEW.rapport_ia <=> OLD.rapport_ia) OR NOT (NEW.etat_ia <=> OLD.etat_ia)) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un etudiant ne peut pas modifier les notes';
  END IF;
  IF NOT (NEW.note_finale <=> OLD.note_finale) THEN
    SELECT statut INTO ex FROM examens WHERE id = OLD.examen_id;
    IF ex IN ('transmis','accepte','valide','resultats_publies') AND IFNULL(@app_role,'') <> 'directeur' THEN
      SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Resultats transmis ou valides : modification reservee au Directeur';
    END IF;
  END IF;
END
SQL,
    ];
}

// Colonnes de chaque table (définition SQL) : sert à compléter une table ancienne à laquelle il manque des colonnes
function migrate_colonnes(): array {
    return json_decode(<<<'JSON'
{
 "annees_scolaires": {
  "courante": "TINYINT(1) NOT NULL DEFAULT 0"
 },
 "utilisateurs": {
  "password_hash": "VARCHAR(255) NOT NULL",
  "nom_complet": "VARCHAR(120) NOT NULL",
  "role": "ENUM('directeur','enseignant') NOT NULL",
  "sexe": "ENUM('M','F') NULL",
  "telephone": "VARCHAR(30) NULL",
  "adresse": "VARCHAR(255) NULL",
  "actif": "TINYINT(1) NOT NULL DEFAULT 1",
  "created_at": "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP"
 },
 "options": {
  "section": "VARCHAR(100) NULL"
 },
 "classes": {
  "nom": "VARCHAR(100) NOT NULL",
  "option_id": "INT NOT NULL",
  "annee_id": "INT NOT NULL",
  "archive": "TINYINT(1) NOT NULL DEFAULT 0"
 },
 "cours": {},
 "classe_cours": {
  "classe_id": "INT NOT NULL",
  "cours_id": "INT NOT NULL",
  "max_periode": "DECIMAL(6,2) NOT NULL",
  "a_examen": "TINYINT(1) NOT NULL DEFAULT 1",
  "ordre": "INT NOT NULL DEFAULT 0"
 },
 "attributions": {
  "enseignant_id": "INT NOT NULL",
  "classe_id": "INT NOT NULL",
  "cours_id": "INT NOT NULL"
 },
 "etudiants": {
  "nom": "VARCHAR(80) NOT NULL",
  "postnom": "VARCHAR(80) NULL",
  "prenom": "VARCHAR(80) NULL",
  "sexe": "ENUM('M','F') NOT NULL",
  "date_naissance": "DATE NULL",
  "lieu_naissance": "VARCHAR(100) NULL",
  "adresse": "VARCHAR(255) NULL",
  "telephone": "VARCHAR(30) NULL",
  "classe_id": "INT NOT NULL",
  "archive": "TINYINT(1) NOT NULL DEFAULT 0",
  "password_hash": "VARCHAR(255) NULL",
  "mdp_a_changer": "TINYINT(1) NOT NULL DEFAULT 1",
  "created_at": "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP"
 },
 "cotes": {
  "etudiant_id": "INT NOT NULL",
  "classe_cours_id": "INT NOT NULL",
  "p1": "DECIMAL(6,2) NULL, p2 DECIMAL(6,2) NULL, e1 DECIMAL(6,2) NULL",
  "p3": "DECIMAL(6,2) NULL, p4 DECIMAL(6,2) NULL, e2 DECIMAL(6,2) NULL",
  "saisi_par": "INT NULL",
  "updated_at": "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP"
 },
 "soumissions": {
  "enseignant_id": "INT NULL",
  "statut": "ENUM('brouillon','en_attente','a_corriger','valide','publie') NOT NULL DEFAULT 'brouillon'",
  "commentaire": "TEXT NULL",
  "transmis_le": "DATETIME NULL",
  "valide_le": "DATETIME NULL",
  "publie_le": "DATETIME NULL",
  "updated_at": "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP"
 },
 "resultats": {
  "total": "DECIMAL(8,2) NOT NULL",
  "maximum": "DECIMAL(8,2) NOT NULL",
  "moyenne": "DECIMAL(5,2) NOT NULL",
  "pourcentage": "DECIMAL(5,2) NOT NULL",
  "decision": "ENUM('V','NV') NOT NULL",
  "publie": "TINYINT(1) NOT NULL DEFAULT 0",
  "date_publication": "DATETIME NULL"
 },
 "parametres": {
  "valeur": "VARCHAR(255) NOT NULL"
 },
 "historique": {
  "utilisateur_id": "INT NULL",
  "action": "VARCHAR(50) NOT NULL",
  "entite": "VARCHAR(50) NOT NULL",
  "entite_id": "INT NULL",
  "details": "TEXT NULL",
  "created_at": "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP"
 },
 "inscriptions": {
  "nom": "VARCHAR(80) NOT NULL",
  "postnom": "VARCHAR(80) NOT NULL",
  "prenom": "VARCHAR(80) NOT NULL",
  "sexe": "ENUM('M','F') NOT NULL",
  "option_id": "INT NOT NULL",
  "classe_id": "INT NOT NULL",
  "nationalite": "VARCHAR(80) NOT NULL",
  "province_origine": "VARCHAR(80) NOT NULL",
  "ville_natale": "VARCHAR(80) NOT NULL",
  "nom_pere": "VARCHAR(150) NOT NULL",
  "nom_mere": "VARCHAR(150) NOT NULL",
  "activite_hors_scolaire": "VARCHAR(200) NULL",
  "telephone": "VARCHAR(30) NOT NULL",
  "email": "VARCHAR(150) NOT NULL",
  "statut": "ENUM('en_attente','admis','rejete') NOT NULL DEFAULT 'en_attente'",
  "matricule": "VARCHAR(30) NULL",
  "motif_rejet": "VARCHAR(255) NULL",
  "etudiant_id": "INT NULL",
  "decide_le": "DATETIME NULL",
  "decide_par": "INT NULL",
  "created_at": "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP"
 },
 "paiements": {
  "etudiant_id": "INT NOT NULL",
  "operateur": "ENUM('orange','africell') NOT NULL",
  "telephone_payeur": "VARCHAR(20) NOT NULL",
  "reference": "VARCHAR(40) NOT NULL",
  "montant": "INT NOT NULL",
  "statut": "ENUM('en_attente','confirme','rejete') NOT NULL DEFAULT 'en_attente'",
  "created_at": "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP",
  "confirme_le": "DATETIME NULL",
  "confirme_par": "INT NULL"
 },
 "consultations": {
  "etudiant_id": "INT NOT NULL",
  "consulte_le": "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP"
 },
 "emails": {
  "destinataire": "VARCHAR(150) NOT NULL",
  "sujet": "VARCHAR(200) NOT NULL",
  "statut": "ENUM('envoye','echec') NOT NULL",
  "erreur": "VARCHAR(255) NULL",
  "inscription_id": "INT NULL",
  "created_at": "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP"
 },
 "tentatives_connexion": {
  "cle": "VARCHAR(150) NOT NULL",
  "created_at": "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP"
 },
 "examens": {
  "titre": "VARCHAR(150) NOT NULL",
  "classe_cours_id": "INT NOT NULL",
  "enseignant_id": "INT NOT NULL",
  "type_evaluation": "ENUM('p1','p2','e1','p3','p4','e2') NOT NULL",
  "duree_minutes": "INT NOT NULL",
  "date_debut": "DATETIME NOT NULL",
  "consignes": "TEXT NULL",
  "statut": "ENUM('brouillon','publie','transmis','accepte','a_corriger','valide','resultats_publies') NOT NULL DEFAULT 'brouillon'",
  "commentaire_directeur": "TEXT NULL",
  "transmis_le": "DATETIME NULL",
  "valide_le": "DATETIME NULL",
  "publie_le": "DATETIME NULL",
  "created_at": "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP",
  "updated_at": "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP"
 },
 "examen_questions": {
  "examen_id": "INT NOT NULL",
  "ordre": "INT NOT NULL DEFAULT 0",
  "type": "ENUM('qcm','courte','developpement','pratique') NOT NULL",
  "enonce": "TEXT NOT NULL",
  "points": "DECIMAL(6,2) NOT NULL",
  "options": "TEXT NULL",
  "bonne_reponse": "TEXT NULL",
  "criteres": "TEXT NULL"
 },
 "examen_copies": {
  "examen_id": "INT NOT NULL",
  "etudiant_id": "INT NOT NULL",
  "statut": "ENUM('en_cours','soumise','verifiee') NOT NULL DEFAULT 'en_cours'",
  "etat_ia": "ENUM('attente','en_cours','ok','erreur') NOT NULL DEFAULT 'attente'",
  "ia_maj": "DATETIME NULL",
  "debut_le": "DATETIME NOT NULL",
  "soumis_le": "DATETIME NULL",
  "auto_soumise": "TINYINT(1) NOT NULL DEFAULT 0",
  "note_ia": "DECIMAL(7,2) NULL",
  "note_finale": "DECIMAL(7,2) NULL",
  "nb_a_verifier": "INT NOT NULL DEFAULT 0",
  "rapport_ia": "TEXT NULL",
  "erreur_ia": "VARCHAR(255) NULL",
  "observation_enseignant": "TEXT NULL",
  "verifie_le": "DATETIME NULL",
  "transfere": "TINYINT(1) NOT NULL DEFAULT 0"
 },
 "examen_reponses": {
  "copie_id": "INT NOT NULL",
  "question_id": "INT NOT NULL",
  "reponse": "TEXT NULL",
  "points_ia": "DECIMAL(6,2) NULL",
  "justification_ia": "TEXT NULL",
  "ambigu": "TINYINT(1) NOT NULL DEFAULT 0",
  "points_final": "DECIMAL(6,2) NULL",
  "commentaire_enseignant": "VARCHAR(500) NULL"
 },
 "banque_questions": {
  "enseignant_id": "INT NOT NULL",
  "cours_id": "INT NOT NULL",
  "type": "ENUM('qcm','courte','developpement','pratique') NOT NULL",
  "enonce": "TEXT NOT NULL",
  "points": "DECIMAL(6,2) NOT NULL",
  "options": "TEXT NULL",
  "bonne_reponse": "TEXT NULL",
  "criteres": "TEXT NULL",
  "created_at": "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP"
 },
 "notifications": {
  "etudiant_id": "INT NOT NULL",
  "titre": "VARCHAR(150) NOT NULL",
  "message": "VARCHAR(500) NOT NULL",
  "lu": "TINYINT(1) NOT NULL DEFAULT 0",
  "created_at": "TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP"
 }
}
JSON, true) ?: [];
}

// Réglages par défaut (INSERT IGNORE : ne remplace jamais une valeur déjà saisie par le Directeur)
function migrate_defaults(): array {
    return [
        'seuil_validation' => '50', 'ecole_nom' => 'Groupe Scolaire Lumbama',
        'inscription_debut' => '', 'inscription_fin' => '', 'inscription_max' => '0',
        'paiement_actif' => '1', 'paiement_montant' => '1000', 'paiement_devise' => 'FC',
        'num_orange' => '0800759698', 'num_africell' => '0902689691', 'paiement_mode' => 'manuel',
        'ecole_province' => '', 'ecole_ville' => '', 'ecole_commune' => '', 'ecole_code' => '',
        'ia_actif' => '1',
    ];
}

function migrate_column_exists(PDO $pdo, string $table, string $col): bool {
    $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?');
    $s->execute([$table, $col]);
    return (int)$s->fetchColumn() > 0;
}
function migrate_table_exists(PDO $pdo, string $table): bool {
    $s = $pdo->prepare('SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?');
    $s->execute([$table]);
    return (int)$s->fetchColumn() > 0;
}

// Données de départ d'une toute première installation (année, options, classe et cours du bulletin)
function migrate_seed(PDO $pdo): void {
    $pdo->exec("INSERT INTO annees_scolaires(libelle, courante) VALUES ('2025-2026', 1)");
    foreach (['Pédagogie Générale' => 'Pédagogie', 'Commerciale et Gestion' => 'Commerciale et Gestion', 'Comptabilité' => 'Commerciale et Gestion',
              'Secrétariat' => 'Commerciale et Gestion', 'Littéraire' => 'Littéraire', 'Scientifique' => 'Scientifique', 'Électricité' => 'Électricité',
              'Coupe et Couture' => 'Coupe et Couture', 'Informatique' => 'Autres', 'Électronique' => 'Autres',
              'Mécanique générale' => 'Autres', 'Construction' => 'Autres'] as $nom => $section) {
        $pdo->prepare('INSERT INTO options(nom, section) VALUES(?,?)')->execute([$nom, $section]);
    }
    $pdo->exec("INSERT INTO classes(nom, option_id, annee_id)
                SELECT '4e Pédagogie Générale', o.id, a.id FROM options o, annees_scolaires a WHERE o.nom = 'Pédagogie Générale' AND a.courante = 1");
    $classeId = (int)$pdo->query("SELECT id FROM classes WHERE nom = '4e Pédagogie Générale' LIMIT 1")->fetchColumn();
    $cours = [['Religion', 10, 1], ['Éducation civique et morale', 10, 1], ['Éducation à la vie', 10, 1], ['Informatique', 10, 1],
        ['Biologie', 20, 1], ['Éducation physique', 20, 1], ['Géographie', 20, 1], ['Histoire', 20, 1], ['Philosophie', 20, 1], ['Physique', 20, 1],
        ['Anglais', 40, 1], ['Langues nationales', 40, 1], ['Mathématiques', 40, 1],
        ['Français', 50, 1], ['Pédagogie', 50, 1], ['Psychologie', 50, 1], ['Didactique générale', 50, 1], ['Didactique des disciplines', 50, 1],
        ['Dessin pédagogique', 50, 1], ['Activités manuelles / Écriture', 50, 1], ['Éducation musicale / Théâtre', 50, 1], ['Pratique d\'enseignement', 100, 0]];
    foreach ($cours as $i => [$nom, $mp, $ex]) {
        $pdo->prepare('INSERT IGNORE INTO cours(nom) VALUES(?)')->execute([$nom]);
        $cid = (int)$pdo->query('SELECT id FROM cours WHERE nom = ' . $pdo->quote($nom))->fetchColumn();
        $pdo->prepare('INSERT IGNORE INTO classe_cours(classe_id, cours_id, max_periode, a_examen, ordre) VALUES(?,?,?,?,?)')->execute([$classeId, $cid, $mp, $ex, $i + 1]);
    }
}

// Réparation complète. Chaque étape est isolée : une erreur n'empêche pas les suivantes.
// Retourne un rapport : tables_creees, colonnes_ajoutees, erreurs, avertissements.
function migrate_run(PDO $pdo): array {
    $r = ['tables_creees' => [], 'colonnes_ajoutees' => [], 'erreurs' => [], 'avertissements' => []];
    $fresh = !migrate_table_exists($pdo, 'annees_scolaires');
    // Les liens entre tables sont vérifiés à la fin : l'ordre de création et les anciennes structures ne bloquent plus
    try { $pdo->exec('SET FOREIGN_KEY_CHECKS = 0'); } catch (Throwable $e) { /* ignoré */ }

    // 1. Tables manquantes (jamais de DROP : les données existantes ne sont pas touchées)
    $existantes = [];
    foreach (migrate_tables() as $name => $sql) {
        if (migrate_table_exists($pdo, $name)) { $existantes[] = $name; continue; }
        try { $pdo->exec($sql); $r['tables_creees'][] = $name; }
        catch (Throwable $e) { $r['erreurs'][] = 'Table ' . $name . ' : ' . $e->getMessage(); }
    }
    // 2. Colonnes manquantes des tables déjà présentes (anciennes versions de la base)
    $cols = migrate_colonnes();
    foreach ($existantes as $name) {
        foreach ($cols[$name] ?? [] as $col => $def) {
            try {
                if (migrate_column_exists($pdo, $name, $col)) continue;
                $pdo->exec('ALTER TABLE `' . $name . '` ADD COLUMN `' . $col . '` ' . $def);
                $r['colonnes_ajoutees'][] = $name . '.' . $col;
            } catch (Throwable $e) { $r['erreurs'][] = 'Colonne ' . $name . '.' . $col . ' : ' . $e->getMessage(); }
        }
    }
    // 3. Premières données (uniquement sur une base totalement neuve)
    if ($fresh && !$r['erreurs']) {
        try { migrate_seed($pdo); } catch (Throwable $e) { $r['avertissements'][] = 'Données de départ : ' . $e->getMessage(); }
    }
    // 4. Réglages par défaut
    try {
        $ins = $pdo->prepare('INSERT IGNORE INTO parametres(cle, valeur) VALUES(?,?)');
        foreach (migrate_defaults() as $k => $v) $ins->execute([$k, $v]);
    } catch (Throwable $e) { $r['erreurs'][] = 'Réglages : ' . $e->getMessage(); }
    // 5. Verrous de la base. Une erreur ici (droit TRIGGER / SUPER absent) ne bloque pas l'application : les règles sont aussi contrôlées en PHP.
    foreach (migrate_triggers() as $name => $sql) {
        try {
            $pdo->exec('DROP TRIGGER IF EXISTS ' . $name);
            $pdo->exec($sql);
        } catch (Throwable $e) { $r['avertissements'][] = 'Verrou ' . $name . ' : ' . $e->getMessage(); }
    }
    try { $pdo->exec('SET FOREIGN_KEY_CHECKS = 1'); } catch (Throwable $e) { /* ignoré */ }

    // 6. Compte rendu. La version n'est enregistrée que sans erreur (sinon nouvel essai plus tard).
    try {
        $set = $pdo->prepare('INSERT INTO parametres(cle, valeur) VALUES(?,?) ON DUPLICATE KEY UPDATE valeur = VALUES(valeur)');
        $set->execute(['schema_tentative', (string)time()]);
        $msgs = array_merge($r['erreurs'], $r['avertissements']);
        if ($msgs) {
            error_log('[ecole] migration : ' . implode(' | ', $msgs));
            $set->execute(['schema_erreur', mb_substr(implode(' | ', $msgs), 0, 250)]);
        } else {
            $pdo->exec("DELETE FROM parametres WHERE cle = 'schema_erreur'");
        }
        if (!$r['erreurs']) $set->execute(['schema_version', (string)SCHEMA_VERSION]);
    } catch (Throwable $e) { error_log('[ecole] migration (compte rendu) : ' . $e->getMessage()); }
    return $r;
}

// Point d'entrée : appelé une fois par connexion. Coût normal : une seule petite requête.
function migrate_si_besoin(PDO $pdo, bool $force = false): ?array {
    try {
        $v = (int)$pdo->query("SELECT valeur FROM parametres WHERE cle = 'schema_version'")->fetchColumn();
        $t = (int)$pdo->query("SELECT valeur FROM parametres WHERE cle = 'schema_tentative'")->fetchColumn();
    } catch (Throwable $e) {
        $v = 0; $t = 0;   // table parametres absente : base vide ou ancienne
    }
    if (!$force) {
        if ($v >= SCHEMA_VERSION) return null;
        if ($t > 0 && time() - $t < 20) return null;   // un essai vient d'échouer : on ne martèle pas la base
    }
    // Un seul processus migre à la fois (plusieurs élèves peuvent arriver en même temps)
    $got = (int)$pdo->query("SELECT GET_LOCK('ecole_migration', 30)")->fetchColumn();
    if ($got !== 1) return null;
    $rapport = null;
    try {
        $rapport = migrate_run($pdo);
    } catch (Throwable $e) {
        error_log('[ecole] migration impossible : ' . $e->getMessage());
        $rapport = ['tables_creees' => [], 'colonnes_ajoutees' => [], 'erreurs' => [$e->getMessage()], 'avertissements' => []];
    } finally {
        try { $pdo->query("SELECT RELEASE_LOCK('ecole_migration')")->fetchAll(); } catch (Throwable $e) { /* ignoré */ }
    }
    return $rapport;
}
