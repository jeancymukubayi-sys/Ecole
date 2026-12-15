-- MISE A JOUR V6 : MODULE EXAMENS (correction assistee par IA, double verification, transfert dans les bulletins)
-- A importer UNE FOIS dans phpMyAdmin (base ecole > onglet SQL) si la base existe deja.
-- Pour une nouvelle installation, sql/schema.sql contient deja tout.
USE ecole;

-- Acces des etudiants a leur espace (matricule + mot de passe genere par le Directeur)
ALTER TABLE etudiants
  ADD COLUMN password_hash VARCHAR(255) NULL,
  ADD COLUMN mdp_a_changer TINYINT(1) NOT NULL DEFAULT 1;

-- Anti force brute (par adresse IP et par identifiant)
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
