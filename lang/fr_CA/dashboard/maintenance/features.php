<?php

/*
 * Noms et descriptions des fonctionnalités du site, une par clé de config/site-features.php (page Maintenance).
 */

return [
    'home' => ['name' => 'Page d\'accueil', 'description' => 'Diaporama, événements mis en vedette et étude biblique du prochain culte du dimanche.'],
    'events' => ['name' => 'Événements', 'description' => 'Liste et pages publiques des événements, dans les deux langues.'],
    'bible-studies' => ['name' => 'Bibliothèque d\'études bibliques', 'description' => 'Études par série, livre ou mot-clé; questionnaires pour tous, autres fichiers pour les utilisateurs connectés.'],
    'accounts' => ['name' => 'Comptes et profil', 'description' => 'Connexion, rôles, profil (nom, courriel, mot de passe, photo) et suppression du compte. Les comptes sont créés par les anciens et les administrateurs.'],
    'event-map' => ['name' => 'Carte des événements (Google Maps)', 'description' => 'Carte sur les pages d\'événement, chargée de Google seulement après « Tout accepter » sur la bannière de consentement.'],
    'manage-users' => ['name' => 'Gérer les utilisateurs', 'description' => 'Ajouter des comptes, changer les rôles, réinitialiser les mots de passe, supprimer des comptes; courriels de bienvenue et de réinitialisation.'],
    'privacy-consent' => ['name' => 'Politique de confidentialité et bannière de consentement', 'description' => 'Politique selon la Loi 25, bannière de consentement et lien « Préférences de témoins »; la bannière revient quand la politique change.'],
    'contact-form' => ['name' => 'Formulaire de contact', 'description' => 'Messages conservés pour le tableau de bord, copiés dans la boîte de l\'église (Gmail), avec courriel de confirmation; protection contre le pourriel sans CAPTCHA.'],
    'manage-series-studies' => ['name' => 'Gérer les séries et les études', 'description' => 'Séries, études, leurs images et pièces jointes PDF/DOCX par langue.'],
    'study-schedule' => ['name' => 'Horaire des études bibliques', 'description' => 'Les études et cultes des prochaines semaines.'],
    'manage-schedule' => ['name' => 'Gérer l\'horaire', 'description' => 'Événements, copie des événements récurrents à la semaine suivante.'],
    'manage-inquiries' => ['name' => 'Gérer les demandes', 'description' => 'Messages du formulaire de contact : lu, répondu, note de suivi, suppression.'],
    'prayer-topics' => ['name' => 'Sujets de prière', 'description' => 'Sujets de prière du site, publics ou pour les utilisateurs connectés, gérés dans le tableau de bord.'],
    'event-files' => ['name' => 'Images et pièces jointes des événements', 'description' => 'Images et documents d\'un événement; l\'accès suit le rôle minimum de l\'événement.'],
    'manage-home-page' => ['name' => 'Gérer la page d\'accueil', 'description' => 'Images du diaporama, image d\'aperçu des liens, titre et description du site, descriptions des images.'],
    'analytics' => ['name' => 'Analytique', 'description' => 'Statistiques de visites et de téléchargements, sans témoins ni service externe; emplacement approximatif (GeoLite2); totaux mensuels.'],
    'inquiry-location' => ['name' => 'Provenance des messages', 'description' => 'Ville, région et pays approximatifs d\'un message du formulaire, estimés à partir de l\'adresse IP (non conservée).'],
    'json-api' => ['name' => 'API JSON', 'description' => 'Événements et sujets de prière publics pour les sites partenaires autorisés.'],
    'seo' => ['name' => 'Moteurs de recherche (SEO)', 'description' => 'Titres et descriptions des pages, aperçus des liens, adresses par langue, plan du site, détails des événements pour Google.'],
    'image-optimization' => ['name' => 'Optimisation des images', 'description' => 'Images téléversées redimensionnées et converties en WebP; images existantes recompressées.'],
    'event-descriptions' => ['name' => 'Descriptions et résumés des événements', 'description' => 'Description en texte enrichi et résumé après l\'événement, dans les deux langues.'],
    'study-pages' => ['name' => 'Pages des études bibliques', 'description' => 'Une page par étude, avec ses fichiers, sa série et l\'étude précédente / suivante.'],
    'api-access' => ['name' => 'Accès API', 'description' => 'Jetons des sites partenaires qui lisent l\'API JSON (administrateurs).'],
    'light-mode' => ['name' => 'Mode sombre / clair', 'description' => 'Bouton en haut des pages publiques; le choix est gardé dans le navigateur.'],
    'old-addresses' => ['name' => 'Anciennes adresses', 'description' => 'Adresses des anciennes versions du site redirigées vers les pages actuelles (301).'],
    'calendar-import' => ['name' => 'Importation de Google Agenda', 'description' => 'Gérer l\'horaire lit une semaine du Google Agenda du ministère et ajoute ses événements au site.'],
    'maintenance' => ['name' => 'Maintenance', 'description' => 'Vider les caches, lancer les migrations, ce résumé des fonctionnalités (administrateurs).'],
];
