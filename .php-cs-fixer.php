<?php

$finder = (new PhpCsFixer\Finder())
    ->in(__DIR__.'/src')
    ->in(__DIR__.'/tests')
    ->in(__DIR__.'/config')
    ->in(__DIR__.'/database')
    ->in(__DIR__.'/public')
    ->in(__DIR__.'/resources')
    ->append([__FILE__, __DIR__.'/bootstrap.php', __DIR__.'/router.php', __DIR__.'/bin/console']);

return (new PhpCsFixer\Config())
    ->setRiskyAllowed(false)
    ->setRules([
        '@PSR12' => true,
        '@Symfony' => true,
        'echo_tag_syntax' => ['format' => 'short'],
        'no_alternative_syntax' => false,
        // Inline /** @var */ and /** @phpstan-ignore */ are read by PHPStan;
        // turning them into plain comments would drop the types it relies on.
        'phpdoc_to_comment' => [
            'ignored_tags' => ['var', 'phpstan-var', 'phpstan-ignore', 'phpstan-ignore-next-line', 'phpstan-ignore-line'],
            'allow_before_return_statement' => true,
        ],
    ])
    ->setFinder($finder);
