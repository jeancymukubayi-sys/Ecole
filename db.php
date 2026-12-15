<?php
declare(strict_types=1);
const DB_HOST = 'localhost';
const DB_NAME = 'ecole';
const DB_USER = 'root';   // à remplacer par un compte limité en production
const DB_PASS = '';

// Fuseau horaire de l'école : PHP et MySQL utilisent le même (dates d'inscription, examens, historique)
const APP_TZ = 'Africa/Lubumbashi';
date_default_timezone_set(APP_TZ);

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $opts = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];
        try {
            $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, $opts);
        } catch (PDOException $e) {
            // Base inexistante (1049) : on la crée automatiquement, plus besoin de l'importer à la main
            if ((int)($e->errorInfo[1] ?? 0) !== 1049) throw $e;
            $tmp = new PDO('mysql:host=' . DB_HOST . ';charset=utf8mb4', DB_USER, DB_PASS, $opts);
            $tmp->exec('CREATE DATABASE IF NOT EXISTS `' . DB_NAME . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
            $pdo = new PDO('mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4', DB_USER, DB_PASS, $opts);
        }
        // Mise à jour AUTOMATIQUE de la structure (tables, colonnes, verrous) : plus aucun import SQL manuel
        require_once __DIR__ . '/../includes/migrate.php';
        migrate_si_besoin($pdo);
        // Même heure que PHP : NOW() de MySQL et date() de PHP ne se décalent plus
        $pdo->exec('SET time_zone = ' . $pdo->quote(date('P')));
        // Le rôle de la session est transmis à MySQL (utilisé par les triggers)
        $pdo->exec('SET @app_role = ' . $pdo->quote($_SESSION['role'] ?? ''));
    }
    return $pdo;
}
