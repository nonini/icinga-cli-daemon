<?php

namespace nonini\IcingaCliDaemon;

use React\ChildProcess\Process;
use nonini\Cli\Process as CliProcess;

use function ctype_alnum;
use function escapeshellarg;
use function escapeshellcmd;
use function implode;

class IcingaCliRunner
{
    protected string $binary;
    protected ?string $cwd;
    protected ?array $env = null;

    public function __construct(?string $binary = null)
    {
        $this->binary = $binary ?? CliProcess::getBinaryPath();
        $this->cwd = CliProcess::getInitialCwd();
    }

    /**
     * @param mixed array|...$arguments
     */
    public function command($arguments = null): Process
    {
        if (! \is_array($arguments)) {
            $arguments = \func_get_args();
        }

        return new Process(
            $this->escapedCommand($arguments),
            $this->cwd,
            $this->env
        );
    }

    public function setCwd(?string $cwd): void
    {
        $this->cwd = $cwd;
    }

    public function setEnv(?array $env): void
    {
        $this->env = $env;
    }

    protected function escapedCommand(array $arguments): string
    {
        $command = ['exec', escapeshellcmd($this->binary)];

        foreach ($arguments as $argument) {
            if (ctype_alnum(preg_replace('/^-{1,2}/', '', $argument))) {
                $command[] = $argument;
            } else {
                $command[] = escapeshellarg($argument);
            }
        }

        return implode(' ', $command);
    }
}
