<?php
// globals.php is normally auto-prepended (see .htaccess / php.ini), include it as fallback.
if (!isset($GLOBALS['PROJECT_ROOT_DIR'])) require_once dirname(__DIR__, 2) . '/globals.php';

require_once __DIR__ . '/router.php';
require __DIR__ . '/routes.php';
/** @var Router $router set by routes.php */

// Controllers and objects are loaded on demand, so endpoints don't need to require them.
spl_autoload_register(function (string $class): void {
	// Enums that live next to their class
	$class = ['ImageSize' => 'Image', 'AudioFormat' => 'Audio'][$class] ?? $class;
	if ($controller = ControllerType::tryFrom("$class.php")) {
		includeController($controller);
	} elseif ($object = ObjectType::tryFrom("$class.php")) {
		includeObject($object);
	}
});

$router->dispatch();
