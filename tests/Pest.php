<?php

use Pest\Laravel\Pest;

Pest::configure()
    ->uses(Tests\TestCase::class)
    ->in('Feature', 'Unit');
