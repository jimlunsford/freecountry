<?php

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

// The app keeps time in UTC and converts to game time only for display. Tests do the same.
date_default_timezone_set('UTC');
