<?php

declare(strict_types=1);

namespace OCA\Garage\AppInfo;

use OCP\AppFramework\App;

/**
 * Main application entry point.
 * Nextcloud discovers this class using the app namespace convention.
 */
final class Application extends App {
    public const APP_ID = 'garage';

    public function __construct() {
        parent::__construct(self::APP_ID);
    }
}
