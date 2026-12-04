<?php

return [
    "title" => "Statistiques du site",
    "intro" => "Visites des pages publiques et téléchargements des documents d'étude biblique, comptés par le site lui-même, sans témoins (cookies).",

    // Sections (onglets)
    "sections" => [
        "overview" => "Aperçu",
        "pages" => "Pages",
        "documents" => "Documents",
        "locations" => "Provenance des visiteurs",
        "technology" => "Appareils et navigateurs",
        "monthly" => "Résumé mensuel",
        "yearly" => "Résumé annuel",
    ],

    // Résumés mensuel et annuel
    "month" => "Mois",
    "year" => "Année",
    "no_summary" => "Aucun résumé pour l'instant. Chaque mois est résumé dans la nuit qui suit sa fin; son résumé apparaît ensuite ici.",
    "summary_of" => "Résumé de :month, produit le :date. Les détails d'un mois sont supprimés une fois celui-ci résumé; seuls ces totaux restent.",
    "year_of" => "{0,1} :year : 1 mois résumé jusqu'à présent.|[2,*] :year : :count mois résumés jusqu'à présent.",
    "summary_hint" => "Résumés des mois terminés. Le mois en cours se trouve dans les autres sections.",
    "chart_traffic_monthly" => "Pages vues et visiteurs par mois",
    "chart_downloads_monthly" => "Téléchargements par mois",

    // Exportation CSV
    "export_csv" => "Télécharger le CSV",
    "level" => "Niveau",
    "place" => "Lieu",
    "levels" => [
        "country" => "Pays",
        "region" => "Région",
        "city" => "Ville",
    ],
    "kind" => "Catégorie",
    "value" => "Valeur",
    "category" => "Catégorie",
    "total" => "Total",

    // Filtres
    "period" => "Période",
    "ranges" => [
        "month" => "Ce mois-ci",
        "today" => "Aujourd'hui",
        "7d" => "7 derniers jours",
        "30d" => "30 derniers jours",
        "3m" => "3 derniers mois",
        "12m" => "12 derniers mois",
        "custom" => "Dates personnalisées",
    ],
    "from" => "Du",
    "to" => "Au",
    "page" => "Page",
    "country" => "Pays",
    "study" => "Étude biblique",
    "document" => "Document",
    "all_pages" => "Toutes les pages",
    "all_countries" => "Tous les pays",
    "all_studies" => "Toutes les études",
    "all_documents" => "Tous les documents",
    "apply" => "Appliquer",
    "clear_filters" => "Effacer les filtres",
    "showing" => "Du :from au :to",
    "details_from" => "Les détails sont conservés depuis le :date. À la fin de chaque mois, celui-ci est résumé et ses détails sont supprimés.",
    "nothing_yet" => "Rien n'a encore été enregistré.",
    "empty" => "Rien d'enregistré pour cette période.",

    // Chiffres
    "page_views" => "Pages vues",
    "visitors" => "Visiteurs",
    "visitors_hint" => "Visiteurs-jours : les visiteurs uniques de chaque jour additionnés (environ :average par jour)",
    "downloads" => "Téléchargements",
    "countries" => "Pays",
    "countries_hint" => "Approximatif, d'après les adresses IP",
    "share" => ":percent %",

    // Graphiques
    "chart_traffic" => "Pages vues et visiteurs par jour",
    "chart_downloads" => "Téléchargements par jour",
    "show_table" => "Afficher sous forme de tableau",
    "day" => "Jour",
    "group_by" => "Afficher les graphiques par",
    "groupings" => [
        "week" => "Semaine",
        "month" => "Mois",
    ],
    "week_of" => "Semaine du :date",
    "chart_traffic_weekly" => "Pages vues et visiteurs par semaine",
    "chart_downloads_weekly" => "Téléchargements par semaine",
    "note_partial_week" => "Les semaines vont du dimanche au samedi. La première ou la dernière semaine ne compte que les jours du :from au :to.",
    "note_partial_month" => "Le premier ou le dernier mois ne compte que les jours du :from au :to.",
    "note_unfiltered" => "Les mois terminés ne gardent leurs chiffres que par page ou par pays, pas les deux ensemble ni par étude ou document : avec ces filtres, ils affichent 0.",
    "note_lists_from" => "Les graphiques comprennent les mois terminés, mais les listes ci-dessous ne couvrent qu'à partir du :date. Pour les mois précédents, voir les résumés mensuel et annuel.",
    "note_lists_none" => "Les graphiques comprennent les mois terminés, mais les listes ci-dessous ne couvrent que le mois en cours. Pour les mois précédents, voir les résumés mensuel et annuel.",
    "week_date_format" => "D MMM", // Carbon isoFormat : « 29 nov. »

    // Listes
    "top_pages" => "Pages les plus vues",
    "top_documents" => "Documents les plus téléchargés",
    "top_studies" => "Études bibliques les plus téléchargées",
    "see_all" => "Tout voir",
    "referrers" => "Autres sites d'où viennent les visiteurs",
    "direct" => "Pages vues sans autre site (adresse tapée, favori ou lien dans le site) : :count",
    "languages_title" => "Langue d'affichage",
    "visitors_count" => "{0,1} :count visiteur|[2,*] :count visiteurs",
    "column_document" => "Document",
    "column_study" => "Étude biblique",
    "column_type" => "Type",
    "column_language" => "Langue",
    "column_format" => "Format",
    "column_downloads" => "Téléchargements",
    "column_visitors" => "Visiteurs",
    "by_format" => "Par format",
    "by_type" => "Par type",
    "by_language" => "Par langue",
    "by_audience" => "Par visiteur",
    "not_signed_in" => "Non connecté",
    "deleted" => "(supprimé)",

    // Provenance
    "by_country" => "Pays (pages vues)",
    "by_region" => "Régions (pages vues)",
    "by_city" => "Villes (pages vues)",
    "downloads_by_country" => "Téléchargements par pays",
    "unknown_places" => "{0} Chaque page vue a un lieu approximatif.|{1} :count page vue sans lieu connu (réseau privé ou adresse introuvable).|[2,*] :count pages vues sans lieu connu (réseau privé ou adresse introuvable).",
    "other_places" => "{1} Autres (1 lieu)|[2,*] Autres (:count lieux)",
    "unknown_region" => "Région inconnue",
    "unknown_city" => "Ville inconnue",
    "maxmind" => "Ce produit comprend des données GeoLite2 créées par MaxMind, disponibles sur",

    // Appareils et navigateurs
    "devices_title" => "Appareils",
    "browsers" => "Navigateurs",
    "systems" => "Systèmes d'exploitation",
    "devices" => [
        "desktop" => "Ordinateur",
        "tablet" => "Tablette",
        "mobile" => "Téléphone",
    ],
    "technology_hint" => "D'après les pages vues. Familles seulement : aucune version ni aucun modèle d'appareil n'est conservé.",

    "languages" => [
        "en_CA" => "Anglais",
        "fr_CA" => "Français",
    ],

    // Pages comptées (config/analytics.php)
    "page_names" => [
        "home" => "Accueil",
        "about" => "À propos",
        "contact" => "Contact",
        "giving" => "Dons",
        "privacy" => "Politique de confidentialité",
        "events" => "Événements",
        "event" => "Événement",
        "bible-studies" => "Études bibliques",
        "bible-study" => "Étude biblique",
        "schedule" => "Horaire des études bibliques",
    ],

    // À propos de ces chiffres
    "notes_title" => "À propos de ces chiffres",
    "note_visitors" => "Les visiteurs sont comptés sans témoins, à l'aide d'un code tiré de la connexion et du navigateur qui change chaque jour. Le compte est approximatif : des personnes qui partagent un réseau et un navigateur comptent pour une, une personne sur deux appareils compte pour deux, et la même personne est comptée de nouveau chaque jour.",
    "note_locations" => "Les lieux sont estimés d'après les adresses IP et sont approximatifs : une ville peut être décalée de plusieurs dizaines de kilomètres, et les RPV (VPN), les réseaux mobiles et les réseaux d'entreprise peuvent indiquer un autre lieu. Ils n'indiquent jamais où se trouve réellement une personne. Les régions et les villes de moins de :count pages vues sont regroupées sous « Autres ».",
    "note_downloads" => "Un téléchargement est compté lorsque le site remet un fichier : un PDF ouvert dans un onglet ou un DOCX enregistré. Cela n'indique pas si le fichier a été lu. Le même visiteur qui obtient de nouveau le même fichier en moins de :minutes minutes compte une seule fois.",
    "note_excluded" => "Ne sont pas comptés : les comptes Administrateur et Ancien; les robots et autres visites automatisées, y compris les programmes qui n'envoient pas ce qu'envoie un vrai navigateur et les visites provenant de centres de données (serveurs infonuagiques); les pages qui ne sont pas restées visibles au moins 3 secondes dans un navigateur; les téléchargements de visiteurs qui n'avaient vu aucune page ce jour-là; et les navigateurs qui envoient le signal Global Privacy Control.",
];
