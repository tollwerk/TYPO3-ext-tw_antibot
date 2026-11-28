<?php

declare(strict_types=1);

use Tollwerk\Guidelines\PhpCsFixer\ConfigFactory;

return ConfigFactory::create(__DIR__, ['Classes', 'Configuration', 'tests', 'Resources/Private/Components', 'ext_localconf.php']);
