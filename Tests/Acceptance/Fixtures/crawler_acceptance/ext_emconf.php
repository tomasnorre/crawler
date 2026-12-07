<?php

$EM_CONF[$_EXTKEY] = [
    'title' => 'Crawler acceptance tests',
    'description' => 'Event listeners for the acceptance tests of the TYPO3 Crawler, not for production',
    'category' => 'misc',
    'state' => 'stable',
    'version' => '1.0.0',
    'constraints' => [
        'depends' => [
            'crawler' => '',
        ],
    ],
    'autoload' => [
        'psr-4' => [
            'AOE\\CrawlerAcceptance\\' => 'Classes/',
        ],
    ],
];
