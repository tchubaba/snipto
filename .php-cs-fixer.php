<?php

declare(strict_types=1);

use PhpCsFixer\Config;
use PhpCsFixer\Finder;

$finder = (new Finder())
    ->in(__DIR__)
    ->exclude([
        'storage',
        'bootstrap/cache',
        'vendor',
    ])
    ->notPath('public/index.php')
    ->notPath('artisan')
    ->notPath('_ide_helper.php');

return (new Config())
    // Upstream PHP CS Fixer caps its runtime guard at PHP 8.5: the "Support
    // PHP 8.6" work is open upstream but unreleased as of v3.95.33
    // (2026-12-03), and the dev image runs PHP 8.6. The flag only silences
    // that guard; the codebase uses no 8.6-only syntax, so the tokenizer and
    // rules stay within supported grammar. REMOVE this line once an upstream
    // release ships 8.6 support.
    ->setUnsupportedPhpVersionAllowed(true)
    ->setRules([
        '@PSR12'                  => true,
        'array_syntax'            => ['syntax' => 'short'],
        'unary_operator_spaces'   => true,
        'not_operator_with_space' => true,
        'binary_operator_spaces'  => [
            'default'   => 'single_space',
            'operators' => [
                '=>' => 'align_single_space_minimal',
                '='  => 'align',
            ],
        ],
        'ternary_operator_spaces'     => true,
        'no_unused_imports'           => true,
        'single_quote'                => true,
        'trailing_comma_in_multiline' => ['elements' => ['arrays']],
        'fully_qualified_strict_types'=> ['import_symbols' => true],
    ])
    ->setFinder($finder);
