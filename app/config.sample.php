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
        'model' => 'claude-opus-5-5',          // final scoring, checklist and summary
        'research_model' => 'claude-sonnet-5-5', // web research and first-pass triage (about half the price); set to claude-opus-5-5 for maximum depth at double the cost
        'gap_max_items' => 4,                  // checklist items that get a second research pass (8 on the thorough profile)
        'profile' => 'balanced',      // fast | balanced | thorough: scales research depth per due diligence level
        'fast_mode' => false,         // true = Opus fast mode, up to ~2.5x quicker output at premium prices
    ],
    'opensanctions' => [
        'api_key' => '',              // optional, from opensanctions.org/api
    ],
    'registries' => [
        'companies_house_key' => '',  // free, from developer.company-information.service.gov.uk: UK directorships, owners, disqualifications. Can also be pasted on the Setup status page.
        'opencorporates_token' => '', // optional, from opencorporates.com/api_accounts: registry record + directors, officer search in 140+ registries
    ],
    'app_url' => 'https://diligence.thinkotb.eu', // used for links in emails
    'notify' => [
        'enabled' => true,            // email a summary when a screening completes
        'emails' => [],               // extra recipients; the case owner is always included
        'from' => '',                 // sender address, defaults to the SMTP user
        'smtp' => [                   // leave host empty to use PHP mail()
            'host' => '',             // SiteGround: mail.yourdomain.com (or the host shown in Site Tools > Email)
            'port' => 465,
            'secure' => 'ssl',        // ssl (465) or tls (587)
            'user' => '',             // e.g. diligence@thinkotb.eu
            'pass' => '',
        ],
    ],
    'cron_token' => '',               // only needed if you trigger cron.php over HTTP
    'timezone' => 'Europe/Malta',
    'retention_years' => 5,
    'upload_max_mb' => 20,
];
