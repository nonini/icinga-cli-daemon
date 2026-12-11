<?php

namespace nonini\IcingaCliDaemon;

use Exception;
use Evenement\EventEmitterTrait;
use nonini\Process\FinishedProcessState;
use React\Promise\Deferred;
use React\Promise\PromiseInterface;
use React\Promise\Stream;
use React\Stream\ReadableStreamInterface;
use React\Stream\WritableStreamInterface;

class IcingaCli
{
    use EventEmitterTrait;

    protected IcingaCliRunner $runner;
    protected array $arguments = [];
    protected ?WritableStreamInterface $stdin = null;
    protected ?Deferred $deferredStdin = null;
    protected ?ReadableStreamInterface $stdout = null;
    protected ?Deferred $deferredStdout = null;
    protected ?ReadableStreamInterface $stderr = null;
    protected ?Deferred $deferredStderr = null;

    public function __construct(?IcingaCliRunner $runner = null)
    {
        $this->runner = $runner ?? new IcingaCliRunner();
        $this->init();
    }

    protected function init()
    {
        // Override this if you want.
    }

    public function setArguments(array $arguments): self
    {
        $this->arguments = $arguments;

        return $this;
    }

    public function getArguments(): array
    {
        return $this->arguments;
    }

    public function run(): PromiseInterface
    {
        $process = $this->runner->command($this->getArguments());
        $canceller = function () use ($process) {
            // TODO: first soft, then hard
            $process->terminate();
        };
        $deferred = new Deferred($canceller);
        $process->on('exit', function ($exitCode, $termSignal) use ($deferred) {
            $state = new FinishedProcessState($exitCode, $termSignal);
            if ($state->succeeded()) {
                $deferred->resolve(null);
            } else {
                $deferred->reject(new Exception($state->getReason()));
            }
        });

        $process->start();
        if ($this->deferredStdin instanceof Deferred) {
            $this->deferredStdin->resolve($process->stdin);
        } else {
            $this->stdin = $process->stdin;
        }
        if ($this->deferredStdout instanceof Deferred) {
            $this->deferredStdout->resolve($process->stdout);
        } else {
            $this->stdout = $process->stdout;
        }
        if ($this->deferredStderr instanceof Deferred) {
            $this->deferredStderr->resolve($process->stderr);
        } else {
            $this->stderr = $process->stderr;
        }
        $this->emit('start', [$process]);

        return $deferred->promise();
    }

    public function stdin(): WritableStreamInterface
    {
        if ($this->stdin === null) {
            $this->deferredStdin = new Deferred();
            $this->stdin = Stream\unwrapWritable($this->deferredStdin->promise());
        }

        return $this->stdin;
    }

    public function stdout(): ReadableStreamInterface
    {
        if ($this->stdout === null) {
            $this->deferredStdout = new Deferred();
            $this->stdout = Stream\unwrapReadable($this->deferredStdout->promise());
        }

        return $this->stdout;
    }

    public function stderr(): ReadableStreamInterface
    {
        if ($this->stderr === null) {
            $this->deferredStderr = new Deferred();
            $this->stderr = Stream\unwrapReadable($this->deferredStderr->promise());
        }

        return $this->stderr;
    }
}
