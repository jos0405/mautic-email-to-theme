<?php

declare(strict_types=1);

use MauticPlugin\EmailToThemeBundle\Controller\ConvertController;

return [
    'name'        => 'Email to Theme',
    'description' => 'Turn an email built with the drag-and-drop (MJML) builder into an email theme, or update an existing theme from it.',
    'version'     => '1.1.0',
    'author'      => 'Friendly',

    'routes' => [
        'main' => [
            'mautic_email_to_theme_new' => [
                'path'         => '/email-to-theme/{emailId}/new',
                'controller'   => ConvertController::class.'::newAction',
                'method'       => 'GET|POST',
                'requirements' => ['emailId' => '\d+'],
            ],
            'mautic_email_to_theme_update' => [
                'path'         => '/email-to-theme/{emailId}/update',
                'controller'   => ConvertController::class.'::updateAction',
                'method'       => 'GET|POST',
                'requirements' => ['emailId' => '\d+'],
            ],
        ],
    ],
];
