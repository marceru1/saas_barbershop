<?php

// Boota o app Laravel (TestCase) para Feature e Unit — sem isso o
// container não é registrado e qualquer teste de integração quebra.
pest()->extend(Tests\TestCase::class)->in('Feature', 'Unit');

uses(Illuminate\Foundation\Testing\RefreshDatabase::class)->in('Feature');

uses(Illuminate\Foundation\Testing\LazilyRefreshDatabase::class)->in('Unit');