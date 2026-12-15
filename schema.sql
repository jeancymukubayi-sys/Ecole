CREATE DATABASE IF NOT EXISTS ecole CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ecole;

CREATE TABLE annees_scolaires (
  id INT AUTO_INCREMENT PRIMARY KEY,
  libelle VARCHAR(20) NOT NULL UNIQUE,
  courante TINYINT(1) NOT NULL DEFAULT 0
);

CREATE TABLE utilisateurs (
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
);

CREATE TABLE options (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(100) NOT NULL UNIQUE,
  section VARCHAR(100) NULL
);

CREATE TABLE classes (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(100) NOT NULL,
  option_id INT NOT NULL,
  annee_id INT NOT NULL,
  archive TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE (nom, option_id, annee_id),
  FOREIGN KEY (option_id) REFERENCES options(id),
  FOREIGN KEY (annee_id) REFERENCES annees_scolaires(id)
);

CREATE TABLE cours (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nom VARCHAR(120) NOT NULL UNIQUE
);

-- Cours d'une classe et ses maxima (configurables)
CREATE TABLE classe_cours (
  id INT AUTO_INCREMENT PRIMARY KEY,
  classe_id INT NOT NULL,
  cours_id INT NOT NULL,
  max_periode DECIMAL(6,2) NOT NULL,
  a_examen TINYINT(1) NOT NULL DEFAULT 1,
  ordre INT NOT NULL DEFAULT 0,
  UNIQUE (classe_id, cours_id),
  FOREIGN KEY (classe_id) REFERENCES classes(id),
  FOREIGN KEY (cours_id) REFERENCES cours(id)
);

CREATE TABLE attributions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  enseignant_id INT NOT NULL,
  classe_id INT NOT NULL,
  cours_id INT NOT NULL,
  UNIQUE (enseignant_id, classe_id, cours_id),
  FOREIGN KEY (enseignant_id) REFERENCES utilisateurs(id),
  FOREIGN KEY (classe_id) REFERENCES classes(id),
  FOREIGN KEY (cours_id) REFERENCES cours(id)
);

CREATE TABLE etudiants (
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
);

-- p1,p2 = 1re et 2e période, e1 = examen S1, p3,p4 = 3e et 4e période, e2 = examen S2
CREATE TABLE cotes (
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
);

-- Un statut par cours et par classe
CREATE TABLE soumissions (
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
);

CREATE TABLE resultats (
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
);

CREATE TABLE parametres (
  cle VARCHAR(50) PRIMARY KEY,
  valeur VARCHAR(255) NOT NULL
);

CREATE TABLE historique (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  utilisateur_id INT NULL,
  action VARCHAR(50) NOT NULL,
  entite VARCHAR(50) NOT NULL,
  entite_id INT NULL,
  details TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ===== Verrous au niveau base de données (@app_role est fixé par PHP) =====
DELIMITER $$
CREATE TRIGGER trg_soum_bu BEFORE UPDATE ON soumissions FOR EACH ROW
BEGIN
  IF NEW.statut <> OLD.statut
     AND (NEW.statut IN ('valide','publie') OR OLD.statut IN ('valide','publie'))
     AND IFNULL(@app_role,'') <> 'directeur' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Seul le Directeur peut valider, publier ou rouvrir';
  END IF;
END$$

CREATE TRIGGER trg_cotes_bi BEFORE INSERT ON cotes FOR EACH ROW
BEGIN
  IF (SELECT COUNT(*) FROM soumissions WHERE classe_cours_id = NEW.classe_cours_id
      AND statut IN ('en_attente','valide','publie')) > 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cotes verrouillees';
  END IF;
END$$

CREATE TRIGGER trg_cotes_bu BEFORE UPDATE ON cotes FOR EACH ROW
BEGIN
  IF (SELECT COUNT(*) FROM soumissions WHERE classe_cours_id = NEW.classe_cours_id
      AND statut IN ('en_attente','valide','publie')) > 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cotes verrouillees';
  END IF;
END$$

CREATE TRIGGER trg_res_bi BEFORE INSERT ON resultats FOR EACH ROW
BEGIN
  IF IFNULL(@app_role,'') <> 'directeur' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Publication reservee au Directeur';
  END IF;
END$$

CREATE TRIGGER trg_res_bu BEFORE UPDATE ON resultats FOR EACH ROW
BEGIN
  IF IFNULL(@app_role,'') <> 'directeur' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Publication reservee au Directeur';
  END IF;
END$$
DELIMITER ;

-- ===== Données de départ =====
INSERT INTO annees_scolaires(libelle, courante) VALUES ('2025-2026', 1);
INSERT INTO parametres(cle, valeur) VALUES ('seuil_validation','50'), ('ecole_nom','Groupe Scolaire Lumbama');

INSERT INTO options(nom, section) VALUES
 ('Pédagogie Générale','Pédagogie'), ('Commerciale et Gestion','Commerciale et Gestion'),
 ('Comptabilité','Commerciale et Gestion'), ('Secrétariat','Commerciale et Gestion'),
 ('Littéraire','Littéraire'), ('Scientifique','Scientifique'), ('Électricité','Électricité'),
 ('Coupe et Couture','Coupe et Couture'), ('Informatique','Autres'), ('Électronique','Autres'),
 ('Mécanique générale','Autres'), ('Construction','Autres');

INSERT INTO classes(nom, option_id, annee_id)
SELECT '4e Pédagogie Générale', o.id, a.id FROM options o, annees_scolaires a
WHERE o.nom = 'Pédagogie Générale' AND a.courante = 1;

-- Cours du bulletin : (nom, maximum par période, a un examen, ordre)
CREATE TEMPORARY TABLE tmp_cc (nom VARCHAR(120), mp INT, ex TINYINT, ordre INT);
INSERT INTO tmp_cc VALUES
 ('Religion',10,1,1), ('Éducation civique et morale',10,1,2), ('Éducation à la vie',10,1,3), ('Informatique',10,1,4),
 ('Biologie',20,1,5), ('Éducation physique',20,1,6), ('Géographie',20,1,7), ('Histoire',20,1,8),
 ('Philosophie',20,1,9), ('Physique',20,1,10),
 ('Anglais',40,1,11), ('Langues nationales',40,1,12), ('Mathématiques',40,1,13),
 ('Français',50,1,14), ('Pédagogie',50,1,15), ('Psychologie',50,1,16), ('Didactique générale',50,1,17),
 ('Didactique des disciplines',50,1,18), ('Dessin pédagogique',50,1,19),
 ('Activités manuelles / Écriture',50,1,20), ('Éducation musicale / Théâtre',50,1,21),
 ('Pratique d''enseignement',100,0,22);

INSERT INTO cours(nom) SELECT nom FROM tmp_cc;
INSERT INTO classe_cours(classe_id, cours_id, max_periode, a_examen, ordre)
SELECT cl.id, c.id, t.mp, t.ex, t.ordre
FROM tmp_cc t JOIN cours c ON c.nom = t.nom JOIN classes cl ON cl.nom = '4e Pédagogie Générale';
DROP TEMPORARY TABLE tmp_cc;

-- ===== V2 : inscriptions, paiements, consultations, e-mails =====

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
);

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
);

CREATE TABLE IF NOT EXISTS consultations (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  etudiant_id INT NOT NULL,
  consulte_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (etudiant_id) REFERENCES etudiants(id)
);

CREATE TABLE IF NOT EXISTS emails (
  id INT AUTO_INCREMENT PRIMARY KEY,
  destinataire VARCHAR(150) NOT NULL,
  sujet VARCHAR(200) NOT NULL,
  statut ENUM('envoye','echec') NOT NULL,
  erreur VARCHAR(255) NULL,
  inscription_id INT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT IGNORE INTO parametres(cle, valeur) VALUES
 ('inscription_debut',''), ('inscription_fin',''), ('inscription_max','0'),
 ('paiement_actif','1'), ('paiement_montant','1000'), ('paiement_devise','FC'),
 ('num_orange','0800759698'), ('num_africell','0902689691'), ('paiement_mode','manuel');

INSERT IGNORE INTO parametres(cle, valeur) VALUES ('ecole_province',''), ('ecole_ville',''), ('ecole_commune',''), ('ecole_code','');

-- ===== V6 : MODULE EXAMENS =====
CREATE TABLE IF NOT EXISTS tentatives_connexion (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  cle VARCHAR(150) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX (cle, created_at)
);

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
);

-- Les reponses correctes et les criteres ne sont JAMAIS envoyes aux etudiants (voir api/exam_etu.php)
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
);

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
);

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
);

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
);

CREATE TABLE IF NOT EXISTS notifications (
  id INT AUTO_INCREMENT PRIMARY KEY,
  etudiant_id INT NOT NULL,
  titre VARCHAR(150) NOT NULL,
  message VARCHAR(500) NOT NULL,
  lu TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (etudiant_id) REFERENCES etudiants(id),
  INDEX (etudiant_id, lu)
);

INSERT IGNORE INTO parametres(cle, valeur) VALUES ('ia_actif','1'), ('ia_modele','claude-sonnet-5-5');

-- ===== Verrous au niveau base de donnees (@app_role est fixe par PHP : directeur, enseignant, etudiant, ia) =====
DELIMITER $$

-- Les cotes du bulletin restent verrouillees, sauf pendant le transfert officiel d'un examen valide (@exam_transfer)
DROP TRIGGER IF EXISTS trg_cotes_bi$$
CREATE TRIGGER trg_cotes_bi BEFORE INSERT ON cotes FOR EACH ROW
BEGIN
  IF IFNULL(@exam_transfer,0) <> 1 AND (SELECT COUNT(*) FROM soumissions WHERE classe_cours_id = NEW.classe_cours_id
      AND statut IN ('en_attente','valide','publie')) > 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cotes verrouillees';
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_cotes_bu$$
CREATE TRIGGER trg_cotes_bu BEFORE UPDATE ON cotes FOR EACH ROW
BEGIN
  IF IFNULL(@exam_transfer,0) <> 1 AND (SELECT COUNT(*) FROM soumissions WHERE classe_cours_id = NEW.classe_cours_id
      AND statut IN ('en_attente','valide','publie')) > 0 THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Cotes verrouillees';
  END IF;
END$$

-- Seul le Directeur accepte, renvoie, valide ou publie un examen
DROP TRIGGER IF EXISTS trg_exam_bu$$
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
END$$

-- Les questions et le corrige ne changent plus une fois l'examen publie
DROP TRIGGER IF EXISTS trg_q_bi$$
CREATE TRIGGER trg_q_bi BEFORE INSERT ON examen_questions FOR EACH ROW
BEGIN
  IF (SELECT statut FROM examens WHERE id = NEW.examen_id) <> 'brouillon' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Examen publie : questions verrouillees';
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_q_bu$$
CREATE TRIGGER trg_q_bu BEFORE UPDATE ON examen_questions FOR EACH ROW
BEGIN
  IF (SELECT statut FROM examens WHERE id = OLD.examen_id) <> 'brouillon' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Examen publie : questions verrouillees';
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_q_bd$$
CREATE TRIGGER trg_q_bd BEFORE DELETE ON examen_questions FOR EACH ROW
BEGIN
  IF (SELECT statut FROM examens WHERE id = OLD.examen_id) <> 'brouillon' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Examen publie : questions verrouillees';
  END IF;
END$$

-- Reponses : pas d'ajout ni de modification apres soumission ; un etudiant ne touche jamais aux points
DROP TRIGGER IF EXISTS trg_rep_bi$$
CREATE TRIGGER trg_rep_bi BEFORE INSERT ON examen_reponses FOR EACH ROW
BEGIN
  IF (SELECT statut FROM examen_copies WHERE id = NEW.copie_id) <> 'en_cours' THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Copie deja soumise : modification interdite';
  END IF;
  IF IFNULL(@app_role,'') = 'etudiant' AND (NEW.points_ia IS NOT NULL OR NEW.points_final IS NOT NULL) THEN
    SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Un etudiant ne peut pas attribuer de points';
  END IF;
END$$

DROP TRIGGER IF EXISTS trg_rep_bu$$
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
END$$

DROP TRIGGER IF EXISTS trg_copie_bu$$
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
END$$

DELIMITER ;
