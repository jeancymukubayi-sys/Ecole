-- V7 : stockage du profil facial fourni pendant l'inscription publique.
-- Peut être importé plusieurs fois sans erreur (MariaDB / XAMPP). Les colonnes manquantes sont aussi créées
-- automatiquement par l'application au premier enregistrement.
ALTER TABLE inscriptions
  ADD COLUMN IF NOT EXISTS photo_visage VARCHAR(255) NULL,
  ADD COLUMN IF NOT EXISTS face_descriptor LONGTEXT NULL,
  ADD COLUMN IF NOT EXISTS face_consent TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS face_consent_le DATETIME NULL;
