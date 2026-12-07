<?php

// Core holds the domain: no HTTP, no Inertia, no knowledge of the Http layer.
// A host writing its own screens calls Core and inherits every guard.

arch('Core never uses the Http layer')
    ->expect('Apex\Landlord\Core')
    ->not->toUse('Apex\Landlord\Http');

arch('Core never uses HTTP, routing or Inertia')
    ->expect('Apex\Landlord\Core')
    ->not->toUse(['Illuminate\Http', 'Illuminate\Routing', 'Inertia']);

// The host ↔ core contracts. Only interfaces live here.
arch('Contracts holds interfaces only')
    ->expect('Apex\Landlord\Core\Contracts')
    ->toBeInterfaces();

arch('no debugging calls are left behind')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();
