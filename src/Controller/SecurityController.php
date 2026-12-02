<?php

declare(strict_types=1);

namespace App\Controller;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Spline\Framework\Core\AbstractController;
use Spline\Framework\Security\Csrf\CsrfTokenManagerInterface;
use Spline\Framework\Security\ReAuthentication;
use Spline\Framework\Template\Template;
use Spline\Http\Response;
use Symfony\Component\HttpFoundation\Session\FlashBagAwareSessionInterface;
use Symfony\Component\Routing\Attribute\Route;

class SecurityController extends AbstractController
{
    public function __construct(
        private readonly CsrfTokenManagerInterface $csrfTokenManager,
        private readonly FlashBagAwareSessionInterface $session,
    ) {
    }

    #[Route(path: '/login', name: 'login', methods: ['GET', 'POST'])]
    public function login(ServerRequestInterface $request): ResponseInterface
    {
        // On a successful login POST the firewall has already authenticated the
        // user before this controller runs, so getUser() is set here. The
        // firewall itself attaches the remember-me Set-Cookie header (when
        // requested) before this method runs, so we just redirect: back to the
        // page that asked for a fresh login, or home.
        //
        // A signed-in user the firewall sent here to log in again
        // (IS_AUTHENTICATED_RECENTLY and friends) gets the form instead.
        $reAuthenticating = 'GET' === $request->getMethod() && ReAuthentication::isPending($this->session, 'main');

        if (null !== $this->getUser() && !$reAuthenticating) {
            $target = $this->session->get(ReAuthentication::targetPathKey('main'));
            $this->session->remove(ReAuthentication::targetPathKey('main'));

            return Response::redirect(is_string($target) && str_starts_with($target, '/') && !str_starts_with($target, '//')
                ? $target
                : $this->urlGenerator->generate('home'));
        }

        $error = $this->session->getFlashBag()->get('error')[0] ?? null;

        $template = new Template(
            name: 'login',
            templatePaths: [dirname(__DIR__, 2).'/resources/views'],
            layoutPaths: [dirname(__DIR__, 2).'/resources/views/layouts'],
            request: $request,
        );

        return new Response(body: $template->render([
            'title' => 'Sign in',
            'error' => $error,
            'csrf_token' => $this->csrfTokenManager->getToken('authenticate')->getValue(),
        ]));
    }

    #[Route(path: '/logout', name: 'logout', methods: ['POST'])]
    public function logout(): never
    {
        // Intercepted by the firewall logout listener before this method runs.
        // The route exists only so the URL generator can resolve `logout`.
        throw new \LogicException('This should never be reached.');
    }
}
