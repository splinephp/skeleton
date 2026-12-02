<?php

declare(strict_types=1);

namespace App;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use Spline\Framework\Core\Kernel;
use Spline\Framework\Exception\ExceptionHandler;
use Spline\Framework\Exception\ExceptionHandlerInterface;
use Spline\Framework\Resolver\AssociativeArrayResolver;
use Spline\Framework\Resolver\AttributeParameterResolver;
use Spline\Framework\Resolver\DefaultValueResolver;
use Spline\Framework\Resolver\MapEntityResolver;
use Spline\Framework\Resolver\MapQueryParameterResolver;
use Spline\Framework\Resolver\MapRequestPayloadResolver;
use Spline\Framework\Resolver\ParameterResolverInterface;
use Spline\Framework\Resolver\ResolverPipeline;
use Spline\Framework\Resolver\TemplateResolver;
use Spline\Framework\Resolver\TypeHintContainerResolver;
use Spline\Framework\Resolver\TypeHintResolver;
use Spline\Framework\Resolver\UserResolver;
use Spline\Framework\Security\User\UserProviderInterface;
use Spline\Framework\Template\Template;
use Spline\Http\Response;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\Serializer\Encoder\JsonEncoder;
use Symfony\Component\Serializer\Normalizer\ArrayDenormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\ObjectNormalizer;
use Symfony\Component\Serializer\Serializer;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Validator\Validation;
use Symfony\Component\Validator\Validator\ValidatorInterface;

class App extends Kernel
{
    private ?UserProviderInterface $userProvider = null;

    /**
     * @param array<string, mixed>                          $authenticators
     * @param array<class-string, array<int|string, mixed>> $controllers
     * @param array<string, mixed>                          $fileMap
     * @param array<class-string, class-string>             $repositories
     */
    public function __construct(
        string $baseDir,
        LoaderInterface $routeLoader,
        private string $userProviderClass,
        ?LoggerInterface $logger = null,
        array $authenticators = [],
        array $controllers = [],
        array $fileMap = [],
        array $repositories = [],
    ) {
        $this->baseDir = $baseDir;
        $this->routeLoader = $routeLoader;
        $this->logger = $logger ?? new NullLogger();
        $this->authenticators = $authenticators;
        $this->controllers = $controllers;
        $this->fileMap = $fileMap;
        $this->repositories = $repositories;
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->state?->reset();
        $this->state = null;

        try {
            $this->state = $this->createState($request);
            $response = $this->handleAuthentication($request);
        } catch (\Throwable $e) {
            $response = $this->exceptionHandler()->handle($e, $request);
        }

        return $this->prepareResponse()->prepare($request, $response);
    }

    /**
     * Prime request-scoped state outside a real request, for tests and CLI
     * code. The kernel's initializeConsoleState() does exactly this; kept as
     * a name this project's tests already call.
     */
    public function initializeTestState(): self
    {
        $this->initializeConsoleState();

        return $this;
    }

    public function reset(): void
    {
        $this->state?->reset();
        $this->state = null;

        // Modules drop their per-request state alongside the app's own.
        $this->resetModules();
        $this->debugStack->resetQueries();
        $this->entityManagerFactory?->reset();
        $this->emitter = null;
        $this->environment = null;
        $this->instances = [];
        $this->userProvider = null;
        $this->parameterResolver = null;
    }

    public function userProvider(): UserProviderInterface
    {
        if (null === $this->userProvider) {
            $repo = $this->getRepository($this->userProviderClass);
            assert($repo instanceof UserProviderInterface);
            $this->userProvider = $repo;
        }

        return $this->userProvider;
    }

    public function serializer(): SerializerInterface
    {
        return $this->serializer ??= new Serializer(
            [new ObjectNormalizer(), new ArrayDenormalizer()],
            [new JsonEncoder()]
        );
    }

    public function parameterResolver(): ParameterResolverInterface
    {
        $serializer = $this->serializer();
        assert($serializer instanceof DenormalizerInterface);

        return $this->parameterResolver ??= (new ResolverPipeline())
            ->addResolver(new AssociativeArrayResolver())
            ->addResolver(new TypeHintResolver())
            ->addResolver(new AttributeParameterResolver([
                new UserResolver($this->tokenStorage()),
                new MapQueryParameterResolver($this->request()),
                new MapEntityResolver($this->entityManager()),
                new MapRequestPayloadResolver(
                    $serializer,
                    $this->request(),
                    $this->validator()
                ),
                new TemplateResolver(
                    $this->templatePaths(),
                    $this->layoutPaths(),
                    $this->request()
                ),
            ]))
            ->addResolver(new TypeHintContainerResolver($this))
            ->addResolver(new DefaultValueResolver());
    }

    public function validator(): ValidatorInterface
    {
        return $this->validator ??= Validation::createValidatorBuilder()
            ->enableAttributeMapping()
            ->getValidator();
    }

    public function exceptionHandler(): ExceptionHandlerInterface
    {
        if (null !== $this->exceptionHandler) {
            return $this->exceptionHandler;
        }

        $handler = new ExceptionHandler($this->environment(), $this->logger);

        $handler->registerFormatter(
            'text/html',
            function (array $data): Response {
                $status = (int) ($data['status'] ?? 500);

                $body = (new Template(
                    name: 'errors/default',
                    templatePaths: $this->templatePaths(),
                    layoutPaths: $this->layoutPaths(),
                    request: $this->state?->getRequest(),
                ))->render([
                    'title' => $data['title'] ?? 'Error',
                    'detail' => $data['detail'] ?? null,
                    'status' => $status,
                ]);

                return new Response($status, ['Content-Type' => 'text/html; charset=utf-8'], $body);
            },
        );

        return $this->exceptionHandler = $handler;
    }

    /**
     * Where templates are looked up — shared by controllers (TemplateResolver)
     * and the HTML error page.
     *
     * @return list<string>
     */
    private function templatePaths(): array
    {
        return [$this->baseDir.'/resources/views'];
    }

    /**
     * @return list<string>
     */
    private function layoutPaths(): array
    {
        return [$this->baseDir.'/resources/views/layouts'];
    }
}
