<?php

namespace nonini\IcingaCliDaemon;

use Icinga\Application\Config;
use InvalidArgumentException;
use React\EventLoop\Loop;
use React\EventLoop\LoopInterface;

/**
 * DbResourceConfigWatch
 *
 * Checks every $interval = 3 seconds for changed DB resource configuration.
 * Notifies registered callbacks in case this happens.
 */
final class DbResourceConfigWatch
{
    protected ?string $configFile = null;
    protected ?string $resourceConfigFile = null;
    protected ?string $dbResourceName = null;

    /** @var array|null|false It's false on initialization to trigger  */
    protected $resourceConfig = false;

    /** @var int|float */
    protected $interval = 3;

    /** @var callable[] */
    protected array $callbacks = [];

    public static function name(string $dbResourceName): DbResourceConfigWatch
    {
        $self = new DbResourceConfigWatch();
        $self->dbResourceName = $dbResourceName;

        return $self;
    }

    /**
     * @param string $moduleName
     * @return DbResourceConfigWatch
     */
    public static function module($moduleName): DbResourceConfigWatch
    {
        $self = new DbResourceConfigWatch();
        $self->configFile = Config::module($moduleName)->getConfigFile();
        $self->resourceConfigFile = Config::app('resources')->getConfigFile();

        return $self;
    }

    /**
     * @param int|float $interval
     */
    public function setInterval($interval): self
    {
        if (! \is_int($interval) && ! \is_float($interval)) {
            throw new InvalidArgumentException(
                '$interval needs to be either int or float'
            );
        }
        $this->interval = $interval;

        return $this;
    }

    public function notify(callable $callable): self
    {
        $this->callbacks[] = $callable;

        return $this;
    }

    public function run()
    {
        $check = function () {
            $this->checkForFreshConfig();
        };
        Loop::addPeriodicTimer($this->interval, $check);
        Loop::futureTick($check);
    }

    protected function checkForFreshConfig(): void
    {
        if ($this->configHasBeenChanged()) {
            $this->emitNewConfig($this->resourceConfig);
        }
    }

    protected function emitNewConfig(?array $config): void
    {
        foreach ($this->callbacks as $callback) {
            $callback($config);
        }
    }

    protected function getResourceName(): ?string
    {
        if ($this->dbResourceName) {
            return $this->dbResourceName;
        } else {
            return $this->loadDbResourceName();
        }
    }

    protected function loadDbResourceName(): ?string
    {
        $parsed = @\parse_ini_file($this->configFile, true);
        if (isset($parsed['db']['resource'])) {
            return $parsed['db']['resource'];
        } else {
            return null;
        }
    }

    protected function loadDbConfigFromDisk(?string $name): ?array
    {
        if ($name === null) {
            return null;
        }

        $parsed = @\parse_ini_file($this->resourceConfigFile, true);
        if (isset($parsed[$name])) {
            $section = $parsed[$name];
            \ksort($section);

            return $section;
        } else {
            return null;
        }
    }

    protected function configHasBeenChanged(): bool
    {
        $resource = $this->loadDbConfigFromDisk($this->loadDbResourceName());
        if ($resource !== $this->resourceConfig) {
            $this->resourceConfig = $resource;

            return true;
        } else {
            return false;
        }
    }
}
