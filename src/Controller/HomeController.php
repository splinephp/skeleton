<?php

declare(strict_types=1);

namespace App\Controller;

use Psr\Http\Message\ResponseInterface;
use Spline\Framework\Attributes\Template;
use Spline\Framework\Core\AbstractController;
use Spline\Framework\Security\Csrf\CsrfTokenManagerInterface;
use Spline\Framework\Template\Template as TemplateEngine;
use Spline\Http\Response;
use Symfony\Component\Routing\Attribute\Route;

class HomeController extends AbstractController
{
    public function __construct(
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
    ) {
    }

    #[Route(path: '/', name: 'home', methods: ['GET'])]
    public function index(#[Template('home')] TemplateEngine $template): ResponseInterface
    {
        return new Response(body: $template->render([
            'title' => 'Welcome',
            'user' => $this->getUser(),
            'logout_csrf' => $this->csrfTokenManager->getToken('logout')->getValue(),
        ]));
    }
}
