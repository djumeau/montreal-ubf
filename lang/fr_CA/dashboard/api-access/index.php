<?php

return [
    "title" => "Accès API",
    "intro" => "Sites web partenaires qui lisent nos événements et nos sujets de prière par l'API JSON (voir docs/API.md). Chacun a un seul jeton; le rôle le plus élevé détermine les événements qu'il reçoit. Les sujets de prière sont toujours ceux qui sont publics (Invité).",
    "clients" => "Sites partenaires",
    "none" => "Aucun site partenaire n'a encore de jeton. Sans jeton, un site reçoit quand même le contenu public (Invité).",
    "name" => "Nom",
    "max_role" => "Rôle le plus élevé",
    "last_used" => "Dernière utilisation du jeton",
    "never_used" => "Jamais",
    "created" => "Jeton créé",
    "revoke" => "Révoquer",
    "revoke_confirm" => "Révoquer l'accès de :name? Son jeton cessera de fonctionner immédiatement.",
    "revoked" => "Accès de « :name » révoqué : son jeton ne fonctionne plus.",

    "new_token" => "Créer ou remplacer un jeton",
    "new_token_hint" => "Utiliser le nom d'un site existant remplace son jeton : l'ancien cesse de fonctionner immédiatement. Donnez à un site le rôle le plus bas dont il a besoin : Invité s'il n'affiche que du contenu public.",
    "name_placeholder" => "ex. www site",
    "create" => "Créer le jeton",

    "issued_title" => "Jeton pour « :name »",
    "issued_warning" => "Copiez-le maintenant dans le fichier .env du site partenaire (MONTREAL_UBF_API_TOKEN). Il n'est affiché que cette fois et ne peut plus être affiché ensuite : s'il est perdu, créez-en un nouveau. Ne le mettez jamais dans le JavaScript d'une page ni dans Git.",
    "copy" => "Copier",
    "copied" => "Copié",
];
