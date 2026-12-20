<?php

use Pest\Browser\Configuration;
use Tests\BrowserTestCase;
use Tests\TestCase;

pest()->extend(TestCase::class)->in('Feature', 'Unit');
pest()->extend(BrowserTestCase::class)->in('Browser');

$browserConfiguration = new Configuration;
$browserConfiguration
    ->inChrome()
    ->inDarkMode()
    ->timeout(15_000);
