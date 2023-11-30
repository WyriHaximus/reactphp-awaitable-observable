<?php

declare(strict_types=1);

namespace WyriHaximus\Tests\React;

use Exception;
use PHPUnit\Framework\Attributes\Test;
use React\EventLoop\Loop;
use React\EventLoop\TimerInterface;
use React\Promise\PromiseInterface;
use Rx\Observable;
use Rx\Scheduler\ImmediateScheduler;
use Rx\Subject\Subject;
use WyriHaximus\AsyncTestUtilities\AsyncTestCase;
use WyriHaximus\React\AwaitingIterator;

use function range;
use function React\Async\async;
use function React\Async\await;
use function WyriHaximus\React\awaitObservable;
use function WyriHaximus\React\futurePromise;

final class AwaitObservableTest extends AsyncTestCase
{
    #[Test]
    public function basic(): void
    {
        $observable = Observable::fromArray(range(0, 1337), new ImmediateScheduler());

        foreach (awaitObservable($observable) as $integer) {
            self::assertGreaterThanOrEqual(0, $integer);
            self::assertLessThanOrEqual(1337, $integer);
        }
    }

    #[Test]
    public function awaiting(): void
    {
        self::expectOutputString('tiktiktoktiktoktiktoktiktoktiktoktiktoktiktoktiktoktiktoktiktoktiktoktiktoktiktoktuktak');

        $observable = new Subject();

        // Put it in a timer because of how libuv works
        Loop::addTimer(0, static function () use ($observable): void {
            Loop::futureTick(static function () use ($observable): void {
                echo 'tik';
                Loop::futureTick(static function () use ($observable): void {
                    echo 'tik';
                    $observable->onNext(1);
                });
            });

            Loop::addTimer(0.1, static function () use ($observable): void {
                echo 'tik';
                $observable->onNext(2);
            });

            $count = 3;
            Loop::addPeriodicTimer(0.2, static function (TimerInterface $timer) use ($observable, &$count): void {
                echo 'tik';
                $observable->onNext($count++);

                if ($count <= 13) {
                    return;
                }

                echo 'tuk';
                Loop::cancelTimer($timer);
                $observable->onCompleted();
            });
        });

        $integers = [];
        await(async(static function () use ($observable, &$integers): void {
            foreach (awaitObservable($observable) as $integer) {
                echo 'tok';
                $integers[] = $integer;
            }

            echo 'tak';
        })());

        self::assertSame(range(1, 13), $integers);
    }

    #[Test]
    public function throw(): void
    {
        $error = new Exception('oops');
        self::expectException($error::class);
        self::expectExceptionMessageIsOrContains($error->getMessage());
        self::expectOutputString('tiktik');

        $observable = new Subject();

        Loop::futureTick(static function () use ($observable, $error): void {
            echo 'tik';
            Loop::futureTick(static function () use ($observable, $error): void {
                echo 'tik';
                $observable->onError($error);
            });
        });

        await(async(static function () use ($observable): void {
            /** @phpstan-ignore foreach.unusedValue */
            foreach (awaitObservable($observable) as $unusedValue) {
                echo 'tok';
            }
        })());
    }

    #[Test]
    public function throwAfterSeveralItems(): void
    {
        $error = new Exception('oops');
        self::expectException($error::class);
        self::expectExceptionMessageIsOrContains($error->getMessage());
        self::expectOutputString('tiktoktiktoktiktoktiktoktuktak');

        $observable = new Subject();

        $count = 0;
        Loop::addPeriodicTimer(0.1, static function (TimerInterface $timer) use ($observable, &$count, $error): void {
            echo 'tik';
            $observable->onNext($count++);

            if ($count <= 3) {
                return;
            }

            echo 'tuk';
            Loop::cancelTimer($timer);
            echo 'tak';
            $observable->onError($error);
        });

        await(async(static function () use ($observable): void {
            /** @phpstan-ignore foreach.unusedValue */
            foreach (awaitObservable($observable) as $unusedValue) {
                echo 'tok';
            }

            echo 'kat';
        })());
    }

    #[Test]
    public function foreachBreakDisposesSubscription(): void
    {
        $observable = new Subject();
        Loop::futureTick(static function () use ($observable): void {
            $observable->onNext('first');
        });

        self::assertSame(
            ['first'],
            await(async(static function () use ($observable): array {
                $received = [];

                foreach (awaitObservable($observable) as $value) {
                    $received[] = $value;
                    break;
                }

                await(futurePromise()->then(static fn (): PromiseInterface => futurePromise()));

                $observable->onNext('ignored-after-foreach-break');
                $observable->onNext('also-ignored');

                self::assertFalse($observable->hasObservers());

                return $received;
            })()),
        );
    }

    #[Test]
    public function emptyObservableThatTookAWhileToComplete(): void
    {
        $observable = new Subject();
        $iterator   = new AwaitingIterator($observable);

        Loop::addTimer(0.1, static function () use ($observable): void {
            $observable->onCompleted();
        });

        self::assertTrue(await(async(static function () use ($iterator): bool {
            /** @phpstan-ignore foreach.unusedValue */
            foreach ($iterator as $unusedValue) {
                return false;
            }

            return true;
        })()));
    }
}
