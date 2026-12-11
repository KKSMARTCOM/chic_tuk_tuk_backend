<?php

/*
| La documentation OpenAPI (2026-12) : Scramble la déduit du code, `config/scramble.php`.
|
| `domains` : les domaines publiés. La liste s'allonge à chaque livraison du rangement
| (2026-12-04) : un domaine n'y entre qu'une fois rangé ET documenté.
|
| `user` / `password` : l'accès HTTP Basic à `/docs/api`. Sans eux, la doc répond 404.
*/

return [
    'domains' => ['Identity', 'Booking', 'Notification', 'Finance', 'Fleet', 'Workforce', 'Announcement', 'Content'],

    'user' => env('API_DOCS_USER'),

    'password' => env('API_DOCS_PASSWORD'),
];
