<?php
// Configuration de l'envoi des e-mails (inscription acceptee ou rejetee).
// Laissez MAIL_HOST vide pour utiliser la fonction mail() de PHP (ne marche pas sur XAMPP sans reglage).
// Exemple Gmail : MAIL_HOST 'smtp.gmail.com', MAIL_PORT 465, MAIL_SECURE 'ssl',
//   MAIL_USER 'votre.adresse@gmail.com', MAIL_PASS = "mot de passe d'application" (pas le mot de passe normal).
const MAIL_HOST = '';
const MAIL_PORT = 465;
const MAIL_SECURE = 'ssl';      // 'ssl' (port 465), 'tls' (port 587) ou ''
const MAIL_USER = '';
const MAIL_PASS = '';
const MAIL_FROM = 'noreply@exemple.com';
const MAIL_FROM_NAME = 'Groupe Scolaire Lumbama';

// true = verifier le certificat du serveur (recommande). Mettre false seulement si l'envoi echoue avec une erreur de certificat.
const MAIL_VERIFY = true;
