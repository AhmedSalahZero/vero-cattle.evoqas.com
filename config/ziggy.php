<?php

// Ziggy (the route() helper in the browser).
// The public page for share links loads only the 'shared' group, so an outsider who opens a link
// never receives the list of the application's other addresses.
return [
    'groups' => [
        'shared' => ['shared.*'],
    ],
];
