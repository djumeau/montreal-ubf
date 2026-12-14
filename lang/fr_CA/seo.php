<?php

// Moteurs de recherche et aperçus de liens : le nom du site termine chaque titre de page, et la description par défaut
// sert aux pages qui n'en donnent pas (moins de 160 caractères environ, la longueur affichée dans les résultats)
return [
    "site_name" => "CBU Montréal",
    "default_description" => "Une communauté chrétienne d'étudiants et de familles à Montréal, dédiée à l'étude biblique et à l'évangélisation sur les campus du monde entier.",

    // Photo de l'église (public/images/ministry), l'image des aperçus de liens quand aucune diapositive n'est choisie : ce qu'elle montre
    "default_image_alt" => "Des membres de CBU Montréal, assis et debout en rangées pour une photo de groupe",

    // Descriptions des pages au contenu fixe (moins de 160 caractères environ chacune)
    "pages" => [
        "about" => "Fondée en 1991, CBU Montréal fait partie de l'Église University Bible Fellowship, un ministère dans 96 pays. Découvrez notre mission et notre confession de foi.",
        "contact" => "Des questions sur nos études bibliques, nos services ou nos événements? Écrivez à CBU Montréal et nous vous répondrons bientôt.",
        "giving" => "Soutenez CBU Montréal : donnez en personne au service du dimanche ou en ligne par Zeffy pour soutenir notre ministère et l'évangélisation des campus du monde.",
        "events" => "Événements à venir et passés de CBU Montréal : services du dimanche, conférences, études bibliques et activités fraternelles.",
        "bible_studies" => "Études bibliques de CBU Montréal : feuilles de questions et lectures (accessibles à la communauté), classées par séries thématiques et par livres de la Bible.",
        "bible_study_schedule" => "Horaire hebdomadaire des études bibliques et des services de CBU Montréal, en personne et en ligne. Trouvez une étude et demandez à y participer.",
        "privacy" => "Comment CBU Montréal traite vos renseignements personnels selon la Loi 25 du Québec : ce que le site recueille, pourquoi, et vos droits.",
    ],

    // Page des événements, quand un événement est à venir (sinon pages.events)
    "next_event" => "Prochain événement : :title, :date. Événements de CBU Montréal : services du dimanche, conférences et activités.",

    // Pages des études bibliques : la description pour les moteurs de recherche (voir pages/bible-studies/show), puis le nom du site
    "study_description" => [
        "passage_series" => "Étude biblique sur :passage, série :series.",
        "passage" => "Étude biblique sur :passage.",
        "title" => "Étude biblique : :title.",
        "sheets_both" => "Feuille de questions à télécharger, en français et en anglais.",
        "sheets_en" => "Feuille de questions à télécharger, en anglais.",
        "sheets_fr" => "Feuille de questions à télécharger, en français.",
    ],

    // Pages des événements : le lieu donné aux moteurs de recherche pour un événement sans lieu (voir Event::structuredData())
    "church" => [
        "name" => "CBU Montréal",
        "address" => "2627 rue Ryde, Montréal, QC, H3K 1R7",
    ],
];
