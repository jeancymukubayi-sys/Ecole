-- V6 : notifications, groupes d'annonces, profil facial volontaire et attribution par option
ALTER TABLE etudiants
  ADD COLUMN photo_visage VARCHAR(255) NULL,
  ADD COLUMN face_descriptor LONGTEXT NULL,
  ADD COLUMN face_consent TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN face_consent_le DATETIME NULL;

CREATE TABLE IF NOT EXISTS notifications (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  utilisateur_id INT NOT NULL,
  type VARCHAR(40) NOT NULL,
  titre VARCHAR(180) NOT NULL,
  message TEXT NOT NULL,
  lien VARCHAR(255) NULL,
  lu_le DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_notif_user_read (utilisateur_id, lu_le, created_at),
  FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS groupes_eleves (
  id INT AUTO_INCREMENT PRIMARY KEY,
  classe_id INT NOT NULL UNIQUE,
  nom VARCHAR(150) NOT NULL,
  actif TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (classe_id) REFERENCES classes(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS groupe_membres (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  groupe_id INT NOT NULL,
  etudiant_id INT NOT NULL,
  joined_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_groupe_etudiant (groupe_id, etudiant_id),
  FOREIGN KEY (groupe_id) REFERENCES groupes_eleves(id) ON DELETE CASCADE,
  FOREIGN KEY (etudiant_id) REFERENCES etudiants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS groupe_annonces (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  groupe_id INT NOT NULL,
  auteur_id INT NOT NULL,
  message TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_annonce_group_date (groupe_id, created_at),
  FOREIGN KEY (groupe_id) REFERENCES groupes_eleves(id) ON DELETE CASCADE,
  FOREIGN KEY (auteur_id) REFERENCES utilisateurs(id)
) ENGINE=InnoDB;

INSERT IGNORE INTO groupes_eleves(classe_id, nom)
SELECT id, CONCAT('Groupe ', nom) FROM classes WHERE archive = 0;
