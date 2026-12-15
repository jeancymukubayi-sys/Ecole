-- V4 : date de naissance des candidats à l'inscription
-- À importer une seule fois dans phpMyAdmin, base ecole.
ALTER TABLE inscriptions ADD COLUMN date_naissance DATE NULL AFTER sexe;
