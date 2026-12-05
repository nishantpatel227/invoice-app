<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/*
| Feature and browser tests boot the app with a fresh database. Unit tests that
| need the framework (config, models) opt in with `uses(TestCase::class)`.
*/
pest()->extend(TestCase::class)->use(RefreshDatabase::class)->in('Feature', 'Browser');
pest()->extend(TestCase::class)->in('Unit');
