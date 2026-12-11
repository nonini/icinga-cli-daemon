<?php

namespace nonini\IcingaCliDaemon;

use Exception;
use nonini\Protocol\JsonRpc\JsonRpcConnection;
use nonini\Protocol\NetString\StreamWrapper;
use React\ChildProcess\Process;

class IcingaCliRpc extends IcingaCli
{
    protected ?JsonRpcConnection $rpc;

    protected function init()
    {
        $this->on('start', function (Process $process) {
            $netString = new StreamWrapper(
                $process->stdout,
                $process->stdin
            );
            $netString->on('error', function (Exception $e) {
                $this->emit('error', [$e]);
            });
            $this->rpc = new JsonRpcConnection($netString);
        });
    }

    public function rpc(): JsonRpcConnection
    {
        return $this->rpc;
    }
}
