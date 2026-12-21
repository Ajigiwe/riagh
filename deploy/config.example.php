<?php
declare(strict_types=1);

/**
 * Copy this file to deploy/config.php on the live server and fill in your values.
 * deploy/config.php is gitignored and must NEVER be committed to Git.
 *
 * Generate a strong secret with:
 *   php -r "echo bin2hex(random_bytes(32)) . PHP_EOL;"
 */
return [
    // Shared secret configured in GitHub (Webhook Secret) or GitLab (Secret Token).
    'secret'   => 'REPLACE_WITH_64_HEX_CHAR_RANDOM_SECRET',

    // Branch that triggers a live deploy on push.
    'branch'   => 'main',

    // Absolute path to the live repo root on the server.
    'repo_dir' => dirname(__DIR__),

    // Git executable path (usually 'git' or '/usr/bin/git').
    'git_bin'  => 'git',

    // Optional PHP CLI binary for post-deploy syntax checking (set '' to skip).
    'php_bin'  => 'php',
];
