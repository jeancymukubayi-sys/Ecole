-- V5 : sécurité des sessions, limitation persistante des tentatives et historique scolaire
-- À importer une seule fois dans phpMyAdmin, base ecole.
CREATE TABLE IF NOT EXISTS security_limits (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  scope VARCHAR(40) NOT NULL,
  key_hash CHAR(64) NOT NULL,
  attempts INT NOT NULL DEFAULT 0,
  window_started DATETIME NOT NULL,
  blocked_until DATETIME NULL,
  UNIQUE KEY uq_security_scope_hash (scope, key_hash),
  KEY idx_security_blocked (blocked_until)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS historique_scolaire (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  etudiant_id INT NOT NULL,
  ancienne_classe_id INT NULL,
  nouvelle_classe_id INT NOT NULL,
  annee_id INT NOT NULL,
  type_mouvement ENUM('inscription','transfert','promotion','redoublement','correction') NOT NULL DEFAULT 'transfert',
  effectue_par INT NULL,
  effectue_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_hist_etudiant (etudiant_id, effectue_le),
  CONSTRAINT fk_hs_etudiant FOREIGN KEY (etudiant_id) REFERENCES etudiants(id),
  CONSTRAINT fk_hs_ancienne_classe FOREIGN KEY (ancienne_classe_id) REFERENCES classes(id),
  CONSTRAINT fk_hs_nouvelle_classe FOREIGN KEY (nouvelle_classe_id) REFERENCES classes(id),
  CONSTRAINT fk_hs_annee FOREIGN KEY (annee_id) REFERENCES annees_scolaires(id),
  CONSTRAINT fk_hs_user FOREIGN KEY (effectue_par) REFERENCES utilisateurs(id)
) ENGINE=InnoDB;


CREATE TABLE IF NOT EXISTS bulletins_archives (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  etudiant_id INT NOT NULL,
  classe_id INT NOT NULL,
  annee_id INT NOT NULL,
  snapshot_json LONGTEXT NOT NULL,
  archive_le TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_bulletin_archive (etudiant_id, classe_id, annee_id),
  INDEX idx_bulletin_archive_student (etudiant_id, archive_le),
  CONSTRAINT fk_ba_etudiant FOREIGN KEY (etudiant_id) REFERENCES etudiants(id),
  CONSTRAINT fk_ba_classe FOREIGN KEY (classe_id) REFERENCES classes(id),
  CONSTRAINT fk_ba_annee FOREIGN KEY (annee_id) REFERENCES annees_scolaires(id)
) ENGINE=InnoDB;



CREATE TABLE IF NOT EXISTS installation_lock (
  id TINYINT NOT NULL PRIMARY KEY,
  locked_at DATETIME NOT NULL,
  director_id INT NULL,
  CONSTRAINT fk_install_director FOREIGN KEY (director_id) REFERENCES utilisateurs(id)
) ENGINE=InnoDB;
INSERT IGNORE INTO installation_lock(id, locked_at, director_id)
SELECT 1, NOW(), id FROM utilisateurs WHERE role = 'directeur' ORDER BY id LIMIT 1;

-- Amorcer l'historique des élèves déjà présents lors de la mise à jour.
INSERT INTO historique_scolaire(etudiant_id, ancienne_classe_id, nouvelle_classe_id, annee_id, type_mouvement, effectue_par)
SELECT e.id, NULL, e.classe_id, c.annee_id, 'inscription', NULL
FROM etudiants e JOIN classes c ON c.id = e.classe_id
WHERE NOT EXISTS (
  SELECT 1 FROM historique_scolaire hs
  WHERE hs.etudiant_id = e.id AND hs.type_mouvement = 'inscription'
);
