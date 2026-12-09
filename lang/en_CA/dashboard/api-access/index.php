<?php

return [
    "title" => "API Access",
    "intro" => "Partner websites that read our events and prayer topics through the JSON API (see docs/API.md). Each has one token; the highest role decides which events it receives. Prayer topics are always the public (Guest) ones.",
    "clients" => "Partner websites",
    "none" => "No partner website has a token yet. Without one, a site still receives public (Guest) content.",
    "name" => "Name",
    "max_role" => "Highest role",
    "last_used" => "Token last used",
    "never_used" => "Never",
    "created" => "Token created",
    "revoke" => "Revoke",
    "revoke_confirm" => "Revoke access for :name? Its token stops working at once.",
    "revoked" => "Access for \":name\" revoked: its token no longer works.",

    "new_token" => "Create a token or replace one",
    "new_token_hint" => "Using the name of an existing website replaces its token: the old one stops working at once. Give a site the lowest role it needs: Guest if it only shows public content.",
    "name_placeholder" => "e.g. www site",
    "create" => "Create the token",

    "issued_title" => "Token for \":name\"",
    "issued_warning" => "Copy it now into the partner site's .env file (MONTREAL_UBF_API_TOKEN). It is shown only this once and can't be displayed again: if it's lost, create a new one. Never put it in a page's JavaScript or in Git.",
    "copy" => "Copy",
    "copied" => "Copied",
];
