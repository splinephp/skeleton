<?php

declare(strict_types=1);

use App\Repository\UserRepository;
use Psr\Container\ContainerInterface;
use Spline\Framework\Security\Authenticator\FormLoginAuthenticator;
use Spline\Framework\Security\Authenticator\RememberMeAuthenticator;
use Spline\Framework\Security\BruteForce\BruteForceProtectionInterface;
use Spline\Framework\Security\Csrf\CsrfTokenManagerInterface;
use Spline\Framework\Security\User\UserPasswordHasherInterface;
use Symfony\Component\HttpFoundation\Session\SessionInterface;

return [
    'form_login' => function (ContainerInterface $container) {
        return new FormLoginAuthenticator(
            userProvider: $container->get(UserRepository::class),
            csrfTokenManager: $container->get(CsrfTokenManagerInterface::class),
            session: $container->get(SessionInterface::class),
            passwordHasher: $container->get(UserPasswordHasherInterface::class),
            bruteForce: $container->get(BruteForceProtectionInterface::class),
            options: [
                'check_path' => '/login',
                'login_path' => '/login',
            ],
        );
    },
    'remember_me' => function (ContainerInterface $container) {
        return $container->get(RememberMeAuthenticator::class);
    },
];
