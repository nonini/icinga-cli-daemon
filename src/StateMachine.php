<?php

namespace nonini\IcingaCliDaemon;

use RuntimeException;

trait StateMachine
{
    private ?string $currentState = null;

    /** @var array [fromState][toState] = [callback, ...] */
    private array $allowedTransitions = [];

    /** @var array [state] = [callback, ...] */
    private array $onState = [];

    public function initializeStateMachine(string $initialState)
    {
        if ($this->currentState !== null) {
            throw new RuntimeException('StateMachine has already been initialized');
        }
        $this->currentState = $initialState;
    }

    /**
     * @param array|string $fromState
     */
    public function onTransition($fromState, string $toState, callable $callback): self
    {
        if (is_array($fromState)) {
            foreach ($fromState as $state) {
                $this->onTransition($state, $toState, $callback);
            }
        } else {
            $this->allowTransition($fromState, $toState);
            $this->allowedTransitions[$fromState][$toState][] = $callback;
        }

        return $this;
    }

    public function allowTransition(string $fromState, string $toState): self
    {
        if (! isset($this->allowedTransitions[$fromState][$toState])) {
            $this->allowedTransitions[$fromState][$toState] = [];
        }

        return $this;
    }

    public function onState(string $state, callable $callback): self
    {
        if (! isset($this->onState[$state])) {
            $this->onState[$state] = [];
        }

        $this->onState[$state][] = $callback;

        return $this;
    }

    public function getState(): string
    {
        if ($this->currentState === null) {
            throw new RuntimeException('StateMachine has not been initialized');
        }

        return $this->currentState;
    }

    public function setState(string $state): void
    {
        $fromState = $this->getState();
        if ($this->canTransit($fromState, $state)) {
            $this->currentState = $state;
            $this->runStateTransition($fromState, $state);
        } else {
            throw new RuntimeException(sprintf(
                'A transition from %s to %s is not allowed',
                $fromState,
                $state
            ));
        }
    }

    private function runStateTransition(string $fromState, string $toState): void
    {
        if (isset($this->allowedTransitions[$fromState][$toState])) {
            foreach ($this->allowedTransitions[$fromState][$toState] as $callback) {
                $callback();
            }
        }
        if (isset($this->onState[$toState])) {
            foreach ($this->onState[$toState] as $callback) {
                $callback();
            }
        }
    }

    public function canTransit(string $fromState, string $toState): bool
    {
        return isset($this->allowedTransitions[$fromState][$toState]);
    }
}
