<?php

namespace nonini\IcingaCliDaemon;

use Exception;
use Icinga\Application\Logger;
use React\EventLoop\Loop;
use React\EventLoop\TimerInterface;
use React\Promise\Deferred;
use React\Promise\PromiseInterface;
use RuntimeException;

final class RetryUnless
{
    /** @var callable */
    protected $callback;
    protected bool $expectsSuccess;

    protected ?Deferred $deferred = null;
    protected ?TimerInterface $timer = null;

    /** @var int Regular interval */
    protected int $interval = 1;

    /** @var int|null Optional, interval will be changed after $burst attempts */
    protected ?int $burst = null;

    /** @var int|null Interval after $burst attempts */
    protected ?int $finalInterval = null;

    /** @var int Current attempt count */
    protected int $attempts = 0;

    /** @var bool No attempts will be made while paused */
    protected bool $paused = false;

    protected ?string $lastError = null;

    protected function __construct(callable $callback, bool $expectsSuccess = true)
    {
        $this->callback = $callback;
        $this->expectsSuccess = $expectsSuccess;
    }

    public static function succeeding($callback): RetryUnless
    {
        return new RetryUnless($callback);
    }

    public static function failing($callback): RetryUnless
    {
        return new RetryUnless($callback, false);
    }

    public function run(): PromiseInterface
    {
        $this->assertNotRunning();
        $this->deferred = $deferred = new Deferred();
        Loop::futureTick(fn () => $this->nextAttempt());

        return $deferred->promise();
    }

    public function getLastError()
    {
        return $this->lastError;
    }

    public function setInterval($interval)
    {
        $this->interval = $interval;

        return $this;
    }

    public function slowDownAfter($burst, $interval): self
    {
        $this->burst = $burst;
        $this->finalInterval = $interval;

        return $this;
    }

    public function pause(): self
    {
        $this->removeEventualTimer();
        $this->paused = true;

        return $this;
    }

    public function resume(): void
    {
        if ($this->paused) {
            $this->paused = false;
            if ($this->timer === null) {
                $this->nextAttempt();
            }
        }
    }

    public function reset(): self
    {
        $this->attempts = 0;
        $this->paused = false;
        $this->removeEventualTimer();
        $this->rejectEventualDeferred('RetryUnless has been reset');

        return $this;
    }

    public function getAttempts(): int
    {
        return $this->attempts;
    }

    protected function nextAttempt(): void
    {
        if ($this->paused) {
            return;
        }

        $this->removeEventualTimer();
        $this->attempts++;
        try {
            $callback = $this->callback;
            $this->handleResult($callback());
        } catch (Exception $e) {
            $this->handleResult($e);
        }
    }

    protected function logError(Exception $e): void
    {
        if ($this->lastError !== $e->getMessage()) {
            $this->lastError = $e->getMessage();
            Logger::error($e);
        }
    }

    protected function handleResult($result): void
    {
        if ($this->expectsSuccess) {
            if ($result instanceof Exception) {
                $this->logError($result);
                $this->scheduleNextAttempt();
            } elseif ($result instanceof PromiseInterface) {
                $later = function ($result) {
                    $this->handleResult($result);
                };
                $result->then($later, $later);
            } else {
                $this->succeed($result);
            }
        } else {
            if ($result instanceof Exception) {
                $this->succeed($result);
            } else {
                $this->scheduleNextAttempt();
            }
        }
    }

    protected function scheduleNextAttempt(): void
    {
        if ($this->timer !== null) {
            throw new RuntimeException(
                'RetryUnless schedules next attempt while already scheduled'
            );
        }
        $this->timer = Loop::addTimer($this->getNextInterval(), function () {
            $this->nextAttempt();
        });
    }

    protected function succeed($result)
    {
        $this->removeEventualTimer();
        if ($this->deferred === null) {
            Logger::warning('RetryUnless tries to resolve twice');

            return;
        }
        $this->deferred->resolve($result);
        $this->deferred = null;
        $this->reset();
    }

    protected function getNextInterval()
    {
        if ($this->burst === null) {
            return $this->interval;
        }

        return $this->attempts >= $this->burst
            ? $this->finalInterval
            : $this->interval;
    }

    protected function assertNotRunning(): void
    {
        if ($this->deferred) {
            throw new RuntimeException(
                'Cannot re-run RetryUnless while already running'
            );
        }
    }

    protected function removeEventualTimer(): void
    {
        if ($this->timer) {
            Loop::cancelTimer($this->timer);
            $this->timer = null;
        }
    }

    protected function rejectEventualDeferred(string $reason): void
    {
        if ($this->deferred !== null) {
            $deferred = $this->deferred;
            $this->deferred = null;
            $deferred->reject(new RuntimeException($reason));
        }
    }

    public function __destruct()
    {
        $this->removeEventualTimer();
        $this->rejectEventualDeferred('RetryUnless has been destructed');
    }
}
