-- MISE A JOUR V3 : informations de l'ecole pour l'en-tete du bulletin
-- A importer UNE FOIS (base ecole > onglet SQL). Les valeurs se modifient ensuite dans l'espace Directeur.
USE ecole;
INSERT IGNORE INTO parametres(cle, valeur) VALUES
 ('ecole_province',''), ('ecole_ville',''), ('ecole_commune',''), ('ecole_code','');
UPDATE parametres SET valeur = 'Groupe Scolaire Lumbama' WHERE cle = 'ecole_nom' AND valeur = 'Mon établissement';
