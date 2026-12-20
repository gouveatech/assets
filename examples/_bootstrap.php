<?php
declare(strict_types=1);

$autoloaders = [
    dirname(__DIR__) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php',
    dirname(__DIR__, 4) . DIRECTORY_SEPARATOR . 'vendor' . DIRECTORY_SEPARATOR . 'autoload.php',
];
foreach ($autoloaders as $autoload) {
    if (is_file($autoload)) {
        require $autoload;
        return;
    }
}

throw new RuntimeException('Run this example from a Composer project that installed gouveatech/assets.');
