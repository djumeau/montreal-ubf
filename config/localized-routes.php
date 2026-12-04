<?php

/*
 * Routes that exist in both languages: English route name => French route name (see routes/web.php).
 *
 * The address decides the language: a route on the left shows the page in English, a route on the right in French,
 * whatever the language cookie says (see App\Http\Middleware\SetLocale). Routes not listed (dashboard actions,
 * files...) follow the cookie.
 *
 * Add the two names of a new page here when it gets an English and a French address.
 */
return [

    'pairs' => [

        // Public pages
        'home.en' => 'home', // "/en" and "/"
        'contact' => 'nous-joindre',
        'about' => 'apropos',
        'events' => 'evenements',
        'events.show' => 'evenements.show',
        'giving' => 'donner',
        'confidentiality' => 'confidentialite',
        'bible-studies' => 'etudes-bibliques',
        'bible-studies.show' => 'etudes-bibliques.visionner',
        'bible-study-schedule' => 'horaire-etudes-bibliques',

        // Bible study form (Admin)
        'bible-studies.create' => 'etudes-bibliques.creer',
        'bible-studies.store' => 'etudes-bibliques.sauvegarder',

        // Log in / out
        'login' => 'connexion',
        'login.authenticate' => 'connexion.authentifier',
        'logout' => 'deconnexion',

        // Dashboards
        'dashboard' => 'tableau',
        'manage-users' => 'gerer-utilisateurs',
        'manage-series' => 'gerer-serie',
        'manage-studies' => 'gerer-etudes',
        'manage-schedule' => 'gerer-horaire',
        'manage-inquiries' => 'gerer-demandes',
        'manage-prayer-topics' => 'gerer-sujets-de-priere',
        'manage-home-page' => 'gerer-page-accueil',
        'analytics' => 'analytique',
        'analytics.export' => 'analytique.exporter',

    ],

];
