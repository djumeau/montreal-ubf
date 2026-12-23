<?php

return [
    "title" => "Maintenance",
    "intro" => "À faire après une mise en ligne. Sauvegardez la base de données avant de lancer les migrations.",
    "clear_caches" => "Vider les caches",
    "run_migrations" => "Lancer les migrations",
    "migrate_confirm" => "Lancer les migrations en attente? Sauvegardez d'abord la base de données.",
    "up_to_date" => "Toutes les migrations ont été lancées. Le bouton Lancer les migrations s'activera quand un nouveau fichier de migration sera mis en ligne.",
    "waiting_to_run" => "Migrations en attente :",
    "no_migrations_to_run" => "Aucune migration à lancer.",
    "result" => "Résultat",
    "migration_status" => "État des migrations",

    // Fonctionnalités du site et Politique de confidentialité (config/site-features.php)
    "features_title" => "Fonctionnalités du site",
    "features_intro" => "Ce que fait le site, la date de mise en ligne de chaque fonctionnalité et si la Politique de confidentialité la décrit. La liste se trouve dans config/site-features.php : ajoutez-y une fonctionnalité quand elle est créée.",
    "download_word" => "Télécharger (Word)",
    "privacy_policy_date" => "Dernière mise à jour de la Politique de confidentialité : :date",
    "privacy_ok" => "La Politique de confidentialité décrit toutes les fonctionnalités en ligne qui traitent des renseignements personnels.",
    "privacy_update_needed" => "Mise à jour de la Politique de confidentialité requise : :count fonctionnalité traite des renseignements personnels et a été mise en ligne après la date de la politique (:features).|Mise à jour de la Politique de confidentialité requise : :count fonctionnalités traitent des renseignements personnels et ont été mises en ligne après la date de la politique (:features).",
    "privacy_update_how" => "Modifiez le texte de la politique (lang/*/home/index.php, « privacy »), puis sa date dans config/site-features.php (privacy_policy_updated). Si une fonctionnalité ne change rien à la politique, indiquez plutôt sa date privacy_reviewed.",
    "open_privacy_page" => "Ouvrir la Politique de confidentialité",
    "sidebar_badge" => "Mise à jour de la Politique de confidentialité requise",
    "features_document_title" => "Site web de l'UBF Montréal : fonctionnalités",
    "features_file_name" => "Fonctionnalites du site UBF Montreal",
    "features_generated" => "Généré le :date",

    "feature" => "Fonctionnalité",
    "description" => "Description",
    "area_heading" => "Section",
    "status_heading" => "État",
    "live_since" => "En ligne depuis",
    "personal_data" => "Renseignements personnels",
    "privacy_heading" => "Politique de confidentialité",
    "yes" => "Oui",
    "no" => "Non",

    "area" => [
        "public" => "Site public",
        "accounts" => "Comptes",
        "dashboard" => "Tableau de bord",
        "technical" => "Technique",
    ],
    "status" => [
        "planned" => "Prévue",
        "in_progress" => "En cours",
        "live" => "En ligne",
    ],
    "privacy" => [
        "covered" => "Décrite",
        "update_needed" => "À mettre à jour",
        "reviewed" => "Vérifiée, sans changement",
        "not_needed" => "Non requise",
        "not_live" => "À la mise en ligne",
    ],
];
