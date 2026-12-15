-- MISE A JOUR V2 : inscriptions, paiements, consultations, e-mails
-- A importer UNE FOIS dans phpMyAdmin (base ecole > onglet SQL) si vous avez deja installe la version 1.
USE ecole;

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
