<?php

declare(strict_types=1);

arch('every source file declares strict types')
    ->expect('Beziworld\Dpd')
    ->toUseStrictTypes();

arch('no debugging statements are left behind')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r', 'die'])
    ->not->toBeUsed();

arch('data objects are immutable')
    ->expect('Beziworld\Dpd\Data')
    ->toBeReadonly();

arch('exceptions share the package base exception')
    ->expect('Beziworld\Dpd\Exceptions')
    ->toExtend('Beziworld\Dpd\Exceptions\DpdException')
    ->ignoring('Beziworld\Dpd\Exceptions\DpdException');
