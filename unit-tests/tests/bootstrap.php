<?php
// Loads PHPUnit and the backend classes under test.
// No database is used: the services are created without their constructors
// (which would open a DB connection) and their DAOs are replaced by mocks.

require __DIR__ . '/../vendor/autoload.php';

define('BACKEND_REST', __DIR__ . '/../../BACKEND/rest');

require_once BACKEND_REST . '/SERVICES/ValidationHelper.php';
require_once BACKEND_REST . '/SERVICES/CartItemService.php';
require_once BACKEND_REST . '/SERVICES/OrderService.php';
require_once BACKEND_REST . '/SERVICES/AuthService.php';

/**
 * Create a service without running its constructor and inject test doubles
 * into its (private or protected) properties.
 *
 * @param class-string $class
 * @param array<string, object> $properties property name => test double
 */
function make_service(string $class, array $properties): object
{
    $reflection = new ReflectionClass($class);
    $service = $reflection->newInstanceWithoutConstructor();

    foreach ($properties as $name => $value) {
        $owner = $reflection;
        while ($owner && !$owner->hasProperty($name)) {
            $owner = $owner->getParentClass();
        }
        if (!$owner) {
            throw new LogicException("Property {$name} not found on {$class}");
        }
        $owner->getProperty($name)->setValue($service, $value);
    }

    return $service;
}
