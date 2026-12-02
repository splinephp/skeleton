<?php

declare(strict_types=1);

use App\Controller\HomeController;
use App\Controller\SecurityController;
use Spline\Framework\Security\Csrf\CsrfTokenManagerInterface;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;

return [
    HomeController::class => [
        CsrfTokenManagerInterface::class,
    ],
    SecurityController::class => [
        CsrfTokenManagerInterface::class,
        FlashBagAwareSessionInterface::class,
    ],
];
