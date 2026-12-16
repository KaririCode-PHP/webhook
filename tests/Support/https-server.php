<?php

declare(strict_types=1);

// Run by HttpsServerProcess: php https-server.php <mode> <transcript> <certificate> <key>

require dirname(__DIR__, 2) . '/vendor/autoload.php';

exit(KaririCode\Webhook\Tests\Support\FakeHttpsServer::main($argv));
