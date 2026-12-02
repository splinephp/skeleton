<?php

declare(strict_types=1);

use App\App;
use Spline\Framework\DependencyInjection\ServiceConfigurator;
use Spline\Framework\Security\Authenticator\RememberMeAuthenticator;
use Spline\Framework\Security\BruteForce\BruteForceProtectionInterface;
use Spline\Framework\Security\BruteForce\FileBruteForceProtection;

// The kernel wires its own core services (router, session, entity manager,
// CSRF, serializer, …); this file declares what the application adds. An
// entry here overrides the kernel default for the same id.
//
// Register your own services with set() (fresh instance per get()),
// shared() (resolved once per request, cleared by reset()), or alias():
//
//   $services->set(App\Service\Foo::class, fn (App $app) => new Foo($app->entityManager()));
//
return function (ServiceConfigurator $services): void {
    $services
        ->set(BruteForceProtectionInterface::class, fn (App $app) => new FileBruteForceProtection($app->varDir().'/brute-force'))
        ->set(RememberMeAuthenticator::class, fn (App $app) => new RememberMeAuthenticator(
            userProvider: $app->userProvider(),
            options: [
                'secret' => env()->getRequired('REMEMBER_ME_SECRET'),
                'cookie_secure' => env()->getBool('COOKIE_SECURE', true),
            ],
        ));
};
