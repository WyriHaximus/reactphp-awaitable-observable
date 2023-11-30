<?php

declare(strict_types=1);

use Rx\Observable;
use Rx\Subject\Subject;

use function PHPStan\Testing\assertType;
use function React\Promise\resolve;
use function WyriHaximus\React\awaitObservable;

assertType('iterable<bool>', awaitObservable(Observable::fromPromise(resolve((bool) (time() % 2)))));
assertType('iterable<int>', awaitObservable(Observable::fromPromise(resolve(789))));
assertType('iterable<bool|string>', awaitObservable(Observable::fromPromise(resolve(([true, false, random_bytes(PHP_INT_SIZE), ''])[random_int(0, 3)]))));

/** @var Subject<stdClass> $subject */
$subject = new Subject();
assertType('iterable<stdClass>', awaitObservable($subject));
