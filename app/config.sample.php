<?php
// ThinkOTB Diligence configuration.
// The installer writes this file for you. For extra safety, move it one level ABOVE
// the web root and name it diligence-config.php: the app looks there first.
return [
    'db' => [
        'driver' => 'mysql',          // 'mysql' on SiteGround; 'sqlite' for local testing
        'host' => 'localhost',
        'port' => 3306,
        'name' => 'dbname',
        'user' => 'dbuser',
        'pass' => 'dbpass',
    ],
    'anthropic' => [
        'api_key' => '',              // from console.anthropic.com
        'model' => 'claude-opus-5-5',
        'profile' => 'balanced',      // fast | balanced | thorough: scales research depth per due diligence level
        'fast_mode' => false,         // true = Opus fast mode, up to ~2.5x quicker output at premium prices
    ],
    'opensanctions' => [
        'api_key' => '',              // optional, from opensanctions.org/api
    ],
    'cron_token' => '',               // only needed if you trigger cron.php over HTTP
    'timezone' => 'Europe/Malta',
    'retention_years' => 5,
    'upload_max_mb' => 20,
];
