<?php

declare(strict_types=1);

/**
 * Free Country config example. This file documents every config key.
 *
 * The real config file never goes in the repo. To make one:
 *   1. Copy this file to a folder OUTSIDE the project, for example ~/freecountry-config/config.php.
 *   2. Fill in the values for that machine.
 *   3. Point the FREECOUNTRY_CONFIG environment variable at it (full path).
 *
 * The app refuses to start if the config file sits inside the project folder,
 * if a key is missing, if a value has the wrong type, or if a key is unknown.
 *
 * On the server, the real file is generated there, holds the real database
 * password, and is readable only by the site's own user.
 *
 * Game numbers do not go here. They live in config/balance.php.
 */

return [
    'app' => [
        // "production" for the live site. "development" adds dev-only pages such as /styleguide.
        'env' => 'development',
        // The site's own address: scheme and host (and a port, if any), no trailing slash.
        // Links in emails start with it. Production requires https://.
        'url' => 'http://127.0.0.1:8000',
        // true adds a "Force a test error" button to the style guide. It proves that visitors see
        // only a reference code and that the details reach the log. Development only: production
        // refuses true. Leave it false, and turn it on only while testing.
        'test_error_button' => false,
    ],

    'db' => [
        // Use "localhost" to connect through MariaDB's local socket, or an IP address for TCP.
        'host' => '127.0.0.1',
        // MariaDB's port. Ignored when host is "localhost".
        'port' => 3306,
        // Database name.
        'name' => 'freecountry',
        // Database user. Give it rights on this one database only.
        'user' => 'freecountry',
        // The database password. Set it on each machine. Never commit a real one.
        'password' => '',
    ],

    'session' => [
        // true when the site runs on HTTPS (the live and dev sites). Marks the session cookie
        // Secure and gives it the __Host- prefix. Production refuses false. Set false only for
        // local testing over plain http.
        'secure' => false,
    ],

    'log' => [
        // Full path to the error log file. Must be outside public/ so it is never served.
        // __DIR__ is the folder this config file lives in, so the log sits next to it.
        'path' => __DIR__ . '/logs/freecountry.log',
    ],

    'mail' => [
        // "smtp" sends through the SMTP relay below. "log" writes each email to the log file
        // instead of sending it, for tests and local runs. Production refuses "log".
        'transport' => 'log',
        'smtp' => [
            // Brevo's SMTP relay. Port 465 is TLS from the first byte. Any other port must
            // offer STARTTLS, or the email is not sent: the login never crosses in the clear.
            'host' => 'smtp-relay.brevo.com',
            'port' => 465,
            // The SMTP login and key from Brevo. Set them on the server only, never in git.
            // Ignored while transport is "log".
            'user' => '',
            'password' => '',
        ],
    ],

    'content' => [
        // The content folder: a checkout of the private content repo. Either a full path, or a
        // path relative to the project folder. On the server each release carries its own
        // copy in content/, so the server's config says 'content'. It must sit outside public/.
        // Leave empty to use the placeholder content in content-sample/.
        'path' => '',
    ],
];
